<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Parameter validation for the catalog query (phase 3 step 2 §3.3
 * page URL + §3.6 / governing 00/04 §5.0 REST). Two surfaces, never
 * mixed: page URL search is `s` only, REST search is `q` only.
 *
 * REST is strict: unknown or mode-inappropriate parameters, an
 * unregistered attr_{slug}, a term outside the registered
 * attribute, per_page outside 24|60, limit outside 1..12 — all
 * 400 validation_failed with fields, nothing silently ignored,
 * nothing clamped. Page URL is lenient: invalid values are dropped
 * (and leave the canonical), never 400/500.
 *
 * The tab-5 extra-attribute registry and the category slug map are
 * injected (builder A / integrator own their sources); this class
 * invents no slug, brand or category.
 */
final class QueryParams
{
    public const ORDERBY = ['popularity', 'date', 'price', 'price-desc'];
    public const PER_PAGE = [24, 60];
    public const MAX_BRANDS = 10;
    public const MAX_IDS = 4;
    /** Page cap (fix round 1): beyond = 400 REST / dropped on page URL. */
    public const MAX_PAGE = 1000;
    /** Per-filter value-list cap (fix round 1): bounds IN (...) size. */
    public const MAX_FILTER_VALUES = 20;

    private const CATALOG_PARAMS = [
        'context', 'q', 'category', 'brand', 'attr_storage', 'attr_ram',
        'attr_color', 'min_price', 'max_price', 'in_stock', 'inquiry',
        'orderby', 'page', 'per_page', 'ids',
    ];
    private const SEARCH_PARAMS = ['context', 'q', 'limit'];

    /**
     * @param array<string, list<string>> $extraAttrs registered slug => term values
     * @param array<string, int> $categorySlugs known category slug => term id
     */
    public function __construct(
        private array $extraAttrs = [],
        private array $categorySlugs = [],
    ) {
    }

    /**
     * Strict REST validation (00/04 §5.0).
     *
     * @param array<string, mixed> $params raw request parameters
     * @return array{ok: bool, fields: array<string, string>, query: array<string, mixed>}
     */
    public function parseRest(array $params): array
    {
        $fields = [];
        $context = $params['context'] ?? null;
        if (!is_string($context) || !in_array($context, ['search', 'catalog'], true)) {
            return $this->fail(['context' => 'حالت درخواست مشخص نیست.']);
        }
        $allowed = 'search' === $context
            ? self::SEARCH_PARAMS : self::CATALOG_PARAMS;
        foreach (array_keys($params) as $key) {
            if (in_array($key, $allowed, true)) {
                continue;
            }
            if ('catalog' === $context && $this->isExtraAttrParam((string) $key)) {
                continue;
            }
            // Covers s/view in REST, per_page in search, limit in
            // catalog, category in search, unregistered attr_*.
            $fields[(string) $key] = 'این پارامتر در این حالت پذیرفته نیست.';
        }
        if ([] !== $fields) {
            return $this->fail($fields);
        }
        return 'search' === $context
            ? $this->parseSearch($params)
            : $this->parseCatalog($params, true);
    }

    /**
     * Lenient page-URL parsing (§3.3): invalid values dropped.
     * Category comes from the archive path, passed by the caller.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed> normalized query (context=catalog)
     */
    public function parsePage(array $params, ?string $categorySlug = null): array
    {
        $mapped = ['context' => 'catalog'];
        if (isset($params['s']) && is_string($params['s'])) {
            $mapped['q'] = $params['s'];
        }
        foreach (self::CATALOG_PARAMS as $key) {
            if (isset($params[$key]) && 'context' !== $key && 'q' !== $key) {
                $mapped[$key] = $params[$key];
            }
        }
        foreach (array_keys($params) as $key) {
            if ($this->isExtraAttrParam((string) $key)) {
                $mapped[$key] = $params[$key];
            }
        }
        if (null !== $categorySlug) {
            $mapped['category'] = $categorySlug;
        }
        $result = $this->parseCatalog($mapped, false);
        $query = $result['query'];
        $query['view'] = 'list' === ($params['view'] ?? null) ? 'list' : 'grid';
        return $query;
    }

    /** @param array<string, mixed> $params */
    private function parseSearch(array $params): array
    {
        $fields = [];
        if (!isset($params['q']) || !is_string($params['q'])) {
            $fields['q'] = 'عبارت جستجو لازم است.';
        }
        $limit = 5;
        if (isset($params['limit'])) {
            $limit = $this->intValue($params['limit']);
            if (null === $limit || $limit < 1 || $limit > 12) {
                $fields['limit'] = 'تعداد پیشنهاد باید بین ۱ تا ۱۲ باشد.';
            }
        }
        if ([] !== $fields) {
            return $this->fail($fields);
        }
        $q = (string) $params['q'];
        if (mb_strlen(trim($q)) > Normalizer::MAX_QUERY_CHARS) {
            return $this->fail(['q' => 'عبارت جستجو بیش از حد طولانی است.']);
        }
        return $this->ok([
            'context' => 'search',
            'q' => $q,
            'tokens' => Normalizer::queryTokens($q),
            'limit' => $limit,
            'filters' => self::emptyFilters(),
        ]);
    }

    /** @param array<string, mixed> $params */
    private function parseCatalog(array $params, bool $strict): array
    {
        $fields = [];
        $filters = self::emptyFilters();
        $query = [
            'context' => 'catalog', 'q' => null, 'tokens' => [],
            'page' => 1, 'per_page' => 24, 'orderby' => null,
            'ids' => null, 'filters' => $filters,
        ];
        $bad = static function (string $key, string $message) use (&$fields): void {
            $fields[$key] = $message;
        };

        if (isset($params['q']) && is_string($params['q'])
            && '' !== trim($params['q'])) {
            if ($strict
                && mb_strlen(trim($params['q'])) > Normalizer::MAX_QUERY_CHARS) {
                $bad('q', 'عبارت جستجو بیش از حد طولانی است.');
            } else {
                $query['q'] = $params['q'];
                $query['tokens'] = Normalizer::queryTokens($params['q']);
                // q under 2 normalized chars = no search (§5.0).
                if (mb_strlen(implode('', $query['tokens'])) < 2) {
                    $query['q'] = null;
                    $query['tokens'] = [];
                }
            }
        } elseif (isset($params['q']) && !is_string($params['q']) && $strict) {
            $bad('q', 'عبارت جستجو معتبر نیست.');
        }

        if (isset($params['category'])) {
            $slug = is_string($params['category'])
                ? mb_strtolower(trim(urldecode($params['category']))) : '';
            if (isset($this->categorySlugs[$slug])) {
                $filters['category_slug'] = $slug;
                $filters['category_id'] = $this->categorySlugs[$slug];
            } elseif ($strict) {
                $bad('category', 'دسته‌بندی شناخته‌شده نیست.');
            }
        }
        if (isset($params['brand'])) {
            $brands = $this->slugList($params['brand']);
            if (count($brands) > self::MAX_BRANDS && $strict) {
                $bad('brand', 'تعداد برندهای انتخابی بیش از حد است.');
            }
            $filters['brand'] = array_slice($brands, 0, self::MAX_BRANDS);
        }
        foreach (['storage', 'ram'] as $key) {
            if (isset($params['attr_' . $key])) {
                $values = $this->intList($params['attr_' . $key]);
                if (null === $values && $strict) {
                    $bad('attr_' . $key, 'مقدار ظرفیت باید عدد صحیح مگابایت باشد.');
                }
                if (null !== $values
                    && count($values) > self::MAX_FILTER_VALUES && $strict) {
                    $bad('attr_' . $key, 'تعداد مقدارهای انتخابی بیش از حد است.');
                }
                $filters[$key] = array_slice(
                    $values ?? [], 0, self::MAX_FILTER_VALUES);
            }
        }
        if (isset($params['attr_color'])) {
            $colors = $this->slugList($params['attr_color']);
            if (count($colors) > self::MAX_FILTER_VALUES && $strict) {
                $bad('attr_color', 'تعداد مقدارهای انتخابی بیش از حد است.');
            }
            $filters['color'] = array_slice(
                $colors, 0, self::MAX_FILTER_VALUES);
        }
        foreach ($this->extraAttrs as $slug => $terms) {
            $key = 'attr_' . $slug;
            if (!isset($params[$key])) {
                continue;
            }
            $values = $this->slugList($params[$key]);
            if (count($values) > self::MAX_FILTER_VALUES && $strict) {
                $bad($key, 'تعداد مقدارهای انتخابی بیش از حد است.');
            }
            $values = array_slice($values, 0, self::MAX_FILTER_VALUES);
            $unknown = array_diff($values, $terms);
            if ([] !== $unknown && $strict) {
                $bad($key, 'مقدار انتخابی برای این ویژگی معتبر نیست.');
            }
            $filters['attrs'][$slug] = $strict
                ? $values : array_values(array_intersect($values, $terms));
        }
        foreach (['min_price', 'max_price'] as $key) {
            if (isset($params[$key])) {
                $value = $this->intValue($params[$key]);
                if (null === $value || $value < 0) {
                    if ($strict) {
                        $bad($key, 'قیمت باید عدد صحیح نامنفی تومان باشد.');
                    }
                } else {
                    $filters[$key] = $value;
                }
            }
        }
        if (null !== $filters['min_price'] && null !== $filters['max_price']
            && $filters['min_price'] > $filters['max_price']) {
            if ($strict) {
                $bad('min_price', 'کمینه قیمت از بیشینه بزرگ‌تر است.');
            } else {
                $filters['min_price'] = $filters['max_price'] = null;
            }
        }
        foreach (['in_stock', 'inquiry'] as $key) {
            if (isset($params[$key])) {
                if ('1' === (string) $params[$key]) {
                    $filters[$key] = true;
                } elseif ($strict) {
                    $bad($key, 'این فیلتر فقط مقدار ۱ می‌گیرد.');
                }
            }
        }
        if ($filters['inquiry']
            && (null !== $filters['min_price'] || null !== $filters['max_price'])) {
            if ($strict) {
                $bad('inquiry', 'فیلتر استعلامی با بازه قیمت ترکیب نمی‌شود.');
            } else {
                $filters['min_price'] = $filters['max_price'] = null;
            }
        }
        if (isset($params['orderby'])) {
            if (in_array($params['orderby'], self::ORDERBY, true)) {
                $query['orderby'] = $params['orderby'];
            } elseif ($strict) {
                $bad('orderby', 'ترتیب مرتب‌سازی معتبر نیست.');
            }
        }
        if (isset($params['page'])) {
            $page = $this->intValue($params['page']);
            if (null === $page || $page < 1 || $page > self::MAX_PAGE) {
                if ($strict) {
                    $bad('page', 'شماره صفحه معتبر نیست.');
                }
            } else {
                $query['page'] = $page;
            }
        }
        if (isset($params['per_page'])) {
            $perPage = $this->intValue($params['per_page']);
            if (null === $perPage || !in_array($perPage, self::PER_PAGE, true)) {
                if ($strict) {
                    $bad('per_page', 'تعداد در صفحه فقط ۲۴ یا ۶۰ است.');
                }
            } else {
                $query['per_page'] = $perPage;
            }
        }
        if (isset($params['ids'])) {
            // ids keep request order (§5.0); intList would sort them.
            $ids = null;
            if (is_string($params['ids']) || is_int($params['ids'])) {
                $ids = [];
                foreach (explode(',', (string) $params['ids']) as $piece) {
                    $piece = trim($piece);
                    if (!preg_match('/^\d+$/', $piece)
                        || strlen(ltrim($piece, '0')) > 18) {
                        $ids = null;
                        break;
                    }
                    $ids[] = (int) $piece;
                }
            }
            if (null === $ids || [] === $ids || count($ids) > self::MAX_IDS
                || min($ids) < 1) {
                if ($strict) {
                    $bad('ids', 'فهرست شناسه‌ها باید ۱ تا ۴ شناسه معتبر باشد.');
                }
            } else {
                $query['ids'] = array_values(array_unique($ids));
                $combined = null !== $query['q']
                    || isset($params['orderby']) || isset($params['page'])
                    || isset($params['per_page'])
                    || self::hasFilters($filters);
                if ($combined && $strict) {
                    $bad('ids', 'فهرست شناسه با فیلتر یا جستجو ترکیب نمی‌شود.');
                }
            }
        }
        $query['filters'] = $filters;
        return [] === $fields ? $this->ok($query) : $this->fail($fields);
    }

    private function isExtraAttrParam(string $key): bool
    {
        return str_starts_with($key, 'attr_')
            && isset($this->extraAttrs[substr($key, 5)]);
    }

    /** @return array<string, mixed> */
    public static function emptyFilters(): array
    {
        return [
            'brand' => [], 'category_slug' => null, 'category_id' => null,
            'storage' => [], 'ram' => [], 'color' => [], 'attrs' => [],
            'min_price' => null, 'max_price' => null,
            'in_stock' => false, 'inquiry' => false,
        ];
    }

    /** @param array<string, mixed> $filters */
    public static function hasFilters(array $filters): bool
    {
        return [] !== $filters['brand'] || null !== $filters['category_id']
            || [] !== $filters['storage'] || [] !== $filters['ram']
            || [] !== $filters['color'] || [] !== $filters['attrs']
            || null !== $filters['min_price'] || null !== $filters['max_price']
            || $filters['in_stock'] || $filters['inquiry'];
    }

    /** @return list<string> sorted unique slugs */
    private function slugList(mixed $value): array
    {
        if (!is_string($value) && !is_int($value)) {
            return [];
        }
        $out = [];
        foreach (explode(',', (string) $value) as $piece) {
            $piece = mb_strtolower(trim(urldecode($piece)));
            if ('' !== $piece && mb_strlen($piece) <= 64
                && preg_match('/^[\p{L}\p{N}][\p{L}\p{N}\-_]*$/u', $piece)) {
                $out[$piece] = true;
            }
        }
        $out = array_keys($out);
        sort($out, SORT_STRING);
        return $out;
    }

    /** @return list<int>|null null when any piece is not an integer */
    private function intList(mixed $value): ?array
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $out = [];
        foreach (explode(',', (string) $value) as $piece) {
            $piece = trim($piece);
            if (!preg_match('/^\d+$/', $piece)
                || strlen(ltrim($piece, '0')) > 18) {
                return null;
            }
            $out[(int) $piece] = true;
        }
        $out = array_keys($out);
        sort($out, SORT_NUMERIC);
        return $out;
    }

    private function intValue(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (!is_string($value) || !preg_match('/^-?\d+$/', trim($value))) {
            return null;
        }
        $digits = ltrim(ltrim(trim($value), '-'), '0');
        // Overflow guard (fix round 1): a 23-digit page/price must
        // be a clean 400, never a float offset / TypeError 500.
        return strlen($digits) > 18 ? null : (int) trim($value);
    }

    /** @param array<string, mixed> $query */
    private function ok(array $query): array
    {
        return ['ok' => true, 'fields' => [], 'query' => $query];
    }

    /** @param array<string, string> $fields */
    private function fail(array $fields): array
    {
        return ['ok' => false, 'fields' => $fields, 'query' => []];
    }
}
