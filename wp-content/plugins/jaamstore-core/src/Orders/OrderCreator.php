<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

use JaamStoreCore\Catalog\InquiryWall;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Security\BucketLimiter;
use JaamStoreCore\Security\OrderAntiAbuse;

/**
 * Mode-1 order creation (JS-P6-T22, doc 03 §4.1): custom form
 * body -> real Woo order. Sequence under the mobile named lock:
 * draft (checkout-draft) -> items/address/shipping/coupon/fee ->
 * calculate_totals -> tracking row -> reserve -> schedule expiry
 * -> coupon lock + usage count -> ONE transition to
 * jaam-awaiting (publication; dispatcher notifies) -> clear cart.
 * Pre-publication failure deletes the draft, releases reserve,
 * drops the tracking row, sends nothing, leaves the cart intact.
 * Idempotency row (governing jaam_idempotency) is claimed before
 * execution; replay never returns the full code.
 */
final class OrderCreator
{
    /**
     * @param array<string,mixed> $body decoded /orders body
     * @param array{user_id:int,ip:string,scope:string,idempotency_key:string} $ctx
     * @return array{status:int,data:?array,error:?array}
     */
    public static function create(array $body, array $ctx): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !function_exists('WC') || !WC()
            || !WC()->cart || !function_exists('wc_create_order')) {
            return self::error(503, 'core_unavailable',
                'ثبت سفارش موقتاً در دسترس نیست.');
        }
        $states = [];
        if (WC()->countries) {
            $states = (array) WC()->countries->get_states('IR');
        }
        // Server-side checkout mode (phase6 fix1 #18): mode-1
        // order creation is closed in gateway mode even when
        // called directly, not only via RestBootstrap.
        if ('gateway' === CheckoutContract::mode()) {
            return self::error(403, 'forbidden',
                'ثبت درخواست در حالت پرداخت آنلاین فعال نیست.');
        }
        $termsRequired = (int) get_option('woocommerce_terms_page_id', 0) > 0;
        $valid = OrderInput::validate($body, $states, [
            'terms_required' => $termsRequired,
            'note_enabled' => CheckoutContract::noteEnabled(),
        ]);
        if (!$valid['ok']) {
            return self::error(400, 'validation_failed',
                'بعضی فیلدها نیازمند اصلاح‌اند.', $valid['fields']);
        }
        $data = $valid['data'];
        // Honeypot / signed-token: silent generic refusal, no
        // order/reserve/notification and no fake code (§7.3).
        $caps = OrderAntiAbuse::caps();
        $anti = OrderAntiAbuse::verify(
            (string) $data['honeypot'], (string) $data['form_token'],
            time(), $caps['min_seconds']);
        if (!$anti['ok']) {
            return ['status' => 200, 'error' => null, 'data' => [
                'message_fa' => OrderAntiAbuse::SILENT_MESSAGE,
                'code' => null, 'code_last4' => '',
                'code_already_shown' => true,
            ]];
        }
        // Idempotency claim BEFORE the cart check: a replay
        // arrives after the first order cleared the cart and
        // must still answer the stored outcome (no full code),
        // never cart_empty. Replays skip rate + execution.
        $claim = self::claimIdempotency($wpdb, $ctx, $body);
        if (isset($claim['replay'])) {
            return $claim['replay'];
        }
        if (isset($claim['error'])) {
            return $claim['error'];
        }
        $cart = WC()->cart;
        if ($cart->is_empty()) {
            self::releaseIdempotency($wpdb, $ctx);
            return self::error(422, 'cart_empty', 'سبد خرید خالی است.');
        }
        // Rate: 5/hour/IP + 3/hour/mobile; replay not counted.
        $limiter = BucketLimiter::make();
        if (null === $limiter) {
            self::releaseIdempotency($wpdb, $ctx);
            return self::error(503, 'core_unavailable',
                'ثبت سفارش موقتاً در دسترس نیست.');
        }
        $byIp = $limiter->hit('order:ip:' . $ctx['ip'],
            OrderAntiAbuse::RATE_IP_PER_HOUR, 3600);
        $byMobile = $limiter->hit(
            'order:mobile:' . hash('sha256', (string) $data['mobile']),
            OrderAntiAbuse::RATE_MOBILE_PER_HOUR, 3600);
        if (!$byIp['allowed'] || !$byMobile['allowed']) {
            self::releaseIdempotency($wpdb, $ctx);
            return self::error(429, 'rate_limited',
                'درخواست‌های زیادی فرستاده شده است؛ '
                . max($byIp['retry_after'], $byMobile['retry_after'])
                . ' ثانیه صبر کنید.', null,
                ['retry_after' => max(
                    $byIp['retry_after'], $byMobile['retry_after'])]);
        }
        // Whole publish sequence under the mobile named lock.
        $lock = OrderAntiAbuse::mobileLockName((string) $data['mobile']);
        $got = $wpdb->get_var($wpdb->prepare(
            'SELECT GET_LOCK(%s, 10)', $lock));
        if (1 !== (int) $got) {
            self::releaseIdempotency($wpdb, $ctx);
            return self::error(409, 'idempotency_in_progress',
                'درخواست دیگری در حال پردازش است؛ دوباره تلاش کنید.');
        }
        try {
            return self::publish($wpdb, $data, $ctx, $caps);
        } finally {
            $wpdb->query($wpdb->prepare(
                'SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function publish(
        object $wpdb,
        array $data,
        array $ctx,
        array $caps
    ): array {
        $cart = WC()->cart;
        // Item guards: inquiry/grouped/external never purchasable,
        // qty 1..20 and stock-capped, price from Woo only.
        $newQty = [];
        foreach ($cart->get_cart() as $item) {
            $product = $item['data'] ?? null;
            $qty = (int) ($item['quantity'] ?? 0);
            if (!is_object($product) || $qty < 1 || $qty > 20) {
                return self::fail($wpdb, $ctx, 422, 'quantity_cap',
                    'تعداد یک قلم سبد معتبر نیست.', null, ['cap' => 20]);
            }
            $pid = (int) $product->get_id();
            $parentId = method_exists($product, 'get_parent_id')
                ? (int) $product->get_parent_id() : 0;
            $wallId = $parentId > 0 ? $parentId : $pid;
            if (InquiryWall::isInquiryProduct(
                    $product, $wallId, (string) $product->get_type())
                || InquiryWall::priceModeInquiry($pid)
                || !$product->is_purchasable()) {
                return self::fail($wpdb, $ctx, 422, 'not_purchasable',
                    'یکی از اقلام سبد قابل خرید نیست: '
                    . $product->get_name());
            }
            if (!$product->is_in_stock()) {
                return self::fail($wpdb, $ctx, 409, 'out_of_stock',
                    'یکی از اقلام سبد ناموجود شده است: '
                    . $product->get_name());
            }
            if ($product->managing_stock()
                && null !== $product->get_stock_quantity()
                && $qty > (int) $product->get_stock_quantity()
                && !$product->backorders_allowed()) {
                return self::fail($wpdb, $ctx, 409, 'insufficient_stock',
                    'موجودی کافی برای «' . $product->get_name()
                    . '» نیست.', null,
                    ['available' => (int) $product->get_stock_quantity()]);
            }
            $newQty[$wallId] = ($newQty[$wallId] ?? 0) + $qty;
        }
        // Active-order / per-product caps inside the lock (§7.3).
        [$activeOrders, $activeQty] = self::activeForMobile(
            $wpdb, (string) $data['mobile']);
        $cap = OrderAntiAbuse::capDecision(
            $activeOrders, $activeQty, $newQty,
            $caps['max_active'], $caps['max_per_product']);
        if (!$cap['ok']) {
            return self::fail($wpdb, $ctx, 422, 'limit_exceeded',
                'active_cap' === $cap['reason']
                    ? 'تعداد سفارش‌های در انتظار این شماره به سقف رسیده است.'
                    : 'سهم این محصول برای این شماره به سقف رسیده است.',
                null, ['cap' => 'active_cap' === $cap['reason']
                    ? $caps['max_active'] : $caps['max_per_product']]);
        }
        // Coupon from body applies to the cart first (§4.1), then
        // transfers as a coupon line item — never re-applied.
        $couponCode = trim((string) $data['coupon']);
        if ('' !== $couponCode
            && !in_array(strtolower($couponCode),
                array_map('strtolower', $cart->get_applied_coupons()), true)) {
            if (!$cart->apply_coupon($couponCode)) {
                return self::fail($wpdb, $ctx, 422, 'coupon_invalid',
                    'کوپن معتبر نیست.', null,
                    ['reason' => self::couponReason($couponCode, $cart)]);
            }
            $cart->calculate_totals();
        }
        $cartDiscount = (float) $cart->get_discount_total();
        // Shipping: re-quote on final address, id only from client.
        $rates = ShippingQuote::quote(
            (string) $data['province'], (string) $data['city'],
            (string) $data['postcode']);
        if (null === $rates) {
            return self::fail($wpdb, $ctx, 503, 'core_unavailable',
                'محاسبه هزینه ارسال موقتاً در دسترس نیست.');
        }
        $chosenRate = null;
        $shippingUnknown = [] === $rates;
        if (!$shippingUnknown) {
            $wanted = (string) $data['shipping_method'];
            $chosenRate = '' !== $wanted
                ? ShippingQuote::findRate($rates, $wanted)
                : $rates[0];
            if (null === $chosenRate) {
                return self::fail($wpdb, $ctx, 400, 'validation_failed',
                    'روش ارسال را دوباره انتخاب کنید.',
                    ['shipping_method' =>
                        'روش ارسال انتخابی دیگر معتبر نیست.']);
            }
        }
        // --- Draft order (step 1) ---
        $order = wc_create_order([
            'status' => 'checkout-draft',
            'customer_id' => (int) $ctx['user_id'],
            'created_via' => 'jaamstore',
        ]);
        if (!is_object($order) || is_wp_error($order)) {
            return self::fail($wpdb, $ctx, 500, 'internal',
                'ثبت سفارش انجام نشد؛ دوباره تلاش کنید.');
        }
        $orderId = (int) $order->get_id();
        $counted = false;
        $code = '';
        try {
            foreach ($cart->get_cart() as $item) {
                // Carry the cart line totals (coupon already
                // allocated by Woo) into add_product itself:
                // calculate_totals derives discount_total from
                // subtotal-total, so a coupon item alone reads
                // as zero discount and every coupon order
                // drift-fails (live probe fix1: cart 1000 vs
                // order 0; get_item() reloads from DB and the
                // in-memory item cache keeps the old total).
                $args = ['variation' => $item['variation'] ?? []];
                if (isset($item['line_subtotal'], $item['line_total'])) {
                    $args['subtotal'] = (string) $item['line_subtotal'];
                    $args['total'] = (string) $item['line_total'];
                }
                $order->add_product(
                    $item['data'], (int) $item['quantity'], $args);
            }
            [$first, $last] = OrderInput::splitName((string) $data['name']);
            $address = [
                'first_name' => $first, 'last_name' => $last,
                'company' => '', 'address_1' => (string) $data['address'],
                'address_2' => '', 'city' => (string) $data['city'],
                'state' => (string) $data['province'],
                'postcode' => (string) $data['postcode'],
                'country' => 'IR',
                'email' => (string) $data['email'],
                'phone' => (string) $data['mobile'],
            ];
            $order->set_address($address, 'billing');
            $order->set_address($address, 'shipping');
            if ('' !== (string) $data['note']) {
                $order->set_customer_note((string) $data['note']);
            }
            $order->set_payment_method('jaam_awaiting_call');
            $order->set_payment_method_title('پرداخت پس از تماس');
            if (null !== $chosenRate) {
                $shippingItem = new \WC_Order_Item_Shipping();
                $shippingItem->set_method_title($chosenRate['label']);
                $shippingItem->set_method_id($chosenRate['method_id']);
                $shippingItem->set_instance_id($chosenRate['instance_id']);
                $shippingItem->set_total((string) $chosenRate['cost']);
                $shippingItem->set_taxes(['total' => $chosenRate['taxes']]);
                $order->add_item($shippingItem);
            }
            // Coupon + fee line items transfer from cart.
            $couponRows = [];
            foreach ($cart->get_applied_coupons() as $code) {
                $coupon = new \WC_Coupon($code);
                $discount = (float) $cart->get_coupon_discount_amount(
                    (string) $code, false);
                $couponItem = new \WC_Order_Item_Coupon();
                $couponItem->set_code((string) $code);
                $couponItem->set_discount((string) $discount);
                $couponItem->set_discount_tax((string)
                    $cart->get_coupon_discount_tax_amount((string) $code));
                $order->add_item($couponItem);
                $couponRows[] = [
                    'code' => (string) $code, 'discount' => $discount,
                    'seller' => CouponUsageGuard::isSellerCoupon($coupon),
                    'id' => (int) $coupon->get_id(),
                    'coupon' => $coupon,
                ];
            }
            foreach ($cart->get_fees() as $fee) {
                $feeItem = new \WC_Order_Item_Fee();
                $feeItem->set_name((string) $fee->name);
                $feeItem->set_amount((string) $fee->amount);
                $feeItem->set_total((string) $fee->total);
                $feeItem->set_tax_class((string) ($fee->tax_class ?? ''));
                $order->add_item($feeItem);
            }
            $expiryHours = StockReservation::expiryHours();
            $expiresAt = ReservationExpiry::expiresAt(time(), $expiryHours);
            $order->update_meta_data(
                OrderMeta::MODE, 'inquiry');
            $order->update_meta_data(
                OrderMeta::FIRST_EVENT_STATE, 'pending');
            $order->update_meta_data(
                StockReservation::META_EXPIRES_AT, (string) $expiresAt);
            if ($shippingUnknown) {
                $order->update_meta_data('_jaam_shipping_unknown', '1');
            }
            $order->calculate_totals();
            $order->save();
            // Discount-number lock (§4.1).
            if ([] !== $couponRows && !CouponUsageGuard::discountDriftOk(
                $cartDiscount, (float) $order->get_discount_total(),
                count($couponRows))) {
                throw new OrderAbort(422, 'coupon_invalid',
                    'مبلغ تخفیف تغییر کرده است؛ سبد را بازبینی کنید.',
                    ['reason' => 'invalid',
                     'cart_discount' => $cartDiscount,
                     'order_discount' => (float) $order->get_discount_total()]);
            }
            // Aggregate cap before publication.
            $aggregate = CouponUsageGuard::aggregateDecision(
                (float) $order->get_subtotal(), $couponRows);
            if (!$aggregate['ok']) {
                AuditLog::record('coupon_aggregate_rejected',
                    (int) $ctx['user_id'], [], 'order', $orderId);
                throw new OrderAbort(422, 'coupon_invalid',
                    CouponUsageGuard::aggregateMessage(),
                    ['reason' => 'aggregate_cap']);
            }
            // Step 2: tracking row + idempotency link.
            $code = TrackingCode::issue(
                $wpdb, $orderId, (string) $data['mobile']);
            if ('' === $code) {
                throw new OrderAbort(500, 'internal',
                    'ثبت سفارش انجام نشد؛ دوباره تلاش کنید.');
            }
            if (!self::linkIdempotency($wpdb, $ctx, $orderId,
                    TrackingCode::last4($code))) {
                // Claim row lost (phase6 fix2 #13): never
                // publish an order the idempotency record
                // cannot replay — discard and fail retryable.
                throw new OrderAbort(409, 'idempotency_in_progress',
                    'درخواست دیگری در حال پردازش است؛ دوباره تلاش کنید.');
            }
            // Step 3: reserve. Step 4: schedule expiry.
            StockReservation::reserve($order);
            ReservationExpiry::schedule($orderId, $expiresAt);
            // Step 5: coupon usage under lock, counted once.
            if ([] !== $couponRows) {
                $ids = array_column($couponRows, 'id');
                if (!CouponUsageGuard::acquireLocks($wpdb, $ids)) {
                    throw new OrderAbort(409, 'idempotency_in_progress',
                        'ثبت سفارش موقتاً ممکن نیست؛ دوباره تلاش کنید.');
                }
                try {
                    foreach ($couponRows as $row) {
                        self::assertCouponUsage(
                            $wpdb, $row, $data, $ctx, $orderId);
                    }
                    if (function_exists('wc_update_coupon_usage_counts')) {
                        wc_update_coupon_usage_counts($orderId);
                        $counted = true;
                    }
                } finally {
                    CouponUsageGuard::releaseLocks($wpdb, $ids);
                }
            }
            // Publication: ONE transition (dispatcher notifies).
            // The return is CHECKED (phase6 fix2 #14): Woo
            // swallows save Exceptions and returns false — an
            // unchecked false answered 201 for a lost
            // checkout-draft whose idempotency then completed.
            $published = $order->update_status(
                OrderStatusRegistrar::STATUS,
                'درخواست سفارش ثبت شد؛ در انتظار تماس و تأیید.');
            if (!$published
                && !self::freshIsPublished($orderId)) {
                throw new OrderAbort(500, 'internal',
                    'ثبت سفارش انجام نشد؛ دوباره تلاش کنید.');
            }
        } catch (OrderAbort $abort) {
            if (!self::discardDraft($wpdb, $order, $counted, $ctx)) {
                // Already published: never delete, never fail
                // the customer for a stored order (fix2 #14).
                return self::publishedResponse($wpdb, $ctx, $order, $code);
            }
            return self::fail($wpdb, $ctx, $abort->status,
                $abort->errorCode, $abort->getMessage(), null,
                $abort->details);
        } catch (\Throwable $e) {
            // An Error in a status hook AFTER the status was
            // saved lands here: the order is published and
            // must survive (fix2 #14).
            if (!self::discardDraft($wpdb, $order, $counted, $ctx)) {
                return self::publishedResponse($wpdb, $ctx, $order, $code);
            }
            $stock = str_contains(strtolower($e->getMessage()), 'stock');
            return self::fail($wpdb, $ctx,
                $stock ? 409 : 500,
                $stock ? 'insufficient_stock' : 'internal',
                $stock
                    ? 'موجودی یکی از اقلام کافی نیست.'
                    : 'ثبت سفارش انجام نشد؛ دوباره تلاش کنید.');
        }
        // Post-publication steps are idempotent and OUTSIDE
        // the discard boundary (phase6 fix1 #16): a failure
        // here never deletes a published order; the sweep
        // completes the idempotency record instead.
        try {
            self::clearCartWithMarker($orderId);
        } catch (\Throwable) {
            // Marker recovery on the next /orders request.
        }
        $dto = OrderDto::fromOrder(
            $order, $code, TrackingCode::last4($code), false);
        if (!self::completeIdempotency($wpdb, $ctx, $dto, $orderId)) {
            error_log('jaamstore order idempotency complete failed'
                . ' for order ' . $orderId);
        }
        return ['status' => 201, 'data' => $dto, 'error' => null];
    }

    /** Usage-limit check inside the coupon lock (§4.1). */
    private static function assertCouponUsage(
        object $wpdb,
        array $row,
        array $data,
        array $ctx,
        int $orderId = 0
    ): void {
        // Fresh read INSIDE the lock (phase6 fix1 #14): the
        // pre-lock object carries stale usage_count/used_by.
        $coupon = new \WC_Coupon((int) $row['id']);
        if (CouponUsageGuard::usageExceeded(
            $wpdb, $coupon, (int) $ctx['user_id'],
            (string) $data['mobile'], (string) $data['email'],
            $orderId)) {
            throw new OrderAbort(422, 'coupon_invalid',
                'سقف مصرف این کوپن تمام شده است.',
                ['reason' => 'usage_limit']);
        }
    }

    private static function couponReason(string $code, object $cart): string
    {
        $coupon = new \WC_Coupon($code);
        if ($coupon->get_id() <= 0) {
            return 'invalid';
        }
        $expires = $coupon->get_date_expires();
        if ($expires && $expires->getTimestamp() < time()) {
            return 'expired';
        }
        $limit = (int) $coupon->get_usage_limit();
        if ($limit > 0 && (int) $coupon->get_usage_count() >= $limit) {
            return 'usage_limit';
        }
        $minimum = (float) $coupon->get_minimum_amount();
        if ($minimum > 0 && (float) $cart->get_subtotal() < $minimum) {
            return 'minimum_not_met';
        }
        return 'invalid';
    }

    /**
     * Active awaiting orders + per-product qty for one mobile.
     *
     * @return array{0:int,1:array<int,int>}
     */
    private static function activeForMobile(
        object $wpdb,
        string $mobile
    ): array {
        if (!function_exists('wc_get_orders')) {
            return [0, []];
        }
        // Query by every written form of the mobile and page
        // through ALL matches (phase6 fix1 #14): the old
        // latest-50-awaiting scan let the cap be bypassed
        // under load and missed formatted numbers.
        $national = substr($mobile, 1);
        $forms = CouponUsageGuard::mobileForms($mobile);
        $seen = [];
        $count = 0;
        $qty = [];
        foreach ($forms as $form) {
            $page = 1;
            do {
                $orders = wc_get_orders([
                    'status' => [OrderStatusRegistrar::STATUS],
                    'billing_phone' => $form,
                    'limit' => 100,
                    'page' => $page,
                    'return' => 'objects',
                ]);
                foreach ((array) $orders as $order) {
                    $id = (int) $order->get_id();
                    if (isset($seen[$id])
                        || OrderInput::normalizeMobile(
                            (string) $order->get_billing_phone())
                            !== $mobile) {
                        continue;
                    }
                    $seen[$id] = true;
                    $count++;
                    foreach ($order->get_items() as $item) {
                        $pid = (int) $item->get_product_id();
                        $qty[$pid] = ($qty[$pid] ?? 0)
                            + (int) $item->get_quantity();
                    }
                }
                $page++;
            } while (100 === count((array) $orders));
        }
        return [$count, $qty];
    }

    private static function clearCartWithMarker(int $orderId): void
    {
        $cart = WC()->cart;
        $hash = method_exists($cart, 'get_cart_hash')
            ? (string) $cart->get_cart_hash() : '';
        if (WC()->session) {
            WC()->session->set('jaam_pending_cart_clear', [
                'order_id' => $orderId, 'cart_hash' => $hash,
            ]);
        }
        $cart->empty_cart();
        if (WC()->session) {
            WC()->session->set('jaam_pending_cart_clear', null);
        }
    }

    /** Crash recovery for the cart-clear marker (§4.1). */
    public static function recoverCartClear(): void
    {
        if (!function_exists('WC') || !WC() || !WC()->session
            || !WC()->cart) {
            return;
        }
        $marker = WC()->session->get('jaam_pending_cart_clear');
        if (!is_array($marker) || empty($marker['order_id'])) {
            return;
        }
        $order = function_exists('wc_get_order')
            ? wc_get_order((int) $marker['order_id']) : null;
        $hash = method_exists(WC()->cart, 'get_cart_hash')
            ? (string) WC()->cart->get_cart_hash() : '';
        if (is_object($order)
            && OrderStatusRegistrar::STATUS
                === (string) $order->get_status()
            && hash_equals((string) ($marker['cart_hash'] ?? ''), $hash)) {
            WC()->cart->empty_cart();
        }
        WC()->session->set('jaam_pending_cart_clear', null);
    }

    /** Fresh status is the published awaiting status. */
    private static function freshIsPublished(int $orderId): bool
    {
        $fresh = function_exists('wc_get_order')
            ? wc_get_order($orderId) : null;
        return is_object($fresh)
            && OrderStatusRegistrar::STATUS === (string) $fresh->get_status();
    }

    /**
     * Success response for an order that published despite a
     * throwable/false after the transition (fix2 #14): cart
     * clear + idempotency complete, exactly like the normal
     * post-publication path; the sweep is the backstop.
     */
    private static function publishedResponse(
        object $wpdb,
        array $ctx,
        object $order,
        string $code
    ): array {
        $orderId = (int) $order->get_id();
        try {
            self::clearCartWithMarker($orderId);
        } catch (\Throwable) {
        }
        $dto = OrderDto::fromOrder(
            $order, $code, TrackingCode::last4($code), false);
        if (!self::completeIdempotency($wpdb, $ctx, $dto, $orderId)) {
            error_log('jaamstore order idempotency complete failed'
                . ' for order ' . $orderId);
        }
        return ['status' => 201, 'data' => $dto, 'error' => null];
    }

    /**
     * Pre-publication failure cleanup; cart stays intact.
     * Returns false WITHOUT deleting when the fresh status
     * shows the order already published (phase6 fix2 #14):
     * compensating deletion of a published order is banned.
     */
    private static function discardDraft(
        object $wpdb,
        object $order,
        bool $couponCounted,
        ?array $ctx = null
    ): bool {
        $orderId = (int) $order->get_id();
        $fresh = function_exists('wc_get_order')
            ? wc_get_order($orderId) : null;
        $freshStatus = is_object($fresh)
            ? (string) $fresh->get_status()
            : (string) $order->get_status();
        if (!in_array($freshStatus,
                ['checkout-draft', 'cancelled', 'pending'], true)) {
            return false; // published (or moved on): keep it
        }
        try {
            StockReservation::release($order);
        } catch (\Throwable) {
        }
        ReservationExpiry::unschedule($orderId);
        TrackingCode::discard($wpdb, $orderId);
        if ($couponCounted) {
            // Cancel first so Woo returns coupon usage, then delete.
            $order->update_status('cancelled');
        }
        $order->delete(true);
        // Free the idempotency key bound to the deleted draft
        // (phase6 fix1 #10): retry executes fresh, no 24h 409.
        if (null !== $ctx && null !== self::$ownerToken) {
            $idem = new \JaamStoreCore\Session\IdempotencyStore($wpdb);
            if (!$idem->releaseDeletedOrder(
                    (string) $ctx['scope'],
                    (string) $ctx['idempotency_key'],
                    self::$ownerToken, $orderId)) {
                // Failure before the idempotency link (live
                // probe fix1): the claim is unlinked, so the
                // plain release frees it — otherwise the key
                // 409s until retention despite a terminal 422.
                $idem->release(
                    (string) $ctx['scope'],
                    (string) $ctx['idempotency_key'],
                    self::$ownerToken);
            }
            self::$ownerToken = null;
        }
        return true;
    }

    // --- Idempotency via Session IdempotencyStore (governing
    // jaam_idempotency; claim/replay/conflict/CAS takeover) ---

    private static ?string $ownerToken = null;

    private static function claimIdempotency(
        object $wpdb,
        array $ctx,
        array $body
    ): array {
        $key = (string) ($ctx['idempotency_key'] ?? '');
        if (!\JaamStoreCore\Session\IdempotencyStore::keyValid($key)) {
            return ['error' => self::error(400, 'validation_failed',
                'کلید یکتایی درخواست معتبر نیست.',
                ['idempotency_key' => 'UUID معتبر لازم است.'])];
        }
        $store = new \JaamStoreCore\Session\IdempotencyStore($wpdb);
        $claim = $store->claim(
            (string) $ctx['scope'], 'orders', $key,
            \JaamStoreCore\Session\IdempotencyStore::bodyHash($body));
        switch ($claim['outcome']) {
            case 'claimed':
                self::$ownerToken = $claim['owner'];
                return ['ok' => true];
            case 'replay':
                $data = is_array($claim['response'])
                    ? $claim['response'] : [];
                $data['code'] = null;
                $data['code_already_shown'] = true;
                $data['message_fa'] = 'سفارش قبلاً ثبت شده است.';
                return ['replay' => ['status' => 200, 'data' => $data,
                                     'error' => null]];
            case 'conflict':
                return ['error' => self::error(409,
                    'idempotency_conflict',
                    'این کلید با درخواست دیگری استفاده شده است.')];
            default:
                return ['error' => self::error(409,
                    'idempotency_in_progress',
                    'درخواست دیگری در حال پردازش است؛ دوباره تلاش کنید.',
                    null, ['retry_after' => 5])];
        }
    }

    /**
     * Link the draft to the claim mid-sequence (crash
     * replay). Owner+key, not scope (phase6 fix2 #13): a
     * login transfer during publication must not orphan
     * the link. False = claim lost, caller aborts.
     */
    private static function linkIdempotency(
        object $wpdb,
        array $ctx,
        int $orderId,
        string $last4
    ): bool {
        $table = (string) $wpdb->prefix . 'jaam_idempotency';
        $ok = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET order_id = %d, code_last4 = %s"
            . ' WHERE idempotency_key = %s AND owner_token = %s',
            $orderId, $last4,
            (string) $ctx['idempotency_key'],
            (string) self::$ownerToken
        ));
        return 1 === (int) $ok;
    }

    private static function completeIdempotency(
        object $wpdb,
        array $ctx,
        array $dto,
        int $orderId
    ): bool {
        $redacted = $dto;
        $redacted['code'] = null;
        $redacted['code_already_shown'] = true;
        $store = new \JaamStoreCore\Session\IdempotencyStore($wpdb);
        return $store->complete(
            (string) $ctx['scope'], (string) $ctx['idempotency_key'],
            (string) self::$ownerToken, $redacted,
            $orderId, (string) ($dto['code_last4'] ?? ''));
    }

    private static function releaseIdempotency(
        object $wpdb,
        array $ctx
    ): void {
        if (null === self::$ownerToken) {
            return;
        }
        $store = new \JaamStoreCore\Session\IdempotencyStore($wpdb);
        $store->release(
            (string) $ctx['scope'], (string) $ctx['idempotency_key'],
            self::$ownerToken);
        self::$ownerToken = null;
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s',
            str_split(bin2hex($bytes), 4));
    }

    private static function fail(
        object $wpdb,
        array $ctx,
        int $status,
        string $code,
        string $message,
        ?array $fields = null,
        ?array $details = null
    ): array {
        self::releaseIdempotency($wpdb, $ctx);
        return self::error($status, $code, $message, $fields, $details);
    }

    private static function error(
        int $status,
        string $code,
        string $message,
        ?array $fields = null,
        ?array $details = null
    ): array {
        $error = ['code' => $code, 'message_fa' => $message];
        if (null !== $fields) {
            $error['fields'] = $fields;
        }
        if (null !== $details) {
            $error['details'] = $details;
        }
        return ['status' => $status, 'data' => null, 'error' => $error];
    }
}

