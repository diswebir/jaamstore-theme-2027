<?php
declare(strict_types=1);

namespace JaamStoreCore\Session;

/**
 * One-way, one-time legacy cart migration planner (JS-P6-T03;
 * 06/01 §2, 00/04 §6). The legacy cart only ever lived in
 * localStorage, so the client (assets/js/store.js) executes
 * the plan through POST /cart/add — the same server validation
 * as any add — then deletes the legacy copy and records the
 * done-flag. This planner is the shared, tested spec of what
 * may migrate: valid ids, quantity clamped to the 1..20 line
 * cap, duplicates merged, everything else dropped. There is
 * no reverse sync and a second run adds nothing (flag +
 * idempotency keys on the client).
 */
final class LegacyCartMigration
{
    public const STORAGE_KEYS = ['jaam_cart', 'cart', 'jaamstore_cart'];
    public const DONE_FLAG = 'jaam_cart_migrated_v1';
    public const MAX_QTY = 20;

    /**
     * Normalise a decoded legacy payload (list of
     * {id|product_id, qty|quantity, variation_id?} or an
     * id=>qty map) into add operations.
     *
     * @return list<array{product_id:int,variation_id:?int,quantity:int}>
     */
    public static function plan(mixed $legacy): array
    {
        if (!is_array($legacy)) {
            return [];
        }
        $merged = [];
        foreach ($legacy as $key => $item) {
            if (is_array($item)) {
                $productId = (int) ($item['product_id'] ?? $item['id'] ?? 0);
                $variationId = isset($item['variation_id'])
                    ? (int) $item['variation_id'] : null;
                $qty = (int) ($item['quantity'] ?? $item['qty'] ?? 1);
            } elseif (is_numeric($key) && is_numeric($item)) {
                $productId = (int) $key;
                $variationId = null;
                $qty = (int) $item;
            } else {
                continue;
            }
            if ($productId <= 0 || $qty <= 0) {
                continue;
            }
            if (null !== $variationId && $variationId <= 0) {
                $variationId = null;
            }
            $mergeKey = $productId . ':' . ($variationId ?? 0);
            $merged[$mergeKey] = [
                'product_id' => $productId,
                'variation_id' => $variationId,
                'quantity' => min(
                    self::MAX_QTY,
                    ($merged[$mergeKey]['quantity'] ?? 0) + $qty
                ),
            ];
        }
        return array_values($merged);
    }
}
