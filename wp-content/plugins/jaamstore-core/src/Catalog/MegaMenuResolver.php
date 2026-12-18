<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

use JaamStoreCore\Migration\CatalogCanonicalUrl;
use JaamStoreCore\Options\Grapheme;
use JaamStoreCore\Options\OptionsSchema;

/**
 * MegaMenuResolver (plan 04/02 JS-P4-T13..T16, T22): builds the ONE
 * governing MegaMenuDTO (00/04 §4) from tab-3 config + REAL
 * product_cat terms/brands/articles. 100% dynamic, no hard-coded
 * category/brand/link: auto groups mirror live subcategories
 * (term_order, then name), manual links are canonicalised and
 * dead/unsafe ones dropped silently, the «بدون محصول» badge comes
 * from the visible+catalog count (index aggregate incl. descendants,
 * so hidden/search-only/draft products never clear it).
 *
 * Caps are read from OptionsSchema (phase-2 canon §3.2) — never
 * reprinted here. Over-cap stored config (legacy/corrupt) rejects
 * the WHOLE group with a health warning; nothing is silently cut.
 * The DTO carries no user data (cart/compare/login live in header).
 *
 * Pure core: data arrives as one source array (fromWordPress()
 * builds it with 1 term query + 1 count aggregate + 1 article
 * query — no N+1 per group/column/link). Desktop template and the
 * mobile drawer both read only this DTO.
 */
final class MegaMenuResolver
{
    /** @var list<array{group:string,field:string,length:int,max:int}> */
    private array $warnings = [];
    /** @var array<int,array<string,mixed>> */
    private array $categories = [];
    /** @var array<int,list<array<string,mixed>>> parent id => children */
    private array $children = [];

    /**
     * @param list<array<string,mixed>> $groups tab-3 megamenu_groups
     * @param array<string,mixed> $source categories/brands/articles/
     *        live_urls/images/presets/icons/shop_url/home_url/
     *        extra_attr_slugs (see fromWordPress for the WP shape)
     */
    public function __construct(
        private readonly array $groups,
        private readonly array $source,
    ) {
        foreach ((array) ($source['categories'] ?? []) as $cat) {
            if (!is_array($cat) || (int) ($cat['id'] ?? 0) <= 0) {
                continue;
            }
            $this->categories[(int) $cat['id']] = $cat;
            $this->children[(int) ($cat['parent'] ?? 0)][] = $cat;
        }
        foreach ($this->children as &$kids) {
            usort($kids, static fn (array $a, array $b): int =>
                [(int) ($a['term_order'] ?? 0), (string) ($a['name'] ?? '')]
                <=> [(int) ($b['term_order'] ?? 0), (string) ($b['name'] ?? '')]);
        }
    }

    /** @return list<array{group:string,field:string,length:int,max:int}> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** @return array{sections:list<array<string,mixed>>} governing DTO */
    public function resolve(): array
    {
        $caps = self::caps();
        $sections = [];
        $seenKeys = [];
        foreach ($this->groups as $i => $group) {
            if (!is_array($group)) {
                continue;
            }
            $title = trim((string) ($group['title'] ?? ''));
            if ($i >= $caps['groups']) {
                $this->warn($title, 'megamenu_groups', $i + 1, $caps['groups']);
                continue;
            }
            if ('' === $title || !$this->within($title, 'title', $caps['title'], $title)) {
                continue;
            }
            $columns = 'manual' === ($group['mode'] ?? 'auto')
                ? $this->manualColumns($group, $caps, $title)
                : $this->autoColumns($group, $caps, $title);
            if (null === $columns) {
                continue; // over-cap: whole group rejected + warned
            }
            $columns = $this->withMagazine($group, $columns, $caps, $title);
            if (null === $columns || [] === $columns) {
                continue; // no valid link => group never renders
            }
            $key = $this->sectionKey($group, $title, $i, $seenKeys);
            $sections[] = [
                'key' => $key,
                'label' => $title,
                'url' => $this->sectionUrl($group, $columns),
                'icon' => $this->icon($group),
                'columns' => $columns,
                'featured' => $this->featured($group, $caps, $title),
            ];
        }
        return ['sections' => $sections];
    }

    /** Phase-2 canon caps, read from the schema — single source. */
    private static function caps(): array
    {
        $def = OptionsSchema::fields()['megamenu_groups'] ?? [];
        $item = (array) ($def['item'] ?? []);
        $col = (array) ($item['columns']['item'] ?? []);
        return [
            'groups' => (int) ($def['max_items'] ?? 0),
            'title' => (int) ($item['title']['max'] ?? 0),
            'columns' => (int) ($item['columns']['max_items'] ?? 0),
            'column_title' => (int) ($col['title']['max'] ?? 0),
            'links' => (int) ($col['links']['max_items'] ?? 0),
            'link_label' => (int) ($col['links']['item']['label']['max'] ?? 0),
            'promo_label' => (int) ($item['promo_label']['max'] ?? 0),
            'promo_title' => (int) ($item['promo_title']['max'] ?? 0),
            'promo_subtitle' => (int) ($item['promo_subtitle']['max'] ?? 0),
        ];
    }

    private function warn(string $group, string $field, int $length, int $max): void
    {
        $this->warnings[] = ['group' => $group, 'field' => $field,
            'length' => $length, 'max' => $max];
        if (function_exists('do_action')) {
            do_action('jaam_megamenu_health_warning', $group, $field, $length, $max);
        }
    }

    private function within(string $group, string $field, int $max, string $text): bool
    {
        $len = Grapheme::length($text);
        if ($max > 0 && $len > $max) {
            $this->warn($group, $field, $len, $max);
            return false;
        }
        return true;
    }

    private function icon(array $group): ?string
    {
        $icon = trim((string) ($group['icon'] ?? ''));
        $allow = array_map('strval', (array) ($this->source['icons'] ?? []));
        return '' !== $icon && in_array($icon, $allow, true) ? $icon : null;
    }

    /** @return list<array>|null null = over-cap, group rejected */
    private function autoColumns(array $group, array $caps, string $title): ?array
    {
        $parentId = (int) ($group['category_id'] ?? 0);
        if (!isset($this->categories[$parentId])) {
            return []; // deleted parent: group simply does not render
        }
        $kids = $this->children[$parentId] ?? [];
        if ([] === $kids) {
            return [];
        }
        $hasGrandkids = false;
        foreach ($kids as $kid) {
            if (!empty($this->children[(int) $kid['id']])) {
                $hasGrandkids = true;
                break;
            }
        }
        if (!$hasGrandkids) {
            // Flat parent: one column, children are the links.
            if (count($kids) > $caps['links']) {
                $this->warn($title, 'links', count($kids), $caps['links']);
                return null;
            }
            return [[
                'title' => (string) $this->categories[$parentId]['name'],
                'url' => (string) $this->categories[$parentId]['url'],
                'links' => array_map(fn (array $c): array => $this->catLink($c), $kids),
            ]];
        }
        if (count($kids) > $caps['columns']) {
            $this->warn($title, 'columns', count($kids), $caps['columns']);
            return null;
        }
        $columns = [];
        foreach ($kids as $kid) {
            $grand = $this->children[(int) $kid['id']] ?? [];
            if (count($grand) > $caps['links']) {
                $this->warn($title, 'links', count($grand), $caps['links']);
                return null;
            }
            $columns[] = [
                'title' => (string) $kid['name'],
                'url' => (string) $kid['url'],
                'links' => [] !== $grand
                    ? array_map(fn (array $c): array => $this->catLink($c), $grand)
                    : [$this->catLink($kid)],
            ];
        }
        return $columns;
    }

    private function catLink(array $cat): array
    {
        return [
            'label' => (string) $cat['name'],
            'url' => (string) $cat['url'],
            'badge' => 0 === (int) ($cat['count'] ?? 0) ? 'بدون محصول' : null,
        ];
    }

    /** @return list<array>|null null = over-cap, group rejected */
    private function manualColumns(array $group, array $caps, string $title): ?array
    {
        $rawCols = (array) ($group['columns'] ?? []);
        if (count($rawCols) > $caps['columns']) {
            $this->warn($title, 'columns', count($rawCols), $caps['columns']);
            return null;
        }
        $columns = [];
        foreach ($rawCols as $col) {
            if (!is_array($col)) {
                continue;
            }
            $colTitle = trim((string) ($col['title'] ?? ''));
            if ('' === $colTitle
                || !$this->within($title, 'column_title', $caps['column_title'], $colTitle)) {
                return null;
            }
            $rawLinks = (array) ($col['links'] ?? []);
            if (count($rawLinks) > $caps['links']) {
                $this->warn($title, 'links', count($rawLinks), $caps['links']);
                return null;
            }
            $links = [];
            foreach ($rawLinks as $link) {
                if (!is_array($link)) {
                    continue;
                }
                $label = trim((string) ($link['label'] ?? ''));
                if ('' === $label
                    || !$this->within($title, 'link_label', $caps['link_label'], $label)) {
                    return null;
                }
                $url = $this->linkUrl($link);
                if (null !== $url) {
                    $links[] = ['label' => $label, 'url' => $url, 'badge' => null];
                }
            }
            if ([] !== $links) {
                $columns[] = ['title' => $colTitle,
                    'url' => $this->safeUrl((string) ($col['url'] ?? '')) ?? $links[0]['url'],
                    'links' => $links];
            }
        }
        return $columns;
    }

    /** Latest published articles of the chosen topics (drafts never). */
    private function withMagazine(array $group, array $columns, array $caps, string $title): ?array
    {
        $topicIds = array_map('intval', (array) ($group['article_category_ids']
            ?? $group['magazine_category_ids'] ?? []));
        if ([] === $topicIds) {
            return $columns;
        }
        $articles = array_values(array_filter(
            (array) ($this->source['articles'] ?? []),
            static fn ($a): bool => is_array($a) && 'publish' === ($a['status'] ?? '')
                && [] !== array_intersect($topicIds, array_map('intval', (array) ($a['category_ids'] ?? [])))));
        usort($articles, static fn (array $a, array $b): int =>
            strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')));
        $limit = max(1, min($caps['links'], (int) ($group['article_limit'] ?? $caps['links'])));
        $links = [];
        foreach (array_slice($articles, 0, $limit) as $a) {
            $url = $this->safeUrl((string) ($a['url'] ?? ''));
            if (null !== $url && '' !== trim((string) ($a['title'] ?? ''))) {
                $links[] = ['label' => trim((string) $a['title']), 'url' => $url, 'badge' => null];
            }
        }
        if ([] === $links) {
            return $columns;
        }
        if (count($columns) >= $caps['columns']) {
            $this->warn($title, 'columns', count($columns) + 1, $caps['columns']);
            return null;
        }
        $columns[] = ['title' => $title, 'url' => $links[0]['url'], 'links' => $links];
        return $columns;
    }

    /**
     * One manual link => canonical absolute URL or null (dropped).
     * Typed links resolve against real brands/categories/articles;
     * shop filter URLs canonicalise via CatalogCanonicalUrl with
     * brand existence checked; internal URLs must be live when a
     * live set is known; only https external survives.
     */
    private function linkUrl(array $link): ?string
    {
        if (!empty($link['brand_key'])) {
            $key = strtolower(trim((string) $link['brand_key']));
            return $this->brandExists($key) ? $this->shopUrl(['brand' => $key]) : null;
        }
        if (!empty($link['category_id'])) {
            $cat = $this->categories[(int) $link['category_id']] ?? null;
            return null === $cat ? null : (string) $cat['url'];
        }
        if (!empty($link['article_id'])) {
            foreach ((array) ($this->source['articles'] ?? []) as $a) {
                if (is_array($a) && (int) ($a['id'] ?? 0) === (int) $link['article_id']
                    && 'publish' === ($a['status'] ?? '')) {
                    return $this->safeUrl((string) $a['url']);
                }
            }
            return null;
        }
        return $this->safeUrl((string) ($link['url'] ?? ''));
    }

    private function brandExists(string $key): bool
    {
        foreach ((array) ($this->source['brands'] ?? []) as $brand) {
            if (is_array($brand) && $key === strtolower((string) ($brand['key'] ?? ''))) {
                return true;
            }
        }
        return [] === (array) ($this->source['brands'] ?? []);
    }

    private function shopUrl(array $params): string
    {
        $base = rtrim((string) ($this->source['shop_url'] ?? '/shop/'), '/') . '/';
        $canonical = CatalogCanonicalUrl::normalize(
            $params, array_map('strval', (array) ($this->source['extra_attr_slugs'] ?? [])));
        return [] === $canonical ? $base
            : $base . '?' . http_build_query($canonical, '', '&', PHP_QUERY_RFC3986);
    }

    /** Validate/canonicalise any config URL; null = drop the item. */
    public function safeUrl(string $url): ?string
    {
        $url = trim($url);
        if ('' === $url || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return null;
        }
        $home = rtrim((string) ($this->source['home_url'] ?? ''), '/');
        $shopPath = (string) parse_url((string) ($this->source['shop_url'] ?? '/shop/'), PHP_URL_PATH);
        $parts = parse_url($url);
        if (false === $parts) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ('' !== $scheme && !in_array($scheme, ['http', 'https'], true)) {
            return null; // javascript:, data:, … never render
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        $homeHost = strtolower((string) parse_url($home, PHP_URL_HOST));
        if ('' !== $host && $host !== $homeHost) {
            return 'https' === $scheme ? $url : null; // external: https only
        }
        $path = '/' . ltrim((string) ($parts['path'] ?? '/'), '/');
        parse_str((string) ($parts['query'] ?? ''), $query);
        if (rtrim($path, '/') . '/' === rtrim($shopPath, '/') . '/' && [] !== $query) {
            // Shop filter link: canonical params/order only, real brand.
            if (isset($query['brand'])) {
                foreach (explode(',', (string) $query['brand']) as $key) {
                    if (!$this->brandExists(strtolower(trim($key)))) {
                        return null;
                    }
                }
            }
            return $this->shopUrl($query);
        }
        $absolute = $home . $path . ([] !== $query
            ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $live = (array) ($this->source['live_urls'] ?? []);
        if ([] !== $live) {
            $known = array_map(static fn ($u): string => rtrim((string) $u, '/'), $live);
            foreach ($this->categories as $cat) {
                $known[] = rtrim((string) $cat['url'], '/');
            }
            foreach ((array) ($this->source['articles'] ?? []) as $article) {
                if (is_array($article) && 'publish' === ($article['status'] ?? '')) {
                    $known[] = rtrim((string) ($article['url'] ?? ''), '/');
                }
            }
            if (!in_array(rtrim($absolute, '/'), $known, true)) {
                return null; // deleted/draft target: drop silently
            }
        }
        return $absolute;
    }

    private function sectionUrl(array $group, array $columns): string
    {
        $viewAll = $this->safeUrl((string) ($group['view_all_url'] ?? ''));
        if (null !== $viewAll) {
            return $viewAll;
        }
        $parent = $this->categories[(int) ($group['category_id'] ?? 0)] ?? null;
        return null !== $parent ? (string) $parent['url'] : $columns[0]['url'];
    }

    private function sectionKey(array $group, string $title, int $i, array &$seen): string
    {
        $parent = $this->categories[(int) ($group['category_id'] ?? 0)] ?? null;
        $base = null !== $parent && '' !== (string) ($parent['slug'] ?? '')
            ? (string) $parent['slug'] : 'section-' . ($i + 1);
        $key = $base;
        $n = 2;
        while (isset($seen[$key])) {
            $key = $base . '-' . $n++;
        }
        $seen[$key] = true;
        return $key;
    }

    /** Promo card or null; invalid image/url drops the card, not menu. */
    private function featured(array $group, array $caps, string $title): ?array
    {
        $promoTitle = trim((string) ($group['promo_title'] ?? ''));
        if ('' === $promoTitle) {
            return null;
        }
        $label = trim((string) ($group['promo_label'] ?? ''));
        $subtitle = trim((string) ($group['promo_subtitle'] ?? ''));
        if (!$this->within($title, 'promo_title', $caps['promo_title'], $promoTitle)
            || !$this->within($title, 'promo_label', $caps['promo_label'], $label)
            || !$this->within($title, 'promo_subtitle', $caps['promo_subtitle'], $subtitle)) {
            return null;
        }
        $url = $this->safeUrl((string) ($group['promo_url'] ?? ''));
        if (null === $url) {
            return null;
        }
        $image = $this->promoImage($group);
        if (null === $image) {
            return null;
        }
        return ['image' => $image, 'label' => '' === $label ? null : $label,
            'title' => $promoTitle, 'subtitle' => '' === $subtitle ? null : $subtitle,
            'url' => $url];
    }

    private function promoImage(array $group): ?array
    {
        $img = is_array($group['promo_image'] ?? null) ? $group['promo_image'] : [];
        $id = (int) ($img['id'] ?? 0);
        $alt = trim((string) ($img['alt'] ?? ''));
        if ($id > 0) {
            $row = $this->source['images'][$id] ?? null;
            if (!is_array($row) || '' === trim((string) ($row['src'] ?? ''))) {
                return null; // deleted attachment
            }
            return ['src' => (string) $row['src'], 'srcset' => (string) ($row['srcset'] ?? ''),
                'alt' => '' !== $alt ? $alt : (string) ($row['alt'] ?? ''), 'is_fallback' => false];
        }
        $preset = trim((string) ($img['preset'] ?? ($group['promo_style'] ?? '')));
        $src = $this->source['presets'][$preset] ?? null;
        if (!is_string($src) || '' === $src) {
            return null;
        }
        return ['src' => $src, 'srcset' => '', 'alt' => $alt, 'is_fallback' => false];
    }

    /**
     * WP source: 1 term query + 1 visible+catalog count aggregate
     * (index facets carry ancestors) + 1 published-article query +
     * brand keys from the index. No per-group/column/link query.
     */
    public static function fromWordPress(array $options): self
    {
        $groups = (array) ($options['megamenu_groups'] ?? []);
        $source = ['categories' => [], 'brands' => [], 'articles' => [],
            'live_urls' => [], 'images' => [], 'presets' => [], 'icons' => [],
            'home_url' => function_exists('home_url') ? home_url() : '',
            'shop_url' => function_exists('wc_get_page_permalink')
                ? (string) wc_get_page_permalink('shop') : '',
            'extra_attr_slugs' => array_values(array_filter(array_map(
                static fn ($row): string => is_array($row) ? (string) ($row['slug'] ?? '') : '',
                (array) ($options['filter_attributes'] ?? []))))];
        if (class_exists('JaamStore\\UI\\Icons')) {
            $source['icons'] = array_keys(\JaamStore\UI\Icons::all_choices());
        }
        if (function_exists('get_terms')) {
            $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
            $counts = self::categoryCounts();
            foreach (is_array($terms) ? $terms : [] as $term) {
                $link = function_exists('get_term_link') ? get_term_link($term) : '';
                $source['categories'][] = ['id' => (int) $term->term_id,
                    'parent' => (int) $term->parent, 'name' => (string) $term->name,
                    'slug' => (string) $term->slug,
                    'url' => is_string($link) ? $link : '',
                    'term_order' => (int) ($term->term_order ?? 0),
                    'count' => $counts[(int) $term->term_id] ?? 0];
            }
        }
        $source['brands'] = self::brandKeys();
        if (function_exists('get_posts')) {
            foreach (get_posts(['post_type' => 'post', 'post_status' => 'publish',
                'posts_per_page' => 50, 'orderby' => 'date', 'order' => 'DESC']) as $post) {
                $source['articles'][] = ['id' => (int) $post->ID,
                    'title' => (string) $post->post_title,
                    'url' => (string) get_permalink($post), 'status' => 'publish',
                    'category_ids' => array_map('intval', (array) wp_get_post_categories($post->ID)),
                    'date' => (string) $post->post_date];
                $source['live_urls'][] = (string) get_permalink($post);
            }
            foreach (get_posts(['post_type' => 'page', 'post_status' => 'publish',
                'posts_per_page' => 200]) as $page) {
                $source['live_urls'][] = (string) get_permalink($page);
            }
        }
        $source['live_urls'][] = $source['home_url'] . '/';
        $source['live_urls'][] = $source['shop_url'];
        foreach ($groups as $group) {
            $id = (int) ($group['promo_image']['id'] ?? 0);
            if ($id > 0 && function_exists('wp_get_attachment_image_src')) {
                $src = wp_get_attachment_image_src($id, 'medium');
                if (is_array($src) && '' !== (string) $src[0]) {
                    $source['images'][$id] = ['src' => (string) $src[0], 'srcset' => '',
                        'alt' => (string) get_post_meta($id, '_wp_attachment_image_alt', true)];
                }
            }
        }
        return new self($groups, $source);
    }

    /** @return array<int,int> term id => visible+catalog count */
    private static function categoryCounts(): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_results')) {
            return [];
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $rows = $wpdb->get_results(
            "SELECT f.facet_value, COUNT(DISTINCT f.product_id) AS cnt"
            . " FROM `{$prefix}jaam_catalog_facets` f"
            . " JOIN `{$prefix}jaam_catalog_index` c ON c.product_id = f.product_id"
            . " WHERE f.facet_key = 'category'"
            . " AND c.visibility IN ('visible','catalog') GROUP BY f.facet_value",
            defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['facet_value']] = (int) $row['cnt'];
        }
        return $out;
    }

    /** @return list<array{key:string,label:string}> real brand keys */
    private static function brandKeys(): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_results')) {
            return [];
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $rows = $wpdb->get_results(
            "SELECT DISTINCT brand_key FROM `{$prefix}jaam_catalog_index`"
            . " WHERE brand_key IS NOT NULL AND brand_key <> ''",
            defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
        return array_map(static fn (array $r): array =>
            ['key' => (string) $r['brand_key'], 'label' => (string) $r['brand_key']], $rows);
    }
}
