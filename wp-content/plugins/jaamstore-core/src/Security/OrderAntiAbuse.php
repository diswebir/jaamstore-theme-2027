<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * Mode-1 anti-abuse (phase 6 doc 03 §7.3): honeypot + signed
 * form-issue timestamp (HMAC, min human time, panel default
 * 3s) with a silent generic refusal — no order, no reservation,
 * no notification and NO fake tracking code; active-order and
 * per-product caps per mobile enforced inside the mobile named
 * lock by OrderCreator; order rate 5/hour/IP + 3/hour/mobile
 * (00/04 §5.4) on the governing counter.
 */
final class OrderAntiAbuse
{
    public const DEFAULT_MIN_SECONDS = 3;
    public const DEFAULT_MAX_ACTIVE = 3;
    public const DEFAULT_MAX_PER_PRODUCT = 20;
    public const RATE_IP_PER_HOUR = 5;
    public const RATE_MOBILE_PER_HOUR = 3;
    public const SILENT_MESSAGE = 'درخواست شما ثبت شد.';

    private static function salt(): string
    {
        return function_exists('wp_salt') ? (string) wp_salt() : '';
    }

    /** Signed issue token: "{issued_at}.{hmac}". */
    public static function issueToken(int $now): string
    {
        return $now . '.' . hash_hmac(
            'sha256', 'jaam-form:' . $now, self::salt());
    }

    /**
     * Verify honeypot + token age. Forged/tampered token, filled
     * honeypot or faster-than-human submit all fail the same way.
     *
     * @return array{ok:bool,reason:?string}
     */
    public static function verify(
        string $honeypot,
        string $token,
        int $now,
        int $minSeconds = self::DEFAULT_MIN_SECONDS
    ): array {
        if ('' !== trim($honeypot)) {
            return ['ok' => false, 'reason' => 'honeypot'];
        }
        if (!preg_match('/^(\d+)\.([0-9a-f]{64})$/', $token, $m)) {
            return ['ok' => false, 'reason' => 'token_shape'];
        }
        $expected = hash_hmac(
            'sha256', 'jaam-form:' . $m[1], self::salt());
        if (!hash_equals($expected, $m[2])) {
            return ['ok' => false, 'reason' => 'token_forged'];
        }
        $age = $now - (int) $m[1];
        if ($age < $minSeconds) {
            return ['ok' => false, 'reason' => 'too_fast'];
        }
        if ($age > 86400) {
            return ['ok' => false, 'reason' => 'token_stale'];
        }
        return ['ok' => true, 'reason' => null];
    }

    /** Named mobile lock name; raw mobile never in lock/log. */
    public static function mobileLockName(string $mobile): string
    {
        return 'jaam_mobile_' . substr(hash('sha256', $mobile), 0, 32);
    }

    /**
     * Pure cap decision inside the mobile lock (§7.3).
     *
     * @param array<int,int> $activeQtyByProduct product id => qty
     * @param array<int,int> $newQtyByProduct product id => qty
     * @return array{ok:bool,reason:?string,product_id:?int}
     */
    public static function capDecision(
        int $activeOrders,
        array $activeQtyByProduct,
        array $newQtyByProduct,
        int $maxActive = self::DEFAULT_MAX_ACTIVE,
        int $maxPerProduct = self::DEFAULT_MAX_PER_PRODUCT
    ): array {
        if ($activeOrders >= $maxActive) {
            return ['ok' => false, 'reason' => 'active_cap',
                    'product_id' => null];
        }
        foreach ($newQtyByProduct as $productId => $qty) {
            $total = (int) ($activeQtyByProduct[$productId] ?? 0)
                + (int) $qty;
            if ($total > $maxPerProduct) {
                return ['ok' => false, 'reason' => 'product_cap',
                        'product_id' => (int) $productId];
            }
        }
        return ['ok' => true, 'reason' => null, 'product_id' => null];
    }

    /** Panel caps (tab 6) with governing defaults. */
    public static function caps(): array
    {
        $caps = [
            'max_active' => self::DEFAULT_MAX_ACTIVE,
            'max_per_product' => self::DEFAULT_MAX_PER_PRODUCT,
            'min_seconds' => self::DEFAULT_MIN_SECONDS,
        ];
        if (class_exists('JaamStoreCore\\Options\\OptionsStore')) {
            try {
                $values = \JaamStoreCore\Options\OptionsStore::make()->get();
                if (isset($values['order_max_active_per_mobile'])) {
                    $caps['max_active'] = max(1, min(50,
                        (int) $values['order_max_active_per_mobile']));
                }
                if (isset($values['order_max_qty_per_product'])) {
                    $caps['max_per_product'] = max(1, min(100,
                        (int) $values['order_max_qty_per_product']));
                }
            } catch (\Throwable) {
                // defaults stand
            }
        }
        return $caps;
    }
}
