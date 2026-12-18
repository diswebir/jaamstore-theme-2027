<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: classic (non-REST) price surfaces
 * (fix round 4 U2 archive oracle; fix round 5 V1/V2: classic
 * HTML price, JSON-LD offers, variation JSON, price-filter
 * widget bounds, shortcode/widget price ordering oracles).
 * ADR-027 capped seam split from PriceGuardRestDispatch.
 */
trait PriceGuardClassicArchive
{
    /** Meta keys whose presence in a query sorts/filters by price. */
    private const CLASSIC_PRICE_META_KEYS = [
        '_price', '_regular_price', '_sale_price',
    ];

    private static function classicEditorExempt(): bool
    {
        return function_exists('current_user_can')
            && current_user_can('edit_products');
    }

    /** Hidden = BOTH product_visibility terms (fix6 pattern;
     * Woo writes no `_visibility` meta), COUNT DISTINCT = 2. */
    private static function hiddenTermExclusion(
        mixed $wpdb, string $alias, string $objectCond): string {
        if (!is_object($wpdb ?? null) || empty($wpdb->terms)
            || empty($wpdb->term_relationships)
            || empty($wpdb->term_taxonomy)) {
            return '';
        }
        return " AND NOT EXISTS (SELECT 1 FROM "
            . "{$wpdb->term_relationships} {$alias}_tr JOIN "
            . "{$wpdb->term_taxonomy} {$alias}_tt ON {$alias}_tt."
            . "term_taxonomy_id = {$alias}_tr.term_taxonomy_id JOIN "
            . "{$wpdb->terms} {$alias}_t ON {$alias}_t.term_id = "
            . "{$alias}_tt.term_id WHERE {$objectCond} AND "
            . "{$alias}_tt.taxonomy = 'product_visibility' AND "
            . "{$alias}_t.slug IN ('exclude-from-catalog',"
            . " 'exclude-from-search') GROUP BY {$alias}_tr.object_id "
            . "HAVING COUNT(DISTINCT {$alias}_t.slug) = 2)";
    }

    /** Fix7 (audit r7): pre-query price-oracle exclusion —
     * inquiry meta + hidden term-based, parent-aware (Store
     * has no visibility tax_query; meta is legacy belt). */
    private static function oracleExclusion(mixed $wpdb): string
    {
        return " AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} "
            . "jaam_oracle_pm WHERE jaam_oracle_pm.post_id IN "
            . "({$wpdb->posts}.ID, {$wpdb->posts}.post_parent) AND "
            . "((jaam_oracle_pm.meta_key = '_jaam_price_mode' AND "
            . "jaam_oracle_pm.meta_value = 'inquiry') OR "
            . "(jaam_oracle_pm.meta_key = '_visibility' AND "
            . "jaam_oracle_pm.meta_value = 'hidden')))"
            . self::hiddenTermExclusion($wpdb, 'jaam_oracle',
                "jaam_oracle_tr.object_id IN ({$wpdb->posts}.ID,"
                . " {$wpdb->posts}.post_parent)");
    }

    /** Bad = inquiry or non-public (plan §3.11, all roles).
     * Grouped/variable parents aggregate child prices into a
     * range (wc_format_price_range), so any bad child makes
     * the parent's price HTML / offers bad too — found live:
     * grouped range printed the inquiry child's sale price. */
    private static function classicBadProduct(mixed $product): bool
    {
        if (!is_object($product)) {
            return false;
        }
        if (self::isBad(self::stateFromObject($product))) {
            return true;
        }
        if (!method_exists($product, 'get_children')) {
            return false;
        }
        $children = $product->get_children();
        if (!is_array($children) || [] === $children) {
            return false;
        }
        foreach (self::resolveStates(
            array_map('intval', $children)) as $state) {
            if (self::isBad($state)) {
                return true;
            }
        }
        return false;
    }

    /* ---- V1: classic HTML / JSON-LD / variation JSON ---- */

    /** `woocommerce_get_price_html` (PHP_INT_MAX): the single
     * filter behind loop, single, widget, shortcode, grouped
     * and related/upsell price HTML. Inquiry/non-public gets
     * the inquiry label, never the stored amount, for every
     * role (§3.11 deletion-for-all; no editor exemption). */
    public static function guardClassicPriceHtml(
        mixed $html, mixed $product = null
    ): mixed {
        if (!self::classicBadProduct($product)) {
            return $html;
        }
        return '<span class="price jaam-inquiry-price">'
            . self::t('قیمت استعلامی') . '</span>';
    }

    /** `woocommerce_structured_data_product`: drop `offers`
     * (exact stored price) for inquiry/non-public products. */
    public static function guardStructuredDataProduct(
        mixed $markup, mixed $product = null
    ): mixed {
        if (is_array($markup)
            && self::classicBadProduct($product)) {
            unset($markup['offers']);
        }
        return $markup;
    }

    /** `woocommerce_available_variation`: the
     * `data-product_variations` JSON carries price_html plus
     * raw display prices; neutralise all three when the
     * variation (or its parent) is inquiry/non-public. */
    public static function guardAvailableVariation(
        mixed $data, mixed $product = null,
        mixed $variation = null
    ): mixed {
        if (is_array($data)
            && (self::classicBadProduct($variation)
                || self::classicBadProduct($product))) {
            $data['price_html'] = '';
            $data['display_price'] = '';
            $data['display_regular_price'] = '';
            $data['is_purchasable'] = false;
        }
        return $data;
    }

    /** `woocommerce_is_purchasable` /
     * `woocommerce_variation_is_purchasable`: inquiry is not
     * purchasable (§3.11). Also closes the grouped-product
     * template, which prints wc_price(get_price()) in the
     * sold-individually checkbox label bypassing price_html,
     * and every classic add-to-cart button. */
    public static function guardClassicPurchasable(
        mixed $purchasable, mixed $product = null
    ): mixed {
        return self::classicBadProduct($product)
            ? false : $purchasable;
    }

    /** `woocommerce_product_is_on_sale`: no sale flag (sale
     * flash / labels) for inquiry/non-public (§3.11). */
    public static function guardClassicOnSale(
        mixed $onSale, mixed $product = null
    ): mixed {
        return self::classicBadProduct($product)
            ? false : $onSale;
    }

    /* ---- V2: secondary-query price oracles ---- */

    /** Fix round 4 (U2) + round 5 (V2): arm the pre-query
     * inquiry+hidden exclusion for ANY product query that
     * filters or sorts by price — main archive ($_GET
     * min/max_price, orderby=price*, price default catalog
     * order), [products] shortcode (orderby from $_GET or
     * attribute lands in the query vars), products widget
     * (meta_key=_price + meta_value_num), hide-free/on-sale
     * meta queries. Editors exempt (merchant ordering);
     * plain secondary queries (related, recent) untouched,
     * so inquiry products still list with their label. */
    public static function guardClassicPriceOracle(mixed $query): void
    {
        if (!is_object($query) || !method_exists($query, 'get')
            || self::classicEditorExempt()) {
            return;
        }
        $types = $query->get('post_type');
        $types = is_array($types) ? $types
            : ('' === (string) $types ? [] : [(string) $types]);
        // Category/tag archives may carry no post_type yet;
        // Woo marks every archive it price-filters with
        // wc_query=product_query in product_query().
        if (!array_intersect($types, ['product', 'product_variation'])
            && 'product_query' !== $query->get('wc_query')) {
            return;
        }
        $main = method_exists($query, 'is_main_query')
            && $query->is_main_query();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $get = isset($_GET) && is_array($_GET) ? $_GET : [];
        $getOrder = $get['orderby'] ?? null;
        if (is_array($getOrder)) {
            $getOrder = $getOrder[0] ?? null;
        }
        $arm = self::classicPriceOrdered($query)
            || self::classicPriceMetaQuery($query->get('meta_query'))
            || ($main && (isset($get['min_price'])
                || isset($get['max_price'])
                || (is_scalar($getOrder) && str_starts_with(
                    strtolower((string) $getOrder), 'price'))));
        if ($arm) {
            self::$classicOracleArmed[] = spl_object_id($query);
        }
    }

    /** Effective query orderby is price-ish (any query). */
    private static function classicPriceOrdered(object $query): bool
    {
        if (in_array((string) $query->get('meta_key'),
            self::CLASSIC_PRICE_META_KEYS, true)) {
            return true;
        }
        $orderby = $query->get('orderby');
        $tokens = [];
        if (is_scalar($orderby)) {
            $tokens = preg_split('/[\s,]+/', (string) $orderby) ?: [];
        } elseif (is_array($orderby)) {
            foreach ($orderby as $key => $value) {
                $tokens[] = (string) $key;
                if (is_scalar($value)) {
                    $tokens[] = (string) $value;
                }
            }
        }
        foreach ($tokens as $token) {
            if (str_starts_with(strtolower($token), 'price')) {
                return true;
            }
        }
        return false;
    }

    /** meta_query (recursive) filters on a price meta key. */
    private static function classicPriceMetaQuery(mixed $meta): bool
    {
        if (!is_array($meta)) {
            return false;
        }
        if (isset($meta['key']) && in_array((string) $meta['key'],
            self::CLASSIC_PRICE_META_KEYS, true)) {
            return true;
        }
        foreach ($meta as $value) {
            if (is_array($value)
                && self::classicPriceMetaQuery($value)) {
                return true;
            }
        }
        return false;
    }

    /** Final-clauses belt (called from the clauses guard):
     * Woo's price-ordering posts_clauses callback is global
     * and outlives the shortcode/main query that armed it,
     * so any later query whose clauses sort/filter on the
     * lookup price columns (or join _price meta) gets the
     * exclusion too, armed or not. Editors exempt. */
    private static function classicPriceClauses(
        array $clauses, mixed $query
    ): bool {
        if (is_object($query) && in_array(spl_object_id($query),
            self::$classicOracleArmed, true)) {
            return true;
        }
        if (self::classicEditorExempt()) {
            return false;
        }
        $sql = ($clauses['join'] ?? '') . ' '
            . ($clauses['where'] ?? '') . ' '
            . ($clauses['orderby'] ?? '');
        return (bool) preg_match(
            '/wc_product_meta_lookup\.(min_price|max_price)/', $sql)
            || (bool) preg_match(
                "/meta_key\\s*=\\s*'_price'/", $sql);
    }

    /** `woocommerce_price_filter_sql`: the price-filter
     * widget prints min/max bounds from a direct lookup
     * aggregate; exclude inquiry+hidden rows inside its
     * product subquery so bounds never reveal them.
     * Hidden is term-based: Woo stores catalog visibility
     * only as product_visibility terms (both
     * exclude-from-catalog + exclude-from-search) and never
     * writes `_visibility` postmeta (kept as legacy belt).
     * Editors exempt; a lookup aggregate whose shape is
     * unknown (reshaped by another filter, missing tables)
     * fails closed to a safe empty aggregate (NULL bounds,
     * widget hides itself) instead of leaking bounds. */
    public static function guardPriceFilterSql(
        mixed $sql, mixed $metaQuerySql = null,
        mixed $taxQuerySql = null
    ): mixed {
        global $wpdb;
        if (!is_string($sql) || self::classicEditorExempt()
            || !str_contains($sql, 'wc_product_meta_lookup')) {
            return $sql;
        }
        $trimmed = rtrim($sql);
        if (!is_object($wpdb ?? null) || empty($wpdb->posts)
            || empty($wpdb->postmeta)
            || empty($wpdb->term_relationships)
            || empty($wpdb->term_taxonomy)
            || empty($wpdb->terms)
            || !str_contains($sql, (string) $wpdb->posts)
            || !str_ends_with($trimmed, ')')) {
            return 'SELECT NULL AS min_price,'
                . ' NULL AS max_price';
        }
        $exclusion = " AND NOT EXISTS (SELECT 1 FROM "
            . "{$wpdb->postmeta} jaam_pf_pm WHERE "
            . "jaam_pf_pm.post_id = {$wpdb->posts}.ID AND (("
            . "jaam_pf_pm.meta_key = '_jaam_price_mode' AND "
            . "jaam_pf_pm.meta_value = 'inquiry') OR ("
            . "jaam_pf_pm.meta_key = '_visibility' AND "
            . "jaam_pf_pm.meta_value = 'hidden')))"
            . self::hiddenTermExclusion($wpdb, 'jaam_pf',
                "jaam_pf_tr.object_id = {$wpdb->posts}.ID");
        return substr($trimmed, 0, -1) . $exclusion . ')';
    }

    /** On-sale id lists ([sale_products] / on_sale shortcode,
     * products widget show=onsale) are post__in oracles:
     * presence reveals a sale price exists. Append the
     * inquiry+hidden meta exclusion to those query args. */
    public static function guardShortcodeProductsQuery(
        mixed $args, mixed $attributes = null,
        mixed $type = null
    ): mixed {
        $onSale = 'sale_products' === (string) $type
            || (is_array($attributes)
                && !empty($attributes['on_sale'])
                && 'false' !== strtolower(
                    (string) $attributes['on_sale']));
        return $onSale && is_array($args)
            ? self::classicExcludeBadMeta($args) : $args;
    }

    /** `woocommerce_products_widget_query_args`: only the
     * onsale show mode sets post__in; exclude bad rows. */
    public static function guardProductsWidgetQuery(
        mixed $args
    ): mixed {
        return is_array($args) && !empty($args['post__in'])
            ? self::classicExcludeBadMeta($args) : $args;
    }

    /** Filter bad ids out of an on-sale post__in list.
     * (A meta_query NOT EXISTS/!= OR group returns empty in
     * WP_Meta_Query join aliasing — proven live — so the
     * exclusion is by resolved state on the id list itself.)
     * @param array<string,mixed> $args
     *  @return array<string,mixed> */
    private static function classicExcludeBadMeta(array $args): array
    {
        if (self::classicEditorExempt()
            || empty($args['post__in'])
            || !is_array($args['post__in'])) {
            return $args;
        }
        $ids = array_map('intval', $args['post__in']);
        $states = self::resolveStates($ids);
        $args['post__in'] = array_values(array_filter(
            $ids,
            static fn (int $id): bool => 0 === $id
                || !self::isBad($states[$id]
                    ?? ['public' => false, 'inquiry' => true])));
        return $args;
    }
}
