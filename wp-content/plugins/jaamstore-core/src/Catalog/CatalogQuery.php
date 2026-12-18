<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/CatalogFilters.php';

/**
 * Typed catalog query (fix round 2, architect A5): the
 * normalized QueryParams output phases 4/5 consume, instead
 * of the magic query array. fromArray()/toArray() round-trip
 * the legacy shape losslessly (unknown keys preserved in
 * $extra, e.g. page-URL `view`).
 */
final class CatalogQuery
{
    /**
     * @param list<string> $tokens canonical search tokens
     * @param list<int>|null $ids compare ids, request order
     * @param array<string,mixed> $extra unknown keys, preserved
     */
    public function __construct(
        public readonly string $context = 'catalog',
        public readonly ?string $q = null,
        public readonly array $tokens = [],
        public readonly int $limit = 5,
        public readonly int $page = 1,
        public readonly int $perPage = 24,
        public readonly ?string $orderby = null,
        public readonly ?array $ids = null,
        public readonly CatalogFilters $filters = new CatalogFilters(),
        public readonly array $extra = [],
    ) {
    }

    /** @param array<string,mixed> $query QueryParams output */
    public static function fromArray(array $query): self
    {
        $known = ['context', 'q', 'tokens', 'limit', 'page',
            'per_page', 'orderby', 'ids', 'filters'];
        return new self(
            context: (string) ($query['context'] ?? 'catalog'),
            q: isset($query['q']) && is_string($query['q'])
                ? $query['q'] : null,
            tokens: array_values(array_map(
                'strval', (array) ($query['tokens'] ?? []))),
            limit: (int) ($query['limit'] ?? 5),
            page: (int) ($query['page'] ?? 1),
            perPage: (int) ($query['per_page'] ?? 24),
            orderby: isset($query['orderby'])
                && is_string($query['orderby'])
                ? $query['orderby'] : null,
            ids: isset($query['ids']) && is_array($query['ids'])
                ? array_values(array_map('intval', $query['ids']))
                : null,
            filters: CatalogFilters::fromArray(
                (array) ($query['filters'] ?? [])),
            extra: array_diff_key($query, array_flip($known)),
        );
    }

    /** @return array<string,mixed> QueryParams query shape */
    public function toArray(): array
    {
        if ('search' === $this->context) {
            $query = [
                'context' => $this->context,
                'q' => $this->q,
                'tokens' => $this->tokens,
                'limit' => $this->limit,
                'filters' => $this->filters->toArray(),
            ];
        } else {
            $query = [
                'context' => $this->context,
                'q' => $this->q,
                'tokens' => $this->tokens,
                'page' => $this->page,
                'per_page' => $this->perPage,
                'orderby' => $this->orderby,
                'ids' => $this->ids,
                'filters' => $this->filters->toArray(),
            ];
        }
        return array_merge($query, $this->extra);
    }
}
