<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 2, agent D (QA): direct unit tests for the
 * paths audit round 2 found untested —
 *  - OptionsStore::blocked() (mutation 409->200 stayed green):
 *    every write surface refuses with status 409 + code
 *    schema_version_incompatible and stored data untouched;
 *    rollback to a healthy revision stays the recovery path,
 *    rollback to a blocked revision is refused the same way.
 *  - PricingHooks: hook registration (names + priorities vs Woo),
 *    coupon pre/post/REST guards, single-price guard surfaces
 *    (meta/variation/quick/bulk/REST), aggregate message, admin
 *    notice, handler gate (nonce/capability) via preview handler.
 *  - WooPriceRepository: rowsPage pagination/filters/variation
 *    expansion, rows() bounded scan, rowsByIds/currentRow,
 *    skuMap duplicate detection, write() verification and
 *    manage_stock honesty.
 * Woo/WP functions are stubbed behind globals; defaults mimic
 * "Woo absent" (empty catalog) so other suites are unaffected.
 */

use JaamStoreCore\Options\ImportExport;
use JaamStoreCore\Options\OptionsDb;
use JaamStoreCore\Options\OptionsSchema;
use JaamStoreCore\Options\OptionsStore;
use JaamStoreCore\Pricing\CouponCapGuard;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\WooPriceRepository;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
foreach ([
    '/Support/ErrorMessages.php', '/Options/Grapheme.php',
    '/Roles/AuditLog.php', '/Options/OptionsSchema.php',
    '/Options/OptionsValidator.php', '/Options/OptionsDecoder.php',
    '/Options/OptionsDb.php', '/Options/ContactChangeGuard.php',
    '/Options/OptionsStore.php', '/Options/ImportExport.php',
    '/Pricing/PriceMath.php', '/Pricing/CouponCapGuard.php',
    '/Pricing/BulkPriceEditor.php', '/Pricing/PriceBatchStore.php',
    '/Pricing/InMemoryPriceBatchStore.php', '/Pricing/BulkPriceBatch.php',
    '/Pricing/PriceCsv.php', '/Pricing/PriceDraft.php',
    '/Pricing/PriceHistoryStore.php', '/Pricing/InMemoryPriceHistoryStore.php',
    '/Pricing/WpdbPriceHistoryStore.php', '/Pricing/PriceHistory.php',
    '/Pricing/SubstituteProductGuard.php', '/Pricing/SkuGovernance.php',
    '/Pricing/WooPriceRepository.php', '/Pricing/PricingHooks.php',
] as $file) {
    require_once $src . $file;
}

/* --- Woo/WP stubs (guarded; global-driven, empty by default) --- */
if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
    function wc_get_products($args = [])
    {
        $GLOBALS['jaam_d_product_queries'][] = $args;
        $handler = $GLOBALS['jaam_d_products_handler'] ?? null;
        if (is_callable($handler)) {
            return $handler($args);
        }
        return (object) ['products' => [], 'total' => 0, 'max_num_pages' => 1];
    }
}
if (!function_exists('get_term')) {
    function get_term($id, $taxonomy = '')
    {
        return $GLOBALS['jaam_test_terms_tax'][$taxonomy . ':' . (int) $id]
            ?? $GLOBALS['jaam_d_terms'][(int) $id] ?? null;
    }
}
if (!function_exists('update_post_meta')) {
    function update_post_meta($id, $key, $value)
    {
        $GLOBALS['jaam_test_post_meta'][(int) $id][$key] = $value;
        return true;
    }
    function wp_update_post($data)
    {
        $GLOBALS['jaam_d_post_updates'][] = $data;
        return (int) ($data['ID'] ?? 0);
    }
    function get_post_time($format, $gmt, $post)
    {
        return $GLOBALS['jaam_d_post_time'] ?? time();
    }
}

final class FixRound2DFakeDb implements OptionsDb
{
    public ?string $raw = null;
    /** @var array<int,array<string,mixed>> */
    public array $revisions = [];
    /** @var array<string,string> */
    public array $tokens = [];

    public function raw_option(): ?string
    {
        return $this->raw;
    }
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
        $id = count($this->revisions) + 1;
        $this->revisions[$id] = ['id' => $id, 'tab' => $tab,
            'revision_number' => $revision_number, 'option_value' => $raw,
            'created_at' => $created_at];
        return $id;
    }
    public function list_revisions(int $limit): array
    {
        return array_slice(array_reverse($this->revisions), 0, $limit);
    }
    public function get_revision(int $id): ?array
    {
        return $this->revisions[$id] ?? null;
    }
    public function prune_revisions(int $keep): void
    {
        while (count($this->revisions) > $keep) {
            unset($this->revisions[array_key_first($this->revisions)]);
        }
    }
    public function transaction(callable $fn): mixed
    {
        return $fn();
    }
    public function save_import_token(string $token_hash, string $payload_json, int $expires_at): void
    {
        $this->tokens[$token_hash] = $payload_json;
    }
    public function get_import_token(string $token_hash): ?array
    {
        $decoded = isset($this->tokens[$token_hash])
            ? json_decode($this->tokens[$token_hash], true) : null;
        return is_array($decoded) ? $decoded : null;
    }
    public function update_import_token(string $token_hash, string $payload_json): void
    {
        $this->tokens[$token_hash] = $payload_json;
    }
}

final class FixRound2DFakeProduct
{
    public bool $saved = false;
    /** @var array<string,mixed> */
    public array $meta = [];
    /** @var int[] */
    public array $children = [];
    /** @var int[] */
    public array $categoryIds = [];
    public ?string $saleFrom = '2026-01-01';
    public ?string $saleTo = '2026-01-02';
    public bool $ignoreWrites = false;

    public function __construct(
        public int $id,
        public string $name = 'محصول',
        public string $sku = '',
        public string $regular = '',
        public string $sale = '',
        public string $stockStatus = 'instock',
        public bool $manageStock = false,
        public ?int $stockQty = null,
        public string $type = 'simple',
        public int $parentId = 0,
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_parent_id(): int { return $this->parentId; }
    public function get_name(): string { return $this->name; }
    public function get_sku(): string { return $this->sku; }
    public function get_regular_price(): string { return $this->regular; }
    public function get_sale_price(): string { return $this->sale; }
    public function get_stock_status(): string { return $this->stockStatus; }
    public function get_manage_stock(): bool { return $this->manageStock; }
    public function get_stock_quantity(): ?int { return $this->stockQty; }
    public function get_status(): string { return 'publish'; }
    public function get_meta(string $key) { return $this->meta[$key] ?? ''; }
    public function get_category_ids(): array { return $this->categoryIds; }
    public function is_type(string $type): bool { return $this->type === $type; }
    public function get_children(): array { return $this->children; }
    public function get_date_modified() { return new DateTimeImmutable('@1700000000'); }
    public function set_regular_price(string $v): void { if (!$this->ignoreWrites) $this->regular = $v; }
    public function set_sale_price(string $v): void { if (!$this->ignoreWrites) $this->sale = $v; }
    public function set_stock_status(string $v): void { if (!$this->ignoreWrites) $this->stockStatus = $v; }
    public function set_stock_quantity(int $v): void { $this->stockQty = $v; }
    public function set_backorders(string $v): void { $this->meta['_backorders'] = $v; }
    public function set_date_on_sale_from($v): void { $this->saleFrom = $v; }
    public function set_date_on_sale_to($v): void { $this->saleTo = $v; }
    public function save(): int { $this->saved = true; return $this->id; }
}

final class FixRound2DTest extends TestCase
{
    /** @var array<int,array{0:string,1:int,2:array,3:string,4:int}> */
    private array $audit = [];

    protected function setUp(): void
    {
        $_POST = [];
        $_GET = [];
        $_REQUEST = [];
        $_FILES = [];
        unset($GLOBALS['wpdb']);
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_d_product_queries'] = [];
        $GLOBALS['jaam_d_products_handler'] = null;
        $GLOBALS['jaam_d_terms'] = [];
        $GLOBALS['jaam_d_post_updates'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        // T56: seller cap derives from an admin percent coupon;
        // seed one at 30% (get_posts meta stub returns ids 7,9).
        $GLOBALS['jaam_test_post_meta'][7] = [
            'discount_type' => 'percent', 'coupon_amount' => '30',
        ];
        $GLOBALS['jaam_test_post_fields'] = [7 => ['post_author' => 1]];
        $GLOBALS['jaam_test_user_caps'] = [1 => ['manage_options']];
        CouponCapGuard::resetCapCache();
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_aggregate_cap_rejected'] = false;
        $this->setCaps([]);
        $this->audit = [];
        AuditLog::setWriterForTests(
            function (string $e, int $a, array $d, string $t = '', int $id = 0): bool {
                $this->audit[] = [$e, $a, $d, $t, $id];
                return true;
            }
        );
    }

    protected function tearDown(): void
    {
        CouponCapGuard::resetCapCache();
        AuditLog::setWriterForTests(null);
        $this->setCaps([]);
        $_POST = [];
        $_REQUEST = [];
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_d_products_handler'] = null;
        $GLOBALS['jaam_aggregate_cap_rejected'] = false;
    }

    /** @param string[] $caps */
    private function setCaps(array $caps): void
    {
        // Whichever suite's current_user_can stub loaded first.
        $GLOBALS['jaam_a_caps'] = $caps;
        $GLOBALS['jaam_panel_test_caps'] = $caps;
        $GLOBALS['jaam_c_test_caps'] = $caps;
        $GLOBALS['jaam_c_test_user_id'] = 7;
        $GLOBALS['jaam_b_user_id'] = 7;
    }

    private function auditEvents(): array
    {
        return array_map(static fn (array $r): string => $r[0], $this->audit);
    }

    /* ---------------- blocked() paths ---------------- */

    private function blockedStore(string $raw): array
    {
        $db = new FixRound2DFakeDb();
        $db->raw = $raw;
        return [$db, new OptionsStore($db)];
    }

    public function testBlockedSchemaMismatchRefusesEveryWriteSurface(): void
    {
        $raw = (string) json_encode(['schema_version' => 99, 'revision' => 7,
            'values' => ['brand_name' => 'OLD-DATA']]);
        [$db, $store] = $this->blockedStore($raw);
        $token = $store->revision_token();
        $ctx = ['can_manage_options' => true];

        $results = [
            'save_tab' => $store->save_tab('identity', ['brand_name' => 'جدید'], $token, 7, $ctx),
            'replace_all' => $store->replace_all(OptionsSchema::defaults(), $token, 7, 'tools'),
            'reset_tab' => $store->reset_tab('identity', 7, $token, $ctx),
        ];
        $ie = new ImportExport($store);
        $results['export'] = $ie->export(7);
        $results['dry_run'] = $ie->dry_run(
            (string) json_encode(['schema_version' => OptionsSchema::SCHEMA_VERSION,
                'values' => OptionsSchema::defaults()]), 7);

        foreach ($results as $surface => $r) {
            self::assertFalse($r['ok'], $surface);
            // The exact contract the round-2 mutation broke:
            self::assertSame(409, $r['status'], $surface . ' status');
            self::assertSame('schema_version_incompatible', $r['code'], $surface . ' code');
        }
        self::assertSame(99, $results['save_tab']['schema_version']);
        self::assertSame($raw, $db->raw, 'stored data untouched');
        self::assertSame([], $db->revisions, 'no revision written');
        self::assertSame([], $db->tokens, 'no import token issued');

        // reset_all is the one audited escape hatch (fix round 2,
        // architect B3): defaults land only after the blocked raw
        // is preserved verbatim as a revision row.
        $escape = $store->reset_all(7, $token, $ctx);
        self::assertTrue($escape['ok'], json_encode($escape, JSON_UNESCAPED_UNICODE));
        $preserved = array_column($db->revisions, 'option_value');
        self::assertContains($raw, $preserved, 'blocked raw preserved');
        $decoded = json_decode((string) $db->raw, true);
        self::assertSame(OptionsSchema::SCHEMA_VERSION, $decoded['schema_version']);
    }

    public function testBlockedCorruptRootRefusesWithSameContract(): void
    {
        [$db, $store] = $this->blockedStore('{corrupt');
        $r = $store->save_tab('identity', ['brand_name' => 'جدید'],
            $store->revision_token(), 7, ['can_manage_options' => true]);
        self::assertFalse($r['ok']);
        self::assertSame(409, $r['status']);
        self::assertSame('schema_version_incompatible', $r['code']);
        self::assertSame('{corrupt', $db->raw);
        $export = (new ImportExport($store))->export(7);
        self::assertSame(409, $export['status']);
        self::assertSame('schema_version_incompatible', $export['code']);
    }

    public function testBlockedRollbackToHealthyRevisionIsRecoveryPath(): void
    {
        $raw = (string) json_encode(['schema_version' => 99, 'revision' => 7,
            'values' => ['brand_name' => 'OLD-DATA']]);
        [$db, $store] = $this->blockedStore($raw);
        $healthy = (string) json_encode([
            'schema_version' => OptionsSchema::SCHEMA_VERSION, 'revision' => 6,
            'values' => array_merge(OptionsSchema::defaults(),
                ['brand_name' => 'جم استور'])]);
        $db->revisions[1] = ['id' => 1, 'tab' => 'identity',
            'revision_number' => 6, 'option_value' => $healthy,
            'created_at' => '2026-12-17 00:00:00'];
        $r = $store->rollback(1, 7, $store->revision_token(),
            ['can_manage_options' => true]);
        self::assertTrue($r['ok'], json_encode($r, JSON_UNESCAPED_UNICODE));
        self::assertStringContainsString('جم استور', (string) $db->raw);
        // After recovery the store accepts writes again.
        $store2 = new OptionsStore($db);
        $r2 = $store2->save_tab('identity', ['brand_name' => 'نام تازه'],
            $store2->revision_token(), 7, ['can_manage_options' => true]);
        self::assertTrue($r2['ok'], json_encode($r2, JSON_UNESCAPED_UNICODE));
    }

    public function testBlockedRollbackToBlockedRevisionRefused(): void
    {
        $healthy = (string) json_encode([
            'schema_version' => OptionsSchema::SCHEMA_VERSION, 'revision' => 3,
            'values' => OptionsSchema::defaults()]);
        [$db, $store] = $this->blockedStore($healthy);
        $db->revisions[1] = ['id' => 1, 'tab' => 'identity',
            'revision_number' => 2,
            'option_value' => (string) json_encode(['schema_version' => 42,
                'revision' => 2, 'values' => []]),
            'created_at' => '2026-12-17 00:00:00'];
        $r = $store->rollback(1, 7, $store->revision_token(),
            ['can_manage_options' => true]);
        self::assertFalse($r['ok']);
        self::assertSame(409, $r['status']);
        self::assertSame('schema_version_incompatible', $r['code']);
        self::assertSame(42, $r['schema_version']);
        self::assertSame($healthy, $db->raw);
    }

    /* ---------------- WooPriceRepository ---------------- */

    private function addProduct(FixRound2DFakeProduct $p): FixRound2DFakeProduct
    {
        $GLOBALS['jaam_d_products'][$p->id] = $p;
        return $p;
    }

    public function testRepositoryRowsPagePaginationFiltersAndVariationExpansion(): void
    {
        $simple = $this->addProduct(new FixRound2DFakeProduct(
            1, 'آیفون', 'SKU-1', '1000000', '900000', 'instock'));
        $simple->categoryIds = [11];
        $parent = $this->addProduct(new FixRound2DFakeProduct(
            2, 'متغیر', 'SKU-2', '', '', 'instock', false, null, 'variable'));
        $parent->children = [21, 22];
        $parent->categoryIds = [12];
        $parent->meta['_jaam_price_mode'] = 'inquiry';
        $this->addProduct(new FixRound2DFakeProduct(
            21, 'متغیر الف', 'SKU-2A', '500000', '', 'outofstock', true, 0, 'variation', 2));
        $this->addProduct(new FixRound2DFakeProduct(
            22, 'متغیر ب', 'SKU-2B', '600000', '550000', 'instock', false, null, 'variation', 2));
        $GLOBALS['jaam_d_terms'][12] = (object) ['slug' => 'phones'];
        $GLOBALS['jaam_d_products_handler'] = static function (array $args) {
            if (($args['type'] ?? null) === 'variation') {
                return array_map(
                    static fn (int $id) => $GLOBALS['jaam_d_products'][$id],
                    $args['include']);
            }
            return (object) ['products' => [
                $GLOBALS['jaam_d_products'][1], $GLOBALS['jaam_d_products'][2],
            ], 'total' => 2, 'max_num_pages' => 3];
        };

        $page = WooPriceRepository::rowsPage(2, 500, [
            'search' => 'آیفون', 'stock_status' => 'instock', 'category_id' => 12]);
        self::assertSame(2, $page['total']);
        self::assertSame(2, $page['page']);
        self::assertSame(3, $page['pages']);
        $query = $GLOBALS['jaam_d_product_queries'][0];
        self::assertSame(200, $query['limit'], 'per-page clamped, never -1');
        self::assertSame(2, $query['page']);
        self::assertTrue($query['paginate']);
        self::assertSame('آیفون', $query['s']);
        self::assertSame('instock', $query['stock_status']);
        self::assertSame(['phones'], $query['category']);
        // Variable parent expands to variation rows only.
        self::assertSame([1, 21, 22], array_column($page['rows'], 'id'));
        $var = $page['rows'][1];
        self::assertSame('variation', $var['type']);
        self::assertSame(2, $var['parent_id']);
        self::assertSame([12], $var['category_ids']);
        self::assertTrue($var['inquiry'], 'inquiry inherited from parent');
        self::assertSame(500000, $var['regular_price']);
        self::assertNull($var['sale_price']);
        // No $wpdb: baseline seeds from current price.
        self::assertSame(500000, $var['baseline_regular']);
        self::assertNull($var['baseline_sale']);
        self::assertSame(1000000, $page['rows'][0]['baseline_regular']);
    }

    public function testRepositoryRowsBoundedScanAndRowsByIds(): void
    {
        $this->addProduct(new FixRound2DFakeProduct(1, 'الف', 'A-1', '100', ''));
        $this->addProduct(new FixRound2DFakeProduct(2, 'ب', 'B-2', '200', '150'));
        $calls = 0;
        $GLOBALS['jaam_d_products_handler'] = static function (array $args) use (&$calls) {
            $calls++;
            // Fix round 4 (C): rowsByIds batches via include.
            if (isset($args['include'])) {
                return array_values(array_filter(array_map(
                    static fn (int $id) => $GLOBALS['jaam_d_products'][$id] ?? null,
                    $args['include'])));
            }
            $id = (int) $args['page'];
            return (object) ['products' => [$GLOBALS['jaam_d_products'][$id]],
                'total' => 2, 'max_num_pages' => 2];
        };
        $rows = WooPriceRepository::rows();
        self::assertSame([1, 2], array_column($rows, 'id'));
        self::assertSame(2, $calls, 'scan stops at last page');

        $byIds = WooPriceRepository::rowsByIds([2, 2, 999, 1]);
        self::assertSame([2, 1], array_column($byIds, 'id'),
            'deduped, missing ids skipped');
        self::assertNull(WooPriceRepository::currentRow(999));
    }

    public function testRepositoryCurrentRowVariationInheritsParentFlags(): void
    {
        $parent = $this->addProduct(new FixRound2DFakeProduct(
            5, 'پدر', 'P-5', '', '', 'instock', false, null, 'variable'));
        $parent->categoryIds = [7, 8];
        $parent->meta['_jaam_price_mode'] = 'inquiry';
        $this->addProduct(new FixRound2DFakeProduct(
            51, 'فرزند', 'P-5A', '700000', '', 'onbackorder', true, 3, 'variation', 5));
        $row = WooPriceRepository::currentRow(51);
        self::assertSame('variation', $row['type']);
        self::assertSame(5, $row['parent_id']);
        self::assertSame([7, 8], $row['category_ids']);
        self::assertTrue($row['inquiry']);
        self::assertTrue($row['manage_stock']);
        self::assertSame(1700000000, $row['updated_at']);
    }

    public function testRepositorySkuMapExcludesDuplicates(): void
    {
        $this->addProduct(new FixRound2DFakeProduct(1, 'الف', 'SKU-1', '100', ''));
        $this->addProduct(new FixRound2DFakeProduct(2, 'ب', ' sku-1 ', '200', ''));
        $this->addProduct(new FixRound2DFakeProduct(3, 'ج', 'SKU-3', '300', ''));
        $this->addProduct(new FixRound2DFakeProduct(4, 'د', '', '400', ''));
        $GLOBALS['jaam_d_products_handler'] = static fn (array $args) => (object) [
            'products' => array_values($GLOBALS['jaam_d_products']),
            'total' => 4, 'max_num_pages' => 1];
        $map = WooPriceRepository::skuMap();
        self::assertSame(['SKU-3' => 3], $map['map'],
            'duplicate SKU never resolves to last product');
        self::assertSame(['sku-1'], $map['duplicates']);
    }

    public function testRepositoryWriteVerifiesAndManageStockHonesty(): void
    {
        $p = $this->addProduct(new FixRound2DFakeProduct(
            1, 'الف', 'A-1', '1000000', '900000', 'instock', true, 5));
        self::assertTrue(WooPriceRepository::write([
            'id' => 1, 'new_regular' => 1100000, 'new_sale' => null,
            'new_stock_status' => 'outofstock']));
        self::assertSame('1100000', $p->regular);
        self::assertSame('', $p->sale);
        self::assertNull($p->saleFrom, 'sale dates cleared with discount');
        self::assertNull($p->saleTo);
        self::assertSame(0, $p->stockQty, 'outofstock zeroes quantity');
        self::assertSame('outofstock', $p->stockStatus);
        self::assertTrue($p->saved);

        // Cannot invent stock: instock with zero quantity fails.
        self::assertFalse(WooPriceRepository::write([
            'id' => 1, 'new_regular' => 1100000, 'new_sale' => null,
            'new_stock_status' => 'instock']));

        // onbackorder sets backorders + zero quantity.
        self::assertTrue(WooPriceRepository::write([
            'id' => 1, 'new_regular' => 1100000, 'new_sale' => 1000000,
            'new_stock_status' => 'onbackorder']));
        self::assertSame('yes', $p->meta['_backorders']);
        self::assertSame('onbackorder', $p->stockStatus);

        // Write that does not land is reported as failure.
        $p->ignoreWrites = true;
        self::assertFalse(WooPriceRepository::write([
            'id' => 1, 'new_regular' => 2000000, 'new_sale' => null,
            'new_stock_status' => '']));
        self::assertFalse(WooPriceRepository::write([
            'id' => 999, 'new_regular' => 1, 'new_sale' => null,
            'new_stock_status' => '']));
    }

    /* ---------------- PricingHooks ---------------- */

    public function testPricingHooksRegisterNamesAndPriorities(): void
    {
        $GLOBALS['jaam_a_hooks'] = [];
        $GLOBALS['jaam_test_hooks'] = [];
        PricingHooks::register();
        $hooks = $GLOBALS['jaam_a_hooks'] ?? [];
        // Fix round 3 D: no conditional skip — if a non-registry
        // add_action stub ever loads first, this must fail loudly
        // instead of silently dropping the hook-registration guard.
        self::assertNotEmpty($hooks,
            'add_action registry stub must be the loaded stub; hook registration is unguarded otherwise');
        foreach (['preview', 'apply', 'csv_export', 'csv_import', 'rollback',
                  'draft', 'draft_recover', 'held_child', 'sku_report'] as $action) {
            self::assertArrayHasKey('admin_post_jaam_price_' . $action, $hooks, $action);
        }
        $priority = static function (string $tag, string $method) use ($hooks): ?int {
            foreach ($hooks[$tag] ?? [] as [$cb, $prio]) {
                if (is_array($cb) && $cb[1] === $method) {
                    return $prio;
                }
            }
            return null;
        };
        // Coupon cap runs before Woo saves meta (10), rechecks after.
        self::assertSame(5, $priority('woocommerce_process_shop_coupon_meta', 'guardCouponSavePre'));
        self::assertSame(20, $priority('woocommerce_process_shop_coupon_meta', 'guardCouponSave'));
        self::assertSame(5, $priority('woocommerce_process_product_meta', 'guardSinglePrice'));
        self::assertSame(99, $priority('woocommerce_process_product_meta', 'recordSinglePrice'));
        // Fix round 4: price guards run BEFORE persistence
        // (Woo's save_* hooks fire after $product->save()).
        self::assertSame(5, $priority('woocommerce_admin_process_variation_object', 'guardVariationPriceObject'));
        self::assertSame(99, $priority('woocommerce_save_product_variation', 'recordVariationPrice'));
        self::assertSame(5, $priority('woocommerce_product_bulk_and_quick_edit', 'guardBulkQuickEditPrice'));
        self::assertArrayHasKey('woocommerce_rest_pre_insert_shop_coupon_object', $hooks);
        self::assertArrayHasKey('woocommerce_rest_pre_insert_product_object', $hooks);
        self::assertArrayHasKey('admin_notices', $hooks);
    }

    public function testPricingHooksCouponPreGuardSellerVsAdmin(): void
    {
        $this->setCaps(['edit_shop_coupons']); // seller
        $_POST = ['discount_type' => 'percent', 'coupon_amount' => '50',
            'minimum_amount' => '0', 'usage_limit' => '10'];
        try {
            PricingHooks::guardCouponSavePre(9);
            self::fail('over-cap seller coupon must die before Woo saves');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('die:', $e->getMessage());
        }
        self::assertContains('coupon_cap_rejected', $this->auditEvents());

        // Within cap: passes silently.
        $this->audit = [];
        $_POST['coupon_amount'] = '20';
        $_POST['expiry_date'] = gmdate('Y-m-d', time() + 10 * 86400);
        PricingHooks::guardCouponSavePre(9);
        self::assertSame([], $this->audit);

        // Admin is uncapped.
        $this->setCaps(['manage_options', 'edit_shop_coupons']);
        $_POST['coupon_amount'] = '90';
        PricingHooks::guardCouponSavePre(9);
        self::assertSame([], $this->audit);
    }

    public function testPricingHooksCouponPostGuardNeutralizesOverCap(): void
    {
        $this->setCaps(['edit_shop_coupons']);
        $GLOBALS['jaam_test_post_meta'][9] = [
            'discount_type' => 'percent', 'coupon_amount' => '50',
            'minimum_amount' => '0', 'free_shipping' => 'yes',
            'date_expires' => '', 'usage_limit' => '10',
            'usage_limit_per_user' => '', '_jaam_seller_coupon_at' => (string) time(),
        ];
        PricingHooks::guardCouponSave(9);
        $meta = $GLOBALS['jaam_test_post_meta'][9];
        self::assertSame('0', $meta['coupon_amount'], 'neutralized');
        self::assertSame('no', $meta['free_shipping']);
        self::assertSame('yes', $meta['_jaam_seller_coupon'], 'stamped');
        self::assertSame('yes', $meta['individual_use'], 'forced');
        self::assertSame([['ID' => 9, 'post_status' => 'draft']],
            $GLOBALS['jaam_d_post_updates']);
        self::assertContains('coupon_cap_rejected', $this->auditEvents());
        self::assertNotFalse(
            $GLOBALS['jaam_test_transients']['jaam_coupon_notice_7'] ?? false);

        // Within cap: stamped + audited as saved, not drafted.
        $GLOBALS['jaam_d_post_updates'] = [];
        $this->audit = [];
        $GLOBALS['jaam_test_post_meta'][10] = [
            'discount_type' => 'percent', 'coupon_amount' => '10',
            'minimum_amount' => '0', 'free_shipping' => 'no',
            'date_expires' => (string) (time() + 10 * 86400),
            'usage_limit' => '5', 'usage_limit_per_user' => '',
            '_jaam_seller_coupon_at' => (string) time(),
        ];
        PricingHooks::guardCouponSave(10);
        self::assertSame([], $GLOBALS['jaam_d_post_updates']);
        self::assertContains('coupon_saved', $this->auditEvents());
    }

    public function testPricingHooksCouponRestGuard(): void
    {
        $this->setCaps(['edit_shop_coupons']);
        $coupon = new class {
            public ?bool $individual = null;
            /** @var array<string,mixed> */
            public array $meta = [];
            public function get_id(): int { return 9; }
            public function set_individual_use(bool $v): void { $this->individual = $v; }
            public function update_meta_data(string $k, $v): void { $this->meta[$k] = $v; }
        };
        $request = static fn (array $params) => new class($params) {
            public function __construct(private array $params) {}
            public function get_params(): array { return $this->params; }
        };
        // Over cap without WP_Error class: coupon returned, rejection audited.
        $out = PricingHooks::guardCouponRest($coupon, $request([
            'discount_type' => 'percent', 'amount' => 80, 'usage_limit' => 5]), true);
        if (class_exists('WP_Error')) {
            self::assertInstanceOf('WP_Error', $out);
        } else {
            self::assertSame($coupon, $out);
        }
        self::assertContains('coupon_cap_rejected', $this->auditEvents());
        self::assertNull($coupon->individual, 'rejected coupon not stamped');

        // Within cap: individual_use + seller stamp applied.
        $out = PricingHooks::guardCouponRest($coupon, $request([
            'discount_type' => 'percent', 'amount' => 10, 'usage_limit' => 5,
            'date_expires' => gmdate('Y-m-d', time() + 5 * 86400)]), true);
        self::assertSame($coupon, $out);
        self::assertTrue($coupon->individual);
        self::assertSame('yes', $coupon->meta['_jaam_seller_coupon']);
    }

    public function testPricingHooksSinglePriceGuardSurfaces(): void
    {
        $this->addProduct(new FixRound2DFakeProduct(
            1, 'الف', 'A-1', '1000000', '', 'instock'));
        $this->setCaps(['edit_products']); // seller

        // >20% step is gracefully rejected on product meta
        // surface (fix round 4): no wp_die, posted price
        // restored to the persisted value, form saves.
        $_POST = ['_regular_price' => '1500000', '_sale_price' => ''];
        self::assertFalse(PricingHooks::guardSinglePrice(1));
        self::assertSame('1000000', $_POST['_regular_price']);
        self::assertContains('price_single_rejected', $this->auditEvents());

        // Small change passes and is audited.
        $this->audit = [];
        $_POST = ['_regular_price' => '1050000', '_sale_price' => ''];
        PricingHooks::guardSinglePrice(1);
        self::assertContains('price_single_changed', $this->auditEvents());

        // 10-20% needs second confirm + reason.
        $this->audit = [];
        $_POST = ['_regular_price' => '1150000', '_sale_price' => ''];
        self::assertFalse(PricingHooks::guardSinglePrice(1));
        $_POST['_regular_price'] = '1150000';
        $_POST['jaam_price_second_confirm'] = '1';
        $_POST['jaam_price_change_reason'] = 'افزایش تأمین‌کننده';
        PricingHooks::guardSinglePrice(1);
        self::assertContains('price_single_confirmed', $this->auditEvents());

        // No price fields posted: guard is a no-op.
        $this->audit = [];
        $_POST = [];
        PricingHooks::guardSinglePrice(1);
        self::assertSame([], $this->audit);

        // Variation + quick-edit surfaces share the decision.
        $_POST = ['variable_regular_price' => [0 => '2000000'],
            'variable_sale_price' => [0 => '']];
        self::assertFalse(PricingHooks::guardVariationPrice(1, 0));
        self::assertSame('1000000', $_POST['variable_regular_price'][0]);
        $_POST = ['_regular_price' => '2000000'];
        self::assertFalse(
            PricingHooks::guardQuickEditPrice($GLOBALS['jaam_d_products'][1]));
        self::assertSame('1000000', $_POST['_regular_price']);
    }

    public function testPricingHooksBulkEditAndRestPriceGuard(): void
    {
        $product = $this->addProduct(new FixRound2DFakeProduct(
            1, 'الف', 'A-1', '1000000', '', 'instock'));
        // Seller bulk-edit price change refused outright.
        $this->setCaps(['edit_products']);
        $_REQUEST = ['change_regular_price' => '1'];
        self::assertFalse(PricingHooks::guardBulkEditPrice($product));
        self::assertArrayNotHasKey('change_regular_price', $_REQUEST,
            'bulk price keys stripped, other fields still apply');
        self::assertContains('price_single_rejected', $this->auditEvents());
        // No price change in request: no-op. Admin: passes audited.
        $this->audit = [];
        $_REQUEST = [];
        PricingHooks::guardBulkEditPrice($product);
        self::assertSame([], $this->audit);
        $this->setCaps(['manage_options']);
        $_REQUEST = ['_regular_price' => '2000000'];
        PricingHooks::guardBulkEditPrice($product);
        self::assertContains('price_single_changed', $this->auditEvents());

        // REST: seller deep change rejected (WP_Error when available),
        // small change passes with the same object back.
        $this->setCaps(['edit_products']);
        $request = static fn (array $params) => new class($params) {
            public function __construct(private array $params) {}
            public function get_params(): array { return $this->params; }
        };
        $out = PricingHooks::guardProductRest($product,
            $request(['regular_price' => '2000000']), false);
        if (class_exists('WP_Error')) {
            self::assertInstanceOf('WP_Error', $out);
        } else {
            self::assertSame($product, $out);
            self::assertContains('price_single_rejected', $this->auditEvents());
        }
        $out = PricingHooks::guardProductRest($product,
            $request(['regular_price' => '1020000']), false);
        self::assertSame($product, $out);
        // No price keys: untouched.
        $out = PricingHooks::guardProductRest($product,
            $request(['name' => 'نام']), false);
        self::assertSame($product, $out);
    }

    public function testPricingHooksAggregateMessageAndAdminNotice(): void
    {
        self::assertSame('پیام وو', PricingHooks::couponErrorMessage('پیام وو'));
        $GLOBALS['jaam_aggregate_cap_rejected'] = true;
        $msg = PricingHooks::couponErrorMessage('پیام وو');
        self::assertStringContainsString('سقف مجاز', $msg);
        self::assertFalse($GLOBALS['jaam_aggregate_cap_rejected'],
            'flag consumed once');
        self::assertSame('پیام وو', PricingHooks::couponErrorMessage('پیام وو'));

        $GLOBALS['jaam_test_transients']['jaam_coupon_notice_7'] = 'کوپن پیش‌نویس شد.';
        ob_start();
        PricingHooks::adminNotices();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('کوپن پیش‌نویس شد.', $html);
        self::assertArrayNotHasKey('jaam_coupon_notice_7',
            $GLOBALS['jaam_test_transients'], 'notice consumed');
    }

    public function testPricingHooksHandlerGateRefusesBadNonce(): void
    {
        // Seller with price capability but wrong nonce: gate dies 403
        // before any preview/batch work.
        $this->setCaps(['jaam_edit_prices']);
        $_POST = ['_wpnonce' => 'wrong', 'jaam_selected' => [1]];
        try {
            PricingHooks::handle_preview();
            self::fail('bad nonce must die at the gate');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('die:', $e->getMessage());
        }
        // No capability at all: same refusal even with a shaped nonce.
        $this->setCaps([]);
        $_POST = ['_wpnonce' => 'nonce-jaam_price_preview'];
        try {
            PricingHooks::handle_preview();
            self::fail('missing capability must die at the gate');
        } catch (RuntimeException) {
        }
    }

    public function testPricingHooksBatchServiceSeam(): void
    {
        $service = PricingHooks::batchService();
        self::assertInstanceOf(
            \JaamStoreCore\Pricing\BulkPriceBatch::class, $service);
    }
}
