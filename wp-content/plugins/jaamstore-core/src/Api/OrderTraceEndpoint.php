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
 * constant-time mobile compare, rate 5 failed/15min per IP and
 * per code (governing §5.4), success resets the code counter
 * epoch. Response is the minimal OrderDTO, private no-store.
 */
final class OrderTraceEndpoint
{
    public const RATE_LIMIT = 5;
    public const RATE_WINDOW = 900;
    public const UNIFORM_MESSAGE = 'سفارشی با این مشخصات یافت نشد.';

    /** Public route; rate limit lives in the handler (§5 table). */
    public static function canTrace($request = null): bool
    {
        return true;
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
        $codeBucket = 'trace:code:' . hash('sha256', $code);
        $ipBucket = 'trace:ip:' . $ip;
        $codeCount = $limiter->count($codeBucket, self::RATE_WINDOW);
        $ipCount = $limiter->count($ipBucket, self::RATE_WINDOW);
        if (null === $codeCount || null === $ipCount
            || $codeCount >= self::RATE_LIMIT
            || $ipCount >= self::RATE_LIMIT) {
            return self::error(429, 'rate_limited',
                'تلاش‌های زیادی انجام شده است؛ '
                . $limiter->retryAfter(self::RATE_WINDOW)
                . ' ثانیه صبر کنید.',
                $limiter->retryAfter(self::RATE_WINDOW));
        }
        $fail = static function () use ($limiter, $codeBucket, $ipBucket): array {
            $limiter->hit($codeBucket, PHP_INT_MAX, self::RATE_WINDOW);
            $limiter->hit($ipBucket, PHP_INT_MAX, self::RATE_WINDOW);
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
