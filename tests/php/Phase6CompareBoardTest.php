<?php
declare(strict_types=1);

// JS-P6-T11/T12 (plan 06/02 §2.2–§2.3, §2.6): canonicalization,
// dedupe, board model on the compare fixture. Targeted suite:
// vendor/bin/phpunit --filter Phase6CompareBoardTest

use JaamStoreCore\Catalog\ComparisonBoard;
use JaamStoreCore\Catalog\SpecCanonicalizer;
use PHPUnit\Framework\TestCase;

foreach (['BrandAliases', 'NormalizeAliases', 'Normalizer',
    'AttributeCapacity', 'AttributeMapper', 'BrandResolver',
    'DtoMetaDecoder', 'DtoPrice', 'DtoBadge', 'DtoBrand', 'DtoImage',
    'DtoProductCard', 'DtoProductSummary', 'DtoProductDetail',
    'DtoProductAdapter', 'SpecCanonicalizer', 'ComparisonBoard'] as $cls) {
    require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Catalog/'
        . $cls . '.php';
}

final class Phase6CompareBoardTest extends TestCase
{
    /** @return array{config:array<string,mixed>,products:list<array<string,mixed>>} */
    private function fixture(): array
    {
        $raw = (string) file_get_contents(
            dirname(__DIR__) . '/fixtures/compare/products.json');
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        return ['config' => $data['config'], 'products' => $data['products']];
    }

    /** @param array<string,mixed> $board @return array<string,array<string,mixed>> spec_key => row */
    private function rowsByKey(array $board): array
    {
        $rows = [];
        foreach ($board['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $rows[$row['spec_key']] = $row + ['group' => $group['title']];
            }
        }
        return $rows;
    }

    public function testUnitAndDigitNormalization(): void
    {
        self::assertTrue(SpecCanonicalizer::valuesEqual('256 گیگابایت', '۲۵۶GB'));
        self::assertTrue(SpecCanonicalizer::valuesEqual('8 GB', '۸ گیگابایت'));
        self::assertTrue(SpecCanonicalizer::valuesEqual('5000 میلی‌آمپر ساعت', '5000 mAh'));
        self::assertTrue(SpecCanonicalizer::valuesEqual('IP68', ' ip68 '));
        self::assertFalse(SpecCanonicalizer::valuesEqual('128 گیگابایت', '256 گیگابایت'));
    }

    public function testSourcePriorityAndOverride(): void
    {
        $canon = new SpecCanonicalizer();
        $entries = [
            ['spec_key' => 'k', 'label' => 'برچسب', 'value' => 'متاباکس',
                'source' => 'metabox', 'group' => '', 'mapped' => false],
            ['spec_key' => 'k', 'label' => 'دیگر', 'value' => 'ووکامرس',
                'source' => 'woo', 'group' => '', 'mapped' => true],
            ['spec_key' => 'empty', 'label' => 'خالی', 'value' => '  ',
                'source' => 'woo', 'group' => '', 'mapped' => true],
        ];
        $out = $canon->canonicalize($entries);
        self::assertSame('ووکامرس', $out['k']['value']);
        self::assertArrayNotHasKey('empty', $out);
        $reversed = $canon->canonicalize($entries,
            ['k' => ['metabox', 'woo']]);
        self::assertSame('متاباکس', $reversed['k']['value']);
    }

    public function testBoardDedupeDiffAndGroups(): void
    {
        $f = $this->fixture();
        $board = (new ComparisonBoard())->build(
            array_slice($f['products'], 0, 2), $f['config']);
        $rows = $this->rowsByKey($board);

        // Same slug, different labels -> one storage row; the Woo
        // value wins over the duplicate metabox spec (§2.2).
        self::assertSame(['256 گیگابایت', '۲۵۶GB'], $rows['attr:storage']['values']);
        self::assertFalse($rows['attr:storage']['diff']);
        self::assertSame('حافظه', $rows['attr:storage']['group']);
        // Synonymous units are not a diff; display keeps originals.
        self::assertFalse($rows['attr:ram']['diff']);
        // Alias merges attribute + metabox labels into one row.
        self::assertSame(['5000 میلی‌آمپر ساعت', '5000 mAh'],
            $rows['battery']['values']);
        self::assertFalse($rows['battery']['diff']);
        // Real difference is flagged; unmapped lands in سایر.
        self::assertTrue($rows['attr:display']['diff']);
        self::assertSame('سایر مشخصات', $rows['custom:ضد-اب']['group'] ?? $rows[array_key_last($rows)]['group']);
        // General group first with brand/price/model/capacity.
        self::assertSame('اطلاعات کلی', $board['groups'][0]['title']);
        self::assertSame('برند الف', $rows['general.brand']['values'][0]);
        // Frequent unmapped report for the admin (§2.2).
        self::assertSame('ضد آب', $board['other_frequent'][0]['label']);
        self::assertSame(2, $board['other_frequent'][0]['count']);
    }

    public function testLowestPriceTieOutOfStockAndInquiry(): void
    {
        $f = $this->fixture();
        $board = (new ComparisonBoard())->build($f['products'], $f['config']);
        $lowest = array_column($board['products'], 'lowest_price');
        // Tie at 10,000,000 both win; cheaper out-of-stock (103)
        // and inquiry (104) never win; inquiry price never leaks.
        self::assertSame([true, true, false, false], $lowest);
        self::assertNull($board['products'][3]['price']['price_toman']);
        self::assertTrue($board['products'][3]['price']['is_inquiry']);
        $rows = $this->rowsByKey($board);
        self::assertSame('استعلامی', $rows['general.price']['values'][3]);
        self::assertStringNotContainsString('777',
            (string) json_encode($board, JSON_UNESCAPED_UNICODE));
        // Missing spec renders — and empty-vs-value is a diff.
        self::assertSame('—', $rows['attr:ram']['values'][2]);
        self::assertTrue($rows['attr:ram']['diff']);
    }

    public function testSingleProductHasNoLowestPrice(): void
    {
        $f = $this->fixture();
        $board = (new ComparisonBoard())->build(
            [$f['products'][0]], $f['config']);
        self::assertFalse($board['products'][0]['lowest_price']);
    }

    public function testTrayShellRendersHiddenWithControls(): void
    {
        require_once __DIR__ . '/wp-stubs.php';
        ob_start();
        get_template_part('template-parts/navigation/compare-tray', null, [
            'compare_url' => '/compare/',
            'rest_base' => 'https://example.test/wp-json/jaamstore/v1',
        ]);
        $html = (string) ob_get_clean();
        self::assertStringContainsString('data-compare-tray', $html);
        self::assertStringContainsString('data-jaam-bar="tray"', $html);
        self::assertStringContainsString('hidden', $html);
        self::assertStringContainsString('مقایسه محصولات', $html);
        self::assertStringContainsString('data-tray-toggle', $html);
    }

    public function testRowCapTrimsOnlyOtherFromEnd(): void
    {
        $specs = [];
        for ($i = 0; $i < 160; $i++) {
            $specs[] = ['group' => '', 'key' => 'مشخصه ' . $i, 'value' => 'v' . $i];
        }
        $product = ['id' => 1, 'title' => 'x', 'type' => 'simple',
            'price' => 1000, 'stock_status' => 'instock',
            'attributes' => [], 'specs_meta' => $specs];
        // decodeSpecs caps at 60 per product; use 3 products.
        $board = (new ComparisonBoard())->build(
            [$product, array_merge($product, ['id' => 2,
                'specs_meta' => array_map(static fn (array $s): array =>
                    ['group' => '', 'key' => $s['key'] . ' ب', 'value' => $s['value']],
                    array_slice($specs, 0, 60))]),
             array_merge($product, ['id' => 3,
                'specs_meta' => array_map(static fn (array $s): array =>
                    ['group' => '', 'key' => $s['key'] . ' ج', 'value' => $s['value']],
                    array_slice($specs, 0, 60))])]);
        $total = 0;
        foreach ($board['groups'] as $group) {
            $total += count($group['rows']);
        }
        self::assertSame(ComparisonBoard::MAX_ROWS, $total);
        self::assertGreaterThan(0, $board['truncated']);
        // General (mapped) rows survive the trim.
        self::assertSame('اطلاعات کلی', $board['groups'][0]['title']);
    }
}
