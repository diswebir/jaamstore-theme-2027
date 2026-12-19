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
        // Normalize billing_phone at write time on EVERY
        // surface (phase6 fix2 #12): classic posted data plus
        // the universal before-save hook, which covers Store
        // API, wc/v1-3 REST (incl. batch), admin manual orders
        // and mode-1 alike — a raw "(0912) 345-6789" stored by
        // any of them was invisible to identity counting.
        add_filter('woocommerce_checkout_posted_data',
            [self::class, 'normalizePostedPhone']);
        add_action('woocommerce_before_order_object_save',
            [self::class, 'normalizeOrderPhone']);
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
     * Every plausible written form of a normalized mobile
     * (phase6 fix1 #14): prefixes, space/dash grouping and
     * Persian/Arabic digits — the forms mode-2 checkout and
     * manual orders actually store in billing_phone.
     *
     * @return list<string>
     */
    public static function mobileForms(string $mobile): array
    {
        $mobile = OrderInput::normalizeMobile($mobile);
        if ('' === $mobile) {
            return [];
        }
        $national = substr($mobile, 1); // 9xxxxxxxxx
        // Every grouping normalizeMobile equates that a human
        // or another surface plausibly writes (phase6 fix2
        // #12): prefixes 0/+98/0098/98, space/dash grouping in
        // 4-3-4 / 3-3-4 / 4-2-2-3 / ungrouped tails, parenthesised
        // head, Persian/Arabic digits. Write-time normalization
        // (normalizeOrderPhone) makes new rows canonical; this
        // set covers rows written before it / outside Woo.
        $g434 = substr($mobile, 0, 4) . '%s' . substr($mobile, 4, 3)
            . '%s' . substr($mobile, 7);
        $n334 = substr($national, 0, 3) . '%s' . substr($national, 3, 3)
            . '%s' . substr($national, 6);
        $forms = [$mobile, '+98' . $national, '0098' . $national,
                  '98' . $national];
        // Woo-allowed separators (fix3 #6, '+' fix4 #1): legacy
        // rows stored dotted/slashed/mid-plus count too.
        foreach ([' ', '-', '.', '/', '_', '#', "\t", '+'] as $sep) {
            $forms[] = sprintf($g434, $sep, $sep);
            $forms[] = substr($mobile, 0, 4) . $sep
                . substr($mobile, 4, 2) . $sep
                . substr($mobile, 6, 2) . $sep . substr($mobile, 8);
            $forms[] = substr($mobile, 0, 4) . $sep . substr($mobile, 4);
            $forms[] = substr($mobile, 0, 7) . $sep . substr($mobile, 7);
            foreach (['+98', '0098', '98'] as $prefix) {
                $forms[] = $prefix . $sep . sprintf($n334, $sep, $sep);
                $forms[] = $prefix . $sep . $national;
            }
        }
        // Non-prefix '+' legacy rows (fix4 #1).
        array_push($forms, '+' . $mobile, $mobile . '+',
            '++98' . $national, '+98+' . $national,
            '0098+' . $national);
        $forms[] = '(' . substr($mobile, 0, 4) . ') '
            . substr($mobile, 4, 3) . '-' . substr($mobile, 7);
        $forms[] = '(' . substr($mobile, 0, 4) . ') '
            . substr($mobile, 4, 3) . ' ' . substr($mobile, 7);
        $forms[] = '(' . substr($mobile, 0, 4) . ')' . substr($mobile, 4);
        $forms[] = '(+98) ' . sprintf($n334, ' ', ' ');
        $forms[] = '+98 (' . substr($national, 0, 3) . ') '
            . substr($national, 3, 3) . '-' . substr($national, 6);
        $fa = ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵',
               '6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'];
        $ar = ['0'=>'٠','1'=>'١','2'=>'٢','3'=>'٣','4'=>'٤','5'=>'٥',
               '6'=>'٦','7'=>'٧','8'=>'٨','9'=>'٩'];
        foreach ([$mobile, sprintf($g434, ' ', ' '),
                  '+98 ' . sprintf($n334, ' ', ' ')] as $form) {
            $forms[] = strtr($form, $fa);
            $forms[] = strtr($form, $ar);
        }
        return array_values(array_unique($forms));
    }

    /**
     * Count prior usage of a coupon code by one identity over
     * counted statuses, through the WooCommerce order API only
     * (T09: no direct order-table queries in core). Paginated
     * (never limit=-1 under the coupon lock, phase6 fix1 #14)
     * and stops as soon as $cap is reached. Mobile identity
     * queries every written form and re-verifies normalization
     * on each returned order. Fail-closed without Woo.
     * ($wpdb/$hpos kept for caller compatibility, unused.)
     */
    public static function countGuestUsage(
        object $wpdb,
        string $couponCode,
        string $identity,
        bool $hpos,
        int $cap = PHP_INT_MAX,
        int $excludeOrderId = 0
    ): int {
        if (!function_exists('wc_get_orders')) {
            return PHP_INT_MAX;
        }
        $base = ['status' => self::COUNTED_STATUSES,
                 'limit' => 100, 'return' => 'objects'];
        $queries = [];
        if (str_starts_with($identity, 'mobile:')) {
            $mobile = substr($identity, 7);
            foreach (self::mobileForms($mobile) as $form) {
                $queries[] = ['billing_phone' => $form];
            }
            $matches = static fn ($order): bool =>
                OrderInput::normalizeMobile(
                    (string) $order->get_billing_phone()) === $mobile;
        } else {
            $email = substr($identity, 6);
            $queries[] = ['billing_email' => $email];
            $matches = static fn ($order): bool =>
                strtolower(trim((string)
                    $order->get_billing_email())) === $email;
        }
        $seen = [];
        $count = 0;
        foreach ($queries as $query) {
            $page = 1;
            do {
                $orders = (array) wc_get_orders(
                    $base + $query + ['page' => $page]);
                foreach ($orders as $order) {
                    if (!is_object($order)) {
                        continue;
                    }
                    $id = (int) $order->get_id();
                    if (isset($seen[$id]) || $id === $excludeOrderId
                        || !$matches($order)) {
                        continue;
                    }
                    $seen[$id] = true;
                    foreach ((array) $order->get_items('coupon')
                             as $item) {
                        if (strtolower(trim((string) $item->get_code()))
                            === strtolower(trim($couponCode))) {
                            $count++;
                            if ($count >= $cap) {
                                return $count;
                            }
                            break;
                        }
                    }
                }
                $page++;
            } while (100 === count($orders));
        }
        return $count;
    }

    /**
     * Usage-limit verdict for one coupon + identity, fresh
     * coupon object assumed (caller re-reads inside the lock).
     * Shared by mode-1, mode-2 classic and Store API so the
     * guest-mobile rule has one meaning (phase6 fix1 #14).
     */
    public static function usageExceeded(
        object $wpdb,
        object $coupon,
        int $userId,
        string $mobile,
        string $email,
        int $excludeOrderId = 0
    ): bool {
        // Self-exclusion in EVERY branch (phase6 fix2 #11):
        // when the excluded order's usage is already recorded
        // (crash after wc_update_coupon_usage_counts, sweep
        // recount), its own count must not cancel it. A
        // prospective order (Store API draft, not yet recorded)
        // subtracts nothing.
        $selfCounted = self::selfUsageRecorded($coupon, $excludeOrderId)
            ? 1 : 0;
        $limit = (int) $coupon->get_usage_limit();
        if ($limit > 0
            && (int) $coupon->get_usage_count() - $selfCounted >= $limit) {
            return true;
        }
        $perUser = (int) $coupon->get_usage_limit_per_user();
        if ($perUser <= 0) {
            return false;
        }
        if ($userId > 0) {
            // used_by holds user ids AND billing emails; both
            // are this person's record (phase6 fix2 #11).
            $emailKey = strtolower(trim($email));
            $used = count(array_filter(
                (array) $coupon->get_used_by(),
                static fn ($id): bool => (int) $id === $userId
                    || ('' !== $emailKey
                        && strtolower(trim((string) $id)) === $emailKey)));
            if ($used - $selfCounted >= $perUser) {
                return true;
            }
        }
        // Mobile/email identity counts for logged-in users too
        // (phase6 fix2 #11): a fresh account with the same
        // mobile must not repeat a once-per-user coupon the
        // guest identity already consumed.
        $hpos = function_exists('get_option')
            && 'yes' === get_option(
                'woocommerce_custom_orders_table_enabled');
        foreach (self::guestIdentities($mobile, $email) as $identity) {
            if (self::countGuestUsage(
                $wpdb, (string) $coupon->get_code(), $identity,
                $hpos, $perUser, $excludeOrderId) >= $perUser) {
                return true;
            }
        }
        return false;
    }

    /**
     * True when $excludeOrderId already carries this coupon
     * AND Woo recorded its usage counts (order prop
     * recorded_coupon_usage_counts), so global/per-user
     * counters already include it exactly once.
     */
    private static function selfUsageRecorded(
        object $coupon,
        int $excludeOrderId
    ): bool {
        if ($excludeOrderId <= 0 || !function_exists('wc_get_order')) {
            return false;
        }
        $order = wc_get_order($excludeOrderId);
        if (!is_object($order)
            || !method_exists($order, 'get_recorded_coupon_usage_counts')
            || !$order->get_recorded_coupon_usage_counts()) {
            return false;
        }
        $code = strtolower(trim((string) $coupon->get_code()));
        foreach ((array) $order->get_items('coupon') as $item) {
            if (strtolower(trim((string) $item->get_code())) === $code) {
                return true;
            }
        }
        return false;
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

    /** woocommerce_checkout_posted_data: canonical mobile. */
    public static function normalizePostedPhone($data)
    {
        if (is_array($data) && !empty($data['billing_phone'])) {
            $normalized = OrderInput::normalizeMobile(
                (string) $data['billing_phone']);
            if ('' !== $normalized) {
                $data['billing_phone'] = $normalized;
            }
        }
        return $data;
    }

    /**
     * woocommerce_before_order_object_save: canonical
     * billing_phone on every write path (phase6 fix2 #12).
     * Only a valid Iranian mobile is rewritten; anything else
     * (landline, foreign) is stored as sent.
     */
    public static function normalizeOrderPhone($order = null): void
    {
        if (!is_object($order)
            || !method_exists($order, 'get_billing_phone')) {
            return;
        }
        $raw = (string) $order->get_billing_phone();
        $normalized = OrderInput::normalizeMobile($raw);
        if ('' !== $normalized && $normalized !== $raw) {
            $order->set_billing_phone($normalized);
        }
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
        if ([] === $ids) {
            return;
        }
        if (!self::acquireLocks($wpdb, $ids)) {
            if (function_exists('wc_add_notice')) {
                wc_add_notice(
                    'ثبت سفارش موقتاً ممکن نیست؛ دوباره تلاش کنید.',
                    'error');
            }
            return;
        }
        // Guest-mobile usage check inside the lock (phase6
        // fix1 #14): Woo's native hold keys on email/user
        // only, so a second email with the same mobile
        // re-used a one-time coupon in mode 2.
        $mobile = isset($_POST['billing_phone'])
            ? (string) wp_unslash($_POST['billing_phone']) : '';
        $email = isset($_POST['billing_email'])
            ? (string) wp_unslash($_POST['billing_email']) : '';
        $userId = function_exists('get_current_user_id')
            ? (int) get_current_user_id() : 0;
        foreach ($ids as $id) {
            $fresh = new \WC_Coupon($id); // fresh inside lock
            if (self::usageExceeded(
                $wpdb, $fresh, $userId, $mobile, $email)) {
                if (function_exists('wc_add_notice')) {
                    wc_add_notice(
                        'سقف مصرف این کوپن برای شما تمام شده است.',
                        'error');
                }
                return; // locks released on order_created/shutdown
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
        // Store API phone canonical before identity counting
        // and before the order is saved (phase6 fix2 #12);
        // runs even with no coupon so the stored row is
        // canonical for the active-order cap too.
        self::normalizeOrderPhone($order);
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
        // Guest-mobile usage inside the lock (phase6 fix1 #14).
        if (is_object($wpdb)) {
            foreach ($ids as $id) {
                if ($id <= 0) {
                    continue;
                }
                $fresh = new \WC_Coupon($id);
                if (self::usageExceeded(
                    $wpdb, $fresh, (int) $order->get_customer_id(),
                    (string) $order->get_billing_phone(),
                    (string) $order->get_billing_email(),
                    (int) $order->get_id())) {
                    self::releaseHeldLocks();
                    self::storeApiReject(
                        'سقف مصرف این کوپن برای شما تمام شده است.');
                }
            }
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
