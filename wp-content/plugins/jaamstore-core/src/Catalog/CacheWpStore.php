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
        $value = get_transient($key);
        if (false !== $value) {
            return $value;
        }
        // Lock/slot rows live in options as "token:expiry" (§3.4).
        $row = $this->optionRow($key);
        if (null === $row) {
            return null;
        }
        $pos = strrpos($row, ':');
        if (false === $pos || (int) substr($row, $pos + 1) <= time()) {
            return null;
        }
        return substr($row, 0, $pos);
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
     * Register/reserve one catalog transient in the ledger,
     * atomically (fix round 1): the count/bytes check and the
     * insert run under a MySQL named lock, so two concurrent
     * writers cannot both pass the 1,000-entry / 64MB caps.
     * Lock failure = refuse to cache (never unregistered).
     */
    private function ledgerReserve(string $key, mixed $value, int $ttl): bool
    {
        $lock = $this->db->get_var($this->db->prepare(
            'SELECT GET_LOCK(%s, %d)', 'jaam_ledger_catalog', 2));
        if (1 !== (int) $lock) {
            return false;
        }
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
        // Expired rows free their budget first (§3.4).
        $this->db->query(
            "DELETE FROM {$table} WHERE expires_at <= UTC_TIMESTAMP()");
        $row = $this->db->get_row($this->db->prepare(
            "SELECT COUNT(*) AS entries,"
            . " COALESCE(SUM(byte_size), 0) AS bytes,"
            . " COALESCE(SUM(transient_key = %s), 0) AS mine,"
            . " COALESCE(SUM(CASE WHEN transient_key = %s"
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
        delete_transient($key);
        if (str_starts_with($key, 'jaam_cat_')) {
            $this->db->query($this->db->prepare(
                'DELETE FROM ' . (string) $this->db->prefix
                . 'jaam_transient_ledger WHERE transient_key = %s', $key));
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
        $existing = $this->db->get_var($this->db->prepare(
            "SELECT option_value FROM {$this->db->options}"
            . " WHERE BINARY option_name = %s",
            $key
        ));
        if (null !== $existing) {
            $expiry = (int) substr((string) strrchr((string) $existing, ':'), 1);
            if ($expiry > time()) {
                return false;
            }
            $won = $this->db->query($this->db->prepare(
                "UPDATE {$this->db->options} SET option_value = %s"
                . " WHERE BINARY option_name = %s AND BINARY option_value = %s",
                $stored,
                $key,
                (string) $existing
            ));
            $this->invalidateOptionCache($key);
            return 1 === (int) $won;
        }
        $lockRows = $this->lockRowCount();
        if ($lockRows >= self::LOCK_CAP) {
            // Expired lock/slot rows must not block new locks
            // forever (fix round 1): purge them, then recount.
            $this->purgeExpiredLockRows();
            $lockRows = $this->lockRowCount();
        }
        if ($lockRows >= self::LOCK_CAP) {
            // Bounded growth (§3.4): no new lock row; caller degrades.
            return false;
        }
        // Conditional insert re-checks the cap in the same
        // statement, so concurrent cold keys cannot both pass a
        // stale count and grow options without bound.
        $inserted = $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO {$this->db->options}"
            . " (option_name, option_value, autoload)"
            . " SELECT %s, %s, 'off' FROM DUAL WHERE"
            . " (SELECT COUNT(*) FROM {$this->db->options}"
            . " WHERE option_name LIKE 'jaam\\_%' AND autoload = 'off')"
            . ' < %d',
            $key,
            $stored,
            self::LOCK_CAP
        ));
        $this->invalidateOptionCache($key);
        return 1 === (int) $inserted;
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
