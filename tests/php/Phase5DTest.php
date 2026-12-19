<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\DailyPriceQueryService;
use JaamStoreCore\Catalog\ReviewGuard;
use JaamStoreCore\Catalog\VariationStateService;
use JaamStoreCore\Pricing\PriceFreshness;
use PHPUnit\Framework\TestCase;

/** Phase 5 builder D: single product + daily price (plan 05/04). */
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Catalog/VariationStateService.php',
    '/wp-content/plugins/jaamstore-core/src/Catalog/DailyPriceQueryService.php',
    '/wp-content/plugins/jaamstore-core/src/Catalog/ReviewGuard.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PriceFreshness.php',
] as $file) {
    require_once dirname(__DIR__, 2) . $file;
}

final class Phase5DTest extends TestCase
{
    private static function service(bool $inquiry = false): VariationStateService
    {
        return new VariationStateService(
            [
                ['key' => 'pa_color', 'label' => 'رنگ', 'options' => [
                    ['value' => 'black', 'label' => 'مشکی'],
                    ['value' => 'white', 'label' => 'سفید'],
                    ['value' => 'red', 'label' => 'قرمز'],
                ]],
                ['key' => 'pa_storage', 'label' => 'حافظه', 'options' => [
                    ['value' => '128', 'label' => '۱۲۸'],
                    ['value' => '256', 'label' => '۲۵۶'],
                ]],
            ],
            [
                ['id' => 11, 'attributes' => ['pa_color' => 'black', 'pa_storage' => '128'],
                    'price' => 1000, 'regular_price' => 1200, 'in_stock' => true,
                    'purchasable' => true, 'enabled' => true, 'sku' => 'A-128'],
                ['id' => 12, 'attributes' => ['pa_color' => 'black', 'pa_storage' => '256'],
                    'price' => 2000, 'regular_price' => 2000, 'in_stock' => false,
                    'purchasable' => true, 'enabled' => true, 'sku' => 'A-256'],
                ['id' => 13, 'attributes' => ['pa_color' => 'white', 'pa_storage' => '128'],
                    'price' => null, 'regular_price' => null, 'in_stock' => true,
                    'purchasable' => false, 'enabled' => true, 'sku' => 'B-128'],
                ['id' => 14, 'attributes' => ['pa_color' => 'white', 'pa_storage' => '256'],
                    'price' => 3000, 'regular_price' => 3000, 'in_stock' => true,
                    'purchasable' => true, 'enabled' => false, 'sku' => 'B-256'],
            ],
            $inquiry
        );
    }

    public function testFiveStates(): void
    {
        $s = self::service();
        $none = $s->state([]);
        self::assertSame('none', $none['status']);
        self::assertSame([1000, 1000], [$none['price_min'], $none['price_max']],
            'range prefers in-stock priced pool');
        self::assertFalse($none['can_buy']);
        self::assertSame('pa_color', $none['first_incomplete']);

        $partial = $s->state(['pa_color' => 'black']);
        self::assertSame('partial', $partial['status']);
        self::assertFalse($partial['can_buy']);

        $matched = $s->state(['pa_color' => 'black', 'pa_storage' => '128']);
        self::assertSame('matched', $matched['status']);
        self::assertSame(11, $matched['variation_id']);
        self::assertSame(1000, $matched['price_toman']);
        self::assertTrue($matched['can_buy']);
        self::assertSame('A-128', $matched['sku']);

        $out = $s->state(['pa_color' => 'black', 'pa_storage' => '256']);
        self::assertSame('unavailable', $out['status']);
        self::assertSame('out_of_stock', $out['reason']);
        self::assertFalse($out['can_buy']);

        $noPrice = $s->state(['pa_color' => 'white', 'pa_storage' => '128']);
        self::assertSame('unavailable', $noPrice['status']);
        self::assertSame('no_price', $noPrice['reason']);

        $disabled = $s->state(['pa_color' => 'white', 'pa_storage' => '256']);
        self::assertSame('unavailable', $disabled['status']);
        self::assertSame('disabled', $disabled['reason']);

        $invalid = $s->state(['pa_color' => 'red', 'pa_storage' => '128']);
        self::assertSame('invalid', $invalid['status']);
        self::assertFalse($invalid['can_buy']);
    }

    public function testOptionStates(): void
    {
        $states = self::service()->optionStates(['pa_color' => 'black']);
        self::assertSame('selected', $states['pa_color']['black']);
        self::assertSame('unavailable', $states['pa_color']['white'],
            'white has no buyable combination');
        self::assertSame('incompatible', $states['pa_color']['red']);
        self::assertSame('available', $states['pa_storage']['128']);
        self::assertSame('unavailable', $states['pa_storage']['256']);
    }

    public function testInitialSelectionRules(): void
    {
        $s = self::service();
        // Default only when matched.
        $ok = $s->initialSelection([], ['pa_color' => 'black', 'pa_storage' => '128']);
        self::assertSame('default', $ok['source']);
        $out = $s->initialSelection([], ['pa_color' => 'black', 'pa_storage' => '256']);
        self::assertSame([], $out['selection'], 'out-of-stock default is not guessed');
        // Valid URL wins over default; invalid URL is cleared+flagged.
        $url = $s->initialSelection(['pa_color' => 'white'],
            ['pa_color' => 'black', 'pa_storage' => '128']);
        self::assertSame(['pa_color' => 'white'], $url['selection']);
        $bad = $s->initialSelection(['pa_color' => 'red', 'pa_storage' => '128'], []);
        self::assertSame([], $bad['selection']);
        self::assertTrue($bad['invalid_url']);
        $junk = $s->initialSelection(['pa_color' => 'purple', 'evil' => 'x'], []);
        self::assertSame([], $junk['selection']);
        self::assertTrue($junk['invalid_url']);
    }

    public function testInquiryWall(): void
    {
        $s = self::service(true);
        $state = $s->state(['pa_color' => 'black', 'pa_storage' => '128']);
        self::assertSame('inquiry', $state['status']);
        self::assertNull($state['price_toman']);
        self::assertFalse($state['can_buy']);
        $payload = $s->payload();
        foreach ($payload['variations'] as $v) {
            self::assertNull($v['price_toman'], 'stored price must not leak');
            self::assertFalse($v['purchasable']);
        }
        self::assertSame([], $s->offers('https://shop.test/p/')['offers']);
        self::assertSame(0, $s->offers('https://shop.test/p/')['offer_count']);
    }

    public function testPayloadCap(): void
    {
        $variations = [];
        for ($i = 1; $i <= 201; $i++) {
            $variations[] = ['id' => $i, 'attributes' => ['pa_color' => 'black'],
                'price' => 1000 + $i, 'in_stock' => true,
                'purchasable' => true, 'enabled' => true];
        }
        $s = new VariationStateService(
            [['key' => 'pa_color', 'label' => 'رنگ',
                'options' => [['value' => 'black', 'label' => 'مشکی']]]],
            $variations);
        $payload = $s->payload();
        self::assertTrue($payload['truncated']);
        self::assertSame([], $payload['variations']);
        self::assertSame('matched', $s->state(['pa_color' => 'black'])['status'],
            'server still resolves over-cap products');
    }

    public function testOffersSampleBoundsAndCount(): void
    {
        $variations = [];
        // 150 priced-unavailable cheap + 50 purchasable expensive.
        for ($i = 1; $i <= 150; $i++) {
            $variations[] = ['id' => $i, 'attributes' => [],
                'price' => 100 + $i, 'in_stock' => false,
                'purchasable' => true, 'enabled' => true];
        }
        for ($i = 151; $i <= 200; $i++) {
            $variations[] = ['id' => $i, 'attributes' => [],
                'price' => 10000 + $i, 'in_stock' => true,
                'purchasable' => true, 'enabled' => true];
        }
        $s = new VariationStateService([], $variations);
        $offers = $s->offers('https://shop.test/p/');
        self::assertSame(200, $offers['offer_count'], 'real count, not sample length');
        self::assertCount(50, $offers['offers']);
        $prices = array_column($offers['offers'], 'price_toman');
        self::assertContains(10151, $prices, 'cheapest purchasable bound in sample');
        self::assertContains(10200, $prices, 'most expensive purchasable bound in sample');
        self::assertSame(10151, $offers['low_price']);
        self::assertSame(10200, $offers['high_price']);
        self::assertSame('InStock', $offers['availability']);
        $sorted = $prices;
        sort($sorted);
        self::assertSame($sorted, $prices, 'sample price-ascending');
        foreach ($offers['offers'] as $offer) {
            self::assertSame('https://shop.test/p/', $offer['url']);
        }
    }

    public function testOffersNoPurchasableBounds(): void
    {
        $variations = [];
        for ($i = 1; $i <= 60; $i++) {
            $variations[] = ['id' => $i, 'attributes' => [],
                'price' => 500 + $i, 'in_stock' => false,
                'purchasable' => true, 'enabled' => true];
        }
        $offers = (new VariationStateService([], $variations))
            ->offers('https://shop.test/p/');
        self::assertSame(60, $offers['offer_count']);
        self::assertCount(50, $offers['offers']);
        self::assertSame(501, $offers['low_price']);
        self::assertSame(560, $offers['high_price']);
        self::assertSame('OutOfStock', $offers['availability']);
        $prices = array_column($offers['offers'], 'price_toman');
        self::assertContains(501, $prices);
        self::assertContains(560, $prices);
    }

    public function testGroupedOffersChildUrlsAndInquiryExcluded(): void
    {
        $offers = VariationStateService::offersForChildren([
            ['id' => 1, 'price' => 1000, 'in_stock' => true,
                'purchasable' => true, 'url' => 'https://shop.test/a/'],
            ['id' => 2, 'price' => 500, 'in_stock' => true,
                'purchasable' => true, 'url' => 'https://shop.test/b/',
                'inquiry' => true],
            ['id' => 3, 'price' => null, 'in_stock' => true,
                'purchasable' => false, 'url' => 'https://shop.test/c/'],
        ]);
        self::assertSame(1, $offers['offer_count']);
        self::assertSame('https://shop.test/a/', $offers['offers'][0]['url']);
    }

    public function testDailyRows(): void
    {
        $built = DailyPriceQueryService::buildRows([
            ['id' => 1, 'title' => 'آیفون', 'url' => '/a/', 'brand' => 'اپل',
                'storage' => '۲۵۶', 'ram' => '۸', 'type' => 'simple',
                'inquiry' => true, 'in_stock' => true, 'price' => 999999,
                'updated_at' => 1000],
            ['id' => 2, 'title' => 'گلکسی', 'url' => '/b/', 'brand' => 'سامسونگ',
                'type' => 'variable', 'inquiry' => false, 'in_stock' => true,
                'variations' => [
                    ['price' => 2000, 'in_stock' => true, 'purchasable' => true,
                        'enabled' => true, 'is_default' => false],
                    ['price' => 3000, 'in_stock' => true, 'purchasable' => true,
                        'enabled' => true, 'is_default' => true],
                ], 'updated_at' => 2000],
            ['id' => 3, 'title' => 'ردمی', 'url' => '/c/', 'brand' => 'شیائومی',
                'type' => 'variable', 'inquiry' => false, 'in_stock' => false,
                'variations' => [
                    ['price' => 1000, 'in_stock' => false, 'purchasable' => true,
                        'enabled' => true, 'is_default' => true],
                    ['price' => 1500, 'in_stock' => false, 'purchasable' => true,
                        'enabled' => true, 'is_default' => false],
                ]],
            ['id' => 4, 'title' => 'ساده', 'url' => '/d/', 'brand' => '',
                'type' => 'simple', 'inquiry' => false, 'in_stock' => false,
                'price' => 700, 'regular_price' => 900],
        ]);
        [$inquiry, $default, $range, $simple] = $built['rows'];
        self::assertSame('inquiry', $inquiry['price_state']);
        self::assertNull($inquiry['price_toman'], 'inquiry price never leaks');
        self::assertSame('default_variation', $default['price_state']);
        self::assertSame(3000, $default['price_toman']);
        self::assertSame('range', $range['price_state'],
            'invalid default falls back to labelled range');
        self::assertSame([1000, 1500], [$range['price_min'], $range['price_max']]);
        self::assertFalse($range['in_stock']);
        self::assertSame('priced', $simple['price_state']);
        self::assertSame(900, $simple['regular_price_toman']);
        self::assertFalse($simple['in_stock'], 'out-of-stock stays, labelled');
        self::assertSame(2000, $built['updated_at'], 'max stamp over domain');
        self::assertContains('اپل', $built['brands']);
    }

    public function testFreshnessStaleAndJalali(): void
    {
        $now = 1_800_000_000;
        self::assertFalse(PriceFreshness::isStale(null, $now, 24),
            'never recorded = empty state, not stale');
        self::assertFalse(PriceFreshness::isStale($now - 3600, $now, 24));
        self::assertTrue(PriceFreshness::isStale($now - 25 * 3600, $now, 24));
        self::assertSame(24, PriceFreshness::thresholdHours([]));
        self::assertSame(48, PriceFreshness::thresholdHours(
            ['daily_price_stale_hours' => 48]));
        self::assertSame([1403, 1, 1], PriceFreshness::gregorianToJalali(2024, 3, 20));
        self::assertSame([1405, 9, 28], PriceFreshness::gregorianToJalali(2026, 12, 19));
        self::assertSame('۲۸ آذر ۱۴۰۵، ساعت ۰۴:۰۹', PriceFreshness::formatJalali(
            strtotime('2026-12-19T04:09:00+03:30'), 'Asia/Tehran'));
        self::assertSame('1000|800|800||',
            PriceFreshness::tuple('1000', 800, '800.0', null, ''));
        self::assertContains('woocommerce_rest_insert_product_object',
            PriceFreshness::NAMED_HOOKS);
        self::assertContains('woocommerce_save_product_variation',
            PriceFreshness::NAMED_HOOKS);
    }

    public function testReviewGuardContract(): void
    {
        self::assertSame('jaam_review_42', ReviewGuard::nonceAction(42));
        self::assertStringContainsString('حفظ شد', ReviewGuard::errorMessage('nonce'));
        self::assertSame('', ReviewGuard::draftText(42));
    }

    public function testTemplatesExistAndInquiryHasNoBuyForm(): void
    {
        $root = dirname(__DIR__, 2);
        foreach ([
            'wp-content/themes/jaamstore/woocommerce/single-product.php',
            'wp-content/themes/jaamstore/page-templates/template-daily-price.php',
            'wp-content/themes/jaamstore/template-parts/product/gallery.php',
            'wp-content/themes/jaamstore/template-parts/product/buy-box.php',
            'wp-content/themes/jaamstore/template-parts/product/related.php',
            'wp-content/themes/jaamstore/template-parts/product/specs.php',
            'wp-content/themes/jaamstore/template-parts/product/reviews.php',
            'wp-content/themes/jaamstore/template-parts/product/sticky-buy.php',
            'wp-content/themes/jaamstore/assets/js/variation-picker.js',
            'wp-content/themes/jaamstore/assets/js/sticky-buy.js',
            'wp-content/themes/jaamstore/assets/js/daily-price.js',
        ] as $path) {
            self::assertFileExists($root . '/' . $path, $path);
        }
        $buyBox = file_get_contents(
            $root . '/wp-content/themes/jaamstore/template-parts/product/buy-box.php');
        self::assertStringContainsString("'inquiry' === \$jaam_status", $buyBox);
        self::assertStringContainsString('استعلام از فروشگاه', $buyBox);
        $daily = file_get_contents(
            $root . '/wp-content/themes/jaamstore/page-templates/template-daily-price.php');
        self::assertStringContainsString('Template Name:', $daily);
        self::assertStringContainsString('jaam_edit_prices', $daily);
        self::assertStringNotContainsString('$_GET', $daily,
            'daily price ignores incoming filter parameters');
    }
}
