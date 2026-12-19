<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 1, builder A (index core / backfill /
 * registry). Every test pins one audit-round-1 defect from
 * wp-woo-senior / software-architect / qa-test / merchant:
 * AS dedupe stopping the backfill after chunk 1, mapping change
 * not restarting the backfill, variation status deleting the
 * parent row, term rename truncated at 500, non-atomic backfill
 * lock + silent schedule failure, registry without upgrade lock /
 * self-heal / mismatch warning / failure backoff, racy pending
 * queue with silent cap drop, uninstall residue, discarded brand
 * warnings, and the missing changed-fields/onChange signal.
 */

use JaamStoreCore\Catalog\BackfillRunner;
use JaamStoreCore\Catalog\BackfillScheduler;
use JaamStoreCore\Catalog\BackfillState;
use JaamStoreCore\Catalog\BrandWarningStore;
use JaamStoreCore\Catalog\IndexChange;
use JaamStoreCore\Catalog\IndexHooks;
use JaamStoreCore\Catalog\IndexInMemoryDb;
use JaamStoreCore\Catalog\IndexOptionStore;
use JaamStoreCore\Catalog\IndexPendingQueue;
use JaamStoreCore\Catalog\IndexQueue;
use JaamStoreCore\Catalog\IndexSchema;
use JaamStoreCore\Catalog\IndexService;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\IndexWooSource;
use JaamStoreCore\Catalog\IndexWriter;
use JaamStoreCore\Migration\Registry;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('add_filter')) {
    function add_filter(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_a_hooks'][$tag][] = [$callback, $priority, $args];
        $GLOBALS['jaam_test_hooks'][$tag][] = $callback;
        return true;
    }
    function add_action(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return add_filter($tag, $callback, $priority, $args);
    }
}
if (!function_exists('get_objects_in_term')) {
    function get_objects_in_term(int $termId, string $taxonomy): array
    {
        return $GLOBALS['jaam_fix_a_term_objects'][$taxonomy . ':' . $termId] ?? [];
    }
}
if (!function_exists('delete_transient')) {
    function delete_transient(string $key): bool
    {
        $GLOBALS['jaam_fix_a_deleted_transients'][] = $key;
        return true;
    }
}
if (!function_exists('as_unschedule_all_actions')) {
    function as_unschedule_all_actions(string $hook, array $args = [], string $group = ''): void
    {
        $GLOBALS['jaam_fix_a_as_unscheduled'][] = [$hook, $args, $group];
    }
}
if (!function_exists('wp_unschedule_hook')) {
    function wp_unschedule_hook(string $hook): int
    {
        $GLOBALS['jaam_fix_a_cron_unscheduled'][] = $hook;
        return 1;
    }
}

$fixASrc = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/';
foreach (['DtoBrand', 'DtoPrice', 'DtoBadge', 'DtoImage', 'DtoProductCard',
    'DtoProductSummary', 'DtoProductDetail', 'DtoMetaDecoder',
    'AttributeCapacity', 'AttributeMapper', 'BrandAliases', 'BrandResolver',
    'BrandWarningStore', 'DtoProductAdapter', 'IndexSchema', 'IndexDb',
    'IndexDbSnapshot', 'IndexWpdb', 'IndexInMemoryDb', 'IndexHash',
    'IndexTokenizer',
    'IndexBuilder', 'IndexSource', 'IndexChange', 'IndexOptionStore',
    'IndexPendingQueue', 'IndexWriter', 'IndexQueue', 'IndexHooks',
    'IndexWooSource', 'IndexService', 'BackfillState',
    'BackfillStateAtomic', 'BackfillWpState',
    'BackfillScheduler', 'BackfillRunner', 'SelfHealService',
    'SelfHealReconciler'] as $fixAClass) {
    $fixAPath = $fixASrc . 'Catalog/' . $fixAClass . '.php';
    if (is_file($fixAPath)) {
        require_once $fixAPath;
    }
}
require_once $fixASrc . 'Migration/Registry.php';

/** In-memory source fake with term membership. */
final class Phase3FixAFakeSource implements IndexSource
{
    /** @var array<int,array<string,mixed>> */
    public array $products = [];
    /** @var array<int,int> */
    public array $parents = [];
    /** @var array<string,list<int>> */
    public array $termProducts = [];

    public function product(int $productId): ?array
    {
        return $this->products[$productId] ?? null;
    }

    public function publishedIdsAfter(int $cursor, int $limit): array
    {
        $ids = [];
        foreach ($this->products as $id => $p) {
            if ($id > $cursor && 'publish' === ($p['status'] ?? '')) {
                $ids[] = $id;
            }
        }
        sort($ids);
        return array_slice($ids, 0, $limit);
    }

    public function publishedCount(): int
    {
        return count(array_filter($this->products,
            static fn (array $p): bool => 'publish' === ($p['status'] ?? '')));
    }

    public function parentId(int $productId): int
    {
        return $this->parents[$productId] ?? $productId;
    }

    public function productIdsForTerm(string $taxonomy, int $termId, int $limit = 500): array
    {
        $ids = $this->termProducts[$taxonomy . ':' . $termId] ?? [];
        sort($ids);
        return $limit > 0 ? array_slice($ids, 0, $limit) : $ids;
    }
}

final class Phase3FixAFakeState implements BackfillState
{
    public array $state = [];

    public function read(): array
    {
        return $this->state;
    }

    public function write(array $state): void
    {
        $this->state = $state;
    }
}

/**
 * Action Scheduler semantics fake (pinned Woo 11.3.2): unique
 * scheduling is blocked by a PENDING *or RUNNING* action with the
 * same hook+args+group; as_has_scheduled_action sees both.
 */
final class Phase3FixAFakeAs
{
    /** @var list<array{hook:string,args:array,group:string,status:string,when:int}> */
    public array $actions = [];
    public bool $failSchedule = false;
    /** Simulated AS clock; null = real time. */
    public ?int $now = null;
    private int $nextId = 1;

    /** @return array<string,callable> backend for BackfillScheduler */
    public function backend(): array
    {
        return [
            'schedule_single' => function (int $when, string $hook, array $args, string $group): int {
                if ($this->failSchedule) {
                    return 0;
                }
                foreach ($this->actions as $a) {
                    if ($a['hook'] === $hook && $a['args'] === $args
                        && $a['group'] === $group
                        && in_array($a['status'], ['pending', 'in-progress'], true)) {
                        return 0; // unique dedupe (running included)
                    }
                }
                $this->actions[] = ['hook' => $hook, 'args' => $args,
                    'group' => $group, 'status' => 'pending', 'when' => $when];
                return $this->nextId++;
            },
            'schedule_recurring' => function (int $when, int $interval, string $hook, array $args, string $group): int {
                foreach ($this->actions as $a) {
                    if ($a['hook'] === $hook && $a['args'] === $args
                        && $a['group'] === $group
                        && in_array($a['status'], ['pending', 'in-progress'], true)) {
                        return 0;
                    }
                }
                $this->actions[] = ['hook' => $hook, 'args' => $args,
                    'group' => $group, 'status' => 'pending', 'when' => $when];
                return $this->nextId++;
            },
            'has_pending' => fn (string $hook, ?array $args, string $group): bool =>
                $this->has($hook, $args, $group, 'pending'),
            'has_running' => fn (string $hook, ?array $args, string $group): bool =>
                $this->has($hook, $args, $group, 'in-progress'),
            'unschedule_group' => function (string $group): void {
                foreach ($this->actions as &$a) {
                    if ($a['group'] === $group && 'pending' === $a['status']) {
                        $a['status'] = 'canceled';
                    }
                }
                unset($a);
            },
            'clear_hook' => function (string $hook): void {
                foreach ($this->actions as &$a) {
                    if ($a['hook'] === $hook && 'pending' === $a['status']) {
                        $a['status'] = 'canceled';
                    }
                }
                unset($a);
            },
        ];
    }

    private function has(string $hook, ?array $args, string $group, string $status): bool
    {
        foreach ($this->actions as $a) {
            if ($a['hook'] === $hook && $a['group'] === $group
                && $a['status'] === $status
                && (null === $args || $a['args'] === $args)) {
                return true;
            }
        }
        return false;
    }

    /** Run pending actions like AS: in-progress while handler runs. */
    public function runPending(int $maxRounds = 50): int
    {
        $ran = 0;
        for ($round = 0; $round < $maxRounds; $round++) {
            $idx = null;
            foreach ($this->actions as $i => $a) {
                if ('pending' === $a['status']
                    && $a['when'] <= ($this->now ?? time())) {
                    $idx = $i;
                    break;
                }
            }
            if (null === $idx) {
                break;
            }
            $this->actions[$idx]['status'] = 'in-progress';
            $action = $this->actions[$idx];
            foreach ($GLOBALS['jaam_a_hooks'][$action['hook']] ?? [] as [$cb]) {
                $cb(...array_values($action['args']));
            }
            $this->actions[$idx]['status'] = 'complete';
            $ran++;
        }
        return $ran;
    }

    /** @return list<array> pending actions of one hook */
    public function pending(string $hook): array
    {
        return array_values(array_filter($this->actions,
            static fn (array $a): bool => $a['hook'] === $hook
                && 'pending' === $a['status']));
    }
}

/**
 * wpdb fake simulating the options table with binary CAS,
 * jaam_migrations, table existence and DDL failure injection.
 */
final class Phase3FixAFakeWpdb
{
    public string $prefix = 'wp_';
    public string $charset = 'utf8mb4';
    public string $options = 'wp_options';
    /** @var array<string,string> option_name => raw option_value */
    public array $optionRows = [];
    /** @var array<string,string> */
    public array $migrations = [];
    /** @var array<string,true> full table names */
    public array $tables = [];
    /** @var list<string> */
    public array $queries = [];
    public bool $failDdl = false;
    /** Interleaving hook: fn(string $sql, self $db): void, one-shot. */
    public mixed $beforeQuery = null;

    public function get_charset_collate(): string
    {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    public function esc_like(string $text): string
    {
        return addcslashes($text, '_%\\');
    }

    public function prepare(string $sql, mixed ...$args): string
    {
        foreach ($args as $arg) {
            $sql = preg_replace_callback('/%[sd]/', static fn (): string =>
                is_int($arg) ? (string) $arg
                    : "'" . str_replace("'", "''", (string) $arg) . "'",
                $sql, 1);
        }
        return $sql;
    }

    /** @return list<string> SQL single-quoted literals, unescaped */
    public static function literals(string $sql): array
    {
        // Manual scan: a regex over a large serialized option
        // value hits the PCRE backtrack limit.
        $out = [];
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            if ("'" !== $sql[$i]) {
                continue;
            }
            $value = '';
            for ($i++; $i < $len; $i++) {
                if ("'" === $sql[$i]) {
                    if ($i + 1 < $len && "'" === $sql[$i + 1]) {
                        $value .= "'";
                        $i++;
                        continue;
                    }
                    break;
                }
                $value .= $sql[$i];
            }
            $out[] = $value;
        }
        return $out;
    }

    public function query(string $sql): int|false
    {
        if (null !== $this->beforeQuery) {
            $hook = $this->beforeQuery;
            $this->beforeQuery = null;
            $hook($sql, $this);
        }
        $this->queries[] = $sql;
        $lit = self::literals($sql);
        if (preg_match('/CREATE TABLE IF NOT EXISTS `([^`]+)`/', $sql, $m)) {
            if ($this->failDdl) {
                return false;
            }
            $this->tables[$m[1]] = true;
            return 1;
        }
        if (preg_match('/DROP TABLE IF EXISTS `?([A-Za-z0-9_]+)`?/', $sql, $m)) {
            unset($this->tables[$m[1]]);
            return 1;
        }
        if (str_contains($sql, 'ALTER TABLE')) {
            return $this->failDdl ? false : 1;
        }
        if (preg_match('/INSERT IGNORE INTO wp_options/', $sql)) {
            if (isset($this->optionRows[$lit[0]])) {
                return 0;
            }
            $this->optionRows[$lit[0]] = $lit[1];
            return 1;
        }
        if (preg_match('/UPDATE wp_options SET option_value/', $sql)) {
            // CAS: new value, name, old value.
            if (($this->optionRows[$lit[1]] ?? null) !== $lit[2]) {
                return 0;
            }
            $this->optionRows[$lit[1]] = $lit[0];
            return 1;
        }
        if (preg_match('/DELETE FROM wp_options WHERE BINARY option_name/', $sql)) {
            if (isset($lit[1])
                && ($this->optionRows[$lit[0]] ?? null) !== $lit[1]) {
                return 0;
            }
            $existed = isset($this->optionRows[$lit[0]]);
            unset($this->optionRows[$lit[0]]);
            return $existed ? 1 : 0;
        }
        if (preg_match('/DELETE FROM wp_options WHERE option_name LIKE/', $sql)) {
            $pattern = str_replace(['\\_', '\\%'], ['_', '%'], $lit[0]);
            $prefix = rtrim($pattern, '%');
            $n = 0;
            foreach (array_keys($this->optionRows) as $name) {
                if (str_starts_with($name, $prefix)) {
                    unset($this->optionRows[$name]);
                    $n++;
                }
            }
            return $n;
        }
        if (str_contains($sql, 'INSERT INTO `wp_jaam_migrations`')) {
            // Plain insert / no-op duplicate: never overwrite checksum.
            $this->migrations[$lit[0]] ??= $lit[1];
            return 1;
        }
        return 1;
    }

    public function get_var(string $sql): mixed
    {
        $lit = self::literals($sql);
        if (str_contains($sql, 'FROM wp_options')) {
            return $this->optionRows[$lit[0]] ?? null;
        }
        if (str_contains($sql, 'jaam_migrations')) {
            return $this->migrations[$lit[0]] ?? null;
        }
        if (str_contains($sql, 'SHOW TABLES LIKE')) {
            $name = str_replace(['\\_', '\\%'], ['_', '%'], $lit[0]);
            return isset($this->tables[$name]) ? $name : null;
        }
        return null;
    }

    public function get_col(string $sql): array
    {
        $lit = self::literals($sql);
        if (str_contains($sql, 'SHOW TABLES LIKE')) {
            $pattern = str_replace(['\\_', '\\%'], ['_', '%'], $lit[0] ?? '');
            $prefix = rtrim($pattern, '%');
            return array_values(array_filter(array_keys($this->tables),
                static fn (string $t): bool => str_starts_with($t, $prefix)));
        }
        if (str_contains($sql, 'SHOW COLUMNS')) {
            return [$lit[0] ?? 'col']; // column exists: no ALTER
        }
        return [];
    }

    public function ddlCount(): int
    {
        return count(array_filter($this->queries,
            static fn (string $q): bool => str_contains($q, 'CREATE TABLE')
                || str_contains($q, 'ALTER TABLE')));
    }
}

final class Phase3FixATest extends TestCase
{
    private mixed $savedWpdb = null;
    private array $savedHooks = [];

    protected function setUp(): void
    {
        $this->savedWpdb = $GLOBALS['wpdb'] ?? null;
        unset($GLOBALS['wpdb']);
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_fix_a_term_objects'] = [];
        $GLOBALS['jaam_fix_a_deleted_transients'] = [];
        $GLOBALS['jaam_fix_a_as_unscheduled'] = [];
        $GLOBALS['jaam_fix_a_cron_unscheduled'] = [];
        foreach ([BackfillScheduler::HOOK_BACKFILL,
            BackfillScheduler::HOOK_SINGLE, BackfillScheduler::HOOK_RECONCILE,
            'init', 'admin_notices', 'shutdown'] as $tag) {
            $this->savedHooks[$tag] = $GLOBALS['jaam_a_hooks'][$tag] ?? null;
            unset($GLOBALS['jaam_a_hooks'][$tag]);
        }
    }

    protected function tearDown(): void
    {
        BackfillScheduler::setBackend(null);
        if (null !== $this->savedWpdb) {
            $GLOBALS['wpdb'] = $this->savedWpdb;
        } else {
            unset($GLOBALS['wpdb']);
        }
        foreach ($this->savedHooks as $tag => $hooks) {
            if (null === $hooks) {
                unset($GLOBALS['jaam_a_hooks'][$tag]);
            } else {
                $GLOBALS['jaam_a_hooks'][$tag] = $hooks;
            }
        }
        $GLOBALS['jaam_test_options'] = [];
    }

    /** @param array<string,mixed> $o @return array<string,mixed> */
    private function product(int $id, array $o = []): array
    {
        return array_merge([
            'id' => $id, 'slug' => 'p-' . $id,
            'url' => 'https://example.test/p/' . $id,
            'title' => 'گوشی سامسونگ گلکسی A56',
            'short_name' => '', 'type' => 'simple', 'status' => 'publish',
            'visibility' => 'visible', 'sku' => 'SKU-' . $id,
            'price' => 20000000, 'regular_price' => 25000000,
            'stock_status' => 'instock', 'inquiry' => false,
            'image' => ['src' => 'https://example.test/a.jpg',
                'srcset' => '', 'alt' => 'a'],
            'rating_avg' => 4.5, 'rating_count' => 12, 'total_sales' => 30,
            'date_created_gmt' => '2026-01-01 10:00:00',
            'date_modified_gmt' => '2026-01-02 10:00:00',
            'categories' => [['id' => 10, 'slug' => 'mobile', 'name' => 'موبایل',
                'ancestors' => [['id' => 5, 'slug' => 'digital',
                    'name' => 'کالای دیجیتال']]]],
            'attributes' => [], 'brand_terms' => [], 'manual_brand' => null,
            'colors_meta' => [], 'specs_meta' => [], 'warranty' => '',
            'included_items' => [], 'variations' => [],
        ], $o);
    }

    private function sourceWith(int $count): Phase3FixAFakeSource
    {
        $source = new Phase3FixAFakeSource();
        for ($i = 1; $i <= $count; $i++) {
            $source->products[$i] = $this->product($i);
        }
        return $source;
    }

    // ---- 1: backfill continuation under AS dedupe ----

    public function testBackfillContinuationSurvivesRunningDedupe(): void
    {
        $as = new Phase3FixAFakeAs();
        BackfillScheduler::setBackend($as->backend());
        $source = $this->sourceWith(250);
        $db = new IndexInMemoryDb();
        $service = new IndexService($db, $source, static fn (): array => []);
        $service->register();

        $started = $service->backfill()->start();
        self::assertTrue($started['started']);
        self::assertTrue($started['scheduled']);
        $as->runPending();

        $status = $service->backfill()->status();
        self::assertTrue($status['finished'],
            'backfill must not stall after chunk 1 under AS dedupe');
        self::assertSame(250, $status['done']);
        self::assertSame(250, $db->countRows());
        $argsSeen = array_map(static fn (array $a): array => $a['args'],
            array_filter($as->actions,
                static fn (array $a): bool =>
                    BackfillScheduler::HOOK_BACKFILL === $a['hook']));
        self::assertSame([[], [100], [200]], array_values($argsSeen),
            'continuation chunks carry distinct cursor args, same group');
        foreach ($as->actions as $a) {
            self::assertSame(BackfillScheduler::GROUP, $a['group']);
        }
    }

    public function testSingleRetryNotLostWhileHandlerRunning(): void
    {
        $as = new Phase3FixAFakeAs();
        BackfillScheduler::setBackend($as->backend());
        $now = time();
        $as->now = $now;
        $source = $this->sourceWith(1);
        $db = new IndexInMemoryDb();
        $db->failOnWrite = 1; // first index attempt fails
        $service = new IndexService($db, $source, static fn (): array => [],
            null, null, null, static function () use (&$now): int {
                return $now;
            });
        $service->register();

        self::assertTrue($service->scheduleSingle(1));
        $as->runPending(); // handler runs, write fails, retry queued
        self::assertSame(0, $db->countRows());
        $pending = $service->pendingQueue()->entries();
        self::assertArrayHasKey(1, $pending, 'retry entry must survive');
        self::assertSame(1, $pending[1]['attempts']);
        self::assertGreaterThan($now, $pending[1]['next_at'],
            'retry is backed off, not immediate');
        self::assertNotSame([], $as->pending(BackfillScheduler::HOOK_SINGLE),
            'a drain continuation is scheduled after the failed run');

        $now = $pending[1]['next_at'] + 1;
        $as->now = $now;
        $as->runPending();
        self::assertSame(1, $db->countRows(), 'retry eventually indexes');
        self::assertSame([], $service->pendingQueue()->entries());
    }

    // ---- 2: mapping change = full backfill with cursor reset ----

    public function testMappingChangeRestartsFullBackfill(): void
    {
        $as = new Phase3FixAFakeAs();
        BackfillScheduler::setBackend($as->backend());
        $source = $this->sourceWith(3);
        $db = new IndexInMemoryDb();
        $service = new IndexService($db, $source, static fn (): array => []);
        $service->register();
        $service->backfill()->start();
        $as->runPending();
        self::assertTrue($service->backfill()->status()['finished']);

        $queue = new IndexQueue(
            static function (int $id): void {
            },
            static function (int $id): void {
            },
            fn (): bool => $service->restartBackfill());
        $hooks = new IndexHooks($queue, $source);
        // Unrelated option change: no restart.
        $hooks->onOption('jaamstore_options',
            ['attr_brand' => 'pa_brand', 'shop_name' => 'a'],
            ['attr_brand' => 'pa_brand', 'shop_name' => 'b']);
        $queue->flush();
        self::assertTrue($service->backfill()->status()['finished']);
        self::assertSame([], $as->pending(BackfillScheduler::HOOK_BACKFILL));

        // Tab-5 mapping change after a finished backfill: full restart.
        $hooks->onOption('jaamstore_options',
            ['attr_brand' => 'pa_brand'],
            ['attr_brand' => 'pa_maker']);
        $queue->flush();
        $status = $service->backfill()->status();
        self::assertFalse($status['finished']);
        self::assertSame(0, $status['cursor_id'], 'cursor reset');
        self::assertNotSame([], $as->pending(BackfillScheduler::HOOK_BACKFILL));
        $as->runPending();
        self::assertTrue($service->backfill()->status()['finished']);
        self::assertSame(3, $db->countRows());
    }

    public function testRestartRequestedWhileChunkLockedIsNotLost(): void
    {
        $source = $this->sourceWith(30);
        $db = new IndexInMemoryDb();
        $writer = new IndexWriter($db, $source);
        $state = new Phase3FixAFakeState();
        $now = 2000000;
        $scheduled = [];
        $runner = new BackfillRunner($source, $writer, $state,
            static function () use (&$now): int {
                return $now;
            },
            static function (array $args) use (&$scheduled): bool {
                $scheduled[] = $args;
                return true;
            }, 25);
        $runner->start();
        // Simulate a running chunk holding the lock.
        $state->state['lock_token'] = 'running';
        $state->state['lock_expires'] = $now + 60;
        $again = $runner->start(); // mapping change mid-run
        self::assertFalse($again['started']);
        self::assertTrue($state->state['restart_requested'] ?? false,
            'restart request is recorded, not dropped');
        // Running chunk finishes the old pass, then restarts fresh.
        $state->state['lock_token'] = '';
        $state->state['lock_expires'] = 0;
        $state->state['cursor_id'] = 25;
        $state->state['done'] = 25;
        $chunk = $runner->runChunk();
        self::assertTrue($chunk['restarted'] ?? false);
        self::assertSame(0, $state->state['cursor_id']);
        self::assertFalse($state->state['finished']);
        self::assertContains([], $scheduled);
    }

    // ---- 3: variation status change keeps parent row ----

    public function testVariationStatusChangeReindexesParentNotRemoval(): void
    {
        $source = $this->sourceWith(1);
        $source->parents[11] = 1;
        $indexed = [];
        $removed = [];
        $queue = new IndexQueue(
            static function (int $id) use (&$indexed): void {
                $indexed[] = $id;
            },
            static function (int $id) use (&$removed): void {
                $removed[] = $id;
            });
        $hooks = new IndexHooks($queue, $source);
        $hooks->onStatusChange('draft', (object) ['ID' => 11]);
        $hooks->onStatusChange('private', (object) ['ID' => 11]);
        $queue->flush();
        self::assertSame([1], $indexed, 'variation -> parent reindex');
        self::assertSame([], $removed, 'parent row must not be removed');
        // Parent itself leaving publish still removes.
        $hooks->onStatusChange('draft', (object) ['ID' => 1]);
        $queue->flush();
        self::assertSame([1], $removed);
    }

    // ---- 4: term rename over 500 complete, no silent truncation ----

    public function testTermRenameOver500TriggersFullBackfill(): void
    {
        $source = $this->sourceWith(600);
        $source->termProducts['product_cat:10'] = range(1, 600);
        $indexed = [];
        $backfills = 0;
        $queue = new IndexQueue(
            static function (int $id) use (&$indexed): void {
                $indexed[] = $id;
            },
            static function (int $id): void {
            },
            static function () use (&$backfills): bool {
                $backfills++;
                return true;
            });
        $hooks = new IndexHooks($queue, $source);
        $hooks->onTermChanged('product_cat', 10);
        $queue->flush();
        self::assertSame(1, $backfills,
            '>500 products: full backfill instead of truncated 500');
        self::assertSame([], $indexed);
        // Small term: every product enqueued individually.
        $source->termProducts['product_cat:10'] = [1, 2, 3];
        $hooks->onTermChanged('product_cat', 10);
        $queue->flush();
        self::assertSame([1, 2, 3], $indexed);
        // Created term has no products yet: no backfill storm.
        $hooks->onTermChanged('product_cat', 99, 'created');
        $queue->flush();
        self::assertSame(1, $backfills);
    }

    public function testWooSourceTermLimitIsHonestOverflowSignal(): void
    {
        $GLOBALS['jaam_fix_a_term_objects']['product_cat:10'] = range(1, 600);
        $woo = new IndexWooSource();
        self::assertCount(501, $woo->productIdsForTerm('product_cat', 10, 501),
            'limit+1 probe reveals overflow instead of hiding it');
        self::assertCount(600, $woo->productIdsForTerm('product_cat', 10, 0),
            'limit 0 = all, no silent slice');
    }

    // ---- 5: atomic lock, visible schedule failure, revival ----

    public function testOptionStoreCasSurvivesInterleavedWriter(): void
    {
        $wpdb = new Phase3FixAFakeWpdb();
        $store = new IndexOptionStore($wpdb);
        $store->mutate('jaam_test_state', static fn (array $s): array =>
            [['a' => 1], null]);
        // A concurrent writer commits between our read and CAS write.
        $wpdb->beforeQuery = static function (string $sql, $db): void {
            if (str_contains($sql, 'UPDATE wp_options')) {
                $current = unserialize($db->optionRows['jaam_test_state']);
                $current['b'] = 2;
                $db->optionRows['jaam_test_state'] = serialize($current);
            }
        };
        $store->mutate('jaam_test_state', static function (array $s): array {
            $s['c'] = 3;
            return [$s, null];
        });
        self::assertSame(['a' => 1, 'b' => 2, 'c' => 3],
            $store->read('jaam_test_state'),
            'CAS retry merges instead of clobbering the concurrent write');
    }

    public function testScheduleFailureIsVisibleAndRevivable(): void
    {
        $source = $this->sourceWith(30);
        $db = new IndexInMemoryDb();
        $writer = new IndexWriter($db, $source);
        $state = new Phase3FixAFakeState();
        $now = 3000000;
        $fail = true;
        $runner = new BackfillRunner($source, $writer, $state,
            static function () use (&$now): int {
                return $now;
            },
            static function (array $args) use (&$fail): bool {
                return !$fail;
            }, 25);
        $started = $runner->start();
        self::assertTrue($started['started']);
        self::assertFalse($started['scheduled'],
            'schedule failure is reported, not swallowed');
        self::assertNotSame('', (string) ($state->state['schedule_error'] ?? ''));
        // Revival: unfinished + no pending action -> reschedule.
        $fail = false;
        self::assertTrue($runner->revive(static fn (): bool => false));
        // Revival is a no-op while an action is already pending.
        self::assertFalse($runner->revive(static fn (): bool => true));
        // Chunk continuation schedule failure also recorded.
        $fail = true;
        $chunk = $runner->runChunk();
        self::assertFalse($chunk['finished']);
        self::assertFalse($chunk['scheduled']);
        self::assertNotSame('', (string) ($state->state['schedule_error'] ?? ''));
    }

    public function testStuckBackfillRevivedOnInit(): void
    {
        $as = new Phase3FixAFakeAs();
        BackfillScheduler::setBackend($as->backend());
        $source = $this->sourceWith(150);
        $db = new IndexInMemoryDb();
        $service = new IndexService($db, $source, static fn (): array => []);
        $service->register();
        $service->backfill()->start();
        // AS action lost (orphaned/canceled): state unfinished, no pending.
        $as->actions = [];
        foreach ($GLOBALS['jaam_a_hooks']['init'] ?? [] as [$cb]) {
            $cb();
        }
        self::assertNotSame([], $as->pending(BackfillScheduler::HOOK_BACKFILL),
            'init revival reschedules a stuck unfinished backfill');
        $as->runPending();
        self::assertTrue($service->backfill()->status()['finished']);
        self::assertSame(150, $db->countRows());
    }

    // ---- 6: registry lock / self-heal / mismatch / backoff ----

    public function testRegistryLockSelfHealMismatchAndBackoff(): void
    {
        $wpdb = new Phase3FixAFakeWpdb();
        $GLOBALS['wpdb'] = $wpdb;
        $first = Registry::run($wpdb);
        self::assertTrue($first['ok']);
        // 5 since phase-5 doc 03 added the jaam_landings step.
        self::assertSame(7, Registry::version()); // phase 6: 006 sessions + 007 orders
        self::assertArrayNotHasKey('jaam_upgrade_lock', $wpdb->optionRows,
            'upgrade lock released after run');
        self::assertFalse(Registry::isDegraded());

        // Concurrent upgrade holding the lock: no parallel DDL.
        $wpdb->optionRows['jaam_upgrade_lock'] =
            'other:' . (time() + 300);
        $ddlBefore = $wpdb->ddlCount();
        $locked = Registry::run($wpdb);
        self::assertFalse($locked['ok']);
        self::assertTrue($locked['locked'] ?? false);
        self::assertSame($ddlBefore, $wpdb->ddlCount(),
            'second concurrent run performs no DDL');
        // Expired lock is taken over via CAS.
        $wpdb->optionRows['jaam_upgrade_lock'] = 'dead:' . (time() - 5);
        self::assertTrue(Registry::run($wpdb)['ok']);

        // Dropped table with a healthy stamp self-heals.
        unset($wpdb->tables['wp_jaam_rate_limits']);
        self::assertTrue(Registry::ensureIfNeeded($wpdb),
            'missing table with healthy stamp triggers self-heal');
        self::assertArrayHasKey('wp_jaam_rate_limits', $wpdb->tables);
        self::assertFalse(Registry::ensureIfNeeded($wpdb),
            'steady state: no repeated setup');

        // Checksum mismatch: warn + degrade, never silent rewrite,
        // and no DDL repeated on every request.
        $wpdb->migrations['20261218_002_rate_limits'] = str_repeat('0', 64);
        $drift = Registry::run($wpdb);
        self::assertFalse($drift['ok']);
        self::assertSame('20261218_002_rate_limits', $drift['mismatch']);
        self::assertSame(str_repeat('0', 64),
            $wpdb->migrations['20261218_002_rate_limits'],
            'stored checksum is never overwritten');
        self::assertTrue(Registry::isDegraded());
        self::assertSame('mismatch', Registry::health()['status'] ?? '');
        $ddlBefore = $wpdb->ddlCount();
        self::assertFalse(Registry::ensureIfNeeded($wpdb));
        self::assertSame($ddlBefore, $wpdb->ddlCount(),
            'mismatch does not re-run DDL per request');
        // Admin notice registered for the degraded state
        // (reset the once-guard: earlier suites may have
        // registered it into a since-cleared hook registry).
        $noticeGuard = new ReflectionProperty(Registry::class, 'noticeRegistered');
        $noticeGuard->setValue(null, false);
        unset($GLOBALS['jaam_a_hooks']['admin_notices']);
        Registry::registerAdminNotice();
        self::assertNotEmpty($GLOBALS['jaam_a_hooks']['admin_notices'] ?? []);
    }

    public function testRegistryDdlFailureBacksOffAndDowngradeStops(): void
    {
        $wpdb = new Phase3FixAFakeWpdb();
        $GLOBALS['wpdb'] = $wpdb;
        $wpdb->failDdl = true;
        $failed = Registry::run($wpdb);
        self::assertFalse($failed['ok']);
        $health = Registry::health();
        self::assertSame('failed', $health['status'] ?? '');
        self::assertGreaterThan(time(), (int) ($health['next_retry'] ?? 0),
            'failed migration backs off instead of DDL every request');
        $ddlBefore = $wpdb->ddlCount();
        self::assertFalse(Registry::ensureIfNeeded($wpdb));
        self::assertSame($ddlBefore, $wpdb->ddlCount());
        // After backoff expiry and DDL recovery it completes.
        $health['next_retry'] = time() - 1;
        update_option(Registry::HEALTH_OPTION, $health, false);
        $wpdb->failDdl = false;
        self::assertTrue(Registry::ensureIfNeeded($wpdb));
        self::assertFalse(Registry::isDegraded());
        // Downgrade (stored version newer than code): stop, degrade.
        update_option(Registry::VERSION_OPTION, 99, true);
        $ddlBefore = $wpdb->ddlCount();
        self::assertFalse(Registry::ensureIfNeeded($wpdb));
        self::assertSame($ddlBefore, $wpdb->ddlCount());
        self::assertTrue(Registry::isDegraded());
        self::assertSame('downgrade', Registry::health()['status'] ?? '');
    }

    public function testRegistryChecksumsArePinnedToStepBodies(): void
    {
        // Editing a step body without a new step must break this
        // test, forcing the governing new-step evolution path.
        foreach (Registry::steps() as $step) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/',
                $step['checksum'], $step['id']);
        }
        self::assertSame(
            hash('sha256', (string) json_encode(IndexSchema::tables())),
            IndexSchema::step()['checksum']);
        foreach (Registry::extraTables() as $id => $tables) {
            $step = array_values(array_filter(Registry::steps(),
                static fn (array $s): bool => $s['id'] === $id))[0];
            self::assertSame(
                hash('sha256', (string) json_encode($tables)),
                $step['checksum'], $id);
        }
    }

    // ---- 7: pending queue race / cap / claim / attempts / logger ----

    public function testPendingQueueClaimBackoffDeadLetterAndCap(): void
    {
        $wpdb = new Phase3FixAFakeWpdb();
        $now = 4000000;
        $queue = new IndexPendingQueue(new IndexOptionStore($wpdb),
            static function () use (&$now): int {
                return $now;
            });
        self::assertSame('queued', $queue->enqueue(7));
        self::assertSame('queued', $queue->enqueue(7), 'dedupe by id');
        self::assertCount(1, $queue->entries());
        // Claim keeps the entry until completion (crash-safe).
        $claimed = $queue->claimDue('worker-a');
        self::assertSame([7], array_keys($claimed));
        self::assertCount(1, $queue->entries(),
            'claimed entry is not cleared before processing');
        self::assertSame([], $queue->claimDue('worker-b'),
            'live claim blocks a second worker');
        $now += IndexPendingQueue::CLAIM_TTL + 1;
        self::assertSame([7], array_keys($queue->claimDue('worker-b')),
            'expired claim (crashed worker) is reclaimable');
        // Claim ownership (fix round 2): a stale worker that does
        // not hold the claim cannot fail the entry — not_owner,
        // entry untouched. The claim owner fails it below.
        self::assertSame('not_owner', $queue->fail(7, 'w', 'boom')['status']);
        // Bounded attempts with backoff, then dead letter.
        for ($attempt = 1; $attempt <= IndexPendingQueue::MAX_ATTEMPTS; $attempt++) {
            $owner = 1 === $attempt ? 'worker-b' : 'w';
            $queue->claimDue($owner);
            $result = $queue->fail(7, $owner, 'boom');
            if ($attempt < IndexPendingQueue::MAX_ATTEMPTS) {
                self::assertSame('retry', $result['status']);
                self::assertGreaterThan($now, $result['next_at']);
                $now = $result['next_at'] + 1;
            } else {
                self::assertSame('dead', $result['status']);
            }
        }
        self::assertSame([], $queue->entries());
        self::assertArrayHasKey(7, $queue->deadLetters(),
            'exhausted retry is recorded, not silently dropped');

        // Cap: oldest entries are never silently evicted.
        for ($i = 1; $i <= IndexPendingQueue::CAP; $i++) {
            $queue->enqueue(1000 + $i);
        }
        self::assertSame('overflow', $queue->enqueue(999999));
        self::assertCount(IndexPendingQueue::CAP, $queue->entries());
        self::assertArrayHasKey(1001, $queue->entries(),
            'oldest entry survives overflow');
        self::assertSame(1, $queue->overflow()['count'] ?? 0,
            'overflow is recorded for health display');
    }

    public function testPendingQueueLegacyOptionMigrates(): void
    {
        update_option(IndexService::PENDING_OPTION, [5, 6], false);
        $queue = new IndexPendingQueue(new IndexOptionStore(null),
            static fn (): int => 5000000);
        self::assertSame([5, 6], array_keys($queue->entries()),
            'legacy list shape is read as pending entries');
        $queue->enqueue(7);
        self::assertSame([5, 6, 7], array_keys($queue->entries()));
    }

    public function testPendingOverflowCompensatesWithFullBackfill(): void
    {
        $as = new Phase3FixAFakeAs();
        BackfillScheduler::setBackend($as->backend());
        $source = $this->sourceWith(3);
        $db = new IndexInMemoryDb();
        $service = new IndexService($db, $source, static fn (): array => []);
        for ($i = 1; $i <= IndexPendingQueue::CAP; $i++) {
            $service->pendingQueue()->enqueue(1000 + $i);
        }
        self::assertTrue($service->scheduleSingle(999999));
        self::assertSame(1, $service->pendingQueue()->overflow()['count']);
        $status = $service->backfill()->status();
        self::assertFalse($status['finished'],
            'overflow product is covered by a full backfill restart');
        self::assertSame(0, $status['cursor_id']);
        self::assertNotSame([], $as->pending(BackfillScheduler::HOOK_BACKFILL));
    }

    public function testDefaultLoggerRecordsIndexErrors(): void
    {
        $as = new Phase3FixAFakeAs();
        BackfillScheduler::setBackend($as->backend());
        $source = $this->sourceWith(1);
        $db = new IndexInMemoryDb();
        $db->failOnWrite = 1;
        $service = new IndexService($db, $source, static fn (): array => []);
        self::assertSame('error', $service->writer()->indexProduct(1));
        $log = $service->indexLog();
        self::assertNotSame([], $log, 'production logger is real, not null');
        self::assertSame('index_write_failed', $log[0]['event'] ?? '');
        self::assertSame(1, $log[0]['product_id'] ?? 0);
    }

    // ---- 8: uninstall residue ----

    public function testUninstallCleanupLeavesNoCatalogResidue(): void
    {
        $wpdb = new Phase3FixAFakeWpdb();
        $wpdb->optionRows = [
            'jaam_catalog_pending_single' => 'x',
            'jaam_catalog_brand_warnings' => 'x',
            'jaam_catalog_index_log' => 'x',
            'jaam_migration_health' => 'x',
            'jaam_upgrade_lock' => 'x',
            'jaam_lock_abc' => 't:1',
            'jaam_deg_xyz_0' => 't:1',
            'jaam_deg_rate_xyz_9' => '3',
            '_transient_jaam_cat_abc' => 'x',
            '_transient_timeout_jaam_cat_abc' => '1',
            '_transient_jaam_lock_abc' => 'x',
            'blogname' => 'keep',
            'jaamstore_options' => 'keep-here',
        ];
        IndexService::uninstallCleanup($wpdb);
        foreach (['jaam_catalog_pending_single', 'jaam_catalog_brand_warnings',
            'jaam_catalog_index_log', 'jaam_migration_health',
            'jaam_upgrade_lock', 'jaam_lock_abc', 'jaam_deg_xyz_0',
            'jaam_deg_rate_xyz_9', '_transient_jaam_cat_abc',
            '_transient_timeout_jaam_cat_abc', '_transient_jaam_lock_abc']
            as $gone) {
            self::assertArrayNotHasKey($gone, $wpdb->optionRows, $gone);
        }
        self::assertArrayHasKey('blogname', $wpdb->optionRows);
        $groups = array_column($GLOBALS['jaam_fix_a_as_unscheduled'], 2);
        self::assertContains(BackfillScheduler::GROUP, $groups);
        self::assertContains(BackfillScheduler::ORDERS_GROUP, $groups);
        foreach ([BackfillScheduler::HOOK_BACKFILL,
            BackfillScheduler::HOOK_RECONCILE,
            BackfillScheduler::HOOK_SINGLE] as $hook) {
            self::assertContains($hook,
                $GLOBALS['jaam_fix_a_cron_unscheduled'], $hook);
        }
        // Bootstrap really calls the cleanup + lists the new options.
        $bootstrap = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/jaamstore-core.php');
        foreach (['uninstallCleanup', 'jaam_catalog_brand_warnings',
            'jaam_migration_health', 'jaam_upgrade_lock',
            'jaam_catalog_index_log'] as $needle) {
            self::assertStringContainsString($needle, $bootstrap, $needle);
        }
    }

    // ---- 9: brand warnings stored for the panel ----

    public function testBrandWarningsStoredInPanelShapeAndCleared(): void
    {
        $as = new Phase3FixAFakeAs();
        BackfillScheduler::setBackend($as->backend());
        $source = new Phase3FixAFakeSource();
        $source->products[1] = $this->product(1,
            ['title' => 'گوشی هوشمند مدل X200']); // unknown brand
        $source->products[2] = $this->product(2,
            ['title' => 'آیفون و سامسونگ مدل مقایسه']); // ambiguous
        $source->products[3] = $this->product(3, [
            'manual_brand' => ['term_id' => 9, 'slug' => '', 'name' => '',
                'valid' => false],
        ]);
        $db = new IndexInMemoryDb();
        $service = new IndexService($db, $source, static fn (): array => []);
        foreach ([1, 2, 3] as $id) {
            self::assertSame('written', $service->writer()->indexProduct($id));
        }
        $warnings = get_option(BrandWarningStore::OPTION, []);
        self::assertIsArray($warnings);
        $byId = [];
        foreach ($warnings as $row) {
            // Panel contract (builder D): list of
            // {product_id, codes, title, updated_at}.
            self::assertArrayHasKey('product_id', $row);
            self::assertArrayHasKey('codes', $row);
            self::assertArrayHasKey('title', $row);
            self::assertArrayHasKey('updated_at', $row);
            $byId[(int) $row['product_id']] = $row['codes'];
        }
        self::assertContains('unknown', $byId[1] ?? []);
        self::assertContains('ambiguous', $byId[2] ?? []);
        self::assertContains('manual_brand_invalid', $byId[3] ?? []);
        // Fixing the brand clears the warning on next index.
        $source->products[1]['title'] = 'گوشی سامسونگ گلکسی A56';
        self::assertSame('written', $service->writer()->indexProduct(1));
        $ids = array_column(
            (array) get_option(BrandWarningStore::OPTION, []), 'product_id');
        self::assertNotContains(1, array_map('intval', $ids));
        self::assertSame(2, $service->brandWarnings()->count());
    }

    // ---- 10: changed-fields + old/new row onChange signal ----

    public function testIndexChangeSignalFamiliesScopesAndLegacy(): void
    {
        $source = $this->sourceWith(1);
        $db = new IndexInMemoryDb();
        $changes = [];
        $writer = new IndexWriter($db, $source, new \JaamStoreCore\Catalog\IndexBuilder(),
            null, null,
            static function (IndexChange $change) use (&$changes): void {
                $changes[] = $change;
            });
        self::assertSame('written', $writer->indexProduct(1));
        self::assertCount(1, $changes);
        self::assertNull($changes[0]->oldRow, 'created: no old row');
        self::assertSame('samsung', $changes[0]->newRow['brand_key'] ?? null);
        self::assertContains('brand:samsung', $changes[0]->scopes);
        self::assertContains('category:10', $changes[0]->scopes);
        self::assertContains('category:5', $changes[0]->scopes,
            'ancestor category scope included');
        self::assertSame(['count', 'price', 'search'], $changes[0]->families);

        // Dedupe: no signal.
        self::assertSame('skipped', $writer->indexProduct(1));
        self::assertCount(1, $changes);

        // Price-only: price family only (§3.4 / builder B
        // mapping), count and search facets untouched.
        $source->products[1]['price'] = 21000000;
        self::assertSame('written', $writer->indexProduct(1));
        $priceChange = $changes[1];
        self::assertSame(['price'], $priceChange->changedFields);
        self::assertSame(['price'], $priceChange->families);
        self::assertSame(20000000, $priceChange->oldRow['price_min'] ?? null);
        self::assertSame(21000000, $priceChange->newRow['price_min'] ?? null);

        // Brand + category move: old and new scopes both present.
        $source->products[1]['title'] = 'گوشی اپل آیفون 17';
        $source->products[1]['categories'] = [['id' => 20, 'slug' => 'phone',
            'name' => 'تلفن', 'ancestors' => []]];
        self::assertSame('written', $writer->indexProduct(1));
        $move = $changes[2];
        foreach (['all', 'brand:samsung', 'brand:apple',
            'category:10', 'category:5', 'category:20'] as $scope) {
            self::assertContains($scope, $move->scopes, $scope);
        }
        self::assertContains('brand', $move->changedFields);
        self::assertContains('categories', $move->changedFields);

        // Hidden/delete: old scopes survive, new row null.
        $source->products[1]['visibility'] = 'hidden';
        self::assertSame('deleted', $writer->indexProduct(1));
        $deleted = $changes[3];
        self::assertSame('deleted', $deleted->action);
        self::assertNull($deleted->newRow);
        self::assertContains('brand:apple', $deleted->scopes);
        self::assertContains('category:20', $deleted->scopes);
        self::assertSame(['count', 'price', 'search'], $deleted->families);

        // Removing a row that does not exist: no bump signal.
        self::assertSame('deleted', $writer->removeProduct(1));
        self::assertCount(4, $changes);

        // Legacy int callback (current CatalogWiring) still honoured.
        $legacy = [];
        $writer2 = new IndexWriter($db, $source,
            new \JaamStoreCore\Catalog\IndexBuilder(), null, null,
            static function (int $productId) use (&$legacy): void {
                $legacy[] = $productId;
            });
        $source->products[1]['visibility'] = 'visible';
        self::assertSame('written', $writer2->indexProduct(1));
        self::assertSame([1], $legacy);
    }

    public function testHooksRegisterNewPaths(): void
    {
        $source = $this->sourceWith(1);
        $queue = new IndexQueue(
            static function (int $id): void {
            },
            static function (int $id): void {
            });
        $before = $GLOBALS['jaam_a_hooks'] ?? [];
        (new IndexHooks($queue, $source))->register();
        $hooks = $GLOBALS['jaam_a_hooks'] ?? [];
        foreach (['add_option', 'update_option', 'created_term',
            'edited_term', 'delete_term', 'transition_post_status'] as $tag) {
            self::assertArrayHasKey($tag, $hooks, $tag);
            self::assertGreaterThan(count($before[$tag] ?? []),
                count($hooks[$tag]), $tag . ' registered');
        }
        $updateOption = end($hooks['update_option']);
        self::assertSame(3, $updateOption[2],
            'update_option receives old+new values for mapping diff');
    }
}
