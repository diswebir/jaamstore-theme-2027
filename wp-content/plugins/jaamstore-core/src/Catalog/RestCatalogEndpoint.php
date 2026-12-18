<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/CatalogQuery.php';
require_once __DIR__ . '/TypedRestDtoProvider.php';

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
 *
 * Consumer contract (T32, fix round 1 — phases 4/5 MUST handle):
 * - 429 rate_limited: body error.retry_after (seconds, int) AND
 *   Retry-After header; message_fa carries the seconds. Show
 *   «X ثانیه صبر کنید», never a bare failure.
 * - search degrade (200): data.meta.degraded=true,
 *   data.meta.retry_after=1, data.meta.message_fa set, items
 *   empty. This is «موقتاً در دسترس نیست», NEVER «نتیجه‌ای نیست»
 *   (also for screen readers: announce message_fa).
 * - catalog degrade (503 temporarily_unavailable):
 *   error.retry_after=1 AND Retry-After: 1.
 * - search ETag: strong validator from normalized tokens+limit+
 *   scoped generations (short-q branch included); If-None-Match
 *   weak/list/* forms are honoured and answered 304 BEFORE the
 *   query/DTO work when a cache is wired.
 */
final class RestCatalogEndpoint
{
    /** @var null|callable(): array<string, mixed> registry health */
    private $healthProvider;

    /**
     * @param null|callable(): array<string, mixed> $healthProvider
     *        Migration Registry::health() (fix round 1): status
     *        !== 'ok' answers the degrade contract below.
     */
    public function __construct(
        private QueryParams $params,
        private QueryCollection $query,
        private RestDtoProvider $dtos,
        private RateLimit $rateLimit,
        private int $schemaVersion = 1,
        ?callable $healthProvider = null,
        private ?MissingRowSelfHeal $missingRowHeal = null,
    ) {
        $this->healthProvider = $healthProvider;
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
        // Route registration lives only in Api/RestBootstrap
        // (00/02 §4, ADR-031; architecture grep enforces it).
        \JaamStoreCore\Api\RestBootstrap::registerCatalog($this);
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
            ], (int) $rate['retry_after']);
        }
        $parsed = $this->params->parseRest($params);
        if (!$parsed['ok']) {
            return $this->error(400, 'validation_failed',
                $parsed['fields'], $requestId);
        }
        $query = $parsed['query'];
        if ($this->registryDegraded()) {
            // Migration registry failed/mismatched (fix round 1):
            // same degrade contract as cache degrade — search
            // 200 + meta.degraded, catalog 503 — never stale
            // index data presented as healthy. Health detail
            // (step/message) stays in the admin notice.
            error_log('jaamstore catalog registry degraded: ' . $context);
            return 'search' === $context
                ? $this->searchDegraded($query, $requestId)
                : $this->error(503, 'temporarily_unavailable', null,
                    $requestId, ['Retry-After' => '1'], 1);
        }
        try {
            return 'search' === $context
                ? $this->search($query, $requestId, $ifNoneMatch)
                : $this->catalog($query, $requestId);
        } catch (CacheDegraded) {
            // §3.4 second-level degrade, logged and counted upstream.
            error_log('jaamstore catalog cache degraded: ' . $context);
            if ('search' === $context) {
                return $this->searchDegraded($query, $requestId);
            }
            return $this->error(503, 'temporarily_unavailable', null,
                $requestId, ['Retry-After' => '1'], 1);
        }
    }

    /** Registry health wired by the integrator (fix round 1). */
    private function registryDegraded(): bool
    {
        if (null === $this->healthProvider) {
            return false;
        }
        $health = ($this->healthProvider)();
        return is_array($health)
            && 'ok' !== (string) ($health['status'] ?? 'ok');
    }

    /**
     * Search degrade body (T32 contract): 200, degraded=true,
     * retry_after=1, message_fa — never «نتیجه‌ای نیست».
     *
     * @param array<string, mixed> $query
     * @return array{status: int, headers: array<string, string>,
     *               body: array<string, mixed>}
     */
    private function searchDegraded(array $query, string $requestId): array
    {
        return $this->ok([
            'items' => [],
            'suggestions' => ['categories' => [], 'brands' => []],
            'meta' => ['total' => 0, 'limit' => $query['limit'],
                       'context' => 'search', 'degraded' => true,
                       'retry_after' => 1,
                       'message_fa' => 'جستجو موقتاً در دسترس نیست؛ کمی بعد دوباره تلاش کنید.'],
        ], $requestId, ['Cache-Control' => 'private, no-store']);
    }

    /** @param array<string, mixed> $query */
    private function search(array $query, string $requestId, ?string $ifNoneMatch): array
    {
        // q present but under 2 normalized chars: 200 empty (§5.0),
        // WITH ETag + public cache like every search answer.
        if ([] === $query['tokens']) {
            $etag = '"' . hash('sha256',
                'search-empty|' . (int) $query['limit']) . '"';
            $headers = [
                'Cache-Control' => 'public, s-maxage=60',
                'ETag' => $etag,
            ];
            if (self::etagMatches($ifNoneMatch, $etag)) {
                return ['status' => 304, 'headers' => $headers, 'body' => []];
            }
            $data = [
                'items' => [],
                'suggestions' => ['categories' => [], 'brands' => []],
                'meta' => ['total' => 0, 'limit' => $query['limit'],
                           'context' => 'search'],
            ];
            return $this->ok($data, $requestId, $headers);
        }
        // Early revalidation: validator from normalized tokens +
        // limit + scoped generations, checked BEFORE the query
        // and DTO work (fix round 1).
        $typedQuery = CatalogQuery::fromArray($query);
        $validator = $this->query->searchValidatorTyped($typedQuery);
        // T31 (fix round 2 integration): with missing-row heal
        // wired, the early 304 is skipped — a missing-row
        // product changes neither generations nor validator, so
        // revalidating before the merge would keep it invisible
        // and never schedule its index. The content-hash ETag
        // below still answers 304 after the merged query.
        if (null === $this->missingRowHeal && null !== $validator
            && self::etagMatches($ifNoneMatch, $validator)) {
            return ['status' => 304, 'headers' => [
                'Cache-Control' => 'public, s-maxage=60',
                'ETag' => $validator,
            ], 'body' => []];
        }
        // Typed boundary (fix round 2, A5): CatalogQuery ->
        // SearchResult -> DTO objects; arrays only at egress.
        $result = $this->query->searchTyped($typedQuery);
        if (null !== $this->missingRowHeal) {
            $result = SearchResult::fromArray($this->missingRowHeal
                ->merge($result->toArray(), $query, 'search'));
        }
        if ($this->dtos instanceof TypedRestDtoProvider) {
            $summaries = [];
            foreach ($this->dtos->summariesTyped($result->ids)
                     as $id => $dto) {
                $summaries[$id] = $dto->toArray();
            }
            $categories = array_map(
                static fn (DtoCategory $c): array => $c->toArray(),
                $this->dtos->categorySuggestionsTyped(
                    $result->categoryMatches));
            $brands = array_map(
                static fn (DtoBrand $b): array => $b->toArray(),
                $this->dtos->brandSuggestionsTyped(
                    $result->brandMatches));
        } else {
            $summaries = $this->dtos->summaries($result->ids);
            $categories = $this->dtos->categorySuggestions(
                $result->categoryMatches);
            $brands = $this->dtos->brandSuggestions(
                $result->brandMatches);
        }
        $items = [];
        foreach ($result->ids as $id) {
            if (isset($summaries[$id])) {
                $items[] = self::guardPrice($summaries[$id]);
            }
        }
        $data = [
            'items' => $items,
            'suggestions' => [
                'categories' => $categories,
                'brands' => $brands,
            ],
            'meta' => ['total' => $result->total,
                       'limit' => $query['limit'], 'context' => 'search'],
        ];
        $etag = null === $this->missingRowHeal && null !== $validator
            ? $validator
            : '"' . hash('sha256', (string) json_encode($data)) . '"';
        $headers = [
            'Cache-Control' => 'public, s-maxage=60',
            'ETag' => $etag,
        ];
        if (self::etagMatches($ifNoneMatch, $etag)) {
            return ['status' => 304, 'headers' => $headers, 'body' => []];
        }
        return $this->ok($data, $requestId, $headers);
    }

    /**
     * If-None-Match matching: exact, weak (W/"..."), comma list
     * and `*` forms (RFC 9110 weak comparison for GET).
     */
    public static function etagMatches(?string $ifNoneMatch, string $etag): bool
    {
        if (null === $ifNoneMatch || '' === trim($ifNoneMatch)) {
            return false;
        }
        foreach (explode(',', $ifNoneMatch) as $candidate) {
            $candidate = trim($candidate);
            if ('*' === $candidate) {
                return true;
            }
            if (str_starts_with($candidate, 'W/')) {
                $candidate = trim(substr($candidate, 2));
            }
            if ($candidate === $etag) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string, mixed> $query */
    private function catalog(array $query, string $requestId): array
    {
        // Typed boundary (fix round 2, A5).
        $typedQuery = CatalogQuery::fromArray($query);
        $result = $this->query->catalogTyped($typedQuery);
        if (null !== $this->missingRowHeal) {
            $result = CollectionResult::fromArray($this->missingRowHeal
                ->merge($result->toArray(), $query, 'catalog'));
        }
        if ($this->dtos instanceof TypedRestDtoProvider) {
            $cards = [];
            foreach ($this->dtos->cardsTyped($result->ids)
                     as $id => $dto) {
                $cards[$id] = $dto->toArray();
            }
        } else {
            $cards = $this->dtos->cards($result->ids);
        }
        $items = [];
        $missing = $result->missing;
        foreach ($result->ids as $id) {
            if (isset($cards[$id])) {
                $items[] = self::guardPrice($cards[$id]);
            } elseif (null !== $query['ids']) {
                $missing[] = $id;
            }
        }
        $data = [
            'items' => $items,
            'facets' => $result->facets,
            'chips' => $result->chips,
            'missing' => array_values(array_unique($missing)),
            'meta' => [
                'total' => $result->total,
                'page' => $result->page,
                'per_page' => $result->perPage,
                'total_pages' => $result->totalPages,
                'context' => 'catalog',
                'sort' => $result->sort,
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
        array $headers = [],
        ?int $retryAfter = null
    ): array {
        $messages = [
            'validation_failed' => 'بعضی اطلاعات درست وارد نشده است؛ موارد مشخص‌شده را بررسی و دوباره تلاش کنید.',
            'rate_limited' => 'درخواست‌ها بیش از حد شده است؛ کمی صبر کنید و دوباره تلاش کنید.',
            'temporarily_unavailable' => 'فروشگاه موقتاً در دسترس نیست؛ کمی بعد دوباره تلاش کنید.',
        ];
        $message = $messages[$code] ?? $messages['validation_failed'];
        if (null !== $retryAfter && 'rate_limited' === $code) {
            $message = 'درخواست‌ها بیش از حد شده است؛ '
                . Normalizer::fa($retryAfter)
                . ' ثانیه صبر کنید و دوباره تلاش کنید.';
        }
        $error = [
            'code' => $code,
            'message_fa' => $message,
            'request_id' => $requestId,
        ];
        if (null !== $retryAfter) {
            // Body carries retry_after too: a consumer reading
            // only the body can still say how long to wait.
            $error['retry_after'] = $retryAfter;
        }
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
