<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

use JaamStoreCore\Options\HomepageSettings;

/** Homepage brand-tile seam (ADR-027 split). */
final class HomepageBrandTiles
{
    /**
     * Brand tiles only from the brand facet / panel brand_key DTOs
     * {key,label,source,count}; count = visible+catalog from index,
     * zero-count dropped, link is shop ?brand={key} — never a
     * category archive (05/01 §2.1, negative test in Phase5HomepageTest).
     *
     * @param list<array<string,mixed>> $brands
     * @param list<string> $panelKeys when non-empty, restrict+order by panel selection
     * @param list<array<string,mixed>> $panelItems panel rows {key,name,url,image}
     * @return list<array{key:string,label:string,source:string,count:int,url:string,image:string}>
     */
    public static function tiles(array $brands, string $shopUrl, array $panelKeys = [], array $panelItems = []): array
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
                'count' => (int) $b['count'], 'image' => '',
                'url' => $shopUrl === '' ? '' : $shopUrl . (str_contains($shopUrl, '?') ? '&' : '?') . 'brand=' . rawurlencode($key)];
        }
        // Panel name/url/logo override the facet defaults (#12).
        foreach ($panelItems as $item) {
            $key = is_string($item['key'] ?? null) ? $item['key'] : '';
            if (!isset($byKey[$key])) {
                continue;
            }
            if ('' !== trim((string) ($item['name'] ?? ''))) {
                $byKey[$key]['label'] = trim((string) $item['name']);
            }
            $url = HomepageSettings::httpUrl((string) ($item['url'] ?? ''));
            if ('' !== $url) {
                $byKey[$key]['url'] = $url;
            }
            $image = is_array($item['image'] ?? null) ? $item['image'] : [];
            $imageUrl = HomepageSettings::httpUrl((string) ($image['url'] ?? ''));
            if ('' === $imageUrl && (int) ($image['id'] ?? 0) > 0
                && function_exists('wp_get_attachment_image_url')) {
                $imageUrl = (string) wp_get_attachment_image_url(
                    (int) $image['id'], 'medium');
            }
            $byKey[$key]['image'] = $imageUrl;
        }
        $ordered = $panelKeys === [] ? array_values($byKey)
            : array_values(array_filter(array_map(static fn (string $k): ?array => $byKey[$k] ?? null, $panelKeys)));
        return array_slice($ordered, 0, 8);
    }

    /**
     * Panel warnings (fix round 2, merchant): a panel brand row
     * whose brand has no visible/catalog product silently gets
     * no tile; name it in the panel instead of silence. The
     * tile appears by itself once a product is added.
     *
     * @param list<array<string,mixed>> $panelItems {key,name,...}
     * @param list<array<string,mixed>> $facetDtos {key,count,...}
     * @return list<string>
     */
    public static function panelWarnings(
        array $panelItems, array $facetDtos
    ): array {
        $counts = [];
        foreach ($facetDtos as $dto) {
            $key = is_string($dto['key'] ?? null) ? $dto['key'] : '';
            if ('' !== $key) {
                $counts[$key] = (int) ($dto['count'] ?? 0);
            }
        }
        $warnings = [];
        foreach ($panelItems as $item) {
            $key = is_string($item['key'] ?? null)
                ? trim($item['key']) : '';
            if ('' === $key || ($counts[$key] ?? 0) >= 1) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            $warnings[] = 'برند «' . ('' !== $name ? $name : $key)
                . '» هنوز محصول قابل‌نمایشی ندارد و در صفحه اصلی'
                . ' نشان داده نمی‌شود؛ با افزودن محصول، خودش ظاهر می‌شود.';
        }
        return $warnings;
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
    public static function facetDtos(array $rows): array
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
            // New brand outside the alias table tiles with its
            // real term label from the index facet (#12); title
            // source still requires an alias (never invented).
            $label = $labels[$key]
                ?? trim((string) ($row['label'] ?? ''));
            if ('' === $label || $cnt < 1
                || !in_array($source,
                    ['manual', 'taxonomy', 'attribute', 'title'], true)
                || ('title' === $source && !isset($labels[$key]))) {
                continue;
            }
            $byKey[$key] ??= ['key' => $key, 'label' => $label,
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
    public static function wpFacet(): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_results')) {
            return [];
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        // Join published posts: stale index rows for deleted/
        // drafted products never inflate the tile count (#12).
        $rows = $wpdb->get_results(
            "SELECT c.brand_key, c.brand_source, COUNT(DISTINCT c.product_id) AS cnt,"
            . ' MAX(f.facet_label) AS label'
            . " FROM `{$prefix}jaam_catalog_index` c"
            . " JOIN `{$wpdb->posts}` p ON p.ID = c.product_id"
            . " AND p.post_type = 'product'"
            . " AND p.post_status = 'publish'"
            . " LEFT JOIN `{$prefix}jaam_catalog_facets` f"
            . " ON f.product_id = c.product_id"
            . " AND f.facet_key = 'brand'"
            . " AND f.facet_value = c.brand_key"
            . " WHERE c.brand_key IS NOT NULL AND c.brand_key <> ''"
            . " AND c.visibility IN ('visible','catalog')"
            . ' GROUP BY c.brand_key, c.brand_source',
            defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
        return self::facetDtos(is_array($rows) ? $rows : []);
    }

}
