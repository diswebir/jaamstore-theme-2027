<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 2 INTEGRATION (E): C wiring (MissingRowSelfHeal
 * merge in the endpoint, BrandLanding::register, CacheCleanup
 * report option, missing-warning row removal after reconcile),
 * R7 rate-limit (IPv4-mapped bucket, sliding boundary, session
 * row bound) and R8 raw list caps. Guard seam split behaviour is
 * locked by Phase3Fix2ATest/Phase3CTest unchanged.
 */

use JaamStoreCore\Catalog\CacheCleanup;
use JaamStoreCore\Catalog\DtoProductAdapter;
use JaamStoreCore\Catalog\IndexBuilder;
use JaamStoreCore\Catalog\IndexInMemoryDb;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\IndexWriter;
use JaamStoreCore\Catalog\MissingRowSelfHeal;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\RateLimit;
use JaamStoreCore\Catalog\RateLimitInMemoryStore;
use JaamStoreCore\Catalog\RestCatalogEndpoint;
use JaamStoreCore\Catalog\RestDtoProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Migration/Registry.php';
$core = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/';
foreach (['NormalizeAliases', 'Normalizer', 'SearchScoring',
    'QueryParams', 'QueryIndexReader', 'QueryInMemoryIndex',
    'CatalogFilters', 'CatalogQuery', 'CollectionResult',
    'SearchResult', 'QueryCollection', 'DtoBrand', 'DtoPrice',
    'DtoBadge', 'DtoImage', 'DtoProductCard', 'DtoProductSummary',
    'DtoProductDetail', 'DtoMetaDecoder', 'AttributeCapacity',
    'AttributeMapper', 'BrandAliases', 'BrandResolver',
    'DtoProductAdapter', 'IndexSchema', 'IndexHash',
    'IndexTokenizer', 'IndexBuilder', 'MissingRowSelfHeal',
    'BrandLanding', 'RateLimitStore', 'RateLimitInMemoryStore',
    'IndexSource', 'IndexDb', 'IndexChange', 'IndexInMemoryDb',
    'BrandWarningStore', 'IndexWriter',
    'RateLimit', 'RestDtoProvider', 'TypedRestDtoProvider',
    'RestCatalogEndpoint', 'CacheCleanup'] as $class) {
    require_once $core . 'Catalog/' . $class . '.php';
}

final class Phase3Fix2IntegrationTest extends TestCase
{
    /** Live product source shape (IndexSource docblock). */
    private static function product(int $id): array
    {
        return [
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
        ];
    }

    private function endpointWithHeal(array &$scheduled): RestCatalogEndpoint
    {
        $heal = new MissingRowSelfHeal(
            static fn (int $cap): array => [42],
            static fn (array $ids): array => [42 => self::product(42)],
            new IndexBuilder(new DtoProductAdapter(),
                Normalizer::tokens(...)),
            static fn (): array => [],
            static function (int $id) use (&$scheduled): bool {
                $scheduled[] = $id;
                return true;
            });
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
                return [];
            }
            public function brandSuggestions(array $matched): array
            {
                return [];
            }
            private function make(array $ids): array
            {
                $out = [];
                foreach ($ids as $id) {
                    $out[$id] = ['id' => $id, 'slug' => 'p' . $id,
                        'url' => '/p' . $id, 'title' => 'محصول ' . $id,
                        'price' => ['price_toman' => 1000,
                            'regular_price_toman' => null,
                            'on_sale' => false, 'is_inquiry' => false]];
                }
                return $out;
            }
        };
        return new RestCatalogEndpoint(
            new QueryParams([], ['mobile' => 10]),
            new QueryCollection(new QueryInMemoryIndex([])),
            $dtos,
            new RateLimit(new RateLimitInMemoryStore()),
            1,
            null,
            $heal);
    }

    public function testMissingRowVisibleInCatalogAndSearchSameResponse(): void
    {
        $scheduled = [];
        $endpoint = $this->endpointWithHeal($scheduled);
        $server = ['REMOTE_ADDR' => '203.0.113.7'];
        $catalog = $endpoint->handle(['context' => 'catalog'], $server, null);
        self::assertSame(200, $catalog['status']);
        self::assertSame([42], array_column(
            $catalog['body']['data']['items'], 'id'),
            'missing-row product visible in archive response (T31)');
        self::assertSame(1, $catalog['body']['data']['meta']['total']);
        $search = $endpoint->handle(
            ['context' => 'search', 'q' => 'آیفون', 'limit' => '5'],
            $server, null);
        self::assertSame(200, $search['status']);
        self::assertSame([42], array_column(
            $search['body']['data']['items'], 'id'),
            'missing-row product visible in search response (T31)');
        self::assertSame([42, 42], $scheduled,
            'single index scheduled per matched response');
        // Seller warning recorded; reconcile removal clears it.
        $warning = get_option(MissingRowSelfHeal::WARNING_OPTION, []);
        self::assertSame(1, $warning['total'] ?? null);
        MissingRowSelfHeal::clearWarningRows([42]);
        $warning = get_option(MissingRowSelfHeal::WARNING_OPTION, []);
        self::assertSame(0, $warning['total'] ?? null);
        self::assertSame([], $warning['rows'] ?? null);
    }

    public function testWiringSourcesAreConnected(): void
    {
        $wiring = (string) file_get_contents(__DIR__
            . '/../../wp-content/plugins/jaamstore-core/src/Catalog/CatalogWiring.php');
        self::assertStringContainsString('BrandLanding::register()', $wiring);
        self::assertStringContainsString('new MissingRowSelfHeal(', $wiring);
        self::assertStringContainsString(
            'MissingRowSelfHeal::wpdbCandidates($wpdb)', $wiring);
        $reconciler = (string) file_get_contents(__DIR__
            . '/../../wp-content/plugins/jaamstore-core/src/Catalog/SelfHealReconciler.php');
        self::assertStringContainsString(
            'MissingRowSelfHeal::clearWarningRows($healedIds)', $reconciler);
    }

    public function testCacheCleanupPersistsReportWithRanAt(): void
    {
        $wpdb = new class {
            public string $prefix = 'wp_';
            public string $options = 'wp_options';
            public function query(string $sql): int
            {
                return 0;
            }
            public function get_row(string $sql): object
            {
                return (object) ['entries' => 3, 'bytes' => 1234];
            }
            public function get_var(string $sql): int
            {
                return 2;
            }
            public function prepare(string $sql, mixed ...$args): string
            {
                return $sql;
            }
        };
        // CacheWpStore purge path needs get_col-free surface; the
        // fake query() returns 0 for every DELETE.
        $report = (new CacheCleanup($wpdb))->run();
        $stored = get_option(CacheCleanup::REPORT_OPTION, []);
        self::assertSame($report['ledger_entries'],
            $stored['ledger_entries'] ?? null);
        self::assertSame(1234, $stored['ledger_bytes'] ?? null);
        self::assertGreaterThan(0, (int) ($stored['ran_at'] ?? 0),
            'ran_at persisted for the tools tab');
    }

    public function testRateLimitMappedIpv6BucketsAsIpv4(): void
    {
        self::assertSame('1.2.3.4',
            RateLimit::bucketIp('::ffff:1.2.3.4'));
        self::assertSame('9.9.9.9',
            RateLimit::bucketIp('::ffff:9.9.9.9'),
            'mapped clients never share the ::/64 bucket (R7)');
        self::assertSame('2001:db8:1:2::/64',
            RateLimit::bucketIp('2001:db8:1:2:3:4:5:6'));
    }

    public function testRateLimitSlidingWindowNoBoundaryBurst(): void
    {
        $now = 3600 + 59; // last second of window starting 3600
        $limit = new RateLimit(new RateLimitInMemoryStore(), [],
            static function () use (&$now): int {
                return $now;
            });
        $server = ['REMOTE_ADDR' => '203.0.113.9'];
        for ($i = 0; $i < 60; $i++) {
            self::assertTrue(
                $limit->check('search', $server, null)['allowed']);
        }
        $now = 3660; // boundary: previous window counts in full
        $blocked = $limit->check('search', $server, null);
        self::assertFalse($blocked['allowed'],
            'no 2x burst across the window boundary (R7)');
        self::assertGreaterThan(0, $blocked['retry_after']);
        $now = 3660 + 59; // previous weight ~1/60: room again
        self::assertTrue(
            $limit->check('search', $server, null)['allowed']);
    }

    public function testRateLimitOversizeSessionCreatesNoSessionBucket(): void
    {
        $now = 7200;
        $limit = new RateLimit(new RateLimitInMemoryStore(), [],
            static fn (): int => $now);
        $server = ['REMOTE_ADDR' => '203.0.113.10'];
        // 25 rotating oversize sessions: session limit is 20, so
        // any session bucket would block; IP limit (60) allows.
        for ($i = 0; $i < 25; $i++) {
            self::assertTrue($limit->check('search', $server,
                str_repeat('x', 200) . $i)['allowed']);
        }
    }

    public function testQueryParamsRawListCaps(): void
    {
        $params = new QueryParams(
            ['color' => ['red']], ['mobile' => 10]);
        // 5000 duplicated values: raw cap, clean 400 (R8).
        $huge = implode(',', array_fill(0, 5000, 'red'));
        $result = $params->parseRest(
            ['context' => 'catalog', 'attr_color' => $huge]);
        self::assertFalse($result['ok']);
        self::assertArrayHasKey('attr_color', $result['fields']);
        $result = $params->parseRest(['context' => 'catalog',
            'brand' => implode(',', array_fill(0, 5000, 'apple'))]);
        self::assertFalse($result['ok']);
        self::assertArrayHasKey('brand', $result['fields']);
        $result = $params->parseRest(['context' => 'catalog',
            'attr_storage' => implode(',', array_fill(0, 5000, '256'))]);
        self::assertFalse($result['ok']);
        self::assertArrayHasKey('attr_storage', $result['fields']);
        $result = $params->parseRest(['context' => 'catalog',
            'ids' => implode(',', array_fill(0, 5000, '7'))]);
        self::assertFalse($result['ok']);
        self::assertArrayHasKey('ids', $result['fields']);
        // Legit lists still pass.
        $result = $params->parseRest(['context' => 'catalog',
            'attr_color' => 'red', 'brand' => 'apple,samsung']);
        self::assertTrue($result['ok'], json_encode($result['fields']));
    }

    public function testTermRenameChangesIndexHash(): void
    {
        // Live term-rename-500: same category id/slug, new name.
        // Dedupe hash must change or facet labels/search tokens
        // stay stale forever.
        $builder = new IndexBuilder(new DtoProductAdapter(),
            Normalizer::tokens(...));
        $before = $builder->build(self::product(42));
        $renamed = self::product(42);
        $renamed['categories'][0]['name'] = 'دسته تازه';
        $after = $builder->build($renamed);
        self::assertNotNull($before);
        self::assertNotNull($after);
        self::assertNotSame($before['hash'], $after['hash']);
        $labels = array_column($after['facets'], 'facet_label');
        self::assertContains('دسته تازه', $labels);
    }

    public function testViewSquattingOnTableNameFailsMigration(): void
    {
        // Live mysql-rollback: CREATE TABLE IF NOT EXISTS over a
        // VIEW is a silent no-op; the step must fail, not stamp.
        $wpdb = new class {
            public string $prefix = 'wp_';
            public function query(string $sql): int { return 1; }
            public function prepare(string $sql, mixed ...$args): string
            {
                return $sql;
            }
            public function get_var(string $sql): ?string
            {
                return str_contains($sql, 'information_schema')
                    ? 'VIEW' : null;
            }
            public function get_charset_collate(): string { return ''; }
        };
        self::assertFalse(\JaamStoreCore\Migration\Registry::isBaseTable(
            $wpdb, 'wp_jaam_transient_ledger'));
        self::assertFalse(\JaamStoreCore\Migration\Registry::createTables(
            ['jaam_transient_ledger' => '(id INT) ENGINE=InnoDB'], $wpdb));
    }

    public function testDedupeDoesNotSkipWhenTokensWiped(): void
    {
        // Live table-self-heal: tokens table dropped+recreated
        // empty under an unchanged hash; backfill must rewrite,
        // not dedupe-skip.
        $product = self::product(42);
        $source = new class($product) implements IndexSource {
            public function __construct(private array $p) {}
            public function product(int $productId): ?array
            {
                return 42 === $productId ? $this->p : null;
            }
            public function publishedIdsAfter(int $cursor, int $limit): array
            {
                return $cursor < 42 ? [42] : [];
            }
            public function publishedCount(): int { return 1; }
            public function parentId(int $productId): int { return $productId; }
            public function productIdsForTerm(
                string $taxonomy, int $termId, int $limit = 500): array
            {
                return [];
            }
        };
        $db = new IndexInMemoryDb();
        $writer = new IndexWriter($db, $source,
            new IndexBuilder(new DtoProductAdapter(),
                Normalizer::tokens(...)));
        self::assertSame('written', $writer->indexProduct(42));
        self::assertSame('skipped', $writer->indexProduct(42));
        $db->tokens[42] = []; // dropped+recreated empty
        self::assertSame('written', $writer->indexProduct(42));
        self::assertNotSame([], $db->tokens[42]);
    }
}
