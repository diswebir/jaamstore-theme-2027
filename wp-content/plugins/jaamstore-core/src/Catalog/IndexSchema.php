<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Three typed catalog index tables (phase-3 step-1 §3.2,
 * JS-P3-T01). Exactly three tables, real site prefix, InnoDB,
 * charset/collate only from $wpdb->get_charset_collate().
 * Creation is idempotent and exposed as a migration step
 * descriptor for the single governing migration registry
 * (00/04 §8) — the integrator registers step() there; this
 * class never runs DDL per request and theme activation never
 * calls it. Multisite activation is refused in the plugin main
 * file before any table exists (00/02 §2.1).
 */
final class IndexSchema
{
    /** Index data version (schema + normalizer); bump => backfill. */
    public const INDEX_VERSION = 1;
    public const STEP_ID = '20261218_001_catalog_index';
    /**
     * Frozen step checksum (phase-3 fix round 1, builder A;
     * audit architect A3): the checksum is the step's declared
     * identity, pinned in code — not derived from the current
     * table bodies at runtime, so a body edit can never silently
     * change an applied step's checksum and wedge migration.
     * Schema evolution happens only through a new registry
     * step; a unit test pins this value to hash(tables()) so
     * editing the bodies without a new step breaks the suite.
     */
    public const CHECKSUM =
        '51b18952359424e585fdd5a9bef0d795d715f64ec3d86132d987e52af6e7288d';

    /** @return list<string> table suffixes, canonical order */
    public static function suffixes(): array
    {
        return ['jaam_catalog_index', 'jaam_catalog_tokens', 'jaam_catalog_facets'];
    }

    /** @return array<string,string> suffix => full table name */
    public static function tableNames(string $prefix): array
    {
        $out = [];
        foreach (self::suffixes() as $suffix) {
            $out[$suffix] = $prefix . $suffix;
        }
        return $out;
    }

    /** Migration-registry step descriptor (00/04 §8 shape). */
    public static function step(): array
    {
        return ['id' => self::STEP_ID,
            'checksum' => self::CHECKSUM,
            'up' => static fn (?object $wpdb = null): bool => self::createTables($wpdb)];
    }

    /** @return array<string,string> suffix => CREATE body (no table name) */
    public static function tables(): array
    {
        return [
            'jaam_catalog_index' => "(
                product_id BIGINT UNSIGNED NOT NULL,
                product_type VARCHAR(20) NOT NULL DEFAULT 'simple',
                sku_norm VARCHAR(100) NULL,
                title_norm VARCHAR(255) NOT NULL DEFAULT '',
                brand_key VARCHAR(64) NULL,
                brand_source VARCHAR(20) NULL,
                storage_mb_min INT UNSIGNED NULL,
                storage_mb_max INT UNSIGNED NULL,
                ram_mb_min INT UNSIGNED NULL,
                ram_mb_max INT UNSIGNED NULL,
                price_min BIGINT NULL,
                price_max BIGINT NULL,
                can_order TINYINT(1) NOT NULL DEFAULT 0,
                stock_status VARCHAR(20) NOT NULL DEFAULT 'instock',
                visibility VARCHAR(20) NOT NULL DEFAULT 'visible',
                has_image TINYINT(1) NOT NULL DEFAULT 0,
                total_sales INT UNSIGNED NOT NULL DEFAULT 0,
                average_rating DECIMAL(3,2) NOT NULL DEFAULT 0,
                date_created_gmt DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
                date_modified_gmt DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
                source_hash CHAR(64) NOT NULL,
                index_version INT UNSIGNED NOT NULL DEFAULT 0,
                indexed_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
                PRIMARY KEY (product_id),
                KEY brand_order (brand_key, can_order, has_image, date_created_gmt, product_id),
                KEY price_order (price_min, can_order, product_id),
                KEY price_desc_order (price_min DESC, can_order, product_id),
                KEY default_order (can_order, has_image, total_sales, date_created_gmt, product_id),
                KEY created_order (date_created_gmt, product_id),
                KEY sku (sku_norm, product_id),
                KEY visibility_order (visibility, can_order, product_id)
            ) ENGINE=InnoDB",
            'jaam_catalog_tokens' => "(
                product_id BIGINT UNSIGNED NOT NULL,
                token VARCHAR(64) NOT NULL,
                token_type VARCHAR(20) NOT NULL,
                weight TINYINT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (product_id, token, token_type),
                KEY lookup (token, weight, product_id)
            ) ENGINE=InnoDB",
            'jaam_catalog_facets' => "(
                product_id BIGINT UNSIGNED NOT NULL,
                facet_key VARCHAR(64) NOT NULL,
                facet_value VARCHAR(64) NOT NULL,
                facet_label VARCHAR(120) NOT NULL DEFAULT '',
                numeric_value BIGINT NULL,
                PRIMARY KEY (product_id, facet_key, facet_value),
                KEY facet_lookup (facet_key, facet_value, product_id)
            ) ENGINE=InnoDB",
        ];
    }

    /**
     * Idempotent create/migrate: CREATE TABLE IF NOT EXISTS plus
     * ADD COLUMN for any expected column missing on an existing
     * table. Returns false (no success claim) on any DDL failure
     * so the caller retries instead of stamping success.
     */
    public static function createTables(?object $wpdb = null): bool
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
        foreach (self::tables() as $suffix => $body) {
            if (false === $wpdb->query(
                "CREATE TABLE IF NOT EXISTS `{$prefix}{$suffix}` {$body} {$charset}")) {
                return false;
            }
            if (!\JaamStoreCore\Migration\Registry::isBaseTable(
                $wpdb, $prefix . $suffix)) {
                return false; // VIEW squatting on the name
            }
        }
        // Column-level idempotent migration for existing tables.
        if (method_exists($wpdb, 'get_col') && method_exists($wpdb, 'prepare')) {
            foreach (self::expectedColumns() as $suffix => $columns) {
                foreach ($columns as $column => $definition) {
                    $found = $wpdb->get_col($wpdb->prepare(
                        "SHOW COLUMNS FROM `{$prefix}{$suffix}` LIKE %s", $column));
                    if (empty($found) && false === $wpdb->query(
                        "ALTER TABLE `{$prefix}{$suffix}` ADD COLUMN `{$column}` {$definition}")) {
                        return false;
                    }
                }
            }
        }
        return true;
    }

    /** @return array<string,array<string,string>> suffix => column => definition */
    public static function expectedColumns(): array
    {
        $out = [];
        foreach (self::tables() as $suffix => $body) {
            $columns = [];
            foreach (preg_split('/\R/', $body) ?: [] as $line) {
                $line = trim(rtrim(trim($line), ','));
                if ('' === $line || '(' === $line || str_starts_with($line, ')')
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
}
