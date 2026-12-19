<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

use JaamStoreCore\Options\HomepageSettings;

/**
 * JS-P5-T02/T04 — homepage data selection (plan 05/01 §2.1).
 * Pure selection over product/brand rows so it is unit-testable and
 * N+1-free: callers batch-fetch rows once (WP adapter below), this
 * class never queries per item. Invalid products (draft/private/
 * password/hidden/deleted) are silently dropped and never backfilled
 * with random products; manual order is preserved.
 *
 * Product row: {id,status,visibility,password,featured,on_sale,
 * in_stock,date,category_ids:list<int>}
 */
final class HomepageQueryService
{
    public const RAIL_CAP = 12;

    /** @param array<string,mixed> $rail @param list<array<string,mixed>> $rows @return list<int> */
    public static function railIds(array $rail, array $rows): array
    {
        $valid = [];
        foreach ($rows as $row) {
            if (self::isValid($row)) {
                $valid[(int) $row['id']] = $row;
            }
        }
        $mode = is_string($rail['mode'] ?? null) ? $rail['mode'] : '';
        if ($mode === 'manual') {
            $out = [];
            foreach (is_array($rail['product_ids'] ?? null) ? $rail['product_ids'] : [] as $id) {
                $id = (int) $id;
                if (isset($valid[$id]) && !in_array($id, $out, true)) {
                    $out[] = $id;
                }
            }
            return array_slice($out, 0, self::RAIL_CAP);
        }
        $pool = array_values($valid);
        $pool = match ($mode) {
            'featured' => array_filter($pool, static fn (array $r): bool => !empty($r['featured'])),
            'sale' => array_filter($pool, static fn (array $r): bool => !empty($r['on_sale'])),
            'newest_category' => array_filter($pool, static fn (array $r): bool => !empty($r['in_stock'])
                && in_array((int) ($rail['category_id'] ?? 0), array_map('intval', (array) ($r['category_ids'] ?? [])), true)),
            default => [],
        };
        $pool = array_values($pool);
        usort($pool, static fn (array $a, array $b): int => ((int) ($b['date'] ?? 0) <=> (int) ($a['date'] ?? 0))
            ?: ((int) $b['id'] <=> (int) $a['id']));
        return array_slice(array_map(static fn (array $r): int => (int) $r['id'], $pool), 0, self::RAIL_CAP);
    }

    /** @param array<string,mixed> $row */
    public static function isValid(array $row): bool
    {
        return (int) ($row['id'] ?? 0) > 0
            && ($row['status'] ?? '') === 'publish'
            && in_array($row['visibility'] ?? '', ['visible', 'catalog'], true)
            && (string) ($row['password'] ?? '') === '';
    }

    /**
     * Brand tiles only from the brand facet / panel brand_key DTOs
     * {key,label,source,count}; count = visible+catalog from index,
     * zero-count dropped, link is shop ?brand={key} — never a
     * category archive (05/01 §2.1, negative test in Phase5HomepageTest).
     *
     * @param list<array<string,mixed>> $brands
     * @param list<string> $panelKeys when non-empty, restrict+order by panel selection
     * @return list<array{key:string,label:string,source:string,count:int,url:string}>
     */
    public static function brandTiles(array $brands, string $shopUrl, array $panelKeys = []): array
    {
        $shopUrl = HomepageSettings::httpUrl($shopUrl);
        $byKey = [];
        foreach ($brands as $b) {
            $key = is_string($b['key'] ?? null) ? $b['key'] : '';
            $source = is_string($b['source'] ?? null) ? $b['source'] : '';
            if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $key) !== 1
                || !in_array($source, ['manual', 'taxonomy', 'attribute', 'title'], true)
                || (int) ($b['count'] ?? 0) < 1
                || trim((string) ($b['label'] ?? '')) === '') {
                continue;
            }
            $byKey[$key] = ['key' => $key, 'label' => trim((string) $b['label']), 'source' => $source,
                'count' => (int) $b['count'],
                'url' => $shopUrl === '' ? '' : $shopUrl . (str_contains($shopUrl, '?') ? '&' : '?') . 'brand=' . rawurlencode($key)];
        }
        $ordered = $panelKeys === [] ? array_values($byKey)
            : array_values(array_filter(array_map(static fn (string $k): ?array => $byKey[$k] ?? null, $panelKeys)));
        return array_slice($ordered, 0, 8);
    }

    /**
     * Brand facet DTOs from index aggregate rows
     * {brand_key,brand_source,cnt} (visible+catalog only, caller
     * SQL): counts sum per key, dominant valid source wins, label
     * only from the canonical alias table — a brand with no known
     * Persian label or only an ambiguous source never becomes a
     * tile with an invented label (05/01 §2.1).
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array{key:string,label:string,source:string,count:int}>
     */
    public static function brandFacetDtos(array $rows): array
    {
        $labels = [];
        foreach (BrandAliases::table() as [$key, $label]) {
            $labels[$key] ??= $label;
        }
        $byKey = [];
        foreach ($rows as $row) {
            $key = is_string($row['brand_key'] ?? null)
                ? $row['brand_key'] : '';
            $source = is_string($row['brand_source'] ?? null)
                ? $row['brand_source'] : '';
            $cnt = (int) ($row['cnt'] ?? 0);
            if (!isset($labels[$key]) || $cnt < 1
                || !in_array($source,
                    ['manual', 'taxonomy', 'attribute', 'title'], true)) {
                continue;
            }
            $byKey[$key] ??= ['key' => $key, 'label' => $labels[$key],
                'source' => $source, 'count' => 0, 'best' => 0];
            $byKey[$key]['count'] += $cnt;
            if ($cnt > $byKey[$key]['best']) {
                $byKey[$key]['best'] = $cnt;
                $byKey[$key]['source'] = $source;
            }
        }
        $out = array_values($byKey);
        usort($out, static fn (array $a, array $b): int =>
            ($b['count'] <=> $a['count']) ?: strcmp($a['key'], $b['key']));
        return array_map(static fn (array $r): array => [
            'key' => $r['key'], 'label' => $r['label'],
            'source' => $r['source'], 'count' => $r['count']], $out);
    }

    /**
     * Live brand facet: ONE aggregate over the typed index,
     * visible+catalog only (search-only brands get no tile, so a
     * tile never links to the unknown-brand 404).
     *
     * @return list<array{key:string,label:string,source:string,count:int}>
     */
    public static function wpBrandFacet(): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_results')) {
            return [];
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $rows = $wpdb->get_results(
            "SELECT brand_key, brand_source, COUNT(*) AS cnt"
            . " FROM `{$prefix}jaam_catalog_index`"
            . " WHERE brand_key IS NOT NULL AND brand_key <> ''"
            . " AND visibility IN ('visible','catalog')"
            . ' GROUP BY brand_key, brand_source',
            defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
        return self::brandFacetDtos(is_array($rows) ? $rows : []);
    }

    /**
     * WP adapter: batch-fetch product rows for both rails in ONE query
     * (ids for manual; recent published pool otherwise), prime caches
     * via WP core, no per-item queries. Returns [] outside WP/Woo.
     *
     * @param list<array<string,mixed>> $rails @return list<array<string,mixed>>
     */
    public static function wpProductRows(array $rails): array
    {
        if (!function_exists('get_posts') || !function_exists('wc_get_product')) {
            return [];
        }
        $manualIds = [];
        foreach ($rails as $rail) {
            $manualIds = array_merge($manualIds, array_map('intval', (array) ($rail['product_ids'] ?? [])));
        }
        $posts = get_posts([
            'post_type' => 'product', 'post_status' => 'publish',
            'posts_per_page' => $manualIds !== [] && count($rails) === 1 ? count($manualIds) : 200,
            'post__in' => $manualIds !== [] && count($rails) === 1 ? $manualIds : [],
            'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true,
            'ignore_sticky_posts' => true,
        ]);
        $rows = [];
        foreach (is_array($posts) ? $posts : [] as $post) {
            $product = wc_get_product($post->ID);
            if (!$product) {
                continue;
            }
            $rows[] = ['id' => (int) $post->ID, 'status' => (string) $post->post_status,
                'visibility' => (string) $product->get_catalog_visibility(),
                'password' => (string) $post->post_password,
                'featured' => (bool) $product->get_featured(),
                'on_sale' => (bool) $product->is_on_sale(),
                'in_stock' => (bool) $product->is_in_stock(),
                'date' => (int) strtotime((string) $post->post_date_gmt),
                'category_ids' => array_map('intval', (array) $product->get_category_ids())];
        }
        return $rows;
    }

    /** @return list<array{title:string,url:string,image:string,excerpt:string,date:string}> max 3 published */
    public static function wpMagazine(): array
    {
        if (!function_exists('get_posts')) {
            return [];
        }
        $out = [];
        foreach (get_posts(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 3,
            'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true, 'ignore_sticky_posts' => true]) as $post) {
            if ((string) $post->post_password !== '') {
                continue;
            }
            $out[] = ['title' => (string) $post->post_title, 'url' => (string) get_permalink($post),
                'image' => (string) get_the_post_thumbnail_url($post, 'medium_large'),
                'excerpt' => (string) get_the_excerpt($post), 'date' => (string) get_the_date('', $post)];
        }
        return $out;
    }

    /**
     * Category orbs: panel rows with category_id win; otherwise terms
     * ticked «نمایش در گوی‌های صفحه اصلی» (_jaam_show_in_orbs), ordered
     * by _jaam_orb_order. Deleted terms drop silently. Max 12.
     *
     * @param list<array<string,mixed>> $panel
     * @return list<array{label:string,url:string,image:string}>
     */
    public static function wpCategoryOrbs(array $panel): array
    {
        if (!function_exists('get_term_link')) {
            return [];
        }
        $out = [];
        if ($panel !== []) {
            foreach ($panel as $row) {
                $termId = (int) ($row['category_id'] ?? 0);
                $term = $termId > 0 && function_exists('get_term') ? get_term($termId, 'product_cat') : null;
                $url = HomepageSettings::httpUrl((string) ($row['url'] ?? ''));
                if ($term && !is_wp_error($term)) {
                    $link = get_term_link($term);
                    $url = is_string($link) ? $link : $url;
                } elseif ($termId > 0) {
                    continue; // deleted category: drop, no backfill
                }
                $label = trim((string) ($row['label'] ?? '')) ?: ($term && !is_wp_error($term) ? (string) $term->name : '');
                if ($label === '' || $url === '') {
                    continue;
                }
                $out[] = ['label' => $label, 'url' => $url,
                    'image' => HomepageSettings::httpUrl((string) ($row['image']['url'] ?? ''))];
            }
            return array_slice($out, 0, 12);
        }
        if (!function_exists('get_terms')) {
            return [];
        }
        $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false,
            'meta_query' => [['key' => '_jaam_show_in_orbs', 'value' => '1']]]);
        $rows = [];
        foreach (is_array($terms) ? $terms : [] as $term) {
            $link = get_term_link($term);
            if (!is_string($link)) {
                continue;
            }
            $thumbId = (int) get_term_meta($term->term_id, 'thumbnail_id', true);
            $rows[] = ['label' => (string) $term->name, 'url' => $link,
                'image' => $thumbId > 0 ? (string) wp_get_attachment_image_url($thumbId, 'medium') : '',
                'order' => (int) get_term_meta($term->term_id, '_jaam_orb_order', true)];
        }
        usort($rows, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        return array_slice(array_map(static fn (array $r): array => ['label' => $r['label'], 'url' => $r['url'], 'image' => $r['image']], $rows), 0, 12);
    }
}
