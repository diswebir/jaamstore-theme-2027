<?php
declare(strict_types=1);

/**
 * Phase 5 fix round 1 (audit avg 8.85): proven defects only.
 * Grouped/search inquiry wall, daily cap+visibility, ReviewGuard
 * admin exemption, qty limits, brand/rail merchant fixes,
 * DTO factory parity, taxonomy archive mapping, template hooks.
 */

use JaamStoreCore\Catalog\DailyPriceQueryService;
use JaamStoreCore\Catalog\HomepageQueryService;
use JaamStoreCore\Catalog\IndexWooSource;
use JaamStoreCore\Catalog\ReviewGuard;
use JaamStoreCore\Catalog\VariationStateService;
use JaamStoreCore\Catalog\DtoCatalogProvider;
use JaamStoreCore\Catalog\DtoProductAdapter;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\RateLimit;
use JaamStoreCore\Catalog\RateLimitInMemoryStore;
use JaamStoreCore\Catalog\RestCatalogEndpoint;
use JaamStoreCore\Options\HomepageSettings;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
foreach ([
    'Catalog/InquiryWall.php', 'Catalog/IndexWooSource.php',
    'Catalog/DailyPriceCache.php', 'Catalog/DailyPriceQueryService.php',
    'Catalog/ReviewPolicy.php', 'Catalog/HomepageBrandTiles.php',
    'Catalog/ReviewGuard.php', 'Catalog/VariationStateService.php',
    'Catalog/HomepageQueryService.php', 'Catalog/BrandAliases.php',
    'Options/HomepageSettings.php', 'Pricing/PriceFreshness.php',
    'Pricing/PriceBatchStore.php', 'Pricing/InMemoryPriceBatchStore.php',
    'Pricing/BulkPriceBatch.php', 'Pricing/BulkPriceEditor.php',
] as $file) {
    require_once dirname(__DIR__, 2)
        . '/wp-content/plugins/jaamstore-core/src/' . $file;
}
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

final class Phase5Fix1Product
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
    public function get_catalog_visibility(): string { return $this->visibility; }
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
    public function get_default_attributes(): array { return []; }
}

final class Phase5Fix1Test extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_c_test_caps'] = [];
        $GLOBALS['jaam_search_test_handler'] = null;
        $_POST = [];
        unset($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);
    }

    private function register(Phase5Fix1Product $p): void
    {
        $GLOBALS['jaam_fix8_products'][$p->get_id()] = $p;
        $GLOBALS['jaam_d_products'][$p->get_id()] = $p;
    }

    public function testGroupedWallSearchHiddenInquiryChild(): void
    {
        foreach (['search', 'hidden'] as $vis) {
            $child = new Phase5Fix1Product(21, 'simple', $vis, [], 'publish', 987654321);
            $this->register($child);
            $parent = new Phase5Fix1Product(20, 'grouped', 'visible', [21]);
            self::assertTrue(IndexWooSource::isInquiryProduct($parent, 20, 'grouped'),
                "$vis child poisons grouped parent");
            self::assertFalse(IndexWooSource::childListable($child));
        }
        // Inquiry child (visible) also poisons.
        $child = new Phase5Fix1Product(22);
        $this->register($child);
        $GLOBALS['jaam_test_post_meta'][22]['_jaam_price_mode'] = 'inquiry';
        $parent = new Phase5Fix1Product(20, 'grouped', 'visible', [22]);
        self::assertTrue(IndexWooSource::isInquiryProduct($parent, 20, 'grouped'));
        // Clean grouped parent is not inquiry.
        $clean = new Phase5Fix1Product(23);
        $this->register($clean);
        $parent = new Phase5Fix1Product(20, 'grouped', 'visible', [23]);
        self::assertFalse(IndexWooSource::isInquiryProduct($parent, 20, 'grouped'));
        // Missing child fails closed.
        $parent = new Phase5Fix1Product(20, 'grouped', 'visible', [999]);
        self::assertTrue(IndexWooSource::isInquiryProduct($parent, 20, 'grouped'));
    }

    public function testDailyGroupedInquiryAndSearchExcludedAndCapped(): void
    {
        $inquiryChild = new Phase5Fix1Product(31, 'simple', 'visible', [], 'publish', 987654321);
        $this->register($inquiryChild);
        $GLOBALS['jaam_test_post_meta'][31]['_jaam_price_mode'] = 'inquiry';
        $grouped = new Phase5Fix1Product(30, 'grouped', 'visible', [31], 'publish', 987654321);
        $searchOnly = new Phase5Fix1Product(32, 'simple', 'search', [], 'publish', 555);
        $normal = new Phase5Fix1Product(33, 'simple', 'visible', [], 'publish', 7000);
        foreach ([$grouped, $searchOnly, $normal] as $p) {
            $this->register($p);
        }
        $seenArgs = null;
        $GLOBALS['jaam_search_test_handler'] = static function (array $args) use (&$seenArgs) {
            $seenArgs = $args;
            return [30, 32, 33];
        };
        $result = DailyPriceQueryService::query([]);
        self::assertSame(DailyPriceQueryService::MAX_ROWS + 1,
            $seenArgs['posts_per_page'], 'never posts_per_page=-1');
        $ids = array_column($result['rows'], 'id');
        self::assertSame([30, 33], $ids, 'search-only row excluded');
        $groupedRow = $result['rows'][0];
        self::assertTrue($groupedRow['is_inquiry']);
        self::assertNull($groupedRow['price_toman']);
        self::assertNull($groupedRow['price_min']);
        self::assertStringNotContainsString('987654321',
            (string) json_encode($result), 'inquiry child price never in island');
        // Cache: second read does not re-query.
        $GLOBALS['jaam_search_test_handler'] = static fn () => [33];
        $cached = DailyPriceQueryService::query([]);
        self::assertSame([30, 33], array_column($cached['rows'], 'id'));
        // Invalidation (bulk apply) forces a fresh read.
        DailyPriceQueryService::invalidate();
        $fresh = DailyPriceQueryService::query([]);
        self::assertSame([33], array_column($fresh['rows'], 'id'));
    }

    public function testReviewGuardAdminAndProgrammaticExempt(): void
    {
        $data = ['comment_post_ID' => 40, 'comment_type' => 'review',
            'comment_content' => 'پاسخ مدیر', 'comment_parent' => 5];
        // Programmatic wp_new_comment: no POST, no URI.
        self::assertSame($data, ReviewGuard::guard($data));
        // Moderator (wp-admin reply) even with POST shape:
        // admin-ajax is is_admin() in real WP; the exemption is
        // by channel, not role (fix round 2).
        $_POST = ['comment_post_ID' => '40'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/wp-admin/admin-ajax.php';
        $GLOBALS['jaam_fix1_is_admin'] = true;
        $GLOBALS['jaam_a_caps'] = ['moderate_comments'];
        $GLOBALS['jaam_c_test_caps'] = ['moderate_comments'];
        self::assertSame($data, ReviewGuard::guard($data));
        $GLOBALS['jaam_fix1_is_admin'] = false;
        // Storefront form with valid nonce passes.
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_c_test_caps'] = [];
        $_SERVER['REQUEST_URI'] = '/wp-comments-post.php';
        $_POST['_jaam_review_nonce'] = 'nonce-jaam_review_40';
        $_POST['rating'] = '5';
        self::assertSame($data, ReviewGuard::guard($data));
    }

    public function testVerifiedBuyerOnlySetting(): void
    {
        self::assertTrue(ReviewGuard::canReview(40, 0), 'off by default');
        $GLOBALS['jaam_test_options']['woocommerce_review_rating_verification_required'] = 'yes';
        self::assertFalse(ReviewGuard::canReview(40, 0), 'guest blocked');
        self::assertFalse(ReviewGuard::canReview(40, 7),
            'no bought-check function = fail closed');
    }

    public function testQtyLimitsFromWoo(): void
    {
        $sold = new class {
            public function is_sold_individually(): bool { return true; }
        };
        self::assertSame(['qty_min' => 1, 'qty_max' => 1],
            VariationStateService::qtyLimits($sold));
        $capped = new class {
            public function is_sold_individually(): bool { return false; }
            public function get_min_purchase_quantity(): int { return 2; }
            public function get_max_purchase_quantity(): int { return 5; }
            public function managing_stock(): bool { return true; }
            public function get_stock_quantity(): int { return 3; }
            public function backorders_allowed(): bool { return false; }
        };
        self::assertSame(['qty_min' => 2, 'qty_max' => 3],
            VariationStateService::qtyLimits($capped),
            'stock caps below max_purchase_quantity');
        $open = new class {
            public function get_min_purchase_quantity(): int { return 1; }
            public function get_max_purchase_quantity(): int { return -1; }
        };
        self::assertSame(['qty_min' => 1, 'qty_max' => null],
            VariationStateService::qtyLimits($open), 'no hardcoded 20');
    }

    public function testBrandNewBrandTilesAndPanelOverrides(): void
    {
        $dtos = HomepageQueryService::brandFacetDtos([
            ['brand_key' => 'nothing', 'brand_source' => 'taxonomy',
                'cnt' => 4, 'label' => 'ناتینگ'],
            ['brand_key' => 'apple', 'brand_source' => 'title',
                'cnt' => 2, 'label' => ''],
        ]);
        $keys = array_column($dtos, 'key');
        self::assertContains('nothing', $keys, 'non-alias brand tiles');
        $tiles = HomepageQueryService::brandTiles($dtos,
            'https://example.test/shop/', ['nothing'], [[
                'key' => 'nothing', 'name' => 'برند ناتینگ',
                'url' => 'https://example.test/brand/nothing/',
                'image' => ['id' => 0,
                    'url' => 'https://example.test/logo.png', 'alt' => ''],
            ]]);
        self::assertSame('برند ناتینگ', $tiles[0]['label']);
        self::assertSame('https://example.test/brand/nothing/', $tiles[0]['url']);
        self::assertSame('https://example.test/logo.png', $tiles[0]['image']);
        self::assertSame(4, $tiles[0]['count']);
    }

    public function testRailBackfillFromReserves(): void
    {
        $rows = [];
        $ids = [];
        for ($i = 1; $i <= 20; $i++) {
            $ids[] = $i;
            $rows[] = ['id' => $i,
                'status' => $i <= 3 ? 'draft' : 'publish',
                'visibility' => 'visible', 'password' => '',
                'featured' => false, 'on_sale' => false,
                'in_stock' => true, 'date' => $i, 'category_ids' => []];
        }
        $rail = HomepageQueryService::railIds(
            ['mode' => 'manual', 'product_ids' => $ids], $rows);
        self::assertCount(HomepageQueryService::RAIL_CAP, $rail,
            'drafts backfilled from reserves past the cap');
        self::assertSame(4, $rail[0]);
        // Settings keep reserves instead of slicing to the cap.
        $settings = HomepageSettings::fromOptions(['home_rails' => [[
            'title' => 'r', 'mode' => 'manual',
            'product_ids' => array_map(
                static fn (int $i): array => ['product_id' => $i], $ids),
        ]]]);
        self::assertCount(20, $settings['rails'][0]['product_ids']);
    }

    /** #10: card DTO == REST item DTO (one factory/provider). */
    public function testCardDtoEqualsRestItemDto(): void
    {
        $product = [
            'id' => 7, 'slug' => 'p-7', 'url' => 'https://example.test/p/7',
            'title' => 'گوشی سامسونگ گلکسی', 'short_name' => '',
            'type' => 'simple', 'status' => 'publish',
            'visibility' => 'visible', 'sku' => 'SKU-7',
            'price' => 20000000, 'regular_price' => 25000000,
            'stock_status' => 'instock', 'inquiry' => false,
            'image' => ['src' => 'https://example.test/a.jpg',
                'srcset' => '', 'alt' => 'a'],
            'rating_avg' => 4.5, 'rating_count' => 12, 'total_sales' => 30,
            'date_created_gmt' => '2026-01-01 10:00:00',
            'date_modified_gmt' => '2026-01-02 10:00:00',
            'categories' => [], 'attributes' => [], 'brand_terms' => [],
            'manual_brand' => null, 'colors_meta' => [], 'specs_meta' => [],
            'warranty' => '', 'included_items' => [], 'variations' => [],
        ];
        $source = new class($product) implements IndexSource {
            public function __construct(private array $p) {}
            public function product(int $id): ?array
            { return 7 === $id ? $this->p : null; }
            public function publishedIdsAfter(int $c, int $l): array
            { return [7]; }
            public function publishedCount(): int { return 1; }
            public function parentId(int $id): int { return $id; }
            public function productIdsForTerm(string $tax, int $t, int $limit = 500): array
            { return []; }
        };
        $provider = new DtoCatalogProvider($source,
            new DtoProductAdapter(), static fn (): array => []);
        $card = $provider->cards([7])[7] ?? null;
        self::assertNotNull($card);
        $tokens = Normalizer::indexTokens('گوشی سامسونگ گلکسی');
        $row = ['product_id' => 7, 'brand_key' => '',
            'price_min' => 20000000, 'can_order' => 1, 'has_image' => 1,
            'total_sales' => 30, 'date_created_gmt' => '2026-01-01 00:00:00',
            'visibility' => 'visible', 'sku_norm' => null,
            'title_norm' => Normalizer::normalize('گوشی سامسونگ گلکسی'),
            'tokens' => ['title' => $tokens['canonical'],
                'alias' => $tokens['alias'], 'brand' => []],
            'facets' => []];
        $endpoint = new RestCatalogEndpoint(new QueryParams([], []),
            new QueryCollection(new QueryInMemoryIndex([$row])),
            $provider, new RateLimit(new RateLimitInMemoryStore()));
        $result = $endpoint->handle(['context' => 'catalog'],
            ['REMOTE_ADDR' => '127.0.0.1'], null);
        self::assertSame(200, $result['status'],
            json_encode($result['body'], JSON_UNESCAPED_UNICODE));
        $item = $result['body']['data']['items'][0] ?? null;
        self::assertSame(RestCatalogEndpoint::guardPrice($card), $item,
            'REST item must be the identical card DTO');
        // One construction site for provider/collection/params.
        $wiring = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Catalog/CatalogWiring.php');
        self::assertSame(1, substr_count($wiring, 'new DtoCatalogProvider'));
        $archive = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Catalog/ArchiveQueryService.php');
        self::assertStringNotContainsString('new DtoCatalogProvider', $archive);
        self::assertStringNotContainsString('new QueryCollection', $archive);
    }

    /** T30: phase-2 batch apply/rollback/conflict on daily table. */
    public function testT30BatchEffectOnDailyTable(): void
    {
        $product = new Phase5Fix1Product(41, 'simple', 'visible', [],
            'publish', 100000);
        $inquiry = new Phase5Fix1Product(42, 'simple', 'visible', [],
            'publish', 987654321);
        $this->register($product);
        $this->register($inquiry);
        $GLOBALS['jaam_test_post_meta'][42]['_jaam_price_mode'] = 'inquiry';
        $GLOBALS['jaam_search_test_handler'] = static fn () => [41, 42];
        $daily = static function (): array {
            $rows = DailyPriceQueryService::query([])['rows'];
            return array_column($rows, null, 'id');
        };
        self::assertSame(100000, $daily()[41]['price_toman']);
        $batch = new BulkPriceBatch(new InMemoryPriceBatchStore(),
            static fn () => 1000);
        $current = static fn (int $id): array => [
            'regular_price' => $product->get_regular_price(),
            'sale_price' => null, 'stock_status' => 'instock'];
        $writer = static function (array $item) use ($product): bool {
            $product->setPrice((int) $item['new_regular']);
            DailyPriceQueryService::invalidate(); // bulk hook path
            return true;
        };
        $row = static fn (int $expected, int $new): array => [[
            'id' => 41, 'status' => 'changed',
            'expected_regular' => $expected, 'new_regular' => $new,
            'expected_sale' => null, 'new_sale' => null,
            'expected_stock_status' => 'instock',
            'new_stock_status' => 'instock']];
        // Apply: daily table shows the new price, cache fresh.
        $issued = $batch->createPreview(
            ['rows' => $row(100000, 90000), 'counts' => []], 7);
        $applied = $batch->apply($issued['batch_id'], $issued['token'],
            7, $current, $writer);
        self::assertTrue($applied['ok'], json_encode($applied));
        self::assertSame(90000, $daily()[41]['price_toman']);
        // Inquiry never silently becomes purchasable/priced.
        self::assertTrue($daily()[42]['is_inquiry']);
        self::assertNull($daily()[42]['price_toman']);
        // Rollback: daily values return.
        $rolled = $batch->rollback($issued['batch_id'], $current, $writer);
        self::assertTrue($rolled['ok'] ?? false, json_encode($rolled));
        self::assertSame(100000, $daily()[41]['price_toman']);
        // Conflict: price moved after preview; daily shows the
        // fresh price, never the stale batch target.
        $issued2 = $batch->createPreview(
            ['rows' => $row(100000, 80000), 'counts' => []], 7);
        $product->setPrice(95000);
        DailyPriceQueryService::invalidate();
        $conflicted = $batch->apply($issued2['batch_id'],
            $issued2['token'], 7, $current, $writer);
        self::assertNotSame([], $conflicted['conflicts'] ?? []);
        self::assertSame(95000, $daily()[41]['price_toman']);
        self::assertTrue($daily()[42]['is_inquiry']);
    }
}
