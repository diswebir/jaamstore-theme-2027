<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 3, agent C (metabox/perf): metabox caps /
 * counters / empty states in markup, options read through the
 * WP object cache with write-through invalidation, price-page
 * output row cap with truncation signal, and prune wiring
 * (createPreview + cron maintenance) with bounded deletes and
 * the exact batches_deleted key.
 */

use JaamStore\Admin\Metabox\Product;
use JaamStore\Admin\Metabox\Service;
use JaamStore\Admin\PriceEditor;
use JaamStoreCore\Meta\MetaRegistry;
use JaamStoreCore\Options\OptionsDb;
use JaamStoreCore\Options\OptionsSchema;
use JaamStoreCore\Options\OptionsStore;
use JaamStoreCore\Options\WpdbOptionsDb;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\WooPriceRepository;
use JaamStoreCore\Pricing\WpdbPriceBatchStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r3c_root = dirname(__DIR__, 2);
$jaam_r3c_src = $jaam_r3c_root . '/wp-content/plugins/jaamstore-core/src';
require_once $jaam_r3c_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r3c_src . '/Pricing/PriceHistoryStore.php';
require_once $jaam_r3c_src . '/Options/OptionsDb.php';
foreach (glob($jaam_r3c_src . '/*/*.php') as $jaam_r3c_file) {
    require_once $jaam_r3c_file;
}
foreach ([
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Fields.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Product.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Service.php',
] as $jaam_r3c_file) {
    require_once $jaam_r3c_root . $jaam_r3c_file;
}

/* WP object-cache stubs (guarded; first definition wins). */
if (!function_exists('wp_cache_get')) {
    function wp_cache_get(string $key, string $group = '')
    {
        return $GLOBALS['jaam_r3c_cache'][$group][$key] ?? false;
    }
    function wp_cache_set(string $key, $value, string $group = ''): bool
    {
        $GLOBALS['jaam_r3c_cache'][$group][$key] = $value;
        return true;
    }
    function wp_cache_delete(string $key, string $group = ''): bool
    {
        unset($GLOBALS['jaam_r3c_cache'][$group][$key]);
        return true;
    }
}
if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
    function wc_get_products($args = [])
    {
        $GLOBALS['jaam_d_product_queries'][] = $args;
        $handler = $GLOBALS['jaam_d_products_handler'] ?? null;
        return is_callable($handler)
            ? $handler($args)
            : (object) ['products' => [], 'total' => 0, 'max_num_pages' => 1];
    }
}

/** Recording $wpdb fake: prepare substitutes, query/get_col log. */
final class FixRound3CFakeWpdb
{
    public string $prefix = 'wp_';
    public string $options = 'wp_options';
    /** @var string[] */
    public array $queries = [];
    /** @var array<int,string[]> queued get_col results */
    public array $colQueue = [];
    public ?string $optionValue = null;
    public int $getVarCalls = 0;

    public function prepare(string $query, ...$args): string
    {
        foreach ($args as $arg) {
            $replacement = is_int($arg) ? (string) $arg : "'" . $arg . "'";
            $query = preg_replace('/%[sd]/', $replacement, $query, 1);
        }
        return $query;
    }
    public function query(string $query): int
    {
        $this->queries[] = $query;
        return 0;
    }
    /** @return string[] */
    public function get_col(string $query): array
    {
        $this->queries[] = $query;
        return array_shift($this->colQueue) ?? [];
    }
    /** @return array<int,array<string,mixed>> */
    public function get_results(string $query, $format = null): array
    {
        $this->queries[] = $query;
        return [];
    }
    public function get_var(string $query): ?string
    {
        $this->getVarCalls++;
        $this->queries[] = $query;
        return $this->optionValue;
    }
}

final class FixRound3CFakeOptionsDb implements OptionsDb
{
    public ?string $raw = null;
    public function raw_option(): ?string { return $this->raw; }
    public function cas_update(string $new_raw, ?string $expected_raw): bool
    {
        if ($this->raw !== $expected_raw) {
            return false;
        }
        $this->raw = $new_raw;
        return true;
    }
    public function insert_revision(string $tab, int $user_id, int $revision_number, ?string $raw, string $created_at): int
    {
        return 1;
    }
    public function list_revisions(int $limit): array { return []; }
    public function get_revision(int $id): ?array { return null; }
    public function prune_revisions(int $keep): void {}
    public function transaction(callable $fn): mixed { return $fn(); }
    public function save_import_token(string $token_hash, string $payload_json, int $expires_at): void {}
    public function get_import_token(string $token_hash): ?array { return null; }
    public function update_import_token(string $token_hash, string $payload_json): void {}
}

final class FixRound3CFakeProduct
{
    /** @param int[] $children */
    public function __construct(
        private int $id,
        private string $type = 'simple',
        private array $children = [],
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function is_type(string $type): bool { return $type === $this->type; }
    /** @return int[] */
    public function get_children(): array { return $this->children; }
    public function get_meta(string $key): string { return ''; }
    /** @return int[] */
    public function get_category_ids(): array { return [10]; }
    public function get_name(): string { return 'محصول ' . $this->id; }
    public function get_sku(): string { return 'SKU-' . $this->id; }
    public function get_regular_price(): string { return '1000000'; }
    public function get_sale_price(): string { return ''; }
    public function get_stock_status(): string { return 'instock'; }
    public function get_status(): string { return 'publish'; }
}

final class FixRound3CTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_d_product_queries'] = [];
        unset($GLOBALS['jaam_d_products_handler'], $GLOBALS['wpdb']);
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_r3c_cache'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['jaam_d_products_handler']);
    }

    /* --- Metabox caps / counters / empty states ------------------ */

    public function testMetaboxCapsMirrorRegistry(): void
    {
        self::assertSame(MetaRegistry::definition('_jaam_colors')['max_items'], Product::MAX_COLORS);
        self::assertSame(MetaRegistry::definition('_jaam_custom_specs')['max_items'], Product::MAX_SPECS);
        self::assertSame(MetaRegistry::definition('_jaam_faq_sections')['max_items'], Service::MAX_FAQ_SECTIONS);
        self::assertSame(MetaRegistry::definition('_jaam_terms_items')['max_items'], Service::MAX_TERMS);
        self::assertSame(MetaRegistry::definition('_jaam_trust_badges')['max_items'], Service::MAX_BADGES);
        self::assertSame(MetaRegistry::definition('_jaam_contact_channels')['max_items'], Service::MAX_CHANNELS);
    }

    public function testProductMetaboxEmptyAndCapStates(): void
    {
        $empty = Product::render([]);
        self::assertStringContainsString('data-jaam-max-items="12"', $empty);
        self::assertStringContainsString('data-jaam-max-items="60"', $empty);
        self::assertStringContainsString('هنوز رنگی ثبت نشده است', $empty);
        self::assertStringContainsString('هنوز مشخصه دستی ثبت نشده است', $empty);
        // Empty state visible (no hidden), one blank slot, counter.
        self::assertMatchesRegularExpression(
            '/data-jaam-repeater-empty>هنوز رنگی/', $empty);
        self::assertSame(1, substr_count($empty, '[_jaam_colors][0][name]"'));
        self::assertStringContainsString('۱ از ۱۲', $empty);
        self::assertStringNotContainsString('data-jaam-add disabled', $empty);

        $colors = array_map(
            static fn (int $i): array => ['name' => 'رنگ ' . $i, 'hex' => '#111111'],
            range(1, 12));
        $specs = array_map(
            static fn (int $i): array => ['group' => 'گ', 'key' => 'ک' . $i, 'value' => 'م'],
            range(1, 60));
        $full = Product::render(['_jaam_colors' => $colors, '_jaam_custom_specs' => $specs]);
        // At the cap: no extra blank row, add disabled, counter full.
        self::assertSame(12, substr_count($full, '[name]"'));
        self::assertSame(60, substr_count($full, '[key]"'));
        self::assertSame(2, substr_count($full, 'data-jaam-add disabled'));
        self::assertStringContainsString('۱۲ از ۱۲', $full);
        self::assertStringContainsString('۶۰ از ۶۰', $full);
        self::assertMatchesRegularExpression(
            '/data-jaam-repeater-empty hidden>هنوز رنگی/', $full);
    }

    public function testServiceMetaboxCapsAndEmptyStates(): void
    {
        $faqEmpty = Service::render('template-faq.php', [], false);
        self::assertStringContainsString('data-jaam-max-items="12"', $faqEmpty);
        self::assertStringContainsString('data-jaam-max-items="30"', $faqEmpty);
        self::assertStringContainsString('هنوز بخش سوالی ثبت نشده است', $faqEmpty);
        self::assertStringContainsString('هنوز پرسشی در این بخش نیست', $faqEmpty);

        $items = array_map(
            static fn (int $i): array => ['question' => 'پ' . $i, 'answer' => 'پاسخ'],
            range(1, 30));
        $faqFull = Service::render('template-faq.php', [
            '_jaam_faq_sections' => [['title' => 'بخش', 'items' => $items]],
        ], false);
        self::assertSame(30, substr_count($faqFull, '[question]"'));
        self::assertStringContainsString('۳۰ از ۳۰', $faqFull);
        self::assertStringContainsString('data-jaam-add disabled', $faqFull);

        $sections = array_map(
            static fn (int $i): array => ['title' => 'ب' . $i, 'items' => []],
            range(1, 12));
        $faqSections = Service::render('template-faq.php', [
            '_jaam_faq_sections' => $sections,
        ], false);
        self::assertStringContainsString('۱۲ از ۱۲', $faqSections);

        $badges = array_map(
            static fn (int $i): array => ['provider' => 'enamad', 'id' => (string) $i,
                'url' => 'https://enamad.ir/' . $i, 'image_id' => 0],
            range(1, 6));
        $licenses = Service::render('template-licenses.php', [
            '_jaam_trust_badges' => $badges,
        ], false);
        self::assertStringContainsString('data-jaam-max-items="6"', $licenses);
        self::assertStringContainsString('۶ از ۶', $licenses);
        self::assertStringContainsString('data-jaam-add disabled', $licenses);
        self::assertSame(6, substr_count($licenses, '[provider]"'));

        $terms = array_map(
            static fn (int $i): array => ['title' => 'بند ' . $i, 'body' => 'متن'],
            range(1, 60));
        $termsHtml = Service::render('template-terms.php', [
            '_jaam_terms_items' => $terms,
        ], false);
        self::assertStringContainsString('۶۰ از ۶۰', $termsHtml);
        self::assertSame(60, substr_count($termsHtml, '[title]"'));

        $channels = array_map(
            static fn (int $i): array => ['label' => 'شعبه ' . $i,
                'url' => 'https://example.test/' . $i, 'note' => ''],
            range(1, 12));
        $contact = Service::render('template-contact.php', [
            '_jaam_contact_channels' => $channels,
        ], false);
        self::assertStringContainsString('۱۲ از ۱۲', $contact);
        self::assertSame(12, substr_count($contact, '[label]"'));
    }

    /* --- Options via WP cache ------------------------------------ */

    public function testRawOptionReadsThroughWpCache(): void
    {
        $wpdb = new FixRound3CFakeWpdb();
        $wpdb->optionValue = '{"from":"db"}';
        $GLOBALS['wpdb'] = $wpdb;
        $GLOBALS['jaam_test_options'][OptionsSchema::OPTION_NAME] = '{"from":"cache"}';

        // Production construction: get_option (object cache), no SELECT.
        $db = new WpdbOptionsDb();
        self::assertSame('{"from":"cache"}', $db->raw_option());
        self::assertSame(0, $wpdb->getVarCalls);

        // Absent row: null, still no SELECT.
        $GLOBALS['jaam_test_options'] = [];
        self::assertNull($db->raw_option());
        self::assertSame(0, $wpdb->getVarCalls);

        // Injected $wpdb (unit seam): direct query, exact raw bytes.
        $injected = new WpdbOptionsDb($wpdb);
        self::assertSame('{"from":"db"}', $injected->raw_option());
        self::assertSame(1, $wpdb->getVarCalls);
    }

    public function testSaveWritesThroughCacheWithoutAlloptionsFlush(): void
    {
        $GLOBALS['jaam_r3c_cache']['options'] = [
            'alloptions' => ['blogname' => 'جم استور'],
            'notoptions' => [OptionsSchema::OPTION_NAME => true],
        ];
        $store = new OptionsStore(new FixRound3CFakeOptionsDb(), null,
            static fn (): int => 1_700_000_000);
        $result = $store->save_tab('identity', ['brand_name' => 'جم استور'],
            $store->revision_token(), 7, ['can_manage_options' => true]);
        self::assertTrue($result['ok'], json_encode($result));

        $cache = $GLOBALS['jaam_r3c_cache']['options'];
        // Fresh raw value is cached for the next get_option hit.
        self::assertIsString($cache[OptionsSchema::OPTION_NAME] ?? null);
        self::assertStringContainsString('جم استور', $cache[OptionsSchema::OPTION_NAME]);
        // First-write row leaves notoptions; alloptions untouched
        // (autoload=no row must not force a full reload).
        self::assertArrayNotHasKey(OptionsSchema::OPTION_NAME, $cache['notoptions']);
        self::assertSame(['blogname' => 'جم استور'], $cache['alloptions']);
    }

    /* --- Price page row cap -------------------------------------- */

    public function testPricePageRowCapTruncatesWithSignal(): void
    {
        $parents = [];
        $children = [];
        foreach ([1, 2, 3] as $parentId) {
            $ids = range($parentId * 1000 + 1, $parentId * 1000 + 100);
            $parents[] = new FixRound3CFakeProduct($parentId, 'variable', $ids);
            foreach ($ids as $id) {
                $children[$id] = new FixRound3CFakeProduct($id, 'variation');
            }
        }
        $GLOBALS['jaam_d_products_handler'] = static function (array $args) use ($parents, $children) {
            if (($args['type'] ?? null) === 'variation') {
                return array_values(array_intersect_key(
                    $children, array_flip($args['include'] ?? [])));
            }
            return (object) ['products' => $parents, 'total' => 3, 'max_num_pages' => 1];
        };

        $page = WooPriceRepository::rowsPage(1, 50);
        self::assertSame(WooPriceRepository::ROW_CAP, count($page['rows']));
        self::assertTrue($page['truncated']);
        self::assertSame(100, $page['omitted_rows']);
        self::assertSame(WooPriceRepository::ROW_CAP, $page['row_cap']);
        // The variation include query is cap-sized, not 300.
        $variationQuery = $GLOBALS['jaam_d_product_queries'][1];
        self::assertCount(WooPriceRepository::ROW_CAP, $variationQuery['include']);
        self::assertSame(WooPriceRepository::ROW_CAP, $variationQuery['limit']);

        // Editor surfaces the truncation honestly.
        $html = PriceEditor::html($page, [], null);
        self::assertStringContainsString('به سقف ۲۰۰ ردیف رسیده', $html);
        self::assertStringContainsString('۱۰۰ ردیف (متغیر)', $html);
        self::assertStringContainsString('محصول والد', $html);

        // Full scan opts out: CSV/SKU still see every row.
        $all = WooPriceRepository::rows();
        self::assertCount(300, $all);
    }

    /* --- Prune wiring + bounded deletes -------------------------- */

    /** @return array<string,mixed> */
    private function batchRow(string $id, string $status, int $created, array $items = []): array
    {
        return ['batch_id' => $id, 'parent_batch_id' => null, 'actor_id' => 7,
            'source' => 'grid', 'status' => $status, 'apply_token_hash' => 'x',
            'token_expires_at' => $created + 900, 'snapshot_hash' => '',
            'items' => $items, 'report' => [], 'created_at' => $created,
            'applied_at' => 'applied' === $status ? $created : null,
            'claimed_at' => null];
    }

    public function testCreatePreviewPrunesExpiredPreviews(): void
    {
        $now = 2_000_000;
        $store = new InMemoryPriceBatchStore();
        $store->save($this->batchRow('pb_expired', 'preview', $now - BulkPriceBatch::TOKEN_TTL - 10));
        $store->save($this->batchRow('pb_fresh', 'preview', $now - 60));
        $batch = new BulkPriceBatch($store, static fn (): int => $now);
        $issued = $batch->createPreview(['rows' => [], 'counts' => []], 7);
        self::assertNull($store->get('pb_expired'), 'createPreview must prune expired previews');
        self::assertNotNull($store->get('pb_fresh'));
        self::assertNotNull($store->get($issued['batch_id']));
    }

    public function testPruneRetentionExactKeyAndHeldExempt(): void
    {
        $now = 2_000_000;
        $store = new InMemoryPriceBatchStore();
        $old = $now - BulkPriceBatch::RETENTION - 100;
        $store->save($this->batchRow('pb_old', 'applied', $old));
        $store->save($this->batchRow('pb_held', 'applied', $old,
            [['id' => 1, 'status' => 'held']]));
        $batch = new BulkPriceBatch($store, static fn (): int => $now);
        $pruned = $batch->pruneRetention();
        self::assertSame(
            ['previews_pruned_before', 'batches_deleted'],
            array_keys($pruned));
        self::assertSame(1, $pruned['batches_deleted']);
        self::assertNull($store->get('pb_old'));
        self::assertNotNull($store->get('pb_held'), 'held rows are never pruned');
    }

    public function testWpdbPruneDeletesAreBoundedChunks(): void
    {
        $wpdb = new FixRound3CFakeWpdb();
        $store = new WpdbPriceBatchStore($wpdb);

        // Expired previews: one chunk only, even when full.
        // Chunk magnitude is HARD-PINNED with literals (fix
        // round 4, QA mutation 9): building the fixture and the
        // expected LIMIT from PRUNE_CHUNK itself let a
        // 100 -> 100000 mutation stay green. 100 batches/chunk
        // and 5 retention chunks are the audited magnitudes;
        // changing them must edit this test on purpose.
        self::assertSame(100, WpdbPriceBatchStore::PRUNE_CHUNK);
        self::assertSame(5, WpdbPriceBatchStore::PRUNE_RETENTION_CHUNKS);
        $wpdb->colQueue = [array_map(
            static fn (int $i): string => 'pb_' . $i, range(1, 100))];
        $store->pruneExpiredPreviews(123456);
        $selects = array_filter($wpdb->queries,
            static fn (string $q): bool => str_starts_with($q, 'SELECT batch_id'));
        self::assertCount(1, $selects, 'createPreview prune = one bounded chunk');
        self::assertStringContainsString(
            'LIMIT 100', implode("\n", $selects));
        foreach ($wpdb->queries as $query) {
            if (str_starts_with($query, 'DELETE')) {
                self::assertTrue(
                    str_contains($query, 'IN (') || str_contains($query, 'LIMIT'),
                    'every prune DELETE is bounded: ' . $query);
            }
        }

        // Retention: chunk budget caps the loop (literal 5).
        $wpdb->queries = [];
        $wpdb->colQueue = array_fill(0, 10, array_map(
            static fn (int $i): string => 'pb_r' . $i, range(1, 100)));
        $store->pruneBatches(['applied', 'rolled_back'], 123456);
        $selects = array_filter($wpdb->queries,
            static fn (string $q): bool => str_starts_with($q, 'SELECT batch_id'));
        self::assertCount(5, $selects);
        foreach ($selects as $select) {
            self::assertStringContainsString('LIMIT 100', $select);
        }
    }

    public function testMaintenanceCronWiresAllPrunesBounded(): void
    {
        $wpdb = new FixRound3CFakeWpdb();
        $GLOBALS['wpdb'] = $wpdb;
        PricingHooks::maintenance();
        $all = implode("\n", $wpdb->queries);
        // Expired previews + retention batches (select-then-delete).
        self::assertStringContainsString("status = 'preview'", $all);
        self::assertStringContainsString("status IN ('applied','rolled_back','rollback_blocked','rollback_abandoned')", $all);
        self::assertStringContainsString('COALESCE(blocked_at, applied_at, created_at)', $all);
        self::assertStringContainsString('jaam_price_batches', $all);
        // History + audit prunes, both LIMIT-bounded.
        self::assertMatchesRegularExpression(
            '/DELETE FROM wp_jaam_price_history .*LIMIT 1000/s', $all);
        self::assertMatchesRegularExpression(
            '/DELETE FROM wp_jaam_product_name_history .*LIMIT 1000/s', $all);
        self::assertMatchesRegularExpression(
            '/DELETE FROM wp_jaam_\w*audit\w* .*LIMIT 1000/s', $all);
    }
}
