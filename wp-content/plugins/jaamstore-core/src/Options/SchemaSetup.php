<?php
declare(strict_types=1);

namespace JaamStoreCore\Options;

use JaamStoreCore\Roles\AuditLog;

/**
 * Versioned table setup (fix round 1 wp-woo #5 / seo-perf #2 /
 * architect A9): DDL runs ONLY on activation or when the stored
 * schema version differs — never on every request, never on a
 * front-end preview, never inside OptionsStore::make(). The
 * per-request check is one autoloaded option read.
 */
final class SchemaSetup
{
    // v4 (fix round 7 integration, ADR-030): price batch/item
    // status widened varchar(16) -> varchar(32). Item status
    // 'rollback_conflict' is 17 chars and batch status
    // 'rollback_blocked' is exactly 16; varchar(16) truncated
    // the item status on save (strict SQL: insert error), so a
    // resumed partial-conflict rollback lost its conflicts.
    // v5 (fix round 9, architect blocked lifecycle): batches
    // gain blocked_at so retention runs from the blocked
    // instant, not silently from apply (day-89 block pruned
    // on day 91). Column migrations derive from tables().
    public const VERSION = 5;
    public const VERSION_OPTION = 'jaam_core_schema_version';

    /** All core tables (suffix => CREATE body without table name). */
    public static function tables(): array
    {
        return [
            'jaam_option_revisions' => "(
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                tab VARCHAR(32) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                revision_number BIGINT UNSIGNED NOT NULL DEFAULT 0,
                option_value LONGTEXT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id)
            )",
            'jaam_import_tokens' => "(
                token_hash CHAR(64) NOT NULL,
                payload LONGTEXT NOT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'pending',
                expires_at BIGINT NOT NULL,
                PRIMARY KEY (token_hash),
                KEY status_expires (status, expires_at)
            )",
            'jaam_price_batches' => "(
                batch_id varchar(64) NOT NULL,
                parent_batch_id varchar(64) NULL,
                actor_id bigint NOT NULL DEFAULT 0,
                source varchar(16) NOT NULL DEFAULT 'grid',
                status varchar(32) NOT NULL DEFAULT 'preview',
                apply_token_hash char(64) NULL,
                token_expires_at bigint NULL,
                snapshot_hash char(64) NULL,
                report longtext NULL,
                created_at bigint NOT NULL DEFAULT 0,
                applied_at bigint NULL,
                claimed_at bigint NULL,
                blocked_at bigint NULL,
                PRIMARY KEY (batch_id),
                KEY status_created (status, created_at)
            )",
            'jaam_price_batch_items' => "(
                id bigint NOT NULL AUTO_INCREMENT,
                batch_id varchar(64) NOT NULL,
                product_id bigint NOT NULL,
                sku varchar(191) NOT NULL DEFAULT '',
                regular_before bigint NULL,
                sale_before bigint NULL,
                regular_after bigint NULL,
                sale_after bigint NULL,
                stock_status_before varchar(20) NOT NULL DEFAULT '',
                stock_status_after varchar(20) NOT NULL DEFAULT '',
                status varchar(32) NOT NULL DEFAULT 'changed',
                reasons varchar(255) NOT NULL DEFAULT '',
                PRIMARY KEY (id),
                KEY batch_id (batch_id),
                KEY status (status)
            )",
            'jaam_price_history' => "(
                id bigint NOT NULL AUTO_INCREMENT,
                product_id bigint NOT NULL,
                regular_price bigint NULL,
                sale_price bigint NULL,
                source varchar(32) NOT NULL DEFAULT '',
                actor_id bigint NOT NULL DEFAULT 0,
                created_at bigint NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY product_created (product_id, created_at)
            )",
            'jaam_product_name_history' => "(
                id bigint NOT NULL AUTO_INCREMENT,
                product_id bigint NOT NULL,
                title varchar(255) NOT NULL DEFAULT '',
                normalized varchar(255) NOT NULL DEFAULT '',
                abandoned_at bigint NULL,
                created_at bigint NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY product_created (product_id, created_at),
                KEY abandoned (abandoned_at)
            )",
            AuditLog::TABLE_SUFFIX => "(
                id bigint NOT NULL AUTO_INCREMENT,
                event varchar(48) NOT NULL,
                actor_id bigint NOT NULL DEFAULT 0,
                object_type varchar(32) NOT NULL DEFAULT '',
                object_id bigint NOT NULL DEFAULT 0,
                details longtext NULL,
                created_at bigint NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY event_created (event, created_at),
                KEY actor_created (actor_id, created_at)
            )",
        ];
    }

    /** True when DDL is needed (activation / version drift). */
    public static function needsSetup(): bool
    {
        if (!function_exists('get_option')) {
            return false;
        }
        return (int) get_option(self::VERSION_OPTION, 0) !== self::VERSION;
    }

    /**
     * Expected columns per table, parsed from the CREATE bodies
     * (fix round 3, architect C6): the table definition is the
     * single truth — a hand-kept migration map covering only
     * status/claimed_at meant any other dropped/added column
     * silently never landed, and self-heal recreated dropped
     * TABLES but not dropped COLUMNS.
     *
     * @return array<string,array<string,string>> suffix => column => definition
     */
    public static function expectedColumns(): array
    {
        $out = [];
        foreach (self::tables() as $suffix => $body) {
            $columns = [];
            foreach (preg_split('/\R/', $body) ?: [] as $line) {
                $line = trim(rtrim(trim($line), ','));
                if ('' === $line || '(' === $line || ')' === $line
                    || 1 === preg_match('/^(PRIMARY KEY|KEY|UNIQUE|CONSTRAINT|INDEX)\b/i', $line)) {
                    continue;
                }
                if (1 === preg_match('/^([a-z_][a-z0-9_]*)\s+(.+)$/i', $line, $m)) {
                    $columns[strtolower($m[1])] = trim($m[2]);
                }
            }
            $out[$suffix] = $columns;
        }
        return $out;
    }

    /**
     * Column migrations for existing tables: every expected
     * column (CREATE TABLE IF NOT EXISTS never adds columns).
     * Historical notes: v1->v2 import tokens gained status,
     * v2->v3 batches gained claimed_at — both are in the table
     * bodies now, so the derived map covers them and every
     * future column automatically; map-vs-definition drift is
     * impossible by construction.
     *
     * @return array<string,array<string,string>> suffix => column => definition
     */
    public static function columnMigrations(): array
    {
        return self::expectedColumns();
    }

    /**
     * Create/migrate tables iff the stored version differs.
     * Returns true when DDL ran and succeeded. Safe on init:
     * the check is one autoloaded option read.
     */
    public static function ensureIfNeeded(?object $wpdb = null): bool
    {
        if (!self::needsSetup()) {
            return false;
        }
        return self::createTables($wpdb);
    }

    /** Transient marking a passed self-heal column check. */
    public const SELF_HEAL_TRANSIENT = 'jaam_schema_selfheal_ok';
    /** Self-heal recheck interval (seconds). */
    public const SELF_HEAL_TTL = 3600;

    /**
     * Self-heal (fix round 2 B6 + round 3 C6): even with a
     * matching version stamp, a manually DROPped table OR
     * column is recreated. Fix round 4 (seo-perf): the
     * information_schema.columns query no longer runs on
     * EVERY admin_init — a passed check is cached in a
     * transient for SELF_HEAL_TTL, so the steady-state cost
     * is the version-stamp option read plus one transient
     * read, and a dropped table/column is still healed
     * within the hour (immediately on version drift or
     * activation). An explicitly injected $wpdb (tests,
     * repair tooling) always runs the real check.
     */
    public static function ensureWithSelfHeal(?object $wpdb = null): bool
    {
        if (self::needsSetup()) {
            return self::createTables($wpdb);
        }
        if (null === $wpdb && function_exists('get_transient')
            && get_transient(self::SELF_HEAL_TRANSIENT)) {
            return false; // checked within the hour: no DDL query
        }
        $healed = self::selfHealCheck($wpdb);
        if (!$healed && null === $wpdb && function_exists('set_transient')) {
            // Check passed (nothing missing): cache it. A heal
            // that ran DDL does not cache — the next load
            // re-verifies the recreated schema once.
            set_transient(self::SELF_HEAL_TRANSIENT, self::VERSION,
                self::SELF_HEAL_TTL);
        }
        return $healed;
    }

    private static function selfHealCheck(?object $wpdb = null): bool
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb) || !method_exists($wpdb, 'prepare')) {
            return false;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $names = array_map(
            static fn (string $suffix): string => $prefix . $suffix,
            array_keys(self::tables())
        );
        $placeholders = implode(',', array_fill(0, count($names), '%s'));
        if (method_exists($wpdb, 'get_results')) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT table_name, column_name FROM information_schema.columns "
                . "WHERE table_schema = DATABASE() AND table_name IN ({$placeholders})",
                ...$names
            ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
            if (!is_array($rows)) {
                return self::createTables($wpdb);
            }
            $present = [];
            foreach ($rows as $row) {
                $table = is_array($row) ? (string) ($row['table_name'] ?? '')
                    : (string) ($row->table_name ?? '');
                $column = is_array($row) ? (string) ($row['column_name'] ?? '')
                    : (string) ($row->column_name ?? '');
                $present[strtolower($table)][strtolower($column)] = true;
            }
            foreach (self::expectedColumns() as $suffix => $columns) {
                foreach (array_keys($columns) as $column) {
                    if (empty($present[strtolower($prefix . $suffix)][$column])) {
                        return self::createTables($wpdb);
                    }
                }
            }
            return false;
        }
        if (!method_exists($wpdb, 'get_col')) {
            return false;
        }
        $found = $wpdb->get_col($wpdb->prepare(
            "SELECT table_name FROM information_schema.tables "
            . "WHERE table_schema = DATABASE() AND table_name IN ({$placeholders})",
            ...$names
        ));
        if (!is_array($found) || count($found) < count($names)) {
            return self::createTables($wpdb);
        }
        return false;
    }

    /**
     * Unconditional idempotent DDL (activation hook). Fix round
     * 2: every query result is checked and the version stamp is
     * written ONLY on full success — a failed DDL (permission,
     * charset, partial deploy) previously stamped success and
     * permanently skipped setup. Tables are verified to exist
     * before stamping.
     */
    public static function createTables(?object $wpdb = null): bool
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb) || !method_exists($wpdb, 'query')) {
            return false;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $charset = method_exists($wpdb, 'get_charset_collate')
            ? (string) $wpdb->get_charset_collate() : '';
        foreach (self::tables() as $suffix => $body) {
            if (false === $wpdb->query(
                "CREATE TABLE IF NOT EXISTS {$prefix}{$suffix} {$body} {$charset}")) {
                return false; // no stamp: next ensure retries
            }
        }
        foreach (self::columnMigrations() as $suffix => $columns) {
            foreach ($columns as $column => $definition) {
                if (!method_exists($wpdb, 'get_col') || !method_exists($wpdb, 'prepare')) {
                    return false;
                }
                $cols = $wpdb->get_col($wpdb->prepare(
                    "SHOW COLUMNS FROM {$prefix}{$suffix} LIKE %s", $column
                ));
                if (empty($cols)) {
                    // A dropped AUTO_INCREMENT id took its primary
                    // key with it; re-add both in one ALTER.
                    $sql = "ALTER TABLE {$prefix}{$suffix} "
                        . "ADD COLUMN {$column} {$definition}"
                        . (str_contains(strtoupper($definition), 'AUTO_INCREMENT')
                            ? ", ADD PRIMARY KEY ({$column})" : '');
                    if (false === $wpdb->query($sql)) {
                        return false;
                    }
                }
            }
        }
        // Widen narrow varchar columns (v4, ADR-030): CREATE
        // TABLE IF NOT EXISTS and ADD COLUMN never change an
        // existing column's width, so compare the live type
        // against the definition and MODIFY only when narrower.
        // Idempotent: a column already at/above the defined
        // width is untouched. A $wpdb without get_results (unit
        // fakes) or a row without a parseable Type skips the
        // check; real wpdb always reports Type.
        if (method_exists($wpdb, 'get_results') && method_exists($wpdb, 'prepare')) {
            foreach (self::columnMigrations() as $suffix => $columns) {
                foreach ($columns as $column => $definition) {
                    if (1 !== preg_match('/^varchar\((\d+)\)/i', $definition, $want)) {
                        continue;
                    }
                    $rows = $wpdb->get_results($wpdb->prepare(
                        "SHOW COLUMNS FROM {$prefix}{$suffix} LIKE %s", $column
                    ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
                    $row = is_array($rows) ? ($rows[0] ?? null) : null;
                    $type = is_array($row) ? (string) ($row['Type'] ?? '')
                        : (is_object($row) ? (string) ($row->Type ?? '') : '');
                    if (1 === preg_match('/^varchar\((\d+)\)/i', $type, $have)
                        && (int) $have[1] < (int) $want[1]) {
                        if (false === $wpdb->query(
                            "ALTER TABLE {$prefix}{$suffix} "
                            . "MODIFY COLUMN {$column} {$definition}")) {
                            return false; // no stamp: retry next ensure
                        }
                    }
                }
            }
        }
        // Verify every table really exists before stamping.
        if (method_exists($wpdb, 'get_col') && method_exists($wpdb, 'prepare')) {
            $names = array_map(
                static fn (string $suffix): string => $prefix . $suffix,
                array_keys(self::tables())
            );
            $placeholders = implode(',', array_fill(0, count($names), '%s'));
            $found = $wpdb->get_col($wpdb->prepare(
                "SELECT table_name FROM information_schema.tables "
                . "WHERE table_schema = DATABASE() AND table_name IN ({$placeholders})",
                ...$names
            ));
            if (!is_array($found) || count($found) < count($names)) {
                return false;
            }
        }
        if (function_exists('update_option')) {
            update_option(self::VERSION_OPTION, self::VERSION, true);
            // Stamp checked by read-back (fix round 3, C6):
            // update_option returns false for an unchanged value
            // too, so the stored value is the only honest proof.
            // A failed stamp write returns false and the next
            // ensure retries instead of claiming success.
            if (function_exists('get_option')
                && (int) get_option(self::VERSION_OPTION, 0) !== self::VERSION) {
                return false;
            }
        }
        return true;
    }

    /** Drop every core table (uninstall only). */
    public static function dropTables(?object $wpdb = null): void
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb) || !method_exists($wpdb, 'query')) {
            return;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        foreach (array_keys(self::tables()) as $suffix) {
            $wpdb->query("DROP TABLE IF EXISTS {$prefix}{$suffix}");
        }
    }
}
