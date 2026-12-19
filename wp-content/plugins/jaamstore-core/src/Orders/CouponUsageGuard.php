<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

use JaamStoreCore\Pricing\CouponCapGuard;
use JaamStoreCore\Roles\AuditLog;

/**
 * Coupon aggregate-cap + usage-limit enforcement at order time
 * (phase 6 doc 03 §4.1; status/coupon source is WooCommerce per
 * Reza's decision). One meaning on four surfaces — classic cart,
 * classic checkout, mode-1 POST /orders, Store API — always
 * coupon_invalid + details.reason=aggregate_cap with the phase-8
 * catalog message (never a second text here). Usage counting
 * for guests keys on normalized billing mobile (+ billing email
 * as second identity), never on customer_id=0, under the named
 * per-coupon lock in ascending id order.
 */
final class CouponUsageGuard
{
    /** Statuses whose coupon usage counts (§4.1). */
    public const COUNTED_STATUSES = [
        'pending', 'jaam-awaiting', 'on-hold', 'processing', 'completed',
    ];
    /** Message key in the phase-8 catalog; text lives there. */
    public const AGGREGATE_MESSAGE_KEY = 'coupon_aggregate_cap';

    private static ?string $pendingAggregateCode = null;
    /** @var list<string> locks held by classic checkout */
    private static array $heldLocks = [];

    public static function register(): void
    {
        if (!function_exists('add_filter')) {
            return;
        }
        // Classic cart/checkout + Store API cart share these.
        add_filter('woocommerce_coupon_is_valid',
            [self::class, 'couponIsValid'], 10, 3);
        add_filter('woocommerce_coupon_error',
            [self::class, 'couponError'], 10, 3);
        // Mode-2 classic checkout: lock before order creation,
        // release after creation / on error / shutdown.
        add_action('woocommerce_checkout_process',
            [self::class, 'checkoutProcess']);
        add_action('woocommerce_checkout_order_created',
            [self::class, 'checkoutOrderCreated']);
        // Store API: lock only on final POST checkout update,
        // release on order_processed (after pending transition,
        // before gateway), shutdown backstop (§4.1).
        add_action('woocommerce_store_api_checkout_update_order_from_request',
            [self::class, 'storeApiUpdateOrder'], 5, 2);
        add_action('woocommerce_store_api_checkout_order_processed',
            [self::class, 'storeApiOrderProcessed']);
        // REST coupon save guard: pre-insert, WP_Error = zero change.
        add_filter('woocommerce_rest_pre_insert_shop_coupon_object',
            [self::class, 'restPreInsertCoupon'], 10, 2);
        register_shutdown_function([self::class, 'releaseHeldLocks']);
    }

    /**
     * Aggregate decision over an order/cart snapshot.
     *
     * @param list<array{code:string,discount:float,seller:bool}> $coupons
     * @return array{ok:bool,error:?string,reason:?string}
     */
    public static function aggregateDecision(
        float $itemsSubtotal,
        array $coupons,
        ?float $capPercent = null
    ): array {
        $discount = 0.0;
        $hasSeller = false;
        foreach ($coupons as $coupon) {
            $discount += max(0.0, (float) ($coupon['discount'] ?? 0));
            $hasSeller = $hasSeller || !empty($coupon['seller']);
        }
        $cap = $capPercent ?? CouponCapGuard::adminCouponCapPercent();
        return CouponCapGuard::validateAggregate(
            $itemsSubtotal, $discount, $hasSeller, $cap);
    }

    /** Discount-number lock after calculate_totals (§4.1): >1 Toman/coupon drift rejects. */
    public static function discountDriftOk(
        float $cartDiscount,
        float $orderDiscount,
        int $couponCount
    ): bool {
        return abs($orderDiscount - $cartDiscount)
            <= max(1, $couponCount) * 1.0;
    }

    /**
     * Guest per-user identity set: normalized mobile, plus
     * lowercased billing email when present. Either hitting the
     * cap rejects.
     *
     * @return list<string>
     */
    public static function guestIdentities(
        string $mobile,
        string $email
    ): array {
        $ids = [];
        $normalized = OrderInput::normalizeMobile($mobile);
        if ('' !== $normalized) {
            $ids[] = 'mobile:' . $normalized;
        }
        $email = strtolower(trim($email));
        if ('' !== $email) {
            $ids[] = 'email:' . $email;
        }
        return $ids;
    }

    /**
     * Count prior usage of a coupon code by one identity over
     * counted statuses, through the WooCommerce order API only
     * (T09: no direct order-table queries in core). Matching is
     * on the normalized coupon code in the order coupon line
     * item, so delete+recreate of the same code never wipes
     * history. Mobile identity queries every written form of
     * the normalized number and re-verifies normalization on
     * each returned order. Fail-closed when Woo is unavailable.
     * ($wpdb/$hpos kept for caller compatibility, unused.)
     */
    public static function countGuestUsage(
        object $wpdb,
        string $couponCode,
        string $identity,
        bool $hpos
    ): int {
        if (!function_exists('wc_get_orders')) {
            return PHP_INT_MAX;
        }
        $base = ['status' => self::COUNTED_STATUSES, 'limit' => -1,
                 'return' => 'objects'];
        $orders = [];
        if (str_starts_with($identity, 'mobile:')) {
            $mobile = substr($identity, 7);
            $national = substr($mobile, 1);
            foreach ([$mobile, '+98' . $national, '0098' . $national,
                      '98' . $national] as $form) {
                foreach ((array) wc_get_orders(
                    $base + ['billing_phone' => $form]) as $order) {
                    if (is_object($order)) {
                        $orders[(int) $order->get_id()] = $order;
                    }
                }
            }
            $orders = array_filter($orders, static fn ($order): bool =>
                OrderInput::normalizeMobile(
                    (string) $order->get_billing_phone()) === $mobile);
        } else {
            $email = substr($identity, 6);
            foreach ((array) wc_get_orders(
                $base + ['billing_email' => $email]) as $order) {
                if (is_object($order)
                    && strtolower(trim((string)
                        $order->get_billing_email())) === $email) {
                    $orders[(int) $order->get_id()] = $order;
                }
            }
        }
        $count = 0;
        foreach ($orders as $order) {
            foreach ((array) $order->get_items('coupon') as $item) {
                if (strtolower(trim((string) $item->get_code()))
                    === strtolower(trim($couponCode))) {
                    $count++;
                    break;
                }
            }
        }
        return $count;
    }

    /**
     * Acquire named coupon locks ascending; false = retryable
     * failure, never publish uncounted.
     *
     * @param list<int> $couponIds
     */
    public static function acquireLocks(object $wpdb, array $couponIds): bool
    {
        $ids = array_values(array_unique(array_map('intval', $couponIds)));
        sort($ids);
        foreach ($ids as $id) {
            $got = $wpdb->get_var($wpdb->prepare(
                "SELECT GET_LOCK(%s, 10)", 'jaam_coupon_' . $id));
            if (1 !== (int) $got) {
                self::releaseLocks($wpdb, $ids);
                return false;
            }
            self::$heldLocks[] = 'jaam_coupon_' . $id;
        }
        return true;
    }

    /** @param list<int> $couponIds */
    public static function releaseLocks(object $wpdb, array $couponIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $couponIds)));
        rsort($ids);
        foreach ($ids as $id) {
            $name = 'jaam_coupon_' . $id;
            $wpdb->query($wpdb->prepare(
                'SELECT RELEASE_LOCK(%s)', $name));
            self::$heldLocks = array_values(array_diff(
                self::$heldLocks, [$name]));
        }
    }

    public static function releaseHeldLocks(): void
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb)) {
            return;
        }
        foreach (array_reverse(self::$heldLocks) as $name) {
            $wpdb->query($wpdb->prepare(
                'SELECT RELEASE_LOCK(%s)', $name));
        }
        self::$heldLocks = [];
    }

    /** Seller-stamped? Coupon meta written by phase-2 guard. */
    public static function isSellerCoupon(object $coupon): bool
    {
        if (method_exists($coupon, 'get_meta')) {
            return '1' === (string) $coupon->get_meta('_jaam_seller_coupon')
                || 'yes' === (string) $coupon->get_meta('_jaam_seller_coupon');
        }
        return false;
    }

    /**
     * woocommerce_coupon_is_valid (bool only): aggregate breach
     * records the reason so woocommerce_coupon_error can answer
     * with the catalog message, not generic "invalid".
     */
    public static function couponIsValid($valid, $coupon = null, $discounts = null)
    {
        if (!$valid || !is_object($coupon)
            || !function_exists('WC') || !WC() || !WC()->cart) {
            return $valid;
        }
        $cart = WC()->cart;
        $coupons = [];
        foreach ((array) $cart->get_applied_coupons() as $code) {
            $applied = new \WC_Coupon($code);
            $coupons[] = [
                'code' => (string) $code,
                'discount' => (float) $cart->get_coupon_discount_amount(
                    (string) $code, false),
                'seller' => self::isSellerCoupon($applied),
            ];
        }
        // Prospective: this coupon's estimated discount counts too.
        $already = array_column($coupons, 'code');
        if (!in_array($coupon->get_code(), $already, true)) {
            $coupons[] = [
                'code' => (string) $coupon->get_code(),
                'discount' => CouponCapGuard::estimateDiscount(
                    (string) $coupon->get_discount_type(),
                    (float) $coupon->get_amount(),
                    (float) $cart->get_subtotal()),
                'seller' => self::isSellerCoupon($coupon),
            ];
        }
        $decision = self::aggregateDecision(
            (float) $cart->get_subtotal(), $coupons);
        if (!$decision['ok']) {
            self::$pendingAggregateCode = (string) $coupon->get_code();
            AuditLog::record('coupon_aggregate_rejected',
                function_exists('get_current_user_id')
                    ? (int) get_current_user_id() : 0,
                ['code' => (string) $coupon->get_code()],
                'coupon', (int) $coupon->get_id());
            return false;
        }
        return $valid;
    }

    /** Catalog message for an aggregate rejection in this request. */
    public static function couponError($message, $errorCode = 0, $coupon = null)
    {
        if (is_object($coupon) && null !== self::$pendingAggregateCode
            && (string) $coupon->get_code() === self::$pendingAggregateCode) {
            self::$pendingAggregateCode = null;
            return self::aggregateMessage();
        }
        return $message;
    }

    /** Phase-8 catalog text via filter; fallback is explicit. */
    public static function aggregateMessage(): string
    {
        $message = function_exists('apply_filters')
            ? apply_filters('jaam_catalog_message',
                '', self::AGGREGATE_MESSAGE_KEY)
            : '';
        return is_string($message) && '' !== $message
            ? $message
            : 'مجموع تخفیف کوپن‌ها از سقف مجاز فروشگاه بیشتر است.';
    }

    /** Mode-2: lock cart coupons before order creation. */
    public static function checkoutProcess(): void
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !function_exists('WC')
            || !WC() || !WC()->cart) {
            return;
        }
        $ids = [];
        foreach ((array) WC()->cart->get_applied_coupons() as $code) {
            $coupon = new \WC_Coupon($code);
            if ($coupon->get_id() > 0) {
                $ids[] = (int) $coupon->get_id();
            }
        }
        if ([] !== $ids && !self::acquireLocks($wpdb, $ids)) {
            if (function_exists('wc_add_notice')) {
                wc_add_notice(
                    'ثبت سفارش موقتاً ممکن نیست؛ دوباره تلاش کنید.',
                    'error');
            }
        }
    }

    public static function checkoutOrderCreated($order = null): void
    {
        self::releaseHeldLocks();
    }

    /**
     * Store API final POST: lock + aggregate/usage check with the
     * order's billing identity; reject via RouteException
     * coupon_invalid. PUT draft updates never reach here.
     */
    public static function storeApiUpdateOrder($order = null, $request = null): void
    {
        if (!is_object($order)) {
            return;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $coupons = [];
        $ids = [];
        foreach ($order->get_coupon_codes() as $code) {
            $coupon = new \WC_Coupon($code);
            $ids[] = (int) $coupon->get_id();
            $coupons[] = ['code' => (string) $code, 'discount' => 0.0,
                          'seller' => self::isSellerCoupon($coupon)];
        }
        if ([] === $coupons) {
            return;
        }
        foreach ($order->get_items('coupon') as $item) {
            foreach ($coupons as $i => $row) {
                if (strtolower($row['code'])
                    === strtolower((string) $item->get_code())) {
                    $coupons[$i]['discount'] = (float) $item->get_discount();
                }
            }
        }
        if (is_object($wpdb) && !self::acquireLocks($wpdb, $ids)) {
            self::storeApiReject('ثبت سفارش موقتاً ممکن نیست؛ دوباره تلاش کنید.');
        }
        $decision = self::aggregateDecision(
            (float) $order->get_subtotal(), $coupons);
        if (!$decision['ok']) {
            self::releaseHeldLocks();
            AuditLog::record('coupon_aggregate_rejected',
                (int) $order->get_customer_id(), [],
                'order', (int) $order->get_id());
            self::storeApiReject(self::aggregateMessage());
        }
    }

    public static function storeApiOrderProcessed($order = null): void
    {
        self::releaseHeldLocks();
    }

    private static function storeApiReject(string $message): void
    {
        $class = 'Automattic\\WooCommerce\\StoreApi\\Exceptions\\RouteException';
        if (class_exists($class)) {
            throw new $class('coupon_invalid', $message, 422);
        }
        throw new \RuntimeException($message);
    }

    /**
     * REST coupon save: seller cap via pre-insert filter;
     * WP_Error return = zero-change rejection (§4.1).
     *
     * @param mixed $coupon WC_Coupon being inserted
     * @return mixed
     */
    public static function restPreInsertCoupon($coupon, $request = null)
    {
        if (!is_object($coupon) || !function_exists('current_user_can')
            || current_user_can('manage_options')) {
            return $coupon;
        }
        $expires = $coupon->get_date_expires();
        $result = CouponCapGuard::validateSellerCoupon([
            'discount_type' => (string) $coupon->get_discount_type(),
            'amount' => (float) $coupon->get_amount(),
            'minimum_amount' => (float) $coupon->get_minimum_amount(),
            'free_shipping' => (bool) $coupon->get_free_shipping(),
            'expiry_days_from_creation' => $expires
                ? max(0, (int) ceil(
                    ($expires->getTimestamp() - time()) / 86400))
                : null,
            'usage_limit' => $coupon->get_usage_limit() ?: null,
            'usage_limit_per_user' =>
                $coupon->get_usage_limit_per_user() ?: null,
        ]);
        if (!empty($result['ok'])) {
            // Every seller save stamps + forces individual_use.
            $coupon->update_meta_data('_jaam_seller_coupon', 'yes');
            $coupon->set_individual_use(true);
        }
        if (empty($result['ok']) && class_exists('WP_Error')) {
            AuditLog::record('coupon_cap_rejected',
                (int) get_current_user_id(),
                ['code' => (string) $coupon->get_code()], 'coupon', 0);
            return new \WP_Error('coupon_cap_exceeded',
                'کوپن از سقف مجاز فروشنده بیشتر است.',
                ['status' => 422, 'details' => ['reason' => 'seller_cap']]);
        }
        return $coupon;
    }
}
