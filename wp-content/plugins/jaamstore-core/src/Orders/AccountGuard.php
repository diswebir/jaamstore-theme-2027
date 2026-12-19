<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

/**
 * Account/order ownership guard (phase 6 doc 03 §2.3): order
 * history is the logged-in customer's own orders only; another
 * customer's order id answers a uniform "not found" (IDOR),
 * order-pay/order-received open only with that order's valid
 * order_key, downloads only with Woo's own permission for that
 * order+user/key, and guest orders are never linked to an
 * account in v1 (no mobile proof exists). Pure decisions; the
 * templates/endpoints call these before rendering any data.
 */
final class AccountGuard
{
    public const NOT_FOUND_MESSAGE = 'سفارش یافت نشد.';

    /**
     * May $userId see this order in account surfaces?
     * Owner, or a holder of the order-management capability.
     */
    public static function canViewOrder(
        int $orderCustomerId,
        int $userId,
        bool $canManageOrders
    ): bool {
        if ($canManageOrders) {
            return true;
        }
        return $userId > 0 && $orderCustomerId === $userId;
    }

    /**
     * order-pay / order-received: valid order_key of THIS order
     * only, constant-time; a logged-in non-owner without the key
     * gets the same uniform refusal as a wrong key.
     */
    public static function orderKeyOk(
        string $providedKey,
        string $orderKey
    ): bool {
        return '' !== $providedKey && '' !== $orderKey
            && hash_equals($orderKey, $providedKey);
    }

    /**
     * Download gate: Woo permission row must belong to this
     * order and this user (or the order key for guests); expiry
     * and remaining count are Woo's own fields, respected here.
     *
     * @param array{order_id?:int,user_id?:int,downloads_remaining?:?int,access_expires?:?int} $permission
     */
    public static function canDownload(
        array $permission,
        int $orderId,
        int $userId,
        bool $orderKeyValid,
        int $now
    ): bool {
        if ((int) ($permission['order_id'] ?? 0) !== $orderId) {
            return false;
        }
        $owner = (int) ($permission['user_id'] ?? 0);
        if ($owner > 0 && $owner !== $userId) {
            return false;
        }
        if (0 === $owner && !$orderKeyValid && $userId <= 0) {
            return false;
        }
        $remaining = $permission['downloads_remaining'] ?? null;
        if (null !== $remaining && (int) $remaining <= 0) {
            return false;
        }
        $expires = $permission['access_expires'] ?? null;
        if (null !== $expires && (int) $expires > 0
            && (int) $expires < $now) {
            return false;
        }
        return true;
    }

    /**
     * Safe post-login redirect: internal same-origin path only.
     * Absolute/off-origin/protocol-relative targets fall back.
     */
    public static function safeRedirect(
        string $target,
        string $fallback,
        string $homeHost = ''
    ): string {
        $target = trim($target);
        if ('' === $target || str_contains($target, '\\')
            || preg_match('/[\x00-\x20]/', $target)) {
            return $fallback;
        }
        if (str_starts_with($target, '/')
            && !str_starts_with($target, '//')) {
            return $target;
        }
        $parts = parse_url($target);
        if (is_array($parts) && isset($parts['host'])
            && '' !== $homeHost
            && strtolower((string) $parts['host'])
                === strtolower($homeHost)
            && in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            $path = (string) ($parts['path'] ?? '/');
            if (isset($parts['query'])) {
                $path .= '?' . $parts['query'];
            }
            return $path;
        }
        return $fallback;
    }

    /** Guest-order linking does not exist in v1 (§2.3). */
    public static function guestLinkingAvailable(): bool
    {
        return false;
    }

    public const GUEST_LINKING_NOTE =
        'سفارش مهمان به حساب کاربری متصل نمی‌شود؛ '
        . 'فقط با کد پیگیری و شماره موبایل قابل پیگیری است.';
}
