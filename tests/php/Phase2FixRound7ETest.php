<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 7, agent E (integration):
 * - A x B reconcile: B's all_conflicts retry form posts
 *   jaam_price_rollback for A's terminal rollback_blocked
 *   batch; manual retry answers Persian + zero-change while
 *   conflicts persist and succeeds (window-exempt) once the
 *   conflict is resolved.
 * - Item status 'rollback_conflict' (17 chars) vs the old
 *   status varchar(16): schema v4 widens batch/item status
 *   to varchar(32) with an idempotent MODIFY migration
 *   (ADR-030); the stored value round-trips exactly.
 */

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\PriceEditor;
use JaamStoreCore\Options\SchemaSetup;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\BulkPriceEditor;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r7e_root = dirname(__DIR__, 2);
$jaam_r7e_src = $jaam_r7e_root . '/wp-content/plugins/jaamstore-core/src';
require_once $jaam_r7e_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r7e_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r7e_src . '/*/*.php') as $jaam_r7e_file) {
    require_once $jaam_r7e_file;
}
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . $path;
    }
}
foreach ([
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
] as $jaam_r7e_file) {
    require_once $jaam_r7e_root . $jaam_r7e_file;
}

final class Phase2FixRound7ETest extends TestCase
{
    private int $now = 1_800_000_000;
    /** @var array<int,array> */
    private array $live = [];
    /** @var int[] */
    private array $writes = [];

    protected function setUp(): void
    {
        CoreOptions::setDoubleForTests([
            'values' => static fn () => ['values' => [], 'corrupt' => []],
            'revisions' => static fn () => [],
        ]);
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
    }

    private function fixture(int $n): array
    {
        $this->live = [];
        $rows = $changes = [];
        for ($id = 1; $id <= $n; $id++) {
            $rows[] = ['id' => $id, 'parent_id' => 0,
                'type' => 'simple', 'title' => 'p' . $id,
                'sku' => 'S-' . $id, 'category_ids' => [],
                'regular_price' => 1000000, 'sale_price' => null,
                'stock_status' => 'instock', 'inquiry' => false,
                'baseline_regular' => 1000000, 'baseline_sale' => null];
            $this->live[$id] = ['regular_price' => 1000000,
                'sale_price' => null, 'stock_status' => 'instock'];
            $changes[$id] = ['regular_price' => 1100000];
        }
        $store = new InMemoryPriceBatchStore();
        $batch = new BulkPriceBatch($store,
            fn (): int => $this->now,
            static fn (string $e): bool => true);
        $issued = $batch->createPreview(
            BulkPriceEditor::preview($rows, $changes), 7);
        $applied = $batch->apply($issued['batch_id'], $issued['token'],
            7, $this->currentRow(), $this->writer(), false, 100);
        self::assertTrue($applied['complete']);
        return [$store, $batch, $issued];
    }

    private function currentRow(): callable
    {
        return fn (int $id): ?array => $this->live[$id] ?? null;
    }

    private function writer(): callable
    {
        return function (array $item): bool {
            $this->writes[] = (int) $item['id'];
            $this->live[(int) $item['id']] = [
                'regular_price' => $item['new_regular'] ?? null,
                'sale_price' => $item['new_sale'] ?? null,
                'stock_status' => (string) ($item['new_stock_status'] ?? 'instock')];
            return true;
        };
    }

    private function resultHtml(array $result, string $batchId): string
    {
        return PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], ['kind' => 'rollback', 'batch_id' => $batchId,
                'result' => $result], [], false);
    }

    public function testAllConflictsRetryFormDrivesTerminalBatch(): void
    {
        [$store, $batch, $issued] = $this->fixture(3);
        $batchId = $issued['batch_id'];
        foreach ($this->live as $id => $row) {
            $this->live[$id]['regular_price'] = 555; // diverge all
        }
        $result = $batch->rollback($batchId, $this->currentRow(),
            $this->writer(), 7, false, 25);
        self::assertSame('all_conflicts', $result['error']);
        self::assertSame('rollback_blocked',
            $store->get($batchId)['status'], 'A terminal state');

        // B renders the retry form; extract what it posts.
        $html = $this->resultHtml($result, $batchId);
        self::assertStringContainsString('تلاش دوباره بازگردانی دسته', $html);
        self::assertStringContainsString(
            'name="action" value="jaam_price_rollback"', $html);
        self::assertSame(1, preg_match(
            '/name="batch_id" value="([^"]+)"/', $html, $m),
            'retry form carries the batch id');
        self::assertSame($batchId, $m[1]);
        self::assertStringNotContainsString('all_conflicts', $html,
            'raw code never renders');

        // Retry while conflicts persist: Persian, zero-change.
        $this->writes = [];
        $before = $this->live;
        $retry = $batch->rollback($m[1], $this->currentRow(),
            $this->writer(), 7, false, 25);
        self::assertSame('all_conflicts', $retry['error']);
        self::assertSame([], $this->writes, 'zero writes');
        self::assertSame($before, $this->live, 'zero price change');
        self::assertSame('rollback_blocked',
            $store->get($batchId)['status'], 'still terminal, no loop');
        $html2 = $this->resultHtml($retry, $batchId);
        self::assertStringContainsString('همه ردیف‌ها', $html2);
        self::assertStringContainsString('تلاش دوباره بازگردانی دسته', $html2);

        // Resolve conflicts; retry past the 7-day window still
        // succeeds (manual retry of a blocked batch is exempt).
        foreach ($this->live as $id => $row) {
            $this->live[$id]['regular_price'] = 1100000;
        }
        $this->now += 8 * 86400;
        $done = $batch->rollback($m[1], $this->currentRow(),
            $this->writer(), 7, false, 25);
        self::assertTrue($done['ok']);
        self::assertTrue($done['complete']);
        self::assertSame('rolled_back', $store->get($batchId)['status']);
        foreach ($this->live as $row) {
            self::assertSame(1000000, $row['regular_price'],
                'prices restored by the retry');
        }
    }

    public function testPartialConflictItemStatusRoundTripsExactly(): void
    {
        // Fix round 8 (convergent stranding): completion
        // with a partial conflict no longer seals
        // rolled_back with ok=true over a stranded
        // rollback_conflict row. It seals rollback_blocked,
        // the conflict row resets to retryable 'applied',
        // and the result is non-ok with the conflict count.
        // (Schema width for the 17-char item status is
        // still locked by the migration test below: slices
        // in flight store rollback_conflict rows.)
        [$store, $batch, $issued] = $this->fixture(3);
        $this->live[2]['regular_price'] = 555; // one conflict
        $result = $batch->rollback($issued['batch_id'],
            $this->currentRow(), $this->writer(), 7, false, 25);
        self::assertFalse($result['ok']);
        self::assertSame('rollback_conflicts', $result['error']);
        self::assertSame(1, $result['conflict_count']);
        self::assertCount(1, $result['conflicts']);
        $stored = $store->get($issued['batch_id']);
        self::assertSame('rollback_blocked', $stored['status']);
        $statuses = array_column($stored['items'], 'status', 'id');
        self::assertSame('applied', $statuses[2],
            'conflict row retryable, never stranded');
        self::assertSame('rolled_back', $statuses[1]);
        // Fix the price; manual retry restores it.
        $this->live[2]['regular_price'] = 1100000;
        $retry = $batch->rollback($issued['batch_id'],
            $this->currentRow(), $this->writer(), 7, false, 25);
        self::assertTrue($retry['ok']);
        self::assertSame('rolled_back',
            $store->get($issued['batch_id'])['status']);
    }

    public function testStatusColumnsWidenedWithIdempotentMigration(): void
    {
        self::assertGreaterThanOrEqual(4, SchemaSetup::VERSION,
            'widening ships as a versioned migration');
        $cols = SchemaSetup::expectedColumns();
        foreach (['jaam_price_batches', 'jaam_price_batch_items'] as $t) {
            self::assertMatchesRegularExpression(
                '/^varchar\((\d+)\)/', $cols[$t]['status'], $t);
            preg_match('/^varchar\((\d+)\)/', $cols[$t]['status'], $m);
            self::assertGreaterThanOrEqual(17, (int) $m[1],
                $t . ' status fits rollback_conflict');
        }
        // Fake DB: both status columns still varchar(16).
        $wpdb = new class {
            public string $prefix = 'wp_';
            /** @var string[] */
            public array $queries = [];
            /** @var array<string,bool> */
            public array $widened = [];
            public function prepare(string $q, ...$args): string
            {
                foreach ($args as $arg) {
                    $q = (string) preg_replace('/%[sd]/',
                        "'" . $arg . "'", $q, 1);
                }
                return $q;
            }
            public function query(string $q): int
            {
                $this->queries[] = $q;
                if (preg_match('/ALTER TABLE (\S+) MODIFY COLUMN status/', $q, $mm)) {
                    $this->widened[$mm[1]] = true;
                }
                return 0;
            }
            public function get_col(string $q): array
            {
                if (str_contains($q, 'information_schema.tables')) {
                    return array_map(
                        static fn (string $s): string => 'wp_' . $s,
                        array_keys(SchemaSetup::expectedColumns()));
                }
                return ['status']; // SHOW COLUMNS: column present
            }
            public function get_results(string $q, $format = null): array
            {
                $table = str_contains($q, 'jaam_price_batch_items')
                    ? 'wp_jaam_price_batch_items'
                    : (str_contains($q, 'jaam_price_batches')
                        ? 'wp_jaam_price_batches' : '');
                $narrow = '' !== $table
                    && empty($this->widened[$table])
                    && str_contains($q, "LIKE 'status'");
                return [['Type' => $narrow ? 'varchar(16)' : 'varchar(255)']];
            }
        };
        $GLOBALS['jaam_test_options'] = [];
        self::assertTrue(SchemaSetup::createTables($wpdb));
        $modifies = array_values(array_filter($wpdb->queries,
            static fn (string $q): bool => str_contains($q, 'MODIFY COLUMN')));
        self::assertCount(2, $modifies,
            'exactly the two status columns widen: '
            . implode(' | ', $modifies));
        foreach ($modifies as $q) {
            self::assertStringContainsString(
                'MODIFY COLUMN status varchar(32)', $q);
        }
        self::assertSame(SchemaSetup::VERSION,
            (int) get_option(SchemaSetup::VERSION_OPTION, 0));
        // Idempotent: already-wide columns are untouched.
        $wpdb->queries = [];
        self::assertTrue(SchemaSetup::createTables($wpdb));
        self::assertSame([], array_values(array_filter($wpdb->queries,
            static fn (string $q): bool => str_contains($q, 'MODIFY COLUMN'))),
            'second run issues no MODIFY');
    }
}
