<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/** Live history store; tables come from SchemaSetup (activation/version). */
final class WpdbPriceHistoryStore implements PriceHistoryStore
{
    private object $db;
    private string $priceTable;
    private string $nameTable;

    public function __construct(object $wpdb)
    {
        $this->db = $wpdb;
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $this->priceTable = $prefix . 'jaam_price_history';
        $this->nameTable = $prefix . 'jaam_product_name_history';
    }

    public function recordPrice(int $productId, ?int $regular, ?int $sale, string $source, int $actorId, int $at): bool
    {
        if (!method_exists($this->db, 'insert')) {
            return false;
        }
        return false !== $this->db->insert($this->priceTable, [
            'product_id' => $productId, 'regular_price' => $regular,
            'sale_price' => $sale, 'source' => substr($source, 0, 32),
            'actor_id' => $actorId, 'created_at' => $at,
        ]);
    }

    public function priceEntries(int $productId): array
    {
        if (!method_exists($this->db, 'get_results') || !method_exists($this->db, 'prepare')) {
            return [];
        }
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT regular_price, sale_price, created_at FROM {$this->priceTable} "
            . "WHERE product_id = %d ORDER BY created_at ASC, id ASC",
            $productId
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        return array_map(static fn (array $r): array => [
            'regular_price' => null === $r['regular_price'] ? null : (int) $r['regular_price'],
            'sale_price' => null === $r['sale_price'] ? null : (int) $r['sale_price'],
            'created_at' => (int) $r['created_at'],
        ], (array) $rows);
    }

    public function baselines(array $productIds, int $at): array
    {
        $ids = array_values(array_unique(array_map('intval', $productIds)));
        if ([] === $ids || !method_exists($this->db, 'get_results')) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT product_id, regular_price, sale_price, created_at FROM {$this->priceTable} "
            . "WHERE product_id IN ({$placeholders}) ORDER BY product_id, created_at ASC, id ASC",
            ...$ids
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        $byProduct = [];
        foreach ((array) $rows as $r) {
            $byProduct[(int) $r['product_id']][] = [
                'regular_price' => null === $r['regular_price'] ? null : (int) $r['regular_price'],
                'sale_price' => null === $r['sale_price'] ? null : (int) $r['sale_price'],
                'created_at' => (int) $r['created_at'],
            ];
        }
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = PriceHistory::baselineFromEntries($byProduct[$id] ?? [], $at);
        }
        return $out;
    }

    public function recordName(int $productId, string $title, string $normalized, int $at): bool
    {
        return method_exists($this->db, 'insert') && false !== $this->db->insert($this->nameTable, [
            'product_id' => $productId, 'title' => substr($title, 0, 255),
            'normalized' => substr($normalized, 0, 255),
            'abandoned_at' => null, 'created_at' => $at,
        ]);
    }

    public function abandonName(int $productId, string $normalized, int $at): bool
    {
        if (!method_exists($this->db, 'query') || !method_exists($this->db, 'prepare')) {
            return false;
        }
        return false !== $this->db->query($this->db->prepare(
            "UPDATE {$this->nameTable} SET abandoned_at = %d "
            . "WHERE product_id = %d AND normalized = %s AND abandoned_at IS NULL",
            $at, $productId, $normalized
        ));
    }

    public function recentNames(int $since): array
    {
        if (!method_exists($this->db, 'get_results') || !method_exists($this->db, 'prepare')) {
            return [];
        }
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT product_id, title, normalized, abandoned_at FROM {$this->nameTable} "
            . "WHERE abandoned_at IS NULL OR abandoned_at >= %d ORDER BY id DESC LIMIT 5000",
            $since
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        return array_map(static fn (array $r): array => [
            'product_id' => (int) $r['product_id'], 'title' => (string) $r['title'],
            'normalized' => (string) $r['normalized'],
            'abandoned_at' => null === $r['abandoned_at'] ? null : (int) $r['abandoned_at'],
        ], (array) $rows);
    }

    /** Bounded prune chunk (fix round 3, seo-perf §6). */
    public const PRUNE_CHUNK = 1000;
    public const PRUNE_CHUNKS = 5;

    public function pruneOlderThan(int $cutoff, int $nameCutoff): int
    {
        if (!method_exists($this->db, 'query') || !method_exists($this->db, 'prepare')) {
            return 0;
        }
        // Keep each product's newest entry at/before the cutoff:
        // it is the baseline anchor for the 30-day window.
        // Bounded chunks (derived-table id subquery; multi-table
        // DELETE has no LIMIT): at most PRUNE_CHUNKS x
        // PRUNE_CHUNK rows per call, backlog drains over cron.
        $total = 0;
        for ($chunk = 0; $chunk < self::PRUNE_CHUNKS; $chunk++) {
            $prices = $this->db->query($this->db->prepare(
                "DELETE FROM {$this->priceTable} WHERE id IN (SELECT id FROM ("
                . "SELECT p.id FROM {$this->priceTable} p WHERE p.created_at < %d "
                . "AND EXISTS (SELECT 1 FROM {$this->priceTable} newer "
                . "WHERE newer.product_id = p.product_id "
                . "AND newer.created_at <= %d "
                . "AND (newer.created_at > p.created_at "
                . "OR (newer.created_at = p.created_at AND newer.id > p.id))) "
                . "LIMIT %d) AS jaam_prune_ids)",
                $cutoff, $cutoff, self::PRUNE_CHUNK
            ));
            $deleted = false === $prices ? 0 : (int) $prices;
            $total += $deleted;
            if ($deleted < self::PRUNE_CHUNK) {
                break;
            }
        }
        for ($chunk = 0; $chunk < self::PRUNE_CHUNKS; $chunk++) {
            $names = $this->db->query($this->db->prepare(
                "DELETE FROM {$this->nameTable} "
                . "WHERE abandoned_at IS NOT NULL AND abandoned_at < %d LIMIT %d",
                $nameCutoff, self::PRUNE_CHUNK
            ));
            $deleted = false === $names ? 0 : (int) $names;
            $total += $deleted;
            if ($deleted < self::PRUNE_CHUNK) {
                break;
            }
        }
        return $total;
    }
}
