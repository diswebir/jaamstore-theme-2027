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

    /**
     * Manual links whose internal URL resolves to nothing live
     * are dropped by safeUrl — name them instead of silence
     * (phase-4 fix round 2, WP audit 1). External https and
     * typed (category/article/brand) links are not judged here.
     *
     * @param list<string> $liveUrls
     * @return list<string>
     */
    private static function droppedLinkWarnings(array $group, string $title, array $liveUrls): array
    {
        $livePaths = [];
        $liveHosts = [];
        foreach ($liveUrls as $u) {
            $livePaths[rtrim((string) parse_url((string) $u, PHP_URL_PATH), '/')] = true;
            $liveHosts[strtolower((string) parse_url((string) $u, PHP_URL_HOST))] = true;
        }
        $out = [];
        foreach ((array) ($group['columns'] ?? []) as $col) {
            foreach ((array) ($col['links'] ?? []) as $link) {
                if (!is_array($link) || '' === trim((string) ($link['url'] ?? ''))
                    || !empty($link['category_id']) || !empty($link['article_id'])
                    || !empty($link['brand_key'])) {
                    continue;
                }
                $url = trim((string) $link['url']);
                $host = strtolower((string) parse_url($url, PHP_URL_HOST));
                if ('' !== $host && !isset($liveHosts[$host])) {
                    continue; // external https: merchant's choice
                }
                $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');
                if (!isset($livePaths[$path])) {
                    $out[] = sprintf(
                        'لینک «%s» در گروه «%s» به نشانی زنده‌ای نمی‌رسد و در سایت نشان داده نمی‌شود؛ نشانی آن را بررسی کنید.',
                        trim((string) ($link['label'] ?? '')), $title);
                }
            }
        }
        return $out;
    }

    /**
     * Live URLs for every internal URL the config references
     * (view-all, promo, manual links): published post/page/
     * product, term archive (product_cat/category/any public
     * taxonomy), WooCommerce account endpoint — a valid manual
     * link to any of those must survive safeUrl (fix round 2).
     *
     * @param list<mixed> $groups
     * @return list<string>
     */
    public static function referencedLiveUrls(array $groups, string $homeUrl): array
    {
        $home = rtrim($homeUrl, '/');
        $refs = [];
        foreach ($groups as $group) {
            if (!is_array($group)) {
                continue;
            }
            foreach (['view_all_url', 'promo_url'] as $k) {
                if ('' !== trim((string) ($group[$k] ?? ''))) {
                    $refs[] = (string) $group[$k];
                }
            }
            foreach ((array) ($group['columns'] ?? []) as $col) {
                foreach ((array) ($col['links'] ?? []) as $link) {
                    if (is_array($link) && '' !== trim((string) ($link['url'] ?? ''))) {
                        $refs[] = (string) $link['url'];
                    }
                }
            }
        }
        $out = [];
        foreach (array_unique($refs) as $ref) {
            $live = self::refLiveUrl($ref, $home);
            if (null !== $live) {
                $out[$live] = $live;
            }
        }
        return array_values($out);
    }

    /** One referenced internal URL => its live URL or null. */
    private static function refLiveUrl(string $ref, string $home): ?string
    {
        $ref = trim($ref);
        if ('' === $ref || preg_match('/[\x00-\x20\x7f\\\\]/', $ref)) {
            return null;
        }
        $parts = parse_url($ref);
        if (false === $parts) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ('' !== $scheme && !in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ('' !== $host && $host !== strtolower((string) parse_url($home, PHP_URL_HOST))) {
            return null; // external: safeUrl's https rule decides
        }
        $path = '/' . ltrim((string) ($parts['path'] ?? '/'), '/');
        if ('/' === $path) {
            return $home . '/';
        }
        $segments = array_values(array_filter(explode('/', trim($path, '/'))));
        // WooCommerce account endpoint + valid subpath
        // (/my-account/orders/, /my-account/orders/2/,
        // /my-account/edit-address/billing/,
        // /my-account/view-order/42/): url_to_postid resolves
        // these to the account page, so the endpoint shape is
        // judged first, against the real account page +
        // configured endpoint slugs (fix round 3, WP audit 2).
        // A configured slug REPLACES the default, and Woo
        // option names use underscores (…_edit_address_…).
        if (count($segments) >= 2 && function_exists('url_to_postid')) {
            // key => [default slug, option, allowed tail shape]
            $endpoints = [
                'orders' => ['orders', 'woocommerce_myaccount_orders_endpoint', 'page'],
                'view-order' => ['view-order', 'woocommerce_myaccount_view_order_endpoint', 'id'],
                'downloads' => ['downloads', 'woocommerce_myaccount_downloads_endpoint', 'none'],
                'edit-address' => ['edit-address', 'woocommerce_myaccount_edit_address_endpoint', 'address'],
                'edit-account' => ['edit-account', 'woocommerce_myaccount_edit_account_endpoint', 'none'],
                'payment-methods' => ['payment-methods', 'woocommerce_myaccount_payment_methods_endpoint', 'none'],
                'add-payment-method' => ['add-payment-method', 'woocommerce_myaccount_add_payment_method_endpoint', 'none'],
                'delete-payment-method' => ['delete-payment-method', 'woocommerce_myaccount_delete_payment_method_endpoint', 'opt-id'],
                'set-default-payment-method' => ['set-default-payment-method', 'woocommerce_myaccount_set_default_payment_method_endpoint', 'opt-id'],
                'lost-password' => ['lost-password', 'woocommerce_myaccount_lost_password_endpoint', 'none'],
                'customer-logout' => ['customer-logout', 'woocommerce_logout_endpoint', 'none'],
            ];
            $slugs = [];
            foreach ($endpoints as $key => [$default, $option, $tail]) {
                $opt = function_exists('get_option') ? get_option($option) : false;
                $slug = is_string($opt) && '' !== trim($opt, '/')
                    ? trim($opt, '/') : $default;
                $slugs[$slug] = $tail;
            }
            // Split parent/endpoint/tail at every depth so a
            // nested account page works too.
            for ($i = count($segments) - 1; $i >= 1; $i--) {
                $endpoint = rawurldecode((string) $segments[$i]);
                if (!isset($slugs[$endpoint])) {
                    continue;
                }
                $rest = array_map('rawurldecode',
                    array_slice($segments, $i + 1));
                $tailOk = match ($slugs[$endpoint]) {
                    'page', 'opt-id' => [] === $rest
                        || (1 === count($rest) && ctype_digit($rest[0])),
                    'id' => 1 === count($rest) && ctype_digit($rest[0]),
                    'address' => [] === $rest
                        || (1 === count($rest)
                            && in_array($rest[0], ['billing', 'shipping'], true)),
                    default => [] === $rest,
                };
                if (!$tailOk) {
                    continue;
                }
                $parent = '/' . implode('/', array_slice($segments, 0, $i)) . '/';
                $parentId = (int) url_to_postid($home . $parent);
                $accountId = function_exists('wc_get_page_id')
                    ? (int) wc_get_page_id('myaccount') : 0;
                $isAccount = $accountId > 0 ? $parentId === $accountId
                    : in_array(rawurldecode((string) $segments[$i - 1]),
                        ['my-account', 'my_account'], true);
                if ($isAccount && $parentId > 0 && function_exists('get_post_status')
                    && 'publish' === get_post_status($parentId)) {
                    return $home . $path;
                }
            }
        }
        // Term archive (/product-category/phones/, /category/news/).
        if (count($segments) >= 2 && function_exists('get_taxonomies')
            && function_exists('get_term_by')) {
            $taxonomies = get_taxonomies(['public' => true], 'objects');
            foreach (is_array($taxonomies) ? $taxonomies : [] as $taxonomy => $obj) {
                $slug = is_object($obj) && is_array($obj->rewrite ?? null)
                    ? (string) ($obj->rewrite['slug'] ?? '') : '';
                if ('' === $slug) {
                    $slug = 'category' === $taxonomy ? 'category'
                        : ('product_cat' === $taxonomy ? 'product-category' : (string) $taxonomy);
                }
                $slugSegs = array_values(array_filter(explode('/', trim($slug, '/'))));
                // Archive pagination (/…/phones/page/2/) is the
                // same live archive (fix round 3).
                $termSegs = $segments;
                $paginated = count($segments) >= 3
                    && 'page' === rawurldecode((string) $segments[count($segments) - 2])
                    && ctype_digit(rawurldecode((string) end($segments)));
                if ($paginated) {
                    $termSegs = array_slice($segments, 0, -2);
                }
                if (count($termSegs) <= count($slugSegs)
                    || array_map('rawurldecode', array_slice($termSegs, 0, count($slugSegs)))
                        !== $slugSegs) {
                    continue;
                }
                $term = get_term_by('slug',
                    rawurldecode((string) end($termSegs)), (string) $taxonomy);
                if (is_object($term)) {
                    if ($paginated) {
                        return $home . $path;
                    }
                    $link = function_exists('get_term_link') ? get_term_link($term) : '';
                    return is_string($link) && '' !== $link ? $link : $home . $path;
                }
            }
        }
        // Author archive (/author/<nicename>/[/page/N/]) and
        // public CPT archive (/books/[/page/N/], has_archive
        // string = its slug) — fix round 3, WP audit 2.
        $decoded = array_map('rawurldecode', $segments);
        $pageTail = static fn (array $segs): bool => [] === $segs
            || (2 === count($segs) && 'page' === $segs[0]
                && ctype_digit((string) $segs[1]));
        $authorBase = isset($GLOBALS['wp_rewrite'])
            && is_object($GLOBALS['wp_rewrite'])
            && is_string($GLOBALS['wp_rewrite']->author_base ?? null)
            && '' !== $GLOBALS['wp_rewrite']->author_base
            ? trim($GLOBALS['wp_rewrite']->author_base, '/') : 'author';
        $authorSegs = array_values(array_filter(explode('/', $authorBase)));
        if (function_exists('get_user_by')
            && count($decoded) > count($authorSegs)
            && array_slice($decoded, 0, count($authorSegs)) === $authorSegs
            && $pageTail(array_slice($decoded, count($authorSegs) + 1))
            && is_object(get_user_by('slug', $decoded[count($authorSegs)]))) {
            return $home . $path;
        }
        if (function_exists('get_post_types')) {
            $types = get_post_types(
                ['public' => true, 'has_archive' => true], 'objects');
            foreach (is_array($types) ? $types : [] as $type => $obj) {
                if (!is_object($obj) || empty($obj->public)
                    || empty($obj->has_archive) || false === ($obj->rewrite ?? null)) {
                    continue;
                }
                $slug = is_string($obj->has_archive) && '' !== $obj->has_archive
                    ? $obj->has_archive
                    : (is_array($obj->rewrite ?? null)
                        && '' !== (string) ($obj->rewrite['slug'] ?? '')
                        ? (string) $obj->rewrite['slug'] : (string) $type);
                $slugSegs = array_values(array_filter(explode('/', trim($slug, '/'))));
                if ([] !== $slugSegs
                    && array_slice($decoded, 0, count($slugSegs)) === $slugSegs
                    && $pageTail(array_slice($decoded, count($slugSegs)))) {
                    return $home . $path;
                }
            }
        }
        // Published post/page/product.
        if (function_exists('url_to_postid')) {
            $id = (int) url_to_postid($home . $path);
            if ($id > 0 && function_exists('get_post_status')
                && 'publish' === get_post_status($id)) {
                $permalink = function_exists('get_permalink') ? get_permalink($id) : '';
                return is_string($permalink) && '' !== $permalink
                    ? $permalink : $home . $path;
            }
        }
        return null;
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
        $badgeOn = false !== ($this->source['empty_badge_enabled'] ?? true);
        return [
            'label' => (string) $cat['name'],
            'url' => (string) $cat['url'],
            'badge' => $badgeOn && 0 === (int) ($cat['count'] ?? 0)
                ? 'بدون محصول' : null,
        ];
    }

    /**
     * Merchant-facing config health (fix round 1, merchant m3):
     * groups that silently never render because nothing feeds
     * them, named in Persian for the panel notice. Pure config
     * check — no WP query, safe on every panel load.
     *
     * @param list<mixed> $groups tab-3 megamenu_groups
     * @return list<string>
     */
    /**
     * @param list<mixed> $groups
     * @param list<string>|null $liveUrls referenced live URLs
     *        (referencedLiveUrls); null = config-only check
     * @return list<string>
     */
    public static function configWarnings(array $groups, ?array $liveUrls = null): array
    {
        $caps = self::caps();
        $out = [];
        foreach ($groups as $i => $group) {
            if (!is_array($group)) {
                continue;
            }
            $title = trim((string) ($group['title'] ?? ''));
            if ('' === $title) {
                continue;
            }
            if ($i >= $caps['groups']) {
                $out[] = sprintf('گروه «%s» بیش از سقف %d گروه است و در سایت نشان داده نمی‌شود.',
                    $title, $caps['groups']);
                continue;
            }
            $magazine = (int) ($group['magazine_category_id'] ?? 0) > 0
                || [] !== (array) ($group['article_category_ids'] ?? []);
            if ('manual' === ($group['mode'] ?? 'auto')) {
                $hasLinks = false;
                foreach ((array) ($group['columns'] ?? []) as $col) {
                    if (is_array($col) && [] !== (array) ($col['links'] ?? [])) {
                        $hasLinks = true;
                    }
                }
                if (!$hasLinks && !$magazine) {
                    $out[] = sprintf('گروه «%s» دستی است ولی ستون/لینک یا دسته مجله ندارد و در سایت نشان داده نمی‌شود.', $title);
                }
            } elseif ((int) ($group['category_id'] ?? 0) <= 0 && !$magazine) {
                $out[] = sprintf('گروه «%s» دسته مادر یا دسته مجله انتخاب نشده و در سایت نشان داده نمی‌شود؛ در تب هدر برایش دسته مادر یا دسته مجله برگزینید.', $title);
            }
            if (null !== $liveUrls) {
                foreach (self::droppedLinkWarnings($group, $title, $liveUrls) as $w) {
                    $out[] = $w;
                }
            }
        }
        return $out;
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
        if ([] === $topicIds && (int) ($group['magazine_category_id'] ?? 0) > 0) {
            $topicIds = [(int) $group['magazine_category_id']];
        }
        if ([] === $topicIds) {
            return $columns;
        }
        // Subcategory articles count (fix round 2, WP audit 3):
        // the WP fetch ('category' => cid) already includes
        // descendants, so the filter must accept the chosen
        // category plus its descendants, not the exact id only.
        $allowed = $topicIds;
        foreach ($topicIds as $tid) {
            $allowed = array_merge($allowed, array_map('intval',
                (array) ($this->source['magazine_category_ids'][$tid] ?? [])));
        }
        $articles = array_values(array_filter(
            (array) ($this->source['articles'] ?? []),
            static fn ($a): bool => is_array($a) && 'publish' === ($a['status'] ?? '')
                && [] !== array_intersect($allowed, array_map('intval', (array) ($a['category_ids'] ?? [])))));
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
        if ('' === $url || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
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
        if (preg_match('#(^|/)\.\.(/|$)#', rawurldecode($path))) {
            return null; // traversal never renders
        }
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
        $fragment = (string) ($parts['fragment'] ?? '');
        $absolute = $home . $path . ([] !== $query
            ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '')
            . ('' !== $fragment ? '#' . $fragment : '');
        $live = (array) ($this->source['live_urls'] ?? []);
        if ([] !== $live) {
            // Liveness is judged on the PATH: a query/fragment
            // variant of a live page (/compare/?ids=1,2) is the
            // same live target (fix round 2, WP audit 1).
            $known = [];
            $addPath = static function (string $u) use (&$known): void {
                $known[rtrim((string) parse_url($u, PHP_URL_PATH), '/')] = true;
            };
            foreach ($live as $u) {
                $addPath((string) $u);
            }
            foreach ($this->categories as $cat) {
                $addPath((string) $cat['url']);
            }
            foreach ((array) ($this->source['articles'] ?? []) as $article) {
                if (is_array($article) && 'publish' === ($article['status'] ?? '')) {
                    $addPath((string) ($article['url'] ?? ''));
                }
            }
            if (!isset($known[rtrim($path, '/')])) {
                return null; // deleted/draft target: drop + panel warning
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
        $preset = trim((string) ($img['preset'] ?? ''));
        if ('' === $preset) {
            // Stored image rows always carry preset='' — the
            // style preset is the fallback (live-probe find).
            $preset = trim((string) ($group['promo_style'] ?? ''));
        }
        $src = $this->source['presets'][$preset] ?? null;
        if (!is_string($src) || '' === $src) {
            return null;
        }
        return ['src' => $src, 'srcset' => '', 'alt' => $alt, 'is_fallback' => false];
    }

    /**
     * WP source, bounded by the CONFIG (fix round 1, WP audit
     * 4 + SEO 7): only configured category subtrees, only the
     * chosen magazine categories (links-cap newest each), only
     * typed article ids, and live-URL checks resolve only the
     * URLs the config actually references (url_to_postid) —
     * never "latest 50 posts / 200 pages / every term", which
     * silently dropped older manual targets. Article category
     * ids come from ONE wp_get_object_terms call (no N+1).
     */
    public static function fromWordPress(array $options): self
    {
        $groups = (array) ($options['megamenu_groups'] ?? []);
        $caps = self::caps();
        $source = ['categories' => [], 'brands' => [], 'articles' => [],
            'live_urls' => [], 'images' => [], 'presets' => [], 'icons' => [],
            'empty_badge_enabled' => false !== ($options['megamenu_empty_badge_enabled'] ?? true),
            'home_url' => function_exists('home_url') ? home_url() : '',
            'shop_url' => function_exists('wc_get_page_permalink')
                ? (string) wc_get_page_permalink('shop') : '',
            'extra_attr_slugs' => array_values(array_filter(array_map(
                static fn ($row): string => is_array($row) ? (string) ($row['slug'] ?? '') : '',
                (array) ($options['filter_attributes'] ?? []))))];
        if (class_exists('JaamStore\\UI\\Icons')) {
            $source['icons'] = array_keys(\JaamStore\UI\Icons::all_choices());
        }
        // Promo style presets (fix round 1 live probe: the
        // preset map was never populated in WP, so a promo
        // without an attachment image silently vanished).
        // Only presets whose file actually ships are offered.
        if (function_exists('get_template_directory')
            && function_exists('get_template_directory_uri')) {
            $presetFiles = [
                'promo-phones' => 'store/phones.webp',
                'promo-gear' => 'store/gear.webp',
                'promo-mac' => 'store/air.webp',
                'promo-used' => 'studio-640.webp',
                'promo-journal' => 'store/note.webp',
            ];
            foreach ($presetFiles as $style => $rel) {
                if (is_readable(get_template_directory() . '/assets/images/' . $rel)) {
                    $source['presets'][$style] =
                        get_template_directory_uri() . '/assets/images/' . $rel;
                }
            }
            // Merchant-chosen studio preset on the image field.
            foreach ($groups as $group) {
                $preset = trim((string) ($group['promo_image']['preset'] ?? ''));
                if ('' !== $preset && !isset($source['presets'][$preset])
                    && 1 === preg_match('#^(store|fallbacks)/[A-Za-z0-9._-]+\.webp$#', $preset)
                    && is_readable(get_template_directory() . '/assets/images/' . $preset)) {
                    $source['presets'][$preset] =
                        get_template_directory_uri() . '/assets/images/' . $preset;
                }
            }
        }
        // What the config references — the only things fetched.
        $roots = $autoParents = $magazineCats = $articleIds = [];
        foreach ($groups as $group) {
            if (!is_array($group)) {
                continue;
            }
            $parent = (int) ($group['category_id'] ?? 0);
            if ($parent > 0) {
                $roots[$parent] = $parent;
                if ('manual' !== ($group['mode'] ?? 'auto')) {
                    $autoParents[$parent] = $parent;
                }
            }
            $mag = (int) ($group['magazine_category_id'] ?? 0);
            if ($mag > 0) {
                $magazineCats[$mag] = $mag;
            }
            foreach ((array) ($group['article_category_ids'] ?? []) as $cid) {
                if ((int) $cid > 0) {
                    $magazineCats[(int) $cid] = (int) $cid;
                }
            }
            foreach ((array) ($group['columns'] ?? []) as $col) {
                foreach ((array) ($col['links'] ?? []) as $link) {
                    if (!is_array($link)) {
                        continue;
                    }
                    if ((int) ($link['category_id'] ?? 0) > 0) {
                        $roots[(int) $link['category_id']] = (int) $link['category_id'];
                    }
                    if ((int) ($link['article_id'] ?? 0) > 0) {
                        $articleIds[(int) $link['article_id']] = (int) $link['article_id'];
                    }
                }
            }
        }
        if (function_exists('get_terms') && [] !== $roots) {
            $terms = [];
            $found = get_terms(['taxonomy' => 'product_cat',
                'hide_empty' => false, 'include' => array_values($roots)]);
            foreach (is_array($found) ? $found : [] as $term) {
                if (is_object($term) && isset($term->term_id)) {
                    $terms[(int) $term->term_id] = $term;
                }
            }
            foreach ($autoParents as $parent) {
                $kids = get_terms(['taxonomy' => 'product_cat',
                    'hide_empty' => false, 'child_of' => $parent]);
                foreach (is_array($kids) ? $kids : [] as $term) {
                    if (is_object($term) && isset($term->term_id)) {
                        $terms[(int) $term->term_id] = $term;
                    }
                }
            }
            $counts = self::categoryCounts(array_keys($terms));
            foreach ($terms as $term) {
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
        // Chosen magazine category + descendants, so subcategory
        // articles survive the resolver filter (fix round 2).
        $source['magazine_category_ids'] = [];
        foreach ($magazineCats as $cid) {
            $descendants = function_exists('get_term_children')
                ? get_term_children($cid, 'category') : [];
            $source['magazine_category_ids'][$cid] = array_values(array_unique(
                array_merge([$cid], array_map('intval',
                    is_array($descendants) ? $descendants : []))));
        }
        $posts = [];
        if (function_exists('get_posts')) {
            foreach ($magazineCats as $cid) {
                foreach (get_posts(['post_type' => 'post', 'post_status' => 'publish',
                    'category' => $cid, 'posts_per_page' => max(1, $caps['links']),
                    'orderby' => 'date', 'order' => 'DESC']) as $post) {
                    if (is_object($post) && isset($post->ID)) {
                        $posts[(int) $post->ID] = $post;
                    }
                }
            }
            if ([] !== $articleIds) {
                foreach (get_posts(['post_type' => 'post', 'post_status' => 'publish',
                    'post__in' => array_slice(array_values($articleIds), 0, 96),
                    'posts_per_page' => 96]) as $post) {
                    if (is_object($post) && isset($post->ID)) {
                        $posts[(int) $post->ID] = $post;
                    }
                }
            }
        }
        $catMap = [];
        if ([] !== $posts && function_exists('wp_get_object_terms')) {
            $rels = wp_get_object_terms(array_keys($posts), 'category',
                ['fields' => 'all_with_object_id']);
            foreach (is_array($rels) ? $rels : [] as $rel) {
                if (is_object($rel) && isset($rel->object_id, $rel->term_id)) {
                    $catMap[(int) $rel->object_id][] = (int) $rel->term_id;
                }
            }
        }
        foreach ($posts as $post) {
            $url = (string) get_permalink($post);
            $source['articles'][] = ['id' => (int) $post->ID,
                'title' => (string) $post->post_title, 'url' => $url,
                'status' => 'publish',
                'category_ids' => $catMap[(int) $post->ID] ?? [],
                'date' => (string) $post->post_date];
            $source['live_urls'][] = $url;
        }
        // Referenced internal URLs: live when they resolve to a
        // published post/page/product, a term archive or a Woo
        // account endpoint right now (fix round 2, WP audit 1).
        foreach (self::referencedLiveUrls($groups, $source['home_url']) as $liveUrl) {
            $source['live_urls'][] = $liveUrl;
        }
        $source['live_urls'][] = $source['home_url'] . '/';
        $source['live_urls'][] = $source['shop_url'];
        foreach ($groups as $group) {
            $id = (int) ($group['promo_image']['id'] ?? 0);
            if ($id > 0 && function_exists('wp_get_attachment_image_src')) {
                $src = wp_get_attachment_image_src($id, 'medium');
                if (is_array($src) && '' !== (string) $src[0]) {
                    $source['images'][$id] = ['src' => (string) $src[0],
                        'srcset' => function_exists('wp_get_attachment_image_srcset')
                            ? (string) (wp_get_attachment_image_srcset($id, 'medium') ?: '') : '',
                        'alt' => (string) get_post_meta($id, '_wp_attachment_image_alt', true)];
                }
            }
        }
        return new self($groups, $source);
    }

    /** @return array<int,int> term id => visible+catalog count */
    private static function categoryCounts(array $termIds = []): array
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
            . " AND c.visibility IN ('visible','catalog')"
            . ([] !== $termIds
                ? ' AND CAST(f.facet_value AS UNSIGNED) IN ('
                    . implode(',', array_map('intval', $termIds)) . ')'
                : '')
            . ' GROUP BY f.facet_value',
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
