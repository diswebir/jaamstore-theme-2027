<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 5 (audit round 5, lean): V1 inquiry price
 * in classic HTML (woocommerce_get_price_html), JSON-LD
 * offers and variation JSON; V2 price-filter widget bounds
 * and [products] shortcode / products-widget price-ordering
 * oracles on secondary queries, plus every other classic
 * price surface found by grep (grouped label via
 * is_purchasable, sale flag, on-sale id lists, leftover Woo
 * price-ordering clauses).
 */

use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Security'
    . '/StoreApiPriceGuard.php';

if (!function_exists('current_user_can')) {
    function current_user_can(string $capability): bool
    {
        return in_array($capability,
            $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}

class JaamFix5Product
{
    public function __construct(
        private int $id,
        private string $mode = '',
        private string $visibility = 'visible',
        private int $parentId = 0,
        private string $status = 'publish'
    ) {
    }
    public function get_id(): int
    {
        return $this->id;
    }
    public function get_status(): string
    {
        return $this->status;
    }
    public function get_parent_id(): int
    {
        return $this->parentId;
    }
    public function get_catalog_visibility(): string
    {
        return $this->visibility;
    }
    public function get_meta(string $key): string
    {
        return '_jaam_price_mode' === $key ? $this->mode : '';
    }
}

final class JaamFix5Grouped extends JaamFix5Product
{
    /** @param int[] $children */
    public function __construct(private array $children)
    {
        parent::__construct(45, 'fixed');
    }
    /** @return int[] */
    public function get_children(): array
    {
        return $this->children;
    }
}

final class JaamFix5Query
{
    /** @param array<string,mixed> $vars */
    public function __construct(
        private array $vars = ['post_type' => 'product'],
        private bool $main = false
    ) {
    }
    public function get(string $key): mixed
    {
        return $this->vars[$key] ?? null;
    }
    public function is_main_query(): bool
    {
        return $this->main;
    }
}

final class Phase3Fix5Test extends TestCase
{
    /** @var array<string,mixed> */
    private array $savedGet = [];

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
        // Inquiry parent 39 + variation 41 for resolveStates.
        $GLOBALS['jaam_test_posts'] = [
            39 => (object) ['post_type' => 'product',
                'post_status' => 'publish', 'post_parent' => 0],
            41 => (object) ['post_type' => 'product_variation',
                'post_status' => 'publish', 'post_parent' => 39],
            40 => (object) ['post_type' => 'product',
                'post_status' => 'publish', 'post_parent' => 0],
        ];
        $GLOBALS['jaam_test_post_meta'] = [
            39 => ['_jaam_price_mode' => 'inquiry'],
        ];
        // Grouped children resolve through wc_get_product;
        // a missing child walls since phase5 fix round 2, so
        // the clean child must really exist in the fixture.
        $GLOBALS['jaam_fix8_products'][39] = $this->inquiry();
        $GLOBALS['jaam_fix8_products'][40] = $this->normal();
        $GLOBALS['jaam_d_products'][39] = $this->inquiry();
        $GLOBALS['jaam_d_products'][40] = $this->normal();
        $this->savedGet = $_GET;
        $_GET = [];
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        unset($GLOBALS['wpdb'], $GLOBALS['jaam_test_posts'],
            $GLOBALS['jaam_test_post_meta']);
        $_GET = $this->savedGet;
    }

    private function inquiry(): JaamFix5Product
    {
        return new JaamFix5Product(39, 'inquiry');
    }

    private function normal(): JaamFix5Product
    {
        return new JaamFix5Product(40, 'fixed');
    }

    private function where(
        array $clauses, mixed $query
    ): string {
        $out = StoreApiPriceGuard::guardStorePriceOracleClauses(
            $clauses + ['where' => ' AND 1=1'], $query);
        return (string) $out['where'];
    }

    /* ---- V1: classic HTML / JSON-LD / variation ---- */

    public function testPriceHtmlInquiryLabelNoDigits(): void
    {
        $html = '<span class="amount">765,432,109 تومان</span>';
        $out = StoreApiPriceGuard::guardClassicPriceHtml(
            $html, $this->inquiry());
        self::assertStringContainsString('قیمت استعلامی', $out);
        self::assertDoesNotMatchRegularExpression('/\d/', $out);
        // Editor gets the label too (§3.11 for all roles).
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        self::assertSame($out,
            StoreApiPriceGuard::guardClassicPriceHtml(
                $html, $this->inquiry()));
        // Hidden and draft are non-public: same label.
        self::assertSame($out,
            StoreApiPriceGuard::guardClassicPriceHtml($html,
                new JaamFix5Product(42, 'fixed', 'hidden')));
        self::assertSame($out,
            StoreApiPriceGuard::guardClassicPriceHtml($html,
                new JaamFix5Product(43, 'fixed', 'visible',
                    0, 'draft')));
        // Variation of an inquiry parent.
        self::assertSame($out,
            StoreApiPriceGuard::guardClassicPriceHtml($html,
                new JaamFix5Product(41, '', 'visible', 39)));
        // Grouped range aggregates child prices: any bad
        // child labels the whole range (live-found leak).
        self::assertSame($out,
            StoreApiPriceGuard::guardClassicPriceHtml($html,
                new JaamFix5Grouped([39, 40])));
        self::assertSame($html,
            StoreApiPriceGuard::guardClassicPriceHtml($html,
                new JaamFix5Grouped([40])));
        // Normal product untouched, byte-identical.
        self::assertSame($html,
            StoreApiPriceGuard::guardClassicPriceHtml(
                $html, $this->normal()));
    }

    public function testStructuredDataOffersDropped(): void
    {
        $markup = ['@type' => 'Product', 'name' => 'x',
            'offers' => [['price' => '765432109']]];
        $out = StoreApiPriceGuard::guardStructuredDataProduct(
            $markup, $this->inquiry());
        self::assertArrayNotHasKey('offers', $out);
        self::assertSame('x', $out['name']);
        self::assertSame($markup,
            StoreApiPriceGuard::guardStructuredDataProduct(
                $markup, $this->normal()));
    }

    public function testAvailableVariationNeutralised(): void
    {
        $data = ['price_html' => '<span>765432109</span>',
            'display_price' => 765432109,
            'display_regular_price' => 765432109,
            'is_purchasable' => true, 'sku' => 'keep'];
        $variation = new JaamFix5Product(41, '', 'visible', 39);
        $out = StoreApiPriceGuard::guardAvailableVariation(
            $data, $this->inquiry(), $variation);
        self::assertSame('', $out['price_html']);
        self::assertSame('', $out['display_price']);
        self::assertSame('', $out['display_regular_price']);
        self::assertFalse($out['is_purchasable']);
        self::assertSame('keep', $out['sku']);
        self::assertSame($data,
            StoreApiPriceGuard::guardAvailableVariation(
                $data, $this->normal(),
                new JaamFix5Product(44, '', 'visible', 40)));
    }

    public function testPurchasableAndOnSaleFalse(): void
    {
        self::assertFalse(
            StoreApiPriceGuard::guardClassicPurchasable(
                true, $this->inquiry()));
        self::assertFalse(
            StoreApiPriceGuard::guardClassicOnSale(
                true, $this->inquiry()));
        self::assertTrue(
            StoreApiPriceGuard::guardClassicPurchasable(
                true, $this->normal()));
        self::assertTrue(
            StoreApiPriceGuard::guardClassicOnSale(
                true, $this->normal()));
    }

    /* ---- V2: secondary-query oracles ---- */

    /** @return iterable<string,array{0:array<string,mixed>}> */
    public static function secondaryOracle(): iterable
    {
        yield 'shortcode orderby price' =>
            [['post_type' => 'product', 'orderby' => 'price']];
        yield 'shortcode orderby price-desc' =>
            [['post_type' => 'product',
              'orderby' => 'price-desc']];
        yield 'orderby array form' =>
            [['post_type' => 'product',
              'orderby' => ['price' => 'ASC']]];
        yield 'widget meta_key _price' =>
            [['post_type' => 'product', 'meta_key' => '_price',
              'orderby' => 'meta_value_num']];
        yield 'hide-free meta_query' =>
            [['post_type' => 'product', 'meta_query' => [
                ['key' => '_price', 'value' => 0,
                 'compare' => '>']]]];
        yield 'on-sale meta_query nested' => [[
            'post_type' => 'product',
            'meta_query' => ['relation' => 'AND',
                [['key' => '_sale_price',
                  'compare' => 'EXISTS']]],
        ]];
    }

    /** @param array<string,mixed> $vars */
    #[\PHPUnit\Framework\Attributes\DataProvider(
        'secondaryOracle')]
    public function testSecondaryPriceQueryArms(
        array $vars
    ): void {
        $query = new JaamFix5Query($vars, false);
        StoreApiPriceGuard::guardClassicPriceOracle($query);
        self::assertStringContainsString(
            'NOT EXISTS', $this->where([], $query));
    }

    public function testSecondaryPlainQueryUntouched(): void
    {
        // Related/recent: inquiry still lists (label only).
        $query = new JaamFix5Query(
            ['post_type' => 'product', 'orderby' => 'rand']);
        $_GET = ['min_price' => '5', 'orderby' => 'price'];
        StoreApiPriceGuard::guardClassicPriceOracle($query);
        self::assertSame(' AND 1=1', $this->where([], $query));
        // Non-product price query and editor stay unarmed.
        $post = new JaamFix5Query(
            ['post_type' => 'post', 'orderby' => 'price']);
        StoreApiPriceGuard::guardClassicPriceOracle($post);
        self::assertSame(' AND 1=1', $this->where([], $post));
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        $price = new JaamFix5Query(
            ['post_type' => 'product', 'orderby' => 'price']);
        StoreApiPriceGuard::guardClassicPriceOracle($price);
        self::assertSame(' AND 1=1', $this->where([], $price));
    }

    public function testLeftoverPriceClausesExcluded(): void
    {
        $query = new JaamFix5Query(
            ['post_type' => 'product', 'orderby' => 'rand']);
        // Woo's global price-order callback outlived the
        // shortcode: final clauses sort on lookup price.
        self::assertStringContainsString('NOT EXISTS',
            $this->where(['orderby' =>
                ' wc_product_meta_lookup.min_price ASC '],
                $query));
        self::assertStringContainsString('NOT EXISTS',
            $this->where(['where' => ' AND NOT (5<'
                . 'wc_product_meta_lookup.min_price) '],
                $query));
        self::assertStringContainsString('NOT EXISTS',
            $this->where(['join' => " JOIN wp_postmeta mt1 ON "
                . "(mt1.meta_key = '_price') "], $query));
        self::assertSame(' AND 1=1', $this->where(
            ['orderby' => ' wp_posts.post_date DESC '], $query));
        // Editor exempt from the belt too.
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        self::assertSame(' AND 1=1',
            $this->where(['orderby' =>
                ' wc_product_meta_lookup.max_price DESC '],
                $query));
    }

    public function testPriceFilterWidgetSqlExcludes(): void
    {
        $sql = "SELECT min( min_price ) as min_price, "
            . "MAX( max_price ) as max_price FROM "
            . "wp_wc_product_meta_lookup WHERE product_id IN ("
            . "SELECT ID FROM wp_posts WHERE "
            . "wp_posts.post_type IN ('product') AND "
            . "wp_posts.post_status = 'publish' )";
        $out = StoreApiPriceGuard::guardPriceFilterSql($sql);
        self::assertStringContainsString(
            "jaam_pf_pm.meta_value = 'inquiry'", $out);
        self::assertStringContainsString(
            "jaam_pf_pm.meta_value = 'hidden'", $out);
        self::assertStringEndsWith(')', $out);
        // Exclusion sits inside the product subquery.
        self::assertLessThan(strrpos($out, ')'),
            strpos($out, 'jaam_pf_pm'));
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        self::assertSame($sql,
            StoreApiPriceGuard::guardPriceFilterSql($sql));
        $GLOBALS['jaam_a_caps'] = [];
        self::assertSame('SELECT 1',
            StoreApiPriceGuard::guardPriceFilterSql('SELECT 1'));
    }

    public function testOnSaleIdListsExcludeBad(): void
    {
        $args = ['post_type' => 'product',
            'post__in' => [0, 39, 40]];
        $out = StoreApiPriceGuard::guardShortcodeProductsQuery(
            $args, ['on_sale' => 'true'], 'products');
        self::assertSame([0, 40], $out['post__in']);
        $out = StoreApiPriceGuard::guardShortcodeProductsQuery(
            $args, [], 'sale_products');
        self::assertSame([0, 40], $out['post__in']);
        // Plain shortcode untouched.
        self::assertSame($args,
            StoreApiPriceGuard::guardShortcodeProductsQuery(
                $args, ['on_sale' => 'false'], 'products'));
        // Widget: post__in (onsale mode) excluded, plain not.
        $out = StoreApiPriceGuard::guardProductsWidgetQuery($args);
        self::assertSame([0, 40], $out['post__in']);
        $plain = ['post_type' => 'product'];
        self::assertSame($plain,
            StoreApiPriceGuard::guardProductsWidgetQuery($plain));
        // Editor untouched.
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        self::assertSame($args,
            StoreApiPriceGuard::guardProductsWidgetQuery($args));
    }

    public function testManifestHasClassicRows(): void
    {
        $want = [
            'woocommerce_get_price_html' =>
                'guardClassicPriceHtml',
            'woocommerce_structured_data_product' =>
                'guardStructuredDataProduct',
            'woocommerce_available_variation' =>
                'guardAvailableVariation',
            'woocommerce_is_purchasable' =>
                'guardClassicPurchasable',
            'woocommerce_variation_is_purchasable' =>
                'guardClassicPurchasable',
            'woocommerce_product_is_on_sale' =>
                'guardClassicOnSale',
            'woocommerce_price_filter_sql' =>
                'guardPriceFilterSql',
            'woocommerce_shortcode_products_query' =>
                'guardShortcodeProductsQuery',
            'woocommerce_products_widget_query_args' =>
                'guardProductsWidgetQuery',
        ];
        $seen = [];
        foreach (StoreApiPriceGuard::hookManifest() as $row) {
            if (isset($want[$row['hook']])) {
                $seen[$row['hook']] = $row;
                self::assertSame(PHP_INT_MAX, $row['priority'],
                    $row['hook']);
                self::assertSame($want[$row['hook']],
                    $row['callback'], $row['hook']);
            }
        }
        self::assertSame(array_keys($want), array_keys($seen));
    }
}
