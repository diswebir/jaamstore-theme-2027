<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

use JaamStoreCore\Orders\OrderDto;
use JaamStoreCore\Orders\OrderInput;
use JaamStoreCore\Orders\TrackingCode;
use JaamStoreCore\Security\BucketLimiter;

/**
 * POST /orders/trace only (JS-P6-T25, doc 03 §5): no GET route
 * exists, so code+mobile never land in URL/logs/history/Referer.
 * Uniform 404 for unknown code / wrong mobile / other order,
 * constant-time mobile compare. Origin + wp_rest nonce gate
 * like every mutation (phase6 fix1 #18). Rate is an atomic
 * attempt reservation (hit before lookup, phase6 fix1 #9):
 * parallel guesses cannot all pass a check-then-count gate.
 * Buckets are per IP and per code+IP, so burning a code from
 * one IP never locks the legitimate owner out from theirs.
 * Response is the minimal OrderDTO, private no-store.
 */
final class OrderTraceEndpoint
{
    public const RATE_LIMIT = 5;
    public const RATE_WINDOW = 900;
    public const UNIFORM_MESSAGE = 'سفارشی با این مشخصات یافت نشد.';

    /** Origin + nonce gate, same as state/cart mutations. */
    public static function canTrace($request = null): mixed
    {
        return is_object($request)
            ? StateEndpoint::mutationGate($request) : false;
    }

    /** @return array{status:int,data:?array,error:?array} */
    public static function handle(array $body, string $ip): array
    {
        $code = TrackingCode::normalize((string) ($body['code'] ?? ''));
        $mobile = OrderInput::normalizeMobile(
            (string) ($body['mobile'] ?? ''));
        $limiter = BucketLimiter::make();
        if (null === $limiter) {
            return self::error(429, 'rate_limited',
                'تلاش‌های زیادی انجام شده است؛ کمی بعد دوباره تلاش کنید.',
                self::RATE_WINDOW);
        }
        // Atomic reservation: count the attempt FIRST on both
        // buckets; the (limit+1)-th parallel attempt is the
        // first rejected, no check-then-hit window.
        $codeBucket = 'trace:code-ip:' . hash('sha256', $code)
            . ':' . $ip;
        $ipBucket = 'trace:ip:' . $ip;
        $codeHit = $limiter->hit(
            $codeBucket, self::RATE_LIMIT, self::RATE_WINDOW);
        $ipHit = $limiter->hit(
            $ipBucket, self::RATE_LIMIT, self::RATE_WINDOW);
        if (!$codeHit['allowed'] || !$ipHit['allowed']) {
            return self::error(429, 'rate_limited',
                'تلاش‌های زیادی انجام شده است؛ '
                . $limiter->retryAfter(self::RATE_WINDOW)
                . ' ثانیه صبر کنید.',
                $limiter->retryAfter(self::RATE_WINDOW));
        }
        $fail = static function (): array {
            // Dummy constant-time compare keeps the malformed
            // path's shape close to the lookup path.
            hash_equals(str_repeat('0', 11), str_repeat('0', 11));
            return self::error(404, 'not_found', self::UNIFORM_MESSAGE);
        };
        if (!TrackingCode::isWellFormed($code) || '' === $mobile) {
            return $fail();
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !function_exists('wc_get_order')) {
            return $fail();
        }
        $orderId = TrackingCode::orderIdForCode($wpdb, $code);
        if ($orderId <= 0) {
            return $fail();
        }
        $order = wc_get_order($orderId);
        if (!is_object($order)) {
            return $fail();
        }
        $orderMobile = OrderInput::normalizeMobile(
            (string) $order->get_billing_phone());
        if (!hash_equals($orderMobile, $mobile)) {
            return $fail();
        }
        $row = TrackingCode::rowForOrder($wpdb, $orderId);
        $dto = OrderDto::fromOrder(
            $order, null, (string) ($row['code_last4'] ?? ''), true);
        return ['status' => 200, 'data' => $dto, 'error' => null];
    }

    private static function error(
        int $status,
        string $code,
        string $message,
        ?int $retryAfter = null
    ): array {
        $error = ['code' => $code, 'message_fa' => $message];
        if (null !== $retryAfter) {
            $error['retry_after'] = $retryAfter;
        }
        return ['status' => $status, 'data' => null, 'error' => $error];
    }
}
