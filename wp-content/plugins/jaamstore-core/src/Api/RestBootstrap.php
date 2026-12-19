<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

use JaamStoreCore\Catalog\RestCatalogEndpoint;

/**
 * Single REST route registration point (00/02 §4, ADR-031),
 * enforced by scripts/check-architecture.mjs. Args carry
 * type + maxLength cap + sanitize_callback (00/04 §5, fix
 * round 2); caps sit above every legitimate QueryParams
 * value, exact rules stay handler-owned so the governing
 * 400 fields shape is unchanged. Dynamic attr_{slug} args
 * come from the live tab-5 registry via CatalogWiring.
 * `s`/`view` are page-URL params, not declared here.
 */
final class RestBootstrap
{
    /** Reserved slugs never declared as dynamic attr args. */
    private const RESERVED_ATTR_SLUGS = [
        'storage', 'ram', 'color', 'brand', 'category', 'price',
        'min_price', 'max_price', 'in_stock', 'inquiry', 'orderby',
        'per_page', 'view', 'page', 's', 'q', 'ids',
    ];

    /**
     * Register GET /wp-json/jaamstore/v1/catalog (00/04 §5.0).
     *
     * @param list<string> $extraAttrSlugs registered tab-5 slugs
     */
    public static function registerCatalog(
        RestCatalogEndpoint $endpoint,
        array $extraAttrSlugs = []
    ): void {
        register_rest_route('jaamstore/v1', '/catalog', [
            'methods' => 'GET',
            'callback' => [$endpoint, 'handleWp'],
            'permission_callback' => [
                RestCatalogEndpoint::class, 'canReadCatalog',
            ],
            'args' => self::catalogArgs($extraAttrSlugs),
        ]);
    }

    private static bool $stateCartRegistered = false;

    /**
     * Phase 6 (JS-P6-T06): state/cart routes + nonce mapping +
     * cookie emission + session lifecycle. Orders/shipping/
     * trace routes belong to their phase-6 docs; their
     * permission callbacks below are the governing names
     * (00/04 §5) delegating to the shared mutation gate.
     */
    public static function register(): void
    {
        if (self::$stateCartRegistered
            || !function_exists('add_action')) {
            return;
        }
        self::$stateCartRegistered = true;
        \JaamStoreCore\Session\SessionLifecycle::register();
        add_action('rest_api_init', static function (): void {
            $state = StateEndpoint::fromGlobals();
            $cart = CartEndpoint::fromGlobals();
            $routes = [
                ['/state', 'GET', [$state, 'getState'],
                 [StateEndpoint::class, 'canReadState']],
                ['/state/wishlist/toggle', 'POST',
                 [$state, 'toggleWishlist'],
                 [StateEndpoint::class, 'canMutateState']],
                ['/state/wishlist/clear', 'POST',
                 [$state, 'clearWishlist'],
                 [StateEndpoint::class, 'canMutateState']],
                ['/state/compare/toggle', 'POST',
                 [$state, 'toggleCompare'],
                 [StateEndpoint::class, 'canMutateState']],
                ['/state/compare/clear', 'POST',
                 [$state, 'clearCompare'],
                 [StateEndpoint::class, 'canMutateState']],
                ['/cart/add', 'POST', [$cart, 'add'],
                 [CartEndpoint::class, 'canMutateCart']],
                ['/cart/update', 'POST', [$cart, 'update'],
                 [CartEndpoint::class, 'canMutateCart']],
            ];
            foreach ($routes as [$route, $method, $callback, $permission]) {
                register_rest_route('jaamstore/v1', $route, [
                    'methods' => $method,
                    'callback' => $callback,
                    'permission_callback' => $permission,
                ]);
            }
        });
        // §3.3: nonce mapping ONLY here — rest_pre_dispatch
        // never fires on auth failure, rest_authentication_
        // errors has no route. Priority 5, before _envelope.
        add_filter('rest_post_dispatch',
            [self::class, 'mapNonceError'], 5, 3);
        // §5.2.4: queued jaam_session + captured Woo session
        // cookies land on this very REST response.
        add_filter('rest_pre_serve_request',
            [self::class, 'emitCookies'], 10, 4);
    }

    /** Governing permission names for shipping/orders docs. */
    public static function canQuoteShipping(object $request): mixed
    {
        return StateEndpoint::mutationGate($request);
    }

    public static function canCreateOrder(object $request): mixed
    {
        return StateEndpoint::mutationGate($request);
    }

    /**
     * rest_post_dispatch: rest_cookie_invalid_nonce on a
     * jaamstore/v1 route (any identity incl. cookie-less
     * guest) becomes governing 403 nonce_expired; other
     * namespaces and /batch/v1 stay untouched. Jaam governing
     * WP_Errors reshape into {error:{...}}.
     */
    public static function mapNonceError(
        mixed $response, mixed $server = null, mixed $request = null
    ): mixed {
        $route = is_object($request) && method_exists($request, 'get_route')
            ? (string) $request->get_route() : '';
        if (!str_starts_with($route, '/jaamstore/v1/')) {
            return $response;
        }
        if (!is_object($response)
            || !method_exists($response, 'get_data')) {
            return $response;
        }
        $data = $response->get_data();
        $status = method_exists($response, 'get_status')
            ? (int) $response->get_status() : 0;
        if (is_array($data) && 403 === $status
            && 'rest_cookie_invalid_nonce' === ($data['code'] ?? null)) {
            $response->set_data(RestGuard::errorBody('nonce_expired'));
            $response->header('Cache-Control', 'private, no-store');
            return $response;
        }
        if (is_array($data) && isset($data['code'])
            && is_string($data['code'])
            && true === ($data['data']['jaam_governing'] ?? null)) {
            $response->set_data(RestGuard::errorBody($data['code']));
            $response->set_status(RestGuard::statusFor($data['code']));
            $response->header('Cache-Control', 'private, no-store');
        }
        return $response;
    }

    /** Emit queued cookies on the REST response (§5.2.4). */
    public static function emitCookies(
        mixed $served, mixed $result = null,
        mixed $request = null, mixed $server = null
    ): mixed {
        $route = is_object($request) && method_exists($request, 'get_route')
            ? (string) $request->get_route() : '';
        if (!str_starts_with($route, '/jaamstore/v1/')) {
            return $served;
        }
        $cookies = array_merge(
            \JaamStoreCore\Session\SessionLifecycle::drainCookies(),
            WooSessionInitializer::drainCookies()
        );
        if ([] === $cookies) {
            return $served;
        }
        if (headers_sent()) {
            // Explicit failure, never silent cookie loss (§5.2.4).
            error_log('jaamstore rest cookie emission: headers sent');
            return $served;
        }
        foreach ($cookies as $cookie) {
            header('Set-Cookie: ' . $cookie, false);
        }
        return $served;
    }

    /** Trim + strip null bytes; non-scalar becomes ''. No truncation. */
    public static function sanitizeArg(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        return trim(str_replace("\0", '', (string) $value));
    }

    /**
     * Typed args with caps + sanitize (00/04 §5). Numerics
     * stay string (WP coercion would mask the governing 400
     * fields shape); `context` stays handler-required.
     *
     * @param list<string> $extraAttrSlugs registered tab-5 slugs
     * @return array<string, array<string, mixed>>
     */
    public static function catalogArgs(array $extraAttrSlugs = []): array
    {
        // name => maxLength cap (chars), above legitimate max.
        $caps = ['context' => 16, 'q' => 1024, 'brand' => 1024,
            'category' => 256, 'attr_storage' => 1024,
            'attr_ram' => 1024, 'attr_color' => 1024,
            'min_price' => 32, 'max_price' => 32, 'in_stock' => 8,
            'inquiry' => 8, 'orderby' => 32, 'per_page' => 8,
            'page' => 16, 'limit' => 8, 'ids' => 256];
        $args = [];
        foreach ($caps as $name => $maxLength) {
            $args[$name] = self::arg($maxLength);
        }
        foreach ($extraAttrSlugs as $slug) {
            $slug = trim((string) $slug);
            // Tab-5 slug grammar (00/04 §2): [a-z][a-z0-9_]{1,31}.
            if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/', $slug)
                || in_array($slug, self::RESERVED_ATTR_SLUGS, true)) {
                continue;
            }
            $args['attr_' . $slug] = self::arg(1024);
        }
        return $args;
    }

    /** @return array<string, mixed> one declared arg */
    private static function arg(int $maxLength): array
    {
        return [
            'type' => 'string',
            'required' => false,
            'maxLength' => $maxLength,
            'sanitize_callback' => [self::class, 'sanitizeArg'],
        ];
    }

    // --- Phase 6 doc 03: orders / shipping / trace routes ---
    // Permission names are the governing table's (00/04 §5):
    // RestBootstrap::canCreateOrder / canQuoteShipping,
    // OrderTraceEndpoint::canTrace. Envelope + private,no-store
    // on every response; error codes only from the closed list.

    public static function registerOrders(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('rest_api_init', [self::class, 'registerOrderRoutes']);
    }

    public static function registerOrderRoutes(): void
    {
        register_rest_route('jaamstore/v1', '/orders', [
            'methods' => 'POST',
            'callback' => [self::class, 'handleCreateOrder'],
            'permission_callback' => [self::class, 'canCreateOrder'],
            'args' => self::orderArgs(),
        ]);
        register_rest_route('jaamstore/v1', '/shipping/quote', [
            'methods' => 'POST',
            'callback' => [self::class, 'handleShippingQuote'],
            'permission_callback' => [self::class, 'canQuoteShipping'],
            'args' => [
                'province' => self::arg(16),
                'city' => self::arg(60),
                'postcode' => self::arg(16),
            ],
        ]);
        register_rest_route('jaamstore/v1', '/orders/trace', [
            'methods' => 'POST',
            'callback' => [self::class, 'handleTrace'],
            'permission_callback' => [OrderTraceEndpoint::class, 'canTrace'],
            'args' => [
                'code' => self::arg(40),
                'mobile' => self::arg(24),
            ],
        ]);
    }

    /** @return array<string,array<string,mixed>> */
    private static function orderArgs(): array
    {
        $args = [];
        foreach (['name' => 160, 'mobile' => 24, 'province' => 16,
                  'city' => 120, 'postcode' => 16, 'address' => 600,
                  'note' => 1000, 'email' => 254,
                  'shipping_method' => 64, 'coupon' => 64,
                  'honeypot' => 64, 'form_token' => 96] as $k => $cap) {
            $args[$k] = self::arg($cap);
        }
        $args['terms_accepted'] = [
            'type' => 'boolean', 'required' => false,
        ];
        return $args;
    }

    private static function restError(
        string $code,
        string $message,
        int $status
    ): object {
        if (class_exists('WP_Error')) {
            return new \WP_Error($code, $message, ['status' => $status]);
        }
        return (object) ['code' => $code, 'message' => $message];
    }

    /**
     * Idempotency scope from the session lifecycle (doc 01):
     * user:{id} or guest:{session_hash}; fallback keeps the
     * same shape when the session layer is unavailable.
     */
    private static function scope(): string
    {
        if (class_exists('JaamStoreCore\\Session\\SessionLifecycle')
            && isset($GLOBALS['wpdb'])) {
            try {
                $ensured = \JaamStoreCore\Session\SessionLifecycle
                    ::fromGlobals()->ensureForMutation();
                if (is_array($ensured) && !empty($ensured['scope'])) {
                    return (string) $ensured['scope'];
                }
            } catch (\Throwable) {
                // fall through to the shaped fallback
            }
        }
        $userId = function_exists('get_current_user_id')
            ? (int) get_current_user_id() : 0;
        if ($userId > 0) {
            return 'user:' . $userId;
        }
        $seed = (string) ($_COOKIE['jaam_session']
            ?? $_SERVER['REMOTE_ADDR'] ?? '');
        return 'guest:' . hash('sha256', $seed);
    }

    public static function handleCreateOrder($request)
    {
        // REST never starts the Woo session/cart (06/01 §5.2):
        // without this the order handler sees no cart at all.
        if (!WooSessionInitializer::init()) {
            return self::envelope(['status' => 503, 'data' => null,
                'error' => ['code' => 'core_unavailable',
                    'message_fa' => 'ثبت سفارش موقتاً در دسترس نیست.']]);
        }
        \JaamStoreCore\Orders\OrderCreator::recoverCartClear();
        $body = is_object($request) && method_exists($request, 'get_json_params')
            ? (array) ($request->get_json_params() ?? [])
            : [];
        if ([] === $body && is_object($request)
            && method_exists($request, 'get_params')) {
            $body = (array) $request->get_params();
        }
        $result = \JaamStoreCore\Orders\OrderCreator::create($body, [
            'user_id' => function_exists('get_current_user_id')
                ? (int) get_current_user_id() : 0,
            'ip' => \JaamStoreCore\Security\BucketLimiter::clientIp(
                $_SERVER ?? []),
            'scope' => self::scope(),
            'idempotency_key' => is_object($request)
                && method_exists($request, 'get_header')
                ? (string) ($request->get_header('idempotency-key') ?? '')
                : '',
        ]);
        return self::envelope($result);
    }

    public static function handleShippingQuote($request)
    {
        if (!WooSessionInitializer::init()) {
            return self::envelope(['status' => 503, 'data' => null,
                'error' => ['code' => 'core_unavailable',
                    'message_fa' => 'محاسبه هزینه ارسال موقتاً در'
                        . ' دسترس نیست.']]);
        }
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
        if (!function_exists('WC') || !WC() || !WC()->cart
            || WC()->cart->is_empty()) {
            return self::envelope(['status' => 422, 'data' => null,
                'error' => ['code' => 'cart_empty',
                    'message_fa' => 'سبد خرید خالی است.']]);
        }
        $limiter = \JaamStoreCore\Security\BucketLimiter::make();
        if (null !== $limiter) {
            $ip = \JaamStoreCore\Security\BucketLimiter::clientIp(
                $_SERVER ?? []);
            $byIp = $limiter->hit('shipping:ip:' . $ip, 20, 60);
            $bySession = $limiter->hit(
                'shipping:session:' . self::scope(), 10, 60);
            if (!$byIp['allowed'] || !$bySession['allowed']) {
                $retry = max($byIp['retry_after'],
                    $bySession['retry_after']);
                return self::envelope(['status' => 429, 'data' => null,
                    'error' => ['code' => 'rate_limited',
                        'message_fa' => 'درخواست‌های زیادی فرستاده شده'
                            . ' است؛ ' . $retry . ' ثانیه صبر کنید.',
                        'retry_after' => $retry]]);
            }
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
