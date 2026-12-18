<?php
declare(strict_types=1);

namespace JaamStoreCore\Roles;

/**
 * Download-access grant/revoke guard (fix round 6,
 * security §3.3). Woo's grant/revoke AJAX needed only
 * edit_shop_orders + nonce: grant created download
 * permission for ANY downloadable product (not in the
 * order, order unpaid), revoke deleted by permission_id
 * alone (another order's permission), and neither left an
 * audit row. The order-actions "regenerate download
 * permissions" is the same grant surface in form clothes.
 *
 * Rules: nonce proven first (no audit for a request Woo
 * itself refuses), then cap, then ownership — a seller may
 * grant only downloadable products (with files, on an
 * order with a billing email, loop present) already on a
 * PAID, not fully-refunded order (r7 ruling),
 * and may revoke only a permission that belongs to the
 * named order/product/download. Admin keeps the goodwill
 * grant (product not on the order) but is still audited:
 * issuing access is never silent. Success audits are
 * checked before Woo runs; audit failure blocks the grant.
 */
final class DownloadAccessGuard
{
    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('wp_ajax_woocommerce_grant_access_to_download',
            [self::class, 'guardGrant'], 0);
        add_action('wp_ajax_woocommerce_revoke_access_to_download',
            [self::class, 'guardRevoke'], 0);
        add_action('woocommerce_process_shop_order_meta',
            [self::class, 'guardRegenerate'], 0);
    }

    private static function actorId(): int
    {
        return function_exists('get_current_user_id')
            ? (int) get_current_user_id() : 0;
    }

    private static function isAdmin(): bool
    {
        return function_exists('current_user_can')
            && current_user_can('manage_options');
    }

    private static function nonceOk(string $action): bool
    {
        $nonce = WooRequestParse::nonce($_REQUEST, 'security');
        return '' !== $nonce && function_exists('wp_verify_nonce')
            && wp_verify_nonce($nonce, $action);
    }

    private static function canEditOrders(): bool
    {
        return function_exists('current_user_can')
            && current_user_can('edit_shop_orders');
    }

    /**
     * Fully refunded (fix round 7 ruling, wp-woo §4): a
     * refunded-status order, or one whose refunded total
     * covers the order total, no longer carries download
     * entitlement a seller may re-issue — date_paid alone
     * does not resurrect it. Admin goodwill grant stays
     * available and audited.
     */
    public static function orderIsRefunded(object $order): bool
    {
        $status = method_exists($order, 'get_status')
            ? (string) $order->get_status() : '';
        if ('refunded' === $status) {
            return true;
        }
        if (method_exists($order, 'get_total_refunded')
            && method_exists($order, 'get_total')) {
            $total = (float) $order->get_total();
            return $total > 0.01
                && (float) $order->get_total_refunded()
                    >= $total - 0.01;
        }
        return false;
    }

    /** Paid = date_paid stamped or processing/completed,
     *  and not fully refunded (r7 ruling above). */
    public static function orderIsPaid(object $order): bool
    {
        if (self::orderIsRefunded($order)) {
            return false;
        }
        if (method_exists($order, 'get_date_paid')
            && null !== $order->get_date_paid()) {
            return true;
        }
        $status = method_exists($order, 'get_status')
            ? (string) $order->get_status() : '';
        return in_array($status, ['processing', 'completed'], true);
    }

    /** Product/variation IDs present on the order's items. */
    public static function orderProductIds(object $order): array
    {
        $ids = [];
        if (!method_exists($order, 'get_items')) {
            return $ids;
        }
        foreach ((array) $order->get_items() as $item) {
            foreach (['get_product_id', 'get_variation_id'] as $getter) {
                if (is_object($item) && method_exists($item, $getter)) {
                    $id = (int) $item->$getter();
                    if ($id > 0) {
                        $ids[$id] = true;
                    }
                }
            }
        }
        return array_map('intval', array_keys($ids));
    }

    /**
     * Pure grant decision (unit-tested).
     *
     * @param int[] $requestedIds @param int[] $orderProductIds
     * @param array<int,bool> $downloadable product id => is downloadable
     * @return array{ok:bool,reason:?string}
     */
    public static function grantDecision(
        bool $isAdmin, bool $orderPaid, array $requestedIds,
        array $orderProductIds, array $downloadable,
        bool $orderRefunded = false
    ): array {
        if ([] === $requestedIds) {
            return ['ok' => false, 'reason' => 'download_grant_empty'];
        }
        foreach ($requestedIds as $id) {
            if (empty($downloadable[$id])) {
                return ['ok' => false,
                    'reason' => 'download_grant_not_downloadable'];
            }
        }
        if ($isAdmin) {
            return ['ok' => true, 'reason' => null];
        }
        if ($orderRefunded) {
            return ['ok' => false,
                'reason' => 'download_grant_refunded_order'];
        }
        if (!$orderPaid) {
            return ['ok' => false, 'reason' => 'download_grant_unpaid_order'];
        }
        foreach ($requestedIds as $id) {
            if (!in_array($id, $orderProductIds, true)) {
                return ['ok' => false,
                    'reason' => 'download_grant_product_not_in_order'];
            }
        }
        return ['ok' => true, 'reason' => null];
    }

    /**
     * Pure revoke ownership decision (unit-tested): the
     * permission row must belong to the named order, product
     * and download — Woo deletes by permission_id alone.
     *
     * @param array{order_id:int,product_id:int,download_id:string}|null $permission
     * @return array{ok:bool,reason:?string}
     */
    public static function revokeDecision(
        ?array $permission, int $orderId, int $productId, string $downloadId
    ): array {
        if (null === $permission) {
            return ['ok' => false, 'reason' => 'download_revoke_not_found'];
        }
        if ($permission['order_id'] !== $orderId
            || $permission['product_id'] !== $productId
            || $permission['download_id'] !== $downloadId) {
            return ['ok' => false, 'reason' => 'download_revoke_not_owned'];
        }
        return ['ok' => true, 'reason' => null];
    }

    private static function reject(
        int $orderId, string $surface, string $reason, int $status = 403
    ): void {
        AuditLog::recordRejectionRateLimited(
            'download_access_rejected', self::actorId(), [
                'surface' => $surface, 'reason' => $reason,
                'order_id' => $orderId,
            ], 'order', $orderId);
        if (function_exists('wp_send_json_error')) {
            wp_send_json_error(['code' => $reason,
                'message' => 'دسترسی دانلود فقط برای محصولِ همین سفارشِ پرداخت‌شده داده می‌شود و حذف دسترسی فقط برای مجوزِ همان سفارش ممکن است.'], $status);
        }
        exit;
    }

    private static function auditOrBlock(
        string $event, int $orderId, array $details
    ): void {
        if (!AuditLog::recordChecked($event, self::actorId(),
                $details, 'order', $orderId)) {
            if (function_exists('wp_send_json_error')) {
                wp_send_json_error(['code' => 'audit_failed',
                    'message' => 'ثبت حسابرسی انجام نشد؛ دسترسی دانلود تغییر نکرد.'], 500);
            }
            exit;
        }
    }

    public static function guardGrant(): void
    {
        if (self::actorId() <= 0 || !self::nonceOk('grant-access')) {
            return; // Woo refuses on its own nonce; no audit
        }
        // Woo preconditions first (fix round 7, security
        // §3.6 / wp-woo §4): without loop/order_id/
        // product_ids Woo dies -1 and grants nothing, so no
        // success (or rejection) audit may be written.
        if (!isset($_POST['loop'], $_POST['order_id'],
                $_POST['product_ids'])) {
            return;
        }
        // Parse exactly as Woo: order_id/loop intval(),
        // product_ids absint list (negative id = that id).
        $orderId = WooRequestParse::intval($_POST['order_id']);
        if (!self::canEditOrders()) {
            self::reject($orderId, 'ajax_grant_download',
                'download_grant_cap_missing');
        }
        $order = function_exists('wc_get_order')
            ? wc_get_order($orderId) : null;
        if (!is_object($order)) {
            self::reject($orderId, 'ajax_grant_download',
                'download_grant_order_missing');
        }
        // Woo dies on an empty billing email before granting
        // anything; prove it before any success audit.
        $email = method_exists($order, 'get_billing_email')
            ? trim((string) $order->get_billing_email()) : '';
        if ('' === $email) {
            self::reject($orderId, 'ajax_grant_download',
                'download_grant_no_billing_email');
        }
        $requested = WooRequestParse::absintList(
            $_POST['product_ids']);
        $downloadable = [];
        foreach ($requested as $id) {
            $product = function_exists('wc_get_product')
                ? wc_get_product($id) : null;
            $downloadable[$id] = is_object($product)
                && method_exists($product, 'is_downloadable')
                && (bool) $product->is_downloadable();
            // A downloadable product with no files grants
            // nothing in Woo; a success row would be false.
            if ($downloadable[$id]
                && (!method_exists($product, 'get_downloads')
                    || [] === (array) $product->get_downloads())) {
                self::reject($orderId, 'ajax_grant_download',
                    'download_grant_no_files');
            }
        }
        $decision = self::grantDecision(self::isAdmin(),
            self::orderIsPaid($order), $requested,
            self::orderProductIds($order), $downloadable,
            self::orderIsRefunded($order));
        if (!$decision['ok']) {
            self::reject($orderId, 'ajax_grant_download',
                (string) $decision['reason']);
        }
        self::auditOrBlock('download_access_granted', $orderId, [
            'surface' => 'ajax_grant_download', 'order_id' => $orderId,
            'product_ids' => $requested]);
    }

    public static function guardRevoke(): void
    {
        if (self::actorId() <= 0 || !self::nonceOk('revoke-access')) {
            return;
        }
        // Woo dies -1 without all four fields: no audit.
        if (!isset($_POST['download_id'], $_POST['product_id'],
                $_POST['order_id'], $_POST['permission_id'])) {
            return;
        }
        // Parse exactly as Woo: download_id
        // wc_clean(wp_unslash()), product/order intval(),
        // permission_id absint() (negative = that row, and
        // ownership is still judged before Woo deletes it).
        $orderId = WooRequestParse::intval($_POST['order_id']);
        $productId = WooRequestParse::intval($_POST['product_id']);
        $permissionId = WooRequestParse::absint(
            $_POST['permission_id']);
        $downloadId = WooRequestParse::text($_POST['download_id']);
        if (!self::canEditOrders()) {
            self::reject($orderId, 'ajax_revoke_download',
                'download_revoke_cap_missing');
        }
        $permission = null;
        if ($permissionId > 0 && class_exists('WC_Customer_Download')) {
            $download = new \WC_Customer_Download($permissionId);
            if (method_exists($download, 'get_order_id')
                && (int) $download->get_order_id() > 0) {
                $permission = [
                    'order_id' => (int) $download->get_order_id(),
                    'product_id' => (int) $download->get_product_id(),
                    'download_id' => (string) $download->get_download_id(),
                ];
            }
        }
        // Unit seam: an injected permission resolver wins.
        if (isset($GLOBALS['jaam_download_permission'])
            && is_callable($GLOBALS['jaam_download_permission'])) {
            $permission = ($GLOBALS['jaam_download_permission'])($permissionId);
        }
        $decision = self::revokeDecision(
            $permission, $orderId, $productId, $downloadId);
        if (!$decision['ok']) {
            self::reject($orderId, 'ajax_revoke_download',
                (string) $decision['reason']);
        }
        self::auditOrBlock('download_access_revoked', $orderId, [
            'surface' => 'ajax_revoke_download', 'order_id' => $orderId,
            'product_id' => $productId, 'permission_id' => $permissionId,
            'download_id' => $downloadId]);
    }

    /**
     * Order-actions "regenerate download permissions": the
     * form nonce/cap already passed when
     * woocommerce_process_shop_order_meta fires. A seller on
     * an unpaid order loses the action (stripped before
     * Woo's meta-box save reads it); every run is audited.
     */
    /**
     * Order actions Woo ships (enumeration, fix round 7):
     * send_order_details[_admin] are operational mail and
     * stand for a seller; regenerate is judged below; any
     * other posted action is an extension hook
     * (woocommerce_order_action_{action}) whose money
     * effect is unknowable — stripped for a seller,
     * untouched for an admin.
     */
    public const SELLER_ORDER_ACTIONS = [
        'send_order_details', 'send_order_details_admin',
        'regenerate_download_permissions',
    ];

    public static function guardRegenerate(mixed $orderId = 0): void
    {
        $action = WooRequestParse::text(
            $_POST['wc_order_action'] ?? '');
        if ('' === $action) {
            return;
        }
        $id = is_object($orderId) && method_exists($orderId, 'get_id')
            ? (int) $orderId->get_id() : (int) $orderId;
        if (!in_array($action, self::SELLER_ORDER_ACTIONS, true)) {
            if (self::isAdmin()) {
                return;
            }
            unset($_POST['wc_order_action']);
            AuditLog::recordRejectionRateLimited(
                'order_action_rejected', self::actorId(), [
                    'surface' => 'order_action',
                    'reason' => 'order_action_unknown_for_seller',
                    'order_id' => $id, 'action' => $action,
                ], 'order', $id);
            return;
        }
        if ('regenerate_download_permissions' !== $action) {
            return; // operational mail actions stand
        }
        $order = function_exists('wc_get_order') ? wc_get_order($id) : null;
        $allowed = is_object($order) && self::canEditOrders()
            && (self::isAdmin() || self::orderIsPaid($order));
        if (!$allowed) {
            unset($_POST['wc_order_action']);
            AuditLog::recordRejectionRateLimited(
                'download_access_rejected', self::actorId(), [
                    'surface' => 'order_action_regenerate_downloads',
                    'reason' => 'download_regenerate_unpaid_or_missing',
                    'order_id' => $id,
                ], 'order', $id);
            return;
        }
        if (!AuditLog::recordChecked('download_access_granted',
                self::actorId(), [
                    'surface' => 'order_action_regenerate_downloads',
                    'order_id' => $id,
                ], 'order', $id)) {
            unset($_POST['wc_order_action']);
        }
    }
}
