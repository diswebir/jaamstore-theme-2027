<?php
declare(strict_types=1);

namespace JaamStoreCore\Migration;

/**
 * Alias 301 redirects (JS-P3-T29; phase 3 step 2 §3.8, governing
 * 00/03 §2). Implementation lives in core, never the theme: one
 * rewrite rule + dedicated query var per alias, destination
 * resolved on template_redirect BEFORE WordPress' canonical
 * redirect (priority 1 < 10), destination from the live canonical
 * page slug — never a hard-coded string.
 *
 * Rules enforced here:
 * - alias never serves duplicate 200 content: exactly one 301,
 *   GET/HEAD only, to the final canonical (trailing slash in the
 *   same hop), whitelisted query preserved, no chain, no loop
 *   (destination == current path or destination itself an alias
 *   means no redirect + log);
 * - direction follows the real page (00/03 §2): if the seller
 *   created the Persian-slug page, that page is canonical and the
 *   English slug 301s to it; WooCommerce-assigned pages (account,
 *   terms) and page_for_posts (blog) win over slug guesses;
 * - slug collision (existing page/post/term, own canonical,
 *   reserved system slug, another alias) means the alias is NOT
 *   registered, real content is never shadowed, and the collision
 *   is recorded in option jaam_alias_collisions for the tools tab;
 * - a page later created with an alias slug disables that alias
 *   direction on save and is reported the same way;
 * - flush_rewrite_rules(false) runs only on core activation or
 *   alias-map version change, hash-guarded (jaam_alias_map_hash);
 *   never per request and never on init.
 *
 * Internal links must always be canonical (jaam_page_url /
 * wc_get_page_permalink); nothing links to an alias.
 */
final class AliasRedirects
{
    public const QUERY_VAR = 'jaam_alias';
    public const HASH_OPTION = 'jaam_alias_map_hash';
    public const COLLISION_OPTION = 'jaam_alias_collisions';
    public const DISABLED_OPTION = 'jaam_alias_disabled';
    public const MAP_VERSION = 1;

    /**
     * Governing alias map (00/03 §2): key => [alias slug,
     * canonical slug, Persian label]. Destination slug is still
     * resolved live; these are the defaults when no page exists.
     *
     * @var array<string,array{0:string,1:string,2:string}>
     */
    public const PAIRS = [
        'blog' => ['وبلاگ', 'blog', 'مجله'],
        'compare' => ['مقایسه', 'compare', 'مقایسه'],
        'wishlist' => ['لیست-علاقه-مندی', 'wishlist', 'علاقه‌مندی‌ها'],
        'faq' => ['سوالات-متداول', 'faq', 'سوالات متداول'],
        'terms' => ['قوانین-و-مقررات', 'terms', 'قوانین و مقررات'],
        'licenses' => ['مجوز-ها', 'licenses', 'مجوزها'],
        'contact' => ['ارتباط-با-ما', 'contact', 'تماس با ما'],
        'my_account' => ['my-account', 'my_account', 'حساب کاربری'],
        'categories' => ['product-category', 'categories', 'همه دسته‌ها'],
    ];

    /** Reserved system slugs (00/03 §1 closed list, minus pair slugs). */
    private const RESERVED = [
        'shop', 'daily-price', 'cart', 'checkout', 'tracing', 'landing',
        'page', 'orders', 'view-order', 'downloads', 'edit-account',
        'edit-address', 'lost-password', 'customer-logout',
        'payment-methods', 'add-payment-method', 'delete-payment-method',
        'set-default-payment-method', 'order-pay', 'order-received',
    ];

    /** @var array<string,callable> */
    private array $deps;

    /** @var array<string,list<string>>|null slug => owner types */
    private ?array $owners = null;

    /**
     * @param array<string,callable> $deps test seams:
     *   slug_owners(): array<string,list<string>>,
     *   assigned_slug(string $key): ?string,
     *   home_url(string $path): string,
     *   get_option(string): mixed, update_option(string,mixed): void,
     *   redirect(string $url, int $status): void,
     *   logger(string): void
     */
    public function __construct(array $deps = [])
    {
        $this->deps = $deps;
    }

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        $self = new self();
        add_action('init', [$self, 'registerRules']);
        // Before redirect_canonical (template_redirect:10).
        add_action('template_redirect', [$self, 'handle'], 1);
        add_action('save_post_page', [$self, 'onSavePage'], 10, 2);
        add_action('admin_init', [$self, 'maybeFlush']);
        if (function_exists('add_filter')) {
            add_filter('query_vars', static function (array $vars): array {
                $vars[] = self::QUERY_VAR;
                return $vars;
            });
        }
    }

    /** Rewrite rule pattern for one alias slug (raw + encoded). */
    public static function rulePattern(string $alias): string
    {
        $raw = preg_quote($alias, '#');
        $encoded = preg_quote(rawurlencode($alias), '#');
        return $raw === $encoded
            ? '^' . $raw . '/?$'
            : '^(?:' . $raw . '|' . $encoded . ')/?$';
    }

    /** Hash of the alias map version (flush guard). */
    public static function mapHash(): string
    {
        return hash('sha256', (string) json_encode(
            [self::MAP_VERSION, self::PAIRS], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Flush only when the map version changed (activation calls
     * this too). Returns true when a flush actually ran.
     */
    public function maybeFlush(): bool
    {
        if ($this->option(self::HASH_OPTION, '') === self::mapHash()) {
            return false;
        }
        if (function_exists('flush_rewrite_rules')) {
            flush_rewrite_rules(false);
        }
        $this->setOption(self::HASH_OPTION, self::mapHash());
        return true;
    }

    /**
     * Resolve one pair against live content.
     *
     * @return array{key:string,label:string,alias:string,canonical:string,
     *               active:bool,collision:?string}
     */
    public function resolve(string $key): array
    {
        [$aliasDefault, $canonicalDefault, $label] = self::PAIRS[$key]
            ?? ['', '', $key];
        $result = ['key' => $key, 'label' => $label,
            'alias' => $aliasDefault, 'canonical' => $canonicalDefault,
            'active' => false, 'collision' => null];
        if ('' === $aliasDefault) {
            $result['collision'] = 'alias ناشناخته است.';
            return $result;
        }
        $owners = $this->slugOwners();
        $assigned = $this->assignedSlug($key);
        $canonical = $assigned ?? $canonicalDefault;
        // Assigned page slug is canonical (even when it equals the
        // alias spelling, e.g. Woo account page at my-account);
        // the other spelling is the alias. Both spellings alias to
        // it when the assigned slug differs from both defaults
        // (activeAliases() adds the second one).
        $alias = $aliasDefault !== $canonical ? $aliasDefault : $canonicalDefault;
        $aliasOwners = $owners[$alias] ?? [];
        $canonicalOwners = $owners[$canonical] ?? [];
        $aliasIsPage = in_array('page', $aliasOwners, true);
        $canonicalIsPage = in_array('page', $canonicalOwners, true)
            || null !== $assigned;

        if ($alias === $canonical) {
            $result['collision'] = 'نشانی مستعار با نشانی اصلی یکی است.';
            return $result;
        }
        if (in_array($alias, self::RESERVED, true)) {
            $result['collision'] = 'نشانی مستعار با نامک رزروشده سیستم برخورد دارد.';
            return $result;
        }
        foreach (self::PAIRS as $otherKey => [$otherAlias, $otherCanonical]) {
            if ($otherKey !== $key && $alias === $otherAlias) {
                $result['collision'] = 'نشانی مستعار با مستعار دیگری برخورد دارد.';
                return $result;
            }
        }
        // Non-page content at the alias slug is never shadowed.
        $nonPage = array_diff($aliasOwners, ['page']);
        if ([] !== $nonPage) {
            $result['collision'] = 'محتوای واقعی (' . implode('، ', $nonPage)
                . ') با این نشانی وجود دارد و مستعار ثبت نشد.';
            return $result;
        }
        if ($aliasIsPage && $canonicalIsPage) {
            $result['collision'] = 'هم برگه اصلی و هم برگه با نشانی مستعار وجود دارد؛'
                . ' هیچ‌کدام سایه نمی‌خورد و ریدایرکت انجام نمی‌شود.';
            return $result;
        }
        if ($aliasIsPage && !$canonicalIsPage) {
            if ('categories' === $key) {
                // product-category is the category base; a page
                // there collides, it never becomes canonical.
                $result['collision'] = 'برگه‌ای با نشانی product-category وجود دارد'
                    . ' و با پایه دسته‌بندی برخورد دارد.';
                return $result;
            }
            // Seller's Persian page is canonical (00/03 §2).
            $result['alias'] = $canonical;
            $result['canonical'] = $alias;
            $alias = $result['alias'];
        } else {
            $result['alias'] = $alias;
            $result['canonical'] = $canonical;
        }
        if (in_array($result['alias'], $this->disabledSlugs(), true)) {
            $result['collision'] = 'این مستعار پس از ساخت برگه هم‌نام غیرفعال شده است.';
            return $result;
        }
        $result['active'] = true;
        return $result;
    }

    /**
     * Every active alias slug => pair key (both spellings when an
     * assigned page slug differs from both defaults).
     *
     * @return array<string,string>
     */
    public function activeAliases(): array
    {
        $out = [];
        foreach (array_keys(self::PAIRS) as $key) {
            $resolved = $this->resolve($key);
            if (!$resolved['active']) {
                continue;
            }
            $out[$resolved['alias']] = $key;
            [$aliasDefault, $canonicalDefault] = self::PAIRS[$key];
            foreach ([$aliasDefault, $canonicalDefault] as $slug) {
                if ($slug !== $resolved['canonical']
                    && !in_array($slug, $this->disabledSlugs(), true)
                    && !isset($this->slugOwners()[$slug])) {
                    $out[$slug] = $key;
                }
            }
        }
        return $out;
    }

    /**
     * Collision report for the tools tab (live + recorded).
     *
     * @return list<array{key:string,label:string,alias:string,canonical:string,reason:string}>
     */
    public function collisions(): array
    {
        $out = [];
        foreach (array_keys(self::PAIRS) as $key) {
            $resolved = $this->resolve($key);
            if (null !== $resolved['collision']) {
                $out[] = ['key' => $key, 'label' => $resolved['label'],
                    'alias' => $resolved['alias'],
                    'canonical' => $resolved['canonical'],
                    'reason' => $resolved['collision']];
            }
        }
        return $out;
    }

    /** Register rewrite rules for active aliases; record collisions. */
    public function registerRules(): void
    {
        if (function_exists('add_rewrite_rule')) {
            foreach ($this->activeAliases() as $alias => $key) {
                add_rewrite_rule(self::rulePattern($alias),
                    'index.php?' . self::QUERY_VAR . '=' . $key, 'top');
            }
        }
        $collisions = $this->collisions();
        if ($this->option(self::COLLISION_OPTION, null) !== $collisions) {
            $this->setOption(self::COLLISION_OPTION, $collisions);
        }
    }

    /**
     * template_redirect handler. Returns the redirect target when
     * one was issued (tests), null when the request is untouched.
     */
    public function handle(): ?string
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return null;
        }
        $key = function_exists('get_query_var')
            ? (string) get_query_var(self::QUERY_VAR) : '';
        $requestPath = $this->requestPath();
        if ('' === $key) {
            // Rewrite not flushed yet / plain structure: match the
            // path directly so an alias never serves duplicate 200.
            $slug = trim(urldecode($requestPath), '/');
            $key = $this->activeAliases()[$slug] ?? '';
            if ('' === $key) {
                return null;
            }
        }
        if (!isset(self::PAIRS[$key])) {
            return null;
        }
        $resolved = $this->resolve($key);
        if (!$resolved['active']) {
            return null;
        }
        // The requested slug must be an alias spelling, not the
        // canonical itself (loop guard, one hop only).
        $slug = trim(urldecode($requestPath), '/');
        if ($slug === $resolved['canonical']) {
            $this->log('jaam alias loop guard: canonical requested for ' . $key);
            return null;
        }
        if (isset($this->activeAliases()[$resolved['canonical']])) {
            $this->log('jaam alias loop guard: destination is alias for ' . $key);
            return null;
        }
        $query = CatalogCanonicalUrl::allowedQuery(
            $this->requestParams(), CatalogCanonicalUrl::extraAttrSlugs());
        $target = $this->homeUrl('/' . $resolved['canonical'] . '/')
            . ('' !== $query ? '?' . $query : '');
        $targetPath = trim(urldecode((string) parse_url($target, PHP_URL_PATH)), '/');
        if ($targetPath === $slug) {
            $this->log('jaam alias loop guard: same path for ' . $key);
            return null;
        }
        $this->redirect($target, 301);
        return $target;
    }

    /**
     * A page created with an alias slug disables that alias
     * direction and is reported (§3.8). The page itself is never
     * touched; direction flip in resolve() makes it canonical.
     */
    public function onSavePage(mixed $postId, mixed $post = null): void
    {
        $slug = is_object($post) ? (string) ($post->post_name ?? '') : '';
        if ('' === $slug && function_exists('get_post_field')) {
            $slug = (string) get_post_field('post_name', (int) $postId);
        }
        $slug = urldecode($slug);
        foreach (self::PAIRS as [$aliasDefault]) {
            if ($slug !== $aliasDefault) {
                continue;
            }
            $disabled = $this->disabledSlugs();
            if (!in_array($slug, $disabled, true)) {
                $disabled[] = $slug;
                $this->setOption(self::DISABLED_OPTION, $disabled);
            }
            $this->owners = null; // re-resolve with the new page
            $this->setOption(self::COLLISION_OPTION, $this->collisions());
            return;
        }
    }

    // ---------------------------------------------------------------
    // Dependencies (production defaults, injectable for tests).
    // ---------------------------------------------------------------

    /** @return array<string,list<string>> slug => owner types */
    private function slugOwners(): array
    {
        if (null !== $this->owners) {
            return $this->owners;
        }
        if (isset($this->deps['slug_owners'])) {
            $owners = ($this->deps['slug_owners'])();
            return $this->owners = is_array($owners) ? $owners : [];
        }
        $slugs = [];
        foreach (self::PAIRS as [$alias, $canonical]) {
            $slugs[] = $alias;
            $slugs[] = $canonical;
        }
        $owners = [];
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (is_object($wpdb) && method_exists($wpdb, 'get_results')
            && method_exists($wpdb, 'prepare')) {
            $placeholders = implode(',', array_fill(0, count($slugs), '%s'));
            $posts = $wpdb->get_results($wpdb->prepare(
                "SELECT post_name, post_type FROM {$wpdb->posts}"
                . " WHERE post_name IN ({$placeholders})"
                . " AND post_status NOT IN ('trash','auto-draft')",
                $slugs));
            foreach ((array) $posts as $row) {
                if (is_object($row)) {
                    $owners[(string) $row->post_name][] =
                        'page' === $row->post_type ? 'page' : (string) $row->post_type;
                }
            }
            if (isset($wpdb->terms)) {
                $terms = $wpdb->get_results($wpdb->prepare(
                    "SELECT slug FROM {$wpdb->terms}"
                    . " WHERE slug IN ({$placeholders})", $slugs));
                foreach ((array) $terms as $row) {
                    if (is_object($row)) {
                        $owners[(string) $row->slug][] = 'term';
                    }
                }
            }
        } elseif (function_exists('get_page_by_path')) {
            foreach ($slugs as $slug) {
                if (get_page_by_path($slug, OBJECT, 'page')) {
                    $owners[$slug][] = 'page';
                }
            }
        }
        return $this->owners = $owners;
    }

    /** Assigned canonical page slug from Woo/WP options, if any. */
    private function assignedSlug(string $key): ?string
    {
        if (isset($this->deps['assigned_slug'])) {
            $slug = ($this->deps['assigned_slug'])($key);
            return is_string($slug) && '' !== $slug ? urldecode($slug) : null;
        }
        $option = match ($key) {
            'blog' => 'page_for_posts',
            'terms' => 'woocommerce_terms_page_id',
            'my_account' => 'woocommerce_myaccount_page_id',
            default => null,
        };
        if (null === $option || !function_exists('get_option')) {
            return null;
        }
        $id = (int) get_option($option, 0);
        if ($id <= 0) {
            return null;
        }
        $slug = function_exists('get_post_field')
            ? (string) get_post_field('post_name', $id) : '';
        $status = function_exists('get_post_status')
            ? (string) get_post_status($id) : 'publish';
        return '' !== $slug && 'trash' !== $status ? urldecode($slug) : null;
    }

    /** @return list<string> */
    private function disabledSlugs(): array
    {
        $disabled = $this->option(self::DISABLED_OPTION, []);
        return is_array($disabled)
            ? array_values(array_map('strval', $disabled)) : [];
    }

    private function option(string $name, mixed $default): mixed
    {
        if (isset($this->deps['get_option'])) {
            return ($this->deps['get_option'])($name, $default);
        }
        return function_exists('get_option') ? get_option($name, $default) : $default;
    }

    private function setOption(string $name, mixed $value): void
    {
        if (isset($this->deps['update_option'])) {
            ($this->deps['update_option'])($name, $value);
            return;
        }
        if (function_exists('update_option')) {
            update_option($name, $value, false);
        }
    }

    private function homeUrl(string $path): string
    {
        if (isset($this->deps['home_url'])) {
            return (string) ($this->deps['home_url'])($path);
        }
        return function_exists('home_url') ? (string) home_url($path) : $path;
    }

    private function redirect(string $url, int $status): void
    {
        if (isset($this->deps['redirect'])) {
            ($this->deps['redirect'])($url, $status);
            return;
        }
        if (function_exists('wp_redirect')) {
            wp_redirect($url, $status); // phpcs:ignore -- same-host canonical
            exit;
        }
    }

    private function log(string $message): void
    {
        if (isset($this->deps['logger'])) {
            ($this->deps['logger'])($message);
            return;
        }
        error_log($message); // phpcs:ignore -- loop-guard evidence
    }

    /** Request path relative to the home path (subdir installs). */
    private function requestPath(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $homePath = trim((string) parse_url($this->homeUrl('/'), PHP_URL_PATH), '/');
        $trimmed = trim($path, '/');
        if ('' !== $homePath && ($trimmed === $homePath
            || str_starts_with($trimmed, $homePath . '/'))) {
            $trimmed = trim(substr($trimmed, strlen($homePath)), '/');
        }
        return '/' . $trimmed . '/';
    }

    /** @return array<string,mixed> */
    private function requestParams(): array
    {
        $params = [];
        foreach ((array) ($_GET ?? []) as $key => $value) { // phpcs:ignore -- whitelist-normalised in allowedQuery
            if (is_scalar($value)) {
                $params[(string) $key] = function_exists('wp_unslash')
                    ? wp_unslash((string) $value) : (string) $value;
            }
        }
        return $params;
    }
}
