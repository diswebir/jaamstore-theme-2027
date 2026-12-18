<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 2, builder D (architecture/docs/CI):
 * typed seams (ProductSource / CatalogQuery / CollectionResult
 * / typed DTO provider), one cache-family source of truth,
 * typed onChangeSignal, no production oracle dependency,
 * config-failure real log, route args sanitize/caps/dynamic
 * attr_{slug}, governing-doc T32 contract, ledger arithmetic,
 * CI e2e-partials wiring.
 */

use JaamStoreCore\Api\RestBootstrap;
use JaamStoreCore\Catalog\CacheCatalog;
use JaamStoreCore\Catalog\CacheInMemoryGenerations;
use JaamStoreCore\Catalog\CacheInMemoryStore;
use JaamStoreCore\Catalog\CatalogFilters;
use JaamStoreCore\Catalog\CatalogQuery;
use JaamStoreCore\Catalog\CollectionResult;
use JaamStoreCore\Catalog\DtoBrand;
use JaamStoreCore\Catalog\DtoCategory;
use JaamStoreCore\Catalog\DtoProductCard;
use JaamStoreCore\Catalog\IndexChange;
use JaamStoreCore\Catalog\ProductSource;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\SearchResult;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$core = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/';
foreach ([
    'Catalog/ProductSource.php', 'Catalog/IndexSource.php',
    'Catalog/TypedIndexSource.php', 'Catalog/CatalogFilters.php',
    'Catalog/CatalogQuery.php', 'Catalog/CollectionResult.php',
    'Catalog/SearchResult.php', 'Catalog/IndexChange.php',
    'Catalog/CacheStore.php', 'Catalog/CacheFreshStore.php',
    'Catalog/CacheInMemoryStore.php', 'Catalog/CacheGenerations.php',
    'Catalog/CacheInMemoryGenerations.php',
    'Catalog/CacheDegraded.php', 'Catalog/CacheCatalog.php',
    'Catalog/NormalizeAliases.php', 'Catalog/Normalizer.php',
    'Catalog/QueryParams.php', 'Catalog/DtoBrand.php',
    'Catalog/DtoCategory.php', 'Catalog/DtoPrice.php',
    'Catalog/DtoBadge.php', 'Catalog/DtoImage.php',
    'Catalog/DtoProductCard.php', 'Catalog/DtoProductSummary.php',
    'Catalog/RestDtoProvider.php', 'Catalog/TypedRestDtoProvider.php',
    'Catalog/BrandAliases.php', 'Catalog/DtoMetaDecoder.php',
    'Catalog/AttributeCapacity.php', 'Catalog/AttributeMapper.php',
    'Catalog/BrandResolver.php', 'Catalog/DtoProductAdapter.php',
    'Catalog/IndexSchema.php', 'Catalog/IndexDb.php',
    'Catalog/IndexHash.php', 'Catalog/IndexTokenizer.php',
    'Catalog/IndexBuilder.php', 'Catalog/SelfHealService.php',
    'Catalog/DtoCatalogProvider.php',
    'Catalog/RestCatalogEndpoint.php', 'Api/RestBootstrap.php',
] as $file) {
    require_once $core . $file;
}

final class Phase3Fix2DTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function read(string $rel): string
    {
        return (string) file_get_contents(self::root() . '/' . $rel);
    }

    /* ---------------- typed seams ---------------- */

    public function testProductSourceRoundTripLossless(): void
    {
        $row = [
            'id' => 7, 'slug' => 'iphone-17', 'url' => 'https://x/p/7',
            'title' => 'آیفون ۱۷', 'short_name' => null,
            'type' => 'simple', 'status' => 'publish',
            'visibility' => 'visible', 'sku' => 'REF-7',
            'price' => 1000, 'regular_price' => 1200,
            'stock_status' => 'instock', 'inquiry' => false,
            'purchasable' => true, 'image' => null, 'gallery' => [],
            'rating_avg' => 4.5, 'rating_count' => 3,
            'total_sales' => 9, 'date_created_gmt' => '2026-01-01 00:00:00',
            'date_modified_gmt' => '2026-01-02 00:00:00',
            'categories' => [], 'attributes' => [], 'brand_terms' => [],
            'manual_brand' => null, 'colors_meta' => null,
            'specs_meta' => null, 'warranty' => '',
            'included_items' => ['کابل'], 'key_features' => [],
            'variations' => [], 'future_key' => ['keep' => true],
        ];
        $typed = ProductSource::fromArray($row);
        self::assertSame(7, $typed->id);
        self::assertSame(1000, $typed->price);
        self::assertSame(['keep' => true], $typed->extra['future_key']);
        self::assertEquals($row, $typed->toArray());
        // Readonly: mutation is a hard error, not a silent write.
        $this->expectException(Error::class);
        $typed->price = 1; // @phpstan-ignore-line intentional
    }

    public function testCatalogQueryAndFiltersRoundTrip(): void
    {
        $parsed = (new QueryParams(
            ['screen' => ['oled']], ['mobile' => 10]
        ))->parseRest([
            'context' => 'catalog', 'q' => 'iphone',
            'category' => 'mobile', 'brand' => 'apple',
            'attr_screen' => 'oled', 'min_price' => '100',
            'per_page' => '60', 'page' => '2',
        ]);
        self::assertTrue($parsed['ok']);
        $typed = CatalogQuery::fromArray($parsed['query']);
        self::assertSame('catalog', $typed->context);
        self::assertSame(60, $typed->perPage);
        self::assertSame(['apple'], $typed->filters->brand);
        self::assertSame(10, $typed->filters->categoryId);
        self::assertSame(['screen' => ['oled']], $typed->filters->attrs);
        self::assertEquals($parsed['query'], $typed->toArray());

        $search = (new QueryParams())->parseRest(
            ['context' => 'search', 'q' => 'iphone', 'limit' => '5']);
        self::assertTrue($search['ok']);
        self::assertEquals(
            $search['query'],
            CatalogQuery::fromArray($search['query'])->toArray());
    }

    public function testWithoutGroupSingleImplementation(): void
    {
        $filters = CatalogFilters::fromArray(array_merge(
            QueryParams::emptyFilters(),
            ['brand' => ['apple'], 'category_id' => 10,
             'category_slug' => 'mobile', 'inquiry' => true,
             'attrs' => ['screen' => ['oled']]]));
        self::assertSame([], $filters->withoutGroup('brand')->brand);
        $noCat = $filters->withoutGroup('category');
        self::assertNull($noCat->categoryId);
        self::assertNull($noCat->categorySlug);
        self::assertFalse($filters->withoutGroup('inquiry')->inquiry);
        self::assertSame([], $filters->withoutGroup('attr:screen')->attrs);
        // Unknown group is identity; original is immutable.
        self::assertSame(['apple'], $filters->brand);
        self::assertEquals(
            $filters->toArray(),
            $filters->withoutGroup('nope')->toArray());
    }

    public function testCollectionAndSearchResultRoundTrip(): void
    {
        $catalog = ['ids' => [1, 2], 'total' => 2, 'page' => 1,
            'per_page' => 24, 'total_pages' => 1, 'sort' => 'price',
            'facets' => [], 'chips' => [], 'missing' => [9]];
        self::assertSame(
            $catalog, CollectionResult::fromArray($catalog)->toArray());
        $search = ['ids' => [1], 'total' => 1, 'suggestions' => [
            'categories' => [['id' => 1, 'label' => 'موبایل', 'count' => 2]],
            'brands' => [['key' => 'apple', 'label' => 'اپل',
                          'count' => 3, 'source' => 'title']]]];
        $typed = SearchResult::fromArray($search);
        self::assertSame('apple', $typed->brandMatches[0]['key']);
        self::assertSame($search, $typed->toArray());
    }

    public function testTypedDtoProviderObjectsAndBrandCount(): void
    {
        $source = new class implements
            \JaamStoreCore\Catalog\IndexSource {
            public function product(int $productId): ?array
            {
                return [
                    'id' => $productId, 'slug' => 'p' . $productId,
                    'url' => 'https://x/p', 'title' => 'آیفون ۱۷',
                    'short_name' => null, 'type' => 'simple',
                    'status' => 'publish', 'visibility' => 'visible',
                    'sku' => 'REF-1', 'price' => 1000,
                    'regular_price' => null, 'stock_status' => 'instock',
                    'inquiry' => false, 'purchasable' => true,
                    'image' => null, 'gallery' => [], 'rating_avg' => null,
                    'rating_count' => 0, 'total_sales' => 0,
                    'date_created_gmt' => '', 'date_modified_gmt' => '',
                    'categories' => [], 'attributes' => [],
                    'brand_terms' => [], 'manual_brand' => null,
                    'colors_meta' => null, 'specs_meta' => null,
                    'warranty' => '', 'included_items' => [],
                    'key_features' => [], 'variations' => [],
                ];
            }
            public function publishedIdsAfter(int $cursor, int $limit): array
            {
                return [];
            }
            public function publishedCount(): int
            {
                return 0;
            }
            public function parentId(int $productId): int
            {
                return $productId;
            }
            public function productIdsForTerm(
                string $taxonomy, int $termId, int $limit = 500
            ): array {
                return [];
            }
        };
        $provider = new \JaamStoreCore\Catalog\DtoCatalogProvider(
            $source,
            new \JaamStoreCore\Catalog\DtoProductAdapter(),
            static fn (): array => [],
            null,
            static fn (int $id): ?array => [
                'slug' => 'mobile', 'url' => 'https://x/c',
                'name' => 'موبایل', 'image_key' => null],
            null, null,
            static fn (array $keys): array => ['apple' => 42],
            static fn (array $ids): array => [10 => 17]);
        $cards = $provider->cardsTyped([5]);
        self::assertInstanceOf(DtoProductCard::class, $cards[5]);
        if (null !== $cards[5]->brand) {
            self::assertSame(42, $cards[5]->brand->count);
        }
        // Legacy array adapter is the same DTO serialized.
        self::assertSame($cards[5]->toArray(), $provider->cards([5])[5]);
        $cats = $provider->categorySuggestionsTyped(
            [['id' => 10, 'label' => 'موبایل', 'count' => 1]]);
        self::assertInstanceOf(DtoCategory::class, $cats[0]);
        self::assertSame(17, $cats[0]->count, 'global count governs');
        $brands = $provider->brandSuggestionsTyped(
            [['key' => 'apple', 'label' => 'اپل', 'count' => 1,
              'source' => 'title'],
             ['key' => 'ghost', 'label' => 'x', 'count' => 1,
              'source' => null]]);
        self::assertCount(1, $brands, 'unknown source dropped, not faked');
        self::assertInstanceOf(DtoBrand::class, $brands[0]);
    }

    /* ---------------- cache family single truth ---------------- */

    public function testCacheFamilySingleSourceOfTruth(): void
    {
        foreach ([['price'], ['brand'], ['title'], ['stock'],
                  ['visibility'], ['sales', 'rating'], ['unknown-x'],
                  []] as $fields) {
            self::assertSame(
                IndexChange::familiesForChangedFields($fields),
                CacheCatalog::familiesForChangedFields($fields),
                implode(',', $fields));
        }
        self::assertSame(['price'],
            IndexChange::familiesForChangedFields(['price']));
        // families is derived, never an independent input.
        $change = new IndexChange(1, 'written', ['price'],
            ['brand_key' => 'apple'], ['brand_key' => 'apple'], ['all']);
        self::assertSame(['price'], $change->families);
        $created = IndexChange::between(1, 'written', null,
            ['brand_key' => 'apple', 'category_ids' => [10]]);
        self::assertSame(['count', 'price', 'search'], $created->families);
        // Exactly one FIELD_FAMILIES definition in production.
        $defs = 0;
        foreach (glob(self::root()
            . '/wp-content/plugins/jaamstore-core/src/Catalog/*.php')
            as $file) {
            $defs += substr_count(
                (string) file_get_contents($file),
                'const FIELD_FAMILIES');
        }
        self::assertSame(1, $defs);
    }

    public function testOnChangeSignalIsTyped(): void
    {
        $method = new ReflectionMethod(CacheCatalog::class, 'onChangeSignal');
        $type = $method->getParameters()[0]->getType();
        self::assertInstanceOf(ReflectionNamedType::class, $type);
        self::assertSame(IndexChange::class, $type->getName());
        // Behaviour: price-only signal bumps result, not facet.
        $cache = new CacheCatalog(
            new CacheInMemoryStore(), new CacheInMemoryGenerations());
        $query = (new QueryParams([], ['mobile' => 10]))->parseRest(
            ['context' => 'catalog', 'brand' => 'apple'])['query'];
        $facet = $cache->facetKey($query, 'storage');
        $result = $cache->resultKey($query);
        $cache->onChangeSignal(new IndexChange(1, 'written', ['price'],
            ['brand_key' => 'apple', 'category_ids' => [10]],
            ['brand_key' => 'apple', 'category_ids' => [10]],
            ['all', 'brand:apple', 'category:10']));
        self::assertNotSame($result, $cache->resultKey($query));
        self::assertSame($facet, $cache->facetKey($query, 'storage'));
    }

    public function testProductionHasNoOracleDependency(): void
    {
        $hits = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            self::root() . '/wp-content/plugins/jaamstore-core/src'));
        foreach ($it as $file) {
            if (!$file->isFile() || 'php' !== $file->getExtension()
                || 'QueryInMemoryIndex.php' === $file->getFilename()) {
                continue;
            }
            // Code usage only; a docblock mention is not a
            // dependency (strip comments via the tokenizer).
            $code = '';
            foreach (token_get_all((string) file_get_contents(
                    $file->getPathname())) as $token) {
                if (is_array($token) && in_array($token[0],
                        [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= is_array($token) ? $token[1] : $token;
            }
            if (str_contains($code, 'QueryInMemoryIndex')) {
                $hits[] = $file->getFilename();
            }
        }
        self::assertSame([], $hits,
            'production code must not reference the oracle class');
    }

    /* ---------------- config failure log ---------------- */

    public function testConfigFailureIsLoggedNotSwallowed(): void
    {
        $wiring = self::read(
            'wp-content/plugins/jaamstore-core/src/Catalog/CatalogWiring.php');
        self::assertStringNotContainsString(
            "catch (\\Throwable) {\n                return [];",
            $wiring, 'configProvider must not swallow into []');
        self::assertStringContainsString(
            'config_provider_failed', $wiring);

        // DtoCatalogProvider: throwing config logs for real.
        $log = tempnam(sys_get_temp_dir(), 'jaam-fix2d-');
        $old = ini_get('error_log');
        ini_set('error_log', $log);
        try {
            $provider = new \JaamStoreCore\Catalog\DtoCatalogProvider(
                new class implements \JaamStoreCore\Catalog\IndexSource {
                    public function product(int $productId): ?array
                    {
                        return null;
                    }
                    public function publishedIdsAfter(int $c, int $l): array
                    {
                        return [];
                    }
                    public function publishedCount(): int
                    {
                        return 0;
                    }
                    public function parentId(int $productId): int
                    {
                        return $productId;
                    }
                    public function productIdsForTerm(
                        string $t, int $id, int $l = 500
                    ): array {
                        return [];
                    }
                },
                new \JaamStoreCore\Catalog\DtoProductAdapter(),
                static function (): array {
                    throw new RuntimeException('panel exploded');
                });
            self::assertSame([], $provider->cardsTyped([1]));
        } finally {
            ini_set('error_log', (string) $old);
        }
        $logged = (string) file_get_contents($log);
        @unlink($log);
        self::assertStringContainsString(
            'config_provider_failed', $logged);
        self::assertStringContainsString('panel exploded', $logged);
    }

    /* ---------------- route args ---------------- */

    public function testRouteArgsSanitizeCapsAndDynamicAttrs(): void
    {
        $args = RestBootstrap::catalogArgs(
            ['screen', 'chip_size', 'storage', 'Bad Slug', 'x']);
        foreach ($args as $name => $arg) {
            self::assertSame('string', $arg['type'], $name);
            self::assertArrayHasKey('maxLength', $arg, $name);
            self::assertGreaterThan(0, $arg['maxLength'], $name);
            self::assertSame(
                [RestBootstrap::class, 'sanitizeArg'],
                $arg['sanitize_callback'], $name);
        }
        self::assertArrayHasKey('attr_screen', $args);
        self::assertArrayHasKey('attr_chip_size', $args);
        self::assertArrayHasKey('attr_storage', $args, 'core attr stays');
        self::assertArrayNotHasKey('attr_Bad Slug', $args);
        self::assertArrayNotHasKey('attr_x', $args, 'slug grammar');
        self::assertArrayNotHasKey('s', $args, 's is page-URL only');
        self::assertArrayNotHasKey('view', $args, 'view is page only');
        self::assertSame('iphone', RestBootstrap::sanitizeArg(" iphone\0 "));
        self::assertSame('', RestBootstrap::sanitizeArg(['x']));
        self::assertSame('60', RestBootstrap::sanitizeArg(60));
    }

    /* ---------------- docs / ledgers / CI ---------------- */

    public function testGoverningDocCarriesT32Contract(): void
    {
        $doc = self::read(
            'plan/00-discovery-and-architecture/04-contracts-and-data-model.md');
        foreach (['JAAMSTORE_TRUSTED_PROXIES', 'meta.degraded',
                  'retry_after', '۱۰۰ امتیاز جریمه',
                  'حذف چیپ', 'شمار **سراسری**',
                  'ProductSource', 'CatalogQuery'] as $needle) {
            self::assertStringContainsString($needle, $doc, $needle);
        }
        $arch = self::read(
            'plan/00-discovery-and-architecture/02-wordpress-dynamic-architecture.md');
        self::assertStringNotContainsString(
            'ایندکس فقط در `src/Index/` است', $arch,
            'losing sentence must not coexist with ADR-031');
        self::assertStringContainsString(
            'Migration/AliasRedirects.php', $arch);
        self::assertStringContainsString(
            'Support/CatalogCliCommand.php', $arch);
        $adr = self::read(
            'plan/00-discovery-and-architecture/08-decisions-risks-and-traceability.md');
        self::assertStringContainsString('CatalogCanonicalUrl', $adr);
        self::assertStringContainsString('CatalogCliCommand', $adr);
    }

    public function testLedgerArithmeticAndRows(): void
    {
        $ledger = self::read('plan/phase3-execution/task-ledger.md');
        self::assertStringContainsString('۲۴ تسک', $ledger);
        self::assertStringContainsString('collate باینری', $ledger);
        self::assertStringContainsString('T47 فاز ۲', $ledger);
        self::assertStringContainsString('جزئی', $ledger);
        // Real row arithmetic (fix round 5): parse the
        // Persian-digit amounts out of the ledger table and
        // summary instead of asserting a hardcoded sum.
        $num = static function (string $s): float {
            $s = strtr($s, ['۰' => '0', '۱' => '1', '۲' => '2',
                '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6',
                '۷' => '7', '۸' => '8', '۹' => '9', '٫' => '.']);
            return (float) $s;
        };
        $rows = [];
        foreach (explode("\n", $ledger) as $line) {
            if (preg_match('/^\| (.+?) \|.*\| ([۰-۹]+(?:٫[۰-۹]+)?) \|$/u',
                trim($line), $m)) {
                $rows[$m[1]] = $num($m[2]);
            }
        }
        self::assertNotEmpty($rows);
        $t47 = null;
        $phase3 = 0.0;
        foreach ($rows as $task => $days) {
            if (str_contains($task, 'T47')) {
                $t47 = $days;
            } else {
                $phase3 += $days;
            }
        }
        self::assertNotNull($t47, 'T47 row missing');
        // ADR debt components + stated subtotal.
        self::assertMatchesRegularExpression(
            '/جمع بدهی: ([۰-۹٫]+)/u', $ledger);
        preg_match('/جمع بدهی: ([۰-۹٫]+)/u', $ledger, $m);
        $adr = $num($m[1]);
        // Summary line: phase3 + T47 + ADR + phase-0 = total.
        self::assertMatchesRegularExpression(
            '/remaining: تسک‌های فاز ۳ ‏([۰-۹٫]+) \+ T47 ‏([۰-۹٫]+)'
            . ' \+ بدهی ADR ‏([۰-۹٫]+)\s+'
            . '\+ رکورد پروب فاز ۰ ‏([۰-۹٫]+) = \*\*([۰-۹٫]+) روز-نفر\*\*/u',
            $ledger);
        preg_match(
            '/remaining: تسک‌های فاز ۳ ‏([۰-۹٫]+) \+ T47 ‏([۰-۹٫]+)'
            . ' \+ بدهی ADR ‏([۰-۹٫]+)\s+'
            . '\+ رکورد پروب فاز ۰ ‏([۰-۹٫]+) = \*\*([۰-۹٫]+) روز-نفر\*\*/u',
            $ledger, $sum);
        [$statedPhase3, $statedT47, $statedAdr, $probe, $total]
            = array_map($num, array_slice($sum, 1));
        self::assertEqualsWithDelta(
            $phase3, $statedPhase3, 0.001, 'table rows vs summary');
        self::assertEqualsWithDelta($t47, $statedT47, 0.001);
        self::assertEqualsWithDelta($adr, $statedAdr, 0.001);
        self::assertEqualsWithDelta($total,
            $statedPhase3 + $statedT47 + $statedAdr + $probe,
            0.001, 'summary arithmetic');
    }

    public function testCiRunsPartialsWithEnvAndFailsOnSkip(): void
    {
        $ci = self::read('.github/workflows/plan-consistency.yml');
        foreach (['e2e-partials:', 'phase2-partials-panel.spec.mjs',
                  'phase2-partials-metabox.spec.mjs',
                  'phase2-partials-svg.spec.mjs',
                  'JAAM_E2E_BASE_URL', 'JAAM_E2E_USER', 'JAAM_E2E_PASS',
                  'wordpress-7.2.tar.gz', 'woocommerce.11.3.2.zip',
                  'mariadb:11.4.5', "'skipped', 0) == 0"] as $needle) {
            self::assertStringContainsString($needle, $ci, $needle);
        }
    }

    public function testPhase3CLoadOrderAssertionsUnconditional(): void
    {
        $test = self::read('tests/php/Phase3CTest.php');
        self::assertStringNotContainsString(
            "if ([] !== (\$GLOBALS['jaam_c_prime'] ?? [])) {", $test,
            'priming assertions must not depend on load order');
        self::assertStringContainsString(
            "assertSame([100, 100, 50], \$chunks)", $test);
    }
}
