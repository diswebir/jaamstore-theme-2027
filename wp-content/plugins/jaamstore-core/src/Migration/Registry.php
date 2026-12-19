<?php
declare(strict_types=1);

namespace JaamStoreCore\Migration;

use JaamStoreCore\Catalog\IndexSchema;

/**
 * Single governing migration registry (00/04 §8): ordered
 * idempotent steps {id, checksum, up()}, applied steps recorded
 * in jaam_migrations, current schema version only in option
 * jaam_schema_version. Phase-2 tables stay owned by
 * Options\SchemaSetup (its own version option predates this
 * registry); every phase-3+ table is created only here.
 * Multisite refusal happens in the plugin main file before any
 * step runs.
 *
 * Phase-3 fix round 1 (builder A; audit architect A3 /
 * wp-woo 7):
 * - Upgrade lock: run() executes under an atomic option-row
 *   lock (jaam_upgrade_lock, INSERT IGNORE + binary CAS
 *   takeover of an expired lock); a concurrent second run
 *   performs no DDL and reports locked=true.
 * - Checksums are pinned constants per step, never derived
 *   from current table bodies; a stored-checksum mismatch
 *   stops migration, is never overwritten, records health
 *   state, registers an admin notice and degrades via
 *   isDegraded()/health() for consumers (builder B/D).
 * - Self-heal: a dropped registry table with a healthy stamp
 *   is detected on ensureIfNeeded() (one SHOW TABLES query)
 *   and recreated; applied steps with present tables run no
 *   DDL.
 * - Failure backoff: a failed DDL records attempts/next_retry
 *   in jaam_migration_health and ensureIfNeeded() does not
 *   repeat DDL on every request; mismatch likewise waits
 *   until the stored checksum is repaired.
 * - Explicit SCHEMA_VERSION instead of step count; a newer
 *   stored version (downgrade) stops and degrades.
 */
final class Registry
{
    public const VERSION_OPTION = 'jaam_schema_version';
    public const HEALTH_OPTION = 'jaam_migration_health';
    public const LOCK_OPTION = 'jaam_upgrade_lock';
    /** Explicit schema version; bump with every new step. */
    public const SCHEMA_VERSION = 7;
    private const LOCK_TTL = 300;

    /**
     * Pinned step checksums (declared step identity). Editing a
     * step body without a new step breaks the pinning test.
     *
     * @var array<string,string>
     */
    private const CHECKSUMS = [
        '20261218_002_rate_limits' =>
            '85bceb66d89cf96f53492bec7f83467e2e4744ab7c4d56622da54e0a1a2258bf',
        '20261218_003_cache_generations' =>
            '1b5a9d1ce3b6ed64d4df8684b7b3e7612664a032c92960bc3f5e846141296f26',
        '20261218_004_transient_ledger' =>
            'd53806ed5fd1465c13ec2ba007642ba60598a47378e0b1d7b1ff97aed2cfbd0d',
        // Phase 5 doc 03 (builder C): jaam_landings DDL was
        // missing entirely — brand/facet landing reads suppressed
        // the absent table, so no landing could ever exist.
        '20261219_005_landings' =>
            '27e06ce645ad7a6a4da6c4d056697ba1cc014da16b9fe1f8f00dc49f28523448',
        // Phase 6 doc 01 (builder A): sessions + idempotency.
        '20261219_006_sessions_idempotency' => '9468cb599f819db05d3bd02b72cb2c6a47bc5855f964c5ca269a496d9b530e66',
        // Phase 6 doc 03 (builder C): tracking hash + claims.
        '20261219_007_orders' =>
            '0880d03214fa29f3d6bc44be489709ca77780f27303b7e88bc02d008a54390c9',
    ];

    private static bool $noticeRegistered = false;

    /** @return list<string> every table suffix this registry owns */
    public static function suffixes(): array
    {
        return array_merge(
            IndexSchema::suffixes(),
            ['jaam_rate_limits', 'jaam_cache_generations',
             'jaam_transient_ledger', 'jaam_landings',
             'jaam_sessions', 'jaam_idempotency', 'jaam_migrations',
             'jaam_order_tracking', 'jaam_notification_claims']
        );
    }

    /**
     * Ordered steps with pinned checksums.
     *
     * @return list<array{id:string,checksum:string,up:callable,tables:list<string>}>
     */
    public static function steps(): array
    {
        $steps = [IndexSchema::step()
            + ['tables' => IndexSchema::suffixes()]];
        foreach (self::extraTables() as $id => $tables) {
            $steps[] = [
                'id' => $id,
                'checksum' => self::CHECKSUMS[$id],
                'up' => static fn (?object $wpdb = null): bool =>
                    self::createTables($tables, $wpdb),
                'tables' => array_keys($tables),
            ];
        }
        return $steps;
    }

    /** @return array<string,array<string,string>> step id => suffix => CREATE body */
    public static function extraTables(): array
    {
        return [
            '20261218_002_rate_limits' => [
                'jaam_rate_limits' => "(
                    bucket_hash CHAR(64) NOT NULL {BIN},
                    window_start DATETIME NOT NULL,
                    count INT UNSIGNED NOT NULL DEFAULT 0,
                    expires_at DATETIME NOT NULL,
                    PRIMARY KEY (bucket_hash, window_start),
                    KEY expires_at (expires_at)
                ) ENGINE=InnoDB",
            ],
            '20261218_003_cache_generations' => [
                'jaam_cache_generations' => "(
                    scope VARCHAR(191) NOT NULL,
                    family ENUM('count','price','search') NOT NULL,
                    generation BIGINT UNSIGNED NOT NULL DEFAULT 0,
                    updated_at DATETIME NOT NULL,
                    PRIMARY KEY (scope, family)
                ) ENGINE=InnoDB",
            ],
            '20261218_004_transient_ledger' => [
                'jaam_transient_ledger' => "(
                    transient_key VARCHAR(191) NOT NULL,
                    scope VARCHAR(191) NOT NULL,
                    byte_size INT UNSIGNED NOT NULL DEFAULT 0,
                    expires_at DATETIME NOT NULL,
                    PRIMARY KEY (transient_key),
                    KEY scope_expires (scope, expires_at)
                ) ENGINE=InnoDB",
            ],
            // Governing schema 00/04 §8 exactly: brand rows keep
            // slug/base_path/definition/hashes NULL, facet rows
            // carry all four; active uniqueness rides
            // active_facet_hash (plain column, transactional).
            '20261219_005_landings' => [
                'jaam_landings' => "(
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    kind ENUM('brand','facet') NOT NULL,
                    landing_key VARCHAR(191) NOT NULL,
                    slug VARCHAR(191) NULL,
                    base_path VARCHAR(191) NULL,
                    facet_definition JSON NULL,
                    facet_definition_hash CHAR(64) NULL,
                    active_facet_hash CHAR(64) NULL,
                    title VARCHAR(191) NOT NULL DEFAULT '',
                    body_html TEXT NULL,
                    logo_attachment_id BIGINT UNSIGNED NULL,
                    is_active TINYINT(1) NOT NULL DEFAULT 0,
                    seo_owner_user_id BIGINT UNSIGNED NULL,
                    review_at DATE NULL,
                    updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    PRIMARY KEY (id),
                    UNIQUE KEY kind_landing_key (kind, landing_key),
                    UNIQUE KEY slug (slug),
                    UNIQUE KEY active_facet_hash (active_facet_hash)
                ) ENGINE=InnoDB",
            ],
            // Governing schema 00/04 §8 exactly (phase 6 doc 01):
            // wishlist/compare only, no cart column, no id
            // column; CAS on (session_hash, version); one
            // account row per user via UNIQUE(user_id).
            '20261219_006_sessions_idempotency' => [
                'jaam_sessions' => "(
                    session_hash CHAR(64) NOT NULL {BIN},
                    user_id BIGINT UNSIGNED NULL,
                    wishlist_ids JSON NOT NULL,
                    compare_ids JSON NOT NULL,
                    version BIGINT UNSIGNED NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    last_seen_at DATETIME NOT NULL,
                    expires_at DATETIME NOT NULL,
                    PRIMARY KEY (session_hash),
                    UNIQUE KEY user_id (user_id),
                    KEY expires_at (expires_at)
                ) ENGINE=InnoDB",
                'jaam_idempotency' => "(
                    scope VARCHAR(191) NOT NULL,
                    idempotency_key VARCHAR(64) NOT NULL,
                    endpoint VARCHAR(64) NOT NULL,
                    body_hash CHAR(64) NOT NULL {BIN},
                    status ENUM('in_progress','completed') NOT NULL,
                    response_redacted JSON NULL,
                    order_id BIGINT UNSIGNED NULL,
                    code_last4 CHAR(4) NULL,
                    owner_token CHAR(36) NOT NULL,
                    lease_expires_at DATETIME NOT NULL,
                    created_at DATETIME NOT NULL,
                    expires_at DATETIME NOT NULL,
                    UNIQUE KEY scope_key (scope, idempotency_key),
                    KEY expires_at (expires_at),
                    KEY order_id (order_id)
                ) ENGINE=InnoDB",
            ],
            // Governing 00/04 §8 exactly (phase 6 doc 03):
            // tracking hash UNIQUE, claim UNIQUE
            // (order_id,event,channel), suppress mapping on the
            // same ENUM; hash columns binary-collated.
            '20261219_007_orders' => [
                'jaam_order_tracking' => "(
                    order_id BIGINT UNSIGNED NOT NULL,
                    code_hash CHAR(64) NOT NULL {BIN},
                    code_last4 CHAR(4) NOT NULL,
                    mobile_hash CHAR(64) NOT NULL {BIN},
                    reissue_count INT UNSIGNED NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    reissued_at DATETIME NULL,
                    PRIMARY KEY (order_id),
                    UNIQUE KEY code_hash (code_hash)
                ) ENGINE=InnoDB",
                'jaam_notification_claims' => "(
                    order_id BIGINT UNSIGNED NOT NULL,
                    event VARCHAR(64) NOT NULL,
                    channel VARCHAR(96) NOT NULL,
                    status ENUM('sending','sent','failed','unknown')
                        NOT NULL DEFAULT 'sending',
                    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                    lease_expires_at DATETIME NULL,
                    next_retry_at DATETIME NULL,
                    last_error VARCHAR(191) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    UNIQUE KEY order_event_channel
                        (order_id, event, channel),
                    KEY status_next (status, next_retry_at)
                ) ENGINE=InnoDB",
            ],
        ];
    }

    /** Explicit schema version (stamped on success). */
    public static function version(): int
    {
        return self::SCHEMA_VERSION;
    }

    /**
     * Migration health for panel/degrade consumers:
     * {status:ok|failed|mismatch|downgrade, step, attempts,
     *  last_attempt, next_retry, message}.
     *
     * @return array<string,mixed>
     */
    public static function health(): array
    {
        $health = function_exists('get_option')
            ? get_option(self::HEALTH_OPTION, []) : [];
        $health = is_array($health) ? $health : [];
        return array_merge([
            'status' => 'ok', 'step' => '', 'attempts' => 0,
            'last_attempt' => 0, 'next_retry' => 0, 'message' => '',
        ], $health);
    }

    /** True when migration is failed/mismatched/downgraded. */
    public static function isDegraded(): bool
    {
        return 'ok' !== (self::health()['status'] ?? 'ok');
    }

    /** Admin warning for a degraded registry (registered once). */
    public static function registerAdminNotice(): void
    {
        if (self::$noticeRegistered || !function_exists('add_action')) {
            return;
        }
        self::$noticeRegistered = true;
        add_action('admin_notices', static function (): void {
            if (!self::isDegraded()) {
                return;
            }
            if (function_exists('current_user_can')
                && !current_user_can('manage_options')) {
                return;
            }
            $health = self::health();
            $message = 'جم‌استور: مهاجرت پایگاه داده کاتالوگ کامل نشده است'
                . ' (' . (string) $health['status']
                . ('' !== (string) $health['step']
                    ? '، گام ' . (string) $health['step'] : '')
                . '). جستجو و کش کاتالوگ در حالت تنزل‌یافته کار می‌کنند؛'
                . ' لطفاً با پشتیبانی فنی تماس بگیرید.';
            $escaped = function_exists('esc_html')
                ? esc_html($message) : htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
            echo '<div class="notice notice-error"><p>'
                . $escaped . '</p></div>';
        });
    }

    /** True when the stored version is behind the code version. */
    public static function needsSetup(): bool
    {
        if (!function_exists('get_option')) {
            return false;
        }
        return (int) get_option(self::VERSION_OPTION, 0) < self::version();
    }

    /**
     * Run migration iff needed: version drift, a dropped table
     * under a healthy stamp (self-heal), or a repaired
     * mismatch. Failed/mismatched states back off instead of
     * running DDL on every request. True when setup ran OK.
     */
    public static function ensureIfNeeded(?object $wpdb = null): bool
    {
        if (!function_exists('get_option')) {
            return false;
        }
        $stamp = (int) get_option(self::VERSION_OPTION, 0);
        $health = self::health();
        if ($stamp > self::version()) {
            if ('downgrade' !== $health['status']) {
                self::recordHealth('downgrade', '',
                    'stored schema version is newer than code');
            }
            self::registerAdminNotice();
            return false;
        }
        if ('mismatch' === $health['status']) {
            self::registerAdminNotice();
            if (!self::mismatchRepaired($wpdb, (string) $health['step'])) {
                return false; // no DDL repeat until repaired
            }
        }
        if ('failed' === $health['status']
            && (int) $health['next_retry'] > time()) {
            self::registerAdminNotice();
            return false; // backoff: no DDL per request
        }
        if ($stamp === self::version()
            && 'ok' === $health['status']
            && [] === self::missingTables($wpdb)) {
            return false; // steady state
        }
        return self::run($wpdb)['ok'];
    }

    /**
     * Apply unapplied steps in order under the upgrade lock,
     * recording each in jaam_migrations; recreate dropped
     * tables of applied steps. Idempotent.
     *
     * @return array{ok:bool,applied:list<string>,mismatch:?string,locked:bool}
     */
    public static function run(?object $wpdb = null): array
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb) || !method_exists($wpdb, 'query')) {
            return ['ok' => false, 'applied' => [],
                'mismatch' => null, 'locked' => false];
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        if (1 !== preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            return ['ok' => false, 'applied' => [],
                'mismatch' => null, 'locked' => false];
        }
        $lock = self::acquireLock($wpdb);
        if (false === $lock) {
            return ['ok' => false, 'applied' => [],
                'mismatch' => null, 'locked' => true];
        }
        try {
            return self::runLocked($wpdb, $prefix);
        } finally {
            if (is_string($lock)) {
                self::releaseLock($wpdb, $lock);
            }
        }
    }

    /**
     * @return array{ok:bool,applied:list<string>,mismatch:?string,locked:bool}
     */
    private static function runLocked(object $wpdb, string $prefix): array
    {
        $charset = method_exists($wpdb, 'get_charset_collate')
            ? (string) $wpdb->get_charset_collate() : '';
        $bin = self::binaryCollate($wpdb);
        if (false === $wpdb->query(
            "CREATE TABLE IF NOT EXISTS `{$prefix}jaam_migrations` ("
            . 'migration_id VARCHAR(96) NOT NULL,'
            . " checksum CHAR(64) NOT NULL {$bin},"
            . ' applied_at DATETIME NOT NULL,'
            . " PRIMARY KEY (migration_id)) ENGINE=InnoDB {$charset}")) {
            self::recordFailure('', 'migrations table DDL failed');
            return ['ok' => false, 'applied' => [],
                'mismatch' => null, 'locked' => false];
        }
        $missing = self::missingTables($wpdb);
        $applied = [];
        foreach (self::steps() as $step) {
            $stored = method_exists($wpdb, 'get_var')
                && method_exists($wpdb, 'prepare')
                ? $wpdb->get_var($wpdb->prepare(
                    "SELECT checksum FROM `{$prefix}jaam_migrations`"
                    . ' WHERE migration_id = %s', $step['id']))
                : null;
            if (null !== $stored && '' !== (string) $stored) {
                if (!hash_equals($step['checksum'], (string) $stored)) {
                    // Checksum drift: stop, warn, degrade; the
                    // stored checksum is never overwritten.
                    self::recordHealth('mismatch', $step['id'],
                        'stored checksum differs from pinned step checksum');
                    self::registerAdminNotice();
                    return ['ok' => false, 'applied' => $applied,
                        'mismatch' => $step['id'], 'locked' => false];
                }
                if ([] === array_intersect($step['tables'], $missing)) {
                    continue; // applied and present: no DDL
                }
                // Applied but a table was dropped: self-heal.
                if (true !== ($step['up'])($wpdb)) {
                    self::recordFailure($step['id'],
                        'self-heal DDL failed');
                    return ['ok' => false, 'applied' => $applied,
                        'mismatch' => null, 'locked' => false];
                }
                continue;
            }
            if (true !== ($step['up'])($wpdb)) {
                self::recordFailure($step['id'], 'step DDL failed');
                return ['ok' => false, 'applied' => $applied,
                    'mismatch' => null, 'locked' => false];
            }
            $recorded = $wpdb->query($wpdb->prepare(
                "INSERT INTO `{$prefix}jaam_migrations`"
                . ' (migration_id, checksum, applied_at)'
                . ' VALUES (%s, %s, UTC_TIMESTAMP())'
                . ' ON DUPLICATE KEY UPDATE applied_at = applied_at',
                $step['id'], $step['checksum']));
            if (false === $recorded) {
                self::recordFailure($step['id'],
                    'migration record insert failed');
                return ['ok' => false, 'applied' => $applied,
                    'mismatch' => null, 'locked' => false];
            }
            $applied[] = $step['id'];
        }
        if (function_exists('update_option')) {
            update_option(self::VERSION_OPTION, self::version(), true);
            if (function_exists('get_option')
                && (int) get_option(self::VERSION_OPTION, 0) !== self::version()) {
                self::recordFailure('', 'schema version stamp failed');
                return ['ok' => false, 'applied' => $applied,
                    'mismatch' => null, 'locked' => false];
            }
        }
        self::recordHealth('ok', '', '');
        return ['ok' => true, 'applied' => $applied,
            'mismatch' => null, 'locked' => false];
    }

    /**
     * Registry table suffixes missing from the database (one
     * SHOW TABLES query; empty when it cannot be checked).
     *
     * @return list<string>
     */
    public static function missingTables(?object $wpdb = null): array
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_col')
            || !method_exists($wpdb, 'prepare')) {
            return [];
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        if (1 !== preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            return [];
        }
        $pattern = method_exists($wpdb, 'esc_like')
            ? $wpdb->esc_like($prefix . 'jaam_') . '%'
            : $prefix . 'jaam_%';
        $existing = $wpdb->get_col($wpdb->prepare(
            'SHOW TABLES LIKE %s', $pattern));
        if (!is_array($existing)) {
            return [];
        }
        $present = [];
        foreach ($existing as $table) {
            $table = (string) $table;
            if (str_starts_with($table, $prefix)) {
                $present[substr($table, strlen($prefix))] = true;
            }
        }
        return array_values(array_filter(self::suffixes(),
            static fn (string $suffix): bool => !isset($present[$suffix])));
    }

    /**
     * Idempotent CREATE for one step's tables. {BIN} becomes the
     * binary collate derived from $wpdb->charset (00/04 §8 hash
     * columns), or nothing when the charset is unknown.
     *
     * @param array<string,string> $tables suffix => CREATE body
     */
    public static function createTables(array $tables, ?object $wpdb = null): bool
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb) || !method_exists($wpdb, 'query')) {
            return false;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        if (1 !== preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            return false;
        }
        $charset = method_exists($wpdb, 'get_charset_collate')
            ? (string) $wpdb->get_charset_collate() : '';
        $bin = self::binaryCollate($wpdb);
        foreach ($tables as $suffix => $body) {
            $body = str_replace('{BIN}', $bin, $body);
            if (false === $wpdb->query(
                "CREATE TABLE IF NOT EXISTS `{$prefix}{$suffix}` {$body} {$charset}")) {
                return false;
            }
            if (!self::isBaseTable($wpdb, $prefix . $suffix)) {
                // A VIEW (or other object) squatting on the name
                // makes CREATE IF NOT EXISTS a silent no-op;
                // claiming success would stamp a broken schema
                // (live mysql-rollback evidence, fix round 2).
                return false;
            }
        }
        return true;
    }

    /**
     * True unless information_schema proves the object is not
     * a base table (VIEW etc.). Unverifiable (unit fakes with
     * no information_schema) passes; a real database always
     * answers for an object CREATE just touched.
     */
    public static function isBaseTable(object $wpdb, string $table): bool
    {
        if (!method_exists($wpdb, 'get_var')
            || !method_exists($wpdb, 'prepare')) {
            return true;
        }
        $type = $wpdb->get_var($wpdb->prepare(
            'SELECT TABLE_TYPE FROM information_schema.TABLES'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
            $table));
        return null === $type || 'BASE TABLE' === (string) $type;
    }

    /** Drop every registry table (uninstall only). */
    public static function dropTables(?object $wpdb = null): void
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb) || !method_exists($wpdb, 'query')) {
            return;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        if (1 !== preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            return;
        }
        foreach (self::suffixes() as $suffix) {
            $wpdb->query("DROP TABLE IF EXISTS `{$prefix}{$suffix}`");
        }
    }

    /**
     * Atomic upgrade lock on the options row: INSERT IGNORE
     * wins; an expired lock is taken over only by binary CAS
     * on its exact previous value. Returns the lock token,
     * true when no options table is available to lock on
     * (unit fakes), or false when another upgrade holds it.
     */
    private static function acquireLock(object $wpdb): string|bool
    {
        if (empty($wpdb->options) || !method_exists($wpdb, 'prepare')
            || !method_exists($wpdb, 'get_var')) {
            return true;
        }
        $token = bin2hex(random_bytes(16));
        $value = $token . ':' . (time() + self::LOCK_TTL);
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options}"
            . ' WHERE BINARY option_name = %s', self::LOCK_OPTION));
        if (null !== $existing) {
            $expiry = (int) substr((string) strrchr((string) $existing, ':'), 1);
            if ($expiry > time()) {
                return false;
            }
            $won = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s"
                . ' WHERE BINARY option_name = %s'
                . ' AND BINARY option_value = %s',
                $value, self::LOCK_OPTION, (string) $existing));
            return 1 === (int) $won ? $value : false;
        }
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options}"
            . " (option_name, option_value, autoload)"
            . " VALUES (%s, %s, 'off')",
            self::LOCK_OPTION, $value));
        if (false === $inserted) {
            return false;
        }
        return 1 === (int) $inserted ? $value : false;
    }

    private static function releaseLock(object $wpdb, string $value): void
    {
        if (empty($wpdb->options) || !method_exists($wpdb, 'prepare')) {
            return;
        }
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options}"
            . ' WHERE BINARY option_name = %s'
            . ' AND BINARY option_value = %s',
            self::LOCK_OPTION, $value));
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(self::LOCK_OPTION, 'options');
        }
    }

    /** Has an admin repaired the stored checksum since mismatch? */
    private static function mismatchRepaired(?object $wpdb, string $stepId): bool
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')
            || !method_exists($wpdb, 'prepare')) {
            return false;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        foreach (self::steps() as $step) {
            if ($step['id'] !== $stepId) {
                continue;
            }
            $stored = $wpdb->get_var($wpdb->prepare(
                "SELECT checksum FROM `{$prefix}jaam_migrations`"
                . ' WHERE migration_id = %s', $stepId));
            return null !== $stored
                && hash_equals($step['checksum'], (string) $stored);
        }
        return false;
    }

    private static function recordFailure(string $step, string $message): void
    {
        $health = self::health();
        $attempts = 'failed' === $health['status']
            ? (int) $health['attempts'] + 1 : 1;
        $backoff = min(3600, 60 * (2 ** min(6, $attempts - 1)));
        self::recordHealth('failed', $step, $message,
            $attempts, time() + $backoff);
        self::registerAdminNotice();
    }

    private static function recordHealth(
        string $status,
        string $step,
        string $message,
        int $attempts = 0,
        int $nextRetry = 0,
    ): void {
        if (!function_exists('update_option')) {
            return;
        }
        update_option(self::HEALTH_OPTION, [
            'status' => $status, 'step' => $step,
            'attempts' => $attempts, 'last_attempt' => time(),
            'next_retry' => $nextRetry, 'message' => $message,
        ], false);
    }

    private static function binaryCollate(object $wpdb): string
    {
        return isset($wpdb->charset)
            && 1 === preg_match('/^[A-Za-z0-9_]+$/', (string) $wpdb->charset)
            ? 'COLLATE ' . $wpdb->charset . '_bin' : '';
    }
}
