<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: classic archive price oracle
 * (fix round 4 U2; ADR-027 capped seam split from
 * PriceGuardRestDispatch, which was at its growth cap).
 */
trait PriceGuardClassicArchive
{
    /** Fix round 4 (U2): classic shop archive oracle. Woo's
     * price_filter_post_clauses reads $_GET min/max_price and
     * get_catalog_ordering_args reads $_GET orderby=price* on
     * the MAIN product query, filtering/sorting on the lookup
     * table — presence/rank of an inquiry product in the HTML
     * loop was the same oracle. Arm that one query object for
     * the same pre-query exclusion whenever a price filter or
     * price ordering is in play (GET params, or the effective
     * orderby Woo already set on the query at PHP_INT_MAX,
     * which also covers a price default catalog order).
     * Editors exempt; secondary queries untouched. */
    public static function guardClassicPriceOracle(mixed $query): void
    {
        if (!is_object($query) || !method_exists($query, 'get')
            || !method_exists($query, 'is_main_query')
            || !$query->is_main_query()
            || (function_exists('current_user_can')
                && current_user_can('edit_products'))) {
            return;
        }
        $types = $query->get('post_type');
        $types = is_array($types) ? $types
            : ('' === (string) $types ? [] : [(string) $types]);
        // Category/tag archives may carry no post_type yet;
        // Woo marks every archive it price-filters with
        // wc_query=product_query in product_query().
        if (!in_array('product', $types, true)
            && 'product_query' !== $query->get('wc_query')) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $get = isset($_GET) && is_array($_GET) ? $_GET : [];
        $orderby = $get['orderby'] ?? null;
        if (is_array($orderby)) {
            $orderby = $orderby[0] ?? null;
        }
        $priceOrder = is_scalar($orderby)
            && str_starts_with(strtolower((string) $orderby), 'price');
        if (!$priceOrder) {
            $effective = $query->get('orderby');
            if (is_array($effective)) {
                $effective = $effective[0] ?? null;
            }
            $priceOrder = is_scalar($effective)
                && str_starts_with(
                    strtolower((string) $effective), 'price');
        }
        if (isset($get['min_price']) || isset($get['max_price'])
            || $priceOrder) {
            self::$classicOracleArmed[] = spl_object_id($query);
        }
    }

}
