<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

use JaamStoreCore\Roles\AuditLog;

/**
 * Pre-status-change gates (doc 03 §9): manual return of a
 * stock-reduced order to pending/jaam-awaiting is closed on
 * every surface (reservation never comes back — oversell
 * window); status change to refunded and refund creation need
 * jaam_refund_orders (admin without it cannot refund either) or
 * the core system refund-record context. Each surface rejects
 * with its own explicit error, zero change, no 500; the final
 * backstop is woocommerce_before_order_object_save throwing
 * WC_Data_Exception, previous status read fresh from the store.
 */
final class OrderGates
{
    public const GATE_CODE = 'jaam_order_gate';
    /** System refund context flag; only core refund path sets it. */
    private static bool $systemRefundContext = false;

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('woocommerce_process_shop_order_meta',
            [self::class, 'adminSavePreCheck'], 0);
        add_filter('rest_pre_dispatch',
            [self::class, 'restPreDispatch'], 10, 3);
        add_action('woocommerce_before_order_object_save',
            [self::class, 'beforeSaveBackstop']);
        // Woo refund AJAX: priority 0, before Woo's handler.
        add_action('wp_ajax_woocommerce_refund_line_items',
            [self::class, 'refundAjaxGate'], 0);
        // Native bulk + row-action status changes get an
        // explicit per-item pre-check (phase6 fix1 #15), not
        // only the save backstop.
        add_action('admin_init', [self::class, 'bulkPreCheck'], 0);
        add_action('wp_ajax_woocommerce_mark_order_status',
            [self::class, 'markStatusAjaxGate'], 0);
        add_action('admin_notices', [self::class, 'bulkNotice']);
    }

    public static function withSystemRefundContext(callable $fn): mixed
    {
        self::$systemRefundContext = true;
        try {
            return $fn();
        } finally {
            self::$systemRefundContext = false;
        }
    }

    /**
     * Pure gate decision.
     *
     * @return array{ok:bool,reason:?string}
     */
    public static function decision(
        string $fromStatus,
        string $toStatus,
        bool $stockReduced,
        bool $canRefund,
        bool $systemRefundContext = false
    ): array {
        if ($fromStatus === $toStatus) {
            return ['ok' => true, 'reason' => null];
        }
        if ($stockReduced
            && in_array($toStatus, ['pending', 'jaam-awaiting'], true)
            && !in_array($fromStatus, ['pending', 'jaam-awaiting'], true)) {
            return ['ok' => false, 'reason' => 'manual_return_reduced'];
        }
        if ('refunded' === $toStatus && !$canRefund
            && !$systemRefundContext) {
            return ['ok' => false, 'reason' => 'refund_capability'];
        }
        return ['ok' => true, 'reason' => null];
    }

    public static function message(string $reason): string
    {
        return 'refund_capability' === $reason
            ? 'بازپرداخت فقط با قابلیت بازپرداخت سفارش ممکن است.'
            : 'برگرداندن دستی سفارش کاهش‌یافته به وضعیت انتظار ممکن'
                . ' نیست؛ سفارش را لغو و سفارش تازه ثبت کنید.';
    }

    private static function canRefund(): bool
    {
        return function_exists('current_user_can')
            && current_user_can('jaam_refund_orders');
    }

    private static function stockReduced(object $order): bool
    {
        return 'yes' === (string) $order->get_meta('_order_stock_reduced');
    }

    /**
     * Previous status from the data store, never the mutated
     * cached instance (phase6 fix1 #15): a fresh WC_Order
     * construction reads through the data store (HPOS table
     * or posts) and bypasses Woo's OrderCache, which would
     * return the very instance already carrying the new
     * status (from==to, gate open).
     */
    public static function freshOrder(int $orderId): ?object
    {
        if ($orderId <= 0) {
            return null;
        }
        if (class_exists('WC_Order')) {
            try {
                $fresh = new \WC_Order($orderId);
                if ((int) $fresh->get_id() === $orderId) {
                    return $fresh;
                }
            } catch (\Throwable) {
            }
        }
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete((string) $orderId, 'orders');
        }
        $order = function_exists('wc_get_order')
            ? wc_get_order($orderId) : null;
        return is_object($order) ? $order : null;
    }

    /** Admin single-order save pre-check (priority 0). */
    public static function adminSavePreCheck($orderId = 0): void
    {
        $to = isset($_POST['order_status'])
            ? sanitize_text_field(wp_unslash($_POST['order_status'])) : '';
        $to = str_replace('wc-', '', $to);
        if ('' === $to || !function_exists('wc_get_order')) {
            return;
        }
        $order = self::freshOrder((int) $orderId);
        if (!is_object($order)) {
            return;
        }
        $decision = self::decision(
            (string) $order->get_status(), $to,
            self::stockReduced($order), self::canRefund(),
            self::$systemRefundContext);
        if (!$decision['ok']) {
            AuditLog::record('order_action_rejected',
                (int) get_current_user_id(),
                ['reason' => $decision['reason'], 'to' => $to],
                'order', (int) $orderId);
            if (function_exists('wc_add_notice')) {
                // Admin meta box errors surface via this filter in
                // Woo; wp_die with explicit message is the
                // zero-change rejection on this surface.
            }
            if (function_exists('wp_die')) {
                wp_die(esc_html(self::message((string) $decision['reason'])));
            }
        }
    }

    /**
     * REST wc/v1-v4 orders/refunds pre-dispatch (batch
     * sub-requests pass through dispatch and this filter too).
     * v4 (pinned Woo, feature default off, fix3 #9) adds
     * standalone /wc/v4/refunds — gated here before the
     * feature can be enabled by an update/plugin.
     *
     * @param mixed $result
     * @param mixed $server
     * @param mixed $request WP_REST_Request
     * @return mixed
     */
    public static function restPreDispatch($result, $server = null, $request = null)
    {
        if (null !== $result || !is_object($request)
            || !method_exists($request, 'get_route')) {
            return $result;
        }
        $route = (string) $request->get_route();
        $method = strtoupper((string) $request->get_method());
        // Batch (phase6 fix2 #15): Woo's batch controller calls
        // create_item/update_item directly, bypassing
        // rest_pre_dispatch per item — pre-check every item
        // here, whole request rejected with zero change (a
        // batch-create refunded otherwise leaves a created
        // pending order behind the backstop throw).
        if (preg_match('#^/wc/v[1234]/orders/batch$#', $route)) {
            return self::restBatchPreCheck($request, $route);
        }
        // Standalone v4 refunds collection/item (fix3 #9):
        // create/delete needs the refund capability, same as
        // the nested v1-v3 refund route below.
        if (preg_match('#^/wc/v4/refunds(?:/(\d+))?$#', $route)) {
            if (in_array($method, ['POST', 'DELETE'], true)
                && !self::canRefund()
                && !self::$systemRefundContext) {
                AuditLog::record('refund_attempt_rejected',
                    function_exists('get_current_user_id')
                        ? (int) get_current_user_id() : 0,
                    ['route' => $route],
                    'order', (int) $request->get_param('order_id'));
                return self::restError('refund_capability');
            }
            return $result;
        }
        if (!preg_match(
            '#^/wc/v[1234]/orders(?:/(\d+))?(?:/refunds(?:/(\d+))?)?$#',
            $route, $m)) {
            return $result;
        }
        $isRefundRoute = str_contains($route, '/refunds');
        if ($isRefundRoute && in_array($method, ['POST', 'DELETE'], true)) {
            if (!self::canRefund() && !self::$systemRefundContext) {
                AuditLog::record('refund_attempt_rejected',
                    (int) get_current_user_id(), ['route' => $route],
                    'order', (int) ($m[1] ?? 0));
                return self::restError('refund_capability');
            }
            return $result;
        }
        if ('POST' === $method && empty($m[1]) && !$isRefundRoute) {
            // Creating an order directly in refunded status
            // needs the refund capability too (phase6 fix1 #15).
            $to = str_replace('wc-', '',
                (string) $request->get_param('status'));
            if ('refunded' === $to && !self::canRefund()
                && !self::$systemRefundContext) {
                AuditLog::record('refund_attempt_rejected',
                    (int) get_current_user_id(),
                    ['route' => $route, 'to' => $to], 'order', 0);
                return self::restError('refund_capability');
            }
            return $result;
        }
        if (in_array($method, ['PUT', 'POST', 'PATCH'], true)
            && !empty($m[1])) {
            $to = str_replace('wc-', '',
                (string) $request->get_param('status'));
            if ('' === $to || !function_exists('wc_get_order')) {
                return $result;
            }
            $order = self::freshOrder((int) $m[1]);
            if (!is_object($order)) {
                return $result;
            }
            $decision = self::decision(
                (string) $order->get_status(), $to,
                self::stockReduced($order), self::canRefund(),
                self::$systemRefundContext);
            if (!$decision['ok']) {
                $auditEvent = 'refund_capability' === $decision['reason']
                    ? 'refund_attempt_rejected'
                    : 'order_action_rejected';
                AuditLog::record($auditEvent,
                    (int) get_current_user_id(),
                    ['reason' => $decision['reason'], 'to' => $to],
                    'order', (int) $m[1]);
                return self::restError((string) $decision['reason']);
            }
        }
        return $result;
    }

    /**
     * Batch create/update pre-check: any gated item rejects
     * the WHOLE batch before Woo creates anything.
     *
     * @param mixed $request WP_REST_Request
     * @return mixed null = pass, WP_Error = zero-change reject
     */
    private static function restBatchPreCheck($request, string $route)
    {
        foreach ((array) $request->get_param('create') as $item) {
            if (!is_array($item)) {
                continue;
            }
            $to = str_replace('wc-', '', (string) ($item['status'] ?? ''));
            if ('refunded' === $to && !self::canRefund()
                && !self::$systemRefundContext) {
                AuditLog::record('refund_attempt_rejected',
                    function_exists('get_current_user_id')
                        ? (int) get_current_user_id() : 0,
                    ['route' => $route, 'to' => $to, 'surface' => 'batch'],
                    'order', 0);
                return self::restError('refund_capability');
            }
        }
        foreach ((array) $request->get_param('update') as $item) {
            if (!is_array($item) || empty($item['id'])) {
                continue;
            }
            $to = str_replace('wc-', '', (string) ($item['status'] ?? ''));
            if ('' === $to) {
                continue;
            }
            $order = self::freshOrder((int) $item['id']);
            if (!is_object($order)) {
                continue; // Woo answers the missing order itself
            }
            $decision = self::decision(
                (string) $order->get_status(), $to,
                self::stockReduced($order), self::canRefund(),
                self::$systemRefundContext);
            if (!$decision['ok']) {
                $auditEvent = 'refund_capability' === $decision['reason']
                    ? 'refund_attempt_rejected' : 'order_action_rejected';
                AuditLog::record($auditEvent,
                    function_exists('get_current_user_id')
                        ? (int) get_current_user_id() : 0,
                    ['route' => $route, 'to' => $to, 'surface' => 'batch'],
                    'order', (int) $item['id']);
                return self::restError((string) $decision['reason']);
            }
        }
        return null;
    }

    private static function restError(string $reason): object
    {
        if (class_exists('WP_Error')) {
            return new \WP_Error(self::GATE_CODE,
                self::message($reason), ['status' => 403]);
        }
        return (object) ['code' => self::GATE_CODE,
                         'message' => self::message($reason)];
    }

    /**
     * Final backstop before the data store writes. Previous
     * status is read fresh (cache entry dropped), never from the
     * object that already took the new status.
     */
    public static function beforeSaveBackstop($order = null): void
    {
        if (!is_object($order) || (int) $order->get_id() <= 0
            || !function_exists('wc_get_order')) {
            return;
        }
        $changes = method_exists($order, 'get_changes')
            ? (array) $order->get_changes() : [];
        if (!isset($changes['status'])) {
            return;
        }
        $to = str_replace('wc-', '', (string) $order->get_status());
        $fresh = self::freshOrder((int) $order->get_id());
        if (!is_object($fresh)) {
            return;
        }
        $decision = self::decision(
            (string) $fresh->get_status(), $to,
            self::stockReduced($fresh), self::canRefund(),
            self::$systemRefundContext);
        if (!$decision['ok']) {
            if (class_exists('WC_Data_Exception')) {
                throw new \WC_Data_Exception(self::GATE_CODE,
                    self::message((string) $decision['reason']));
            }
            throw new \RuntimeException(
                self::message((string) $decision['reason']));
        }
    }

    /**
     * Native bulk mark_* pre-check (admin_init 0, before the
     * list table handler): allowed items transition, blocked
     * items are skipped with an explicit count notice —
     * never a silent pass or a 500 from the backstop.
     */
    public static function bulkPreCheck(): void
    {
        // Top AND bottom dropdown (phase6 fix2 #15): the
        // bottom one posts action2 with action=-1; reading
        // only action skipped pre-check + feedback there and
        // the backstop threw mid-bulk (500, half done).
        $action = isset($_REQUEST['action'])
            ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
        if (!str_starts_with($action, 'mark_')
            && isset($_REQUEST['action2'])) {
            $action = sanitize_text_field(
                wp_unslash($_REQUEST['action2']));
        }
        if (!str_starts_with($action, 'mark_')) {
            return;
        }
        $ids = $_REQUEST['id'] ?? $_REQUEST['post'] ?? null;
        if (!is_array($ids) || [] === $ids) {
            return;
        }
        $nonce = isset($_REQUEST['_wpnonce'])
            ? sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])) : '';
        $nonceOk = function_exists('wp_verify_nonce')
            && (wp_verify_nonce($nonce, 'bulk-orders')
                || wp_verify_nonce($nonce, 'bulk-posts'));
        if (!$nonceOk
            || !function_exists('current_user_can')
            || !current_user_can('edit_shop_orders')) {
            return; // Woo/WP reject it themselves
        }
        $to = str_replace('wc-', '', substr($action, 5));
        // Unknown status is blocked feedback, never "done"
        // (phase6 fix2 #18), mirroring Woo's own validation.
        $validStatus = !function_exists('wc_get_order_statuses')
            || isset(wc_get_order_statuses()['wc-' . $to]);
        $done = 0;
        $blocked = 0;
        foreach (array_map('intval', $ids) as $id) {
            $fresh = self::freshOrder($id);
            if (!is_object($fresh)) {
                $blocked++;
                continue;
            }
            $decision = $validStatus
                ? self::decision(
                    (string) $fresh->get_status(), $to,
                    self::stockReduced($fresh), self::canRefund(),
                    self::$systemRefundContext)
                : ['ok' => false, 'reason' => 'invalid_status'];
            if (!$decision['ok']) {
                $blocked++;
                AuditLog::record('order_action_rejected',
                    (int) get_current_user_id(),
                    ['reason' => $decision['reason'], 'to' => $to,
                     'surface' => 'bulk'],
                    'order', $id);
                continue;
            }
            $order = function_exists('wc_get_order')
                ? wc_get_order($id) : $fresh;
            // Done only when update_status actually persisted
            // (phase6 fix2 #18): false = blocked, not done.
            if (is_object($order) && $order->update_status($to)) {
                $done++;
            } else {
                $blocked++;
            }
        }
        $redirect = function_exists('wp_get_referer')
            ? (string) wp_get_referer() : '';
        if ('' === $redirect && function_exists('admin_url')) {
            $redirect = admin_url('admin.php?page=wc-orders');
        }
        if (function_exists('wp_safe_redirect')) {
            wp_safe_redirect(add_query_arg(
                'jaam_bulk_blocked', (string) $blocked,
                add_query_arg(
                    'jaam_bulk_done', (string) $done, $redirect)));
            exit;
        }
    }

    /** Row-action AJAX status change pre-check. */
    public static function markStatusAjaxGate(): void
    {
        $to = isset($_REQUEST['status'])
            ? str_replace('wc-', '', sanitize_text_field(
                wp_unslash($_REQUEST['status']))) : '';
        $id = (int) ($_REQUEST['order_id'] ?? 0);
        if ('' === $to || $id <= 0) {
            return;
        }
        $fresh = self::freshOrder($id);
        if (!is_object($fresh)) {
            return;
        }
        $decision = self::decision(
            (string) $fresh->get_status(), $to,
            self::stockReduced($fresh), self::canRefund(),
            self::$systemRefundContext);
        if (!$decision['ok']) {
            AuditLog::record('order_action_rejected',
                function_exists('get_current_user_id')
                    ? (int) get_current_user_id() : 0,
                ['reason' => $decision['reason'], 'to' => $to,
                 'surface' => 'ajax'],
                'order', $id);
            if (function_exists('wp_send_json_error')) {
                wp_send_json_error(
                    ['error' => self::message(
                        (string) $decision['reason'])], 403);
            }
            if (function_exists('wp_die')) {
                wp_die(esc_html(self::message(
                    (string) $decision['reason'])));
            }
        }
    }

    /** Explicit bulk outcome feedback (done + blocked counts). */
    public static function bulkNotice(): void
    {
        if (!isset($_REQUEST['jaam_bulk_done'])
            && !isset($_REQUEST['jaam_bulk_blocked'])) {
            return;
        }
        $done = (int) ($_REQUEST['jaam_bulk_done'] ?? 0);
        $blocked = (int) ($_REQUEST['jaam_bulk_blocked'] ?? 0);
        echo '<div class="notice notice-info is-dismissible"><p>'
            . 'عملیات گروهی سفارش‌ها: ' . $done . ' انجام شد'
            . ($blocked > 0
                ? ' و ' . $blocked . ' مورد به دلیل گیت وضعیت'
                    . ' انجام نشد.'
                : '.')
            . '</p></div>';
    }

    /** Woo refund AJAX gate at priority 0. */
    public static function refundAjaxGate(): void
    {
        if (self::canRefund() || self::$systemRefundContext) {
            return;
        }
        AuditLog::record('refund_attempt_rejected',
            function_exists('get_current_user_id')
                ? (int) get_current_user_id() : 0,
            ['surface' => 'ajax'], 'order',
            (int) ($_REQUEST['order_id'] ?? 0));
        if (function_exists('wp_send_json_error')) {
            wp_send_json_error(
                ['error' => self::message('refund_capability')], 403);
        }
        if (function_exists('wp_die')) {
            wp_die(esc_html(self::message('refund_capability')));
        }
    }
}
