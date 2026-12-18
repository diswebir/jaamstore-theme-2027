<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/CacheFreshStore.php';

/**
 * WordPress CacheStore (§3.4): persistent object cache when
 * wp_using_ext_object_cache(), otherwise transients for values
 * and the atomic option-row lock for add() — INSERT IGNORE with
 * autoload='off', exactly one affected row wins; add_option() is
 * forbidden for locks because pinned WP upserts it and two
 * processes would both win (§3.4). Expired-lock takeover and
 * release use binary-compare CAS SQL, never collation equality.
 */
final class CacheWpStore implements CacheFreshStore
{
    private const GROUP = 'jaamstore-catalog';
    private const LOCK_CAP = 500;

    /** @var object wpdb-like */
    private object $db;

    public function __construct(object $wpdb)
    {
        $this->db = $wpdb;
    }

    public function get(string $key): mixed
    {
        if ($this->extCache()) {
            $value = wp_cache_get($key, self::GROUP);
            return false === $value ? null : $value;
        }
        // Fix round 2 (stampede evidence): the old read paid
        // get_transient() (timeout + value option reads) PLUS
        // an option-row probe on every waiter poll — under a
        // 100-process cold wave that query volume alone blew
        // the 150ms wait budget on the transient path. Value
        // keys (jaam_cat_*) now read value+timeout in ONE
        // direct query (same rows set_transient writes, same
        // expiry semantics, always fresh across processes);
        // lock/slot keys (jaam_lock_*/jaam_deg_*) read only
        // their option row.
        if (str_starts_with($key, 'jaam_lock_')
            || str_starts_with($key, 'jaam_deg_')) {
            $row = $this->optionRow($key);
            if (null === $row) {
                return null;
            }
            $pos = strrpos($row, ':');
            if (false === $pos
                || (int) substr($row, $pos + 1) <= time()) {
                return null;
            }
            return substr($row, 0, $pos);
        }
        if (method_exists($this->db, 'get_results')
            && !empty($this->db->options)) {
            $rows = $this->db->get_results($this->db->prepare(
                "SELECT option_name, option_value FROM {$this->db->options}"
                . ' WHERE BINARY option_name IN (%s, %s)',
                '_transient_' . $key,
                '_transient_timeout_' . $key));
            $value = null;
            $timeout = null;
            foreach ((array) $rows as $row) {
                $row = (array) $row;
                if ('_transient_' . $key === $row['option_name']) {
                    $value = $row['option_value'];
                } elseif ('_transient_timeout_' . $key
                    === $row['option_name']) {
                    $timeout = (int) $row['option_value'];
                }
            }
            if (null === $value
                || (null !== $timeout && $timeout <= time())) {
                return null;
            }
            $unserialized = @unserialize((string) $value,
                ['allowed_classes' => false]);
            return false === $unserialized && 'b:0;' !== $value
                ? null : $unserialized;
        }
        $value = get_transient($key);
        return false === $value ? null : $value;
    }

    /**
     * Fresh read for stampede waiters (fix round 1): on the
     * transient path the in-request option cache would replay
     * the first miss (`notoptions`) on every poll and never see
     * the holder's write from another process, so invalidate the
     * transient option rows before reading. Lock/slot rows are
     * already read by direct SQL in get().
     */
    public function getFresh(string $key): mixed
    {
        if ($this->extCache()) {
            return $this->get($key);
        }
        $this->invalidateOptionCache('_transient_' . $key);
        $this->invalidateOptionCache('_transient_timeout_' . $key);
        return $this->get($key);
    }

    public function set(string $key, mixed $value, int $ttlSeconds): void
    {
        if ($this->extCache()) {
            wp_cache_set($key, $value, self::GROUP, $ttlSeconds);
            return;
        }
        // Transient fallback is ledger-bound (§3.4 + 00/04 §8):
        // every catalog transient is registered in
        // jaam_transient_ledger (scope catalog) under the caps
        // 1,000 entries / 64MB total; a refused reservation or a
        // missing ledger means the entry is simply not cached —
        // never an unregistered transient, never unbounded growth.
        if (!$this->ledgerReserve($key, $value, $ttlSeconds)) {
            return;
        }
        set_transient($key, $value, $ttlSeconds);
    }

    private const LEDGER_MAX_ENTRIES = 1000;
    private const LEDGER_MAX_BYTES = 67108864; // 64MB (§3.4)
    /**
     * Ledger lock wait cap (fix round 2, audit seo 2): the old
     * GET_LOCK(...,2) let a cold wave serialize every transient
     * write behind a lock wait of up to 2s, which alone can
     * break the §7 catalog p95 of 350ms. Waiting is now bounded
     * to ~100ms total (try-lock + short retries); past that the
     * entry is simply not cached — the response stays inside
     * budget and the next request retries the fill.
     */
    private const LEDGER_LOCK_WAIT_MS = 100;

    /**
     * Ledger lock wait statistics for perf evidence (harness /
     * stampede tool read these; no payload data).
     *
     * @var array{acquired:int,refused:int,wait_ms_total:float,wait_ms_max:float}
     */
    public static array $ledgerLockStats = [
        'acquired' => 0, 'refused' => 0,
        'wait_ms_total' => 0.0, 'wait_ms_max' => 0.0,
    ];

    public static function resetLedgerLockStats(): void
    {
        self::$ledgerLockStats = [
            'acquired' => 0, 'refused' => 0,
            'wait_ms_total' => 0.0, 'wait_ms_max' => 0.0,
        ];
    }

    /**
     * Register/reserve one catalog transient in the ledger,
     * atomically (fix round 1): the count/bytes check and the
     * insert run under a MySQL named lock, so two concurrent
     * writers cannot both pass the 1,000-entry / 64MB caps.
     * Lock failure = refuse to cache (never unregistered).
     */
    private function ledgerReserve(string $key, mixed $value, int $ttl): bool
    {
        $started = microtime(true);
        $deadline = $started + self::LEDGER_LOCK_WAIT_MS / 1000;
        $lock = 0;
        while (true) {
            $lock = $this->db->get_var($this->db->prepare(
                'SELECT GET_LOCK(%s, %d)', 'jaam_ledger_catalog', 0));
            if (1 === (int) $lock || microtime(true) >= $deadline) {
                break;
            }
            usleep(5000);
        }
        $waitMs = (microtime(true) - $started) * 1000;
        self::$ledgerLockStats['wait_ms_total'] += $waitMs;
        self::$ledgerLockStats['wait_ms_max'] = max(
            self::$ledgerLockStats['wait_ms_max'], $waitMs);
        if (1 !== (int) $lock) {
            self::$ledgerLockStats['refused']++;
            return false;
        }
        self::$ledgerLockStats['acquired']++;
        try {
            return $this->ledgerReserveLocked($key, $value, $ttl);
        } finally {
            $this->db->get_var($this->db->prepare(
                'SELECT RELEASE_LOCK(%s)', 'jaam_ledger_catalog'));
        }
    }

    private function ledgerReserveLocked(string $key, mixed $value, int $ttl): bool
    {
        $table = (string) $this->db->prefix . 'jaam_transient_ledger';
        $bytes = strlen(serialize($value));
        // Expired rows are excluded inside the aggregate (fix
        // round 2): the old DELETE-expired on every write added
        // a write query to every cold fill under the ledger
        // lock; daily CacheCleanup owns physical removal.
        $row = $this->db->get_row($this->db->prepare(
            "SELECT COALESCE(SUM(expires_at > UTC_TIMESTAMP()), 0)"
            . " AS entries,"
            . " COALESCE(SUM(CASE WHEN expires_at > UTC_TIMESTAMP()"
            . " THEN byte_size ELSE 0 END), 0) AS bytes,"
            . " COALESCE(SUM(transient_key = %s"
            . " AND expires_at > UTC_TIMESTAMP()), 0) AS mine,"
            . " COALESCE(SUM(CASE WHEN transient_key = %s"
            . " AND expires_at > UTC_TIMESTAMP()"
            . " THEN byte_size ELSE 0 END), 0) AS my_bytes"
            . " FROM {$table} WHERE scope = 'catalog'",
            $key, $key));
        if (!is_object($row)) {
            return false; // ledger missing/unreadable: do not cache
        }
        $entries = (int) $row->entries - ((int) $row->mine > 0 ? 1 : 0);
        $total = (int) $row->bytes - (int) $row->my_bytes + $bytes;
        if ($entries + 1 > self::LEDGER_MAX_ENTRIES
            || $total > self::LEDGER_MAX_BYTES) {
            return false;
        }
        $ok = $this->db->query($this->db->prepare(
            "INSERT INTO {$table}"
            . ' (transient_key, scope, byte_size, expires_at)'
            . " VALUES (%s, 'catalog', %d,"
            . ' DATE_ADD(UTC_TIMESTAMP(), INTERVAL %d SECOND))'
            . ' ON DUPLICATE KEY UPDATE byte_size = VALUES(byte_size),'
            . ' expires_at = VALUES(expires_at)',
            $key, $bytes, max(1, $ttl)));
        return false !== $ok;
    }

    public function add(string $key, mixed $value, int $ttlSeconds): bool
    {
        if ($this->extCache()) {
            return (bool) wp_cache_add($key, $value, self::GROUP, $ttlSeconds);
        }
        return $this->optionAdd($key, $value, $ttlSeconds);
    }

    public function delete(string $key): void
    {
        if ($this->extCache()) {
            wp_cache_delete($key, self::GROUP);
            return;
        }
        if (!str_starts_with($key, 'jaam_lock_')
            && !str_starts_with($key, 'jaam_deg_')) {
            delete_transient($key);
        }
        if (str_starts_with($key, 'jaam_cat_')) {
            $this->db->query($this->db->prepare(
                'DELETE FROM ' . (string) $this->db->prefix
                . 'jaam_transient_ledger WHERE transient_key = %s', $key));
            return; // value keys never live in lock option rows
        }
        // Conditional release: only the exact row we read (§3.4
        // binary compare; never blind-delete another holder).
        $row = $this->optionRow($key);
        if (null !== $row) {
            $this->db->query($this->db->prepare(
                "DELETE FROM {$this->db->options}"
                . " WHERE BINARY option_name = %s AND BINARY option_value = %s",
                $key,
                $row
            ));
            $this->invalidateOptionCache($key);
        }
    }

    public function incr(string $key, int $ttlSeconds): ?int
    {
        if ($this->extCache()) {
            wp_cache_add($key, 0, self::GROUP, $ttlSeconds);
            $next = wp_cache_incr($key, 1, self::GROUP);
            if (false === $next) {
                wp_cache_add($key, 0, self::GROUP, $ttlSeconds);
                $next = wp_cache_incr($key, 1, self::GROUP);
            }
            return false === $next ? null : (int) $next;
        }
        // One atomic SQL increment; LAST_INSERT_ID carries our
        // own sequence number back on the same connection (§3.4).
        $ok = $this->db->query($this->db->prepare(
            "INSERT INTO {$this->db->options} (option_name, option_value, autoload)"
            . " VALUES (%s, '1', 'off')"
            . " ON DUPLICATE KEY UPDATE"
            . " option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1)",
            $key
        ));
        if (false === $ok) {
            return null;
        }
        $value = $this->db->get_var('SELECT LAST_INSERT_ID()');
        $this->invalidateOptionCache($key);
        return null === $value || (int) $value < 1 ? null : (int) $value;
    }

    /**
     * Atomic option-row lock/slot (§3.4): INSERT IGNORE wins only
     * with exactly one affected row; an expired row is taken over
     * only by binary CAS on its exact previous value.
     */
    private function optionAdd(string $key, mixed $value, int $ttlSeconds): bool
    {
        $stored = (string) $value . ':' . (time() + $ttlSeconds);
        // INSERT IGNORE first (fix round 3 stampede): the
        // round-2 SELECT-then-COUNT-then-INSERT made every
        // racer for an absent slot pay 3 queries in the
        // synchronized degrade wave (transient holder-crash
        // p95 588ms). One atomic insert decides the winner;
        // losers pay one expiry read for takeover. Growth cap
        // is checked by the winner only, after inserting:
        // overshoot is at most in-flight concurrency (as
        // round 2 already admitted), expired rows purge
        // before refusing, refusal deletes only our own row.
        $inserted = (int) $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO {$this->db->options}"
            . " (option_name, option_value, autoload)"
            . " VALUES (%s, %s, 'off')",
            $key,
            $stored
        ));
        $this->invalidateOptionCache($key);
        if (1 === $inserted) {
            if ($this->lockRowCount() > self::LOCK_CAP) {
                $this->purgeExpiredLockRows();
                if ($this->lockRowCount() > self::LOCK_CAP) {
                    $this->db->query($this->db->prepare(
                        "DELETE FROM {$this->db->options}"
                        . ' WHERE BINARY option_name = %s'
                        . ' AND BINARY option_value = %s',
                        $key, $stored));
                    $this->invalidateOptionCache($key);
                    return false; // bounded growth; degrade
                }
            }
            return true;
        }
        $existing = $this->optionRow($key);
        if (null === $existing) {
            return false; // lost a delete race; caller degrades
        }
        $expiry = (int) substr((string) strrchr($existing, ':'), 1);
        if ($expiry > time()) {
            return false;
        }
        $won = $this->db->query($this->db->prepare(
            "UPDATE {$this->db->options} SET option_value = %s"
            . " WHERE BINARY option_name = %s AND BINARY option_value = %s",
            $stored,
            $key,
            $existing
        ));
        $this->invalidateOptionCache($key);
        return 1 === (int) $won;
    }

    private function lockRowCount(): int
    {
        return (int) $this->db->get_var(
            "SELECT COUNT(*) FROM {$this->db->options}"
            . " WHERE option_name LIKE 'jaam\\_%' AND autoload = 'off'"
        );
    }

    /**
     * Delete expired lock/slot option rows (value `token:expiry`
     * with expiry in the past). Degrade-rate rows carry a plain
     * integer value and are cleaned by CacheCleanup instead.
     * Returns affected rows.
     */
    public function purgeExpiredLockRows(): int
    {
        $deleted = $this->db->query(
            "DELETE FROM {$this->db->options}"
            . " WHERE autoload = 'off'"
            . " AND (option_name LIKE 'jaam\\_lock\\_%'"
            . " OR option_name LIKE 'jaam\\_deg\\_%')"
            . " AND option_value REGEXP ':[0-9]+$'"
            . " AND CAST(SUBSTRING_INDEX(option_value, ':', -1)"
            . ' AS UNSIGNED) <= UNIX_TIMESTAMP()'
        );
        return false === $deleted ? 0 : (int) $deleted;
    }

    private function optionRow(string $key): ?string
    {
        $row = $this->db->get_var($this->db->prepare(
            "SELECT option_value FROM {$this->db->options}"
            . " WHERE BINARY option_name = %s",
            $key
        ));
        return null === $row ? null : (string) $row;
    }

    private function invalidateOptionCache(string $key): void
    {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($key, 'options');
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');
        }
    }

    private function extCache(): bool
    {
        return function_exists('wp_using_ext_object_cache')
            && wp_using_ext_object_cache();
    }
}
