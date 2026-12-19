<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

use JaamStoreCore\Roles\AuditLog;

/**
 * Classic order admin in core (JS-P6-T30, doc 03 §9): HPOS and
 * compatibility columns (tracking last4, customer mobile with
 * tel link), exact search by full code (hash) or full mobile —
 * partial last4 never leaks an order — awaiting filter, bulk
 * confirm/cancel, seller tracking-code reissue with mandatory
 * reason, remaining-time on the waiting list. Order reads/writes
 * only through the Woo order API; hash from jaam_order_tracking.
 */
final class OrderAdminColumns
{
    public static function register(): void
    {
        if (!function_exists('add_filter')) {
            return;
        }
        // HPOS list table.
        add_filter('manage_woocommerce_page_wc-orders_columns',
            [self::class, 'columns']);
        add_action('manage_woocommerce_page_wc-orders_custom_column',
            [self::class, 'renderColumn'], 10, 2);
        add_action('woocommerce_order_list_table_restrict_manage_orders',
            [self::class, 'awaitingFilter']);
        add_filter('bulk_actions-woocommerce_page_wc-orders',
            [self::class, 'bulkActions']);
        add_filter('handle_bulk_actions-woocommerce_page_wc-orders',
            [self::class, 'handleBulk'], 10, 3);
        // Compatibility (posts) list table.
        add_filter('manage_edit-shop_order_columns',
            [self::class, 'columns']);
        add_action('manage_shop_order_posts_custom_column',
            [self::class, 'renderColumn'], 10, 2);
        add_action('restrict_manage_posts', [self::class, 'awaitingFilter'], 10, 2);
        add_filter('bulk_actions-edit-shop_order',
            [self::class, 'bulkActions']);
        add_filter('handle_bulk_actions-edit-shop_order',
            [self::class, 'handleBulk'], 10, 3);
        // Exact search interception (both storages).
        add_filter('woocommerce_order_list_table_prepare_items_query_args',
            [self::class, 'searchQueryArgs']);
        add_filter('request', [self::class, 'compatSearchRequest']);
        // Reissue action on the order screen.
        add_action('woocommerce_admin_order_actions_end',
            [self::class, 'reissueForm']);
        add_action('admin_post_jaam_tracking_reissue',
            [self::class, 'handleReissue']);
        add_action('admin_post_jaam_reissue_alert_ack',
            [self::class, 'ackReissueAlert']);
    }

    /** @param array<string,string> $columns */
    public static function columns(array $columns): array
    {
        $out = [];
        foreach ($columns as $key => $label) {
            $out[$key] = $label;
            if ('order_status' === $key || 'status' === $key) {
                $out['jaam_tracking'] = 'کد پیگیری (چهار رقم آخر)';
                $out['jaam_mobile'] = 'موبایل مشتری';
                $out['jaam_remaining'] = 'زمان باقی‌مانده تأیید';
            }
        }
        if (!isset($out['jaam_tracking'])) {
            $out['jaam_tracking'] = 'کد پیگیری (چهار رقم آخر)';
            $out['jaam_mobile'] = 'موبایل مشتری';
            $out['jaam_remaining'] = 'زمان باقی‌مانده تأیید';
        }
        return $out;
    }

    public static function renderColumn($column, $orderOrId = null): void
    {
        $order = is_object($orderOrId) ? $orderOrId
            : (function_exists('wc_get_order')
                ? wc_get_order((int) $orderOrId) : null);
        if (!is_object($order)) {
            return;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if ('jaam_tracking' === $column && is_object($wpdb)) {
            $row = TrackingCode::rowForOrder($wpdb, (int) $order->get_id());
            echo null === $row ? '—'
                : esc_html('…' . (string) $row['code_last4']);
        } elseif ('jaam_mobile' === $column) {
            $mobile = (string) $order->get_billing_phone();
            echo '' === $mobile ? '—'
                : '<a href="tel:' . esc_attr($mobile) . '" dir="ltr">'
                    . esc_html($mobile) . '</a>';
        } elseif ('jaam_remaining' === $column) {
            if (OrderStatusRegistrar::STATUS
                !== (string) $order->get_status()) {
                echo '—';
                return;
            }
            $expiresAt = (int) $order->get_meta(
                StockReservation::META_EXPIRES_AT);
            $remaining = ReservationExpiry::remainingSeconds(
                $expiresAt, time());
            echo esc_html(self::remainingLabel($remaining));
        }
    }

    public static function remainingLabel(int $seconds): string
    {
        if ($seconds <= 0) {
            return 'مهلت گذشته';
        }
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        return $hours > 0
            ? $hours . ' ساعت و ' . $minutes . ' دقیقه'
            : $minutes . ' دقیقه';
    }

    /** Awaiting status filter control (order list tables only). */
    public static function awaitingFilter($postType = '', $which = ''): void
    {
        if ('' !== (string) $postType
            && 'shop_order' !== (string) $postType) {
            return;
        }
        $current = isset($_GET['jaam_status'])
            ? sanitize_text_field(wp_unslash($_GET['jaam_status'])) : '';
        echo '<select name="jaam_status">'
            . '<option value="">همه وضعیت‌ها</option>'
            . '<option value="jaam-awaiting"'
            . ('jaam-awaiting' === $current ? ' selected' : '')
            . '>در انتظار تماس و تأیید</option></select>';
    }

    /**
     * Exact-search resolution (pure): full JM code or full
     * mobile only; partial last4 resolves to nothing.
     *
     * @return array{kind:?string,value:string}
     */
    public static function searchKind(string $term): array
    {
        $term = trim($term);
        if (TrackingCode::isWellFormed($term)) {
            return ['kind' => 'code',
                    'value' => TrackingCode::normalize($term)];
        }
        $mobile = OrderInput::normalizeMobile($term);
        if ('' !== $mobile) {
            return ['kind' => 'mobile', 'value' => $mobile];
        }
        return ['kind' => null, 'value' => $term];
    }

    /** HPOS list query args: exact code/mobile + awaiting filter. */
    public static function searchQueryArgs(array $args): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $term = isset($_GET['s'])
            ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $kind = self::searchKind($term);
        if ('code' === $kind['kind'] && is_object($wpdb)) {
            $id = TrackingCode::orderIdForCode($wpdb, $kind['value']);
            $args['post__in'] = [$id > 0 ? $id : 0];
            unset($args['s']);
        } elseif ('mobile' === $kind['kind']) {
            // Every written form of the mobile (phase6 fix1
            // #16 minor), exact-normalized afterwards.
            $ids = [];
            if (function_exists('wc_get_orders')) {
                foreach (CouponUsageGuard::mobileForms($kind['value'])
                         as $form) {
                    foreach ((array) wc_get_orders([
                        'billing_phone' => $form,
                        'limit' => 100, 'return' => 'objects',
                        'status' => 'any',
                    ]) as $order) {
                        if (OrderInput::normalizeMobile(
                            (string) $order->get_billing_phone())
                            === $kind['value']) {
                            $ids[(int) $order->get_id()] = true;
                        }
                    }
                }
            }
            $args['post__in'] = [] !== $ids
                ? array_keys($ids) : [0];
            unset($args['s']);
        }
        if (isset($_GET['jaam_status'])
            && 'jaam-awaiting' === sanitize_text_field(
                wp_unslash($_GET['jaam_status']))) {
            $args['status'] = [OrderStatusRegistrar::STATUS];
        }
        return $args;
    }

    /** Compatibility list request: same exact semantics. */
    public static function compatSearchRequest(array $vars): array
    {
        if (($vars['post_type'] ?? '') !== 'shop_order') {
            return $vars;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $kind = self::searchKind((string) ($vars['s'] ?? ''));
        if ('code' === $kind['kind'] && is_object($wpdb)) {
            $id = TrackingCode::orderIdForCode($wpdb, $kind['value']);
            $vars['post__in'] = [$id > 0 ? $id : 0];
            unset($vars['s']);
        } elseif ('mobile' === $kind['kind']) {
            $vars['meta_query'] = [[
                'key' => '_billing_phone',
                'value' => CouponUsageGuard::mobileForms($kind['value']),
                'compare' => 'IN',
            ]];
            unset($vars['s']);
        }
        if (isset($_GET['jaam_status'])
            && 'jaam-awaiting' === sanitize_text_field(
                wp_unslash($_GET['jaam_status']))) {
            $vars['post_status'] = OrderStatusRegistrar::FULL_SLUG;
        }
        return $vars;
    }

    /** @param array<string,string> $actions */
    public static function bulkActions(array $actions): array
    {
        if (function_exists('current_user_can')
            && current_user_can('jaam_manage_orders')) {
            $actions['jaam_confirm'] = 'تأیید سفارش‌های در انتظار تماس';
            $actions['jaam_cancel'] = 'لغو سفارش‌های در انتظار تماس';
        }
        return $actions;
    }

    /**
     * Bulk confirm/cancel: each order passes the same single
     * transition rules (notification/reservation hooks fire).
     *
     * @param list<int> $ids
     */
    public static function handleBulk($redirect, $action, $ids)
    {
        if (!in_array($action, ['jaam_confirm', 'jaam_cancel'], true)
            || !function_exists('current_user_can')
            || !current_user_can('jaam_manage_orders')
            || !function_exists('wc_get_order')) {
            return $redirect;
        }
        $done = 0;
        $blocked = 0;
        foreach ((array) $ids as $id) {
            $order = wc_get_order((int) $id);
            if (!is_object($order)
                || OrderStatusRegistrar::STATUS
                    !== (string) $order->get_status()) {
                $blocked++;
                continue;
            }
            $decision = OrderGates::decision(
                OrderStatusRegistrar::STATUS,
                'jaam_confirm' === $action ? 'on-hold' : 'cancelled',
                false, true);
            if (!$decision['ok']) {
                $blocked++;
                continue;
            }
            $order->update_status(
                'jaam_confirm' === $action ? 'on-hold' : 'cancelled',
                'jaam_confirm' === $action
                    ? 'تأیید گروهی فروشنده.' : 'لغو گروهی فروشنده.');
            $done++;
        }
        return add_query_arg([
            'jaam_bulk_done' => $done,
            'jaam_bulk_blocked' => $blocked,
        ], (string) $redirect);
    }

    /** Reissue form on the order screen (cap + nonce + reason). */
    public static function reissueForm($order = null): void
    {
        if (!is_object($order) || !function_exists('current_user_can')
            || !current_user_can('jaam_manage_orders')) {
            return;
        }
        $email = (string) $order->get_billing_email();
        echo '<div class="jaam-reissue"><h4>صدور دوباره کد پیگیری</h4>'
            . '<p>هشدار: کد قبلی باطل می‌شود. هویت مشتری را با موبایل'
            . ' و جزئیات سفارش احراز کنید.</p>'
            . ('' === $email
                ? '<p><strong>این سفارش ایمیل ندارد؛ مشتری از صدور'
                    . ' دوباره با ایمیل خبردار نمی‌شود.</strong></p>'
                : '')
            . '<form method="post" action="'
            . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action"'
            . ' value="jaam_tracking_reissue">'
            . '<input type="hidden" name="order_id" value="'
            . (int) $order->get_id() . '">'
            . wp_nonce_field('jaam_tracking_reissue', '_wpnonce', true, false)
            . '<label>دلیل صدور دوباره (اجباری) '
            . '<input type="text" name="reason" required'
            . ' maxlength="300"></label>'
            . '<button class="button" type="submit">'
            . 'صدور دوباره کد پیگیری</button></form></div>';
    }

    /** Reissue handler: one-time code display to the seller. */
    public static function handleReissue(): void
    {
        if (!function_exists('current_user_can')
            || !current_user_can('jaam_manage_orders')
            || !isset($_REQUEST['_wpnonce'])
            || !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])),
                'jaam_tracking_reissue')) {
            wp_die('دسترسی مجاز نیست.');
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $orderId = (int) ($_REQUEST['order_id'] ?? 0);
        $reason = sanitize_text_field(
            wp_unslash($_REQUEST['reason'] ?? ''));
        $order = function_exists('wc_get_order')
            ? wc_get_order($orderId) : null;
        if (!is_object($wpdb) || !is_object($order)) {
            wp_die('سفارش یافت نشد.');
        }
        $result = TrackingCode::reissue(
            $wpdb, $orderId, (int) get_current_user_id(), $reason,
            static fn (string $event, int $actor, array $details,
                       string $type, int $id): bool =>
                AuditLog::record($event, $actor, $details, $type, $id));
        if (!$result['ok']) {
            wp_die(esc_html('صدور دوباره انجام نشد: '
                . (string) $result['reason']
                . ' — کد جاری همچنان معتبر است.'));
        }
        $order->add_order_note('کد پیگیری دوباره صادر شد. دلیل: '
            . $reason . ' (چهار رقم آخر: ' . $result['last4'] . ')');
        // Admin-only alert (seller cannot see/dismiss it, §5.1).
        update_option('jaam_tracking_reissue_alert', [
            'order_id' => $orderId,
            'actor_id' => (int) get_current_user_id(),
            'at' => time(),
        ], false);
        $email = (string) $order->get_billing_email();
        if ('' !== $email && function_exists('wp_mail')) {
            wp_mail($email, 'صدور دوباره کد پیگیری سفارش',
                'کد پیگیری سفارش شما دوباره صادر و کد قبلی باطل شد. '
                . 'چهار رقم آخر کد تازه: ' . $result['last4']
                . ' — برای دریافت کد کامل با فروشگاه تماس بگیرید.');
        }
        // Shown exactly once to the seller; never emailed/logged.
        wp_die('<p>کد تازه (فقط همین یک بار نمایش داده می‌شود):</p>'
            . '<p dir="ltr"><strong>' . esc_html((string) $result['code'])
            . '</strong></p><p>آن را خودتان به مشتری برسانید.</p>');
    }

    /** Admin acknowledges the reissue alert (audited). */
    public static function ackReissueAlert(): void
    {
        if (!function_exists('current_user_can')
            || !current_user_can('manage_options')
            || !isset($_REQUEST['_wpnonce'])
            || !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])),
                'jaam_reissue_alert_ack')) {
            wp_die('دسترسی مجاز نیست.');
        }
        AuditLog::record('tracking_reissue_alert_acked',
            (int) get_current_user_id(), [], 'order', 0);
        delete_option('jaam_tracking_reissue_alert');
        wp_safe_redirect(admin_url('index.php'));
    }
}
