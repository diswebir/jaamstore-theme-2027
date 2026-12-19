<?php
declare(strict_types=1);

namespace JaamStore\Admin;

/**
 * Picker-search seam extracted from Panel (GW8, ADR-027 phase-3
 * entry): ajaxSearchItems/searchItems/searchItemsUncached/
 * normalizeFaQuery moved mechanically, behaviour unchanged.
 * Panel keeps delegating wrappers and the registered AJAX
 * callback; nonce/capability truth stays in Panel.
 */
final class PanelSearch
{
    /**
     * Persian product/category picker search (JS-P2-T12). Read-only:
     * nonce + any panel view capability. The query is tried as typed
     * and Persian-normalised (ي/ك/ة, diacritics, ZWNJ, digits) so
     * Arabic-keyboard input still finds Persian titles; results are
     * merged unique, capped at 20, and queries under 2 characters
     * return empty without touching the database (core
     * ProductSearch). Empty/network handling is the
     * client's: previous selection is never cleared by a search.
     */
    public static function ajaxSearchItems(): void
    {
        $nonceOk = function_exists('check_ajax_referer')
            && check_ajax_referer(Panel::NONCE_ACTION, '_wpnonce', false);
        if (!$nonceOk) {
            Panel::jsonError('نشست شما منقضی شده است؛ دوباره وارد شوید.', 403, 'nonce_expired');
        }
        if (!Panel::canView(Panel::currentCaps())) {
            Panel::jsonError('دسترسی انجام این کار برای شما مجاز نیست.', 403, 'forbidden');
        }
        $query = isset($_POST['q']) && is_scalar($_POST['q'])
            ? sanitize_text_field(wp_unslash((string) $_POST['q'])) : '';
        $type = isset($_POST['type']) && is_scalar($_POST['type'])
            ? sanitize_text_field(wp_unslash((string) $_POST['type'])) : 'product';
        $items = self::searchItems($query,
            in_array($type, ['category', 'magazine'], true) ? $type : 'product');
        if (!function_exists('wp_send_json_success')) {
            throw new \RuntimeException('search unavailable');
        }
        wp_send_json_success(['items' => $items], 200);
    }

    /**
     * Query shape lives in core (Support\ProductSearch, fix round 1
     * SEO/perf §7): ids-only lookups, one title fetch for the capped
     * id list, minimum query length before any database work. The
     * panel is only registered when core is present; without the
     * helper this degrades to no results, never a fatal.
     *
     * @return array<int,array{id:int,title:string,type:string}>
     */
    public static function searchItems(string $query, string $type): array
    {
        if (!class_exists('\\JaamStoreCore\\Support\\ProductSearch')) {
            return [];
        }
        // Sub-minimum queries return before any transient
        // get/set (fix round 4, seo-perf §7): a one-character
        // type-ahead used to cost an option-row read + write.
        if ([] === \JaamStoreCore\Support\ProductSearch::variants($query)) {
            return [];
        }
        // Short cache (fix round 2, seo-perf §7): repeated
        // type-ahead for the same normalised query reuses the
        // transient instead of re-running the LIKE scans. Empty
        // results are cached too (a miss is the expensive case).
        $cacheKey = \JaamStoreCore\Support\ProductSearch::cacheKey($type, $query);
        if (function_exists('get_transient')) {
            $cached = get_transient($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }
        $items = self::searchItemsUncached($query, $type);
        if (function_exists('set_transient')) {
            set_transient(
                $cacheKey,
                $items,
                \JaamStoreCore\Support\ProductSearch::CACHE_TTL
            );
        }
        return $items;
    }

    /** @return array<int,array{id:int,title:string,type:string}> */
    private static function searchItemsUncached(string $query, string $type): array
    {
        $variants = \JaamStoreCore\Support\ProductSearch::variants($query);
        if ([] === $variants) {
            return [];
        }
        if ('category' === $type || 'magazine' === $type) {
            if (!function_exists('get_terms')) {
                return [];
            }
            $found = [];
            foreach ($variants as $variant) {
                $terms = get_terms(
                    \JaamStoreCore\Support\ProductSearch::categoryQueryArgs(
                        $variant,
                        'magazine' === $type ? 'category' : 'product_cat')
                );
                foreach (is_array($terms) ? $terms : [] as $id => $name) {
                    $found[(int) $id] ??= [
                        'id' => (int) $id,
                        'title' => (string) $name, 'type' => $type,
                    ];
                }
                if (count($found) >= \JaamStoreCore\Support\ProductSearch::LIMIT) {
                    break;
                }
            }
            return array_slice(array_values($found), 0, \JaamStoreCore\Support\ProductSearch::LIMIT);
        }
        if (!function_exists('get_posts')) {
            return [];
        }
        $idLists = [];
        foreach ($variants as $variant) {
            $idLists[] = (array) get_posts(
                \JaamStoreCore\Support\ProductSearch::titleQueryArgs($variant)
            );
            // Title results already fill the cap: the SKU
            // postmeta LIKE scan cannot add a visible row, so
            // it does not run (fix round 4, seo-perf §7).
            if (count(\JaamStoreCore\Support\ProductSearch::mergeIds($idLists))
                >= \JaamStoreCore\Support\ProductSearch::LIMIT) {
                break;
            }
            // SKU lookup too (Latin codes are how sellers search).
            $idLists[] = (array) get_posts(
                \JaamStoreCore\Support\ProductSearch::skuQueryArgs($variant)
            );
            if (count(\JaamStoreCore\Support\ProductSearch::mergeIds($idLists))
                >= \JaamStoreCore\Support\ProductSearch::LIMIT) {
                break;
            }
            // Variation SKU (T12): the code sits on the variation
            // post; surface its parent product instead.
            $idLists[] = \JaamStoreCore\Support\ProductSearch::parentIds(
                (array) get_posts(
                    \JaamStoreCore\Support\ProductSearch::variationSkuQueryArgs($variant)
                )
            );
            if (count(\JaamStoreCore\Support\ProductSearch::mergeIds($idLists))
                >= \JaamStoreCore\Support\ProductSearch::LIMIT) {
                break;
            }
        }
        $ids = \JaamStoreCore\Support\ProductSearch::mergeIds($idLists);
        if ([] === $ids) {
            return [];
        }
        $titles = [];
        $posts = get_posts(
            \JaamStoreCore\Support\ProductSearch::titleFetchArgs($ids)
        );
        foreach (is_array($posts) ? $posts : [] as $post) {
            $titles[(int) $post->ID] = (string) $post->post_title;
        }
        $items = [];
        foreach ($ids as $id) {
            if (isset($titles[$id])) {
                $items[] = ['id' => $id, 'title' => $titles[$id], 'type' => 'product'];
            }
        }
        return $items;
    }

    /** Persian/Arabic query normalisation (core helper; mirrors admin-panel.js). */
    public static function normalizeFaQuery(string $text): string
    {
        if (class_exists('\\JaamStoreCore\\Support\\ProductSearch')) {
            return \JaamStoreCore\Support\ProductSearch::normalizeFa($text);
        }
        return trim($text);
    }
}
