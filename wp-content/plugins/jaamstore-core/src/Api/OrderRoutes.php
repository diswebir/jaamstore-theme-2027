<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

use JaamStoreCore\Session\IdempotencyStore;

/**
 * Orders/shipping/trace handlers (phase6 fix1 seam split,
 * ADR-027 growth cap): route REGISTRATION stays solely in
 * RestBootstrap; handlers + scope/envelope live here.
 */
final class OrderRoutes
{
    /**
     * Idempotency scope (doc 01): user:{id} or
     * guest:{session_hash}. Session creation is capped
     * (phase6 fix1 #8): a cookieless guest must pass the
     * session_create hour/day buckets BEFORE any row is
     * minted, exactly like state/cart. No IP-derived shared
     * scope (NAT guests never share idempotency, #18):
     * without the session layer this fails closed.
     *
     * @return array{scope:?string,error:?array}
     */
    private static function scopeResult(): array
    {
        $userId = function_exists('get_current_user_id')
            ? (int) get_current_user_id() : 0;
        if (!isset($GLOBALS['wpdb'])
            || !class_exists('JaamStoreCore\\Session\\SessionLifecycle')) {
            return $userId > 0
                ? ['scope' => 'user:' . $userId, 'error' => null]
                : ['scope' => null, 'error' => [
                    'status' => 503, 'data' => null,
                    'error' => ['code' => 'core_unavailable',
                        'message_fa' => 'ثبت سفارش موقتاً در دسترس نیست.']]];
        }
        try {
            $lifecycle = \JaamStoreCore\Session\SessionLifecycle
                ::fromGlobals();
            $identity = $lifecycle->resolve();
            if (null === $identity['row']
                && 'user' !== $identity['kind']) {
                $guard = RestGuard::fromGlobals();
                foreach (['session_create_hour',
                          'session_create_day'] as $surface) {
                    $retry = $guard->rateCheck($surface, $_SERVER, null);
                    if (null !== $retry) {
                        return ['scope' => null, 'error' => [
                            'status' => 429, 'data' => null,
                            'error' => ['code' => 'rate_limited',
                                'message_fa' => 'درخواست‌های زیادی'
                                    . ' فرستاده شده است؛ ' . $retry
                                    . ' ثانیه صبر کنید.',
                                'retry_after' => $retry]]];
                    }
                }
            }
            $ensured = $lifecycle->ensureForMutation();
            if (is_array($ensured) && !empty($ensured['scope'])) {
                return ['scope' => (string) $ensured['scope'],
                        'error' => null];
            }
        } catch (\Throwable) {
            // fall through to fail-closed below
        }
        return ['scope' => null, 'error' => [
            'status' => 503, 'data' => null,
            'error' => ['code' => 'core_unavailable',
                'message_fa' => 'ثبت سفارش موقتاً در دسترس نیست.']]];
    }

    /**
     * Existing scope WITHOUT creating a session (shipping
     * quote rate bucket, phase6 fix1 #8): guests with no row
     * bucket by IP, never by a freshly minted session.
     */
    private static function existingScope(): string
    {
        $userId = function_exists('get_current_user_id')
            ? (int) get_current_user_id() : 0;
        if ($userId > 0) {
            return 'user:' . $userId;
        }
        if (isset($GLOBALS['wpdb'])) {
            try {
                $identity = \JaamStoreCore\Session\SessionLifecycle
                    ::fromGlobals()->resolve();
                if (null !== $identity['row']) {
                    return 'guest:'
                        . $identity['row']['session_hash'];
                }
            } catch (\Throwable) {
            }
        }
        return 'ip:' . \JaamStoreCore\Security\BucketLimiter
            ::clientIp($_SERVER ?? []);
    }

    public static function handleCreateOrder($request)
    {
        $body = is_object($request) && method_exists($request, 'get_json_params')
            ? (array) ($request->get_json_params() ?? [])
            : [];
        if ([] === $body && is_object($request)
            && method_exists($request, 'get_params')) {
            $body = (array) $request->get_params();
        }
        $key = is_object($request) && method_exists($request, 'get_header')
            ? (string) ($request->get_header('idempotency-key') ?? '')
            : '';
        // Validation + mode + rate peek BEFORE any session row
        // is minted (phase6 fix1 #8/#18): a cookieless invalid
        // or over-rate request creates nothing.
        if ('gateway' === \JaamStoreCore\Orders\CheckoutContract::mode()) {
            return self::envelope(['status' => 403, 'data' => null,
                'error' => ['code' => 'forbidden',
                    'message_fa' => 'ثبت درخواست در حالت پرداخت'
                        . ' آنلاین فعال نیست.']]);
        }
        $states = function_exists('WC') && WC() && WC()->countries
            ? (array) WC()->countries->get_states('IR') : [];
        $valid = \JaamStoreCore\Orders\OrderInput::validate(
            $body, $states, [
                'terms_required' => function_exists('get_option')
                    && (int) get_option(
                        'woocommerce_terms_page_id', 0) > 0,
                'note_enabled' => \JaamStoreCore\Orders\CheckoutContract
                    ::noteEnabled(),
            ]);
        if (!$valid['ok']) {
            return self::envelope(['status' => 400, 'data' => null,
                'error' => ['code' => 'validation_failed',
                    'message_fa' => 'بعضی فیلدها نیازمند اصلاح‌اند.',
                    'fields' => $valid['fields']]]);
        }
        if (!IdempotencyStore::keyValid($key)) {
            return self::envelope(['status' => 400, 'data' => null,
                'error' => ['code' => 'validation_failed',
                    'message_fa' => 'کلید یکتایی درخواست معتبر نیست.',
                    'fields' => ['idempotency_key'
                        => 'UUID معتبر لازم است.']]]);
        }
        $ip = \JaamStoreCore\Security\BucketLimiter::clientIp(
            $_SERVER ?? []);
        $limiter = \JaamStoreCore\Security\BucketLimiter::make();
        if (null === $limiter) {
            return self::envelope(['status' => 503, 'data' => null,
                'error' => ['code' => 'core_unavailable',
                    'message_fa' => 'ثبت سفارش موقتاً در دسترس نیست.']]);
        }
        $ipCount = $limiter->count('order:ip:' . $ip, 3600);
        $mobileCount = $limiter->count(
            'order:mobile:' . hash(
                'sha256', (string) $valid['data']['mobile']), 3600);
        if (null === $ipCount || null === $mobileCount) {
            return self::envelope(['status' => 503, 'data' => null,
                'error' => ['code' => 'core_unavailable',
                    'message_fa' => 'ثبت سفارش موقتاً در دسترس نیست.']]);
        }
        if ($ipCount >= \JaamStoreCore\Security\OrderAntiAbuse
                ::RATE_IP_PER_HOUR
            || $mobileCount >= \JaamStoreCore\Security\OrderAntiAbuse
                ::RATE_MOBILE_PER_HOUR) {
            $retry = $limiter->retryAfter(3600);
            return self::envelope(['status' => 429, 'data' => null,
                'error' => ['code' => 'rate_limited',
                    'message_fa' => 'درخواست‌های زیادی فرستاده شده'
                        . ' است؛ ' . $retry . ' ثانیه صبر کنید.',
                    'retry_after' => $retry]]);
        }
        $scope = self::scopeResult();
        if (null === $scope['scope']) {
            return self::envelope($scope['error']);
        }
        // REST never starts the Woo session/cart (06/01 §5.2):
        // without this the order handler sees no cart at all.
        if (!WooSessionInitializer::init()) {
            return self::envelope(['status' => 503, 'data' => null,
                'error' => ['code' => 'core_unavailable',
                    'message_fa' => 'ثبت سفارش موقتاً در دسترس نیست.']]);
        }
        \JaamStoreCore\Orders\OrderCreator::recoverCartClear();
        $result = \JaamStoreCore\Orders\OrderCreator::create($body, [
            'user_id' => function_exists('get_current_user_id')
                ? (int) get_current_user_id() : 0,
            'ip' => $ip,
            'scope' => $scope['scope'],
            'idempotency_key' => $key,
        ]);
        return self::envelope($result);
    }

    public static function handleShippingQuote($request)
    {
        if ('gateway' === \JaamStoreCore\Orders\CheckoutContract::mode()) {
            return self::envelope(['status' => 403, 'data' => null,
                'error' => ['code' => 'forbidden',
                    'message_fa' => 'محاسبه ارسال در حالت پرداخت'
                        . ' آنلاین از تسویه ووکامرس انجام می‌شود.']]);
        }
        // Province validation + rate BEFORE Woo/session init;
        // quote never mints a jaam session (phase6 fix1 #8).
        $province = (string) $request->get_param('province');
        $city = (string) $request->get_param('city');
        $postcode = (string) ($request->get_param('postcode') ?? '');
        $states = function_exists('WC') && WC() && WC()->countries
            ? (array) WC()->countries->get_states('IR') : [];
        if (!isset($states[$province])) {
            return self::envelope(['status' => 400, 'data' => null,
                'error' => ['code' => 'validation_failed',
                    'message_fa' => 'استان معتبر نیست.',
                    'fields' => ['province' => 'استان را انتخاب کنید.']]]);
        }
        $limiter = \JaamStoreCore\Security\BucketLimiter::make();
        if (null === $limiter) {
            // Fail closed: no counter, no quote (was fail-open).
            return self::envelope(['status' => 503, 'data' => null,
                'error' => ['code' => 'core_unavailable',
                    'message_fa' => 'محاسبه هزینه ارسال موقتاً در'
                        . ' دسترس نیست.']]);
        }
        $ip = \JaamStoreCore\Security\BucketLimiter::clientIp(
            $_SERVER ?? []);
        $byIp = $limiter->hit('shipping:ip:' . $ip, 20, 60);
        $bySession = $limiter->hit(
            'shipping:session:' . self::existingScope(), 10, 60);
        if (!$byIp['allowed'] || !$bySession['allowed']) {
            $retry = max($byIp['retry_after'],
                $bySession['retry_after']);
            return self::envelope(['status' => 429, 'data' => null,
                'error' => ['code' => 'rate_limited',
                    'message_fa' => 'درخواست‌های زیادی فرستاده شده'
                        . ' است؛ ' . $retry . ' ثانیه صبر کنید.',
                    'retry_after' => $retry]]);
        }
        if (!WooSessionInitializer::init()) {
            return self::envelope(['status' => 503, 'data' => null,
                'error' => ['code' => 'core_unavailable',
                    'message_fa' => 'محاسبه هزینه ارسال موقتاً در'
                        . ' دسترس نیست.']]);
        }
        if (!function_exists('WC') || !WC() || !WC()->cart
            || WC()->cart->is_empty()) {
            return self::envelope(['status' => 422, 'data' => null,
                'error' => ['code' => 'cart_empty',
                    'message_fa' => 'سبد خرید خالی است.']]);
        }
        $rates = \JaamStoreCore\Orders\ShippingQuote::quote(
            $province, $city, $postcode);
        if (null === $rates) {
            return self::envelope(['status' => 503, 'data' => null,
                'error' => ['code' => 'core_unavailable',
                    'message_fa' => 'محاسبه هزینه ارسال موقتاً در'
                        . ' دسترس نیست.']]);
        }
        return self::envelope(['status' => 200, 'error' => null,
            'data' => \JaamStoreCore\Orders\ShippingQuote::dto($rates)]);
    }

    public static function handleTrace($request)
    {
        $result = OrderTraceEndpoint::handle([
            'code' => (string) $request->get_param('code'),
            'mobile' => (string) $request->get_param('mobile'),
        ], \JaamStoreCore\Security\BucketLimiter::clientIp(
            $_SERVER ?? []));
        return self::envelope($result);
    }

    /** Governing envelope {data,meta} / {error}, private no-store. */
    private static function envelope(array $result)
    {
        $status = (int) ($result['status'] ?? 200);
        $requestId = function_exists('wp_generate_uuid4')
            ? wp_generate_uuid4() : bin2hex(random_bytes(16));
        if (!empty($result['error'])) {
            $error = $result['error'];
            $error['request_id'] = $requestId;
            $payload = ['error' => $error];
        } else {
            $payload = [
                'data' => $result['data'] ?? null,
                'meta' => ['schema' => 'jaamstore/v1',
                           'request_id' => $requestId],
            ];
        }
        if (class_exists('WP_REST_Response')) {
            $response = new \WP_REST_Response($payload, $status);
            $response->header('Cache-Control', 'private, no-store');
            if (!empty($result['error']['retry_after'])) {
                $response->header('Retry-After',
                    (string) $result['error']['retry_after']);
            }
            return $response;
        }
        return $payload;
    }
}
