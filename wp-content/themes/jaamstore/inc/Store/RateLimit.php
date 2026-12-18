<?php
declare(strict_types=1);
namespace JaamStore\Store;

/**
 * Transient-based rate limiting for the order endpoints: `POST /orders`
 * against spam submissions and `GET /orders` against tracking-code guessing.
 * Counters slide with the request window and reset with the transient TTL.
 */
final class RateLimit
{
    /** Client identity: REMOTE_ADDR plus the signed session cookie. */
    public static function identity(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
            ? $_SERVER['REMOTE_ADDR']
            : '';
        return md5($ip . '|' . Session::id());
    }

    /** Returns a 429 WP_Error once `$max` requests hit inside `$window` seconds. */
    public static function guard(string $bucket, string $identity, int $max, int $window): ?\WP_Error
    {
        $key = 'jaam_rl_' . substr(md5($bucket . '|' . $identity), 0, 32);
        $hits = (int) get_transient($key);
        if ($hits >= $max) {
            return new \WP_Error(
                'jaam_rate_limit',
                'تعداد درخواست‌ها بیش از حد مجاز است؛ لطفاً کمی بعد دوباره تلاش کنید.',
                ['status' => 429],
            );
        }
        set_transient($key, $hits + 1, $window);
        return null;
    }
}
