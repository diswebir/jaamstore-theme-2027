<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 7 (audit round 7 security 9.0, no):
 * Store API has no default catalog_visibility tax_query, so
 * a published hidden product entered the guest price-oracle
 * query and was only scrubbed post-response — X-WP-Total
 * header presence leaked one bit per min/max, orderby=price
 * or on_sale request (binary price search). Hidden exclusion
 * in guardStorePriceOracleClauses must be term-based like
 * fix6 (both product_visibility slugs, COUNT DISTINCT = 2),
 * parent-aware; `_visibility` meta stays legacy belt only.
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

final class JaamFix7Request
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

final class Phase3Fix7Test extends TestCase
{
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

    private function armedWhere(array $params): string
    {
        StoreApiPriceGuard::guardRestPreDispatch(
            null, null, new JaamFix7Request($params));
        $query = new class {
            public function get(string $key): mixed
            {
                return 'post_type' === $key ? 'product' : null;
            }
        };
        $out = StoreApiPriceGuard::guardStorePriceOracleClauses(
            ['where' => ' AND 1=1'], $query);
        return (string) $out['where'];
    }

    /** @return iterable<string,array{0:array<string,mixed>}> */
    public static function oracleParams(): iterable
    {
        yield 'min_price' => [['min_price' => '876543210']];
        yield 'max_price' => [['max_price' => '876543210']];
        yield 'orderby price' => [['orderby' => 'price']];
        yield 'on_sale' => [['on_sale' => true]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('oracleParams')]
    public function testStoreOracleHiddenIsTermBased(
        array $params
    ): void {
        $where = $this->armedWhere($params);
        // Inquiry meta exclusion stays.
        self::assertStringContainsString(
            "jaam_oracle_pm.meta_value = 'inquiry'", $where);
        // Hidden = BOTH product_visibility terms via
        // term_relationships/term_taxonomy/terms.
        self::assertStringContainsString(
            'wp_term_relationships', $where);
        self::assertStringContainsString(
            'wp_term_taxonomy', $where);
        self::assertStringContainsString('wp_terms', $where);
        self::assertStringContainsString(
            "taxonomy = 'product_visibility'", $where);
        self::assertStringContainsString(
            "'exclude-from-catalog'", $where);
        self::assertStringContainsString(
            "'exclude-from-search'", $where);
        self::assertMatchesRegularExpression(
            '/COUNT\(DISTINCT[^)]*slug\)\s*=\s*2/', $where);
        // Parent-aware: variation of a hidden parent too,
        // grouped per object so split slugs never combine.
        self::assertMatchesRegularExpression(
            '/object_id IN \(wp_posts\.ID,'
            . '\s*wp_posts\.post_parent\)/', $where);
        self::assertMatchesRegularExpression(
            '/GROUP BY [a-z_]*\.?object_id/', $where);
    }

    public function testUnarmedQueryUntouched(): void
    {
        $query = new class {
            public function get(string $key): mixed
            {
                return 'post_type' === $key ? 'product' : null;
            }
        };
        $out = StoreApiPriceGuard::guardStorePriceOracleClauses(
            ['where' => ' AND 1=1'], $query);
        self::assertSame(' AND 1=1', $out['where']);
    }
}
