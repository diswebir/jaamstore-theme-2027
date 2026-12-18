<?php
declare(strict_types=1);

namespace JaamStoreCore\Roles;

/**
 * Meta-cap mechanism + refund gate + auth surface (JS-P2-T55,
 * plan 02/01 §7.1; fix round 1 security S1 / wp-woo #3).
 *
 * The closed native-cap list alone is half a mechanism: this
 * guard scopes it. Seller = jaam_shop_manager role holder without
 * manage_options. Administrators and other roles pass through
 * unchanged (their own caps decide), except the refund gate,
 * which only jaam_refund_orders passes, on every named surface:
 * native AJAX (priority 0, before Woo), REST create/delete
 * refund + status-to-refunded (rest_pre_dispatch), admin order
 * actions / bulk / manual status change (admin_init 0).
 *
 * Also: application passwords off for the seller (existing ones
 * revoked on role grant, audited), XML-RPC off site-wide,
 * password-reset rate limit 3/hour per resolved account and per
 * IP with an identical response, product-review-only comment
 * scoping (list, REST, counts, feed, column), product
 * trash/restore audit with permanent-delete backstops
 * (pre_delete_post / pre_delete_comment).
 */
final class MetaCapGuard
{
    public const FAQ_TEMPLATE = 'template-faq.php';
    public const LICENSES_TEMPLATE = 'template-licenses.php';
    public const TERMS_TEMPLATE = 'template-terms.php';
    public const CONTACT_TEMPLATE = 'template-contact.php';
    public const RESET_LIMIT = 3;
    public const BULK_TRASH_CONFIRM_OVER = 10;

    private static bool $resetBlocked = false;

    /**
     * Order ids (or batch update indexes) whose coupon_lines
     * were an echo of the persisted coupons in this request.
     * WP_REST_Request::sanitize_params() runs AFTER
     * rest_pre_dispatch and restores the schema default []
     * for a nulled coupon_lines, which Woo then reads as
     * "remove every coupon" — so the echo is stripped again
     * at rest_dispatch_request (after sanitize, before the
     * handler) via offsetUnset. Live-found fix round 4 E.
     *
     * Fix round 5: value is spl_object_id() of the ONE
     * request that registered the strip; a different
     * dispatch in the same process never inherits it, and
     * rest_post_dispatch clears leftovers.
     *
     * @var array<string,int>
     */
    private static array $couponEchoStrips = [];

    public static function register(): void
    {
        if (!function_exists('add_filter')) {
            return;
        }
        add_filter('map_meta_cap', [self::class, 'mapMetaCap'], 10, 4);
        add_filter('pre_delete_post', [self::class, 'preDeletePost'], 10, 3);
        add_filter('pre_delete_comment', [self::class, 'preDeleteComment'], 10, 2);
        add_filter('pre_trash_post', [self::class, 'preTrashPost'], 10, 2);
        add_filter('pre_untrash_post', [self::class, 'preUntrashPost'], 10, 2);
        // Refund gate on every named surface (§7.1).
        add_action('wp_ajax_woocommerce_refund_line_items', [self::class, 'guardRefundAjax'], 0);
        // Fix round 5 (security 3.1): deleting the refund
        // RECORD is the same ruling as creating one. Woo's
        // delete_refund AJAX needs only edit_shop_orders +
        // the order-item nonce the seller already has, and
        // guardRefundAdmin never fires without an order
        // surface in the request. Priority 0, canRefund(),
        // audited, before Woo touches the refund row. Order
        // notes are the operational audit trail: deleting
        // one is refund-cap only and audited either way.
        add_action('wp_ajax_woocommerce_delete_refund',
            [self::class, 'guardDeleteRefundAjax'], 0);
        add_action('wp_ajax_woocommerce_delete_order_note',
            [self::class, 'guardDeleteOrderNoteAjax'], 0);
        // Order custom-fields meta (fix round 5, security
        // 3.4): Woo's handle_metadata_changes has no
        // protected-key check on the order form save, and
        // the add/delete-meta AJAX is unaudited.
        add_action('wp_ajax_woocommerce_order_add_meta',
            [self::class, 'guardOrderMetaAjax'], 0);
        add_action('wp_ajax_woocommerce_order_delete_meta',
            [self::class, 'guardOrderMetaAjax'], 0);
        add_action('woocommerce_process_shop_order_meta',
            [self::class, 'guardOrderMetaForm'], 0, 2);
        add_filter('rest_pre_dispatch', [self::class, 'guardRefundRest'], 10, 3);
        add_filter('rest_dispatch_request', [self::class, 'stripCouponEcho'], 10, 4);
        add_filter('rest_post_dispatch',
            [self::class, 'clearCouponEchoStrips'], 10, 3);
        add_action('admin_init', [self::class, 'guardRefundAdmin'], 0);
        // Fix round 2 (security T1): defence in depth at the Woo
        // layer, so a surface nobody named (orders/batch was one)
        // still cannot refund. woocommerce_create_refund fires
        // before the refund is saved, inside wc_create_refund's
        // try/catch — throwing aborts creation with a WP_Error.
        // A status change to refunded is already persisted when
        // the transition action fires, so that backstop reverts.
        // System actors (gateway webhook, cron: no logged-in user)
        // are not the seller and pass; any logged-in user without
        // jaam_refund_orders is refused/reverted + audited.
        add_action('woocommerce_create_refund', [self::class, 'guardCreateRefund'], 0, 2);
        add_action('woocommerce_order_status_changed', [self::class, 'guardStatusRefunded'], 0, 4);
        // Negative order fee via admin AJAX is a discount/refund
        // by another name (same ruling as REST fee_lines).
        add_action('wp_ajax_woocommerce_add_order_fee', [self::class, 'guardNegativeFeeAjax'], 0);
        // Fix round 3 (security §3.1): paid-order money reduction
        // gate at the Woo layer. Any save of an already-paid order
        // by a logged-in user without jaam_refund_orders whose
        // after-total (order total prop AND item-computed total)
        // drops below the persisted before-total is refused
        // before anything persists — comma/space fee, line-total
        // cut, quantity zero, admin coupon on a paid order and
        // shipping cut are all the same economic refund. Unpaid
        // order management is untouched; system actors (gateway
        // webhook/cron, no logged-in user) pass.
        add_action('woocommerce_before_order_object_save',
            [self::class, 'guardPaidOrderSave'], 0, 1);
        // Fix round 4 (security §3.1, the round's largest
        // deduction): the order-save gate cannot see direct
        // order-ITEM writes. Woo's admin item AJAX deletes /
        // saves items (and restores stock) BEFORE any order
        // save, so a seller removed or cut a paid line item in
        // the DB while only the total prop was rescued. Item
        // gate, three layers, all BEFORE persistence:
        //  1. priority-0 pre-check on every Woo order-item AJAX
        //     endpoint (before Woo's own handler, nonce/cap
        //     checks included — a blocked attempt changes
        //     nothing, not even stock or an order note);
        //  2. Woo-layer hooks for non-AJAX callers:
        //     woocommerce_before_save_order_items (wc_save_order_
        //     items, incl. calc_line_taxes' save-first),
        //     woocommerce_before_delete_order_item +
        //     woocommerce_pre_delete_order_item (wc_delete_order_
        //     item / $item->delete()), and
        //     woocommerce_before_order_item_object_save (every
        //     $item->save(), incl. add_item fee creation);
        //  3. woocommerce_order_applied_coupon, which fires
        //     inside apply_coupon() BEFORE the order save and
        //     BEFORE increase_usage_count() — throwing there is
        //     what stops a paid-order coupon attempt from
        //     burning the admin coupon's usage count (§3.4).
        // Unpaid orders, jaam_refund_orders holders and system
        // actors (no logged-in user) pass untouched, exactly
        // like the order-save gate.
        foreach (['remove_order_item', 'save_order_items',
                  'add_coupon_discount', 'remove_order_tax',
                  'calc_line_taxes', 'add_order_item',
                  'add_order_shipping', 'add_order_tax',
                  'remove_order_coupon', 'mark_order_status'] as $itemAjax) {
            add_action('wp_ajax_woocommerce_' . $itemAjax,
                [self::class, 'guardOrderItemAjax'], 0);
        }
        add_action('woocommerce_before_save_order_items',
            [self::class, 'guardBeforeSaveOrderItems'], 0, 2);
        add_action('woocommerce_before_delete_order_item',
            [self::class, 'guardBeforeDeleteOrderItem'], 0, 1);
        add_filter('woocommerce_pre_delete_order_item',
            [self::class, 'guardPreDeleteOrderItem'], 0, 3);
        add_action('woocommerce_before_order_item_object_save',
            [self::class, 'guardBeforeOrderItemSave'], 0, 2);
        add_action('woocommerce_order_applied_coupon',
            [self::class, 'guardAppliedCoupon'], 0, 2);
        add_action('admin_init', [self::class, 'guardPageCreation'], 0);
        add_filter('rest_pre_insert_page', [self::class, 'guardRestPageCreate'], 10, 2);
        // Auth surface.
        add_filter('wp_is_application_passwords_available_for_user',
            [self::class, 'appPasswordsAvailable'], 10, 2);
        add_action('add_user_role', [self::class, 'onRoleGranted'], 10, 2);
        add_action('set_user_role', [self::class, 'onRoleGranted'], 10, 2);
        add_filter('xmlrpc_enabled', '__return_false');
        add_filter('xmlrpc_methods', [self::class, 'xmlrpcMethods']);
        add_action('lostpassword_post', [self::class, 'lostPasswordPost'], 0, 2);
        add_filter('send_retrieve_password_email', [self::class, 'sendRetrievePasswordEmail']);
        // Comment scoping: product reviews only.
        add_action('pre_get_comments', [self::class, 'scopeCommentQuery']);
        add_filter('rest_comment_query', [self::class, 'scopeRestCommentQuery']);
        add_filter('wp_count_comments', [self::class, 'scopeCommentCounts'], 10, 2);
        add_filter('get_comments_number', [self::class, 'scopeCommentsNumber'], 10, 2);
        // Admin alerts (contact change / held price) surface here.
        add_action('admin_notices', [self::class, 'adminAlerts']);
    }

    // ---------- identity ----------

    /** @param string[] $roles @param string[] $caps */
    public static function isSeller(array $roles, array $caps): bool
    {
        return in_array(CapabilityMatrix::ROLE, $roles, true)
            && !in_array('manage_options', $caps, true);
    }

    /** @return array{roles:string[],caps:string[]} */
    private static function userIdentity(int $userId): array
    {
        $user = function_exists('get_userdata') ? get_userdata($userId) : null;
        if (!is_object($user)) {
            return ['roles' => [], 'caps' => []];
        }
        return [
            'roles' => array_values(array_map('strval', (array) ($user->roles ?? []))),
            'caps' => array_keys(array_filter((array) ($user->allcaps ?? $user->caps ?? []))),
        ];
    }

    private static function currentIsSeller(): bool
    {
        if (!function_exists('get_current_user_id')) {
            return false;
        }
        $id = (int) get_current_user_id();
        if ($id <= 0) {
            return false;
        }
        $identity = self::userIdentity($id);
        return self::isSeller($identity['roles'], $identity['caps']);
    }

    // ---------- meta-cap decision (pure) ----------

    /**
     * @param string[] $roles
     * @param string[] $caps
     * @param array{post_type?:string,post_status?:string,post_author?:int,
     *              user_id?:int,template?:string,comment_post_type?:string,
     *              taxonomy?:string,action?:string} $ctx
     * @return string[]|null null = leave WP mapping unchanged
     */
    public static function decide(array $roles, array $caps, string $cap, array $ctx): ?array
    {
        if (!self::isSeller($roles, $caps)) {
            return null;
        }
        $deny = ['do_not_allow'];
        $postType = (string) ($ctx['post_type'] ?? '');
        switch ($cap) {
            case 'delete_post':
            case 'delete_product':
            case 'delete_page':
            case 'delete_shop_coupon':
            case 'delete_shop_order':
                if ('product' === $postType) {
                    $action = (string) ($ctx['action'] ?? '');
                    if ('untrash' === $action) {
                        return ['edit_products'];
                    }
                    if ('trash' !== (string) ($ctx['post_status'] ?? '')) {
                        return ['edit_products']; // trash action
                    }
                    return $deny; // permanent delete / empty trash
                }
                return $deny; // coupon, order, attachment, page, post
            case 'untrash_post':
                return 'product' === $postType ? ['edit_products'] : $deny;
            case 'delete_term':
            case 'delete_product_terms':
                return $deny;
            case 'edit_term':
                return 'product_cat' === (string) ($ctx['taxonomy'] ?? '')
                    ? ['edit_product_terms'] : null;
            case 'edit_post':
            case 'edit_page':
                if ('page' === $postType) {
                    // page-templates/ prefix is not part of the
                    // canonical template name (00/02 §3).
                    $template = basename((string) ($ctx['template'] ?? ''));
                    return in_array($template, [self::FAQ_TEMPLATE, self::LICENSES_TEMPLATE], true)
                        ? ['edit_pages'] : $deny;
                }
                if ('post' === $postType) {
                    return (int) ($ctx['post_author'] ?? 0) === (int) ($ctx['user_id'] ?? -1)
                        ? ['edit_posts'] : $deny;
                }
                return null; // product/order/coupon: granted caps decide
            case 'publish_page':
            case 'publish_pages':
                return $deny;
            case 'edit_comment':
            case 'moderate_comment':
                return 'product' === (string) ($ctx['comment_post_type'] ?? '')
                    ? ['moderate_comments'] : $deny;
            case 'delete_comment':
                return $deny;
            default:
                return null;
        }
    }

    /**
     * @param string[] $caps
     * @param mixed $userId
     * @param mixed $args
     * @return string[]
     */
    public static function mapMetaCap(array $caps, string $cap, $userId, $args): array
    {
        $userId = (int) $userId;
        $identity = self::userIdentity($userId);
        if (!self::isSeller($identity['roles'], $identity['caps'])) {
            return $caps;
        }
        $objectId = is_array($args) && isset($args[0]) ? (int) $args[0] : 0;
        $ctx = ['user_id' => $userId, 'action' => self::requestAction()];
        if (in_array($cap, ['edit_comment', 'moderate_comment', 'delete_comment'], true)
            && $objectId > 0 && function_exists('get_comment')) {
            $comment = get_comment($objectId);
            $postId = is_object($comment) ? (int) ($comment->comment_post_ID ?? 0) : 0;
            $ctx['comment_post_type'] = $postId > 0 && function_exists('get_post_type')
                ? (string) get_post_type($postId) : '';
        } elseif ('edit_term' === $cap || 'delete_term' === $cap) {
            // Taxonomy from the term itself (T37), never defaulted.
            $term = $objectId > 0 && function_exists('get_term') ? get_term($objectId) : null;
            $ctx['taxonomy'] = is_object($term) ? (string) ($term->taxonomy ?? '') : '';
        } elseif ($objectId > 0) {
            $ctx['post_type'] = function_exists('get_post_type')
                ? (string) get_post_type($objectId) : '';
            $ctx['post_status'] = function_exists('get_post_status')
                ? (string) get_post_status($objectId) : '';
            if (function_exists('get_post_field')) {
                $ctx['post_author'] = (int) get_post_field('post_author', $objectId);
            }
            if ('page' === $ctx['post_type'] && function_exists('get_page_template_slug')) {
                $ctx['template'] = (string) get_page_template_slug($objectId);
            }
        }
        return self::decide($identity['roles'], $identity['caps'], $cap, $ctx) ?? $caps;
    }

    private static function requestAction(): string
    {
        foreach (['action', 'action2'] as $key) {
            $value = $_REQUEST[$key] ?? '';
            if (is_string($value) && '' !== $value && '-1' !== $value) {
                return $value;
            }
        }
        return '';
    }

    // ---------- permanent-delete backstops ----------

    /** @param mixed $check @param mixed $post @param mixed $force */
    public static function preDeletePost($check, $post = null, $force = false)
    {
        if (null !== $check || !self::currentIsSeller() || !is_object($post)) {
            return $check;
        }
        // Seller never permanently deletes anything (§7.1).
        AuditLog::recordRejection('product_trash_rejected', self::currentUserId(), [
            'post_type' => (string) ($post->post_type ?? ''),
            'action' => 'permanent_delete',
        ], 'post', (int) ($post->ID ?? 0));
        return false;
    }

    /** @param mixed $check @param mixed $comment */
    public static function preDeleteComment($check, $comment = null)
    {
        if (null !== $check || !self::currentIsSeller()) {
            return $check;
        }
        return false;
    }

    /** @param mixed $check @param mixed $post */
    public static function preTrashPost($check, $post = null)
    {
        if (null !== $check || !self::currentIsSeller() || !is_object($post)
            || 'product' !== (string) ($post->post_type ?? '')) {
            return $check;
        }
        $ids = $_REQUEST['post'] ?? null;
        if (is_array($ids) && count($ids) > self::BULK_TRASH_CONFIRM_OVER
            && empty($_REQUEST['jaam_trash_confirm'])) {
            return false; // bulk trash >10 needs explicit counted confirm
        }
        // Audit intent fail-closed: no audit row, no trash.
        if (!AuditLog::record('product_trashed', self::currentUserId(), [
            'bulk_count' => is_array($ids) ? count($ids) : 1,
        ], 'product', (int) ($post->ID ?? 0))) {
            return false;
        }
        return $check;
    }

    /** @param mixed $check @param mixed $post */
    public static function preUntrashPost($check, $post = null)
    {
        if (null !== $check || !self::currentIsSeller() || !is_object($post)
            || 'product' !== (string) ($post->post_type ?? '')) {
            return $check;
        }
        if (!AuditLog::record('product_untrashed', self::currentUserId(), [],
            'product', (int) ($post->ID ?? 0))) {
            return false;
        }
        return $check;
    }

    private static function currentUserId(): int
    {
        return function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    }

    // ---------- refund gate ----------

    public static function canRefund(): bool
    {
        return CapabilityMatrix::currentUserAllows('refund_order');
    }

    /**
     * Order meta keys that ARE money/payment record (Woo
     * internal keys route to prop setters via
     * WC_Data::update_meta_data). Writing/renaming/deleting
     * one outside the refund capability falsifies the paid
     * record (fix round 5, security 3.3/3.4).
     */
    public const ORDER_MONEY_META_KEYS = [
        '_order_total', '_date_paid', '_date_completed',
        '_discount_total', '_discount_tax', '_shipping_total',
        '_shipping_tax', '_cart_tax', '_total_tax',
        '_customer_user', '_transaction_id', '_payment_method',
        '_payment_method_title', '_order_currency',
        '_prices_include_tax', '_order_tax', '_order_shipping',
        '_order_shipping_tax', '_order_discount',
    ];

    /** Direct REST order props that falsify a paid record. */
    public const PAID_DIRECT_PROPS = [
        'discount_total', 'discount_tax', 'shipping_total',
        'shipping_tax', 'cart_tax', 'total_tax', 'customer_id',
        'transaction_id', 'payment_method', 'date_completed',
        'currency', 'payment_method_title', 'parent_id',
    ];

    /** meta_data key a non-refund actor may never write (r6). */
    public static function metaDataKeyGuarded(string $key): bool { return OrderIdentityGuard::metaKeyGuarded($key); }

    /** True when a raw money value reads non-finite in Woo. */
    public static function moneyValueNonFinite(mixed $value): bool
    {
        if (is_float($value)) {
            return !is_finite($value);
        }
        if (is_string($value) && '' !== trim($value)) {
            // The fee AJAX floatval()s directly: "1e999" is
            // INF there even though wc_format_decimal would
            // strip the e (fix round 5, security 3.8).
            $raw = floatval(str_replace('%', '', trim($value)));
            if (!is_finite($raw)) {
                return true;
            }
            $normalized = self::normalizeMoneyValue($value);
            return null !== $normalized && !is_finite($normalized);
        }
        return false;
    }

    /**
     * Fee amount decision (admin AJAX + REST): negative is
     * the refund ruling; non-finite / absurd magnitude is
     * refused whoever sends it below refund cap, because an
     * INF fee corrupts the order total and overflows the DB
     * column. Percent fees are bounded at 1000% of the order.
     */
    public static function feeAmountRefusal(mixed $amount): ?string
    {
        if (self::moneyValueNonFinite($amount)) {
            return 'fee_amount_non_finite';
        }
        if (is_string($amount) && str_contains($amount, '%')) {
            $percent = floatval(trim(str_replace('%', '', $amount)));
            if (!is_finite($percent) || abs($percent) > 1000.0) {
                return 'fee_amount_out_of_range';
            }
            return $percent < 0 ? 'negative_fee' : null;
        }
        $value = self::normalizeMoneyValue($amount);
        if (null === $value) {
            return null; // Woo reads 0
        }
        if (!is_finite($value) || abs($value) > 1.0e12) {
            return 'fee_amount_out_of_range';
        }
        return $value < 0 ? 'negative_fee' : null;
    }

    /**
     * Pure REST refund/money-reduction detector. Fix round 2
     * (security T1): orders/batch create/update items and the
     * negative fee_lines ruling are part of the gate, not just
     * the single-order surfaces named in round 1.
     *
     * Ruling (explicit): without jaam_refund_orders a user may
     * not (a) set any order to refunded on any REST shape,
     * (b) create/delete a refund, or (c) reduce an order total
     * through a negative fee_line / line_item total — that is a
     * discount/refund without the refund capability. Positive
     * fees (delivery, service) stay ordinary order management.
     */
    public static function isRefundRestRequest(string $route, string $method, array $params): bool
    {
        $method = strtoupper($method);
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return false;
        }
        // wc/v3 + wc/v4 top-level refunds (fix round 6).
        if (1 === preg_match('#/refunds(/\d+)?$#i', $route)) {
            return in_array($method, ['POST', 'DELETE'], true);
        }
        if (1 === preg_match('#/orders/\d+/refunds(/\d+)?$#i', $route)) {
            return in_array($method, ['POST', 'DELETE'], true);
        }
        // Refund preview (r7 enumeration): refund-cap surface.
        if (1 === preg_match('#/orders/\d+/refunds/preview$#i', $route)) {
            return 'POST' === $method;
        }
        if (1 === preg_match('#/orders/batch$#i', $route)) {
            foreach (['create', 'update'] as $bucket) {
                foreach ((array) ($params[$bucket] ?? []) as $item) {
                    if (is_array($item) && self::orderPayloadReducesMoney($item)) {
                        return true;
                    }
                }
            }
            return false;
        }
        if (1 === preg_match('#/orders(/\d+)?$#i', $route)) {
            return self::orderPayloadReducesMoney($params);
        }
        return false;
    }

    /** One order payload: refunded status or negative money lines. */
    public static function orderPayloadReducesMoney(array $params): bool
    {
        $status = strtolower(WooRequestParse::reasonText($params['status'] ?? '')); // r12: non-scalar status is empty, never an Array cast
        if (in_array($status, ['refunded', 'wc-refunded'], true)) {
            return true;
        }
        foreach (['fee_lines', 'line_items', 'shipping_lines',
                  'tax_lines', 'coupon_lines'] as $lines) {
            foreach ((array) ($params[$lines] ?? []) as $line) {
                if (!is_array($line)) {
                    continue;
                }
                foreach (['total', 'subtotal', 'tax_total',
                          'shipping_tax_total', 'discount',
                          'discount_tax', 'quantity'] as $field) {
                    if (isset($line[$field])
                        && self::moneyValueNonFinite($line[$field])) {
                        return true; // INF money corrupts totals
                    }
                }
                if ('fee_lines' === $lines && isset($line['total'])
                    && null !== self::feeAmountRefusal($line['total'])) {
                    return true;
                }
                // Nested line meta internal keys (r7).
                if (OrderIdentityGuard::metaListGuarded(
                        $line['meta_data'] ?? [], [], $lines)) {
                    return true;
                }
                foreach (['total', 'subtotal'] as $field) {
                    // Normalized first (fix round 3): Woo reads
                    // "-9,000,000" / "-9 000 000" as -9000000 while
                    // is_numeric() does not — that formatting gap
                    // was a live refund bypass.
                    $amount = isset($line[$field])
                        ? self::normalizeMoneyValue($line[$field]) : null;
                    if (null !== $amount && $amount < 0) {
                        return true;
                    }
                }
            }
        }
        // Nested refund payloads on a batch item.
        if (!empty($params['refunds']) && is_array($params['refunds'])) {
            return true;
        }
        // meta_data internal keys route to prop setters in
        // Woo (fix round 5): _order_total/_date_paid/etc via
        // meta_data is the direct-prop attack by another name.
        foreach ((array) ($params['meta_data'] ?? []) as $entry) {
            if (is_array($entry)
                && self::metaDataKeyGuarded(
                    (string) ($entry['key'] ?? ''))) {
                return true;
            }
        }
        return false;
    }

    /** Pure admin refund-surface detector. */
    public static function isRefundAdminRequest(array $request): bool
    {
        foreach (['action', 'action2', 'order_action', 'wc_order_action'] as $key) {
            $value = strtolower((string) ($request[$key] ?? ''));
            if (str_contains($value, 'refund')) {
                return true;
            }
        }
        foreach (['status', 'post_status', 'order_status', '_status'] as $key) {
            $value = strtolower((string) ($request[$key] ?? ''));
            if (in_array($value, ['refunded', 'wc-refunded', 'mark_refunded'], true)) {
                return true;
            }
        }
        return false;
    }

    private static function rejectRefund(
        string $surface, bool $rateLimited = false
    ): bool {
        // AJAX rate-limit (r7): constant object id coalesces.
        return $rateLimited
            ? AuditLog::recordRejectionRateLimited(
                'refund_attempt_rejected', self::currentUserId(),
                ['surface' => $surface], 'order', 0)
            : AuditLog::recordRejection('refund_attempt_rejected',
                self::currentUserId(), ['surface' => $surface], 'order');
    }

    /**
     * Money value as WooCommerce will read it, or null when the
     * value carries no digits at all (Woo reads that as 0).
     *
     * Fix round 4 (security §3.2): this now MIRRORS Woo instead
     * of pattern-matching a tidy subset. wc_format_decimal()
     * (wc-formatting-functions.php) deletes every character
     * except [0-9.-] and collapses all but the last dot, then
     * the setters floatval() the result; the admin fee AJAX
     * floatval()s directly (with a % branch). A regex that
     * returned null for "-9000000e0", "-9000000\u{200F}" (RTL
     * mark), "-9_000_000", "-9000000%", "-\u{200B}9000000"
     * (zero-width) or "+ -9000000" therefore called real
     * negative money "not money" while Woo persisted it.
     * Mirroring the strip-then-floatval pipeline judges every
     * such variant with Woo's own sign: scientific notation
     * loses its 'e' ("-9000000e0" -> -90000000, exactly Woo's
     * reading; the fee AJAX floatval reading -9000000 has the
     * same sign), marks/underscores/%/zero-width vanish.
     * Persian/Arabic/fullwidth digits and unicode minus are
     * converted first — stricter than Woo (which strips them),
     * never looser: a Persian-digit negative fee is refused
     * even though Woo would have read 0.
     */
    public static function normalizeMoneyValue(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return is_nan((float) $value) ? null : (float) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $s = strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '０' => '0', '１' => '1', '２' => '2', '３' => '3', '４' => '4',
            '５' => '5', '６' => '6', '７' => '7', '８' => '8', '９' => '9',
            '−' => '-', '﹣' => '-', '－' => '-', '٫' => '.', '．' => '.',
        ]);
        // wc_format_decimal's exact strip: keep [0-9.-], drop
        // every dot except a final decimal point.
        $clean = (string) preg_replace('/\.(?![^.]+$)|[^0-9.-]/', '', $s);
        $converted = 1 === preg_match('/\d/', $clean)
            ? floatval($clean) : null;
        // Fix round 8: digit conversion is only stricter
        // for NEGATIVE money (Persian-digit fee Woo reads
        // as 0 still refused); positive values judge the
        // exact wc_format_decimal reading, since Woo's
        // setter strips Persian digits and stores 0.
        $exact = WooRequestParse::decimal($value);
        if (null !== $converted && $converted < 0) {
            return null === $exact
                ? $converted : min($converted, $exact);
        }
        return $exact;
    }

    /** Paid = money was taken: date_paid set, or processing/completed. */
    public static function isPaidSnapshot(array $snapshot): bool
    {
        return !empty($snapshot['date_paid'])
            || in_array((string) ($snapshot['status'] ?? ''),
                ['processing', 'completed'], true);
    }

    /**
     * Pure before/after paid-order decision (fix round 3).
     * $before is the PERSISTED order (never the in-memory copy an
     * attacker just edited); $after carries the order total prop
     * plus the item-computed total, because intermediate saves
     * (calculate_taxes inside calculate_totals, apply_coupon)
     * persist items before the total prop is recalculated.
     * Returns the refusal reason or null when the save may pass.
     * Unpaid orders always pass: reducing an unpaid order is
     * ordinary order management, not a refund.
     *
     * @param array{total:float,date_paid:bool,status:string} $before
     * @param array{total:float,computed_total:?float,date_paid:bool,status:string} $after
     */
    public static function paidOrderReductionReason(array $before, array $after): ?string
    {
        if (!self::isPaidSnapshot($before)) {
            return null;
        }
        // Clearing date_paid first would launder a paid order
        // into an "unpaid" one for the next save.
        if (!empty($before['date_paid']) && empty($after['date_paid'])) {
            return 'date_paid_cleared';
        }
        // Status-only laundering (fix round 4, security §3.3):
        // a legacy/imported order that is paid ONLY by status
        // (processing/completed, no date_paid — Woo normally
        // stamps date_paid on transition, so this is the
        // imported/DB-edited residue) could be downgraded to
        // pending in one save and reduced in the next, when
        // the snapshot no longer reads paid. Downgrading a
        // status-only-paid order out of the paid-equivalent
        // statuses is itself the laundering step and is
        // refused without jaam_refund_orders. With date_paid
        // present the order stays paid whatever the status
        // (cancel/on-hold of a paid order is ordinary seller
        // work; the money gate still applies after).
        $paidStatuses = ['processing', 'completed'];
        if (empty($before['date_paid'])
            && in_array((string) ($before['status'] ?? ''), $paidStatuses, true)
            && '' !== (string) ($after['status'] ?? '')
            && !in_array((string) $after['status'], $paidStatuses, true)) {
            return 'paid_status_downgraded';
        }
        // Direct-prop falsification backstop (fix round 5,
        // security 3.3): the REST pre-check refuses these
        // with a clean 403; this catches admin/direct saves.
        // Only changes Woo's own recalculation never makes
        // in the falsifying direction are judged here, so a
        // legitimate positive fee / coupon removal / shipping
        // addition on a paid order still saves.
        $bp = (array) ($before['props'] ?? []);
        $ap = (array) ($after['props'] ?? []);
        if ([] !== $bp && [] !== $ap) {
            foreach (['customer_id', 'payment_method', 'currency',
                    'payment_method_title', 'parent_id'] as $key) {
                if (array_key_exists($key, $bp) && array_key_exists($key, $ap)
                    && (string) $bp[$key] !== (string) $ap[$key]) {
                    return 'paid_prop_changed:' . $key;
                }
            }
            foreach (['transaction_id', 'date_completed'] as $key) {
                // Stamping an empty field (completing the
                // order) is ordinary work; rewriting or
                // clearing a stamped payment record is not.
                if (!empty($bp[$key])
                    && (string) ($ap[$key] ?? '') !== (string) $bp[$key]) {
                    return 'paid_prop_changed:' . $key;
                }
            }
            if ((float) ($ap['discount_total'] ?? 0)
                > (float) ($bp['discount_total'] ?? 0) + 0.01) {
                return 'paid_prop_changed:discount_total';
            }
            foreach (['shipping_total', 'cart_tax', 'total_tax'] as $key) {
                if (isset($bp[$key], $ap[$key])
                    && (float) $ap[$key] < (float) $bp[$key] - 0.01) {
                    return 'paid_prop_changed:' . $key;
                }
            }
        }
        $effective = (float) $after['total'];
        if (isset($after['computed_total']) && null !== $after['computed_total']) {
            $effective = min($effective, (float) $after['computed_total']);
        }
        if ($effective < (float) $before['total'] - 0.01) {
            return 'total_reduced';
        }
        return null;
    }

    /**
     * Pure REST payload vs persisted paid order: does this
     * payload reduce the money? Covers the named round-3
     * attacks (line-total cut, quantity zero/cut, shipping cut,
     * new coupon line on a paid order, date_paid clearing,
     * direct total cut). Additions and increases pass.
     *
     * @param array{total:float,items:array<int,array{total:float,quantity:float}>,
     *              coupon_codes:string[]} $existing
     */
    public static function paidPayloadReducesMoney(array $params, array $existing): bool
    {
        if (array_key_exists('date_paid', $params)
            && (null === $params['date_paid'] || '' === $params['date_paid'])) {
            return true;
        }
        // Status-only laundering via REST (fix round 4): a
        // downgrade out of processing/completed on an order
        // paid only by status is the first half of the
        // two-save reduction; refuse it at the pre-check too.
        if (isset($params['status']) && empty($existing['date_paid'])
            && in_array((string) ($existing['status'] ?? ''),
                ['processing', 'completed'], true)) {
            $status = strtolower(WooRequestParse::reasonText($params['status'])); // r12 scalar guard
            $status = str_starts_with($status, 'wc-') ? substr($status, 3) : $status;
            if ('' !== $status
                && !in_array($status, ['processing', 'completed'], true)) {
                return true;
            }
        }
        if (isset($params['total'])) {
            $total = self::normalizeMoneyValue($params['total']);
            if (null !== $total && $total < (float) $existing['total'] - 0.01) {
                return true;
            }
        }
        // meta_data: posted key + id-resolved key (r7).
        if (OrderIdentityGuard::metaListGuarded($params['meta_data'] ?? [], $existing['meta_by_mid'] ?? null)
            || OrderIdentityGuard::payloadLineMetaGuarded($params, (array) ($existing['items'] ?? []))) {
            return true;
        }
        // Direct props (fix round 5, security 3.3): Woo's
        // REST controller calls every set_* the payload
        // names, so discount_total/shipping_total/total_tax
        // could be falsified and customer_id/transaction_id
        // rewritten on a paid order while the total stood.
        // Any value different from the persisted prop is
        // refused; echoing the persisted value passes.
        $props = (array) ($existing['props'] ?? []);
        foreach (self::PAID_DIRECT_PROPS as $prop) {
            if (!array_key_exists($prop, $params)) {
                continue;
            }
            if (self::moneyValueNonFinite($params[$prop])) {
                return true;
            }
            $persisted = $props[$prop] ?? null;
            if (null === $persisted) {
                // Unknown persisted value: setting it cannot
                // be proven an echo. Fail closed.
                if ('' !== trim((string) (is_scalar($params[$prop])
                        ? $params[$prop] : 'x'))) {
                    return true;
                }
                continue;
            }
            if (in_array($prop, ['customer_id', 'parent_id'], true)) {
                if ((int) $params[$prop] !== (int) $persisted) {
                    return true;
                }
            } elseif (in_array($prop, ['transaction_id',
                    'payment_method', 'currency',
                    'payment_method_title'], true)) {
                if (trim((string) $params[$prop]) !== trim((string) $persisted)) {
                    return true;
                }
            } elseif ('date_completed' === $prop) {
                $posted = $params[$prop];
                $postedTs = is_numeric($posted) ? (int) $posted
                    : (is_string($posted) && '' !== $posted
                        ? strtotime($posted) : null);
                $persistedTs = is_numeric($persisted) ? (int) $persisted
                    : (is_string($persisted) && '' !== $persisted
                        ? strtotime($persisted) : null);
                if (null === $postedTs || false === $postedTs
                    || abs($postedTs - (int) $persistedTs) > 1) {
                    return true;
                }
            } else {
                $amount = self::normalizeMoneyValue($params[$prop]);
                if (null === $amount
                    || abs($amount - (float) $persisted) > 0.01) {
                    return true;
                }
            }
        }
        if (isset($params['coupon_lines']) && is_array($params['coupon_lines'])) {
            $known = array_map(
                static fn (string $c): string => strtolower(trim($c)),
                (array) ($existing['coupon_codes'] ?? []));
            // coupon_lines: [] removes every coupon and
            // decrements usage (fix round 5): on a paid
            // order with coupons that is a record rewrite,
            // refused like adding one. A SUBSET echo is the
            // same removal aimed at the omitted coupon and
            // must not silently no-op either (wp-woo 2):
            // only the exact persisted set is an echo.
            if ([] === $params['coupon_lines'] && [] !== $known) {
                return true;
            }
            $postedCodes = [];
            foreach ($params['coupon_lines'] as $line) {
                if (!is_array($line)) {
                    return true;
                }
                $code = strtolower(trim((string) ($line['code'] ?? '')));
                if ('' === $code && isset($line['id'])) {
                    $row = $existing['items'][(int) $line['id']] ?? null;
                    if (null === $row
                        || 'coupon' !== (string) ($row['type'] ?? '')) {
                        return true; // cross-order / unknown row
                    }
                    // Resolve the code from the persisted row
                    // via coupon_codes order is unreliable;
                    // match by discount below and mark seen.
                    $code = '__id_' . (int) $line['id'];
                }
                if ('' !== $code && !str_starts_with($code, '__id_')
                    && !in_array($code, $known, true)) {
                    return true; // new coupon on a paid order
                }
                if ('' !== $code) {
                    $postedCodes[] = $code;
                }
                // Changed discount in an echo is not an echo.
                foreach (['discount', 'discount_tax'] as $field) {
                    if (!isset($line[$field])) {
                        continue;
                    }
                    $row = isset($line['id'])
                        ? ($existing['items'][(int) $line['id']] ?? null)
                        : null;
                    if (null === $row) {
                        foreach ((array) ($existing['items'] ?? []) as $cand) {
                            if ('coupon' === (string) ($cand['type'] ?? '')
                                && $code === (string) ($cand['code'] ?? '')) {
                                $row = $cand;
                                break;
                            }
                        }
                    }
                    $amount = self::normalizeMoneyValue($line[$field]);
                    if (null === $row || null === $amount
                        || abs($amount - (float) ($row[$field] ?? 0)) > 0.01) {
                        return true;
                    }
                }
            }
            $byId = array_filter($postedCodes,
                static fn (string $c): bool => str_starts_with($c, '__id_'));
            if ([] === $byId && [] !== $params['coupon_lines']) {
                $a = $postedCodes; sort($a);
                $b = $known; sort($b);
                if ($a !== $b) {
                    return true; // subset/superset/duplicate echo
                }
            } elseif ([] !== $byId
                && count($postedCodes) !== count($known)) {
                return true;
            }
        }
        foreach (['line_items', 'shipping_lines', 'fee_lines',
                  'tax_lines'] as $lines) {
            foreach ((array) ($params[$lines] ?? []) as $line) {
                if (!is_array($line)) {
                    continue;
                }
                if (!isset($line['id'])) {
                    // New tax line with a cut/negative value
                    // is judged by the negative-money gate;
                    // a new line/fee/shipping addition passes.
                    continue;
                }
                $item = $existing['items'][(int) $line['id']] ?? null;
                if (null === $item) {
                    // Cross-order / unknown item id on a paid
                    // order (fix round 5): fail closed, Woo
                    // must never resolve another order's row.
                    return true;
                }
                if (OrderIdentityGuard::payloadIdentityChanged(
                        $lines, $line, $item)) {
                    return true; // identity swap, same totals (r6)
                }
                if ('line_items' === $lines && OrderIdentityGuard::skuChanged($line, $item)) {
                    return true; // sku resolves product first (r7)
                }
                if ('tax_lines' === $lines) {
                    $postedTax = 0.0;
                    $seenTax = false;
                    foreach (['tax_total', 'shipping_tax_total'] as $field) {
                        if (isset($line[$field])) {
                            $seenTax = true;
                            $postedTax += self::normalizeMoneyValue(
                                $line[$field]) ?? 0.0;
                        }
                    }
                    if ($seenTax && $postedTax
                        < (float) $item['total'] - 0.01) {
                        return true;
                    }
                    continue;
                }
                if ('line_items' === $lines && isset($line['quantity'])) {
                    $qty = self::normalizeMoneyValue($line['quantity']);
                    if (null === $qty || !is_finite($qty)
                        || $qty <= 0 || $qty > 1.0e6) {
                        return true;
                    }
                    // Qty cut WITHOUT a total cut still
                    // restores stock (fix round 5, wp-woo 3):
                    // the customer paid for N, the warehouse
                    // takes one back. Judged on its own.
                    if ($qty < (float) $item['quantity']
                        && (float) $item['total'] > 0.01) {
                        return true;
                    }
                }
                // Subtotal compares to SUBTOTAL (fix round 5):
                // comparing to the discounted total let a
                // subtotal cut through as the coupon base.
                foreach (['total' => 'total',
                          'subtotal' => 'subtotal'] as $field => $key) {
                    if (!isset($line[$field])) {
                        continue;
                    }
                    $amount = self::normalizeMoneyValue($line[$field]);
                    if (null === $amount || !is_finite($amount)
                        || $amount < (float) ($item[$key] ?? $item['total']) - 0.01) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    public static function guardRefundAjax(): void
    {
        // Nonce proof before audit (r7).
        if (!self::ajaxNonceOk('order-item', 'security')
            || self::canRefund()) {
            return;
        }
        self::rejectRefund('ajax', true);
        if (function_exists('wp_send_json_error')) {
            wp_send_json_error([
                'code' => 'forbidden',
                'message' => 'بازپرداخت فقط با دسترسی مدیر کل انجام می‌شود.',
            ], 403);
        }
        exit;
    }

    /**
     * @param mixed $result
     * @param mixed $server
     * @param mixed $request WP_REST_Request
     * @return mixed
     */
    public static function guardRefundRest($result, $server = null, $request = null)
    {
        if (null !== $result || !is_object($request)
            || !method_exists($request, 'get_route')) {
            return $result;
        }
        $route = (string) $request->get_route();
        $method = strtoupper((string) $request->get_method());
        // r12 seo-perf: get_params() only for orders/refunds writes
        // without the refund cap; zero reads otherwise (incl. admin).
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            || 1 !== preg_match('#/(?:refunds(?:/\d+)?|orders(?:/\d+(?:/refunds(?:/\d+|/preview)?)?|/batch)?)$#i', $route)
            || self::canRefund()) {
            return $result;
        }
        $params = method_exists($request, 'get_params') ? (array) $request->get_params() : [];
        if (self::isRefundRestRequest($route, $method, $params)) {
            // Rate-limited (r8 3.5): pre-auth surface.
            $audited = self::rejectRefund('rest', true);
            if (class_exists('WP_Error')) {
                return new \WP_Error('forbidden',
                    'بازپرداخت فقط با دسترسی مدیر کل انجام می‌شود.',
                    ['status' => 403, 'audit_failed' => !$audited]);
            }
            return $result;
        }
        // Paid-order reduction pre-check (fix round 3): the route
        // detector cannot see a positive line-total cut, quantity
        // zero, shipping cut or a new coupon line as a reduction
        // without the persisted order — compare against it here
        // so the named attacks get a clean 403 before Woo runs.
        // The Woo-layer before/after gate below is the backstop
        // for every other surface. Unpaid orders pass untouched.
        if ('DELETE' === $method) { return $result; } // refund routes handled above
        // Effective-id ruling (r8 security 3.2): body/
        // query id overrides route id in Woo and create-
        // with-id saves over that order; both shapes are
        // refused outright, audit rate-limited (pre-auth).
        $idViolation = self::restOrderIdViolation(
            $route, $method, $params);
        if (null !== $idViolation) {
            $audited = AuditLog::recordRejectionRateLimited(
                'paid_order_reduction_rejected',
                self::currentUserId(), [
                    'surface' => 'rest',
                    'reason' => $idViolation['reason'],
                    'order_id' => $idViolation['order_id'],
                ], 'order', 0);
            if (class_exists('WP_Error')) {
                return new \WP_Error('forbidden',
                    'شناسه سفارش در بدنه درخواست با مسیر یکی نیست یا ساخت سفارش با شناسه موجود ممکن نیست؛ سفارش دست نخورد.',
                    ['status' => 403, 'audit_failed' => !$audited,
                     'details' => ['reason' => $idViolation['reason']]]);
            }
            return $result;
        }
        foreach (self::restOrderPayloads($route, $params) as $payloadIndex => [$orderId, $payload]) {
            // Perf early exit (fix round 4): a payload with no
            // money/status/date_paid/coupon key cannot reduce
            // anything — don't fresh-load the persisted order
            // for an address/note edit.
            if ([] === array_intersect(array_keys($payload),
                    array_merge(['total', 'line_items', 'shipping_lines',
                     'fee_lines', 'tax_lines', 'coupon_lines',
                     'date_paid', 'status', 'meta_data'],
                     self::PAID_DIRECT_PROPS))) {
                continue;
            }
            $persisted = self::loadPersistedOrder($orderId);
            if (null === $persisted) {
                continue;
            }
            $before = self::orderSnapshot($persisted);
            $paid = self::isPaidSnapshot($before);
            $existing = self::existingOrderShape($persisted, $before);
            // Unpaid: id-form/line meta still guarded (r7).
            $reduces = $paid ? self::paidPayloadReducesMoney($payload, $existing)
                : OrderIdentityGuard::metaListGuarded($payload['meta_data'] ?? [], $existing['meta_by_mid'] ?? null)
                    || OrderIdentityGuard::payloadLineMetaGuarded($payload, (array) $existing['items']);
            if (!$reduces) {
                // Coupon echo (fix round 4 E, live-found): a
                // payload resending only the order's OWN
                // coupon_lines passed this pre-check, then Woo's
                // REST update removed the coupon item, raised
                // the total and re-applied the coupon — where
                // guardAppliedCoupon threw a 500 AFTER the
                // mutation persisted. An echo is a no-op: strip
                // coupon_lines from the request so Woo never
                // touches the coupons and the legitimate edit
                // beside it saves cleanly. A changed discount
                // amount in the echo is likewise ignored (the
                // persisted discount stands, shown in response).
                if ($paid && self::couponEchoOnly($payload, $existing)
                    && method_exists($request, 'set_param')) {
                    if (isset($params['update'][$payloadIndex])
                        && is_array($params['update'])) {
                        $update = $params['update'];
                        unset($update[$payloadIndex]['coupon_lines']);
                        $request->set_param('update', $update);
                        $params['update'] = $update;
                        self::$couponEchoStrips['batch:' . $payloadIndex]
                            = spl_object_id($request);
                    } else {
                        $request->set_param('coupon_lines', null);
                        self::$couponEchoStrips['order:' . $orderId]
                            = spl_object_id($request);
                    }
                }
                continue;
            }
            self::$couponEchoStrips = [];
            // Rate-limited, constant object id (r8 pre-auth).
            $audited = AuditLog::recordRejectionRateLimited(
                'paid_order_reduction_rejected', self::currentUserId(), [
                    'surface' => 'rest', 'order_id' => $orderId,
                    'reason' => 'paid_order_reduction',
                    'before_total' => $before['total'],
                ], 'order', 0);
            if (class_exists('WP_Error')) {
                return new \WP_Error('forbidden',
                    'کم‌کردن مبلغ سفارش پرداخت‌شده فقط با دسترسی بازپرداخت مدیر کل انجام می‌شود؛ مبلغ سفارش دست نخورد.',
                    ['status' => 403, 'audit_failed' => !$audited,
                     'details' => ['reason' => 'paid_order_reduction']]);
            }
            return $result;
        }
        return $result;
    }

    /**
     * rest_dispatch_request: second coupon-echo strip, after
     * WP_REST_Request::sanitize_params() restored the schema
     * default [] (which Woo reads as remove-all-coupons).
     * offsetUnset removes the param from every param type so
     * isset($request['coupon_lines']) is false in the handler
     * and the persisted coupons/total stand untouched.
     *
     * @param mixed $result @param mixed $request
     * @param mixed $route @param mixed $handler
     * @return mixed
     */
    public static function stripCouponEcho($result, $request = null, $route = null, $handler = null)
    {
        if (null !== $result || [] === self::$couponEchoStrips
            || !is_object($request)
            || !method_exists($request, 'offsetUnset')) {
            return $result;
        }
        // $route here is the registered pattern
        // (/wc/v3/orders/(?P<id>[\d]+)); the request carries
        // the concrete route and the id URL param.
        $route = method_exists($request, 'get_route')
            ? (string) $request->get_route()
            : (is_string($route) ? $route : '');
        if (1 === preg_match('#/orders/(\d+)$#i', $route, $m)
            && (self::$couponEchoStrips['order:' . (int) $m[1]] ?? null)
                === spl_object_id($request)) {
            // get_param() falls back to the endpoint arg
            // default ([] for coupon_lines) when the param is
            // absent, so unset that default too — otherwise
            // isset($request['coupon_lines']) stays true and
            // Woo removes every coupon.
            if (method_exists($request, 'get_attributes')
                && method_exists($request, 'set_attributes')) {
                $attributes = (array) $request->get_attributes();
                if (isset($attributes['args']['coupon_lines']['default'])) {
                    unset($attributes['args']['coupon_lines']['default']);
                    $request->set_attributes($attributes);
                }
            }
            $request->offsetUnset('coupon_lines');
            unset(self::$couponEchoStrips['order:' . (int) $m[1]]);
            return $result;
        }
        if (1 === preg_match('#/orders/batch$#i', $route)
            && method_exists($request, 'get_param')
            && method_exists($request, 'set_param')) {
            $update = $request->get_param('update');
            if (is_array($update)) {
                foreach (array_keys(self::$couponEchoStrips) as $key) {
                    if (str_starts_with($key, 'batch:')
                        && self::$couponEchoStrips[$key]
                            === spl_object_id($request)) {
                        $index = substr($key, strlen('batch:'));
                        if (isset($update[$index]) && is_array($update[$index])) {
                            unset($update[$index]['coupon_lines']);
                        }
                        unset(self::$couponEchoStrips[$key]);
                    }
                }
                $request->set_param('update', $update);
            }
        }
        return $result;
    }

    /**
     * rest_post_dispatch: strip state never outlives its
     * dispatch (fix round 5). A pre-dispatch that registered
     * a strip and then died on permission/route errors left
     * request-global state a later internal dispatch could
     * inherit; now it is cleared unconditionally.
     *
     * @param mixed $response @param mixed $server @param mixed $request
     * @return mixed
     */
    public static function clearCouponEchoStrips($response, $server = null, $request = null)
    {
        self::$couponEchoStrips = [];
        return $response;
    }

    /**
     * True when coupon_lines EXACTLY echo the persisted
     * coupons (same set, same discounts) — the normal REST
     * client resend pattern. A subset echo is a removal of
     * the omitted coupon and a changed discount is a
     * rewrite: neither is an echo, both are refused in
     * paidPayloadReducesMoney() with an honest 403 instead
     * of a silent 200 no-op (fix round 5, wp-woo 2).
     *
     * @param array<string,mixed> $existing existingOrderShape()
     */
    private static function couponEchoOnly(array $payload, array $existing): bool
    {
        $lines = $payload['coupon_lines'] ?? null;
        if (!is_array($lines) || [] === $lines) {
            return false;
        }
        $known = array_map(
            static fn (string $c): string => strtolower(trim($c)),
            (array) ($existing['coupon_codes'] ?? []));
        if (count($lines) !== count($known)) {
            return false; // subset/superset is not an echo
        }
        $postedCodes = [];
        $postedIds = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                return false;
            }
            $code = strtolower(trim((string) ($line['code'] ?? '')));
            $id = (int) ($line['id'] ?? 0);
            $row = $id > 0 ? ($existing['items'][$id] ?? null) : null;
            if ($id > 0 && (null === $row
                    || 'coupon' !== (string) ($row['type'] ?? ''))) {
                return false;
            }
            if ('' !== $code) {
                if (!in_array($code, $known, true)) {
                    return false;
                }
                $postedCodes[] = $code;
            } elseif ($id > 0) {
                $postedIds[] = $id;
            } else {
                return false;
            }
            foreach (['discount', 'discount_tax'] as $field) {
                if (!isset($line[$field])) {
                    continue;
                }
                $discountRow = $row;
                if (null === $discountRow && '' !== $code) {
                    foreach ((array) ($existing['items'] ?? []) as $cand) {
                        if ('coupon' === (string) ($cand['type'] ?? '')
                            && $code === (string) ($cand['code'] ?? '')) {
                            $discountRow = $cand;
                            break;
                        }
                    }
                }
                $amount = self::normalizeMoneyValue($line[$field]);
                if (null === $discountRow || null === $amount
                    || abs($amount
                        - (float) ($discountRow[$field] ?? 0)) > 0.01) {
                    return false;
                }
            }
        }
        if ([] !== $postedCodes) {
            sort($postedCodes);
            $sorted = $known;
            sort($sorted);
            // Lines identified only by id count toward the
            // set size (checked above) but not the code set.
            return [] !== $postedIds
                ? count($postedCodes) + count($postedIds) === count($known)
                : $postedCodes === $sorted;
        }
        return count($postedIds) === count($known);
    }

    /** REST id-source violation: WooRequestParse (r8 3.2).
     * @param array<string,mixed> $params
     * @return array{order_id:int,reason:string}|null */
    public static function restOrderIdViolation(
        string $route, string $method, array $params
    ): ?array {
        return WooRequestParse::restOrderIdViolation(
            $route, $method, $params);
    }

    /**
     * Order payloads: single update + batch update items.
     * Create-with-id is refused above; create without an
     * id is a new unpaid order.
     *
     * @return array<int,array{0:int,1:array<string,mixed>}>
     */
    private static function restOrderPayloads(string $route, array $params): array
    {
        if (1 === preg_match('#/orders/(\d+)$#i', $route, $m)) {
            return [[(int) $m[1], $params]];
        }
        if (1 === preg_match('#/orders/batch$#i', $route)) {
            $out = [];
            foreach ((array) ($params['update'] ?? []) as $index => $item) {
                if (is_array($item) && isset($item['id'])) {
                    // Keyed by update index (coupon-echo
                    // strip); absint as Woo prepare does.
                    $out[$index] = [WooRequestParse::absint($item['id']), $item];
                }
            }
            return $out;
        }
        return [];
    }

    /**
     * Fresh persisted order object, or null when unresolvable.
     * Constructed directly (not wc_get_order) when the class is
     * known: Woo's orders cache can hand back an instance whose
     * props were already mutated in this request, which would
     * make before == after and blind the gate. A fresh
     * constructor reads the data store (CPT meta / HPOS tables).
     */
    private static function loadPersistedOrder(int $orderId, ?object $like = null): ?object
    {
        if ($orderId <= 0) {
            return null;
        }
        try {
            if (null !== $like && class_exists('WC_Abstract_Order')
                && $like instanceof \WC_Abstract_Order) {
                $class = get_class($like);
                $fresh = new $class($orderId);
                return (int) $fresh->get_id() === $orderId ? $fresh : null;
            }
            if (!function_exists('wc_get_order')) {
                return null;
            }
            $order = wc_get_order($orderId);
        } catch (\Throwable) {
            return null;
        }
        return is_object($order) ? $order : null;
    }

    /**
     * Snapshot of an order object for the paid decision.
     *
     * @return array{total:float,computed_total:?float,date_paid:bool,status:string}
     */
    public static function orderSnapshot(object $order): array
    {
        $computed = null;
        if (method_exists($order, 'get_items')) {
            $sum = 0.0;
            $seen = false;
            foreach ((array) $order->get_items(['line_item', 'fee', 'shipping']) as $item) {
                if (!is_object($item) || !method_exists($item, 'get_total')) {
                    continue;
                }
                $seen = true;
                $sum += (float) $item->get_total();
                if (method_exists($item, 'get_total_tax')) {
                    $sum += (float) $item->get_total_tax();
                }
            }
            // No items = computed total is meaningless (manual
            // total orders); judge the total prop alone.
            $computed = $seen ? $sum : null;
        }
        $datePaid = method_exists($order, 'get_date_paid')
            ? $order->get_date_paid() : null;
        return [
            'total' => method_exists($order, 'get_total')
                ? (float) $order->get_total() : 0.0,
            'computed_total' => $computed,
            'date_paid' => !empty($datePaid),
            'status' => method_exists($order, 'get_status')
                ? (string) $order->get_status() : '',
            'props' => self::orderProps($order),
        ];
    }

    /**
     * Direct order props a paid record must not have
     * falsified (fix round 5). Null when the getter is
     * absent (unit fakes); a payload setting a prop whose
     * persisted value is unknown fails closed in
     * paidPayloadReducesMoney().
     *
     * @return array<string,mixed>
     */
    public static function orderProps(object $order): array
    {
        $get = static function (string $method) use ($order): mixed {
            return method_exists($order, $method) ? $order->$method() : null;
        };
        $dateCompleted = $get('get_date_completed');
        if (is_object($dateCompleted)
            && method_exists($dateCompleted, 'getTimestamp')) {
            $dateCompleted = (int) $dateCompleted->getTimestamp();
        }
        $money = static fn (mixed $v): ?float =>
            null === $v ? null : (float) $v;
        return [
            'discount_total' => $money($get('get_discount_total')),
            'discount_tax' => $money($get('get_discount_tax')),
            'shipping_total' => $money($get('get_shipping_total')),
            'shipping_tax' => $money($get('get_shipping_tax')),
            'cart_tax' => $money($get('get_cart_tax')),
            'total_tax' => $money($get('get_total_tax')),
            'customer_id' => null === $get('get_customer_id')
                ? null : (int) $get('get_customer_id'),
            'transaction_id' => null === $get('get_transaction_id')
                ? null : (string) $get('get_transaction_id'),
            'payment_method' => null === $get('get_payment_method')
                ? null : (string) $get('get_payment_method'),
            'date_completed' => $dateCompleted,
            'currency' => null === $get('get_currency')
                ? null : (string) $get('get_currency'),
            'payment_method_title' => null === $get('get_payment_method_title') ? null : (string) $get('get_payment_method_title'),
            'parent_id' => null === $get('get_parent_id') ? null : (int) $get('get_parent_id'),
        ];
    }

    /**
     * Persisted shape paidPayloadReducesMoney() and the item
     * gate compare against.
     *
     * Fix round 4 (wp-woo §1): the item types are EXPLICIT.
     * Woo's get_items() defaults to 'line_item' only
     * (abstract-wc-order.php), so the previous no-argument
     * call never saw shipping/fee rows (a REST shipping/fee
     * cut slipped the pre-check and got a dishonest 200 from
     * the swallowed Woo-layer throw) and coupon_codes was
     * always empty (echoing the order's own coupon_lines —
     * the normal REST client pattern — false-403'd a
     * legitimate edit). The unit stub masked both by
     * returning every type for a null argument; the stub now
     * mirrors Woo's real default.
     *
     * @param array{total:float,status?:string,date_paid?:bool} $before
     * @return array{total:float,status:string,date_paid:bool,
     *               items:array<int,array{total:float,subtotal:float,total_tax:float,quantity:float,type:string}>,
     *               coupon_codes:string[]}
     */
    public static function existingOrderShape(object $order, array $before): array
    {
        $items = [];
        $codes = [];
        if (method_exists($order, 'get_items')) {
            foreach ((array) $order->get_items(
                ['line_item', 'fee', 'shipping', 'coupon', 'tax']) as $item) {
                if (!is_object($item) || !method_exists($item, 'get_id')) {
                    continue;
                }
                $type = method_exists($item, 'get_type')
                    ? (string) $item->get_type() : '';
                // Fix round 5 (wp-woo 1): WC_Order_Item_Tax
                // has NO get_total()/get_total_tax()/
                // get_subtotal()/get_quantity() — its value
                // is get_tax_total()+get_shipping_tax_total().
                // Reading only generic getters made every tax
                // row 0.0, so remove_order_tax on a paid order
                // judged null and deleted the tax record.
                // WC_Order_Item_Coupon likewise has
                // get_discount()/get_discount_tax(), no
                // get_total(): its value is the negative
                // discount. Judge each type by its real API.
                if ('tax' === $type
                    || ('' === $type
                        && method_exists($item, 'get_tax_total'))) {
                    $value = (method_exists($item, 'get_tax_total')
                            ? (float) $item->get_tax_total() : 0.0)
                        + (method_exists($item, 'get_shipping_tax_total')
                            ? (float) $item->get_shipping_tax_total() : 0.0);
                    $row = ['total' => $value, 'subtotal' => $value,
                        'total_tax' => $value, 'quantity' => 1.0,
                        'type' => 'tax', 'discount' => 0.0,
                        'discount_tax' => 0.0];
                } elseif ('coupon' === $type
                    || ('' === $type
                        && method_exists($item, 'get_discount'))) {
                    $discount = method_exists($item, 'get_discount')
                        ? (float) $item->get_discount() : 0.0;
                    $discountTax = method_exists($item, 'get_discount_tax')
                        ? (float) $item->get_discount_tax() : 0.0;
                    $row = ['total' => -$discount,
                        'subtotal' => -$discount,
                        'total_tax' => -$discountTax,
                        'quantity' => 1.0, 'type' => 'coupon',
                        'discount' => $discount,
                        'discount_tax' => $discountTax,
                        'code' => method_exists($item, 'get_code')
                            ? strtolower(trim((string) $item->get_code()))
                            : ''];
                } else {
                    $row = [
                        'total' => method_exists($item, 'get_total')
                            ? (float) $item->get_total() : 0.0,
                        'subtotal' => method_exists($item, 'get_subtotal')
                            ? (float) $item->get_subtotal()
                            : (method_exists($item, 'get_total')
                                ? (float) $item->get_total() : 0.0),
                        'total_tax' => method_exists($item, 'get_total_tax')
                            ? (float) $item->get_total_tax() : 0.0,
                        'quantity' => method_exists($item, 'get_quantity')
                            ? (float) $item->get_quantity() : 0.0,
                        'type' => $type, 'discount' => 0.0,
                        'discount_tax' => 0.0,
                    ];
                }
                $row = OrderIdentityGuard::withIdentity($item, $row);
                $row['meta_by_mid'] = OrderIdentityGuard::metaByMid($item);
                $prod = method_exists($item, 'get_product') ? $item->get_product() : null;
                $row['sku'] = is_object($prod) && method_exists($prod, 'get_sku') ? (string) $prod->get_sku() : null;
                $items[(int) $item->get_id()] = $row;
                if (method_exists($item, 'get_code')) {
                    $code = trim((string) $item->get_code());
                    if ('' !== $code) {
                        $codes[] = $code;
                    }
                }
            }
        }
        return ['total' => (float) $before['total'],
            'status' => (string) ($before['status'] ?? ''),
            'date_paid' => !empty($before['date_paid']),
            'items' => $items, 'coupon_codes' => $codes,
            'meta_by_mid' => OrderIdentityGuard::metaByMid($order),
            'props' => (array) ($before['props']
                ?? self::orderProps($order))];
    }

    /**
     * Woo-layer paid-order gate (fix round 3, security §3.1):
     * woocommerce_before_order_object_save fires before the data
     * store update AND before save_items(), so throwing here
     * persists nothing — no total, no item, no coupon line.
     * Woo's save() catches and logs the exception and returns
     * the id; REST then re-fetches the unchanged order, and the
     * rejection is audited (checked) either way. The REST
     * pre-check above gives the named attacks a clean 403; this
     * gate is what makes admin AJAX, direct save() calls and
     * future surfaces safe by construction.
     *
     * @param mixed $order WC_Order being saved
     */
    public static function guardPaidOrderSave($order = null): void
    {
        if (!is_object($order)
            || self::currentUserId() <= 0 || self::canRefund()
            || !method_exists($order, 'get_id')) {
            return;
        }
        $orderId = (int) $order->get_id();
        if ($orderId <= 0) {
            return; // new order: nothing paid to protect yet
        }
        // Perf early exit (fix round 4, seo-perf): the fresh
        // persisted-order load ran on EVERY logged-in order
        // save, including customer checkout. An actor who
        // cannot edit orders (no edit_shop_orders /
        // manage_woocommerce / manage_options — a customer at
        // checkout, a subscriber) saving an order that is
        // unpaid in memory (no date_paid, unpaid status) has
        // no paid money to launder: the in-memory state is
        // Woo's own checkout state, not seller input. Anyone
        // who CAN edit orders always pays the fresh load —
        // their in-memory copy is exactly what an attacker
        // edits first. A paid-looking in-memory order is
        // gated whoever saves it.
        if (!self::actorCanEditOrders()) {
            $inMemory = self::orderSnapshot($order);
            if (!self::isPaidSnapshot($inMemory)) {
                return;
            }
        }
        $persisted = self::loadPersistedOrder($orderId, $order);
        if (null === $persisted) {
            return; // unresolvable here; REST pre-check + refund gates stand
        }
        $before = self::orderSnapshot($persisted);
        $after = self::orderSnapshot($order);
        $reason = self::paidOrderReductionReason($before, $after);
        if (null === $reason) {
            return;
        }
        AuditLog::recordRejection('paid_order_reduction_rejected',
            self::currentUserId(), [
                'surface' => 'woo_before_order_save',
                'order_id' => $orderId, 'reason' => $reason,
                'before_total' => $before['total'],
                'after_total' => $after['total'],
                'after_computed_total' => $after['computed_total'],
            ], 'order', $orderId);
        throw new \Exception(
            'کم‌کردن مبلغ سفارش پرداخت‌شده فقط با دسترسی بازپرداخت مدیر کل انجام می‌شود؛ مبلغ سفارش دست نخورد.');
    }

    /** Actor who can reach order-editing surfaces at all. */
    private static function actorCanEditOrders(): bool
    {
        if (!function_exists('current_user_can')) {
            return true; // unknown actor shape: gate, don't skip
        }
        return current_user_can('edit_shop_orders')
            || current_user_can('manage_woocommerce')
            || current_user_can('manage_options');
    }

    // ---------- paid-order ITEM gate (fix round 4) ----------

    /**
     * Pure item-AJAX decision: does this Woo admin order-item
     * request reduce a PAID order's money? $existing is the
     * persisted shape (existingOrderShape). Unpaid orders
     * return null (ordinary order management); additions and
     * increases on a paid order return null; anything that
     * deletes/cuts a positive item, adds a coupon or a
     * negative fee, or launders the paid status returns the
     * refusal reason. Unknown item ids on a delete fail
     * closed (the persisted shape is the truth; an id it does
     * not know cannot be proven harmless).
     *
     * @param array<string,mixed> $request $_REQUEST-shaped
     * @param array{total:float,status:string,date_paid:bool,items:array,coupon_codes:string[]} $existing
     */
    public static function orderItemAjaxReduction(
        string $action, array $request, array $existing
    ): ?string {
        // Cross-order membership FIRST, paid or not (fix
        // round 5, security 3.2): the attack names an
        // UNPAID order_id and a PAID order's item id;
        // wc_save_order_items resolves the item globally
        // and restores its stock before any delete filter
        // fires. Every posted item/shipping id must belong
        // to the named order's persisted shape, fail-closed
        // before Woo writes anything.
        if (in_array($action, ['remove_order_item',
                'save_order_items', 'calc_line_taxes',
                'add_order_item'], true)) {
            $posted = self::parsePostedItems($request['items'] ?? null);
            if (null !== $posted
                && null !== ($reason = self::crossOrderItemReason(
                    $posted, $existing))) {
                return $reason;
            }
            if ('remove_order_item' === $action) {
                foreach ((array) ($request['order_item_ids'] ?? []) as $id) {
                    if (!isset($existing['items'][WooRequestParse::absint($id)])) {
                        return 'cross_order_item';
                    }
                }
            }
        }
        if ('add_order_fee' === $action) {
            return self::feeAmountRefusal($request['amount'] ?? null);
        }
        if ('remove_order_tax' === $action
            && !isset($existing['items'][WooRequestParse::absint($request['rate_id'] ?? 0)])) {
            return 'cross_order_item';
        }
        if ('add_order_item' === $action) {
            foreach ((array) ($request['data'] ?? []) as $row) {
                if (is_array($row) && isset($row['qty'])) {
                    $qty = self::normalizeMoneyValue($row['qty']);
                    if (null === $qty || !is_finite($qty)
                        || $qty <= 0 || $qty > 1.0e6
                        || self::moneyValueNonFinite($row['qty'])) {
                        return 'item_quantity_invalid';
                    }
                }
            }
        }
        if (!self::isPaidSnapshot($existing)) {
            return null;
        }
        switch ($action) {
            case 'remove_order_item':
                $saveFirst = self::parsePostedItems($request['items'] ?? null);
                if (null !== $saveFirst
                    && null !== ($reason = self::saveOrderItemsReduction($saveFirst, $existing))) {
                    return $reason;
                }
                $ids = $request['order_item_ids'] ?? [];
                foreach ((array) $ids as $id) {
                    if (null !== ($reason = self::deleteItemReduction(WooRequestParse::absint($id), $existing))) {
                        return $reason;
                    }
                }
                return null;
            case 'remove_order_tax':
                return self::deleteItemReduction(
                    WooRequestParse::absint($request['rate_id'] ?? 0), $existing);
            case 'save_order_items':
            case 'calc_line_taxes':
                $items = self::parsePostedItems($request['items'] ?? null);
                return null === $items ? 'items_unparseable'
                    : self::saveOrderItemsReduction($items, $existing);
            case 'add_order_item':
                // Adding products increases the total; the
                // save-first payload riding along is the cut
                // vector, and a non-positive quantity is not a
                // legitimate addition.
                $saveFirst = self::parsePostedItems($request['items'] ?? null);
                if (null !== $saveFirst
                    && null !== ($reason = self::saveOrderItemsReduction($saveFirst, $existing))) {
                    return $reason;
                }
                foreach ((array) ($request['data'] ?? []) as $row) {
                    if (is_array($row) && isset($row['qty'])) {
                        $qty = self::normalizeMoneyValue($row['qty']);
                        if (null === $qty || $qty <= 0) {
                            return 'item_quantity_invalid';
                        }
                    }
                }
                return null;
            case 'add_coupon_discount':
                $code = strtolower(WooRequestParse::text($request['coupon'] ?? ''));
                $known = array_map(
                    static fn (string $c): string => strtolower(trim($c)),
                    (array) ($existing['coupon_codes'] ?? []));
                // Already-applied code: Woo errors before any
                // usage burn, so it may pass to Woo's own error.
                return '' !== $code && !in_array($code, $known, true)
                    ? 'coupon_added_to_paid_order' : null;
            case 'add_order_fee':
                return self::feeAmountRefusal($request['amount'] ?? null);
            case 'mark_order_status':
                $status = strtolower(WooRequestParse::text($request['status'] ?? ''));
                $status = str_starts_with($status, 'wc-') ? substr($status, 3) : $status;
                if ('refunded' === $status) {
                    return 'status_refunded';
                }
                if (empty($existing['date_paid'])
                    && in_array((string) ($existing['status'] ?? ''),
                        ['processing', 'completed'], true)
                    && '' !== $status
                    && !in_array($status, ['processing', 'completed'], true)) {
                    return 'paid_status_downgraded';
                }
                return null;
            default:
                // add_order_shipping / add_order_tax create a
                // zero/increasing row; remove_order_coupon
                // removes a discount (total rises). None reduce.
                return null;
        }
    }

    /**
     * Any posted order_item_id / shipping_method_id that is
     * not a member of the named order's persisted shape.
     * Unknown ids are refused too: Woo skips truly unknown
     * ids, but an id the shape cannot prove belongs here
     * is exactly the cross-order vector (fix round 5).
     */
    public static function crossOrderItemReason(
        array $items, array $existing
    ): ?string {
        foreach (['order_item_id', 'shipping_method_id'] as $key) {
            foreach ((array) ($items[$key] ?? []) as $rawId) {
                if (!isset($existing['items'][WooRequestParse::absint($rawId)])) {
                    return 'cross_order_item';
                }
            }
        }
        return null;
    }

    /** Deleting this persisted item: reduction reason or null. */
    private static function deleteItemReduction(int $itemId, array $existing): ?string
    {
        $item = $existing['items'][$itemId] ?? null;
        if (null === $item) {
            return 'unknown_item_delete';
        }
        // Coupon rows carry a negative total: deleting one
        // RAISES the order total, it is not a reduction.
        $value = (float) $item['total'] + (float) ($item['total_tax'] ?? 0);
        return $value > 0.01 ? 'paid_item_deleted' : null;
    }

    /**
     * wc_save_order_items() payload vs persisted shape. Woo
     * set_props()s every listed row from the payload (a
     * missing line_total wipes the row to ''), deletes qty-0
     * rows after restoring stock, and saves each item
     * directly — no order save ever fires. Any cut of a
     * positive row's total/subtotal/tax, a qty-0 delete of a
     * positive row, or a shipping-cost cut is a reduction.
     * Name/meta-only edits and increases pass. Unknown ids
     * are skipped by Woo itself (no DB change), so they pass.
     */
    public static function saveOrderItemsReduction(array $items, array $existing): ?string
    {
        // Membership before the paid check (fix round 5):
        // an unpaid order_id carrying a paid order's item
        // id is refused before stock/total effects, and
        // before earlier payload rows can persist (the
        // partial-persist 500 of security 3.2/3.7).
        if (null !== ($reason = self::crossOrderItemReason($items, $existing))) {
            return $reason;
        }
        if (!self::isPaidSnapshot($existing)) {
            return null;
        }
        foreach ((array) ($items['order_item_id'] ?? []) as $rawId) {
            $itemId = WooRequestParse::absint($rawId); // Woo absints
            $get = static fn (string $f): mixed =>
                $items[$f][$rawId] ?? $items[$f][$itemId] ?? null;
            $item = $existing['items'][$itemId] ?? null;
            if (null === $item) {
                continue;
            }
            $value = (float) $item['total'] + (float) ($item['total_tax'] ?? 0);
            $qty = $get('order_item_qty');
            if (null !== $qty) {
                $qtyValue = self::normalizeMoneyValue($qty);
                if ((null === $qtyValue || !is_finite($qtyValue)
                        || $qtyValue <= 0 || $qtyValue > 1.0e6)
                    && $value > 0.01) {
                    return 'paid_item_quantity_zero';
                }
                // Qty cut without a total cut restores stock
                // (fix round 5, wp-woo 3): judged alone.
                if (null !== $qtyValue
                    && $qtyValue < (float) ($item['quantity'] ?? 0)
                    && (float) $item['total'] > 0.01) {
                    return 'paid_item_quantity_cut';
                }
            }
            foreach (['line_total' => 'total', 'line_subtotal' => 'subtotal'] as $field => $key) {
                $posted = $get($field);
                if (null === $posted) {
                    // Absent field: Woo writes '' for this row.
                    if ((float) ($item[$key] ?? 0) > 0.01) {
                        return 'paid_item_total_wiped';
                    }
                    continue;
                }
                $amount = self::normalizeMoneyValue($posted);
                if (null === $amount) {
                    if ((float) ($item[$key] ?? 0) > 0.01) {
                        return 'paid_item_total_wiped';
                    }
                    continue;
                }
                if ($amount < (float) ($item[$key] ?? 0) - 0.01) {
                    return 'paid_item_total_cut';
                }
            }
            // Tax wipe (fix round 5, security 3.7): absent
            // or scalar line_tax makes Woo write taxes=[]
            // — previously judged null here and only caught
            // by the layer-2 throw AFTER earlier rows had
            // persisted (500 + partial DB change). Judge
            // line_tax AND line_subtotal_tax here, cleanly.
            if ((float) ($item['total_tax'] ?? 0) > 0.01) {
                foreach (['line_tax', 'line_subtotal_tax'] as $taxField) {
                    $tax = $get($taxField);
                    if (!is_array($tax)) {
                        return 'paid_item_tax_wiped';
                    }
                    $taxSum = 0.0;
                    foreach ($tax as $taxValue) {
                        $taxSum += self::normalizeMoneyValue($taxValue) ?? 0.0;
                    }
                    if (!is_finite($taxSum)
                        || $taxSum < (float) $item['total_tax'] - 0.01) {
                        return 'paid_item_tax_cut';
                    }
                }
            }
        }
        foreach ((array) ($items['shipping_method_id'] ?? []) as $rawId) {
            $itemId = WooRequestParse::absint($rawId);
            $get = static fn (string $f): mixed =>
                $items[$f][$rawId] ?? $items[$f][$itemId] ?? null;
            $item = $existing['items'][$itemId] ?? null;
            if (null === $item) {
                continue;
            }
            $posted = $get('shipping_cost') ?? 0;
            $amount = self::normalizeMoneyValue($posted) ?? 0.0;
            if (!is_finite($amount)
                || $amount < (float) $item['total'] - 0.01) {
                return 'paid_shipping_cut';
            }
            if ((float) ($item['total_tax'] ?? 0) > 0.01) {
                $tax = $get('shipping_taxes');
                if (!is_array($tax)) {
                    return 'paid_shipping_tax_wiped';
                }
                $taxSum = 0.0;
                foreach ($tax as $taxValue) {
                    $taxSum += self::normalizeMoneyValue($taxValue) ?? 0.0;
                }
                if ($taxSum < (float) $item['total_tax'] - 0.01) {
                    return 'paid_shipping_tax_cut';
                }
            }
        }
        return null;
    }

    /** Posted items: serialized string (admin JS) or array. */
    private static function parsePostedItems(mixed $items): ?array
    {
        if (is_array($items)) {
            return $items;
        }
        if (is_string($items) && '' !== trim($items)) {
            $parsed = [];
            parse_str($items, $parsed);
            return $parsed;
        }
        return null;
    }

    /** Audit + refuse one item-gate attempt (checked audit). */
    private static function rejectItemReduction(
        string $surface, int $orderId, string $reason, float $beforeTotal
    ): void {
        AuditLog::recordRejection('paid_order_reduction_rejected',
            self::currentUserId(), [
                'surface' => $surface, 'order_id' => $orderId,
                'reason' => $reason, 'before_total' => $beforeTotal,
            ], 'order', $orderId);
    }

    /**
     * Priority-0 pre-check on Woo's order-item AJAX: runs
     * before Woo's handler (its nonce/cap checks, stock
     * restore, item delete/save, coupon usage burn), so a
     * refused attempt changes nothing in the DB.
     */
    public static function guardOrderItemAjax(): void
    {
        if (self::currentUserId() <= 0 || self::canRefund()) {
            return;
        }
        $action = WooRequestParse::text($_REQUEST['action'] ?? '');
        $action = str_starts_with($action, 'woocommerce_')
            ? substr($action, strlen('woocommerce_')) : $action;
        // Parse as Woo (r7): mark=status GET+_wpnonce, rest
        // POST AJAX; absint order_id; nonce proof first.
        $mark = 'mark_order_status' === $action;
        if (!$mark && 'POST' !== ($_SERVER['REQUEST_METHOD'] ?? 'POST')) {
            return;
        }
        $nonceAction = $mark ? 'woocommerce-mark-order-status'
            : ('calc_line_taxes' === $action ? 'calc-totals' : 'order-item');
        // mark: check_admin_referer, no fallback (r8 3.1).
        if (!self::ajaxNonceOk($nonceAction,
                $mark ? '_wpnonce' : 'security', !$mark)) {
            return;
        }
        $src = $mark ? ($_GET ?: $_REQUEST) : ($_POST ?: $_REQUEST);
        $orderId = WooRequestParse::absint($src['order_id'] ?? 0);
        if ($orderId <= 0) {
            return; // Woo answers "invalid order" itself
        }
        $persisted = self::loadPersistedOrder($orderId);
        if (null === $persisted) {
            return;
        }
        $before = self::orderSnapshot($persisted);
        // No unpaid early exit (fix round 5): cross-order
        // item ids and INF fees are refused on unpaid
        // orders too; the decision itself passes ordinary
        // unpaid management.
        $reason = self::orderItemAjaxReduction($action, $src,
            self::existingOrderShape($persisted, $before));
        if (null === $reason) {
            return;
        }
        self::rejectItemReduction('ajax_' . $action, $orderId,
            $reason, (float) $before['total']);
        if ('mark_order_status' === $action && function_exists('wp_die')) {
            // Browser navigation surface, not XHR: honest 403 page.
            wp_die('کم‌کردن مبلغ سفارش پرداخت‌شده فقط با دسترسی بازپرداخت مدیر کل انجام می‌شود؛ سفارش دست نخورد.',
                '', ['response' => 403]);
        }
        if (function_exists('wp_send_json_error')) {
            wp_send_json_error([
                'code' => 'forbidden',
                'message' => 'کم‌کردن مبلغ سفارش پرداخت‌شده فقط با دسترسی بازپرداخت مدیر کل انجام می‌شود؛ سفارش دست نخورد.',
            ], 403);
        }
        exit;
    }

    /**
     * wc_save_order_items() backstop for non-AJAX callers
     * (calc_line_taxes save-first, future surfaces): the hook
     * fires before any item is written; throwing persists
     * nothing. The AJAX pre-check above answers the named
     * endpoints with a clean 403 first.
     *
     * @param mixed $orderId @param mixed $items
     */
    public static function guardBeforeSaveOrderItems($orderId = 0, $items = null): void
    {
        if (self::currentUserId() <= 0 || self::canRefund()
            || !is_array($items)) {
            return;
        }
        $orderId = (int) $orderId;
        $persisted = self::loadPersistedOrder($orderId);
        if (null === $persisted) {
            return;
        }
        $before = self::orderSnapshot($persisted);
        $reason = self::saveOrderItemsReduction($items,
            self::existingOrderShape($persisted, $before));
        if (null === $reason) {
            return;
        }
        self::rejectItemReduction('woo_before_save_order_items',
            $orderId, $reason, (float) $before['total']);
        throw new \Exception(
            'کم‌کردن مبلغ سفارش پرداخت‌شده فقط با دسترسی بازپرداخت مدیر کل انجام می‌شود؛ سفارش دست نخورد.');
    }

    /** Resolve a persisted order item object by id, or null. */
    private static function loadPersistedItem(int $itemId): ?object
    {
        if ($itemId <= 0) {
            return null;
        }
        try {
            if (class_exists('WC_Order_Factory')
                && method_exists('WC_Order_Factory', 'get_order_item')) {
                $item = \WC_Order_Factory::get_order_item($itemId);
                return is_object($item) ? $item : null;
            }
            // Unit seam: tests register fake persisted items.
            $item = $GLOBALS['jaam_persisted_order_items'][$itemId] ?? null;
            return is_object($item) ? $item : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Item-delete decision shared by the two delete hooks:
     * reason when deleting this item reduces a paid order.
     */
    private static function itemDeleteReason(object $item): ?array
    {
        $orderId = method_exists($item, 'get_order_id')
            ? (int) $item->get_order_id() : 0;
        if ($orderId <= 0) {
            return null;
        }
        $persisted = self::loadPersistedOrder($orderId);
        if (null === $persisted) {
            return null;
        }
        $before = self::orderSnapshot($persisted);
        if (!self::isPaidSnapshot($before)) {
            return null;
        }
        $existing = self::existingOrderShape($persisted, $before);
        $itemId = method_exists($item, 'get_id') ? (int) $item->get_id() : 0;
        // Judge the PERSISTED row, not the in-memory copy an
        // attacker may have zeroed before deleting.
        $reason = self::deleteItemReduction($itemId, $existing);
        return null === $reason ? null
            : [$reason, $orderId, (float) $before['total']];
    }

    /**
     * woocommerce_before_delete_order_item: fires inside
     * wc_delete_order_item() and the item data store delete,
     * before the row is removed. Throwing aborts the delete
     * (Woo's remove_order_item catches Exception; the AJAX
     * pre-check has already answered that path with 403
     * before any stock restore).
     *
     * @param mixed $itemId
     */
    public static function guardBeforeDeleteOrderItem($itemId = 0): void
    {
        if (self::currentUserId() <= 0 || self::canRefund()) {
            return;
        }
        $item = self::loadPersistedItem((int) $itemId);
        if (null === $item) {
            return;
        }
        $verdict = self::itemDeleteReason($item);
        if (null === $verdict) {
            return;
        }
        self::rejectItemReduction('woo_before_delete_order_item',
            $verdict[1], $verdict[0], $verdict[2]);
        throw new \Exception(
            'حذف ردیف سفارش پرداخت‌شده فقط با دسترسی بازپرداخت مدیر کل انجام می‌شود؛ سفارش دست نخورد.');
    }

    /**
     * woocommerce_pre_delete_order_item filter ($item->delete()):
     * returning false refuses the delete cleanly, no throw.
     *
     * @param mixed $check @param mixed $item @param mixed $force
     * @return mixed
     */
    public static function guardPreDeleteOrderItem($check, $item = null, $force = false)
    {
        if (null !== $check || !is_object($item)
            || self::currentUserId() <= 0 || self::canRefund()) {
            return $check;
        }
        $verdict = self::itemDeleteReason($item);
        if (null === $verdict) {
            return $check;
        }
        self::rejectItemReduction('woo_pre_delete_order_item',
            $verdict[1], $verdict[0], $verdict[2]);
        return false;
    }

    /**
     * woocommerce_before_order_item_object_save: every
     * $item->save(), before the data store writes. Existing
     * row cut on a paid order (direct set_total()+save(), the
     * add_item fee row) and a NEW negative fee row from an
     * order-editing actor (the negative-fee ruling) are
     * refused; coupon rows (customer checkout discounts),
     * increases and unpaid orders pass.
     *
     * @param mixed $item @param mixed $dataStore
     */
    public static function guardBeforeOrderItemSave($item = null, $dataStore = null): void
    {
        if (!is_object($item) || self::currentUserId() <= 0
            || self::canRefund() || !method_exists($item, 'get_order_id')) {
            return;
        }
        $orderId = (int) $item->get_order_id();
        $itemId = method_exists($item, 'get_id') ? (int) $item->get_id() : 0;
        $type = method_exists($item, 'get_type') ? (string) $item->get_type() : '';
        $total = method_exists($item, 'get_total') ? (float) $item->get_total() : 0.0;
        if ($itemId <= 0) {
            // New row: a negative fee is a discount/refund by
            // another name. Only order-editing actors are
            // judged — a checkout plugin's negative fee for a
            // customer is not the seller surface. Fix round
            // 5 (wp-woo 3): a new negative line_item/shipping
            // row from an order-editing actor is the same
            // discount; non-finite totals never persist.
            if (!is_finite($total) && self::actorCanEditOrders()) {
                self::rejectItemReduction('woo_new_item_non_finite',
                    $orderId, 'item_total_non_finite', 0.0);
                throw new \Exception(
                    'مبلغ ردیف سفارش معتبر نیست؛ سفارش دست نخورد.');
            }
            if (in_array($type, ['fee', 'line_item', 'shipping'], true)
                && $total < -0.01
                && self::actorCanEditOrders()) {
                self::rejectItemReduction('woo_new_negative_fee_item',
                    $orderId, 'negative_fee', 0.0);
                throw new \Exception(
                    'کارمزد منفی روی سفارش فقط با دسترسی بازپرداخت مدیر کل انجام می‌شود.');
            }
            // New coupon row on a paid order (add_item path
            // that bypasses apply_coupon): same ruling.
            if ('coupon' !== $type || $orderId <= 0) {
                return;
            }
        }
        if ($orderId <= 0) {
            return;
        }
        $persisted = self::loadPersistedOrder($orderId);
        if (null === $persisted) {
            return;
        }
        $before = self::orderSnapshot($persisted);
        if (!self::isPaidSnapshot($before)) {
            return;
        }
        $existing = self::existingOrderShape($persisted, $before);
        $reason = null;
        if ($itemId <= 0) {
            $code = method_exists($item, 'get_code')
                ? strtolower(trim((string) $item->get_code())) : '';
            $known = array_map(
                static fn (string $c): string => strtolower(trim($c)),
                $existing['coupon_codes']);
            if ('' === $code || !in_array($code, $known, true)) {
                $reason = 'coupon_added_to_paid_order';
            }
        } else {
            $row = $existing['items'][$itemId] ?? null;
            if (null === $row && self::actorCanEditOrders()) {
                // Item id the named order does not own
                // (cross-order save, fix round 5).
                $reason = 'cross_order_item';
            } elseif (null !== $row && 'coupon' !== $type) {
                // Tax rows: value via get_tax_total() +
                // get_shipping_tax_total() (no get_total).
                $newTotal = 'tax' === $type
                    ? (method_exists($item, 'get_tax_total')
                            ? (float) $item->get_tax_total() : 0.0)
                        + (method_exists($item, 'get_shipping_tax_total')
                            ? (float) $item->get_shipping_tax_total() : 0.0)
                    : $total;
                $newValue = $newTotal + ('tax' === $type ? 0.0
                    : (method_exists($item, 'get_total_tax')
                        ? (float) $item->get_total_tax() : 0.0));
                $oldValue = (float) $row['total']
                    + ('tax' === $type ? 0.0
                        : (float) ($row['total_tax'] ?? 0));
                if (!is_finite($newValue)
                    || $newValue < $oldValue - 0.01) {
                    $reason = 'paid_item_total_cut';
                }
                // Subtotal-only cut (coupon base rewrite)
                // and qty-only cut (stock restore) judged
                // too (fix round 5, wp-woo 3).
                if (null === $reason && method_exists($item, 'get_subtotal')
                    && (float) $item->get_subtotal()
                        < (float) ($row['subtotal'] ?? $row['total']) - 0.01) {
                    $reason = 'paid_item_subtotal_cut';
                }
                if (null === $reason && method_exists($item, 'get_quantity')
                    && (float) $item->get_quantity()
                        < (float) ($row['quantity'] ?? 0)
                    && (float) $row['total'] > 0.01) {
                    $reason = 'paid_item_quantity_cut';
                }
                if (null === $reason
                    && OrderIdentityGuard::itemIdentityChanged($item, $row)) {
                    $reason = 'paid_item_identity_changed';
                }
            }
        }
        if (null === $reason) {
            return;
        }
        self::rejectItemReduction('woo_before_order_item_save',
            $orderId, $reason, (float) $before['total']);
        throw new \Exception(
            'کم‌کردن مبلغ سفارش پرداخت‌شده فقط با دسترسی بازپرداخت مدیر کل انجام می‌شود؛ سفارش دست نخورد.');
    }

    /**
     * woocommerce_order_applied_coupon: fires inside
     * WC_Order::apply_coupon() after validation but BEFORE
     * set_coupon_discount_amounts(), save() and
     * increase_usage_count(). Throwing here means a coupon
     * aimed at a paid order by a non-refund actor neither
     * discounts nor burns usage (security §3.4) — the old
     * order-save throw came after the burn had already run.
     *
     * @param mixed $coupon @param mixed $order
     */
    public static function guardAppliedCoupon($coupon = null, $order = null): void
    {
        if (!is_object($order) || self::currentUserId() <= 0
            || self::canRefund() || !method_exists($order, 'get_id')) {
            return;
        }
        $orderId = (int) $order->get_id();
        $persisted = $orderId > 0 ? self::loadPersistedOrder($orderId, $order) : null;
        $snapshot = self::orderSnapshot($persisted ?? $order);
        if (!self::isPaidSnapshot($snapshot)) {
            return; // unpaid: coupon is ordinary management
        }
        // Re-applying a coupon already on the persisted order
        // (REST echo cycle) is not a new discount.
        $code = is_object($coupon) && method_exists($coupon, 'get_code')
            ? strtolower(trim((string) $coupon->get_code())) : '';
        if ('' !== $code && null !== $persisted) {
            $known = array_map(
                static fn (string $c): string => strtolower(trim($c)),
                self::existingOrderShape($persisted, $snapshot)['coupon_codes']);
            if (in_array($code, $known, true)) {
                return;
            }
        }
        self::rejectItemReduction('woo_order_applied_coupon',
            $orderId, 'coupon_added_to_paid_order', (float) $snapshot['total']);
        throw new \Exception(
            'افزودن کوپن به سفارش پرداخت‌شده فقط با دسترسی بازپرداخت مدیر کل انجام می‌شود؛ کوپن مصرف نشد.');
    }

    public static function guardRefundAdmin(): void
    {
        if (self::canRefund() || !self::isRefundAdminRequest($_REQUEST)) {
            return;
        }
        // Only order surfaces: an unrelated 'refund' string elsewhere
        // in wp-admin is not a financial action.
        $screen = (string) ($_REQUEST['post_type'] ?? $_REQUEST['page'] ?? '');
        $isOrderSurface = str_contains($screen, 'shop_order')
            || str_contains($screen, 'wc-orders')
            || isset($_REQUEST['order_id'])
            || (isset($_REQUEST['post_ID'])
                && 'shop_order' === (function_exists('get_post_type')
                    ? (string) get_post_type((int) $_REQUEST['post_ID']) : ''));
        if (!$isOrderSurface) {
            return;
        }
        self::rejectRefund('admin');
        if (function_exists('wp_die')) {
            wp_die('بازپرداخت فقط با دسترسی مدیر کل انجام می‌شود.', '', ['response' => 403]);
        }
        exit;
    }

    private static bool $revertingRefundStatus = false;

    /**
     * Woo-layer refund creation gate: fires before the refund is
     * saved; throwing is caught by wc_create_refund and returned
     * as WP_Error, so no refund row, payment or restock happens.
     *
     * @param mixed $refund @param mixed $args
     */
    public static function guardCreateRefund($refund = null, $args = null): void
    {
        if (self::currentUserId() <= 0 || self::canRefund()) {
            return; // system/gateway actor, or refund-capable admin
        }
        self::rejectRefund('woo_create_refund');
        throw new \Exception('بازپرداخت فقط با دسترسی مدیر کل انجام می‌شود.');
    }

    /**
     * Woo-layer status backstop: an order that reached refunded
     * through any surface by a logged-in user without the refund
     * capability is reverted to its previous status and audited.
     * Route/admin gates above are primary (they refuse before
     * anything persists); this catches future surfaces.
     *
     * @param mixed $orderId @param mixed $from @param mixed $to @param mixed $order
     */
    public static function guardStatusRefunded($orderId = 0, $from = '', $to = '', $order = null): void
    {
        if (self::$revertingRefundStatus || 'refunded' !== (string) $to
            || self::currentUserId() <= 0 || self::canRefund()) {
            return;
        }
        self::rejectRefund('woo_status_changed');
        if (is_object($order) && method_exists($order, 'update_status')) {
            $revertTo = '' !== (string) $from && 'refunded' !== (string) $from
                ? (string) $from : 'pending';
            self::$revertingRefundStatus = true;
            try {
                $order->update_status($revertTo,
                    'بازگردانی خودکار: تغییر وضعیت به بازپرداخت‌شده بدون دسترسی بازپرداخت انجام شده بود.');
            } finally {
                self::$revertingRefundStatus = false;
            }
        }
    }

    /**
     * Fee through admin order AJAX: negative is the refund
     * ruling; INF/absurd (amount="1e999" floatvals to INF
     * in Woo) is refused before the handler so no INF fee
     * row or overflowed total persists (fix round 5).
     */
    public static function guardNegativeFeeAjax(): void
    {
        if (!self::ajaxNonceOk('order-item', 'security')
            || self::canRefund()) {
            return; // Woo dies on its nonce; no audit (r7)
        }
        $src = $_POST ?: $_REQUEST;
        $refusal = self::feeAmountRefusal(
            WooRequestParse::clean($src['amount'] ?? null));
        if (null === $refusal) {
            return;
        }
        $orderId = WooRequestParse::absint($src['order_id'] ?? 0);
        AuditLog::recordRejectionRateLimited(
            'negative_fee' === $refusal
                ? 'refund_attempt_rejected'
                : 'paid_order_reduction_rejected',
            self::currentUserId(), [
                'surface' => 'admin_fee', 'reason' => $refusal,
                'order_id' => $orderId,
            ], 'order', 0);
        if (function_exists('wp_send_json_error')) {
            wp_send_json_error([
                'code' => 'forbidden',
                'message' => 'negative_fee' === $refusal
                    ? 'کارمزد منفی روی سفارش فقط با دسترسی مدیر کل انجام می‌شود.'
                    : 'مبلغ کارمزد معتبر نیست؛ سفارش دست نخورد.',
            ], 403);
        }
        exit;
    }

    /**
     * woocommerce_delete_refund priority 0 (fix round 5,
     * security 3.1): seller without jaam_refund_orders is
     * refused + audited before Woo deletes the refund
     * record — zero DB change. Refund-cap holders pass.
     */
    public static function guardDeleteRefundAjax(): void
    {
        if (!self::ajaxNonceOk('order-item', 'security')
            || self::canRefund()) {
            return; // Woo dies on its nonce; no audit (r7)
        }
        $src = $_POST ?: $_REQUEST;
        $ids = WooRequestParse::absintList($src['refund_id'] ?? []);
        AuditLog::recordRejectionRateLimited('refund_attempt_rejected',
            self::currentUserId(), [
                'surface' => 'ajax_delete_refund',
                'refund_ids' => $ids,
            ], 'order', 0);
        if (function_exists('wp_send_json_error')) {
            wp_send_json_error([
                'code' => 'forbidden',
                'message' => 'حذف سند بازپرداخت فقط با دسترسی مدیر کل انجام می‌شود؛ سند دست نخورد.',
            ], 403);
        }
        exit;
    }

    /**
     * woocommerce_delete_order_note priority 0 (fix round
     * 5): notes are the operational audit trail. Without
     * jaam_refund_orders deletion is refused + audited
     * (zero DB change); with it, the deletion is audited
     * BEFORE Woo runs and an audit failure blocks it.
     */
    /** Woo AJAX nonce proof (r6: no audit before proof). */
    private static function ajaxNonceOk(
        string $action, string $field, bool $fallback = true
    ): bool {
        $n = WooRequestParse::nonce($_REQUEST, $field, $fallback);
        return '' !== $n && function_exists('wp_verify_nonce') && wp_verify_nonce($n, $action);
    }

    public static function guardDeleteOrderNoteAjax(): void
    {
        $noteId = WooRequestParse::intval(($_POST ?: $_REQUEST)['note_id'] ?? 0);
        if (!self::ajaxNonceOk('delete-order-note', 'security')) {
            return; // Woo refuses; no success/rejection audit
        }
        if (!self::canRefund()) {
            AuditLog::recordRejectionRateLimited('paid_order_reduction_rejected',
                self::currentUserId(), [
                    'surface' => 'ajax_delete_order_note',
                    'reason' => 'order_note_delete_forbidden',
                    'note_id' => $noteId,
                ], 'order_note', $noteId);
            if (function_exists('wp_send_json_error')) {
                wp_send_json_error([
                    'code' => 'forbidden',
                    'message' => 'حذف یادداشت سفارش فقط با دسترسی مدیر کل انجام می‌شود؛ یادداشت دست نخورد.',
                ], 403);
            }
            exit;
        }
        // Success audit only after cap + target proof (r6).
        $note = function_exists('get_comment') && $noteId > 0 ? get_comment($noteId) : null;
        if (!current_user_can('edit_shop_orders') || !is_object($note)
            || 'order_note' !== (string) ($note->comment_type ?? '')) {
            return;
        }
        if (!AuditLog::recordChecked('order_note_deleted',
                self::currentUserId(), ['note_id' => $noteId],
                'order_note', $noteId)) {
            if (function_exists('wp_send_json_error')) {
                wp_send_json_error([
                    'code' => 'audit_failed',
                    'message' => 'ثبت حسابرسی انجام نشد؛ یادداشت حذف نشد.',
                ], 500);
            }
            exit;
        }
    }

    // ---------- order custom-fields meta (fix round 5) ----------

    /**
     * Pure order-meta decision: given posted custom-fields
     * (meta[mid][key/value], metakeyinput/metavalue,
     * deletemeta[mid]) and persisted meta by mid, return
     * [sanitizedPosted, changes, blocked]. Renaming/adding
     * to a protected, money or _jaam_ key, and deleting a
     * money/_jaam_ row, is blocked for non-admins (Woo's
     * handle_metadata_changes checks none of this);
     * legitimate changes are named for audit. Admins pass
     * unchanged but changes are still reported for audit.
     *
     * @param array<string,mixed> $posted
     * @param array<int,array{key:string,value:mixed}> $existingByMid
     * @return array{0:array<string,mixed>,1:array<int,array<string,mixed>>,2:array<int,array<string,mixed>>}
     */
    public static function orderMetaDecision(
        array $posted, array $existingByMid, bool $isAdmin
    ): array {
        $changes = [];
        $blocked = [];
        $guarded = static fn (string $key): bool =>
            str_starts_with($key, '_jaam_')
            || in_array($key, self::ORDER_MONEY_META_KEYS, true)
            || (str_starts_with($key, '_')
                && !str_starts_with($key, '_jaam_'));
        // Note: every underscore key is protected in WP;
        // the explicit lists above name the money/_jaam_
        // subset for the audit reason.
        $reason = static fn (string $key): string =>
            in_array($key, self::ORDER_MONEY_META_KEYS, true)
                ? 'order_meta_money_key'
                : (str_starts_with($key, '_jaam_')
                    ? 'order_meta_jaam_key' : 'order_meta_protected_key');
        foreach ((array) ($posted['meta'] ?? []) as $mid => $entry) {
            if (!is_array($entry) || !isset($existingByMid[(int) $mid])) {
                continue;
            }
            $oldKey = (string) $existingByMid[(int) $mid]['key'];
            $newKey = trim((string) ($entry['key'] ?? ''));
            $newValue = $entry['value'] ?? null;
            if ($newKey === $oldKey
                && (string) $newValue
                    === (string) $existingByMid[(int) $mid]['value']) {
                continue;
            }
            if (!$isAdmin && ($guarded($newKey) || $guarded($oldKey))) {
                $blocked[] = ['mid' => (int) $mid, 'from' => $oldKey,
                    'to' => $newKey, 'reason' => $reason(
                        $guarded($newKey) ? $newKey : $oldKey)];
                // Restore the persisted row in the posted
                // shape so Woo applies no change for it.
                $posted['meta'][$mid] = [
                    'key' => $oldKey,
                    'value' => $existingByMid[(int) $mid]['value'],
                ];
                continue;
            }
            $changes[] = ['mid' => (int) $mid, 'from' => $oldKey,
                'to' => $newKey, 'action' => $newKey !== $oldKey
                    ? 'rename' : 'update'];
        }
        $newKey = trim((string) ($posted['metakeyinput'] ?? ''));
        if ('' !== $newKey) {
            if (!$isAdmin && $guarded($newKey)) {
                $blocked[] = ['mid' => 0, 'from' => '', 'to' => $newKey,
                    'reason' => $reason($newKey)];
                $posted['metakeyinput'] = '';
                $posted['metavalue'] = '';
            } else {
                $changes[] = ['mid' => 0, 'from' => '', 'to' => $newKey,
                    'action' => 'add'];
            }
        }
        foreach (array_keys((array) ($posted['deletemeta'] ?? [])) as $mid) {
            $oldKey = (string) ($existingByMid[(int) $mid]['key'] ?? '');
            if ('' === $oldKey) {
                continue;
            }
            if (!$isAdmin && $guarded($oldKey)) {
                $blocked[] = ['mid' => (int) $mid, 'from' => $oldKey,
                    'to' => '', 'reason' => $reason($oldKey)];
                unset($posted['deletemeta'][$mid]);
                continue;
            }
            $changes[] = ['mid' => (int) $mid, 'from' => $oldKey,
                'to' => '', 'action' => 'delete'];
        }
        return [$posted, $changes, $blocked];
    }

    /** Persisted order meta by mid, or [] when unresolvable. */
    private static function persistedOrderMeta(object $order): array
    {
        $out = [];
        if (method_exists($order, 'get_meta_data')) {
            foreach ((array) $order->get_meta_data() as $meta) {
                if (is_object($meta) && method_exists($meta, 'get_data')) {
                    $data = $meta->get_data();
                    $out[(int) ($data['id'] ?? 0)] = [
                        'key' => (string) ($data['key'] ?? ''),
                        'value' => $data['value'] ?? null,
                    ];
                } elseif (is_object($meta)) {
                    $out[(int) ($meta->id ?? 0)] = [
                        'key' => (string) ($meta->key ?? ''),
                        'value' => $meta->value ?? null,
                    ];
                }
            }
        }
        return $out;
    }

    private static function actorIsAdmin(): bool
    {
        return function_exists('current_user_can')
            && current_user_can('manage_options');
    }

    /**
     * woocommerce_process_shop_order_meta priority 0: runs
     * BEFORE CustomMetaBox::handle_metadata_changes() in
     * the same request, so sanitizing $_POST here is what
     * Woo then applies. Blocked rows are restored to their
     * persisted shape (zero DB change for them), every
     * blocked attempt and every legitimate change by a
     * non-admin is audited (fix round 5, security 3.4).
     *
     * @param mixed $orderId @param mixed $order
     */
    public static function guardOrderMetaForm($orderId = 0, $order = null): void
    {
        if (self::currentUserId() <= 0) {
            return;
        }
        if (!isset($_POST['meta']) && !isset($_POST['metakeyinput'])
            && !isset($_POST['deletemeta'])) {
            return;
        }
        $orderId = (int) $orderId;
        $persisted = $orderId > 0
            ? self::loadPersistedOrder($orderId,
                is_object($order) ? $order : null) : null;
        $existing = null !== $persisted
            ? self::persistedOrderMeta($persisted) : [];
        [$sanitized, $changes, $blocked] = self::orderMetaDecision(
            $_POST, $existing, self::actorIsAdmin());
        $_POST['meta'] = $sanitized['meta'] ?? ($_POST['meta'] ?? null);
        if (isset($sanitized['metakeyinput'])) {
            $_POST['metakeyinput'] = $sanitized['metakeyinput'];
            $_POST['metavalue'] = $sanitized['metavalue'] ?? '';
        }
        if (isset($_POST['deletemeta'])) {
            $_POST['deletemeta'] = $sanitized['deletemeta'] ?? [];
        }
        if ([] !== $blocked) {
            AuditLog::recordRejectionRateLimited('order_meta_rejected',
                self::currentUserId(), [
                    'surface' => 'order_form', 'order_id' => $orderId,
                    'blocked' => $blocked,
                ], 'order', $orderId);
        }
        if ([] !== $changes && !self::actorIsAdmin()) {
            AuditLog::recordChecked('order_meta_changed',
                self::currentUserId(), [
                    'surface' => 'order_form', 'order_id' => $orderId,
                    'changes' => $changes,
                ], 'order', $orderId);
        }
    }

    /**
     * order_add_meta / order_delete_meta AJAX priority 0:
     * Woo already requires manage_woocommerce +
     * edit_others_shop_orders there (seller cannot reach
     * it), but the surface was unaudited and rename-to-
     * protected was only checked for the NEW key. Audit
     * every attempt; block money/_jaam_ targets for
     * non-admins before Woo runs.
     */
    public static function guardOrderMetaAjax(): void
    {
        // Woo's CustomMetaBox AJAX names the order post_id
        // (live-found fix round 5 E: reading only order_id
        // judged deletes against an empty persisted shape and
        // audited order_id 0).
        $src = $_POST ?: $_REQUEST;
        $orderId = WooRequestParse::intval($src['order_id'] ?? $src['post_id'] ?? 0);
        if (self::currentUserId() <= 0) {
            return;
        }
        $isDelete = str_contains((string) ($_REQUEST['action'] ?? ''), 'delete');
        $nonceOk = $isDelete
            ? self::ajaxNonceOk('delete-meta_' . WooRequestParse::intval($src['id'] ?? 0), '_ajax_nonce')
            : self::ajaxNonceOk('add-meta', '_ajax_nonce-add-meta');
        if (!$nonceOk) {
            return; // Woo refuses; no changed/rejection audit
        }
        if (self::actorIsAdmin()) {
            // Changed audit only after nonce+cap+target
            // proof (r6 wp-woo 11), never unconditionally.
            $order = $orderId > 0 ? self::loadPersistedOrder($orderId) : null;
            $targetOk = null !== $order && ($isDelete
                ? isset(self::persistedOrderMeta($order)[WooRequestParse::intval($src['id'] ?? 0)])
                : '' !== WooRequestParse::text($src['metakeyinput'] ?? $src['metakeyselect'] ?? ''));
            if ($targetOk && current_user_can('manage_woocommerce')
                && current_user_can('edit_others_shop_orders')) {
                AuditLog::recordChecked('order_meta_changed',
                    self::currentUserId(), [
                        'surface' => (string) ($_REQUEST['action'] ?? ''),
                        'order_id' => $orderId,
                    ], 'order', $orderId);
            }
            return;
        }
        $persisted = $orderId > 0 ? self::loadPersistedOrder($orderId) : null;
        $existing = null !== $persisted
            ? self::persistedOrderMeta($persisted) : [];
        $posted = [
            'meta' => $src['meta'] ?? [],
            'metakeyinput' => WooRequestParse::text($src['metakeyinput'] ?? $src['metakeyselect'] ?? ''),
            'metavalue' => $src['metavalue'] ?? '',
            'deletemeta' => isset($src['id'])
                ? [WooRequestParse::intval($src['id']) => '1'] : [],
        ];
        [, $changes, $blocked] = self::orderMetaDecision(
            $posted, $existing, false);
        if ([] !== $blocked) {
            AuditLog::recordRejectionRateLimited('order_meta_rejected',
                self::currentUserId(), [
                    'surface' => (string) ($_REQUEST['action'] ?? ''),
                    'reason' => 'order_meta_blocked',
                    'order_id' => $orderId, 'blocked' => $blocked,
                ], 'order', 0);
            if (function_exists('wp_send_json_error')) {
                wp_send_json_error([
                    'code' => 'forbidden',
                    'message' => 'تغییر این کلید متای سفارش فقط با دسترسی مدیر کل انجام می‌شود؛ سفارش دست نخورد.',
                ], 403);
            }
            exit;
        }
        // Changed audit only when Woo's cap gate would let
        // the change land (nonce already proven above).
        $wooWouldApply = function_exists('current_user_can')
            && current_user_can('manage_woocommerce')
            && current_user_can('edit_others_shop_orders');
        if ([] !== $changes && $wooWouldApply) {
            AuditLog::recordChecked('order_meta_changed',
                self::currentUserId(), [
                    'surface' => (string) ($_REQUEST['action'] ?? ''),
                    'order_id' => $orderId, 'changes' => $changes,
                ], 'order', $orderId);
        }
    }

    /** Seller may not create pages (FAQ/licenses edit only, §7.1). */
    public static function guardPageCreation(): void
    {
        if (!self::currentIsSeller()) {
            return;
        }
        $pagenow = (string) ($GLOBALS['pagenow'] ?? '');
        if ('post-new.php' === $pagenow
            && 'page' === (string) ($_GET['post_type'] ?? '')) {
            if (function_exists('wp_die')) {
                wp_die('ساخت برگه تازه با حساب فروشنده ممکن نیست.', '', ['response' => 403]);
            }
            exit;
        }
    }

    /** @param mixed $prepared @param mixed $request @return mixed */
    public static function guardRestPageCreate($prepared, $request = null)
    {
        if (!self::currentIsSeller() || !is_object($prepared)
            || !empty($prepared->ID)) {
            return $prepared;
        }
        if (class_exists('WP_Error')) {
            return new \WP_Error('forbidden',
                'ساخت برگه تازه با حساب فروشنده ممکن نیست.', ['status' => 403]);
        }
        return $prepared;
    }

    // ---------- auth surface ----------

    /** @param mixed $available @param mixed $user */
    public static function appPasswordsAvailable($available, $user = null): bool
    {
        $roles = is_object($user) ? array_values((array) ($user->roles ?? [])) : [];
        if (in_array(CapabilityMatrix::ROLE, $roles, true)) {
            return false;
        }
        return (bool) $available;
    }

    /** Revoke existing app passwords when the seller role is granted. */
    public static function onRoleGranted(int $userId, string $role): void
    {
        if (CapabilityMatrix::ROLE !== $role) {
            return;
        }
        if (class_exists('WP_Application_Passwords')
            && method_exists('WP_Application_Passwords', 'delete_all_application_passwords')) {
            \WP_Application_Passwords::delete_all_application_passwords($userId);
        }
        AuditLog::recordChecked('app_passwords_revoked', self::currentUserId(),
            ['target_user' => $userId], 'user', $userId);
    }

    /** @param array<string,mixed> $methods @return array<string,mixed> */
    public static function xmlrpcMethods(array $methods): array
    {
        unset($methods['pingback.ping'], $methods['pingback.extensions.getPingbacks']);
        return $methods;
    }

    /**
     * Password-reset rate limit: 3/hour per resolved account and
     * per IP (§7.1). Counting keys on the resolved account id, so
     * rotating username/email of the same account cannot bypass.
     * The response never changes: excess only stops the email.
     *
     * @param mixed $errors @param mixed $userData
     */
    public static function lostPasswordPost($errors = null, $userData = null): void
    {
        self::$resetBlocked = false;
        $userId = is_object($userData) ? (int) ($userData->ID ?? 0) : 0;
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $keys = [];
        if ($userId > 0) {
            $keys[] = 'jaam_pwreset_u_' . $userId;
        }
        if ('' !== $ip) {
            $keys[] = 'jaam_pwreset_i_' . hash('sha256', $ip);
        }
        foreach ($keys as $key) {
            $count = function_exists('get_transient') ? (int) get_transient($key) : 0;
            $count++;
            if (function_exists('set_transient')) {
                set_transient($key, $count, 3600);
            }
            if ($count > self::RESET_LIMIT) {
                self::$resetBlocked = true;
            }
        }
    }

    /** @param mixed $send */
    public static function sendRetrievePasswordEmail($send): bool
    {
        return self::$resetBlocked ? false : (bool) $send;
    }

    // ---------- comment scoping ----------

    /** @param mixed $query WP_Comment_Query */
    public static function scopeCommentQuery($query): void
    {
        if (!self::currentIsSeller() || !is_object($query)) {
            return;
        }
        if (isset($query->query_vars) && is_array($query->query_vars)) {
            $query->query_vars['post_type'] = 'product';
        }
    }

    /**
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public static function scopeRestCommentQuery(array $args): array
    {
        if (self::currentIsSeller()) {
            $args['post_type'] = 'product';
        }
        return $args;
    }

    /**
     * Menu/dashboard counts for the seller count product reviews
     * only — never the whole-site comment count (§7.1).
     *
     * @param mixed $counts @param mixed $postId
     * @return mixed
     */
    public static function scopeCommentCounts($counts, $postId = 0)
    {
        if (!self::currentIsSeller() || (int) $postId > 0) {
            return $counts;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_results')) {
            return $counts;
        }
        $rows = $wpdb->get_results(
            "SELECT comment_approved, COUNT(*) AS n FROM {$wpdb->comments} c "
            . "JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID "
            . "WHERE p.post_type = 'product' GROUP BY comment_approved"
        );
        $out = (object) ['moderated' => 0, 'approved' => 0, 'spam' => 0,
            'trash' => 0, 'post-trashed' => 0, 'total_comments' => 0, 'all' => 0];
        foreach ((array) $rows as $row) {
            $n = (int) ($row->n ?? 0);
            $out->total_comments += $n;
            match ((string) ($row->comment_approved ?? '')) {
                '0' => $out->moderated += $n,
                '1' => $out->approved += $n,
                'spam' => $out->spam += $n,
                'trash' => $out->trash += $n,
                'post-trashed' => $out->{'post-trashed'} += $n,
                default => null,
            };
        }
        $out->all = $out->moderated + $out->approved;
        return $out;
    }

    /** @param mixed $count @param mixed $postId */
    public static function scopeCommentsNumber($count, $postId = 0): int
    {
        if (self::currentIsSeller() && function_exists('get_post_type')
            && 'product' !== (string) get_post_type((int) $postId)) {
            return 0;
        }
        return (int) $count;
    }

    /**
     * Persistent admin alerts: contact change + held prices.
     * Fix round 2 (security T3): the contact alert is
     * manage_options-only — the seller who made the change must
     * not be its audience — while held prices stay visible to
     * the price editor who is waiting on the decision.
     */
    public static function adminAlerts(): void
    {
        if (!function_exists('current_user_can')) {
            return;
        }
        $options = [];
        if (current_user_can('manage_options')) {
            $options[] = 'jaam_contact_change_alert';
            $options[] = AuditLog::FAILURE_ALERT_OPTION;
        }
        if (CapabilityMatrix::currentUserAllows('bulk_prices')) {
            $options[] = 'jaam_held_price_alert';
        }
        foreach ($options as $option) {
            $alert = function_exists('get_option') ? get_option($option) : null;
            if (is_array($alert) && !empty($alert['message'])) {
                echo '<div class="notice notice-warning"><p>'
                    . (function_exists('esc_html') ? esc_html((string) $alert['message'])
                        : htmlspecialchars((string) $alert['message'], ENT_QUOTES, 'UTF-8'))
                    . '</p></div>';
            }
        }
    }
}
