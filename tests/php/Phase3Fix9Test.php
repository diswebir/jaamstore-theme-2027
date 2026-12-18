<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 9 (audit round 9 security 8.8, no):
 * `_fields=id,prices` strips type/grouped_products, so the
 * grouped node reaching the guard had no child list and the
 * `_children` meta fallback was gated on type=grouped —
 * inquiry child's aggregate price leaked. Fallback must run
 * for every id-bearing product/cart_item node with an empty
 * child list, no type gate.
 */

use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Security'
    . '/StoreApiPriceGuard.php';

final class Phase3Fix9Test extends TestCase
{
    private const PRICE = '765432100';

    protected function setUp(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $GLOBALS['jaam_test_post_meta'] = [
            10 => ['_children' => [11]],
        ];
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $GLOBALS['jaam_test_post_meta'] = [];
    }

    /** _fields=id,prices shape: no type, no grouped_*. */
    private function fieldsNode(): array
    {
        return [
            'id' => 10,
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

    private function resolver(bool $childInquiry, ?array &$asked = null): callable
    {
        return static function (array $ids) use ($childInquiry, &$asked) {
            $asked = $ids;
            return [
                10 => ['public' => true, 'inquiry' => false],
                11 => ['public' => true, 'inquiry' => $childInquiry],
                12 => ['public' => true, 'inquiry' => false],
            ];
        };
    }

    public function testFieldsListGroupedInquiryChildNeutralised(): void
    {
        $asked = [];
        $out = StoreApiPriceGuard::scrubStoreData(
            [$this->fieldsNode()], $this->resolver(true, $asked));
        self::assertContains(11, $asked,
            '_children meta child collected without type/list');
        $node = $out['data'][0];
        self::assertNull($node['prices']['price']);
        self::assertNull($node['prices']['price_range']['min_amount']);
        self::assertNull($node['prices']['price_range']['max_amount']);
        self::assertStringNotContainsString(
            self::PRICE, (string) json_encode($node));

        // Control: normal child, aggregate price stands.
        $ok = StoreApiPriceGuard::scrubStoreData(
            [$this->fieldsNode()], $this->resolver(false));
        self::assertSame(self::PRICE, $ok['data'][0]['prices']['price']);
    }

    public function testFieldsSingleGroupedInquiryChildNeutralised(): void
    {
        $out = StoreApiPriceGuard::scrubStoreData(
            $this->fieldsNode(), $this->resolver(true));
        self::assertNull($out['data']['prices']['price']);
        self::assertStringNotContainsString(
            self::PRICE, (string) json_encode($out['data']));
    }

    public function testCartGroupedInquiryChildDropped(): void
    {
        // Cart item _fields shape: key/quantity/prices, no type.
        $cart = [
            'items' => [[
                'key' => 'abc', 'id' => 10, 'quantity' => 1,
                'prices' => ['price' => self::PRICE],
                'totals' => ['line_total' => self::PRICE],
            ]],
            'items_count' => 1,
            'totals' => ['total_price' => self::PRICE],
        ];
        $asked = [];
        $out = StoreApiPriceGuard::scrubStoreData(
            $cart, $this->resolver(true, $asked));
        self::assertContains(11, $asked,
            'cart grouped child collected from _children meta');
        self::assertSame([], $out['data']['items']);
        self::assertStringNotContainsString(
            self::PRICE, (string) json_encode($out['data']));
    }

    public function testSimpleNodeWithoutChildrenUnaffected(): void
    {
        $node = ['id' => 12, 'prices' => ['price' => '12345000']];
        $out = StoreApiPriceGuard::scrubStoreData(
            [$node], $this->resolver(true));
        self::assertSame('12345000', $out['data'][0]['prices']['price']);
    }
}
