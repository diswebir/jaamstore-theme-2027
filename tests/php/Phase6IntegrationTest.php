<?php
declare(strict_types=1);

// Phase-6 integration (E): daily can_buy matrix, panel-shaped
// spec_aliases/spec_priority, schema version 7.

use JaamStoreCore\Catalog\ComparisonBoard;
use JaamStoreCore\Catalog\DailyPriceQueryService;
use JaamStoreCore\Migration\Registry;
use JaamStoreCore\Options\OptionsSchema;
use PHPUnit\Framework\TestCase;

foreach (['BrandAliases', 'NormalizeAliases', 'Normalizer',
    'AttributeCapacity', 'AttributeMapper', 'BrandResolver',
    'DtoMetaDecoder', 'DtoPrice', 'DtoBadge', 'DtoBrand', 'DtoImage',
    'DtoProductCard', 'DtoProductSummary', 'DtoProductDetail',
    'DtoProductAdapter', 'SpecCanonicalizer', 'ComparisonBoard',
    'DailyPriceQueryService'] as $cls) {
    require_once __DIR__
        . '/../../wp-content/plugins/jaamstore-core/src/Catalog/'
        . $cls . '.php';
}
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Options/'
    . 'OptionsSchema.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Migration/'
    . 'Registry.php';

final class Phase6IntegrationTest extends TestCase
{
    /** @param array<string,mixed> $over @return array<string,mixed> */
    private function dailyRow(array $over): array
    {
        $product = array_merge([
            'id' => 1, 'title' => 'الف', 'url' => '/p/1/',
            'type' => 'simple', 'inquiry' => false,
            'in_stock' => true, 'purchasable' => true,
            'price' => 1000, 'regular_price' => 1000,
            'variations' => [],
        ], $over);
        return DailyPriceQueryService::buildRows([$product])['rows'][0];
    }

    public function testDailyCanBuyMatrix(): void
    {
        self::assertTrue($this->dailyRow([])['can_buy']);
        // Inquiry: never buyable, price never leaks.
        $inquiry = $this->dailyRow(['inquiry' => true, 'price' => 777]);
        self::assertFalse($inquiry['can_buy']);
        self::assertNull($inquiry['price_toman']);
        // Variable (range/default) and grouped: choose on single.
        $variable = $this->dailyRow([
            'type' => 'variable', 'price' => null,
            'variations' => [[
                'price' => 1000, 'in_stock' => true,
                'purchasable' => true, 'enabled' => true,
                'is_default' => true,
            ]],
        ]);
        self::assertFalse($variable['can_buy']);
        self::assertFalse($this->dailyRow(
            ['type' => 'grouped'])['can_buy']);
        self::assertFalse($this->dailyRow(
            ['in_stock' => false])['can_buy']);
        self::assertFalse($this->dailyRow(
            ['purchasable' => false])['can_buy']);
    }

    public function testPanelSpecFieldsExist(): void
    {
        $fields = OptionsSchema::fields();
        self::assertSame('repeater', $fields['spec_aliases']['type']);
        self::assertSame('shop', $fields['spec_aliases']['tab']);
        self::assertSame('repeater', $fields['spec_priority']['type']);
        self::assertSame([], OptionsSchema::defaults()['spec_aliases']);
        self::assertSame([], OptionsSchema::defaults()['spec_priority']);
    }

    public function testBoardAcceptsPanelShapedAliasesAndPriority(): void
    {
        $data = json_decode((string) file_get_contents(
            dirname(__DIR__) . '/fixtures/compare/products.json'),
            true, 512, JSON_THROW_ON_ERROR);
        $config = $data['config'];
        // Panel repeater shapes: slugs/labels as {slug}/{label}
        // rows, priority as ordered {spec_key, source} rows
        // (metabox beats woo for battery here).
        $config['spec_aliases'] = [[
            'spec_key' => 'battery', 'label' => 'باتری',
            'group' => 'باتری و شارژ',
            'slugs' => [['slug' => 'battery-capacity']],
            'labels' => [['label' => 'ظرفیت باتری'],
                ['label' => 'باتری']],
        ]];
        $config['spec_priority'] = [
            ['spec_key' => 'battery', 'source' => 'metabox'],
            ['spec_key' => 'battery', 'source' => 'woo'],
        ];
        $board = (new ComparisonBoard())->build(
            array_slice($data['products'], 0, 2), $config);
        $battery = null;
        foreach ($board['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                if ('battery' === $row['spec_key']) {
                    $battery = $row;
                }
            }
        }
        self::assertNotNull($battery, 'alias row exists');
        // Product 101 metabox value wins under panel priority.
        self::assertStringContainsString(
            '4000', (string) $battery['values'][0]);
    }

    public function testSchemaVersionSeven(): void
    {
        self::assertSame(7, Registry::version());
    }
}
