<?php
declare(strict_types=1);

/**
 * Phase 5 fix round 2 (audit avg 9.3625): proven defects only.
 * Recursive inquiry wall, daily meta invalidation + capped
 * >500 + T30 production wiring/updated-at, moderator nonce,
 * classic missing child, taxonomy canonical/robots, brand
 * panel warning, DTO parity multi-type, h1/eager/srcset/alt.
 */

use JaamStoreCore\Catalog\DailyPriceCache;
use JaamStoreCore\Catalog\DailyPriceQueryService;
use JaamStoreCore\Catalog\DtoCatalogProvider;
use JaamStoreCore\Catalog\DtoProductAdapter;
use JaamStoreCore\Catalog\HomepageBrandTiles;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\IndexWooSource;
use JaamStoreCore\Catalog\InquiryWall;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\RateLimit;
use JaamStoreCore\Catalog\RateLimitInMemoryStore;
use JaamStoreCore\Catalog\RestCatalogEndpoint;
use JaamStoreCore\Catalog\ReviewGuard;
use JaamStoreCore\Migration\CatalogCanonicalUrl;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
foreach ([
    'Catalog/InquiryWall.php', 'Catalog/IndexWooSource.php',
    'Catalog/DailyPriceCache.php', 'Catalog/DailyPriceQueryService.php',
    'Catalog/ReviewPolicy.php', 'Catalog/ReviewGuard.php',
    'Catalog/HomepageBrandTiles.php', 'Catalog/BrandAliases.php',
    'Options/HomepageSettings.php', 'Pricing/PriceFreshness.php',
    'Pricing/PriceBatchStore.php', 'Pricing/InMemoryPriceBatchStore.php',
    'Pricing/BulkPriceBatch.php', 'Migration/CatalogCanonicalUrl.php',
    'Security/StoreApiPriceGuard.php',
] as $file) {
    require_once dirname(__DIR__, 2)
        . '/wp-content/plugins/jaamstore-core/src/' . $file;
}
require_once dirname(__DIR__, 2)
    . '/wp-content/themes/jaamstore/inc/UI/Icons.php';

if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_fix8_products'][(int) $id]
            ?? $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
}
if (!function_exists('get_posts')) {
    function get_posts(array $args = []): mixed
    {
        $handler = $GLOBALS['jaam_search_test_handler'] ?? null;
        return is_callable($handler) ? $handler($args) : [];
    }
}
if (!function_exists('get_post_type')) {
    function get_post_type($id)
    {
        return $GLOBALS['jaam_a_post_types'][(int) $id] ?? 'product';
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap): bool
    {
        return in_array($cap, $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}
if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        return !empty($GLOBALS['jaam_fix1_is_admin']);
    }
}
if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce(string $nonce, string $action): bool
    {
        return 'nonce-' . $action === $nonce;
    }
}
if (!function_exists('get_permalink')) {
    function get_permalink($post = 0): string
    {
        return 'https://example.test/product/' . (int) $post . '/';
    }
}
if (!function_exists('add_query_arg')) {
    function add_query_arg(string $key, string $value, string $url): string
    {
        return $url . '?' . $key . '=' . $value;
    }
}
if (!function_exists('add_action')) {
    function add_action(string $tag, callable $callback,
        int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_test_hooks'][$tag][] = $callback;
        return true;
    }
}
if (!function_exists('is_shop')) {
    function is_shop(): bool { return !empty($GLOBALS['jaam_fix2_is_shop']); }
}
if (!function_exists('is_product_category')) {
    function is_product_category(): bool
    { return !empty($GLOBALS['jaam_fix2_is_cat']); }
}
if (!function_exists('is_tax')) {
    function is_tax(): bool { return !empty($GLOBALS['jaam_fix2_is_tax']); }
}
if (!function_exists('get_queried_object')) {
    function get_queried_object()
    { return $GLOBALS['jaam_fix2_queried'] ?? null; }
}
if (!function_exists('get_term_link')) {
    function get_term_link($term)
    { return is_object($term) ? (string) ($term->link ?? '') : ''; }
}
if (!function_exists('get_query_var')) {
    function get_query_var($key)
    { return $GLOBALS['jaam_fix2_query_vars'][$key] ?? ''; }
}

final class Phase5Fix2Product
{
    /** @param list<int> $children */
    public function __construct(
        private int $id,
        private string $type = 'simple',
        private string $visibility = 'visible',
        private array $children = [],
        private string $status = 'publish',
        private ?int $price = 1000,
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_type(): string { return $this->type; }
    public function get_catalog_visibility(): string
    { return $this->visibility; }
    /** @return list<int> */
    public function get_children(): array { return $this->children; }
    public function get_status(): string { return $this->status; }
    public function get_name(): string { return 'P' . $this->id; }
    public function get_price(): ?int { return $this->price; }
    public function setPrice(?int $price): void { $this->price = $price; }
    public function get_regular_price(): ?int { return $this->price; }
    public function is_in_stock(): bool { return true; }
    public function is_purchasable(): bool { return true; }
    public function get_image_id(): int { return 0; }
    public function get_parent_id(): int { return 0; }
}

final class Phase5Fix2Test extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_fix1_is_admin'] = false;
        $GLOBALS['jaam_fix2_is_shop'] = false;
        $GLOBALS['jaam_fix2_is_cat'] = false;
        $GLOBALS['jaam_fix2_is_tax'] = false;
        $GLOBALS['jaam_fix2_queried'] = null;
        $GLOBALS['jaam_fix2_query_vars'] = [];
        $GLOBALS['jaam_search_test_handler'] = null;
        $_GET = [];
        $_POST = [];
        unset($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);
    }

    private function register(Phase5Fix2Product $p): void
    {
        $GLOBALS['jaam_fix8_products'][$p->get_id()] = $p;
        $GLOBALS['jaam_d_products'][$p->get_id()] = $p;
    }

    /** #1: nested grouped wall + cycle + draft child. */
    public function testNestedGroupedWallCycleAndDraft(): void
    {
        // Grandchild inquiry/hidden/search/draft poisons ancestors.
        foreach ([['visible', 'publish', true], ['hidden', 'publish', false],
                  ['search', 'publish', false],
                  ['visible', 'draft', false]] as [$vis, $status, $inquiry]) {
            $grand = new Phase5Fix2Product(31, 'simple', $vis, [],
                $status, 987654321);
            $this->register($grand);
            if ($inquiry) {
                $GLOBALS['jaam_test_post_meta'][31]['_jaam_price_mode']
                    = 'inquiry';
            } else {
                unset($GLOBALS['jaam_test_post_meta'][31]);
            }
            $child = new Phase5Fix2Product(32, 'grouped', 'visible', [31]);
            $parent = new Phase5Fix2Product(30, 'grouped', 'visible', [32]);
            $this->register($child);
            self::assertTrue(InquiryWall::isInquiryProduct($child, 32, 'grouped'),
                "$vis/$status grandchild walls grouped child");
            self::assertTrue(InquiryWall::isInquiryProduct($parent, 30, 'grouped'),
                "$vis/$status grandchild walls outer parent");
        }
        // Clean nested grouped is not inquiry.
        $this->register(new Phase5Fix2Product(41));
        $cleanChild = new Phase5Fix2Product(42, 'grouped', 'visible', [41]);
        $this->register($cleanChild);
        $cleanParent = new Phase5Fix2Product(40, 'grouped', 'visible', [42]);
        self::assertFalse(InquiryWall::isInquiryProduct(
            $cleanParent, 40, 'grouped'));
        // Cycle A<->B fails closed, never loops.
        $a = new Phase5Fix2Product(50, 'grouped', 'visible', [51]);
        $b = new Phase5Fix2Product(51, 'grouped', 'visible', [50]);
        $this->register($a);
        $this->register($b);
        self::assertTrue(InquiryWall::isInquiryProduct($a, 50, 'grouped'),
            'child cycle walls');
        // Direct draft child (QA gap) walls the parent.
        $this->register(new Phase5Fix2Product(61, 'simple', 'visible',
            [], 'draft'));
        $parent = new Phase5Fix2Product(60, 'grouped', 'visible', [61]);
        self::assertTrue(InquiryWall::isInquiryProduct($parent, 60, 'grouped'));
        // Daily row for nested parent carries no sentinel price.
        $GLOBALS['jaam_test_post_meta'][31]['_jaam_price_mode'] = 'inquiry';
        $this->register(new Phase5Fix2Product(31, 'simple', 'visible',
            [], 'publish', 987654321));
        $this->register(new Phase5Fix2Product(32, 'grouped', 'visible',
            [31], 'publish', 987654321));
        $outer = new Phase5Fix2Product(30, 'grouped', 'visible', [32],
            'publish', 987654321);
        $this->register($outer);
        $GLOBALS['jaam_search_test_handler'] = static fn () => [30];
        $result = DailyPriceQueryService::query([]);
        self::assertTrue($result['rows'][0]['is_inquiry']);
        self::assertStringNotContainsString('987654321',
            (string) json_encode($result));
    }

    /** #1/#5/#6: meta invalidation wiring + capped + T30. */
    public function testDailyMetaHookCappedAndT30Wiring(): void
    {
        // Registration carries the meta hooks (production wiring).
        $GLOBALS['jaam_test_hooks'] = [];
        DailyPriceCache::register();
        foreach (['updated_post_meta', 'added_post_meta',
                  'deleted_post_meta'] as $hook) {
            self::assertNotEmpty($GLOBALS['jaam_test_hooks'][$hook] ?? [],
                "$hook registered");
        }
        // Only price-relevant meta invalidates.
        $gen = static fn (): int => (int) ($GLOBALS['jaam_test_options']
            ['jaam_daily_price_gen'] ?? 0);
        $before = $gen();
        DailyPriceCache::invalidateMeta(1, 41, '_edit_lock', 'x');
        self::assertSame($before, $gen(), 'unrelated meta ignored');
        DailyPriceCache::invalidateMeta(1, 41, '_price', '90000');
        self::assertSame($before + 1, $gen(), 'price meta invalidates');
        DailyPriceCache::invalidateMeta(1, 41, '_jaam_price_mode', 'inquiry');
        self::assertSame($before + 2, $gen(), 'inquiry meta invalidates');

        // Capped: >500 ids -> 500 rows, capped flag honest.
        $ids = [];
        for ($i = 0; $i < 501; $i++) {
            $id = 1000 + $i;
            $ids[] = $id;
            $this->register(new Phase5Fix2Product($id));
        }
        $GLOBALS['jaam_search_test_handler'] = static fn () => $ids;
        $capped = DailyPriceQueryService::query([]);
        self::assertTrue($capped['capped']);
        self::assertCount(DailyPriceQueryService::MAX_ROWS, $capped['rows']);
        self::assertSame(DailyPriceQueryService::MAX_ROWS, $capped['total']);

        // T30 production wiring: the batch writer simulates the
        // real Woo save() — it fires the registered
        // updated_post_meta callback, never invalidate() by hand.
        $product = new Phase5Fix2Product(71, 'simple', 'visible', [],
            'publish', 100000);
        $this->register($product);
        $GLOBALS['jaam_test_post_meta'][71]['_jaam_price_updated_at'] = 1000;
        $GLOBALS['jaam_search_test_handler'] = static fn () => [71];
        DailyPriceQueryService::invalidate();
        $first = DailyPriceQueryService::query([]);
        self::assertSame(100000, $first['rows'][0]['price_toman']);
        self::assertSame(1000, $first['updated_at']);
        $metaCallbacks = $GLOBALS['jaam_test_hooks']['updated_post_meta'];
        $writer = static function (array $item) use ($product, $metaCallbacks): bool {
            $product->setPrice((int) $item['new_regular']);
            $GLOBALS['jaam_test_post_meta'][71]['_jaam_price_updated_at'] = 2000;
            foreach ($metaCallbacks as $cb) {
                $cb(1, 71, '_price', (string) $item['new_regular']);
            }
            return true;
        };
        $batch = new BulkPriceBatch(new InMemoryPriceBatchStore(),
            static fn () => 1000);
        $current = static fn (int $id): array => [
            'regular_price' => $product->get_regular_price(),
            'sale_price' => null, 'stock_status' => 'instock'];
        $issued = $batch->createPreview(['rows' => [[
            'id' => 71, 'status' => 'changed',
            'expected_regular' => 100000, 'new_regular' => 90000,
            'expected_sale' => null, 'new_sale' => null,
            'expected_stock_status' => 'instock',
            'new_stock_status' => 'instock']], 'counts' => []], 7);
        $applied = $batch->apply($issued['batch_id'], $issued['token'],
            7, $current, $writer);
        self::assertTrue($applied['ok'], json_encode($applied));
        $after = DailyPriceQueryService::query([]);
        self::assertSame(90000, $after['rows'][0]['price_toman'],
            'meta-hook invalidation makes the batch price visible');
        self::assertSame(2000, $after['updated_at'],
            'updated-at advances after batch apply (T29/T30)');
    }

    /** #2: moderator owes nonce on storefront POST; classic wall. */
    public function testModeratorStorefrontNonceAndClassicMissing(): void
    {
        $GLOBALS['jaam_a_caps'] = ['moderate_comments'];
        $_SERVER['REQUEST_URI'] = '/wp-comments-post.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['comment_post_ID' => '40'];
        self::assertTrue(ReviewGuard::isStorefrontSubmission(),
            'moderator on storefront POST is not exempt');
        // With the form nonce the moderator passes like anyone.
        $_POST['_jaam_review_nonce'] = 'nonce-jaam_review_40';
        $_POST['rating'] = '5';
        $data = ['comment_post_ID' => 40, 'comment_type' => 'review',
            'comment_content' => 'پاسخ', 'comment_parent' => 0];
        self::assertSame($data, ReviewGuard::guard($data));
        // Outside storefront POST (programmatic) still exempt.
        $_POST = [];
        unset($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);
        self::assertFalse(ReviewGuard::isStorefrontSubmission());

        // Classic/structured: missing grouped child fails closed.
        $parent = new Phase5Fix2Product(80, 'grouped', 'visible', [999],
            'publish', 987654321);
        $this->register($parent);
        unset($GLOBALS['jaam_fix8_products'][999],
            $GLOBALS['jaam_d_products'][999]);
        $html = StoreApiPriceGuard::guardClassicPriceHtml(
            '<span>987654321</span>', $parent);
        self::assertStringNotContainsString('987654321', (string) $html);
        $markup = StoreApiPriceGuard::guardStructuredDataProduct(
            ['offers' => ['price' => 987654321]], $parent);
        self::assertArrayNotHasKey('offers', $markup);
        self::assertFalse(StoreApiPriceGuard::guardClassicPurchasable(
            true, $parent));
    }

    /** #4: taxonomy archives in canonical/robots matrix. */
    public function testTaxonomyCanonicalRobotsMatrix(): void
    {
        $GLOBALS['jaam_fix2_is_tax'] = true;
        $GLOBALS['jaam_fix2_queried'] = (object) [
            'term_id' => 9, 'taxonomy' => 'product_brand',
            'slug' => 'apple', 'name' => 'اپل',
            'link' => 'https://example.test/brand/apple/'];
        // Plain term archive: index, canonical = term link.
        $ctx = CatalogCanonicalUrl::currentContext();
        self::assertNotNull($ctx);
        self::assertSame('taxonomy', $ctx['kind']);
        self::assertSame('https://example.test/brand/apple/',
            CatalogCanonicalUrl::canonicalTag(
                $ctx['base'], $ctx['params'], $ctx['page']));
        self::assertTrue(CatalogCanonicalUrl::robots($ctx['params'])['index']);
        $robots = CatalogCanonicalUrl::filterRobots([]);
        self::assertTrue($robots['index'] ?? false);
        // Filtered variant: noindex,follow like shop/category.
        $_GET = ['attr_storage' => '262144'];
        $ctx = CatalogCanonicalUrl::currentContext();
        self::assertFalse(CatalogCanonicalUrl::robots($ctx['params'])['index']);
        $robots = CatalogCanonicalUrl::filterRobots([]);
        self::assertTrue($robots['noindex'] ?? false);
        self::assertTrue($robots['follow'] ?? false);
        // Presentation-only stays index.
        $_GET = ['orderby' => 'price', 'view' => 'list'];
        $ctx = CatalogCanonicalUrl::currentContext();
        self::assertTrue(CatalogCanonicalUrl::robots($ctx['params'])['index']);
        // Paginated canonical keeps /page/{n}/.
        $_GET = [];
        $GLOBALS['jaam_fix2_query_vars'] = ['paged' => 3];
        $ctx = CatalogCanonicalUrl::currentContext();
        self::assertSame('https://example.test/brand/apple/page/3/',
            CatalogCanonicalUrl::canonicalTag(
                $ctx['base'], $ctx['params'], $ctx['page']));
    }

    /** #8: zero-product panel brand warning. */
    public function testBrandPanelWarnings(): void
    {
        $warnings = HomepageBrandTiles::panelWarnings(
            [['key' => 'apple', 'name' => 'اپل'],
             ['key' => 'nothing', 'name' => 'ناتینگ'],
             ['key' => '', 'name' => 'x']],
            [['key' => 'apple', 'count' => 3],
             ['key' => 'nothing', 'count' => 0]]);
        self::assertCount(1, $warnings);
        self::assertStringContainsString('ناتینگ', $warnings[0]);
        self::assertSame([], HomepageBrandTiles::panelWarnings(
            [['key' => 'apple', 'name' => 'اپل']],
            [['key' => 'apple', 'count' => 1]]));
    }

    /** #5/#7: DTO parity beyond one simple, separate providers. */
    public function testDtoParityMultiTypeSeparateProviders(): void
    {
        $base = [
            'slug' => 'p', 'url' => 'https://example.test/p',
            'short_name' => '', 'status' => 'publish',
            'visibility' => 'visible', 'sku' => 'SKU',
            'stock_status' => 'instock',
            'image' => ['src' => 'https://example.test/a.jpg',
                'srcset' => '', 'alt' => 'a'],
            'rating_avg' => 4.5, 'rating_count' => 12,
            'total_sales' => 30,
            'date_created_gmt' => '2026-01-01 10:00:00',
            'date_modified_gmt' => '2026-01-02 10:00:00',
            'categories' => [], 'attributes' => [], 'brand_terms' => [],
            'manual_brand' => null, 'colors_meta' => [], 'specs_meta' => [],
            'warranty' => '', 'included_items' => [], 'variations' => [],
        ];
        $products = [
            7 => $base + ['id' => 7, 'title' => 'گوشی حراجی',
                'type' => 'simple', 'price' => 20000000,
                'regular_price' => 25000000, 'inquiry' => false],
            8 => $base + ['id' => 8, 'title' => 'گوشی متغیر',
                'type' => 'variable', 'price' => 10000000,
                'regular_price' => 10000000, 'inquiry' => false],
            9 => $base + ['id' => 9, 'title' => 'گروهی',
                'type' => 'grouped', 'price' => 5000000,
                'regular_price' => 5000000, 'inquiry' => false],
            10 => $base + ['id' => 10, 'title' => 'استعلامی',
                'type' => 'simple', 'price' => 987654321,
                'regular_price' => 987654321, 'inquiry' => true],
        ];
        $source = new class($products) implements IndexSource {
            public function __construct(private array $p) {}
            public function product(int $id): ?array
            { return $this->p[$id] ?? null; }
            public function publishedIdsAfter(int $c, int $l): array
            { return array_keys($this->p); }
            public function publishedCount(): int
            { return count($this->p); }
            public function parentId(int $id): int { return $id; }
            public function productIdsForTerm(string $tax, int $t,
                int $limit = 500): array { return []; }
        };
        // Two independent provider instances with the factory's
        // dependency shape (brand counter, category resolver,
        // batch loaders) — never the same instance both sides.
        $makeProvider = static fn (): DtoCatalogProvider =>
            new DtoCatalogProvider($source, new DtoProductAdapter(),
                static fn (): array => [],
                static fn (string $k): int => 0,
                static fn (array $ids): array => [],
                null,
                static fn (array $ids): array => array_intersect_key(
                    $products, array_flip($ids)),
                static fn (array $keys): array => [],
                static fn (array $ids): array => []);
        $cards = $makeProvider()->cards([7, 8, 9, 10]);
        $rows = [];
        foreach ($products as $id => $p) {
            $tokens = Normalizer::indexTokens($p['title']);
            $rows[] = ['product_id' => $id, 'brand_key' => '',
                'price_min' => $p['inquiry'] ? null : $p['price'],
                'can_order' => $p['inquiry'] ? 0 : 1, 'has_image' => 1,
                'total_sales' => 30,
                'date_created_gmt' => '2026-01-01 00:00:00',
                'visibility' => 'visible', 'sku_norm' => null,
                'title_norm' => Normalizer::normalize($p['title']),
                'tokens' => ['title' => $tokens['canonical'],
                    'alias' => $tokens['alias'], 'brand' => []],
                'facets' => []];
        }
        $endpoint = new RestCatalogEndpoint(new QueryParams([], []),
            new QueryCollection(new QueryInMemoryIndex($rows)),
            $makeProvider(), new RateLimit(new RateLimitInMemoryStore()));
        $result = $endpoint->handle(['context' => 'catalog'],
            ['REMOTE_ADDR' => '127.0.0.1'], null);
        self::assertSame(200, $result['status'],
            json_encode($result['body'], JSON_UNESCAPED_UNICODE));
        $items = [];
        foreach ($result['body']['data']['items'] as $item) {
            $items[(int) $item['id']] = $item;
        }
        foreach ([7, 8, 9, 10] as $id) {
            self::assertArrayHasKey($id, $items, "REST item $id");
            self::assertSame(
                RestCatalogEndpoint::guardPrice($cards[$id]),
                $items[$id], "card DTO == REST DTO for product $id");
        }
        self::assertStringNotContainsString('987654321',
            (string) json_encode($items[10]),
            'inquiry DTO carries no stored price');
    }

    /** #4/#6: h1 note/banner wiring, eager/srcset/alt renders. */
    public function testTemplateH1EagerSrcsetAltAndNote(): void
    {
        $root = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/';
        $front = (string) file_get_contents($root . 'front-page.php');
        self::assertStringContainsString('catalog_note_text', $front,
            'T04 catalog note renders on home');
        self::assertStringContainsString('catalog-note', $front);
        self::assertStringNotContainsString(
            "if (\$jaam_home['hero_slides'] === []", $front,
            'side banners never double-render with empty hero');
        $archive = (string) file_get_contents(
            $root . 'woocommerce/archive-product.php');
        self::assertStringContainsString("'eager' => \$jaam_i < 4", $archive);
        self::assertStringContainsString(
            "'fetch_priority' => 0 === \$jaam_i", $archive);
        self::assertStringContainsString('woocommerce_pagination()',
            $archive, 'classic taxonomy pagination renders');
        self::assertStringNotContainsString('role="button"', $archive,
            'sort/view are real buttons');
        self::assertStringContainsString('data-orderby', $archive);
        $single = (string) file_get_contents(
            $root . 'woocommerce/single-product.php');
        self::assertStringContainsString('thumb_srcset', $single);

        // Card render: eager + fetchpriority + srcset/sizes.
        $card = ['id' => 5, 'title' => 'گوشی', 'url' => 'https://example.test/p/5',
            'type' => 'simple',
            'in_stock' => true, 'purchasable' => true,
            'price' => ['is_inquiry' => false, 'price_toman' => 1000,
                'regular_price_toman' => null, 'on_sale' => false],
            'image' => ['src' => 'https://example.test/a.jpg',
                'srcset' => 'https://example.test/a.jpg 600w',
                'alt' => 'گوشی']];
        $html = $this->render($root
            . 'template-parts/catalog/product-card.php',
            ['card' => $card, 'eager' => true, 'fetch_priority' => true]);
        self::assertStringContainsString('loading="eager"', $html);
        self::assertStringContainsString('fetchpriority="high"', $html);
        self::assertStringContainsString('srcset=', $html);
        $lazy = $this->render($root
            . 'template-parts/catalog/product-card.php',
            ['card' => $card, 'eager' => false, 'fetch_priority' => false]);
        self::assertStringContainsString('loading="lazy"', $lazy);
        self::assertStringNotContainsString('fetchpriority', $lazy);

        // Gallery: dialog lazy + capped sizes, thumb srcset.
        $gallery = $this->render($root
            . 'template-parts/product/gallery.php', [
            'product_id' => 5, 'title' => 'گوشی',
            'images' => [
                ['src' => 'https://example.test/big.jpg',
                 'srcset' => 'https://example.test/big.jpg 1024w',
                 'sizes' => '600px', 'alt' => 'الف',
                 'width' => 1024, 'height' => 1024,
                 'thumb_src' => 'https://example.test/th.jpg',
                 'thumb_srcset' => 'https://example.test/th.jpg 150w'],
                ['src' => 'https://example.test/big2.jpg',
                 'srcset' => '', 'sizes' => '', 'alt' => 'ب',
                 'width' => 800, 'height' => 800,
                 'thumb_src' => 'https://example.test/th2.jpg',
                 'thumb_srcset' => ''],
            ]]);
        self::assertStringContainsString(
            'data-jaam-dialog-image loading="lazy"', $gallery);
        self::assertStringContainsString(
            'sizes="(max-width: 768px) 100vw, 900px"', $gallery);
        self::assertStringContainsString('th.jpg', $gallery);
        self::assertStringContainsString('sizes="64px"', $gallery);

        // Meaningful alt: category label / magazine title.
        $cat = $this->render($root
            . 'template-parts/home/category-row.php', [
            'items' => [['label' => 'موبایل', 'url' => 'https://example.test/c',
                'image' => 'https://example.test/c.jpg']],
            'all_url' => '']);
        self::assertStringContainsString('alt="موبایل"', $cat);
        $mag = $this->render($root
            . 'template-parts/home/magazine-strip.php', [
            'title' => 'مجله',
            'items' => [['title' => 'راهنمای خرید',
                'url' => 'https://example.test/m',
                'image' => 'https://example.test/m.jpg',
                'excerpt' => '', 'date' => '']]]);
        self::assertStringContainsString('alt="راهنمای خرید"', $mag);
    }

    /** @param array<string,mixed> $args */
    private function render(string $file, array $args): string
    {
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }
}
