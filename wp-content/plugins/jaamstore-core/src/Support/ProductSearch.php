<?php
declare(strict_types=1);

namespace JaamStoreCore\Support;

/**
 * Product/category picker search contract (JS-P2-T12; phase-2 fix
 * round 1, SEO/perf audit §7). Pure query-shape logic in core so the
 * theme Panel only transports: every lookup asks WordPress for ids
 * (or id=>name for terms) instead of full post objects with primed
 * meta/term caches, titles are fetched once for the final capped id
 * list with meta/term cache priming off, and queries shorter than
 * MIN_LENGTH characters never reach the database (a one-letter
 * type-ahead used to cost the same up-to-four queries as a real
 * search). The phase-3 search index replaces the LIKE scans behind
 * this same contract.
 */
final class ProductSearch
{
    /** Minimum query length in characters (not bytes). */
    public const MIN_LENGTH = 2;

    /** Hard result cap for the picker. */
    public const LIMIT = 20;

    /**
     * Maximum query length in characters (fix round 2, seo-perf
     * §7): longer input is truncated before any LIKE scan, so a
     * pasted essay costs the same as a normal type-ahead query.
     */
    public const MAX_LENGTH = 64;

    /** Transient TTL for a cached picker result (seconds). */
    public const CACHE_TTL = 60;

    /**
     * Search variants for a raw query: as typed, plus the
     * Persian-normalised form when it differs. Empty list when the
     * trimmed query is shorter than MIN_LENGTH characters.
     *
     * @return list<string>
     */
    public static function variants(string $query): array
    {
        $query = self::capLength(trim($query));
        if (self::charLength($query) < self::MIN_LENGTH) {
            return [];
        }
        return array_values(array_unique([$query, self::normalizeFa($query)]));
    }

    /** Truncate to MAX_LENGTH characters (never bytes). */
    public static function capLength(string $query): string
    {
        if (self::charLength($query) <= self::MAX_LENGTH) {
            return $query;
        }
        return function_exists('mb_substr')
            ? mb_substr($query, 0, self::MAX_LENGTH, 'UTF-8')
            : (string) preg_replace('/^(.{' . self::MAX_LENGTH . '}).*$/us', '$1', $query);
    }

    /**
     * Cache key for one picker lookup: type + normalised capped
     * query, hashed so Persian text never lands in an option name.
     * The theme transports this to a transient (CACHE_TTL); titles
     * can be at most that stale in the picker.
     */
    public static function cacheKey(string $type, string $query): string
    {
        $normalised = self::normalizeFa(self::capLength(trim($query)));
        return 'jaam_search_' . md5($type . '|' . $normalised);
    }

    /** Persian/Arabic query normalisation (mirrors admin-panel.js). */
    public static function normalizeFa(string $text): string
    {
        $text = strtr($text, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ة' => 'ه']);
        $text = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $text);
        $text = str_replace("\u{200C}", ' ', $text);
        $text = strtr($text, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Character count that never counts UTF-8 bytes as characters. */
    public static function charLength(string $text): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($text, 'UTF-8');
        }
        $count = preg_match_all('/./us', $text);
        return false === $count ? strlen($text) : $count;
    }

    /**
     * Title search args: ids only, no found-rows count, no cache
     * priming for objects we never read.
     *
     * @return array<string,mixed>
     */
    public static function titleQueryArgs(string $variant): array
    {
        return [
            'post_type' => 'product',
            'post_status' => 'publish',
            's' => $variant,
            'posts_per_page' => self::LIMIT,
            'no_found_rows' => true,
            'fields' => 'ids',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ];
    }

    /**
     * SKU search args (Latin codes are how sellers search): ids only.
     * The leading-wildcard LIKE on postmeta stays until the phase-3
     * index; it now returns ids instead of primed post objects.
     *
     * @return array<string,mixed>
     */
    public static function skuQueryArgs(string $variant): array
    {
        return [
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => self::LIMIT,
            'no_found_rows' => true,
            'fields' => 'ids',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'meta_query' => [[
                'key' => '_sku', 'value' => $variant, 'compare' => 'LIKE',
            ]],
        ];
    }

    /**
     * Variation SKU search args (JS-P2-T12 closure): a variable
     * product's SKU lives on its product_variation posts, so the
     * product-only SKU query above never finds it. fields=
     * id=>parent returns variation id => parent product id with
     * no post objects; the picker shows the parent (the title
     * fetch then drops unpublished parents). Published
     * variations only, same cache-priming contract as above.
     *
     * @return array<string,mixed>
     */
    public static function variationSkuQueryArgs(string $variant): array
    {
        return [
            'post_type' => 'product_variation',
            'post_status' => 'publish',
            'posts_per_page' => self::LIMIT,
            'no_found_rows' => true,
            'fields' => 'id=>parent',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'meta_query' => [[
                'key' => '_sku', 'value' => $variant, 'compare' => 'LIKE',
            ]],
        ];
    }

    /**
     * Parent product ids from an id=>parent variation result:
     * positive, unique, first-seen order (mergeIds caps later).
     *
     * @param array<int|string,int|string> $idToParent
     * @return list<int>
     */
    public static function parentIds(array $idToParent): array
    {
        $parents = [];
        foreach ($idToParent as $parentId) {
            $parentId = (int) $parentId;
            if ($parentId > 0 && !in_array($parentId, $parents, true)) {
                $parents[] = $parentId;
            }
        }
        return $parents;
    }

    /**
     * Category search args: id=>name map straight from the term
     * query, no term objects.
     *
     * @return array<string,mixed>
     */
    public static function categoryQueryArgs(
        string $variant,
        string $taxonomy = 'product_cat'
    ): array {
        return [
            // Allowlist: product categories vs magazine (article)
            // categories — never an arbitrary taxonomy (fix round 2).
            'taxonomy' => 'category' === $taxonomy ? 'category' : 'product_cat',
            'hide_empty' => false,
            'search' => $variant,
            'number' => self::LIMIT,
            'fields' => 'id=>name',
        ];
    }

    /**
     * One title fetch for the final capped id list, meta/term cache
     * priming off (only ID + post_title are read).
     *
     * @param list<int> $ids
     * @return array<string,mixed>
     */
    public static function titleFetchArgs(array $ids): array
    {
        return [
            'post_type' => 'product',
            'post_status' => 'publish',
            'post__in' => array_values($ids),
            'posts_per_page' => self::LIMIT,
            'no_found_rows' => true,
            'ignore_sticky_posts' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ];
    }

    /**
     * Merge id lists preserving first-seen order, unique, capped.
     *
     * @param list<list<int|string>> $lists
     * @return list<int>
     */
    public static function mergeIds(array $lists): array
    {
        $seen = [];
        foreach ($lists as $list) {
            foreach ($list as $id) {
                $id = (int) $id;
                if ($id > 0 && !isset($seen[$id])) {
                    $seen[$id] = true;
                    if (count($seen) >= self::LIMIT) {
                        return array_keys($seen);
                    }
                }
            }
        }
        return array_keys($seen);
    }
}
