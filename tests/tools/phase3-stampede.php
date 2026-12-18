<?php
declare(strict_types=1);

/**
 * Real-concurrency stampede evidence (fix round 2, builder B;
 * audit seo 2 / qa 4 — T27 gate condition).
 *
 * Forks N real PHP processes (default 100) that hit the same
 * cold CacheCatalog key at a start barrier, in BOTH cache
 * modes §3.4 governs:
 *  - object: persistent-object-cache semantics via a shared
 *    SQLite store with atomic add/incr (INSERT OR IGNORE /
 *    BEGIN IMMEDIATE). Labelled honestly: this simulates the
 *    atomic-add contract of Redis/Memcached, it is not Redis.
 *  - transient: the REAL CacheWpStore against a scratch
 *    MariaDB (option-row locks, transient ledger with
 *    GET_LOCK, fresh waiter reads), WP transient functions
 *    stubbed over the options table. Ledger lock wait stats
 *    from CacheWpStore::$ledgerLockStats are reported per
 *    process and aggregated — the lock's p95 effect is
 *    measured, not asserted.
 *
 * Scenarios per mode:
 *  1. cold-100: one holder computes (80ms, nested result +
 *     6 facet remember() writes like a catalog request),
 *     waiters poll <=150ms, then stale/degrade bounds apply.
 *     Expect exactly 1 holder compute of the result key.
 *  2. holder-crash: lock pre-held by a dead holder (never
 *     released, TTL 5s); 100 waiters must degrade bounded
 *     (<=4 concurrent, <=20/minute) or throw CacheDegraded,
 *     never stampede the compute unbounded.
 *  3. degrade-cap: dead holder + 600ms compute; the §7 p95
 *     remainder cap (350ms catalog) must cut degrade computes
 *     into CacheDegraded instead of returning late payloads.
 *
 * Usage: php tests/tools/phase3-stampede.php [--procs=100]
 *        [--mode=both|object|transient] [--out=path.json]
 * Exit 2 when pcntl is unavailable; transient mode exits 2
 * (explicit skip) without a MariaDB runtime.
 */

$root = dirname(__DIR__, 2);
foreach (['CacheStore', 'CacheFreshStore', 'CacheGenerations',
          'CacheInMemoryGenerations', 'CacheDegraded', 'CacheCatalog',
          'CacheWpStore'] as $class) {
    require_once $root . '/wp-content/plugins/jaamstore-core/src/Catalog/'
        . $class . '.php';
}
require_once __DIR__ . '/mariadb-scratch.php';

use JaamStoreCore\Catalog\CacheCatalog;
use JaamStoreCore\Catalog\CacheDegraded;
use JaamStoreCore\Catalog\CacheFreshStore;
use JaamStoreCore\Catalog\CacheInMemoryGenerations;
use JaamStoreCore\Catalog\CacheWpStore;

$procs = 100;
$mode = 'both';
$out = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--procs=')) {
        $procs = max(2, (int) substr($arg, 8));
    }
    if (str_starts_with($arg, '--mode=')) {
        $mode = substr($arg, 7);
    }
    if (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    }
}
if (!function_exists('pcntl_fork')) {
    fwrite(STDERR, "SKIP: pcntl unavailable\n");
    exit(2);
}

/** Shared SQLite store with atomic add/incr (object-cache contract). */
final class JaamSqliteCacheStore implements CacheFreshStore
{
    private SQLite3 $db;

    public function __construct(string $path)
    {
        $this->db = new SQLite3($path);
        $this->db->busyTimeout(5000);
        $this->db->exec('PRAGMA journal_mode=WAL');
        $this->db->exec('CREATE TABLE IF NOT EXISTS kv'
            . ' (k TEXT PRIMARY KEY, v TEXT, expires INTEGER)');
    }

    public function get(string $key): mixed
    {
        $stmt = $this->db->prepare(
            'SELECT v, expires FROM kv WHERE k = :k');
        $stmt->bindValue(':k', $key, SQLITE3_TEXT);
        $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        if (false === $row || (int) $row['expires'] <= time()) {
            return null;
        }
        return unserialize((string) $row['v'],
            ['allowed_classes' => false]);
    }

    public function getFresh(string $key): mixed
    {
        return $this->get($key);
    }

    public function set(string $key, mixed $value, int $ttlSeconds): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO kv (k, v, expires) VALUES (:k, :v, :e)'
            . ' ON CONFLICT(k) DO UPDATE SET v = :v, expires = :e');
        $stmt->bindValue(':k', $key, SQLITE3_TEXT);
        $stmt->bindValue(':v', serialize($value), SQLITE3_TEXT);
        $stmt->bindValue(':e', time() + $ttlSeconds, SQLITE3_INTEGER);
        $stmt->execute();
    }

    public function add(string $key, mixed $value, int $ttlSeconds): bool
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $current = $this->get($key);
            if (null !== $current) {
                $this->db->exec('COMMIT');
                return false;
            }
            $this->set($key, $value, $ttlSeconds);
            $this->db->exec('COMMIT');
            return true;
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    public function delete(string $key): void
    {
        $stmt = $this->db->prepare('DELETE FROM kv WHERE k = :k');
        $stmt->bindValue(':k', $key, SQLITE3_TEXT);
        $stmt->execute();
    }

    public function incr(string $key, int $ttlSeconds): ?int
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $current = $this->get($key);
            $next = (is_int($current) ? $current : 0) + 1;
            $this->set($key, $next, $ttlSeconds);
            $this->db->exec('COMMIT');
            return $next;
        } catch (Throwable) {
            $this->db->exec('ROLLBACK');
            return null;
        }
    }
}

/** WP transient stubs over the scratch options table (transient mode). */
function jaam_stampede_wp_stubs(mysqli $mysqli): void
{
    $GLOBALS['jaam_stampede_mysqli'] = $mysqli;
    if (!function_exists('wp_using_ext_object_cache')) {
        // Defined via eval-free named functions below the guard:
        // this file is included once per process.
    }
}

if (!function_exists('wp_using_ext_object_cache')) {
    function wp_using_ext_object_cache(): bool
    {
        return false;
    }
    function wp_cache_delete(string $key, string $group = ''): bool
    {
        return true; // no in-request option cache to invalidate
    }
    function get_transient(string $key): mixed
    {
        $db = $GLOBALS['jaam_stampede_mysqli'];
        $stmt = $db->prepare(
            'SELECT option_value FROM wp_options WHERE option_name = ?');
        $timeoutName = '_transient_timeout_' . $key;
        $stmt->bind_param('s', $timeoutName);
        $stmt->execute();
        $timeout = $stmt->get_result()->fetch_row()[0] ?? null;
        if (null !== $timeout && (int) $timeout <= time()) {
            return false;
        }
        $name = '_transient_' . $key;
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $value = $stmt->get_result()->fetch_row()[0] ?? null;
        return null === $value ? false
            : unserialize((string) $value, ['allowed_classes' => false]);
    }
    function set_transient(string $key, mixed $value, int $ttl = 0): bool
    {
        $db = $GLOBALS['jaam_stampede_mysqli'];
        $stmt = $db->prepare(
            'INSERT INTO wp_options (option_name, option_value, autoload)'
            . ' VALUES (?, ?, \'off\') ON DUPLICATE KEY UPDATE'
            . ' option_value = VALUES(option_value)');
        $name = '_transient_' . $key;
        $serialized = serialize($value);
        $stmt->bind_param('ss', $name, $serialized);
        $stmt->execute();
        $timeoutName = '_transient_timeout_' . $key;
        $timeout = (string) (time() + max(1, $ttl));
        $stmt->bind_param('ss', $timeoutName, $timeout);
        $stmt->execute();
        return true;
    }
    function delete_transient(string $key): bool
    {
        $db = $GLOBALS['jaam_stampede_mysqli'];
        $stmt = $db->prepare(
            'DELETE FROM wp_options WHERE option_name IN (?, ?)');
        $a = '_transient_' . $key;
        $b = '_transient_timeout_' . $key;
        $stmt->bind_param('ss', $a, $b);
        $stmt->execute();
        return true;
    }
}

$percentile = static function (array $xs, float $p): float {
    if ([] === $xs) {
        return 0.0;
    }
    sort($xs);
    $idx = (int) ceil($p / 100 * count($xs)) - 1;
    return $xs[max(0, min(count($xs) - 1, $idx))];
};

/**
 * Fork $procs children running $child($index) after a start
 * barrier; each writes one JSON result file. Returns rows.
 *
 * @param callable(int):array<string,mixed> $child
 * @return list<array<string,mixed>>
 */
function jaam_stampede_fork(
    int $procs,
    callable $child,
    ?callable $setup = null
): array {
    $dir = sys_get_temp_dir() . '/jaam-stampede-' . getmypid()
        . '-' . bin2hex(random_bytes(4));
    mkdir($dir, 0777, true);
    $pids = [];
    for ($i = 0; $i < $procs; $i++) {
        $pid = pcntl_fork();
        if (0 === $pid) {
            // Child: setup (DB connect) BEFORE the barrier so
            // the measured wave is cache behavior, not a
            // 100-connection accept storm; then wait, run, exit.
            $prepared = null !== $setup ? $setup($i) : null;
            $deadline = microtime(true) + 20;
            while (!file_exists($dir . '/go')
                && microtime(true) < $deadline) {
                usleep(1000);
            }
            try {
                $row = $child($i, $prepared);
            } catch (Throwable $e) {
                $row = ['error' => get_class($e) . ': ' . $e->getMessage()];
            }
            file_put_contents(
                $dir . '/result-' . $i . '.json',
                json_encode($row));
            exit(0);
        }
        $pids[] = $pid;
    }
    // Release the barrier once every child is forked.
    file_put_contents($dir . '/go', '1');
    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }
    $rows = [];
    for ($i = 0; $i < $procs; $i++) {
        $file = $dir . '/result-' . $i . '.json';
        $rows[] = is_file($file)
            ? (array) json_decode((string) file_get_contents($file), true)
            : ['error' => 'missing result'];
    }
    exec('rm -rf ' . escapeshellarg($dir));
    return $rows;
}

/** Append one compute marker to a shared counter file (flock). */
function jaam_stampede_count(string $counterFile, string $what): void
{
    $fh = fopen($counterFile, 'a');
    flock($fh, LOCK_EX);
    fwrite($fh, $what . "\n");
    flock($fh, LOCK_UN);
    fclose($fh);
}

/** @return array<string,int> */
function jaam_stampede_counts(string $counterFile): array
{
    if (!is_file($counterFile)) {
        return [];
    }
    $counts = [];
    foreach (file($counterFile, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $counts[$line] = ($counts[$line] ?? 0) + 1;
    }
    return $counts;
}

/**
 * Run the three scenarios for one mode. $makeStore builds a
 * fresh store connection per process; $reset clears state
 * between scenarios (parent side).
 *
 * @param callable():object $makeStore CacheStore factory
 * @param callable():void $reset
 * @return array<string,mixed>
 */
function jaam_stampede_mode(
    string $modeName,
    int $procs,
    callable $makeStore,
    callable $reset,
    callable $percentile
): array {
    $scenarios = [];

    // 1) Cold key, 100 simultaneous, nested facet writes.
    $reset();
    $counter = sys_get_temp_dir() . '/jaam-stampede-count-'
        . getmypid() . '-' . $modeName . '-cold.log';
    @unlink($counter);
    $rows = jaam_stampede_fork($procs,
        static function (int $i, mixed $store) use ($counter): array {
            $cache = new CacheCatalog(
                $store, new CacheInMemoryGenerations());
            $start = microtime(true);
            try {
                $value = $cache->remember(
                    'jaam_cat_stampede_cold', 'catalog',
                    static function () use ($cache, $counter): array {
                        jaam_stampede_count($counter, 'result-compute');
                        usleep(80000); // 80ms holder compute
                        $facets = [];
                        foreach (['brand', 'category', 'storage',
                                  'ram', 'color', 'inquiry'] as $group) {
                            $facets[$group] = $cache->remember(
                                'jaam_cat_stampede_facet_' . $group,
                                'catalog',
                                static function () use ($counter, $group): array {
                                    jaam_stampede_count(
                                        $counter, 'facet-compute');
                                    return ['group' => $group, 'n' => 42];
                                });
                        }
                        return ['ids' => [1, 2, 3], 'facets' => $facets];
                    });
                $outcome = 'ok';
            } catch (CacheDegraded) {
                $outcome = 'degraded';
                $value = null;
            }
            return [
                'outcome' => $outcome,
                'ms' => (microtime(true) - $start) * 1000,
                'ledger' => CacheWpStore::$ledgerLockStats,
                'queries' => $GLOBALS['jaam_stampede_wpdb']->queryCount ?? null,
            ];
        },
        static fn (int $i): mixed => $makeStore());
    $counts = jaam_stampede_counts($counter);
    @unlink($counter);
    $times = array_column($rows, 'ms');
    $scenarios['cold'] = [
        'procs' => $procs,
        'ok' => count(array_filter($rows,
            static fn (array $r): bool => 'ok' === ($r['outcome'] ?? ''))),
        'degraded' => count(array_filter($rows,
            static fn (array $r): bool => 'degraded' === ($r['outcome'] ?? ''))),
        'errors' => array_values(array_filter(array_column($rows, 'error'))),
        'result_computes' => $counts['result-compute'] ?? 0,
        'facet_computes' => $counts['facet-compute'] ?? 0,
        'ms_p50' => round($percentile($times, 50), 1),
        'ms_p95' => round($percentile($times, 95), 1),
        'ms_max' => round(max($times ?: [0]), 1),
        'ledger_lock' => jaam_stampede_ledger_totals($rows),
        'queries_avg' => jaam_stampede_queries_avg($rows),
    ];

    // 2) Holder crash: lock held by a dead holder, never released.
    $reset();
    $deadStore = $makeStore();
    $deadStore->add(
        'jaam_lock_' . hash('sha256', 'jaam_cat_stampede_crash'),
        'dead-holder-token', 5);
    $counter = sys_get_temp_dir() . '/jaam-stampede-count-'
        . getmypid() . '-' . $modeName . '-crash.log';
    @unlink($counter);
    $rows = jaam_stampede_fork($procs,
        static function (int $i, mixed $store) use ($counter): array {
            $cache = new CacheCatalog(
                $store, new CacheInMemoryGenerations());
            $start = microtime(true);
            try {
                $cache->remember(
                    'jaam_cat_stampede_crash', 'catalog',
                    static function () use ($counter): array {
                        jaam_stampede_count($counter, 'degrade-compute');
                        usleep(30000);
                        return ['ids' => [9]];
                    });
                $outcome = 'ok';
            } catch (CacheDegraded) {
                $outcome = 'degraded';
            }
            return [
                'outcome' => $outcome,
                'ms' => (microtime(true) - $start) * 1000,
                'ledger' => CacheWpStore::$ledgerLockStats,
                'queries' => $GLOBALS['jaam_stampede_wpdb']->queryCount ?? null,
            ];
        },
        static fn (int $i): mixed => $makeStore());
    $counts = jaam_stampede_counts($counter);
    @unlink($counter);
    $times = array_column($rows, 'ms');
    $scenarios['holder_crash'] = [
        'procs' => $procs,
        'ok' => count(array_filter($rows,
            static fn (array $r): bool => 'ok' === ($r['outcome'] ?? ''))),
        'degraded' => count(array_filter($rows,
            static fn (array $r): bool => 'degraded' === ($r['outcome'] ?? ''))),
        'errors' => array_values(array_filter(array_column($rows, 'error'))),
        'degrade_computes' => $counts['degrade-compute'] ?? 0,
        'ms_p50' => round($percentile($times, 50), 1),
        'ms_p95' => round($percentile($times, 95), 1),
        'ms_max' => round(max($times ?: [0]), 1),
        'ledger_lock' => jaam_stampede_ledger_totals($rows),
        'queries_avg' => jaam_stampede_queries_avg($rows),
    ];

    // 3) Degrade compute cap: dead holder + 600ms compute.
    $reset();
    $deadStore = $makeStore();
    $deadStore->add(
        'jaam_lock_' . hash('sha256', 'jaam_cat_stampede_cap'),
        'dead-holder-token', 5);
    $capProcs = min($procs, 20);
    $rows = jaam_stampede_fork($capProcs,
        static function (int $i, mixed $store): array {
            $cache = new CacheCatalog(
                $store, new CacheInMemoryGenerations());
            $start = microtime(true);
            try {
                $cache->remember(
                    'jaam_cat_stampede_cap', 'catalog',
                    static function () use ($cache): array {
                        // 600ms of work in sub-query-sized steps
                        // with the cooperative cap check between
                        // them, exactly as QueryCollection does
                        // between candidate/facet queries.
                        for ($step = 0; $step < 12; $step++) {
                            usleep(50000);
                            $cache->assertWithinDegradeDeadline();
                        }
                        return ['ids' => [7]];
                    });
                $outcome = 'ok-late';
            } catch (CacheDegraded $e) {
                $outcome = 'degraded:' . $e->getMessage();
            }
            return [
                'outcome' => $outcome,
                'ms' => (microtime(true) - $start) * 1000,
                'ledger' => CacheWpStore::$ledgerLockStats,
                'queries' => $GLOBALS['jaam_stampede_wpdb']->queryCount ?? null,
            ];
        },
        static fn (int $i): mixed => $makeStore());
    $times = array_column($rows, 'ms');
    $scenarios['degrade_cap'] = [
        'procs' => $capProcs,
        'ok_late' => count(array_filter($rows,
            static fn (array $r): bool => 'ok-late' === ($r['outcome'] ?? ''))),
        'degraded' => count(array_filter($rows,
            static fn (array $r): bool => str_starts_with(
                (string) ($r['outcome'] ?? ''), 'degraded'))),
        'errors' => array_values(array_filter(array_column($rows, 'error'))),
        'ms_p50' => round($percentile($times, 50), 1),
        'ms_p95' => round($percentile($times, 95), 1),
        'ms_max' => round(max($times ?: [0]), 1),
        'ledger_lock' => jaam_stampede_ledger_totals($rows),
        'queries_avg' => jaam_stampede_queries_avg($rows),
    ];

    return $scenarios;
}

/** @param list<array<string,mixed>> $rows */
function jaam_stampede_queries_avg(array $rows): ?float
{
    $qs = array_filter(array_column($rows, 'queries'),
        static fn (mixed $q): bool => is_int($q));
    return [] === $qs ? null
        : round(array_sum($qs) / count($qs), 1);
}

/** @param list<array<string,mixed>> $rows */
function jaam_stampede_ledger_totals(array $rows): array
{
    $acquired = 0;
    $refused = 0;
    $waitTotal = 0.0;
    $waitMax = 0.0;
    foreach ($rows as $row) {
        $ledger = $row['ledger'] ?? null;
        if (!is_array($ledger)) {
            continue;
        }
        $acquired += (int) ($ledger['acquired'] ?? 0);
        $refused += (int) ($ledger['refused'] ?? 0);
        $waitTotal += (float) ($ledger['wait_ms_total'] ?? 0);
        $waitMax = max($waitMax, (float) ($ledger['wait_ms_max'] ?? 0));
    }
    return [
        'acquired' => $acquired,
        'refused' => $refused,
        'wait_ms_total' => round($waitTotal, 1),
        'wait_ms_max' => round($waitMax, 1),
    ];
}

$report = [
    'tool' => 'tests/tools/phase3-stampede.php',
    'php' => PHP_VERSION,
    'procs' => $procs,
    'limits' => [
        'object mode simulates the persistent object-cache '
            . 'atomic-add contract over shared SQLite; not Redis/Memcached',
        'transient mode is the real CacheWpStore on scratch '
            . 'MariaDB with WP transient stubs over wp_options',
        'compute is a timed sleep + nested facet writes, not '
            . 'the live catalog query; holder 80ms, degrade 30ms',
    ],
    'modes' => [],
];

if ('both' === $mode || 'object' === $mode) {
    $sqlitePath = sys_get_temp_dir() . '/jaam-stampede-object-'
        . getmypid() . '.sqlite';
    @unlink($sqlitePath);
    $makeStore = static fn (): JaamSqliteCacheStore =>
        new JaamSqliteCacheStore($sqlitePath);
    $reset = static function () use ($sqlitePath): void {
        $db = new SQLite3($sqlitePath);
        $db->exec('DELETE FROM kv');
        $db->close();
    };
    $makeStore(); // create table before forking
    $report['modes']['object'] = jaam_stampede_mode(
        'object', $procs, $makeStore, $reset, $percentile);
    @unlink($sqlitePath);
    @unlink($sqlitePath . '-wal');
    @unlink($sqlitePath . '-shm');
}

if ('both' === $mode || 'transient' === $mode) {
    $scratch = jaam_mariadb_scratch_start('jaam_stampede');
    if (null === $scratch) {
        fwrite(STDERR, "SKIP transient mode: no MariaDB runtime\n");
        if ('transient' === $mode) {
            exit(2);
        }
        $report['modes']['transient'] = ['skipped' => 'no MariaDB runtime'];
    } else {
        try {
            $mysqli = jaam_mariadb_connect($scratch);
            $mysqli->query('CREATE TABLE wp_options ('
                . 'option_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,'
                . ' option_name VARCHAR(191) NOT NULL DEFAULT \'\','
                . ' option_value LONGTEXT NOT NULL,'
                . ' autoload VARCHAR(20) NOT NULL DEFAULT \'auto\','
                . ' PRIMARY KEY (option_id),'
                . ' UNIQUE KEY option_name (option_name)) ENGINE=InnoDB');
            $mysqli->query('CREATE TABLE wp_jaam_transient_ledger ('
                . 'transient_key VARCHAR(191) NOT NULL,'
                . ' scope VARCHAR(191) NOT NULL,'
                . ' byte_size INT UNSIGNED NOT NULL DEFAULT 0,'
                . ' expires_at DATETIME NOT NULL,'
                . ' PRIMARY KEY (transient_key),'
                . ' KEY scope_expires (scope, expires_at)) ENGINE=InnoDB');
            $makeStore = static function () use ($scratch): CacheWpStore {
                $conn = jaam_mariadb_connect($scratch);
                $GLOBALS['jaam_stampede_mysqli'] = $conn;
                CacheWpStore::resetLedgerLockStats();
                $wpdb = new JaamMysqliWpdb($conn);
                $GLOBALS['jaam_stampede_wpdb'] = $wpdb;
                return new CacheWpStore($wpdb);
            };
            $reset = static function () use ($mysqli): void {
                $mysqli->query('DELETE FROM wp_options');
                $mysqli->query('DELETE FROM wp_jaam_transient_ledger');
            };
            $report['server_version'] = $scratch['version'];
            $report['modes']['transient'] = jaam_stampede_mode(
                'transient', $procs, $makeStore, $reset, $percentile);
        } finally {
            jaam_mariadb_scratch_stop($scratch);
        }
    }
}

foreach ($report['modes'] as $modeName => $scenarios) {
    if (isset($scenarios['skipped'])) {
        printf("%s: SKIPPED (%s)\n", $modeName, $scenarios['skipped']);
        continue;
    }
    foreach ($scenarios as $name => $r) {
        printf("%s/%s procs=%d ok=%s degraded=%s computes=%s p50=%.1fms p95=%.1fms max=%.1fms ledger(acq=%d ref=%d waitMax=%.1fms) errors=%d\n",
            $modeName, $name, $r['procs'],
            $r['ok'] ?? $r['ok_late'] ?? '?', $r['degraded'],
            $r['result_computes'] ?? $r['degrade_computes'] ?? '-',
            $r['ms_p50'], $r['ms_p95'], $r['ms_max'],
            $r['ledger_lock']['acquired'], $r['ledger_lock']['refused'],
            $r['ledger_lock']['wait_ms_max'], count($r['errors']));
    }
}
if (null !== $out) {
    $path = str_starts_with($out, '/') ? $out : $root . '/' . $out;
    file_put_contents($path, json_encode($report,
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
    echo "wrote {$out}\n";
}
