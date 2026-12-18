<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\CacheCatalog;
use JaamStoreCore\Catalog\CacheDegraded;
use JaamStoreCore\Catalog\CacheInMemoryGenerations;
use JaamStoreCore\Catalog\CacheInMemoryStore;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\RateLimit;
use JaamStoreCore\Catalog\RateLimitInMemoryStore;
use JaamStoreCore\Catalog\RestCatalogEndpoint;
use JaamStoreCore\Catalog\RestDtoProvider;
use PHPUnit\Framework\TestCase;

/**
 * Phase 3 builder B: Persian/Latin normalizer, search/query engine
 * over the typed index contract, catalog REST, scoped-generation
 * cache and rate limits (plan 03/02 + governing 00/04 §4/§5.0/§5.4).
 * The in-memory index mirrors builder A's three tables; a hidden
 * product is absent from it, exactly like the real index.
 */

// Explicit list: builder A writes other Catalog/ files in parallel.
foreach ([
    'NormalizeAliases', 'Normalizer', 'SearchScoring', 'QueryParams',
    'QueryIndexReader', 'QueryInMemoryIndex', 'QuerySqlIndex',
    'QueryCollection', 'CacheStore', 'CacheInMemoryStore',
    'CacheWpStore', 'CacheGenerations', 'CacheSqlGenerations',
    'CacheInMemoryGenerations', 'CacheDegraded', 'CacheCatalog',
    'RateLimitStore', 'RateLimitSqlStore', 'RateLimitInMemoryStore',
    'RateLimit', 'RestDtoProvider', 'RestCatalogEndpoint',
] as $class) {
    require_once dirname(__DIR__, 2)
        . '/wp-content/plugins/jaamstore-core/src/Catalog/' . $class . '.php';
}

final class Phase3BTest extends TestCase
{
    /** Fixture product in index shape (catalog row + tokens + facets). */
    private static function product(
        int $id,
        string $title,
        ?string $brandKey,
        ?string $brandLabel,
        array $opts = []
    ): array {
        $index = Normalizer::indexTokens($title);
        $tokens = ['title' => $index['canonical'], 'alias' => $index['alias']];
        if (null !== $brandKey) {
            $tokens['brand'] = [$brandKey];
        }
        foreach ($opts['tokens'] ?? [] as $type => $list) {
            $tokens[$type] = array_merge($tokens[$type] ?? [], $list);
        }
        $facets = $opts['facets'] ?? [];
        if (null !== $brandKey) {
            $facets[] = ['key' => 'brand', 'value' => $brandKey,
                         'label' => $brandLabel, 'numeric' => null];
        }
        if (array_key_exists('price_min', $opts) && null === $opts['price_min']) {
            $facets[] = ['key' => 'inquiry', 'value' => '1',
                         'label' => 'استعلام قیمت', 'numeric' => null];
        }
        return [
            'product_id' => $id,
            'brand_key' => $brandKey,
            'price_min' => array_key_exists('price_min', $opts)
                ? $opts['price_min'] : 1000,
            'can_order' => $opts['can_order'] ?? 1,
            'has_image' => $opts['has_image'] ?? 1,
            'total_sales' => $opts['total_sales'] ?? 0,
            'date_created_gmt' => $opts['date'] ?? '2026-01-01 00:00:00',
            'visibility' => $opts['visibility'] ?? 'visible',
            'sku_norm' => isset($opts['sku'])
                ? Normalizer::skuNorm($opts['sku']) : null,
            'title_norm' => Normalizer::normalize($title),
            'tokens' => $tokens,
            'facets' => $facets,
        ];
    }

    /** Probe catalog: each standard probe must yield exactly 1. */
    private static function probeCatalog(): array
    {
        $storage = static fn (int $mb): array => [
            'key' => 'storage', 'value' => (string) $mb,
            'label' => QueryCollection::capacityLabel($mb), 'numeric' => $mb,
        ];
        $category = static fn (int $id, string $label): array => [
            'key' => 'category', 'value' => (string) $id,
            'label' => $label, 'numeric' => null,
        ];
        return [
            self::product(1, 'گوشی موبایل آیفون ۱۷ پرو', 'apple', 'اپل', [
                'sku' => 'IP17P-256', 'price_min' => 90000000,
                // Capacity is an attribute token (plan oracle §3.2):
                // «ایفون ۱۷ پرو ۲۵۶» must AND-match, not OR-fallback.
                'tokens' => ['attribute' => ['256']],
                'facets' => [$storage(262144), $category(10, 'گوشی موبایل')],
            ]),
            self::product(2, 'گوشی موبایل گلکسی S26 سامسونگ', 'samsung', 'سامسونگ', [
                'price_min' => 60000000,
                'facets' => [$storage(262144), $category(10, 'گوشی موبایل')],
            ]),
            self::product(3, 'گوشی موبایل پوکو X6 شیائومی', 'xiaomi', 'شیائومی', [
                'price_min' => 20000000,
                'facets' => [$storage(131072), $category(10, 'گوشی موبایل')],
            ]),
            self::product(4, 'لپ‌تاپ مک بوک ایر اپل', 'apple', 'اپل', [
                'price_min' => 80000000,
                'facets' => [$storage(524288), $category(20, 'لپ‌تاپ')],
            ]),
            // Inquiry, no probe token: price NULL + inquiry facet.
            self::product(5, 'گوشی موبایل ردمی نوت', 'xiaomi', 'شیائومی', [
                'price_min' => null,
                'facets' => [$storage(131072), $category(10, 'گوشی موبایل')],
            ]),
            // catalog-only and search-only visibility rows.
            self::product(6, 'گوشی موبایل آنر مجیک', 'honor', 'آنر', [
                'visibility' => 'catalog',
                'facets' => [$category(10, 'گوشی موبایل')],
            ]),
            self::product(7, 'گوشی موبایل هواوی نوا', 'huawei', 'هواوی', [
                'visibility' => 'search',
                'facets' => [$category(10, 'گوشی موبایل')],
            ]),
            // Product 8 is hidden: no index row at all (§3.2).
        ];
    }

    private static function engine(
        ?array $products = null,
        ?CacheCatalog $cache = null
    ): QueryCollection {
        return new QueryCollection(
            new QueryInMemoryIndex($products ?? self::probeCatalog()),
            $cache,
            ['sim' => 'سیم‌کارت']
        );
    }

    private static function params(): QueryParams
    {
        return new QueryParams(
            ['sim' => ['dual', 'single']],
            ['mobile' => 10, 'laptop' => 20]
        );
    }

    private function catalogIds(array $params, ?array $products = null): array
    {
        $parsed = self::params()->parseRest(
            ['context' => 'catalog'] + $params
        );
        self::assertTrue($parsed['ok'], json_encode($parsed['fields']));
        return self::engine($products)->catalog($parsed['query']);
    }

    // ---- Normalizer (§3.1 / JS-P3-T17, T18) ----

    public function testNormalizerFoldsAndDigits(): void
    {
        // Arabic ي/ك, diacritics, tatweel, آ, both digit scripts.
        self::assertSame(['iphone', '17'], Normalizer::tokens('آيفون ۱۷'));
        self::assertSame(['iphone', '17'], Normalizer::tokens('ایفون١٧'));
        self::assertSame(['samsung'], Normalizer::tokens('سامسونگ'));
        self::assertSame(['galaxy'], Normalizer::tokens('گلکسی'));
        self::assertSame(['کتاب'], Normalizer::tokens('كِتــاب'));
        self::assertSame('۱۲۳', Normalizer::fa(123));
    }

    public function testNormalizerSeparatorsAndGlue(): void
    {
        self::assertSame(['macbook'], Normalizer::tokens('مک‌بوک'));
        self::assertSame(['macbook'], Normalizer::tokens('مک بوک'));
        self::assertSame(['macbook'], Normalizer::tokens('mac-book'));
        self::assertSame(['iphone', '17'], Normalizer::tokens('iphone17'));
        self::assertSame(['17', 'pro'], Normalizer::tokens('17pro'));
        self::assertSame(['a', '56'], Normalizer::tokens('a56'));
        self::assertSame(['a', '56'], Normalizer::tokens('ای ۵۶'));
        self::assertSame(['s', '26'], Normalizer::tokens('اس ۲۶'));
        self::assertSame(['x', '6'], Normalizer::tokens('ایکس ۶'));
        self::assertSame(['poco'], Normalizer::tokens('پوکو'));
        self::assertSame(['xiaomi'], Normalizer::tokens('شیائومی'));
        self::assertSame(['honor'], Normalizer::tokens('آنر'));
    }

    public function testNormalizerQueryCapAndShortTokens(): void
    {
        $tokens = Normalizer::queryTokens('یک دو سه چهار پنج شش هفت هشت نه ده');
        self::assertCount(8, $tokens);
        self::assertSame([], Normalizer::tokens('a b'));
        self::assertSame('ip17p256', Normalizer::skuNorm('IP17P-256'));
    }

    public function testShortNameAndDetailsSummary(): void
    {
        self::assertSame('نام دستی', Normalizer::shortName('گوشی موبایل آیفون', 'نام دستی'));
        self::assertSame('آیفون ۱۷ پرو', Normalizer::shortName('گوشی موبایل آیفون ۱۷ پرو', null));
        self::assertNotSame('', Normalizer::shortName('گوشی موبایل', ''));
        $summary = Normalizer::detailsSummary([
            'حافظه داخلی' => '۲۵۶ گیگ', 'رم' => '۸ گیگ',
            'نمایشگر' => '۶٫۱ اینچ', 'دوربین اصلی' => '۴۸ مگاپیکسل',
            'باتری' => '۳۵۰۰', 'تراشه' => 'A19', 'وزن' => '۲۰۰ گرم',
            'رنگ' => 'مشکی',
        ]);
        self::assertCount(6, $summary);
        self::assertSame('حافظه داخلی', $summary[0]['label']);
    }

    // ---- Search probes (§3.2 / JS-P3-T20–T22): exactly 1 each ----

    public function testStandardProbesYieldExactlyOne(): void
    {
        $probes = [
            'iphone17' => 1, 'ایفون ۱۷' => 1, 'گلکسی' => 2,
            'samsung' => 2, 'پوکو' => 3, 'مک بوک' => 4,
        ];
        foreach ($probes as $q => $expectedId) {
            $result = $this->catalogIds(['q' => $q]);
            self::assertSame(1, $result['total'], "probe {$q}");
            self::assertSame([$expectedId], $result['ids'], "probe {$q}");
        }
        // Same set+order across scripts.
        self::assertSame(
            $this->catalogIds(['q' => 'iphone17'])['ids'],
            $this->catalogIds(['q' => 'ایفون۱۷'])['ids']
        );
        self::assertSame(
            $this->catalogIds(['q' => 'samsung'])['ids'],
            $this->catalogIds(['q' => 'سامسونگ'])['ids']
        );
    }

    public function testMultiTokenAndAndOrFallback(): void
    {
        // Plan oracle §3.2: «ایفون ۱۷ پرو ۲۵۶» is a true AND (256 is
        // an attribute token) — exactly the 256 Pro, no OR fallback.
        // Strict widening on token drop is proven on the misleading
        // catalog + reference-752 in Phase3FixETest.
        $exact = $this->catalogIds(['q' => 'ایفون ۱۷ پرو ۲۵۶']);
        self::assertSame([1], $exact['ids']);
        self::assertSame(1, $exact['total']);
        $and = $this->catalogIds(['q' => 'ایفون ۱۷ پرو']);
        self::assertSame([1], $and['ids']);
        $wider = $this->catalogIds(['q' => 'ایفون']);
        self::assertSame([1], $wider['ids']);
        // OR fallback only when AND is truly empty: unknown token
        // still surfaces the iPhone first, never a blank page.
        $fallback = $this->catalogIds(['q' => 'ایفون ۹۹۹']);
        self::assertSame(1, $fallback['ids'][0]);
    }

    public function testSkuExactAndPrefixRankFirst(): void
    {
        self::assertSame([1], $this->catalogIds(['q' => 'IP17P-256'])['ids']);
        self::assertSame(1, $this->catalogIds(['q' => 'ip17'])['ids'][0]);
    }

    public function testAccessoryDoesNotOutrankProduct(): void
    {
        $products = self::probeCatalog();
        $products[] = self::product(9, 'قاب آیفون ۱۷', null, null, [
            'can_order' => 1, 'total_sales' => 999,
        ]);
        $result = $this->catalogIds(['q' => 'iphone17'], $products);
        self::assertSame(1, $result['ids'][0]);
    }

    // ---- Visibility (§3.3/§3.6): hidden absent, only-modes split ----

    public function testVisibilityContexts(): void
    {
        // catalog-only (6) in catalog, not search; search-only (7) reverse.
        self::assertContains(6, $this->catalogIds([])['ids']);
        self::assertNotContains(7, $this->catalogIds([])['ids']);
        $search = self::params()->parseRest(['context' => 'search', 'q' => 'آنر']);
        self::assertSame([], self::engine()->search($search['query'])['ids']);
        $search2 = self::params()->parseRest(['context' => 'search', 'q' => 'هواوی']);
        self::assertSame([7], self::engine()->search($search2['query'])['ids']);
        // Hidden product 8 has no row: exact search finds nothing.
        self::assertSame([], $this->catalogIds(['ids' => '8'])['ids']);
        self::assertSame([8], $this->catalogIds(['ids' => '8'])['missing']);
    }

    // ---- Filters, facets, chips, sorts (§3.3–§3.5) ----

    public function testFilterAlgebraAndInquiryPrice(): void
    {
        // OR inside brand, AND with storage.
        $r = $this->catalogIds(['brand' => 'apple,samsung', 'attr_storage' => '262144']);
        self::assertSame([1, 2], $this->sorted($r['ids']));
        // Inquiry excluded from price range, found by inquiry=1.
        $r = $this->catalogIds(['min_price' => '1']);
        self::assertNotContains(5, $r['ids']);
        $r = $this->catalogIds(['inquiry' => '1']);
        self::assertSame([5], $r['ids']);
        self::assertContains(
            ['facet_key' => 'inquiry', 'value' => '1', 'label' => 'فقط استعلامی'],
            $r['chips']
        );
        // Category includes facet ancestors as indexed (10 = mobile).
        $r = $this->catalogIds(['category' => 'laptop']);
        self::assertSame([4], $r['ids']);
        // in_stock only can_order.
        $products = self::probeCatalog();
        $products[0]['can_order'] = 0;
        $r = $this->catalogIds(['in_stock' => '1'], $products);
        self::assertNotContains(1, $r['ids']);
    }

    public function testFacetExcludeOwnAndZeroSelected(): void
    {
        $r = $this->catalogIds(['brand' => 'apple', 'attr_storage' => '262144']);
        $byKey = [];
        foreach ($r['facets'] as $facet) {
            $byKey[$facet['key']] = $facet;
        }
        // Brand facet still shows samsung (exclude-own).
        $brandValues = array_column($byKey['brand']['options'], 'value');
        self::assertContains('samsung', $brandValues);
        self::assertContains('apple', $brandValues);
        // Storage facet counts only apple products (other filters apply):
        // 262144 (iPhone) and 524288 (MacBook), numeric ascending.
        $storageValues = array_column($byKey['storage']['options'], 'value');
        self::assertSame(['262144', '524288'], $storageValues);
        // Selected brand with zero matches under other filters stays.
        $r = $this->catalogIds(['brand' => 'honor', 'attr_storage' => '262144']);
        $brandFacet = null;
        foreach ($r['facets'] as $facet) {
            if ('brand' === $facet['key']) {
                $brandFacet = $facet;
            }
        }
        $honor = null;
        foreach ($brandFacet['options'] as $option) {
            if ('honor' === $option['value']) {
                $honor = $option;
            }
        }
        self::assertNotNull($honor);
        self::assertSame(0, $honor['count']);
        self::assertTrue($honor['selected']);
    }

    public function testSortsNullPriceLastAndPaginationStable(): void
    {
        $asc = $this->catalogIds(['orderby' => 'price', 'per_page' => '60']);
        self::assertSame(5, $asc['ids'][array_key_last($asc['ids'])]); // inquiry last
        $desc = $this->catalogIds(['orderby' => 'price-desc', 'per_page' => '60']);
        self::assertSame(5, $desc['ids'][array_key_last($desc['ids'])]);
        self::assertSame(1, $desc['ids'][0]); // priciest first
        $page1 = $this->catalogIds(['per_page' => '24', 'page' => '1']);
        self::assertSame($page1['total'], count($page1['ids']));
        $beyond = $this->catalogIds(['page' => '99']);
        self::assertSame([], $beyond['ids']);
        self::assertGreaterThan(0, $beyond['total']);
    }

    public function testIdsOrderAndMissing(): void
    {
        $r = $this->catalogIds(['ids' => '3,1,8']);
        self::assertSame([3, 1], $r['ids']);
        self::assertSame([8], $r['missing']);
        self::assertSame([], $r['facets']);
    }

    // ---- Validation (§3.6 / 00/04 §5.0 / JS-P3-T26) ----

    public function testRestValidation(): void
    {
        $p = self::params();
        $bad = [
            [['q' => 'x'], 'context'],
            [['context' => 'search'], 'q'],
            [['context' => 'search', 'q' => 'ایفون', 'per_page' => '24'], 'per_page'],
            [['context' => 'catalog', 'limit' => '5'], 'limit'],
            [['context' => 'catalog', 's' => 'ایفون'], 's'],
            [['context' => 'catalog', 'view' => 'list'], 'view'],
            [['context' => 'catalog', 'per_page' => '30'], 'per_page'],
            [['context' => 'search', 'q' => 'ایفون', 'limit' => '13'], 'limit'],
            [['context' => 'catalog', 'attr_unknown' => 'x'], 'attr_unknown'],
            [['context' => 'catalog', 'attr_sim' => 'triple'], 'attr_sim'],
            [['context' => 'catalog', 'in_stock' => '0'], 'in_stock'],
            [['context' => 'catalog', 'inquiry' => 'yes'], 'inquiry'],
            [['context' => 'catalog', 'inquiry' => '1', 'min_price' => '5'], 'inquiry'],
            [['context' => 'catalog', 'category' => 'nope'], 'category'],
            [['context' => 'search', 'q' => 'x', 'category' => 'mobile'], 'category'],
            [['context' => 'catalog', 'ids' => '1,2', 'orderby' => 'price'], 'ids'],
            [['context' => 'catalog', 'min_price' => '10', 'max_price' => '5'], 'min_price'],
            [['context' => 'catalog', 'orderby' => 'newest'], 'orderby'],
            [['context' => 'catalog', 'attr_storage' => '256gb'], 'attr_storage'],
        ];
        foreach ($bad as [$params, $field]) {
            $parsed = $p->parseRest($params);
            self::assertFalse($parsed['ok'], json_encode($params));
            self::assertArrayHasKey($field, $parsed['fields'], json_encode($params));
        }
        // Registered extra attribute passes.
        self::assertTrue($p->parseRest(
            ['context' => 'catalog', 'attr_sim' => 'dual']
        )['ok']);
    }

    public function testPageUrlLenientParsing(): void
    {
        $query = self::params()->parsePage([
            's' => 'ایفون', 'brand' => 'apple', 'attr_unknown' => 'x',
            'in_stock' => '0', 'per_page' => '30', 'view' => 'list',
            'orderby' => 'bogus',
        ], 'mobile');
        self::assertSame(['iphone'], $query['tokens']);
        self::assertSame(['apple'], $query['filters']['brand']);
        self::assertFalse($query['filters']['in_stock']);
        self::assertSame(24, $query['per_page']);
        self::assertSame('list', $query['view']);
        self::assertNull($query['orderby']);
        self::assertSame(10, $query['filters']['category_id']);
    }

    // ---- Cache (§3.4 / JS-P3-T27) ----

    public function testCacheScopedGenerationKeys(): void
    {
        $generations = new CacheInMemoryGenerations();
        $cache = new CacheCatalog(new CacheInMemoryStore(), $generations);
        $apple = self::params()->parseRest(
            ['context' => 'catalog', 'brand' => 'apple']
        )['query'];
        $samsung = self::params()->parseRest(
            ['context' => 'catalog', 'brand' => 'samsung']
        )['query'];
        $appleKey = $cache->resultKey($apple);
        $samsungKey = $cache->resultKey($samsung);
        // Price-only change on an apple product: apple result key
        // changes, samsung key and count-facet key do not.
        $appleFacetKey = $cache->facetKey($apple, 'storage');
        $generations->bump('brand:apple', 'price');
        self::assertNotSame($appleKey, $cache->resultKey($apple));
        self::assertSame($samsungKey, $cache->resultKey($samsung));
        self::assertSame($appleFacetKey, $cache->facetKey($apple, 'storage'));
        // With a price range active the facet key carries price.
        $ranged = self::params()->parseRest(
            ['context' => 'catalog', 'brand' => 'apple', 'min_price' => '5']
        )['query'];
        $rangedFacetKey = $cache->facetKey($ranged, 'storage');
        $generations->bump('brand:apple', 'price');
        self::assertNotSame($rangedFacetKey, $cache->facetKey($ranged, 'storage'));
        // Brand facet group excludes own brand domain.
        $brandFacetKey = $cache->facetKey($apple, 'brand');
        $generations->bump('brand:apple', 'count');
        self::assertSame($brandFacetKey, $cache->facetKey($apple, 'brand'));
    }

    public function testCacheRememberAndDegrade(): void
    {
        $store = new CacheInMemoryStore();
        $cache = new CacheCatalog($store, new CacheInMemoryGenerations());
        $calls = 0;
        $compute = static function () use (&$calls): string {
            $calls++;
            return 'value';
        };
        self::assertSame('value', $cache->remember('k1', 'catalog', $compute));
        self::assertSame('value', $cache->remember('k1', 'catalog', $compute));
        self::assertSame(1, $calls);
        // Held lock + no stale + degrade slots exhausted => degraded.
        $store->add('jaam_lock_' . hash('sha256', 'k2'), 'other', 5);
        for ($i = 0; $i < 4; $i++) {
            $store->add('jaam_deg_' . hash('sha256', 'k2') . '_' . $i, 'x', 5);
        }
        $this->expectException(CacheDegraded::class);
        $cache->remember('k2', 'search', $compute);
    }

    // ---- Rate limit (§5.4 / JS-P3-T28) ----

    public function testRateLimitBucketsAndForgedForwardedFor(): void
    {
        $store = new RateLimitInMemoryStore();
        $limit = new RateLimit($store, [], static fn (): int => 3600);
        $server = ['REMOTE_ADDR' => '203.0.113.7',
                   'HTTP_X_FORWARDED_FOR' => '198.51.100.9'];
        for ($i = 0; $i < 60; $i++) {
            self::assertTrue($limit->check('search', $server, null)['allowed']);
        }
        // 61st from same REMOTE_ADDR blocked despite forged XFF;
        // changing the forged header does not help.
        $server['HTTP_X_FORWARDED_FOR'] = '192.0.2.55';
        $blocked = $limit->check('search', $server, null);
        self::assertFalse($blocked['allowed']);
        self::assertGreaterThan(0, $blocked['retry_after']);
        // Catalog bucket is separate and larger.
        self::assertTrue($limit->check('catalog', $server, null)['allowed']);
        // Session bucket: 20/min for search.
        $other = ['REMOTE_ADDR' => '203.0.113.8'];
        for ($i = 0; $i < 20; $i++) {
            $limit->check('search', $other, 'session-token');
        }
        self::assertFalse($limit->check('search', $other, 'session-token')['allowed']);
        // Counter failure fails closed.
        $store->fail = true;
        $failed = $limit->check('catalog', $other, null);
        self::assertFalse($failed['allowed']);
        self::assertTrue($failed['failed']);
    }

    public function testTrustedProxyForwardedFor(): void
    {
        $limit = new RateLimit(new RateLimitInMemoryStore(), ['10.0.0.1']);
        self::assertSame('198.51.100.9', $limit->clientIp([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.9, 10.0.0.1',
        ]));
        self::assertSame('203.0.113.7', $limit->clientIp([
            'REMOTE_ADDR' => '203.0.113.7',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.9',
        ]));
    }

    // ---- REST endpoint (§3.6 / JS-P3-T28) ----

    private function endpoint(?RateLimit $rate = null): RestCatalogEndpoint
    {
        $dtos = new class implements RestDtoProvider {
            public function summaries(array $ids): array
            {
                return $this->make($ids);
            }
            public function cards(array $ids): array
            {
                return $this->make($ids);
            }
            public function categorySuggestions(array $matched): array
            {
                return array_map(static fn (array $m): array => [
                    'id' => $m['id'], 'slug' => 'cat-' . $m['id'],
                    'url' => 'https://example.test/cat-' . $m['id'],
                    'name' => $m['label'], 'count' => $m['count'],
                    'image_key' => null, 'children' => [],
                ], $matched);
            }
            public function brandSuggestions(array $matched): array
            {
                return array_map(static fn (array $m): array => [
                    'key' => $m['key'], 'label' => $m['label'],
                    'source' => 'taxonomy', 'count' => $m['count'],
                ], $matched);
            }
            private function make(array $ids): array
            {
                $out = [];
                foreach ($ids as $id) {
                    // Id 5 is inquiry but the provider (buggy on
                    // purpose) leaks a numeric price; the endpoint
                    // guard must null it.
                    $out[$id] = [
                        'id' => $id, 'slug' => 'p' . $id,
                        'url' => 'https://example.test/p' . $id,
                        'title' => 'محصول ' . $id,
                        'price' => 5 === $id
                            ? ['price_toman' => 777000, 'regular_price_toman' => 888000,
                               'on_sale' => true, 'is_inquiry' => true]
                            : ['price_toman' => 1000, 'regular_price_toman' => null,
                               'on_sale' => false, 'is_inquiry' => false],
                    ];
                }
                return $out;
            }
        };
        return new RestCatalogEndpoint(
            self::params(),
            self::engine(),
            $dtos,
            $rate ?? new RateLimit(new RateLimitInMemoryStore())
        );
    }

    public function testRestSearchAndCatalogShapesAndHeaders(): void
    {
        $endpoint = $this->endpoint();
        $server = ['REMOTE_ADDR' => '203.0.113.7'];
        $search = $endpoint->handle(
            ['context' => 'search', 'q' => 'iphone17', 'limit' => '5'],
            $server, null
        );
        self::assertSame(200, $search['status']);
        self::assertSame('public, s-maxage=60', $search['headers']['Cache-Control']);
        self::assertArrayHasKey('ETag', $search['headers']);
        self::assertSame(1, $search['body']['data']['items'][0]['id']);
        self::assertSame('search', $search['body']['data']['meta']['context']);
        // ETag revalidation.
        $again = $endpoint->handle(
            ['context' => 'search', 'q' => 'iphone17', 'limit' => '5'],
            $server, null, $search['headers']['ETag']
        );
        self::assertSame(304, $again['status']);
        // Short q: 200 empty. Missing q: 400.
        $short = $endpoint->handle(['context' => 'search', 'q' => 'ا'], $server, null);
        self::assertSame(200, $short['status']);
        self::assertSame([], $short['body']['data']['items']);
        $missing = $endpoint->handle(['context' => 'search'], $server, null);
        self::assertSame(400, $missing['status']);
        self::assertSame('validation_failed', $missing['body']['error']['code']);
        self::assertArrayHasKey('q', $missing['body']['error']['fields']);
        // Catalog: private no-store, facets+chips present.
        $catalog = $endpoint->handle(
            ['context' => 'catalog', 'brand' => 'apple'], $server, null
        );
        self::assertSame(200, $catalog['status']);
        self::assertSame('private, no-store', $catalog['headers']['Cache-Control']);
        self::assertNotSame([], $catalog['body']['data']['facets']);
        self::assertSame('brand', $catalog['body']['data']['chips'][0]['facet_key']);
    }

    public function testRestInquiryPriceNeverLeaks(): void
    {
        $endpoint = $this->endpoint();
        $result = $endpoint->handle(
            ['context' => 'catalog', 'inquiry' => '1'],
            ['REMOTE_ADDR' => '203.0.113.7'], null
        );
        $item = $result['body']['data']['items'][0];
        self::assertSame(5, $item['id']);
        self::assertNull($item['price']['price_toman']);
        self::assertNull($item['price']['regular_price_toman']);
        self::assertFalse($item['price']['on_sale']);
        self::assertTrue($item['price']['is_inquiry']);
        $json = json_encode($result['body']);
        self::assertStringNotContainsString('777000', $json);
        self::assertStringNotContainsString('888000', $json);
    }

    public function testRestRateLimited429(): void
    {
        $store = new RateLimitInMemoryStore();
        $endpoint = $this->endpoint(new RateLimit($store, [], static fn (): int => 3600));
        $server = ['REMOTE_ADDR' => '203.0.113.7'];
        for ($i = 0; $i < 60; $i++) {
            $endpoint->handle(['context' => 'search', 'q' => 'iphone17'], $server, null);
        }
        $blocked = $endpoint->handle(
            ['context' => 'search', 'q' => 'iphone17'], $server, null
        );
        self::assertSame(429, $blocked['status']);
        self::assertSame('rate_limited', $blocked['body']['error']['code']);
        self::assertArrayHasKey('Retry-After', $blocked['headers']);
    }

    // ---- SQL reader/store shape (prepared, typed tables only) ----

    public function testSqlReaderQueryShape(): void
    {
        $db = new class {
            public string $prefix = 'wp_';
            public string $options = 'wp_options';
            /** @var list<string> */
            public array $queries = [];
            public function prepare(string $sql, mixed ...$args): string
            {
                foreach ($args as $arg) {
                    $sql = preg_replace('/%[sd]/', is_int($arg)
                        ? (string) $arg : "'" . $arg . "'", $sql, 1);
                }
                return $sql;
            }
            public function get_results(string $sql, mixed $mode = null): array
            {
                $this->queries[] = $sql;
                return [];
            }
            public function get_var(string $sql): mixed
            {
                $this->queries[] = $sql;
                return str_contains($sql, 'LAST_INSERT_ID') ? '3' : '0';
            }
            public function query(string $sql): int
            {
                $this->queries[] = $sql;
                return 1;
            }
        };
        $reader = new \JaamStoreCore\Catalog\QuerySqlIndex($db);
        $filters = QueryParams::emptyFilters();
        $filters['brand'] = ['apple'];
        $filters['min_price'] = 100;
        $reader->candidates('catalog', $filters, ['iphone', '17'], false, 'relevance', 24, 0);
        $reader->facetCounts('catalog', $filters, [], false, 'brand');
        $sql = implode("\n", $db->queries);
        self::assertStringContainsString('wp_jaam_catalog_index', $sql);
        self::assertStringContainsString('wp_jaam_catalog_tokens', $sql);
        self::assertStringContainsString('wp_jaam_catalog_facets', $sql);
        self::assertStringContainsString("visibility IN ('visible', 'catalog')", $sql);
        self::assertStringContainsString("facet_key = 'brand'", $sql);
        self::assertStringNotContainsString('postmeta', $sql);
        self::assertStringNotContainsString('LIKE \'%iphone%\'', $sql);
        // Rate store: one atomic upsert on the governing table.
        $store = new \JaamStoreCore\Catalog\RateLimitSqlStore($db);
        self::assertSame(3, $store->hit(hash('sha256', 'x'), 3600, 60));
        self::assertStringContainsString(
            'INSERT INTO wp_jaam_rate_limits',
            implode("\n", $db->queries)
        );
        self::assertStringContainsString(
            'ON DUPLICATE KEY UPDATE',
            implode("\n", $db->queries)
        );
    }

    /** @param list<int> $ids @return list<int> */
    private function sorted(array $ids): array
    {
        sort($ids);
        return $ids;
    }
}
