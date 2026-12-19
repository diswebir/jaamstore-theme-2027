<?php
declare(strict_types=1);

/** Phase 4 fix round 3: audit-round-3 wp-woo-senior defects. */
use JaamStoreCore\Catalog\MegaMenuResolver;
use JaamStoreCore\Support\MegaMenuCache;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('add_filter')) {
    function add_filter(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_a_hooks'][$tag][] = [$callback, $priority, $args];
        $GLOBALS['jaam_test_hooks'][$tag][] = $callback;
        return true;
    }
    function add_action(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return add_filter($tag, $callback, $priority, $args);
    }
}
// Stubs mirror the Phase4Fix2 globals so whichever file loads
// first in the full suite, the fixtures below still drive them.
if (!function_exists('url_to_postid')) {
    function url_to_postid(string $url): int
    {
        return (int) ($GLOBALS['jaam_fix2_url_postid'][$url] ?? 0);
    }
}
if (!function_exists('get_taxonomies')) {
    function get_taxonomies(array $args = [], string $output = 'names'): array
    {
        return $GLOBALS['jaam_fix2_taxonomies'] ?? [];
    }
}
if (!function_exists('get_term_by')) {
    function get_term_by(string $field, $value, string $taxonomy = '')
    {
        return $GLOBALS['jaam_fix2_terms_by'][$taxonomy . ':' . $value] ?? false;
    }
}
if (!function_exists('get_term_link')) {
    function get_term_link($term)
    {
        return is_object($term) ? (string) ($term->link ?? '') : '';
    }
}
if (!function_exists('get_post_status')) {
    function get_post_status($id)
    {
        return $GLOBALS['jaam_test_posts'][(int) $id]->post_status ?? 'publish';
    }
}
if (!function_exists('get_permalink')) {
    function get_permalink($post = 0): string|false
    {
        if (is_int($post)) {
            $post = $GLOBALS['jaam_test_posts'][$post] ?? null;
        }
        return is_object($post) && '' !== (string) ($post->post_name ?? '')
            ? 'https://shop.test/' . (string) $post->post_name . '/' : false;
    }
}
if (!function_exists('wc_get_page_id')) {
    function wc_get_page_id(string $page): int
    {
        return (int) ($GLOBALS['jaam_e_page_ids'][$page] ?? -1);
    }
}
if (!function_exists('get_taxonomy')) {
    function get_taxonomy(string $taxonomy)
    {
        $map = $GLOBALS['jaam_fix3_taxonomy_public'] ?? [];
        return array_key_exists($taxonomy, $map)
            ? (object) ['name' => $taxonomy, 'public' => $map[$taxonomy]]
            : null;
    }
}
if (!function_exists('get_post_types')) {
    function get_post_types(array $args = [], string $output = 'names'): array
    {
        return $GLOBALS['jaam_fix3_post_types'] ?? [];
    }
}
if (!function_exists('get_post_type_object')) {
    function get_post_type_object(string $postType)
    {
        return $GLOBALS['jaam_fix3_post_types'][$postType] ?? null;
    }
}
if (!function_exists('get_user_by')) {
    function get_user_by(string $field, $value)
    {
        return $GLOBALS['jaam_fix3_users'][$field . ':' . $value] ?? false;
    }
}
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Options/Grapheme.php',
    '/wp-content/plugins/jaamstore-core/src/Options/OptionsSchema.php',
    '/wp-content/plugins/jaamstore-core/src/Migration/CatalogCanonicalUrl.php',
    '/wp-content/plugins/jaamstore-core/src/Catalog/MegaMenuResolver.php',
    '/wp-content/plugins/jaamstore-core/src/Support/MegaMenuCache.php',
] as $file) {
    require_once dirname(__DIR__, 2) . $file;
}

final class Phase4Fix3Test extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_hooks'] = [];
        $GLOBALS['jaam_fix2_url_postid'] = [];
        $GLOBALS['jaam_fix2_taxonomies'] = [];
        $GLOBALS['jaam_fix2_terms_by'] = [];
        $GLOBALS['jaam_e_page_ids'] = ['myaccount' => 6];
        $GLOBALS['jaam_fix3_taxonomy_public'] = [
            'product_cat' => true, 'category' => true,
            'post_tag' => true, 'genre' => true,
            'internal_tax' => false,
        ];
        $GLOBALS['jaam_fix3_post_types'] = [
            'book' => (object) ['name' => 'book', 'public' => true,
                'has_archive' => true, 'rewrite' => ['slug' => 'books']],
            'movie' => (object) ['name' => 'movie', 'public' => true,
                'has_archive' => 'films', 'rewrite' => ['slug' => 'movie']],
            'note' => (object) ['name' => 'note', 'public' => true,
                'has_archive' => false, 'rewrite' => ['slug' => 'notes']],
            'nav_menu_item' => (object) ['name' => 'nav_menu_item',
                'public' => false, 'has_archive' => false, 'rewrite' => false],
        ];
        $GLOBALS['jaam_fix3_users'] = [
            'slug:reza' => (object) ['ID' => 2, 'user_nicename' => 'reza'],
        ];
        unset($GLOBALS['wp_rewrite']);
    }

    private static function generation(): int
    {
        return (int) ($GLOBALS['jaam_test_transients']['jaam_megamenu_generation'] ?? 0);
    }

    /** Fire every callback registered for $hook; return bump count. */
    private static function fire(string $hook, mixed ...$args): int
    {
        $before = self::generation();
        $callbacks = $GLOBALS['jaam_test_hooks'][$hook] ?? [];
        self::assertNotSame([], $callbacks, "hook $hook registered");
        foreach ($callbacks as $cb) {
            $cb(...$args);
        }
        return self::generation() - $before;
    }

    /** Defect 1: invalidation covers the whole referenced domain. */
    public function testCacheInvalidationDomain(): void
    {
        MegaMenuCache::register();
        // Slug edit / delete / create of ANY public taxonomy.
        foreach (['created_term', 'edited_term', 'delete_term'] as $hook) {
            self::assertGreaterThan(0, self::fire($hook, 9, 9, 'post_tag'), "$hook post_tag");
            self::assertGreaterThan(0, self::fire($hook, 9, 9, 'genre'), "$hook genre");
            self::assertSame(0, self::fire($hook, 9, 9, 'internal_tax'), "$hook non-public");
        }
        self::assertGreaterThan(0,
            self::fire('set_object_terms', 5, [9], [9], 'post_tag'));
        // Published product slug edit; CPT publish-state + slug.
        $product = (object) ['ID' => 5, 'post_type' => 'product',
            'post_status' => 'publish', 'post_name' => 'new-slug'];
        self::assertGreaterThan(0, self::fire('post_updated', 5, $product, $product));
        $book = (object) ['ID' => 7, 'post_type' => 'book',
            'post_status' => 'publish', 'post_name' => 'dune'];
        self::assertGreaterThan(0, self::fire('post_updated', 7, $book, $book));
        self::assertGreaterThan(0,
            self::fire('transition_post_status', 'draft', 'publish', $book));
        // URL-shape options: bases, Woo permalinks, account page
        // and every account endpoint slug (add + update).
        foreach (['category_base', 'tag_base', 'woocommerce_permalinks',
                  'woocommerce_myaccount_page_id',
                  'woocommerce_myaccount_orders_endpoint',
                  'woocommerce_myaccount_view_order_endpoint',
                  'woocommerce_myaccount_downloads_endpoint',
                  'woocommerce_myaccount_edit_address_endpoint',
                  'woocommerce_myaccount_edit_account_endpoint',
                  'woocommerce_myaccount_payment_methods_endpoint',
                  'woocommerce_myaccount_add_payment_method_endpoint',
                  'woocommerce_myaccount_lost_password_endpoint',
                  'woocommerce_logout_endpoint'] as $option) {
            self::assertGreaterThan(0,
                self::fire('update_option_' . $option, 'x', 'y'), "update $option");
            self::assertGreaterThan(0,
                self::fire('add_option_' . $option, $option, 'x'), "add $option");
        }
        // Author archive target can vanish/change nicename.
        self::assertGreaterThan(0, self::fire('deleted_user', 2));
        self::assertGreaterThan(0, self::fire('profile_update', 2));
    }

    /** Defect 2: valid account/CPT/author subpaths survive safeUrl. */
    public function testValidSubpathsSurviveSafeUrl(): void
    {
        $GLOBALS['jaam_fix2_url_postid'] = ['https://shop.test/my-account/' => 6];
        $GLOBALS['jaam_test_posts'] = [
            6 => (object) ['ID' => 6, 'post_name' => 'my-account',
                'post_status' => 'publish', 'post_type' => 'page'],
        ];
        // Custom edit-address slug replaces the default (Woo option
        // name uses underscores: ..._edit_address_endpoint).
        $GLOBALS['jaam_test_options'] = [
            'woocommerce_myaccount_edit_address_endpoint' => 'address',
        ];
        $GLOBALS['jaam_fix2_taxonomies'] = [
            'product_cat' => (object) ['rewrite' => ['slug' => 'product-category']],
        ];
        $GLOBALS['jaam_fix2_terms_by'] = [
            'product_cat:phones' => (object) ['term_id' => 9,
                'link' => 'https://shop.test/product-category/phones/'],
        ];
        $live = [
            '/my-account/orders/2/', '/my-account/address/billing/',
            '/my-account/address/', '/my-account/view-order/42/',
            '/books/', '/books/page/2/', '/films/',
            '/author/reza/', '/author/reza/page/3/',
            '/product-category/phones/page/2/',
        ];
        $dead = [
            '/my-account/edit-address/billing/', // custom slug replaced it
            '/my-account/orders/abc/', '/my-account/orders/2/extra/',
            '/my-account/unknown/', '/books/page/abc/', '/notes/',
            '/author/ghost/', '/author/reza/page/abc/',
        ];
        $links = [];
        foreach ($live as $i => $url) {
            $links[] = ['label' => 'زنده' . $i, 'url' => $url];
        }
        foreach ($dead as $i => $url) {
            $links[] = ['label' => 'مرده' . $i, 'url' => $url];
        }
        $groups = [['title' => 'دستی', 'mode' => 'manual', 'columns' => [[
            'title' => 'ستون', 'links' => $links]]]];
        $referenced = MegaMenuResolver::referencedLiveUrls($groups, 'https://shop.test');
        foreach ($live as $url) {
            self::assertContains('https://shop.test' . $url, $referenced, $url);
        }
        foreach ($dead as $url) {
            self::assertNotContains('https://shop.test' . $url, $referenced, $url);
        }
        $resolver = new MegaMenuResolver([], [
            'home_url' => 'https://shop.test',
            'shop_url' => 'https://shop.test/shop/',
            'categories' => [], 'brands' => [], 'articles' => [],
            'live_urls' => $referenced, 'images' => [], 'presets' => [],
            'icons' => [],
        ]);
        foreach ($live as $url) {
            self::assertSame('https://shop.test' . $url,
                $resolver->safeUrl($url), "safeUrl $url");
        }
        foreach ($dead as $url) {
            self::assertNull($resolver->safeUrl($url), "safeUrl dead $url");
        }
        $warnings = implode("\n",
            MegaMenuResolver::configWarnings($groups, $referenced));
        self::assertStringContainsString('مرده0', $warnings);
        self::assertStringNotContainsString('«زنده0»', $warnings);
    }
}
