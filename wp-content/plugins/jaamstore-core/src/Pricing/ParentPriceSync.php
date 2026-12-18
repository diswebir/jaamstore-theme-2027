<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Exact validated parent _price rows for grouped/
 * variable products (GW21 split of RestDispatchGuard:
 * the synced-row proof/write seam shared by the
 * type-clear/heal queue, the post-save review and the
 * grouped-child reverse lookup). Bodies are verbatim
 * pre-split code; the formerly private helpers are
 * public only as this internal seam's API. ADR-027
 * growth-capped (scripts/growth-cap-baseline.json).
 */
final class ParentPriceSync
{
    /**
     * Stand / resync / purge / heal the parent _price
     * rows against the exact validated synced rows:
     * exact rows stand; non-empty validated rows always
     * resync exact (all-stale, single-child repriced and
     * poison alike — r15, has-current gate dropped);
     * empty validated rows purge stored rows and leave
     * empty stored rows empty (no invented price). Empty
     * stored rows beside non-empty validated rows heal
     * (r16 merchant §4: draft child purged the parent,
     * child published, routine save must restore the
     * exact filter/REST rows; the child scan is the
     * chunk-primed validated read, queued only on a
     * grouped/variable save — see syncNeeded). A
     * non-canonical persisted _children is rewritten
     * canonical first (normalizePersistedChildren).
     * Returns true when the price rows changed.
     */
    public static function apply(
        int $id, ?string $type
    ): bool {
        if (!function_exists('get_post_meta')
            || !function_exists('delete_post_meta')) {
            return false;
        }
        $rows = self::storedRows($id);
        $product = function_exists('wc_get_product')
            ? wc_get_product($id) : null;
        $expected = self::expectedRows(
            $product, $type,
            self::normalizePersistedChildren($id, $type));
        if ($rows === $expected) {
            return false;
        }
        delete_post_meta($id, '_price');
        if ([] !== $expected
            && function_exists('add_post_meta')) {
            foreach ($expected as $row) {
                add_post_meta($id, '_price', $row, false);
            }
        }
        return true;
    }

    /**
     * Child ids exactly as Woo displays them:
     * set_children() is array_filter(
     * wp_parse_id_list((array) $children)) — scalar
     * values absint-ed (float/leading-zero/padded/
     * signed numeric spellings all land on the id),
     * non-scalars (nested arrays/objects) and zeros
     * dropped, duplicates removed keeping the first
     * occurrence, order and keys preserved. A scalar
     * _children is a one-child list, never a
     * comma/space list ((array) cast runs first).
     * Membership is never judged here: draft, dead,
     * variation and self ids stand as listed; only
     * the spelling canonicalizes (r20 wp-woo §2).
     *
     * @return int[]
     */
    private static function canonicalChildren(
        mixed $raw
    ): array {
        $out = [];
        $seen = [];
        foreach ((array) $raw as $key => $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $childId = function_exists('absint')
                ? (int) absint($value)
                : abs((int) $value);
            if (0 === $childId || isset($seen[$childId])) {
                continue;
            }
            $seen[$childId] = true;
            $out[$key] = $childId;
        }
        return $out;
    }

    /**
     * Grouped child ids as persisted in _children
     * meta (post-save truth; a cached product object
     * can still carry the pre-save children prop),
     * canonicalized to the displayed ids, or null
     * to fall back to the product object when no
     * meta row exists. An existing empty/non-list
     * row is an empty list, not a fallback.
     *
     * @return int[]|null
     */
    public static function groupedChildIds(int $id): ?array
    {
        if (!function_exists('get_post_meta')) {
            return null;
        }
        if (!function_exists('metadata_exists')) {
            $children = get_post_meta($id, '_children', true);
            return is_array($children)
                ? self::canonicalChildren($children) : null;
        }
        if (!metadata_exists('post', $id, '_children')) {
            return null;
        }
        return self::canonicalChildren(
            get_post_meta($id, '_children', true));
    }

    /**
     * Rewrite a non-canonical persisted _children
     * to the canonical int array of the displayed
     * children whenever the unified sync applies
     * (r20 wp-woo §2): meta_data[_children] is not
     * an internal/sensitive key, so a scalar, float
     * or padded-numeric spelling planted by seller
     * or admin on create/update persisted verbatim,
     * displayed and synced exact, yet missed the
     * reverse lookup on a later child trash/restore/
     * delete/status — parent stale, zero audit.
     * Normalizing at the seam that already proves
     * the rows closes every spelling at plant time,
     * zero audit (truth, not a price decision);
     * canonical rows are not rewritten, a missing
     * row is never created, and a simple/unknown
     * type is never touched (crafted _children on
     * a simple product stays inert). Returns the
     * canonical ids for the row proof, or null for
     * the product-object fallback. The rewrite
     * alone is not a price-row change: exact rows
     * and lookup stand without a lookup rewrite.
     *
     * @return int[]|null
     */
    private static function normalizePersistedChildren(
        int $id, ?string $type
    ): ?array {
        if (!function_exists('get_post_meta')
            || !function_exists('metadata_exists')
            || !metadata_exists('post', $id, '_children')) {
            return self::groupedChildIds($id);
        }
        $raw = get_post_meta($id, '_children', true);
        $canonical = self::canonicalChildren($raw);
        if ($raw !== $canonical
            && in_array($type,
                ['variable', 'grouped'], true)
            && function_exists('update_post_meta')) {
            update_post_meta($id, '_children', $canonical);
        }
        return $canonical;
    }

    /** @return string[] non-empty stored _price rows */

    public static function storedRows(int $id): array
    {
        $rows = get_post_meta($id, '_price', false);
        $rows = is_array($rows) ? $rows : [$rows];
        $out = [];
        foreach ($rows as $row) {
            if (is_scalar($row) && '' !== (string) $row) {
                $out[] = (string) $row;
            }
        }
        return $out;
    }

    /**
     * Exact parent _price rows Woo's child sync writes
     * from VALIDATED children, mirroring the pinned Woo
     * 11.3.2 data stores (r14 security §3.1, architect,
     * seo-perf):
     *
     * - Variable: sync_price() reads DISTINCT _price
     *   meta values of get_visible_children() only
     *   (published variations, minus out-of-stock when
     *   hide-OOS is on), sorted numeric, empty skipped
     *   ("0" kept). Each visible id is re-validated as a
     *   published product_variation of THIS parent, so a
     *   private/hidden, fake or wrong-parent variation
     *   injected through the children filter cannot
     *   legitimise a retained row.
     * - Grouped: update_prices_from_children() writes
     *   exactly [min, max] of the child prices (a single
     *   priced child writes the price twice; "" and "0"
     *   are array_filter-ed out). Woo reads the raw
     *   _children ids with no status check, which let a
     *   fake, self, variation, non-product or draft/
     *   private cheap child legitimise a cheap parent
     *   row under a clear audit while the storefront
     *   grouped display itself only shows viewable
     *   (published) children. The validated set is
     *   therefore published `product` posts with no
     *   parent of their own, excluding the parent
     *   itself; draft/private/trash/pending children
     *   are excluded even though Woo's sync includes
     *   them, because the row they would produce is a
     *   display/filter price for a child nobody can
     *   view or buy. Legit published children keep
     *   their exact [min, max] rows.
     *
     * Child post caches are primed in chunks of 250
     * (never slicing the child set: correctness needs
     * every child), meta only for validated children
     * (r17 seo-perf), so the per-child reads below are
     * cache hits, not N cold queries (r14 seo-perf).
     *
     * @param int[]|null $groupedIds persisted _children
     * @return string[]
     */
    public static function expectedRows(
        mixed $product,
        ?string $typeOverride = null,
        ?array $groupedIds = null
    ): array {
        if (!is_object($product)
            || !function_exists('get_post_meta')
            || !function_exists('get_post')) {
            return [];
        }
        $type = $typeOverride ?? (method_exists(
            $product, 'get_type')
            ? ProductTypeSlug::normalize($product->get_type())
            : '');
        $parentId = method_exists($product, 'get_id')
            ? (int) $product->get_id() : 0;
        if ('variable' === $type) {
            if (!method_exists(
                $product, 'get_visible_children')) {
                return [];
            }
            $childIds = (array) $product
                ->get_visible_children();
        } elseif ('grouped' === $type) {
            $childIds = $groupedIds ?? (method_exists(
                $product, 'get_children')
                ? (array) $product->get_children('edit')
                : []);
        } else {
            return [];
        }
        $ids = [];
        foreach ($childIds as $childId) {
            $childId = (int) $childId;
            if ($childId > 0 && $childId !== $parentId) {
                $ids[$childId] = $childId;
            }
        }
        if ([] === $ids) {
            return [];
        }
        // Prime post caches chunked (250), filter to
        // validated children first, and prime meta only
        // for those (r17 seo-perf): a legitimately-empty
        // parent (draft/private children only) pays no
        // meta prime at all, and a mixed parent primes
        // meta for published valid children only. The
        // validation itself is unchanged.
        foreach (array_chunk(array_values($ids), 250)
                 as $chunk) {
            if (function_exists('_prime_post_caches')) {
                _prime_post_caches($chunk, false, false);
            }
        }
        $valid = [];
        foreach ($ids as $childId) {
            $post = get_post($childId);
            if (!is_object($post)
                || 'publish' !== (string) ($post->post_status
                    ?? '')) {
                continue;
            }
            $postParent = (int) ($post->post_parent ?? 0);
            if ('variable' === $type
                ? 'product_variation' === (string) (
                        $post->post_type ?? '')
                    && $postParent === $parentId
                : 'product' === (string) (
                        $post->post_type ?? '')
                    && 0 === $postParent) {
                $valid[] = $childId;
            }
        }
        if ([] === $valid) {
            return [];
        }
        foreach (array_chunk($valid, 250) as $chunk) {
            if (function_exists('update_postmeta_cache')) {
                update_postmeta_cache($chunk);
            }
        }
        $prices = [];
        foreach ($valid as $childId) {
            if ('variable' === $type) {
                foreach (self::storedRows($childId) as $row) {
                    $prices[$row] = $row;
                }
            } else {
                $rows = self::storedRows($childId);
                $price = $rows[0] ?? '';
                if ('' !== $price && '0' !== $price) {
                    $prices[] = $price;
                }
            }
        }
        if ([] === $prices) {
            return [];
        }
        if ('variable' === $type) {
            $rows = array_values($prices);
            sort($rows, SORT_NUMERIC);
            return $rows;
        }
        return [(string) min($prices),
            (string) max($prices)];
    }

    /** @return array<string,string> retained price meta */
}
