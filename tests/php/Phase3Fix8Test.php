<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 8 (audit round 8 security 8.7, no):
 * public grouped parent aggregates an inquiry child's exact
 * price into Store prices/price_range (collectIds never
 * collected grouped_items), wc/v3 prepare, catalog DTO and
 * the armed price oracle (parent lookup min/max). Mirror
 * classicBadProduct: any bad grouped child neutralises /
 * pre-query-excludes the parent.
 */

use JaamStoreCore\Catalog\IndexWooSource;
use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Security'
    . '/StoreApiPriceGuard.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Catalog'
    . '/IndexWooSource.php';

if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_fix8_products'][(int) $id]
            ?? $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
}
if (!function_exists('get_post_status')) {
    function get_post_status($id)
    {
        // Default publish: other suites relied on this
        // function being absent (never false for unknown).
        return $GLOBALS['jaam_test_posts'][(int) $id]
            ->post_status ?? 'publish';
    }
}

if (!function_exists('current_user_can')) {
    function current_user_can(string $capability): bool
    {
        return in_array($capability,
            $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}

final class JaamFix8Product
{
    /** @param int[] $children */
    public function __construct(private array $children)
    {
    }
    public function get_id(): int
    {
        return 10;
    }
    public function get_status(): string
    {
        return 'publish';
    }
    public function get_parent_id(): int
    {
        return 0;
    }
    public function get_catalog_visibility(): string
    {
        return 'visible';
    }
    public function get_meta(string $key): string
    {
        return '_jaam_price_mode' === $key ? 'fixed' : '';
    }
    /** @return int[] */
    public function get_children(): array
    {
        return $this->children;
    }
    public function get_type(): string
    {
        return 'grouped';
    }
    public function get_name(): string
    {
        return 'Grouped';
    }
    public function get_image_id(): int
    {
        return 0;
    }
    public function get_sku(): string
    {
        return '';
    }
    public function get_price(): string
    {
        return '876543200';
    }
    public function get_regular_price(): string
    {
        return '876543200';
    }
    public function get_stock_status(): string
    {
        return 'instock';
    }
    public function is_purchasable(): bool
    {
        return false;
    }
    public function get_average_rating(): float
    {
        return 0.0;
    }
    public function get_rating_count(): int
    {
        return 0;
    }
    public function get_total_sales(): int
    {
        return 0;
    }
    public function get_date_created(): ?object
    {
        return null;
    }
    public function get_date_modified(): ?object
    {
        return null;
    }
    public function get_gallery_image_ids(): array
    {
        return [];
    }
    public function get_attributes(): array
    {
        return [];
    }
}

final class JaamFix8Request
{
    /** @param array<string,mixed> $params */
    public function __construct(private array $params)
    {
    }
    public function get_route(): string
    {
        return '/wc/store/v1/products';
    }
    /** @return array<string,mixed> */
    public function get_params(): array
    {
        return $this->params;
    }
    public function get_method(): string
    {
        return 'GET';
    }
}

final class Phase3Fix8Test extends TestCase
{
    private const PRICE = '876543200';

    protected function setUp(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['wpdb'] = (object) [
            'posts' => 'wp_posts',
            'postmeta' => 'wp_postmeta',
            'term_relationships' => 'wp_term_relationships',
            'term_taxonomy' => 'wp_term_taxonomy',
            'terms' => 'wp_terms',
        ];
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        foreach ([10, 11, 12] as $id) {
            $GLOBALS['jaam_test_posts'][$id] = (object) [
                'ID' => $id, 'post_type' => 'product',
                'post_status' => 'publish', 'post_parent' => 0,
            ];
        }
        $GLOBALS['jaam_test_post_meta'][10]['_children'] = [11];
        $GLOBALS['jaam_test_post_meta'][11]
            ['_jaam_price_mode'] = 'inquiry';
        $GLOBALS['jaam_test_post_meta'][11]['_price']
            = self::PRICE;
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        unset($GLOBALS['wpdb']);
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
    }

    /** @return array<string,mixed> */
    private function groupedNode(): array
    {
        return [
            'id' => 10, 'type' => 'grouped',
            'name' => 'گروه', 'grouped_items' => [11],
            'on_sale' => true, 'is_purchasable' => true,
            'price_html' => self::PRICE,
            'prices' => [
                'price' => self::PRICE,
                'regular_price' => self::PRICE,
                'sale_price' => self::PRICE,
                'price_range' => [
                    'min_amount' => self::PRICE,
                    'max_amount' => self::PRICE,
                ],
            ],
        ];
    }

    public function testStoreGroupedInquiryChildNeutralised(): void
    {
        $asked = [];
        $resolver = static function (array $ids) use (&$asked) {
            $asked = $ids;
            return [
                10 => ['public' => true, 'inquiry' => false],
                11 => ['public' => true, 'inquiry' => true],
            ];
        };
        $out = StoreApiPriceGuard::scrubStoreData(
            [$this->groupedNode()], $resolver);
        self::assertContains(11, $asked,
            'grouped_items collected for state resolution');
        $node = $out['data'][0];
        self::assertNull($node['prices']['price']);
        self::assertNull(
            $node['prices']['price_range']['min_amount']);
        self::assertNull(
            $node['prices']['price_range']['max_amount']);
        self::assertFalse($node['on_sale']);
        self::assertStringNotContainsString(
            self::PRICE, (string) json_encode($node));

        // Control: normal child, parent price stands.
        $ok = StoreApiPriceGuard::scrubStoreData(
            [$this->groupedNode()],
            static fn (array $ids): array => [
                10 => ['public' => true, 'inquiry' => false],
                11 => ['public' => true, 'inquiry' => false],
            ]);
        self::assertSame(self::PRICE,
            $ok['data'][0]['prices']['price']);
    }

    public function testPrepareGroupedInquiryChildScrubbed(): void
    {
        $data = [
            'id' => 10, 'type' => 'grouped',
            'grouped_products' => [11],
            'price' => self::PRICE,
            'regular_price' => self::PRICE,
            'sale_price' => self::PRICE,
            'price_html' => self::PRICE,
            'on_sale' => true, 'purchasable' => true,
        ];
        $out = StoreApiPriceGuard::guardWcPrepare(
            $data, new JaamFix8Product([11]));
        self::assertSame('', $out['price']);
        self::assertSame('', $out['price_html']);
        self::assertFalse($out['on_sale']);
        self::assertStringNotContainsString(
            self::PRICE, (string) json_encode($out));

        // Control: normal child stands for a guest.
        $GLOBALS['jaam_test_post_meta'][11]
            ['_jaam_price_mode'] = 'fixed';
        StoreApiPriceGuard::resetRequestState();
        $ok = StoreApiPriceGuard::guardWcPrepare(
            $data, new JaamFix8Product([11]));
        self::assertSame(self::PRICE, $ok['price']);
    }

    public function testCatalogGroupedInquiryChildNeutralised(): void
    {
        $dto = [
            'id' => 10, 'type' => 'grouped', 'name' => 'گروه',
            'price' => [
                'price_toman' => (int) self::PRICE,
                'regular_price_toman' => (int) self::PRICE,
                'on_sale' => true, 'is_inquiry' => false,
            ],
            'purchasable' => true,
        ];
        [$out] = StoreApiPriceGuard::scrubCatalogData($dto);
        self::assertNull($out['price']['price_toman']);
        self::assertTrue($out['price']['is_inquiry']);
        self::assertFalse($out['price']['on_sale']);
        self::assertStringNotContainsString(
            self::PRICE, (string) json_encode($out));

        // Control: normal child stands.
        $GLOBALS['jaam_test_post_meta'][11]
            ['_jaam_price_mode'] = 'fixed';
        StoreApiPriceGuard::resetRequestState();
        [$ok] = StoreApiPriceGuard::scrubCatalogData($dto);
        self::assertSame((int) self::PRICE,
            $ok['price']['price_toman']);
    }

    public function testOracleExcludesGroupedBadChildParent(): void
    {
        StoreApiPriceGuard::guardRestPreDispatch(
            null, null,
            new JaamFix8Request(['min_price' => '1']));
        $query = new class {
            public function get(string $key): mixed
            {
                return 'post_type' === $key ? 'product' : null;
            }
        };
        $out = StoreApiPriceGuard::guardStorePriceOracleClauses(
            ['where' => ' AND 1=1'], $query);
        $where = (string) $out['where'];
        // Serialized _children join to the bad child id.
        self::assertStringContainsString("'_children'", $where);
        self::assertMatchesRegularExpression(
            "/LIKE CONCAT\\('%i:',\\s*[a-z_]+\\.ID,\\s*';%'\\)/",
            $where);
        self::assertStringContainsString(
            "meta_value = 'inquiry'", $where);
        // Hidden child is term-based too (both slugs).
        self::assertGreaterThanOrEqual(2, substr_count(
            $where, "'exclude-from-catalog'"));

        // Widget bounds aggregate: same grouped exclusion.
        $sql = 'SELECT min_price, max_price FROM wp_posts'
            . ' JOIN wc_product_meta_lookup ON 1=1'
            . ' WHERE (SELECT 1 FROM wp_posts)';
        $guarded = StoreApiPriceGuard::guardPriceFilterSql($sql);
        self::assertStringContainsString(
            "'_children'", (string) $guarded);
    }

    public function testCatalogSourceGroupedInquiryChild(): void
    {
        $parent = new JaamFix8Product([11]);
        $child = new JaamFix8Product([]);
        $GLOBALS['jaam_fix8_products'] = [10 => $parent, 11 => $child];
        $GLOBALS['jaam_d_products'] = [10 => $parent, 11 => $child];
        $GLOBALS['jaam_test_post_meta'][10]
            ['_jaam_price_mode'] = 'fixed';
        $row = (new IndexWooSource())->product(10);
        self::assertNotNull($row);
        self::assertTrue($row['inquiry'],
            'grouped parent index row inquiry via bad child');
        $GLOBALS['jaam_test_post_meta'][11]
            ['_jaam_price_mode'] = 'fixed';
        $ok = (new IndexWooSource())->product(10);
        self::assertFalse($ok['inquiry']);
        unset($GLOBALS['jaam_fix8_products'],
            $GLOBALS['jaam_d_products']);
    }

    public function testOnSaleListDropsGroupedBadChildParent(): void
    {
        $out = StoreApiPriceGuard::guardShortcodeProductsQuery(
            ['post__in' => [10, 12]], null, 'sale_products');
        self::assertSame([12], $out['post__in']);
    }
}
