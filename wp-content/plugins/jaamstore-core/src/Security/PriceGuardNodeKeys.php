<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: Node signature + price-key classification.
 * Methods moved verbatim from StoreApiPriceGuard at fix
 * round 2 integration (ADR-027 capped seams); behaviour
 * is locked by Phase3Fix2ATest/Phase3CTest. Private
 * state/constants stay on the using class.
 */
trait PriceGuardNodeKeys
{
    /** Numeric id, int or numeric string (S3 bypass). */
    private static function nodeId(mixed $node): int
    {
        $id = self::get($node, 'id');
        if (is_int($id)) {
            return $id > 0 ? $id : 0;
        }
        if (is_string($id)
            && preg_match('/^[0-9]+$/', trim($id))) {
            return (int) trim($id);
        }
        if (is_float($id) && $id > 0
            && floor($id) === $id) {
            return (int) $id;
        }
        return 0;
    }

    private static function nodeKind(mixed $node): string
    {
        if (!is_array($node) && !is_object($node)) {
            return 'other';
        }
        $hasId = self::nodeId($node) > 0;
        // Collection-data (R5): any price_range node that is
        // not a product `prices` container (price +
        // regular_price + sale_price together) and not an
        // id-bearing product node. A price sibling or an
        // aggregate id no longer saves the range.
        $isPricesContainer = self::has($node, 'price')
            && self::has($node, 'regular_price')
            && self::has($node, 'sale_price');
        if (!$hasId && self::has($node, 'price_range')
            && !$isPricesContainer) {
            return 'collection';
        }
        $totals = self::get($node, 'totals');
        $hasTotals = is_array($totals) || is_object($totals);
        // Cart: items + totals of any shape, or items +
        // cart furniture; total_price not required (S3).
        if (is_array(self::get($node, 'items'))
            && ($hasTotals
                || self::has($node, 'coupons')
                || self::has($node, 'fees')
                || self::has($node, 'shipping_rates')
                || self::has($node, 'items_count')
                || self::has($node, 'needs_payment'))) {
            return 'cart';
        }
        $key = self::get($node, 'key');
        if (is_string($key) && '' !== $key && $hasId
            && self::has($node, 'quantity')
            && (self::has($node, 'prices') || $hasTotals
                || self::has($node, 'name')
                || self::has($node, 'sku'))) {
            return 'cart_item';
        }
        // R5 totals-only checkout-like node: totals plus
        // strong cart furniture, no items to judge. Coupon/
        // fee entries carry totals but no furniture.
        if ($hasTotals && !$hasId
            && (self::has($node, 'needs_payment')
                || self::has($node, 'items_count')
                || self::has($node, 'has_calculated_shipping')
                || self::has($node, 'shipping_rates')
                || self::has($node, 'billing_address')
                || self::has($node, 'shipping_address')
                || self::has($node, 'payment_methods')
                || self::has($node, 'order_id'))) {
            return 'cart';
        }
        // Product/variation (R5): any id-bearing node with
        // any price-like scalar surface ({id,price},
        // {id,amount}, {id,wholesale}, prices, price_html,
        // price_range). Term nodes carry none of these.
        if ($hasId) {
            foreach (self::entries($node) as $name => $value) {
                if (in_array((string) $name,
                    ['prices', 'price_html', 'price_range'],
                    true)
                    || (is_scalar($value)
                        && self::isPriceKey(
                            (string) $name, $value, true)
                        && !in_array((string) $name,
                            self::SAFE_PRICE_KEYS, true))) {
                    return 'product';
                }
            }
        }
        return 'other';
    }

    /**
     * @param array<int,array{public:bool,inquiry:bool}> $states
     * @return array{public:bool,inquiry:bool}
     */
    private static function nodeState(
        mixed $node, array $states
    ): array {
        $id = self::nodeId($node);
        $state = $states[$id]
            ?? ['public' => false, 'inquiry' => true];
        if ('hidden' === (string) self::get(
            $node, 'catalog_visibility')) {
            $state['public'] = false;
        }
        return $state;
    }

    private static function has(mixed $node, string $key): bool
    {
        return is_array($node)
            ? array_key_exists($key, $node)
            : is_object($node) && property_exists($node, $key);
    }

    private static function get(
        mixed $node, string $key
    ): mixed {
        if (is_array($node)) {
            return $node[$key] ?? null;
        }
        return is_object($node) ? ($node->$key ?? null) : null;
    }

    private static function set(
        mixed $node, string|int $key, mixed $value
    ): mixed {
        if (is_array($node)) {
            $node[$key] = $value;
        } elseif (is_object($node)) {
            $node->$key = $value;
        }
        return $node;
    }

    /** @return array<string|int,mixed> */
    private static function entries(mixed $node): array
    {
        if (is_array($node)) {
            return $node;
        }
        return is_object($node) ? get_object_vars($node) : [];
    }

    /**
     * Price-like key, case-insensitive, synonym family
     * (S1/S2): price/amount/total/cost/msrp/rrp/mrp/
     * charge/discount/value/fee/tariff/subtotal plus the R4
     * synonym family wholesale/quote/unit_rate/margin/cogs/
     * purchase/net/retail/markup/profit/landed/commission/
     * rebate. Distinctive stems match as substrings
     * (supplierprice, supplierwholesale); generic stems as
     * whole tokens so `costume`/`values` do not
     * false-positive. Ambiguous bare stems (supplier,
     * vendor, net, gross, base, grand) count only with a
     * scalar value (or no value known, meta probe), so an
     * extensions.vendor namespace object is not nulled
     * whole while vendor=800000000 is. Named safe keys
     * (rate, tax_rate, purchase_note, net_weight, ...)
     * never count; `unit_rate` does.
     */
    private static function isPriceKey(
        string $key, mixed $value = null,
        bool $hasValue = false
    ): bool {
        $normalized = strtolower(trim($key, '_'));
        if (in_array($normalized,
            self::SAFE_PRICE_KEYS, true)) {
            return false;
        }
        if (preg_match(
            '/price|amount|total|msrp|rrp|discount|subtotal'
            . '|wholesale|cogs|markup|unitrate/i', $key)) {
            return true;
        }
        $spaced = (string) preg_replace(
            '/(?<=[a-z0-9])(?=[A-Z])/', '_', $key);
        $tokens = array_values(array_filter(preg_split(
            '/[^A-Za-z0-9]+/', strtolower($spaced)) ?: []));
        foreach ($tokens as $token) {
            if (in_array($token, ['cost', 'value', 'charge',
                    'charges', 'fee', 'fees', 'tariff', 'mrp',
                    'wholesale', 'quote', 'margin', 'cogs',
                    'retail', 'markup', 'profit', 'landed',
                    'purchase', 'commission', 'rebate'],
                    true)) {
                return true;
            }
        }
        if (in_array('rate', $tokens, true)
            && [] !== array_intersect($tokens,
                ['unit', 'per', 'exchange', 'conversion',
                    'fx'])) {
            return true;
        }
        if (in_array($normalized,
                ['supplier', 'vendor', 'net', 'gross',
                    'base', 'grand'], true)
            && (!$hasValue || is_scalar($value))) {
            return true;
        }
        return false;
    }

    /** Meta variant: `_jaam_price_mode` is the one keeper. */
    private static function isPriceMetaKey(
        string $key, mixed $value = null,
        bool $hasValue = false
    ): bool {
        return '_jaam_price_mode' !== strtolower($key)
            && self::isPriceKey($key, $value, $hasValue);
    }

    private static function isUnknownPriceKey(
        string $key, mixed $value = null,
        bool $hasValue = false
    ): bool {
        return self::isPriceKey($key, $value, $hasValue)
            && !in_array($key, self::KNOWN_PRICE_KEYS, true)
            && !in_array(strtolower(trim($key, '_')),
                self::SAFE_PRICE_KEYS, true);
    }

    /* ---------------- cart lifecycle ------------------------ */
}
