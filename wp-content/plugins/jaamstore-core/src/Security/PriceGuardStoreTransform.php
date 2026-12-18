<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: Store API node transform (products, cart, totals).
 * Methods moved verbatim from StoreApiPriceGuard at fix
 * round 2 integration (ADR-027 capped seams); behaviour
 * is locked by Phase3Fix2ATest/Phase3CTest. Private
 * state/constants stay on the using class.
 */
trait PriceGuardStoreTransform
{
    /**
     * Scrub one Store API payload (product/list/variation/
     * cart/checkout/error/batch/collection-data, nested).
     * Idempotent; depth-capped; cycle-safe.
     *
     * @param null|callable(int[]):array $resolver Batch state
     *        resolver; defaults to resolveStates().
     * @return array{data:mixed,root_removed:bool,
     *     list_removed:int,unknown_price_keys:string[]}
     */
    public static function scrubStoreData(
        mixed $data, ?callable $resolver = null
    ): array {
        $ids = [];
        $seen = [];
        self::collectIds($data, 0, $seen, $ids);
        $states = [] === $ids ? []
            : ($resolver ?? [self::class, 'resolveStates'])(
                array_values($ids));
        $ctx = ['unknown' => [], 'list_removed' => 0];
        $seen = [];
        [$out, $drop] = self::transform(
            $data, 0, $seen, $states, $ctx);
        $unknown = array_values(array_unique($ctx['unknown']));
        sort($unknown);
        return [
            'data' => $drop ? null : $out,
            'root_removed' => $drop,
            'list_removed' => $ctx['list_removed'],
            'unknown_price_keys' => $unknown,
        ];
    }

    /** @param array<int,int> $ids */
    private static function collectIds(
        mixed $node, int $depth, array &$seen, array &$ids
    ): void {
        if ($depth > self::MAX_DEPTH
            || (!is_array($node) && !is_object($node))) {
            return;
        }
        if (is_object($node)) {
            $oid = spl_object_id($node);
            if (isset($seen[$oid])) {
                return;
            }
            $seen[$oid] = true;
        }
        $kind = self::nodeKind($node);
        if ('product' === $kind || 'cart_item' === $kind) {
            $id = self::nodeId($node);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ('cart' === $kind) {
            // Items may lack the cart_item signature; their
            // ids still need states for the drop pass.
            $items = self::get($node, 'items');
            if (is_array($items)) {
                foreach ($items as $item) {
                    $itemId = self::nodeId($item);
                    if ($itemId > 0) {
                        $ids[$itemId] = $itemId;
                    }
                }
            }
        }
        foreach (self::entries($node) as $value) {
            self::collectIds($value, $depth + 1, $seen, $ids);
        }
    }

    /**
     * @param array<int,array{public:bool,inquiry:bool}> $states
     * @param array{unknown:string[],list_removed:int} $ctx
     * @return array{0:mixed,1:bool} [value, drop-from-list]
     */
    private static function transform(
        mixed $node, int $depth, array &$seen,
        array $states, array &$ctx
    ): array {
        if (!is_array($node) && !is_object($node)) {
            return [$node, false];
        }
        if ($depth > self::MAX_DEPTH) {
            // R5 fail closed past the cap: the whole deep
            // subtree goes, so no price text, synonym key or
            // unknown numeric survives at any depth.
            return [null, false];
        }
        if (is_object($node)) {
            $oid = spl_object_id($node);
            if (isset($seen[$oid])) {
                return [$node, false]; // cycle: already handled
            }
            $seen[$oid] = true;
        }
        $kind = self::nodeKind($node);
        if ('collection' === $kind) {
            // R5: every price_range null, and price-like
            // siblings (aggregate price/amount/wholesale)
            // with it; counts stay.
            foreach (self::entries($node) as $key => $value) {
                if (self::isPriceKey((string) $key, $value, true)
                    && !in_array((string) $key,
                        self::SAFE_PRICE_KEYS, true)) {
                    if (self::isUnknownPriceKey(
                        (string) $key, $value, true)) {
                        $ctx['unknown'][] = (string) $key;
                    }
                    $node = self::set($node, $key, null);
                }
            }
            $node = self::nullTopUnknownNumeric($node, $ctx);
            return [self::transformChildren(
                $node, $depth, $seen, $states, $ctx,
                ['price_range']), false];
        }
        if ('cart' === $kind) {
            return [self::transformCart(
                $node, $depth, $seen, $states, $ctx), false];
        }
        if ('product' === $kind || 'cart_item' === $kind) {
            $state = self::nodeState($node, $states);
            if (!$state['public']) {
                return [null, true];
            }
            if ('cart_item' === $kind && $state['inquiry']) {
                return [null, true];
            }
            $node = self::transformChildren(
                $node, $depth, $seen, $states, $ctx, []);
            if ('product' === $kind && $state['inquiry']) {
                $node = self::neutraliseProduct($node, $ctx);
            }
            return [$node, false];
        }
        return [self::transformChildren(
            $node, $depth, $seen, $states, $ctx, []), false];
    }

    /**
     * Recurse into children; list elements flagged drop are
     * removed (and counted for product lists), assoc values
     * flagged drop become null.
     *
     * @param string[] $skipKeys
     */
    private static function transformChildren(
        mixed $node, int $depth, array &$seen,
        array $states, array &$ctx, array $skipKeys
    ): mixed {
        $isList = is_array($node) && array_is_list($node);
        foreach (self::entries($node) as $key => $value) {
            if (in_array((string) $key, $skipKeys, true)) {
                continue;
            }
            [$new, $drop] = self::transform(
                $value, $depth + 1, $seen, $states, $ctx);
            if ($drop) {
                if ($isList) {
                    if ('product' === self::nodeKind($value)) {
                        $ctx['list_removed']++;
                    }
                    unset($node[$key]);
                    continue;
                }
                $new = null;
            }
            $node = self::set($node, $key, $new);
        }
        return $isList ? array_values($node) : $node;
    }

    /**
     * Cart/checkout/error cart node: drop bad items; if any
     * dropped, neutralise every total of this node (closed
     * list, plan §3.11) so nothing can be derived.
     */
    private static function transformCart(
        mixed $node, int $depth, array &$seen,
        array $states, array &$ctx
    ): mixed {
        $removedQty = 0;
        $items = self::get($node, 'items');
        if (is_array($items)) {
            $kept = [];
            foreach ($items as $item) {
                // Cart items list semantics are known: any
                // id-bearing bad entry drops, signature or
                // not (S3).
                if (self::nodeId($item) > 0
                    && self::isBad(
                        self::nodeState($item, $states))) {
                    $qty = self::get($item, 'quantity');
                    $removedQty += is_numeric($qty)
                        ? (int) $qty : 1;
                    continue;
                }
                [$new, $drop] = self::transform(
                    $item, $depth + 1, $seen, $states, $ctx);
                if (!$drop) {
                    $kept[] = $new;
                }
            }
            $node = self::set($node, 'items', $kept);
        }
        $node = self::transformChildren(
            $node, $depth, $seen, $states, $ctx, ['items']);
        // R5: a totals-only checkout-like node (no items to
        // judge) fails closed the same way.
        if ($removedQty > 0 || !is_array($items)) {
            $node = self::neutraliseCartTotals($node, $ctx);
            $count = self::get($node, 'items_count');
            if ($removedQty > 0 && is_numeric($count)) {
                $node = self::set($node, 'items_count',
                    max(0, (int) $count - $removedQty));
            }
            foreach (['needs_payment',
                      'has_calculated_shipping'] as $flag) {
                if (self::has($node, $flag)) {
                    $node = self::set($node, $flag, false);
                }
            }
            if (self::has($node, 'items_weight')) {
                $node = self::set($node, 'items_weight', null);
            }
        }
        return $node;
    }

    private static function neutraliseCartTotals(
        mixed $node, array &$ctx
    ): mixed {
        $totals = self::get($node, 'totals');
        if (is_array($totals) || is_object($totals)) {
            foreach (self::CART_TOTAL_KEYS as $key) {
                if (self::has($totals, $key)) {
                    $totals = self::set($totals, $key, null);
                }
            }
            $taxLines = self::get($totals, 'tax_lines');
            if (is_array($taxLines)) {
                foreach ($taxLines as $i => $line) {
                    if ((is_array($line) || is_object($line))
                        && self::has($line, 'price')) {
                        $taxLines[$i] =
                            self::set($line, 'price', null);
                    }
                }
                $totals = self::set(
                    $totals, 'tax_lines', $taxLines);
            }
            $totals = self::nullPriceKeys($totals, $ctx);
            $node = self::set($node, 'totals', $totals);
        }
        foreach (['coupons' => ['total_discount',
                                 'total_discount_tax'],
                  'fees' => ['total', 'total_tax']] as
                 $listKey => $totalKeys) {
            $list = self::get($node, $listKey);
            if (!is_array($list)) {
                continue;
            }
            foreach ($list as $i => $entry) {
                $entryTotals = (is_array($entry)
                    || is_object($entry))
                    ? self::get($entry, 'totals') : null;
                if (is_array($entryTotals)
                    || is_object($entryTotals)) {
                    foreach ($totalKeys as $key) {
                        if (self::has($entryTotals, $key)) {
                            $entryTotals = self::set(
                                $entryTotals, $key, null);
                        }
                    }
                    $entryTotals = self::nullPriceKeys(
                        $entryTotals, $ctx);
                    $list[$i] = self::set(
                        $entry, 'totals', $entryTotals);
                }
            }
            $node = self::set($node, $listKey, $list);
        }
        $packages = self::get($node, 'shipping_rates');
        if (is_array($packages)) {
            foreach ($packages as $i => $package) {
                $rates = (is_array($package)
                    || is_object($package))
                    ? self::get($package, 'shipping_rates')
                    : null;
                if (!is_array($rates)) {
                    continue;
                }
                foreach ($rates as $j => $rate) {
                    if (is_array($rate) || is_object($rate)) {
                        foreach (['price', 'taxes'] as $key) {
                            if (self::has($rate, $key)) {
                                $rate = self::set(
                                    $rate, $key, null);
                            }
                        }
                        $rates[$j] = $rate;
                    }
                }
                $packages[$i] = self::set(
                    $package, 'shipping_rates', $rates);
            }
            $node = self::set(
                $node, 'shipping_rates', $packages);
        }
        // R5: extension sums (cart_wholesale, grand, an
        // invented numeric) must not re-derive the removed
        // item's price either.
        if (self::has($node, 'extensions')) {
            $extensions = self::nullPriceKeys(
                self::get($node, 'extensions'), $ctx);
            $node = self::set($node, 'extensions',
                self::nullUnknownNumeric($extensions, $ctx));
        }
        foreach (self::entries($node) as $key => $value) {
            if (is_scalar($value)
                && self::isPriceKey((string) $key, $value, true)
                && !in_array((string) $key,
                    self::SAFE_PRICE_KEYS, true)) {
                if (self::isUnknownPriceKey(
                    (string) $key, $value, true)) {
                    $ctx['unknown'][] = (string) $key;
                }
                $node = self::set($node, $key, null);
            }
        }
        return $node;
    }
}
