<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/CacheGenerations.php';

/**
 * CacheGenerations on {$prefix}jaam_cache_generations (00/04 §8):
 * PK (scope, family), atomic upsert bump. Table creation belongs
 * to the migration registry (builder A/integrator), not here.
 */
final class CacheSqlGenerations implements CacheGenerations
{
    /** @var object wpdb-like */
    private object $db;
    private string $table;

    public function __construct(object $wpdb)
    {
        $this->db = $wpdb;
        $this->table = (string) $wpdb->prefix . 'jaam_cache_generations';
    }

    public function current(array $scopes, array $families): array
    {
        $out = [];
        foreach ($scopes as $scope) {
            foreach ($families as $family) {
                $out[$scope . '|' . $family] = 0;
            }
        }
        if ([] === $scopes || [] === $families) {
            return $out;
        }
        $scopePh = implode(',', array_fill(0, count($scopes), '%s'));
        $familyPh = implode(',', array_fill(0, count($families), '%s'));
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT scope, family, generation FROM {$this->table}"
            . " WHERE scope IN ({$scopePh}) AND family IN ({$familyPh})",
            ...array_merge($scopes, $families)
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
        foreach ($rows as $row) {
            $out[$row['scope'] . '|' . $row['family']] = (int) $row['generation'];
        }
        return $out;
    }

    public function bump(string $scope, string $family): void
    {
        $this->db->query($this->db->prepare(
            "INSERT INTO {$this->table} (scope, family, generation, updated_at)"
            . " VALUES (%s, %s, 1, UTC_TIMESTAMP())"
            . " ON DUPLICATE KEY UPDATE generation = generation + 1,"
            . " updated_at = UTC_TIMESTAMP()",
            $scope,
            $family
        ));
    }

    public function scopes(): array
    {
        // `all` + every bumped scope + every brand/category scope
        // present in the index (a cached scoped key may exist for
        // a domain that was never bumped). One UNION query.
        $prefix = (string) $this->db->prefix;
        $rows = $this->db->get_col(
            "SELECT scope FROM {$this->table}"
            . " UNION SELECT CONCAT('brand:', brand_key)"
            . " FROM {$prefix}jaam_catalog_index"
            . " WHERE brand_key IS NOT NULL AND brand_key <> ''"
            . " UNION SELECT CONCAT('category:', facet_value)"
            . " FROM {$prefix}jaam_catalog_facets"
            . " WHERE facet_key = 'category'"
        ) ?: [];
        $scopes = ['all' => true];
        foreach ((array) $rows as $scope) {
            if (is_string($scope) && '' !== $scope) {
                $scopes[$scope] = true;
            }
        }
        return array_keys($scopes);
    }
}
