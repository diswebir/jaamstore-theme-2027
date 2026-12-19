<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

use JaamStoreCore\Catalog\RateLimit;
use JaamStoreCore\Catalog\RateLimitStore;
use JaamStoreCore\Support\ErrorMessages;

/**
 * Shared REST guard (JS-P6-T06; 06/01 §5.1/§3.3, 00/04 §5):
 * exact-origin comparison, governing error envelope, atomic
 * rate buckets on jaam_rate_limits (§5.4 numbers only), nonce
 * and body-shape validation. Guest nonce is anti-CSRF only,
 * never authentication; identity comes from cookies.
 */
final class RestGuard
{
    public const PRODUCTION_ORIGIN = 'https://www.jaamstore.ir';

    /** Governing §5.4 rates: surface => [ip, session, window]. */
    public const RATES = [
        'state' => [120, 60, 60],
        'toggle' => [120, 60, 60],
        'clear' => [60, 20, 60],
        'cart' => [60, 30, 60],
        'shipping' => [20, 10, 60],
        'session_create_hour' => [10, 0, 3600],
        'session_create_day' => [50, 0, 86400],
    ];

    private const STATUS = [
        'validation_failed' => 400, 'unauthorized' => 401,
        'forbidden' => 403, 'nonce_expired' => 403,
        'not_found' => 404, 'revision_conflict' => 409,
        'idempotency_conflict' => 409,
        'idempotency_in_progress' => 409,
        'insufficient_stock' => 409, 'out_of_stock' => 409,
        'limit_exceeded' => 422, 'quantity_cap' => 422,
        'invalid_variation' => 422, 'not_purchasable' => 422,
        'cart_empty' => 422, 'coupon_invalid' => 422,
        'rate_limited' => 429, 'internal' => 500,
        'core_unavailable' => 503,
    ];

    public function __construct(
        private ?RateLimitStore $rateStore = null,
        private array $trustedProxies = [],
        private mixed $clock = null,
    ) {
    }

    public static function fromGlobals(): self
    {
        global $wpdb;
        $trusted = defined('JAAMSTORE_TRUSTED_PROXIES')
            && is_array(JAAMSTORE_TRUSTED_PROXIES)
            ? array_values(array_filter(
                JAAMSTORE_TRUSTED_PROXIES, 'is_string')) : [];
        return new self(
            new \JaamStoreCore\Catalog\RateLimitSqlStore($wpdb),
            $trusted
        );
    }

    // ---- governing error envelope {error:{code,message_fa,...}} ----

    public static function statusFor(string $code): int
    {
        return self::STATUS[$code] ?? 500;
    }

    /**
     * @param array<string,string> $fields
     * @param array<string,mixed> $details
     * @return array<string,mixed>
     */
    public static function errorBody(
        string $code, array $fields = [], array $details = [],
        ?int $retryAfter = null
    ): array {
        $error = [
            'code' => $code,
            'message_fa' => ErrorMessages::message($code),
            'request_id' => self::requestId(),
        ];
        if ([] !== $fields) {
            $error['fields'] = $fields;
        }
        if ([] !== $details) {
            $error['details'] = $details;
        }
        if (null !== $retryAfter) {
            $error['retry_after'] = $retryAfter;
        }
        return ['error' => $error];
    }

    public static function requestId(): string
    {
        static $id = null;
        if (null === $id) {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
            $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
            $hex = bin2hex($bytes);
            $id = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
                . substr($hex, 12, 4) . '-' . substr($hex, 16, 4)
                . '-' . substr($hex, 20);
        }
        return $id;
    }

    /** WP_REST_Response (or array shape in unit tests). */
    public static function respond(
        array $data, int $status = 200, array $headers = []
    ): mixed {
        $headers += ['Cache-Control' => 'private, no-store'];
        if (class_exists('WP_REST_Response')) {
            $response = new \WP_REST_Response($data, $status);
            foreach ($headers as $name => $value) {
                $response->header($name, $value);
            }
            return $response;
        }
        return ['data' => $data, 'status' => $status, 'headers' => $headers];
    }

    public static function error(
        string $code, array $fields = [], array $details = [],
        ?int $retryAfter = null
    ): mixed {
        $headers = [];
        if (null !== $retryAfter) {
            $headers['Retry-After'] = (string) $retryAfter;
        }
        return self::respond(
            self::errorBody($code, $fields, $details, $retryAfter),
            self::statusFor($code),
            $headers
        );
    }

    // ---- exact origin (§5.1) ----

    /**
     * The one allowed origin for this environment, or null when
     * deployment is misconfigured (fail-closed). Production
     * (incl. undeclared env) is exactly the www origin;
     * non-production reads WP_ENVIRONMENT_TYPE + JAAM_ENV_ORIGIN
     * server constants only — never options/headers — and
     * home/siteurl must equal it exactly.
     *
     * @param array{env:?string,env_origin:?string,home:?string,siteurl:?string} $config
     */
    public static function allowedOrigin(array $config): ?string
    {
        $env = $config['env'] ?? null;
        if (!in_array($env, ['staging', 'local', 'development'], true)) {
            $origin = self::PRODUCTION_ORIGIN;
        } else {
            $declared = $config['env_origin'] ?? null;
            $origin = is_string($declared)
                ? self::normaliseOrigin($declared) : null;
            if (null === $origin || self::PRODUCTION_ORIGIN === $origin) {
                return null;
            }
        }
        $seen = false;
        foreach (['home', 'siteurl'] as $key) {
            $value = $config[$key] ?? null;
            if (is_string($value) && '' !== $value) {
                $seen = true;
                if (self::normaliseOrigin(rtrim($value, '/'))
                    !== $origin) {
                    return null; // clone/mismatch: no second origin
                }
            }
        }
        // Both empty = misconfigured deployment: fail closed
        // (phase6 fix1 #18 minor), never trust the constant.
        return $seen ? $origin : null;
    }

    /** scheme://host[:port] normalised, or null if malformed. */
    public static function normaliseOrigin(string $value): ?string
    {
        if ('' === $value || 'null' === $value
            || str_contains($value, ',')
            || preg_match('/\s/', $value)) {
            return null;
        }
        $parts = parse_url($value);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && '' !== $parts['path']
                && '/' !== $parts['path'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower($parts['host']);
        if (function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (false !== $ascii) {
                $host = strtolower($ascii);
            }
        }
        $port = $parts['port'] ?? null;
        $isDefault = ('https' === $scheme && 443 === $port)
            || ('http' === $scheme && 80 === $port);
        return $scheme . '://' . $host
            . (null !== $port && !$isDefault ? ':' . $port : '');
    }

    /**
     * Origin/Referer verdict. Mutations need a same-origin
     * Origin, or (Origin absent) same-origin Referer; both
     * absent = reject. Read-only GET /state: foreign Origin
     * rejects, absent is fine.
     *
     * @param array<string,mixed> $server
     */
    public static function originOk(
        array $server, ?string $allowed, bool $mutation
    ): bool {
        if (null === $allowed) {
            return false;
        }
        $origin = $server['HTTP_ORIGIN'] ?? null;
        if (is_string($origin) && '' !== $origin) {
            return self::normaliseOrigin($origin) === $allowed;
        }
        if (!$mutation) {
            return true;
        }
        $referer = $server['HTTP_REFERER'] ?? null;
        if (!is_string($referer) || '' === $referer) {
            return false;
        }
        $parts = parse_url($referer);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        $candidate = $parts['scheme'] . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '');
        return self::normaliseOrigin($candidate) === $allowed;
    }

    /** Live config from server constants + options (read-only). */
    public static function liveConfig(): array
    {
        return [
            'env' => defined('WP_ENVIRONMENT_TYPE')
                ? (string) WP_ENVIRONMENT_TYPE : null,
            'env_origin' => defined('JAAM_ENV_ORIGIN')
                ? (string) JAAM_ENV_ORIGIN : null,
            'home' => function_exists('get_option')
                ? (string) get_option('home', '') : null,
            'siteurl' => function_exists('get_option')
                ? (string) get_option('siteurl', '') : null,
        ];
    }

    // ---- rate buckets (§5.4, fail-closed for mutations) ----

    /**
     * Count one request on a surface. Returns null when allowed
     * (or, for read-only $failOpen, when the counter is down),
     * else retry-after seconds. Session key is a hash of the
     * scope (user/session), never a raw id.
     *
     * @param array<string,mixed> $server
     */
    public function rateCheck(
        string $surface, array $server, ?string $scope,
        bool $failOpen = false
    ): ?int {
        [$ipLimit, $sessionLimit, $window] =
            self::RATES[$surface] ?? self::RATES['state'];
        $now = null !== $this->clock
            ? (int) ($this->clock)() : time();
        $windowStart = $now - ($now % $window);
        $retry = max(1, $windowStart + $window - $now);
        if (null === $this->rateStore) {
            return $failOpen ? null : $retry;
        }
        $ip = RateLimit::bucketIp(
            (new RateLimit($this->rateStore, $this->trustedProxies))
                ->clientIp($server));
        $buckets = [['jaam:' . $surface . ':ip:' . $ip, $ipLimit]];
        if (null !== $scope && '' !== $scope && $sessionLimit > 0) {
            $buckets[] = [
                'jaam:' . $surface . ':session:' . hash('sha256', $scope),
                $sessionLimit,
            ];
        }
        foreach ($buckets as [$bucket, $limit]) {
            $count = $this->rateStore->hit(
                hash('sha256', $bucket), $windowStart, $window);
            if (null === $count) {
                error_log('jaamstore rest rate counter failure');
                return $failOpen ? null : $retry; // §6.3 fail-closed
            }
            if ($count > $limit) {
                return $retry;
            }
        }
        return null;
    }

    // ---- nonce + body shape ----

    /** Valid wp_rest nonce from X-WP-Nonce header, if present. */
    public static function nonceValid(object $request): bool
    {
        $nonce = method_exists($request, 'get_header')
            ? $request->get_header('X-WP-Nonce') : null;
        return is_string($nonce) && '' !== $nonce
            && function_exists('wp_verify_nonce')
            && false !== wp_verify_nonce($nonce, 'wp_rest');
    }

    /**
     * Strict body shape: unknown keys and wrong-typed known
     * keys are 400 validation_failed with fields (§5/§6.2);
     * price/total/stock from the client are inert (dropped,
     * never read) per §5.1.
     *
     * @param array<string,mixed> $body
     * @param array<string,string> $spec key => int|string|bool|object
     * @return array<string,string> fields errors (empty = valid)
     */
    public static function bodyErrors(array $body, array $spec): array
    {
        $fields = [];
        foreach ($body as $key => $value) {
            if (in_array($key, ['price', 'total', 'stock',
                'price_toman', 'total_toman'], true)) {
                continue; // inert, never trusted
            }
            if (!isset($spec[$key])) {
                $fields[$key] = 'این فیلد شناخته‌شده نیست.';
                continue;
            }
            $ok = match ($spec[$key]) {
                'int' => is_int($value),
                'string' => is_string($value),
                'bool' => is_bool($value),
                'object' => is_array($value),
                default => true,
            };
            if (!$ok) {
                $fields[$key] = 'نوع این فیلد درست نیست.';
            }
        }
        return $fields;
    }

    /** JSON body as array (empty body = []), null = malformed. */
    public static function jsonBody(object $request): ?array
    {
        $params = method_exists($request, 'get_json_params')
            ? $request->get_json_params() : null;
        if (is_array($params)) {
            return $params;
        }
        $raw = method_exists($request, 'get_body')
            ? (string) $request->get_body() : '';
        return '' === trim($raw) ? [] : null;
    }
}
