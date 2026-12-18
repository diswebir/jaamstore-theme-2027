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
    /**
     * Raw list caps (fix round 2, audit R8): checked BEFORE
     * explode/regex, so a huge duplicated list (JSON body on
     * GET) is a clean 400, not unbounded per-piece work. Legit
     * max is 20 values x 64 chars + commas = 1299 chars.
     */
    public const MAX_RAW_LIST_CHARS = 2048;
    public const MAX_RAW_LIST_PIECES = 64;

    private const CATALOG_PARAMS = [
        'context', 'q', 'category', 'brand', 'attr_storage', 'attr_ram',
        'attr_color', 'min_price', 'max_price', 'in_stock', 'inquiry',
        'orderby', 'page', 'per_page', 'ids',
    ];
    private const SEARCH_PARAMS = ['context', 'q', 'limit'];

    /** @var null|array{0:array<string,list<string>>,1:array<string,int>} */
    private ?array $resolvedRegistry = null;

    /**
     * @param array<string, list<string>> $extraAttrs registered slug => term values
     * @param array<string, int> $categorySlugs known category slug => term id
     * @param null|callable():array{0:array<string,list<string>>,1:array<string,int>} $registryResolver
     *        lazy live registry (fix round 2, audit wp-woo 1):
     *        when given, the term registries are built only on
     *        first actual need (a category or extra-attr
     *        parameter), never at endpoint construction /
     *        rest_api_init for unrelated REST routes.
     */
    public function __construct(
        private array $extraAttrs = [],
        private array $categorySlugs = [],
        private mixed $registryResolver = null,
    ) {
    }

    /** @return array<string, list<string>> */
    private function extraAttrs(): array
    {
        $this->resolveRegistry();
        return $this->extraAttrs;
    }

    /** @return array<string, int> */
    private function categorySlugs(): array
    {
        $this->resolveRegistry();
        return $this->categorySlugs;
    }

    private function resolveRegistry(): void
    {
        if (null !== $this->resolvedRegistry
            || !is_callable($this->registryResolver)) {
            return;
        }
        $resolved = ($this->registryResolver)();
        $this->extraAttrs = (array) ($resolved[0] ?? []);
        $this->categorySlugs = (array) ($resolved[1] ?? []);
        $this->resolvedRegistry = [$this->extraAttrs, $this->categorySlugs];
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
            $categorySlugs = $this->categorySlugs();
            if (isset($categorySlugs[$slug])) {
                $filters['category_slug'] = $slug;
                $filters['category_id'] = $categorySlugs[$slug];
            } elseif ($strict) {
                $bad('category', 'دسته‌بندی شناخته‌شده نیست.');
            }
        }
        if (isset($params['brand'])) {
            $brands = $this->slugList($params['brand']);
            if (null === $brands) {
                if ($strict) {
                    $bad('brand', 'فهرست برندها بیش از حد طولانی است.');
                    $brands = [];
                } else {
                    $brands = $this->slugList(
                        self::truncateList($params['brand'])) ?? [];
                }
            }
            if (count($brands) > self::MAX_BRANDS && $strict) {
                $bad('brand', 'تعداد برندهای انتخابی بیش از حد است.');
            }
            $filters['brand'] = array_slice($brands, 0, self::MAX_BRANDS);
        }
        foreach (['storage', 'ram'] as $key) {
            if (isset($params['attr_' . $key])) {
                $values = $this->intList($params['attr_' . $key]);
                if (null === $values && !$strict) {
                    $values = $this->intList(
                        self::truncateList($params['attr_' . $key]));
                }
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
            if (null === $colors) {
                if ($strict) {
                    $bad('attr_color', 'فهرست رنگ‌ها بیش از حد طولانی است.');
                    $colors = [];
                } else {
                    $colors = $this->slugList(
                        self::truncateList($params['attr_color'])) ?? [];
                }
            }
            if (count($colors) > self::MAX_FILTER_VALUES && $strict) {
                $bad('attr_color', 'تعداد مقدارهای انتخابی بیش از حد است.');
            }
            $filters['color'] = array_slice(
                $colors, 0, self::MAX_FILTER_VALUES);
        }
        $extraAttrs = [];
        foreach (array_keys($params) as $paramKey) {
            if (str_starts_with((string) $paramKey, 'attr_')
                && !in_array($paramKey,
                    ['attr_storage', 'attr_ram', 'attr_color'], true)) {
                $extraAttrs = $this->extraAttrs();
                break;
            }
        }
        foreach ($extraAttrs as $slug => $terms) {
            $key = 'attr_' . $slug;
            if (!isset($params[$key])) {
                continue;
            }
            $values = $this->slugList($params[$key]);
            if (null === $values) {
                if ($strict) {
                    $bad($key, 'فهرست مقدارها بیش از حد طولانی است.');
                    $values = [];
                } else {
                    $values = $this->slugList(
                        self::truncateList($params[$key])) ?? [];
                }
            }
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
            if ((is_string($params['ids']) || is_int($params['ids']))
                && strlen((string) $params['ids'])
                    <= self::MAX_RAW_LIST_CHARS) {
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

    /**
     * Bounded prefix of an oversize list for the lenient page
     * URL (R8): at most MAX_RAW_LIST_CHARS chars cut at a comma
     * boundary, so work stays capped and the first values keep
     * the old slice behaviour. Strict REST never truncates.
     */
    private static function truncateList(mixed $value): string
    {
        $text = substr((string) $value, 0, self::MAX_RAW_LIST_CHARS);
        $cut = strrpos($text, ',');
        $text = false === $cut ? $text : substr($text, 0, $cut);
        return implode(',', array_slice(
            explode(',', $text), 0, self::MAX_RAW_LIST_PIECES));
    }

    private function isExtraAttrParam(string $key): bool
    {
        return str_starts_with($key, 'attr_')
            && isset($this->extraAttrs()[substr($key, 5)]);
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

    /** @return null|list<string> sorted unique slugs; null = raw cap */
    private function slugList(mixed $value): ?array
    {
        if (!is_string($value) && !is_int($value)) {
            return [];
        }
        if (strlen((string) $value) > self::MAX_RAW_LIST_CHARS) {
            return null;
        }
        $pieces = explode(',', (string) $value);
        if (count($pieces) > self::MAX_RAW_LIST_PIECES) {
            return null;
        }
        $out = [];
        foreach ($pieces as $piece) {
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
        if (strlen((string) $value) > self::MAX_RAW_LIST_CHARS) {
            return null;
        }
        $pieces = explode(',', (string) $value);
        if (count($pieces) > self::MAX_RAW_LIST_PIECES) {
            return null;
        }
        $out = [];
        foreach ($pieces as $piece) {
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
