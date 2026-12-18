<?php
declare(strict_types=1);

namespace JaamStoreCore\Roles;

/**
 * Paid-order identity + internal-meta rules (fix round 6,
 * wp-woo §10 / security §3.2; round 7 adds REST meta
 * id-form resolution, line-item internal meta and
 * sku/name/tax_class identity), split out of MetaCapGuard
 * under the ADR-027 growth cap. Same totals with a swapped
 * product/variation/shipping-method/tax-rate is still a
 * paid-record rewrite (stock and fulfilment move), and
 * Woo's internal order meta keys written via REST meta_data
 * route to prop setters/flags (_order_stock_reduced,
 * _recorded_sales, _download_permissions_granted,
 * _order_key, _billing_email...). The legitimate surface
 * is the typed REST prop, never meta_data.
 */
final class OrderIdentityGuard
{
    /** Woo internal keys (class-wc-order-data-store-cpt.php). */
    public const INTERNAL_META_KEYS = [
        '_customer_user', '_order_key', '_order_currency',
        '_completed_date', '_paid_date', '_edit_lock', '_edit_last',
        '_cart_discount', '_cart_discount_tax', '_order_shipping',
        '_order_shipping_tax', '_order_tax', '_order_total',
        '_payment_method', '_payment_method_title',
        '_transaction_id', '_customer_ip_address',
        '_customer_user_agent', '_created_via', '_order_version',
        '_prices_include_tax', '_date_completed', '_date_paid',
        '_payment_tokens', '_billing_address_index',
        '_shipping_address_index', '_recorded_sales',
        '_recorded_coupon_usage_counts',
        '_download_permissions_granted', '_order_stock_reduced',
        '_new_order_email_sent', '_cogs_total_value',
        '_reduced_stock', '_restock_refunded_items',
    ];

    public static function metaKeyGuarded(string $key): bool
    {
        return str_starts_with($key, '_jaam_')
            || str_starts_with($key, '_billing_')
            || str_starts_with($key, '_shipping_')
            || in_array($key, MetaCapGuard::ORDER_MONEY_META_KEYS, true)
            || in_array($key, self::INTERNAL_META_KEYS, true);
    }

    /** Identity fields per REST line family. */
    private const IDENTITY = [
        'line_items' => ['product_id', 'variation_id',
            'name', 'tax_class'],
        'shipping_lines' => ['method_id', 'method_title'],
        'tax_lines' => ['rate_id'],
    ];

    private const GETTERS = [
        'product_id' => 'get_product_id',
        'variation_id' => 'get_variation_id',
        'method_id' => 'get_method_id',
        'method_title' => 'get_method_title',
        'rate_id' => 'get_rate_id',
        'name' => 'get_name',
        'tax_class' => 'get_tax_class',
    ];

    /**
     * Internal meta keys per order-item family (Woo item
     * data stores): nested meta_data on a line writes these
     * rows directly, bypassing the typed props the paid-
     * order guard judges (_reduced_stock, _line_total...).
     */
    public const ITEM_INTERNAL_META = [
        'line_items' => ['_product_id', '_variation_id', '_qty',
            '_tax_class', '_line_subtotal', '_line_subtotal_tax',
            '_line_total', '_line_tax', '_line_tax_data',
            '_reduced_stock', '_restock_refunded_items'],
        'fee_lines' => ['_fee_amount', '_tax_class', '_tax_status',
            '_line_subtotal', '_line_subtotal_tax', '_line_total',
            '_line_tax', '_line_tax_data'],
        'shipping_lines' => ['method_id', 'instance_id', 'cost',
            'total_tax', 'taxes'],
        'tax_lines' => ['rate_id', 'label', 'compound',
            'tax_amount', 'shipping_tax_amount', 'rate_percent'],
        'coupon_lines' => ['discount_amount',
            'discount_amount_tax'],
    ];

    /** Nested line meta key a seller may never write. */
    public static function itemMetaKeyGuarded(
        string $lines, string $key
    ): bool {
        return self::metaKeyGuarded($key)
            || in_array($key,
                self::ITEM_INTERNAL_META[$lines] ?? [], true);
    }

    /**
     * One REST meta_data entry judged by BOTH its posted key
     * and the persisted key its id resolves to (fix round 7,
     * security §3.4): Woo's MetaDataUtil passes id to
     * update_meta_data(key, value, meta_id), which renames/
     * deletes the persisted row — {id:<mid of _jaam_ row>,
     * key:"innocent", value:null} must not pass as innocent.
     * An unknown mid adds a new row under the posted key in
     * Woo, so only the posted key is judged then; a missing
     * persisted map (null) fails closed on any id-form.
     *
     * @param array<string,mixed> $entry
     * @param array<int,string>|null $metaByMid mid => key
     */
    public static function metaEntryGuarded(
        array $entry, ?array $metaByMid, ?string $lines = null
    ): bool {
        $key = is_scalar($entry['key'] ?? null)
            ? (string) $entry['key'] : '';
        $guarded = null === $lines
            ? self::metaKeyGuarded($key)
            : self::itemMetaKeyGuarded($lines, $key);
        if ($guarded) {
            return true;
        }
        $id = $entry['id'] ?? null;
        if (null === $id || '' === $id || 0 === (int) $id) {
            return false;
        }
        if (null === $metaByMid) {
            return true; // cannot resolve: fail closed
        }
        $oldKey = $metaByMid[(int) $id] ?? null;
        if (null === $oldKey) {
            return false; // Woo adds a new row: key judged
        }
        return null === $lines
            ? self::metaKeyGuarded($oldKey)
            : self::itemMetaKeyGuarded($lines, $oldKey);
    }

    /**
     * Any guarded entry in a meta_data list.
     *
     * @param mixed $metaData @param array<int,string>|null $metaByMid
     */
    public static function metaListGuarded(
        mixed $metaData, ?array $metaByMid, ?string $lines = null
    ): bool {
        foreach ((array) $metaData as $entry) {
            if (is_array($entry) && self::metaEntryGuarded(
                    $entry, $metaByMid, $lines)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Nested line meta in an order payload: internal keys
     * plus id-form resolved against each item's persisted
     * meta map. A new line's id-form adds a row under the
     * posted key (judged); an unknown item id fails closed.
     */
    public static function payloadLineMetaGuarded(
        array $params, array $existingItems
    ): bool {
        foreach (array_keys(self::ITEM_INTERNAL_META) as $lines) {
            foreach ((array) ($params[$lines] ?? []) as $line) {
                if (!is_array($line) || !isset($line['meta_data'])) {
                    continue;
                }
                $row = isset($line['id'])
                    ? ($existingItems[(int) $line['id']] ?? null)
                    : null;
                $map = null === $row && isset($line['id'])
                    ? null : (array) ($row['meta_by_mid'] ?? []);
                if (self::metaListGuarded(
                        $line['meta_data'], $map, $lines)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Persisted meta map mid => key for an order/item. */
    public static function metaByMid(object $obj): array
    {
        $out = [];
        if (!method_exists($obj, 'get_meta_data')) {
            return $out;
        }
        foreach ((array) $obj->get_meta_data() as $meta) {
            if (is_object($meta) && method_exists($meta, 'get_data')) {
                $data = $meta->get_data();
                $out[(int) ($data['id'] ?? 0)] =
                    (string) ($data['key'] ?? '');
            } elseif (is_object($meta)) {
                $out[(int) ($meta->id ?? 0)] =
                    (string) ($meta->key ?? '');
            }
        }
        return $out;
    }

    /**
     * SKU identity (fix round 7, wp-woo §3): Woo resolves a
     * line's product from a non-empty sku BEFORE product_id,
     * so a posted sku naming another product is an identity
     * swap even when product_id echoes. Exact echo passes;
     * unknown persisted sku with a posted sku fails closed.
     */
    public static function skuChanged(
        array $line, array $item
    ): bool {
        $sku = is_scalar($line['sku'] ?? null)
            ? trim((string) $line['sku']) : '';
        if ('' === $sku) {
            return false; // Woo ignores an empty sku
        }
        $persisted = $item['sku'] ?? null;
        return null === $persisted
            || $sku !== trim((string) $persisted);
    }

    /** Add persisted identity to an existing-order row. */
    public static function withIdentity(object $item, array $row): array
    {
        foreach (self::GETTERS as $key => $getter) {
            $row[$key] = method_exists($item, $getter)
                ? $item->$getter() : null;
        }
        return $row;
    }

    /**
     * True when a posted existing-ID line changes identity
     * vs the persisted row (unknown persisted identity with
     * a posted value fails closed).
     */
    public static function payloadIdentityChanged(
        string $lines, array $line, array $item
    ): bool {
        foreach (self::IDENTITY[$lines] ?? [] as $field) {
            if (!isset($line[$field])) {
                continue;
            }
            $persisted = $item[$field] ?? null;
            if ('tax_class' === $field) {
                // Woo stores the standard class as ''.
                $norm = static fn (mixed $v): string =>
                    'standard' === trim((string) $v)
                        ? '' : trim((string) $v);
                if (null === $persisted
                    || $norm($line[$field]) !== $norm($persisted)) {
                    return true;
                }
                continue;
            }
            $same = null !== $persisted
                && (is_numeric($line[$field]) && is_numeric($persisted)
                    ? (int) $line[$field] === (int) $persisted
                    : trim((string) $line[$field])
                        === trim((string) $persisted));
            if (!$same) {
                return true;
            }
        }
        return false;
    }

    /** Layer-2: item object identity vs persisted row. */
    public static function itemIdentityChanged(
        object $item, array $row
    ): bool {
        foreach (self::GETTERS as $key => $getter) {
            if (in_array($key, ['method_title', 'name',
                    'tax_class'], true)) {
                // Title follows method_id in Woo saves; name/
                // tax_class are judged at the REST pre-check
                // (r7) — layer-2 must not block an admin's
                // legitimate name-only order edit.
                continue;
            }
            if (method_exists($item, $getter)
                && null !== ($row[$key] ?? null)
                && (string) $item->$getter() !== (string) $row[$key]) {
                return true;
            }
        }
        return false;
    }
}
