<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam (fix round 3, audit r3 security):
 * recursive grouped-descendant judgement shared by every
 * surface — resolved-state aggregate, Store node transform,
 * cart/checkout, classic on-sale, catalog DTO, wc prepare.
 * ADR-027 capped seam, capped at birth size in
 * scripts/growth-cap-baseline.json.
 */
trait PriceGuardGroupedState
{
    /** Grouped child ids from `_children` meta (fix3).
     * Variable parents keep variation semantics: their
     * price range is built from visible variations, so a
     * draft variation must not wall the parent here (the
     * classic surface already judges variations itself).
     * @return int[] */
    private static function childrenOf(int $id): array
    {
        if ($id <= 0 || !function_exists('get_post_meta')) {
            return [];
        }
        if (function_exists('get_the_terms')) {
            $types = get_the_terms($id, 'product_type');
            if (is_array($types)) {
                foreach ($types as $term) {
                    if (is_object($term)
                        && 'variable' === (string)
                            ($term->slug ?? '')) {
                        return [];
                    }
                }
            }
        }
        $children = get_post_meta($id, '_children', true);
        $ids = [];
        foreach (is_array($children) ? $children : [] as $child) {
            if ((int) $child > 0) {
                $ids[(int) $child] = (int) $child;
            }
        }
        return array_values($ids);
    }

    /** Catalog-invisible = hidden or search-only (wall
     * parity: such a child may not be priced/listed). */
    private static function catalogInvisible(int $id): bool
    {
        if (function_exists('wc_get_product')) {
            $child = wc_get_product($id);
            if (is_object($child) && method_exists(
                $child, 'get_catalog_visibility')
                && in_array((string) $child
                    ->get_catalog_visibility(),
                    ['hidden', 'search'], true)) {
                return true;
            }
        }
        if (function_exists('get_post_meta')
            && in_array((string) get_post_meta(
                $id, '_visibility', true),
                ['hidden', 'search'], true)) {
            return true;
        }
        if (!function_exists('get_the_terms')) {
            return false;
        }
        $terms = get_the_terms($id, 'product_visibility');
        if (!is_array($terms)) {
            return false;
        }
        foreach ($terms as $term) {
            if (is_object($term)
                && 'exclude-from-catalog' === (string)
                    ($term->slug ?? '')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Fix3: recursive grouped-child judgement for node
     * surfaces (Store transform, cart, classic on-sale,
     * catalog DTO, wc prepare). Walks `_children` past the
     * direct level with a path-visited set: a cycle fails
     * closed, a diamond does not. Missing state fails
     * closed; catalog-invisible counts as inquiry (wall
     * parity), draft/private as bad only. Returns every
     * descendant id so price-value collection reaches the
     * grandchild too.
     *
     * @param int[] $childIds
     * @param null|array<int,array{public:bool,inquiry:bool}> $states
     * @param array<int,true> $path
     * @return array{bad:bool,inquiry:bool,ids:int[]}
     */
    private static function groupedDescendants(
        array $childIds, ?array $states, array $path = [],
        int &$budget = 1024
    ): array {
        $out = ['bad' => false, 'inquiry' => false, 'ids' => []];
        foreach ($childIds as $childId) {
            $childId = (int) $childId;
            if ($childId <= 0) {
                continue;
            }
            $out['ids'][] = $childId;
            if (isset($path[$childId]) || --$budget < 0
                || count($path) >= 32) {
                $out['bad'] = $out['inquiry'] = true;
                continue;
            }
            $state = $states[$childId]
                ?? self::resolveStates([$childId])[$childId]
                ?? ['public' => false, 'inquiry' => true];
            if (self::catalogInvisible($childId)) {
                $state['inquiry'] = true;
            }
            $out['bad'] = $out['bad'] || self::isBad($state);
            $out['inquiry'] = $out['inquiry'] || $state['inquiry'];
            $sub = self::groupedDescendants(
                self::childrenOf($childId), $states,
                $path + [$childId => true], $budget);
            $out['bad'] = $out['bad'] || $sub['bad'];
            $out['inquiry'] = $out['inquiry'] || $sub['inquiry'];
            $out['ids'] = array_merge($out['ids'], $sub['ids']);
        }
        $out['ids'] = array_values(array_unique($out['ids']));
        return $out;
    }

    /** Transitive `_children` expansion (fix3): a custom
     * resolver in scrubStoreData must receive grandchild
     * ids too, not only the direct level collectIds saw.
     * @param array<int,int> $ids @return array<int,int> */
    private static function expandDescendantIds(array $ids): array
    {
        $queue = array_values($ids);
        for ($i = 0; $i < count($queue) && $i < 512; $i++) {
            foreach (self::childrenOf((int) $queue[$i]) as $child) {
                if (!isset($ids[$child])) {
                    $ids[$child] = $child;
                    $queue[] = $child;
                }
            }
        }
        return $ids;
    }

    /** Any bad descendant? Child states are themselves
     * aggregates, so one level here is full recursion;
     * cycles/depth fail closed inside resolveStates().
     * @param int[] $childIds */
    private static function descendantBad(array $childIds): bool
    {
        if ([] === $childIds) {
            return false;
        }
        $states = self::resolveStates($childIds);
        foreach ($childIds as $childId) {
            $state = $states[$childId]
                ?? ['public' => false, 'inquiry' => true];
            if (self::isBad($state)
                || self::catalogInvisible($childId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Fix8 + fix3: SQL price-oracle exclusion (classic
     * archive / REST armed queries, widget bounds). A
     * grouped parent is excluded when a bad descendant
     * (inquiry / hidden / search-only / non-public /
     * non-product) sits at depth 1..4 in `_children`;
     * a chain reaching depth 5 is excluded outright
     * (fail-closed past the unrolled cap, so no depth
     * leaks an aggregate-price oracle). Known residual:
     * a `_children` id with no post row at all cannot be
     * joined in SQL; every PHP surface fails closed on
     * it, the SQL oracle alone does not see it.
     */
    private static function groupedBadChildExclusion(
        mixed $wpdb
    ): string {
        if (!is_object($wpdb ?? null) || empty($wpdb->posts)
            || empty($wpdb->postmeta)) {
            return '';
        }
        $sql = '';
        for ($depth = 1; $depth <= 4; $depth++) {
            $sql .= self::groupedLevelExclusion(
                $wpdb, $depth, true);
        }
        return $sql . self::groupedLevelExclusion(
            $wpdb, 5, false);
    }

    /** One unrolled `_children` level of the SQL oracle. */
    private static function groupedLevelExclusion(
        mixed $wpdb, int $depth, bool $badOnly
    ): string {
        $like = static fn (string $pm, string $child): string =>
            "({$pm}.meta_value LIKE CONCAT('%i:', {$child}.ID, ';%')"
            . " OR {$pm}.meta_value LIKE CONCAT('%:\"',"
            . " {$child}.ID, '\";%'))";
        $sql = " AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta}"
            . " jaam_grp_pm JOIN {$wpdb->posts} jaam_grp_child"
            . " ON jaam_grp_pm.post_id = {$wpdb->posts}.ID"
            . " AND jaam_grp_pm.meta_key = '_children' AND "
            . $like('jaam_grp_pm', 'jaam_grp_child');
        $parent = 'jaam_grp_child';
        for ($i = 2; $i <= $depth; $i++) {
            $pm = "jaam_grp{$i}_pm";
            $child = "jaam_grp{$i}_child";
            $sql .= " JOIN {$wpdb->postmeta} {$pm} ON {$pm}.post_id"
                . " = {$parent}.ID AND {$pm}.meta_key = '_children'"
                . " JOIN {$wpdb->posts} {$child} ON "
                . $like($pm, $child);
            $parent = $child;
        }
        if (!$badOnly) {
            return $sql . ')';
        }
        $term = '';
        if (!empty($wpdb->terms)
            && !empty($wpdb->term_taxonomy)
            && !empty($wpdb->term_relationships)) {
            $term = " OR EXISTS (SELECT 1 FROM"
                . " {$wpdb->term_relationships} jaam_grp_tr"
                . " JOIN {$wpdb->term_taxonomy} jaam_grp_tt ON"
                . " jaam_grp_tt.term_taxonomy_id ="
                . " jaam_grp_tr.term_taxonomy_id JOIN"
                . " {$wpdb->terms} jaam_grp_t ON jaam_grp_t.term_id"
                . " = jaam_grp_tt.term_id WHERE"
                . " jaam_grp_tr.object_id = {$parent}.ID AND"
                . " jaam_grp_tt.taxonomy = 'product_visibility'"
                . " AND jaam_grp_t.slug = 'exclude-from-catalog')";
        }
        return $sql . " WHERE ({$parent}.post_type <> 'product'"
            . " OR {$parent}.post_status <> 'publish'"
            . " OR EXISTS (SELECT 1 FROM {$wpdb->postmeta}"
            . " jaam_grp_bad WHERE jaam_grp_bad.post_id ="
            . " {$parent}.ID AND ((jaam_grp_bad.meta_key ="
            . " '_jaam_price_mode' AND jaam_grp_bad.meta_value ="
            . " 'inquiry') OR (jaam_grp_bad.meta_key ="
            . " '_visibility' AND jaam_grp_bad.meta_value IN"
            . " ('hidden', 'search')))){$term}))";
    }
}
