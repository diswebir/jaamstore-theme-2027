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

    public static function brandTiles(array $brands, string $shopUrl, array $panelKeys = [], array $panelItems = []): array
    { return HomepageBrandTiles::tiles($brands, $shopUrl, $panelKeys, $panelItems); }
    public static function brandFacetDtos(array $rows): array
    { return HomepageBrandTiles::facetDtos($rows); }
    public static function wpBrandFacet(): array
    { return HomepageBrandTiles::wpFacet(); }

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
        $manualIds = array_values(array_unique(array_filter(
            array_map('intval', $manualIds),
            static fn (int $id): bool => $id > 0)));
        $posts = get_posts([
            'post_type' => 'product', 'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true,
            'ignore_sticky_posts' => true,
        ]);
        if ([] !== $manualIds) {
            // Manual picks (incl. reserves past the cap) are
            // fetched explicitly so backfill works even when a
            // pick is older than the recent-200 pool (#12).
            $manualPosts = get_posts([
                'post_type' => 'product',
                'post_status' => ['publish', 'draft', 'private', 'pending'],
                'posts_per_page' => min(96, count($manualIds)),
                'post__in' => array_slice($manualIds, 0, 96),
                'orderby' => 'post__in', 'no_found_rows' => true,
                'ignore_sticky_posts' => true,
            ]);
            $seen = [];
            foreach ((array) $posts as $post) {
                $seen[(int) $post->ID] = true;
            }
            foreach ((array) $manualPosts as $post) {
                if (!isset($seen[(int) $post->ID])) {
                    $posts[] = $post;
                }
            }
        }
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
