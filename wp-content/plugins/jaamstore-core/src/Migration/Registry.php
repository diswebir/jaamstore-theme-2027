<?php
declare(strict_types=1);

namespace JaamStoreCore\Migration;

use JaamStoreCore\Catalog\IndexSchema;

/**
 * Single governing migration registry (00/04 §8, phase-3
 * integration E): ordered idempotent steps {id, checksum, up()},
 * applied steps recorded in jaam_migrations, current schema
 * version only in option jaam_schema_version. A checksum
 * mismatch on an applied step stops migration (no guessing);
 * a failed step leaves the previous healthy schema stamped.
 * Phase-2 tables stay owned by Options\SchemaSetup (its own
 * version option predates this registry); every phase-3+ table
 * is created only here. Multisite refusal happens in the plugin
 * main file before any step runs. DDL never runs per request:
 * ensureIfNeeded() is one autoloaded option read in steady state.
 */
final class Registry
{
    public const VERSION_OPTION = 'jaam_schema_version';

    /** @return list<string> every table suffix this registry owns */
    public static function suffixes(): array
    {
        return array_merge(
            IndexSchema::suffixes(),
            ['jaam_rate_limits', 'jaam_cache_generations',
             'jaam_transient_ledger', 'jaam_migrations']
        );
    }

    /**
     * Ordered steps. IndexSchema::step() is builder A's catalog
     * index; rate/cache/ledger bodies are the governing 00/04 §8
     * shapes verbatim (hash column binary collate derived from
     * $wpdb->charset at create time, never hardcoded).
     *
     * @return list<array{id:string,checksum:string,up:callable}>
     */
    public static function steps(): array
    {
        $steps = [IndexSchema::step()];
        foreach (self::extraTables() as $id => $tables) {
            $steps[] = [
                'id' => $id,
                'checksum' => hash('sha256', (string) json_encode($tables)),
                'up' => static fn (?object $wpdb = null): bool =>
                    self::createTables($tables, $wpdb),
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
        ];
    }

    /** Schema version = number of governing steps (stamped on success). */
    public static function version(): int
    {
        return count(self::steps());
    }

    /** True when DDL is needed (activation / version drift). */
    public static function needsSetup(): bool
    {
        if (!function_exists('get_option')) {
            return false;
        }
        return (int) get_option(self::VERSION_OPTION, 0) !== self::version();
    }

    /** Run pending steps iff the stored version differs. */
    public static function ensureIfNeeded(?object $wpdb = null): bool
    {
        if (!self::needsSetup()) {
            return false;
        }
        return self::run($wpdb)['ok'];
    }

    /**
     * Apply unapplied steps in order, recording each in
     * jaam_migrations. Idempotent: a re-run applies zero steps.
     *
     * @return array{ok:bool,applied:list<string>,mismatch:?string}
     */
    public static function run(?object $wpdb = null): array
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb) || !method_exists($wpdb, 'query')) {
            return ['ok' => false, 'applied' => [], 'mismatch' => null];
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        if (1 !== preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            return ['ok' => false, 'applied' => [], 'mismatch' => null];
        }
        $charset = method_exists($wpdb, 'get_charset_collate')
            ? (string) $wpdb->get_charset_collate() : '';
        if (false === $wpdb->query(
            "CREATE TABLE IF NOT EXISTS `{$prefix}jaam_migrations` ("
            . 'migration_id VARCHAR(96) NOT NULL,'
            . ' checksum CHAR(64) NOT NULL,'
            . ' applied_at DATETIME NOT NULL,'
            . " PRIMARY KEY (migration_id)) ENGINE=InnoDB {$charset}")) {
            return ['ok' => false, 'applied' => [], 'mismatch' => null];
        }
        $applied = [];
        foreach (self::steps() as $step) {
            $stored = method_exists($wpdb, 'get_var') && method_exists($wpdb, 'prepare')
                ? $wpdb->get_var($wpdb->prepare(
                    "SELECT checksum FROM `{$prefix}jaam_migrations`"
                    . ' WHERE migration_id = %s', $step['id']))
                : null;
            if (null !== $stored && '' !== (string) $stored) {
                if (!hash_equals($step['checksum'], (string) $stored)) {
                    // Checksum drift on an applied step: stop,
                    // never guess (00/04 §8).
                    return ['ok' => false, 'applied' => $applied,
                            'mismatch' => $step['id']];
                }
                continue;
            }
            if (true !== ($step['up'])($wpdb)) {
                return ['ok' => false, 'applied' => $applied, 'mismatch' => null];
            }
            $recorded = $wpdb->query($wpdb->prepare(
                "INSERT INTO `{$prefix}jaam_migrations`"
                . ' (migration_id, checksum, applied_at)'
                . ' VALUES (%s, %s, UTC_TIMESTAMP())'
                . ' ON DUPLICATE KEY UPDATE checksum = VALUES(checksum),'
                . ' applied_at = VALUES(applied_at)',
                $step['id'], $step['checksum']));
            if (false === $recorded) {
                return ['ok' => false, 'applied' => $applied, 'mismatch' => null];
            }
            $applied[] = $step['id'];
        }
        if (function_exists('update_option')) {
            update_option(self::VERSION_OPTION, self::version(), true);
            if (function_exists('get_option')
                && (int) get_option(self::VERSION_OPTION, 0) !== self::version()) {
                return ['ok' => false, 'applied' => $applied, 'mismatch' => null];
            }
        }
        return ['ok' => true, 'applied' => $applied, 'mismatch' => null];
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
        $bin = isset($wpdb->charset)
            && 1 === preg_match('/^[A-Za-z0-9_]+$/', (string) $wpdb->charset)
            ? 'COLLATE ' . $wpdb->charset . '_bin' : '';
        foreach ($tables as $suffix => $body) {
            $body = str_replace('{BIN}', $bin, $body);
            if (false === $wpdb->query(
                "CREATE TABLE IF NOT EXISTS `{$prefix}{$suffix}` {$body} {$charset}")) {
                return false;
            }
        }
        return true;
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
}
