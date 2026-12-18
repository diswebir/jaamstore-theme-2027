<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * GET /wp-json/jaamstore/v1/catalog — governing contract 00/04
 * §5.0 only (phase 3 step 2 §3.6 adds no second contract):
 * explicit context decides the mode, unknown/mode-inappropriate
 * parameters are 400 validation_failed with fields, per_page is
 * 24|60 or 400 (never clamped), search answers SearchResultDTO
 * with public s-maxage=60 + ETag, catalog answers
 * CollectionResultDTO with private no-store, rates per §5.4 via
 * RateLimit. Envelope: {data, meta:{schema, request_id}} /
 * {error:{code, message_fa, fields?, request_id}} (00/04 §5).
 *
 * Wiring is the integrator's: register() is called on
 * rest_api_init from RestBootstrap; permission_callback is the
 * named canReadCatalog (public, rate-limit inside the handler).
 * No nonce mapping is created here (§3.6; phase 6 owns it).
 */
final class RestCatalogEndpoint
{
    public function __construct(
        private QueryParams $params,
        private QueryCollection $query,
        private RestDtoProvider $dtos,
        private RateLimit $rateLimit,
        private int $schemaVersion = 1,
    ) {
    }

    /** Named public permission callback (00/04 §5 table). */
    public static function canReadCatalog(): bool
    {
        return true;
    }

    /**
     * Register the route. Integrator calls this on rest_api_init;
     * builder B does not touch the bootstrap.
     */
    public function register(): void
    {
        register_rest_route('jaamstore/v1', '/catalog', [
            'methods' => 'GET',
            'callback' => [$this, 'handleWp'],
            'permission_callback' => [self::class, 'canReadCatalog'],
        ]);
    }

    /** WP adapter: request in, WP_REST_Response out. */
    public function handleWp(object $request): object
    {
        $params = method_exists($request, 'get_query_params')
            ? (array) $request->get_query_params() : [];
        $result = $this->handle(
            $params,
            $_SERVER,
            $_COOKIE['jaam_session'] ?? null,
            $request->get_header('if-none-match')
        );
        $response = new \WP_REST_Response($result['body'], $result['status']);
        foreach ($result['headers'] as $name => $value) {
            $response->header($name, $value);
        }
        return $response;
    }

    /**
     * Pure handler (unit-testable without WordPress).
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $server
     * @return array{status: int, headers: array<string, string>,
     *               body: array<string, mixed>}
     */
    public function handle(
        array $params,
        array $server,
        ?string $sessionCookie,
        ?string $ifNoneMatch = null
    ): array {
        $requestId = bin2hex(random_bytes(8));
        $context = $params['context'] ?? null;
        if (!is_string($context)
            || !in_array($context, ['search', 'catalog'], true)) {
            return $this->error(400, 'validation_failed',
                ['context' => 'حالت درخواست مشخص نیست.'], $requestId);
        }
        $rate = $this->rateLimit->check($context, $server, $sessionCookie);
        if (!$rate['allowed']) {
            return $this->error(429, 'rate_limited', null, $requestId, [
                'Retry-After' => (string) $rate['retry_after'],
            ]);
        }
        $parsed = $this->params->parseRest($params);
        if (!$parsed['ok']) {
            return $this->error(400, 'validation_failed',
                $parsed['fields'], $requestId);
        }
        $query = $parsed['query'];
        try {
            return 'search' === $context
                ? $this->search($query, $requestId, $ifNoneMatch)
                : $this->catalog($query, $requestId);
        } catch (CacheDegraded) {
            // §3.4 second-level degrade, logged and counted upstream.
            error_log('jaamstore catalog cache degraded: ' . $context);
            if ('search' === $context) {
                return $this->ok([
                    'items' => [],
                    'suggestions' => ['categories' => [], 'brands' => []],
                    'meta' => ['total' => 0, 'limit' => $query['limit'],
                               'context' => 'search', 'degraded' => true],
                ], $requestId, ['Cache-Control' => 'private, no-store']);
            }
            return $this->error(503, 'temporarily_unavailable', null,
                $requestId, ['Retry-After' => '1']);
        }
    }

    /** @param array<string, mixed> $query */
    private function search(array $query, string $requestId, ?string $ifNoneMatch): array
    {
        // q present but under 2 normalized chars: 200 empty (§5.0).
        if ([] === $query['tokens']) {
            $data = [
                'items' => [],
                'suggestions' => ['categories' => [], 'brands' => []],
                'meta' => ['total' => 0, 'limit' => $query['limit'],
                           'context' => 'search'],
            ];
            return $this->ok($data, $requestId,
                ['Cache-Control' => 'public, s-maxage=60']);
        }
        $result = $this->query->search($query);
        $summaries = $this->dtos->summaries($result['ids']);
        $items = [];
        foreach ($result['ids'] as $id) {
            if (isset($summaries[$id])) {
                $items[] = self::guardPrice($summaries[$id]);
            }
        }
        $data = [
            'items' => $items,
            'suggestions' => [
                'categories' => $this->dtos->categorySuggestions(
                    $result['suggestions']['categories']
                ),
                'brands' => $this->dtos->brandSuggestions(
                    $result['suggestions']['brands']
                ),
            ],
            'meta' => ['total' => $result['total'],
                       'limit' => $query['limit'], 'context' => 'search'],
        ];
        $etag = '"' . hash('sha256', (string) json_encode($data)) . '"';
        $headers = [
            'Cache-Control' => 'public, s-maxage=60',
            'ETag' => $etag,
        ];
        if (null !== $ifNoneMatch && trim($ifNoneMatch) === $etag) {
            return ['status' => 304, 'headers' => $headers, 'body' => []];
        }
        return $this->ok($data, $requestId, $headers);
    }

    /** @param array<string, mixed> $query */
    private function catalog(array $query, string $requestId): array
    {
        $result = $this->query->catalog($query);
        $cards = $this->dtos->cards($result['ids']);
        $items = [];
        $missing = $result['missing'];
        foreach ($result['ids'] as $id) {
            if (isset($cards[$id])) {
                $items[] = self::guardPrice($cards[$id]);
            } elseif (null !== $query['ids']) {
                $missing[] = $id;
            }
        }
        $data = [
            'items' => $items,
            'facets' => $result['facets'],
            'chips' => $result['chips'],
            'missing' => array_values(array_unique($missing)),
            'meta' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total_pages' => $result['total_pages'],
                'context' => 'catalog',
                'sort' => $result['sort'],
            ],
        ];
        return $this->ok($data, $requestId,
            ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Inquiry-price invariant re-asserted on egress (00/04 §4):
     * is_inquiry=true exactly when price_toman=null, and an
     * inquiry DTO never carries a numeric or regular price, in
     * any field this surface emits.
     *
     * @param array<string, mixed> $dto
     * @return array<string, mixed>
     */
    public static function guardPrice(array $dto): array
    {
        if (isset($dto['price']) && is_array($dto['price'])) {
            $price = $dto['price'];
            $inquiry = !empty($price['is_inquiry'])
                || null === ($price['price_toman'] ?? null);
            if ($inquiry) {
                $price['price_toman'] = null;
                $price['regular_price_toman'] = null;
                $price['on_sale'] = false;
                $price['is_inquiry'] = true;
            } elseif (!($price['regular_price_toman'] > $price['price_toman'])) {
                $price['on_sale'] = false;
            }
            $dto['price'] = $price;
        }
        // No flat price field exists in the governing DTO (§4).
        unset($dto['price_toman'], $dto['regular_price_toman']);
        return $dto;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    private function ok(array $data, string $requestId, array $headers): array
    {
        return [
            'status' => 200,
            'headers' => $headers,
            'body' => [
                'data' => $data,
                'meta' => ['schema' => $this->schemaVersion,
                           'request_id' => $requestId],
            ],
        ];
    }

    /**
     * @param null|array<string, string> $fields
     * @param array<string, string> $headers
     */
    private function error(
        int $status,
        string $code,
        ?array $fields,
        string $requestId,
        array $headers = []
    ): array {
        $messages = [
            'validation_failed' => 'بعضی اطلاعات درست وارد نشده است؛ موارد مشخص‌شده را بررسی و دوباره تلاش کنید.',
            'rate_limited' => 'درخواست‌ها بیش از حد شده است؛ کمی صبر کنید و دوباره تلاش کنید.',
            'temporarily_unavailable' => 'فروشگاه موقتاً در دسترس نیست؛ کمی بعد دوباره تلاش کنید.',
        ];
        $error = [
            'code' => $code,
            'message_fa' => $messages[$code] ?? $messages['validation_failed'],
            'request_id' => $requestId,
        ];
        if (null !== $fields) {
            $error['fields'] = $fields;
        }
        return [
            'status' => $status,
            'headers' => $headers + ['Cache-Control' => 'private, no-store'],
            'body' => ['error' => $error],
        ];
    }
}
