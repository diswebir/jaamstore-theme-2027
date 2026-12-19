<?php
declare(strict_types=1);

namespace JaamStore\Navigation;

/**
 * Phase 4 step 3 data assembly (JS-P4-T23..T31 shell side): mobile
 * drawer, bottom nav and footer read ONLY the classic panel
 * (jaamstore-core OptionsStore), classic menu locations and the
 * governing megamenu DTO — nothing is hard-coded. Templates are
 * presentation-only and receive the context array built here (or an
 * explicit $args['context'] override, which is how tests render).
 *
 * Integration points for sibling builders / later phases:
 * - Megamenu DTO (step 2): filter `jaamstore_megamenu_groups` returns
 *   list of {title, icon?, url, count?, children?: [{label,url,count?}],
 *   columns?: [{title, links: [{label,url}]}]}. Until it lands, the
 *   panel `megamenu_groups` rows are the dynamic fallback (manual
 *   columns + view_all_url); no category query runs in the theme.
 * - Canonical URLs: `jaam_page_url($key)` from core when it exists;
 *   otherwise WooCommerce page permalinks + the live page slug, with
 *   AliasRedirects::PAIRS as the slug source. Menu/panel URLs that
 *   point at an alias are rewritten to canonical on output (T31).
 * - Compare badge (phase 6): filter `jaamstore_compare_count`.
 * - Live badge updates: JS listens for `jaam:badge` CustomEvents
 *   {key: 'cart'|'compare', count: n} (assets/js/navigation.js).
 */
final class ShellNav
{
    /** Persian digits for display; hrefs stay Latin. */
    public static function faDigits(string $text): string
    {
        return strtr($text, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }

    /** tel: href from a panel phone (Persian/Arabic digits normalised). */
    public static function telHref(string $phone): string
    {
        $latin = strtr(trim($phone), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $clean = (string) preg_replace('/[^0-9+]/', '', $latin);
        if ('' === $clean || '+' === $clean) {
            return '';
        }
        // Iranian mobile 09… -> +98 9…; anything else stays as entered.
        if (preg_match('/^09\d{9}$/', $clean)) {
            $clean = '+98' . substr($clean, 1);
        }
        return 'tel:' . $clean;
    }

    /**
     * Rewrite an internal alias URL to its canonical path, preserving
     * scheme/host/query/fragment. External URLs, anchors and tel/mailto
     * pass through untouched.
     *
     * @param array<string,string> $aliases alias slug => canonical slug
     */
    public static function canonicalize(string $url, array $aliases, string $homeHost): string
    {
        $url = trim($url);
        if ('' === $url || str_starts_with($url, '#')
            || preg_match('/^(tel|mailto|sms):/i', $url)) {
            return $url;
        }
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['path'])) {
            return $url;
        }
        if (isset($parts['host']) && '' !== $homeHost
            && strtolower((string) $parts['host']) !== strtolower($homeHost)) {
            return $url;
        }
        $segments = array_values(array_filter(
            explode('/', trim(rawurldecode((string) $parts['path']), '/')),
            static fn (string $s): bool => '' !== $s
        ));
        if ([] === $segments || !isset($aliases[$segments[0]])) {
            return $url;
        }
        $segments[0] = $aliases[$segments[0]];
        $path = '/' . implode('/', array_map('rawurlencode', $segments)) . '/';
        $out = isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'] . '://' . $parts['host']
                . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path
            : $path;
        if (isset($parts['query'])) {
            $out .= '?' . $parts['query'];
        }
        if (isset($parts['fragment'])) {
            $out .= '#' . $parts['fragment'];
        }
        return $out;
    }

    /**
     * Normalise classic-menu items / panel link rows to label+url,
     * dropping empty rows and canonicalising internal alias URLs.
     *
     * @param array<int,mixed>     $items
     * @param array<string,string> $aliases
     * @return list<array{label:string,url:string,icon:string}>
     */
    public static function menuLinks(array $items, array $aliases, string $homeHost): array
    {
        $flat = [];
        foreach ($items as $item) {
            $label = is_object($item) ? (string) ($item->title ?? '')
                : (string) (is_array($item) ? ($item['label'] ?? $item['title'] ?? '') : '');
            $url = is_object($item) ? (string) ($item->url ?? '')
                : (string) (is_array($item) ? ($item['url'] ?? '') : '');
            $icon = is_array($item) ? (string) ($item['icon'] ?? '') : '';
            $label = trim($label);
            $url = trim($url);
            if ('' === $label || '' === $url || !self::safeLinkUrl($url)) {
                continue;
            }
            $link = [
                'label' => $label,
                'url' => self::canonicalize($url, $aliases, $homeHost),
                'icon' => trim($icon),
            ];
            // Classic-menu settings the admin chose must survive
            // (phase-4 fix round 1, WP audit 5): target + classes.
            $target = is_object($item) ? (string) ($item->target ?? '')
                : (string) ($item['target'] ?? '');
            if ('_blank' === $target) {
                $link['target'] = '_blank';
            }
            $classes = is_object($item) ? (array) ($item->classes ?? [])
                : (array) ($item['classes'] ?? ($item['class'] ?? []));
            $classes = array_values(array_filter(array_map(
                static fn ($c): string => preg_match('/^[A-Za-z0-9_-]+$/', (string) $c)
                    ? (string) $c : '', $classes)));
            if ([] !== $classes) {
                $link['class'] = implode(' ', array_slice($classes, 0, 4));
            }
            $badge = is_array($item) ? trim((string) ($item['badge'] ?? '')) : '';
            if ('' !== $badge) {
                $link['badge'] = $badge;
            }
            // Panel rows may carry nested children directly.
            if (is_array($item) && [] !== (array) ($item['children'] ?? [])) {
                $kids = self::menuLinks((array) $item['children'], $aliases, $homeHost);
                if ([] !== $kids) {
                    $link['children'] = $kids;
                }
            }
            $id = is_object($item) ? (int) ($item->ID ?? $item->id ?? 0)
                : (int) (is_array($item) ? ($item['ID'] ?? $item['id'] ?? 0) : 0);
            $parent = is_object($item) ? (int) ($item->menu_item_parent ?? 0)
                : (int) (is_array($item)
                    ? ($item['menu_item_parent'] ?? $item['parent'] ?? 0) : 0);
            $flat[] = [$id, $parent, $link];
        }
        return self::menuTree($flat);
    }

    /**
     * Classic-menu hierarchy (phase-4 fix round 2, WP audit 2):
     * menu_item_parent nests children at EVERY level, in menu
     * order; orphans (parent deleted/filtered) and cycle members
     * are promoted to top level instead of vanishing. Items
     * without ids (panel rows) stay flat roots.
     *
     * @param list<array{0:int,1:int,2:array<string,mixed>}> $flat
     * @return list<array<string,mixed>>
     */
    private static function menuTree(array $flat): array
    {
        $known = [];
        foreach ($flat as [$id]) {
            if ($id > 0) {
                $known[$id] = true;
            }
        }
        $reached = [];
        $build = static function (int $parentId, array $seen) use (&$build, $flat, &$reached): array {
            $out = [];
            foreach ($flat as $i => [$id, $parent, $link]) {
                if ($parent !== $parentId || isset($reached[$i])
                    || ($id > 0 && isset($seen[$id]))) {
                    continue;
                }
                $reached[$i] = true;
                if ($id > 0) {
                    $kids = array_column($build($id, $seen + [$id => true]), 1);
                    if ([] !== $kids) {
                        $link['children'] = array_merge(
                            (array) ($link['children'] ?? []), $kids);
                    }
                }
                $out[] = [$i, $link];
            }
            return $out;
        };
        $rootPairs = $build(0, []);
        foreach ($flat as $i => [$id, $parent, $link]) {
            if (isset($reached[$i])) {
                continue;
            }
            // Orphan/cycle: promote, keeping its own subtree.
            $reached[$i] = true;
            if ($id > 0) {
                $kids = array_column($build($id, [$id => true]), 1);
                if ([] !== $kids) {
                    $link['children'] = array_merge(
                        (array) ($link['children'] ?? []), $kids);
                }
            }
            $rootPairs[] = [$i, $link];
        }
        // Top level keeps original menu order, orphans included.
        usort($rootPairs, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        return array_column($rootPairs, 1);
    }

    /**
     * Depth-first flatten for templates: every level renders,
     * each row carries 'depth' (0 = top) for submenu indent,
     * target/class/icon/badge untouched.
     *
     * @param array<int,mixed> $links
     * @return list<array<string,mixed>>
     */
    public static function flattenLinks(array $links, int $depth = 0): array
    {
        $out = [];
        foreach ($links as $link) {
            if (!is_array($link)) {
                continue;
            }
            $children = (array) ($link['children'] ?? []);
            unset($link['children']);
            $link['depth'] = $depth;
            $out[] = $link;
            foreach (self::flattenLinks($children, $depth + 1) as $kid) {
                $out[] = $kid;
            }
        }
        return $out;
    }

    /** Link URL safe to render: no javascript:/data:/backslash tricks. */
    public static function safeLinkUrl(string $url): bool
    {
        $url = trim($url);
        if ('' === $url || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return false;
        }
        if (str_starts_with($url, '#') || preg_match('/^(tel|mailto|sms):/i', $url)) {
            return true;
        }
        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }
        return 1 === preg_match('#^https?://#i', $url);
    }

    /**
     * Bottom-nav active tab from the current path: exact canonical
     * match (account sub-pages count as account); product/shop pages
     * activate nothing — home is never lit by a sub-page.
     *
     * @param array<string,string> $urls key => canonical URL
     */
    public static function activeTab(string $currentPath, array $urls): ?string
    {
        $current = '/' . trim(rawurldecode($currentPath), '/') . '/';
        if ('//' === $current) {
            $current = '/';
        }
        foreach ($urls as $key => $url) {
            $path = '/' . trim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/') . '/';
            if ('//' === $path) {
                $path = '/';
            }
            if ($current === $path) {
                return $key;
            }
            if ('account' === $key && '/' !== $path && str_starts_with($current, $path)) {
                return $key;
            }
        }
        return null;
    }

    /**
     * Normalise megamenu DTO groups (step 2) or panel megamenu_groups
     * rows into the one drawer shape. icon=null renders no icon.
     *
     * @param array<int,mixed>     $groups
     * @param array<string,string> $aliases
     * @return list<array{title:string,icon:?string,url:string,count:?int,
     *   children:list<array{label:string,url:string,count:?int}>,
     *   columns:list<array{title:string,links:list<array{label:string,url:string,icon:string}>}>}>
     */
    public static function normalizeGroups(array $groups, array $aliases, string $homeHost, bool $rawPanel = false): array
    {
        // Caps from the phase-2 schema canon when core is live;
        // the literals only mirror it for degrade mode.
        $caps = ['groups' => 8, 'columns' => 6, 'links' => 12];
        if (class_exists('JaamStoreCore\\Options\\OptionsSchema')) {
            $def = \JaamStoreCore\Options\OptionsSchema::fields()['megamenu_groups'] ?? [];
            $caps['groups'] = (int) ($def['max_items'] ?? $caps['groups']);
            $caps['columns'] = (int) ($def['item']['columns']['max_items'] ?? $caps['columns']);
            $caps['links'] = (int) ($def['item']['columns']['item']['links']['max_items'] ?? $caps['links']);
        }
        $iconAllow = class_exists('JaamStore\\UI\\Icons')
            ? array_keys(\JaamStore\UI\Icons::all_choices()) : [];
        $out = [];
        foreach (array_slice($groups, 0, max(0, $caps['groups'])) as $group) {
            if (!is_array($group)) {
                continue;
            }
            $title = trim((string) ($group['title'] ?? $group['label'] ?? ''));
            if ('' === $title) {
                continue;
            }
            $icon = trim((string) ($group['icon'] ?? ''));
            if ($rawPanel && [] !== $iconAllow && !in_array($icon, $iconAllow, true)) {
                $icon = ''; // raw fallback never invents an icon
            }
            $children = [];
            foreach ((array) ($group['children'] ?? []) as $child) {
                if (!is_array($child)) {
                    continue;
                }
                $label = trim((string) ($child['label'] ?? $child['title'] ?? ''));
                $url = trim((string) ($child['url'] ?? ''));
                if ('' === $label || '' === $url) {
                    continue;
                }
                if (!self::safeLinkUrl($url)) {
                    continue;
                }
                $childOut = [
                    'label' => $label,
                    'url' => self::canonicalize($url, $aliases, $homeHost),
                    'count' => isset($child['count']) ? (int) $child['count'] : null,
                ];
                if ('' !== trim((string) ($child['badge'] ?? ''))) {
                    $childOut['badge'] = trim((string) $child['badge']);
                }
                $children[] = $childOut;
            }
            $columns = [];
            foreach (array_slice((array) ($group['columns'] ?? []), 0, max(0, $caps['columns'])) as $column) {
                if (!is_array($column)) {
                    continue;
                }
                $links = array_slice(self::menuLinks(
                    (array) ($column['links'] ?? []), $aliases, $homeHost),
                    0, max(0, $caps['links']));
                if ([] === $links) {
                    continue;
                }
                $columns[] = [
                    'title' => trim((string) ($column['title'] ?? '')),
                    'links' => $links,
                ];
            }
            $groupUrl = trim((string) ($group['url'] ?? $group['view_all_url'] ?? ''));
            $featured = null;
            $rawFeatured = is_array($group['featured'] ?? null) ? $group['featured'] : null;
            if (null !== $rawFeatured
                && '' !== trim((string) ($rawFeatured['title'] ?? ''))
                && self::safeLinkUrl((string) ($rawFeatured['url'] ?? ''))) {
                $featured = [
                    'title' => trim((string) $rawFeatured['title']),
                    'url' => self::canonicalize((string) $rawFeatured['url'], $aliases, $homeHost),
                    'image' => (string) ($rawFeatured['image']['src'] ?? ''),
                ];
            }
            $out[] = [
                'title' => $title,
                'icon' => '' !== $icon ? $icon : null,
                'url' => self::safeLinkUrl($groupUrl)
                    ? self::canonicalize($groupUrl, $aliases, $homeHost) : '',
                'count' => isset($group['count']) ? (int) $group['count'] : null,
                'children' => $children,
                'columns' => $columns,
                'featured' => $featured,
            ];
        }
        return $out;
    }

    /** Copyright line; `{year}` / `%year%` placeholder auto-updates. */
    public static function copyright(string $text, string $yearFa): string
    {
        return trim(str_replace(['{year}', '%year%'], $yearFa, trim($text)));
    }

    /** @return array<string,string> alias slug => canonical slug (core map) */
    public static function aliasMap(): array
    {
        $map = [];
        if (class_exists('JaamStoreCore\\Migration\\AliasRedirects')) {
            foreach (\JaamStoreCore\Migration\AliasRedirects::PAIRS as $pair) {
                $map[(string) $pair[0]] = (string) $pair[1];
            }
        }
        return $map;
    }

    /**
     * Canonical URL for a shell destination key. Core jaam_page_url()
     * wins when present; else WooCommerce permalinks, else the live
     * page with the canonical slug, else home + canonical slug.
     */
    /** @var array<string,string> per-request memo (SEO audit 1) */
    private static array $pageUrlMemo = [];

    public static function resetMemo(): void
    {
        self::$pageUrlMemo = [];
    }

    public static function pageUrl(string $key): string
    {
        if (array_key_exists($key, self::$pageUrlMemo)) {
            return self::$pageUrlMemo[$key];
        }
        return self::$pageUrlMemo[$key] = self::resolvePageUrl($key);
    }

    private static function resolvePageUrl(string $key): string
    {
        if (function_exists('jaam_page_url')) {
            $url = jaam_page_url($key);
            if (is_string($url) && '' !== $url) {
                return $url;
            }
        }
        $woo = ['shop' => 'shop', 'cart' => 'cart', 'my_account' => 'myaccount'];
        if (isset($woo[$key]) && function_exists('wc_get_page_permalink')) {
            $wooId = function_exists('wc_get_page_id')
                ? (int) wc_get_page_id($woo[$key]) : 0;
            $wooPage = $wooId > 0 && function_exists('get_post')
                ? get_post($wooId) : null;
            if ($wooId <= 0 || (is_object($wooPage)
                && 'publish' === (string) ($wooPage->post_status ?? '')
                && 'page' === (string) ($wooPage->post_type ?? 'page'))) {
                $url = wc_get_page_permalink($woo[$key]);
                if (is_string($url) && '' !== $url) {
                    return $url;
                }
            }
        }
        $slug = $key;
        if (class_exists('JaamStoreCore\\Migration\\AliasRedirects')) {
            $pairs = \JaamStoreCore\Migration\AliasRedirects::PAIRS;
            $slug = (string) ($pairs[$key][1] ?? $key);
        }
        if (function_exists('get_page_by_path') && function_exists('get_permalink')) {
            $page = get_page_by_path($slug);
            if (is_object($page)
                && 'publish' === (string) ($page->post_status ?? '')
                && 'page' === (string) ($page->post_type ?? 'page')) {
                $url = get_permalink($page);
                if (is_string($url) && '' !== $url) {
                    return $url;
                }
            }
        }
        return function_exists('home_url') ? home_url('/' . $slug . '/') : '/' . $slug . '/';
    }

    /** @return array<string,mixed> panel values, [] in degrade mode */
    private static function options(): array
    {
        if (!class_exists('JaamStoreCore\\Options\\OptionsStore')
            || !isset($GLOBALS['wpdb'])) {
            return [];
        }
        try {
            return \JaamStoreCore\Options\OptionsStore::make()->get();
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return list<mixed> classic menu items for a location, [] if unassigned */
    private static function menuItems(string $location): array
    {
        if (!function_exists('get_nav_menu_locations')
            || !function_exists('wp_get_nav_menu_items')) {
            return [];
        }
        $locations = get_nav_menu_locations();
        $menuId = (int) ($locations[$location] ?? 0);
        if ($menuId <= 0) {
            return [];
        }
        $items = wp_get_nav_menu_items($menuId);
        return is_array($items) ? array_values($items) : [];
    }

    /**
     * Desktop nav-bar links: classic desktop_bar menu first;
     * when it is empty the panel tab-3 desktop_nav repeater is
     * consumed (phase-4 fix round 1, merchant m1 — the field
     * was dead). Priority is stated in the field hint.
     */
    public static function desktopNavLinks(): array
    {
        $home = function_exists('home_url') ? home_url('/') : '/';
        $host = (string) parse_url($home, PHP_URL_HOST);
        $links = self::menuLinks(self::menuItems('desktop_bar'), self::aliasMap(), $host);
        if ([] === $links) {
            $values = self::options();
            $links = self::menuLinks(
                (array) ($values['desktop_nav'] ?? []), self::aliasMap(), $host);
        }
        return array_slice($links, 0, 8);
    }

    /**
     * Full shell context for footer.php / mobile-drawer / mobile-bottom.
     * Every value comes from the panel, classic menus, WooCommerce or
     * core filters; fallbacks are canonical-route links, never content.
     *
     * @return array<string,mixed>
     */
    public static function context(): array
    {
        $values = self::options();
        $str = static fn (string $key): string => is_string($values[$key] ?? null)
            ? trim($values[$key]) : '';
        $home = function_exists('home_url') ? home_url('/') : '/';
        $host = (string) parse_url($home, PHP_URL_HOST);
        $aliases = self::aliasMap();

        $brand = $str('brand_name');
        if ('' === $brand && function_exists('get_bloginfo')) {
            $brand = trim((string) get_bloginfo('name'));
        }
        $logo = is_array($values['logo_image'] ?? null) ? $values['logo_image'] : [];
        $logoUrl = '';
        $logoSrcset = '';
        if ((int) ($logo['id'] ?? 0) > 0 && function_exists('wp_get_attachment_image_url')) {
            $logoUrl = (string) (wp_get_attachment_image_url((int) $logo['id'], 'thumbnail') ?: '');
            $logoSrcset = function_exists('wp_get_attachment_image_srcset')
                ? (string) (wp_get_attachment_image_srcset((int) $logo['id'], 'thumbnail') ?: '') : '';
        }

        $fallback = static fn (array $defs): array => self::menuLinks(
            array_map(
                static fn (array $d): array => ['label' => $d[0], 'url' => self::pageUrl($d[1])],
                $defs
            ),
            $aliases,
            $host
        );
        $quick = self::menuLinks(self::menuItems('footer_quick'), $aliases, $host);
        if ([] === $quick) {
            $quick = $fallback([
                [__('فروشگاه', 'jaamstore'), 'shop'],
                [__('مجله', 'jaamstore'), 'blog'],
                [__('مقایسه', 'jaamstore'), 'compare'],
                [__('علاقه‌مندی‌ها', 'jaamstore'), 'wishlist'],
                [__('حساب کاربری', 'jaamstore'), 'my_account'],
            ]);
        }
        $service = self::menuLinks(self::menuItems('footer_service'), $aliases, $host);
        if ([] === $service) {
            $service = $fallback([
                [__('پیگیری سفارش', 'jaamstore'), 'tracing'],
                [__('سوالات متداول', 'jaamstore'), 'faq'],
                [__('قوانین و مقررات', 'jaamstore'), 'terms'],
                [__('مجوزها', 'jaamstore'), 'licenses'],
                [__('ارتباط با ما', 'jaamstore'), 'contact'],
            ]);
        }
        // Drawer shortcuts: classic menu wins, then panel repeater,
        // then canonical defaults (shop/categories/price/compare).
        $shortcuts = self::menuLinks(self::menuItems('mobile_shortcuts'), $aliases, $host);
        if ([] === $shortcuts) {
            $shortcuts = self::menuLinks(
                (array) ($values['mobile_shortcuts'] ?? []),
                $aliases,
                $host
            );
        }
        if ([] === $shortcuts) {
            $shortcuts = $fallback([
                [__('فروشگاه', 'jaamstore'), 'shop'],
                [__('همه دسته‌بندی‌ها', 'jaamstore'), 'categories'],
                [__('لیست قیمت', 'jaamstore'), 'daily-price'],
                [__('مقایسه', 'jaamstore'), 'compare'],
            ]);
        }

        // DTO filter registered (core live) => its result is
        // authoritative EVEN when empty: an over-cap/rejected
        // group must not resurrect via the raw panel rows
        // (phase-4 fix round 1, architect 2). Raw fallback only
        // when core is absent, and then capped+validated.
        $groups = function_exists('apply_filters')
            ? apply_filters('jaamstore_megamenu_groups', null) : null;
        $rawPanel = false;
        if (!is_array($groups)) {
            $groups = (array) ($values['megamenu_groups'] ?? []);
            $rawPanel = true;
        }

        $socials = [];
        foreach ([
            'social_instagram' => __('اینستاگرام', 'jaamstore'),
            'social_telegram' => __('تلگرام', 'jaamstore'),
            'social_whatsapp' => __('واتساپ', 'jaamstore'),
            'social_eitaa' => __('ایتا', 'jaamstore'),
            'social_rubika' => __('روبیکا', 'jaamstore'),
        ] as $key => $label) {
            if ('' !== $str($key)) {
                $socials[] = ['label' => $label, 'url' => $str($key), 'icon' => ''];
            }
        }

        $cartCount = 0;
        if (function_exists('WC') && null !== WC() && isset(WC()->cart) && WC()->cart) {
            $cartCount = (int) WC()->cart->get_cart_contents_count();
        }
        $compareCount = function_exists('apply_filters')
            ? (int) apply_filters('jaamstore_compare_count', 0) : 0;

        $tabUrls = [
            'home' => $home,
            'compare' => self::pageUrl('compare'),
            'cart' => self::pageUrl('cart'),
            'account' => self::pageUrl('my_account'),
        ];
        $currentPath = (string) parse_url(
            (string) ($_SERVER['REQUEST_URI'] ?? '/'),
            PHP_URL_PATH
        );
        $active = self::activeTab('' !== $currentPath ? $currentPath : '/', $tabUrls);

        $yearFa = self::faDigits(
            function_exists('wp_date') ? (string) wp_date('Y') : date('Y')
        );

        return [
            'brand_name' => $brand,
            'logo_url' => $logoUrl,
            'logo_srcset' => $logoSrcset,
            'logo_alt' => trim((string) ($logo['alt'] ?? '')),
            'home_url' => $home,
            'about_text' => $str('about_text'),
            'address' => $str('store_address'),
            'contact_url' => self::pageUrl('contact'),
            'quick_links' => $quick,
            'service_links' => $service,
            'consult_mobile' => $str('consult_mobile'),
            'landline_phone' => $str('landline_phone'),
            'contact_email' => $str('contact_email'),
            'socials' => $socials,
            'copyright' => self::copyright($str('footer_copyright'), $yearFa),
            'back_to_top' => !isset($values['back_to_top_enabled'])
                || true === $values['back_to_top_enabled'],
            'shortcuts' => array_slice($shortcuts, 0, 4),
            'groups' => self::normalizeGroups((array) $groups, $aliases, $host, $rawPanel),
            'tabs' => [
                ['key' => 'home', 'label' => __('خانه', 'jaamstore'), 'url' => $tabUrls['home'],
                    'icon' => 'home', 'active' => 'home' === $active, 'badge' => 0],
                ['key' => 'categories', 'label' => __('دسته‌بندی', 'jaamstore'), 'url' => '',
                    'icon' => 'layout-grid', 'active' => false, 'badge' => 0],
                ['key' => 'compare', 'label' => __('مقایسه', 'jaamstore'), 'url' => $tabUrls['compare'],
                    'icon' => 'arrow-right-left', 'active' => 'compare' === $active,
                    'badge' => max(0, $compareCount)],
                ['key' => 'cart', 'label' => __('سبد خرید', 'jaamstore'), 'url' => $tabUrls['cart'],
                    'icon' => 'shopping-cart', 'active' => 'cart' === $active,
                    'badge' => max(0, $cartCount)],
                ['key' => 'account', 'label' => __('حساب من', 'jaamstore'), 'url' => $tabUrls['account'],
                    'icon' => 'user-round', 'active' => 'account' === $active, 'badge' => 0],
            ],
        ];
    }
}
