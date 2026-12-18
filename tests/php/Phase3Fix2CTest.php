<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 2, builder C (merchant/UX/SEO): T31 missing
 * row visible in search/archive with capped self-heal + seller
 * warning; health panel scheduling-error/dead-letter/stalled in
 * Persian + cleanup report; empty facet groups kept, badges
 * additive (recorded decisions); indexable brand landing with
 * record/threshold (00/03 §5).
 */

use JaamStore\Admin\CatalogHealth;
use JaamStoreCore\Catalog\BrandLanding;
use JaamStoreCore\Catalog\DtoProductAdapter;
use JaamStoreCore\Catalog\IndexBuilder;
use JaamStoreCore\Catalog\MissingRowSelfHeal;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$core = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/';
$theme = __DIR__ . '/../../wp-content/themes/jaamstore/inc/';
foreach (['NormalizeAliases', 'Normalizer', 'SearchScoring',
    'QueryParams', 'QueryIndexReader', 'QueryInMemoryIndex',
    'QueryCollection', 'DtoBrand', 'DtoPrice', 'DtoBadge',
    'DtoImage', 'DtoProductCard', 'DtoProductSummary',
    'DtoProductDetail', 'DtoMetaDecoder', 'AttributeCapacity',
    'AttributeMapper', 'BrandAliases', 'BrandResolver',
    'DtoProductAdapter', 'IndexSchema', 'IndexHash',
    'IndexTokenizer', 'IndexBuilder', 'MissingRowSelfHeal',
    'BrandLanding'] as $class) {
    require_once $core . 'Catalog/' . $class . '.php';
}
require_once $core . 'Migration/CatalogCanonicalUrl.php';
require_once $theme . 'Admin/CoreOptions.php';
require_once $theme . 'Admin/CatalogHealth.php';

final class Phase3Fix2CTest extends TestCase
{
    /** Live product source shape (IndexSource docblock). */
    private static function product(int $id, array $opts = []): array
    {
        return $opts + [
            'id' => $id, 'slug' => 'p' . $id, 'url' => '/product/p' . $id . '/',
            'title' => 'گوشی موبایل آیفون ۱۷ پرو', 'short_name' => '',
            'type' => 'simple', 'status' => 'publish',
            'visibility' => 'visible', 'sku' => 'IP17P-256',
            'price' => 90000000, 'regular_price' => 100000000,
            'stock_status' => 'instock', 'inquiry' => false,
            'image' => null, 'gallery' => [], 'rating_avg' => null,
            'rating_count' => 0, 'total_sales' => 0,
            'date_created_gmt' => '2026-01-01 00:00:00',
            'date_modified_gmt' => '2026-01-02 00:00:00',
            'categories' => [['id' => 10, 'slug' => 'mobile',
                'name' => 'گوشی موبایل', 'ancestors' => []]],
            'attributes' => [], 'brand_terms' => [],
            'manual_brand' => null, 'colors_meta' => null,
            'specs_meta' => null, 'warranty' => '',
            'included_items' => [], 'key_features' => [],
            'variations' => [],
        ];
    }

    /** @return array<string,mixed> normalized catalog query */
    private static function query(array $params = []): array
    {
        $parsed = (new QueryParams([], ['mobile' => 10]))
            ->parseRest(['context' => 'catalog'] + $params);
        self::assertTrue($parsed['ok'], json_encode($parsed['fields']));
        return $parsed['query'];
    }

    private static function heal(
        array $candidateIds,
        array $products,
        array &$scheduled,
        array &$warnings,
        ?int &$capSeen = null
    ): MissingRowSelfHeal {
        return new MissingRowSelfHeal(
            static function (int $cap) use ($candidateIds, &$capSeen): array {
                $capSeen = $cap;
                return array_slice($candidateIds, 0, $cap);
            },
            static fn (array $ids): array => array_intersect_key(
                $products, array_flip($ids)),
            new IndexBuilder(new DtoProductAdapter(),
                Normalizer::tokens(...)),
            static fn (): array => [],
            static function (int $id) use (&$scheduled): bool {
                $scheduled[] = $id;
                return true;
            },
            static function (array $rows) use (&$warnings): void {
                $warnings = $rows;
            },
            static fn (): int => 1766000000
        );
    }

    // ---------------------------------------------------------------
    // T31: missing row in search/archive
    // ---------------------------------------------------------------

    public function testMissingRowVisibleInArchiveAndScheduled(): void
    {
        $scheduled = $warnings = [];
        $cap = null;
        $heal = self::heal([99], [99 => self::product(99)],
            $scheduled, $warnings, $cap);
        $result = $heal->merge(
            ['ids' => [1, 2], 'total' => 2, 'page' => 1,
             'per_page' => 24, 'total_pages' => 1, 'facets' => []],
            self::query(), 'catalog');
        self::assertSame([99, 1, 2], $result['ids']);
        self::assertSame(3, $result['total']);
        self::assertSame([99], $scheduled);
        self::assertSame(MissingRowSelfHeal::MAX_CANDIDATES, $cap);
        // Seller warning recorded with title + brand for health.
        self::assertSame(99, $warnings[0]['product_id']);
        self::assertSame('apple', $warnings[0]['brand_key']);
    }

    public function testMissingRowVisibleInSearchOnlyWhenMatching(): void
    {
        $scheduled = $warnings = [];
        $heal = self::heal([99, 100], [
            99 => self::product(99),
            100 => self::product(100, [
                'title' => 'لپ‌تاپ مک بوک ایر', 'sku' => 'MBA-1']),
        ], $scheduled, $warnings);
        $query = self::query(['q' => 'ایفون ۱۷']);
        $result = $heal->merge(
            ['ids' => [], 'total' => 0], $query, 'search');
        self::assertSame([99], $result['ids']);
        self::assertSame(1, $result['total']);
        self::assertSame([99], $scheduled);
    }

    public function testMissingRowRespectsFiltersVisibilityAndCap(): void
    {
        $scheduled = $warnings = [];
        // Hidden + wrong brand + inquiry price range: none match.
        $heal = self::heal([91, 92, 93], [
            91 => self::product(91, ['visibility' => 'hidden']),
            92 => self::product(92, [
                'title' => 'گوشی گلکسی سامسونگ', 'sku' => 'S26']),
            93 => self::product(93, ['inquiry' => true, 'price' => null]),
        ], $scheduled, $warnings);
        $result = $heal->merge(
            ['ids' => [], 'total' => 0, 'page' => 1, 'per_page' => 24],
            self::query(['brand' => 'apple', 'min_price' => '1000']),
            'catalog');
        self::assertSame([], $result['ids']);
        self::assertSame([], $scheduled);
        // Candidate scan is capped even if the seam returns more.
        $many = range(1, MissingRowSelfHeal::MAX_CANDIDATES + 50);
        $products = [];
        foreach ($many as $id) {
            $products[$id] = self::product($id);
        }
        $heal2 = self::heal($many, $products, $scheduled, $warnings);
        $merged = $heal2->merge(
            ['ids' => [], 'total' => 0, 'page' => 1, 'per_page' => 24],
            self::query(), 'catalog');
        self::assertSame(MissingRowSelfHeal::MAX_CANDIDATES,
            $merged['total']);
        self::assertCount(24, $merged['ids']);
    }

    // ---------------------------------------------------------------
    // Facet groups + chips + badges (recorded decisions)
    // ---------------------------------------------------------------

    public function testEmptyFacetGroupsAreKeptNotDropped(): void
    {
        $index = new QueryInMemoryIndex([[
            'product_id' => 1, 'brand_key' => 'apple',
            'price_min' => 1000, 'can_order' => 1, 'has_image' => 1,
            'total_sales' => 0, 'date_created_gmt' => '2026-01-01 00:00:00',
            'visibility' => 'visible', 'sku_norm' => null,
            'title_norm' => 'iphone',
            'tokens' => ['title' => ['iphone']],
            'facets' => [['key' => 'brand', 'value' => 'apple',
                'label' => 'اپل', 'numeric' => null]],
        ]]);
        $result = (new QueryCollection($index))->catalog(self::query());
        $keys = array_column($result['facets'], 'key');
        self::assertSame(
            ['brand', 'category', 'storage', 'ram', 'color', 'inquiry'],
            $keys);
        foreach ($result['facets'] as $group) {
            if ('brand' !== $group['key']) {
                self::assertSame([], $group['options'],
                    $group['key'] . ' stays as disabled-empty group');
            }
        }
    }

    public function testChipsTrimmedCappedAndCategorySlugOnly(): void
    {
        $index = new QueryInMemoryIndex([]);
        $collection = new QueryCollection($index);
        $long = str_repeat('ایفون ', 30);
        // Page-URL s can exceed the REST q cap; build the
        // normalized query directly for the chip contract.
        $query = self::query();
        $query['q'] = '  ' . $long;
        $query['tokens'] = Normalizer::queryTokens($long);
        $result = $collection->catalog($query);
        $chip = $result['chips'][0];
        self::assertSame('q', $chip['facet_key']);
        self::assertSame(trim($long), $chip['value']);
        self::assertLessThanOrEqual(80, mb_strlen($chip['label']));
        // Category without slug: no unremovable numeric chip.
        $query = self::query(['category' => 'mobile']);
        $query['filters']['category_slug'] = '';
        $result2 = $collection->catalog($query);
        self::assertSame([], array_filter($result2['chips'],
            static fn (array $c): bool => 'category' === $c['facet_key']));
    }

    public function testBadgesAreAdditive(): void
    {
        $adapter = new DtoProductAdapter();
        $keys = static fn (array $p): array => array_map(
            static fn ($b): string => $b->key,
            $adapter->card($p)->badges);
        // Inquiry + out of stock: both, fixed order.
        self::assertSame(['inquiry', 'out_of_stock'], $keys(
            self::product(1, ['inquiry' => true, 'price' => null,
                'stock_status' => 'outofstock'])));
        // Out-of-stock sale: both.
        self::assertSame(['out_of_stock', 'sale'], $keys(
            self::product(2, ['stock_status' => 'outofstock'])));
        self::assertSame(['sale'], $keys(self::product(3)));
    }

    // ---------------------------------------------------------------
    // Health panel: schedule error / dead letter / stalled
    // ---------------------------------------------------------------

    private static function snapshot(array $overrides = []): array
    {
        return CatalogHealth::snapshot(
            $overrides['backfill'] ?? ['done' => 10, 'total' => 100,
                'finished' => false, 'started_at' => 1766000000,
                'lock_token' => 't', 'lock_expires' => 1766003600],
            $overrides['report'] ?? [],
            $overrides['warnings'] ?? [],
            $overrides['unknownRows'] ?? [],
            $overrides['unknownTotal'] ?? 0,
            [],
            $overrides['queue'] ?? [],
            $overrides['brandOverflow'] ?? [],
            $overrides['cleanup'] ?? [],
            $overrides['missing'] ?? [],
            1766001000
        );
    }

    public function testHealthScheduleErrorIsExplicitAndNotRunning(): void
    {
        $snap = self::snapshot(['backfill' => [
            'done' => 10, 'total' => 100, 'finished' => false,
            'started_at' => 1766000000, 'lock_token' => '',
            'lock_expires' => 0,
            'schedule_error' => 'backfill_continuation_schedule_failed',
            'schedule_failed_at' => 1766000500,
            'last_chunk_errors' => 2,
        ]]);
        self::assertTrue($snap['backfill']['stalled']);
        self::assertFalse($snap['backfill']['running']);
        $text = CatalogHealth::progressText($snap['backfill']);
        self::assertStringContainsString('متوقف شده است', $text);
        self::assertStringNotContainsString('ادامه دارد', $text);
        $html = CatalogHealth::html($snap);
        self::assertStringContainsString('زمان‌بندی بازسازی ایندکس انجام نشد', $html);
        self::assertStringContainsString('بازسازی ایندکس جستجو', $html);
        self::assertStringContainsString('با خطا روبه‌رو شد', $html);
        self::assertStringContainsString('data-jaam-health-running="0"', $html);
    }

    public function testHealthExpiredLockIsStalledLiveLockIsRunning(): void
    {
        $stalled = self::snapshot(['backfill' => [
            'done' => 10, 'total' => 100, 'finished' => false,
            'started_at' => 1766000000, 'lock_token' => 'dead',
            'lock_expires' => 1766000500, // before injected now
        ]]);
        self::assertTrue($stalled['backfill']['stalled']);
        self::assertFalse($stalled['backfill']['running']);
        $running = self::snapshot();
        self::assertFalse($running['backfill']['stalled']);
        self::assertTrue($running['backfill']['running']);
    }

    public function testHealthDeadLetterPendingOverflowMissingCleanup(): void
    {
        $snap = self::snapshot([
            'queue' => [
                'entries' => [5 => [], 6 => []],
                'overflow' => ['count' => 3, 'last_at' => 1, 'sample' => []],
                'dead' => [7 => ['attempts' => 5,
                    'last_error' => 'x', 'failed_at' => 1766000000]],
            ],
            'brandOverflow' => ['count' => 4, 'last_at' => 1],
            'missing' => ['rows' => [['product_id' => 99,
                'title' => 'آیفون بی‌ردیف', 'brand_key' => 'apple',
                'seen_at' => 1]], 'total' => 1],
            'cleanup' => ['ledger_expired' => 2, 'transient_rows' => 4,
                'lock_rows' => 1, 'degrade_rate_rows' => 0,
                'rate_limits_expired' => 3, 'ledger_entries' => 12,
                'ledger_bytes' => 2048, 'generation_scopes' => 5,
                'ran_at' => 1766000000],
        ]);
        $html = CatalogHealth::html($snap);
        self::assertStringContainsString('در صف ایندکس منتظر است', $html);
        self::assertStringContainsString('پس از چند تلاش انجام نشد', $html);
        self::assertStringContainsString('post=7', $html);
        self::assertStringContainsString('صف ایندکس پر شده بود', $html);
        self::assertStringContainsString('هنوز ردیف ایندکس ندارند', $html);
        self::assertStringContainsString('آیفون بی‌ردیف', $html);
        self::assertStringContainsString('هشدار برند', $html);
        self::assertStringContainsString('آخرین پاک‌سازی روزانه کش', $html);
        self::assertStringContainsString('data-jaam-health-cleanup', $html);
        // No aria-live repeat announcements on the progress line.
        self::assertStringNotContainsString(
            'data-jaam-health-progress role="status"', $html);
    }

    public function testHealthBrandRemainderUsesTotalNotUnknownOnly(): void
    {
        $warnings = [];
        for ($i = 1; $i <= 60; $i++) {
            $warnings[] = ['product_id' => $i, 'codes' => ['ambiguous'],
                'title' => 'محصول ' . $i];
        }
        $snap = self::snapshot(['warnings' => $warnings,
            'unknownTotal' => 0]);
        self::assertSame(60, $snap['brand_total']);
        self::assertCount(CatalogHealth::MAX_LISTED,
            $snap['brand_issues']);
        self::assertStringContainsString('محصول دیگر هم مشکل برند دارد',
            CatalogHealth::html($snap));
    }

    // ---------------------------------------------------------------
    // Brand landing (00/03 §5)
    // ---------------------------------------------------------------

    private static function landingInput(array $overrides = []): array
    {
        return $overrides + [
            'brand_keys' => ['apple'],
            'known_counts' => ['apple' => 10],
            'purchasable_indexed' => 6,
            'record' => ['kind' => 'brand', 'landing_key' => 'apple',
                'title' => 'محصولات اپل',
                'body_html' => '<p>معرفی برند اپل</p>',
                'is_active' => 1, 'updated_at' => '2026-12-01 10:00:00'],
            'base_is_shop' => true, 'other_filters' => false,
            'page' => 1, 'canonical_params' => ['brand' => 'apple'],
        ];
    }

    public function testBrandLandingEligibleIsIndexable(): void
    {
        $d = BrandLanding::decide(self::landingInput());
        self::assertSame(200, $d['status']);
        self::assertTrue($d['index']);
        self::assertSame('eligible', $d['reason']);
        self::assertSame('محصولات اپل', $d['h1']);
        self::assertTrue($d['sitemap']);
        self::assertSame(['brand' => 'apple'], $d['canonical_params']);
        // Pagination stays indexable, sitemap page 1 only.
        $p2 = BrandLanding::decide(self::landingInput(['page' => 2]));
        self::assertTrue($p2['index']);
        self::assertFalse($p2['sitemap']);
    }

    public function testBrandLandingThresholdRecordAndContent(): void
    {
        foreach ([
            [['purchasable_indexed' => 3], 'below_threshold'],
            [['record' => null], 'no_record'],
            [['record' => ['kind' => 'brand', 'landing_key' => 'apple',
                'title' => 'اپل', 'body_html' => '<p>x</p>',
                'is_active' => 0]], 'inactive_record'],
            [['record' => ['kind' => 'brand', 'landing_key' => 'apple',
                'title' => 'اپل', 'body_html' => '<p> </p>',
                'is_active' => 1]], 'missing_content'],
        ] as [$overrides, $reason]) {
            $d = BrandLanding::decide(self::landingInput($overrides));
            self::assertSame(200, $d['status'], $reason);
            self::assertFalse($d['index'], $reason);
            self::assertSame($reason, $d['reason']);
            self::assertFalse($d['sitemap'], $reason);
            self::assertNull($d['h1'], $reason);
        }
        // Exactly at threshold qualifies.
        self::assertTrue(BrandLanding::decide(self::landingInput(
            ['purchasable_indexed' => BrandLanding::MIN_PURCHASABLE]
        ))['index']);
    }

    public function testBrandLandingUnknown404AndFiltersNoindex(): void
    {
        $unknown = BrandLanding::decide(self::landingInput(
            ['known_counts' => ['apple' => 0]]));
        self::assertSame(404, $unknown['status']);
        self::assertSame('unknown_brand', $unknown['reason']);
        // One unknown key in a multi-brand URL 404s the whole URL.
        $multi = BrandLanding::decide(self::landingInput([
            'brand_keys' => ['apple', 'nope'],
            'known_counts' => ['apple' => 5, 'nope' => 0],
        ]));
        self::assertSame(404, $multi['status']);
        // Multi-brand known / brand in category / brand+filter:
        // filters, noindex with a stated reason (not unjustified).
        foreach ([
            ['brand_keys' => ['apple', 'samsung'],
             'known_counts' => ['apple' => 5, 'samsung' => 5]],
            ['base_is_shop' => false],
            ['other_filters' => true],
        ] as $overrides) {
            $d = BrandLanding::decide(self::landingInput($overrides));
            self::assertSame(200, $d['status']);
            self::assertFalse($d['index']);
            self::assertStringContainsString('filter', $d['reason']);
        }
    }
}
