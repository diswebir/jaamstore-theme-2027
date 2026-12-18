<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 6 (audit round 6, lean): price-filter
 * widget SQL hidden exclusion must be term-based (Woo stores
 * catalog visibility only as product_visibility terms, never
 * writes `_visibility` postmeta), and an unknown widget SQL
 * shape must fail closed (safe empty aggregate), not pass
 * through with inquiry/hidden bounds intact.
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

class JaamFix6Product
{
    public function __construct(
        private string $mode = 'fixed',
        private string $visibility = 'visible'
    ) {
    }
    public function get_id(): int
    {
        return 39;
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
        return $this->visibility;
    }
    public function get_meta(string $key): string
    {
        return '_jaam_price_mode' === $key ? $this->mode : '';
    }
}

final class Phase3Fix6Test extends TestCase
{
    private string $sql = "SELECT min( min_price ) as min_price, "
        . "MAX( max_price ) as max_price FROM "
        . "wp_wc_product_meta_lookup WHERE product_id IN ("
        . "SELECT ID FROM wp_posts WHERE "
        . "wp_posts.post_type IN ('product') AND "
        . "wp_posts.post_status = 'publish' )";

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
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        unset($GLOBALS['wpdb']);
    }

    public function testWidgetSqlHiddenIsTermBased(): void
    {
        $out = StoreApiPriceGuard::guardPriceFilterSql($this->sql);
        self::assertIsString($out);
        // Inquiry meta exclusion stays.
        self::assertStringContainsString(
            "jaam_pf_pm.meta_value = 'inquiry'", $out);
        // Hidden = BOTH product_visibility terms, via
        // term_relationships/term_taxonomy/terms.
        self::assertStringContainsString(
            'wp_term_relationships', $out);
        self::assertStringContainsString('wp_term_taxonomy', $out);
        self::assertStringContainsString('wp_terms', $out);
        self::assertStringContainsString(
            "taxonomy = 'product_visibility'", $out);
        self::assertStringContainsString(
            "'exclude-from-catalog'", $out);
        self::assertStringContainsString(
            "'exclude-from-search'", $out);
        self::assertMatchesRegularExpression(
            '/COUNT\(DISTINCT[^)]*slug\)\s*=\s*2/', $out);
        // Exclusions sit inside the product subquery.
        self::assertLessThan(strrpos($out, ')'),
            strpos($out, 'wp_term_relationships'));
        self::assertStringEndsWith(')', $out);
    }

    public function testWidgetSqlUnknownShapeFailsClosed(): void
    {
        // Plugin reshaped the aggregate: no closing paren.
        $reshaped = $this->sql . ' ORDER BY 1';
        $out = StoreApiPriceGuard::guardPriceFilterSql($reshaped);
        self::assertIsString($out);
        self::assertStringNotContainsString(
            'wc_product_meta_lookup', $out);
        self::assertMatchesRegularExpression(
            '/SELECT\s+NULL\s+AS\s+min_price,\s*NULL\s+AS\s+max_price/i',
            $out);
        // Lookup aggregate without the posts subquery: also
        // unknown shape, also fail closed.
        $bare = 'SELECT MAX( max_price ) as max_price FROM '
            . 'wp_wc_product_meta_lookup';
        $out = StoreApiPriceGuard::guardPriceFilterSql($bare);
        self::assertStringNotContainsString(
            'wc_product_meta_lookup', (string) $out);
        // Missing term tables: cannot exclude hidden, fail
        // closed instead of leaking bounds.
        unset($GLOBALS['wpdb']->terms);
        $out = StoreApiPriceGuard::guardPriceFilterSql($this->sql);
        self::assertStringNotContainsString(
            'wc_product_meta_lookup', (string) $out);
    }

    public function testCartSessionLoadKeepsBadItemForGuard(
    ): void {
        // Woo session load drops non-purchasable items with
        // its own error notice before guardCartLoaded can
        // remove them with jaam_inquiry_item_removed; the
        // session-load filter must keep bad items so the
        // guard removal + 409 code path runs (fix5
        // is_purchasable=false regression, audit round 6).
        $inquiry = new JaamFix6Product('inquiry');
        $hidden = new JaamFix6Product('fixed', 'hidden');
        $normal = new JaamFix6Product('fixed');
        self::assertTrue(StoreApiPriceGuard::
            guardCartItemIsPurchasable(
                false, 'k', [], $inquiry));
        self::assertTrue(StoreApiPriceGuard::
            guardCartItemIsPurchasable(
                false, 'k', [], $hidden));
        // Genuinely non-purchasable normal product: Woo's
        // own removal stands.
        self::assertFalse(StoreApiPriceGuard::
            guardCartItemIsPurchasable(
                false, 'k', [], $normal));
        self::assertTrue(StoreApiPriceGuard::
            guardCartItemIsPurchasable(
                true, 'k', [], $normal));
        $rows = array_column(
            StoreApiPriceGuard::hookManifest(),
            'callback', 'hook');
        self::assertSame('guardCartItemIsPurchasable',
            $rows['woocommerce_cart_item_is_purchasable']
                ?? null);
    }

    public function testWidgetSqlUntouchedCases(): void
    {
        // Not the widget aggregate: untouched.
        self::assertSame('SELECT 1',
            StoreApiPriceGuard::guardPriceFilterSql('SELECT 1'));
        self::assertSame(42,
            StoreApiPriceGuard::guardPriceFilterSql(42));
        // Editor exempt: untouched even when reshaped.
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        self::assertSame($this->sql,
            StoreApiPriceGuard::guardPriceFilterSql($this->sql));
        self::assertSame($this->sql . ' ORDER BY 1',
            StoreApiPriceGuard::guardPriceFilterSql(
                $this->sql . ' ORDER BY 1'));
    }
}
