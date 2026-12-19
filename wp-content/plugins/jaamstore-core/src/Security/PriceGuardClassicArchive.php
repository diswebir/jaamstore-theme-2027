<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: classic (non-REST) price surfaces
 * (archive oracle, HTML/JSON-LD/variation, widget bounds,
 * shortcode/widget ordering oracles). ADR-027 capped seam.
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
        mixed $wpdb, string $alias, string $objectCond,
        bool $negate = true): string {
        if (!is_object($wpdb ?? null) || empty($wpdb->terms)
            || empty($wpdb->term_relationships)
            || empty($wpdb->term_taxonomy)) {
            return '';
        }
        return ($negate ? " AND NOT EXISTS (SELECT 1 FROM "
            : " OR EXISTS (SELECT 1 FROM ")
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

    /** Fix7: pre-query oracle exclusion — inquiry meta +
     * hidden term-based, parent-aware (meta = legacy belt). */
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
                . " {$wpdb->posts}.post_parent)")
            . self::groupedBadChildExclusion($wpdb);
    }

    /** Fix8: armed queries pre-exclude grouped parents whose
     * serialized `_children` holds a bad child id. */
    private static function groupedBadChildExclusion(mixed $wpdb): string {
        if (!is_object($wpdb ?? null) || empty($wpdb->posts)
            || empty($wpdb->postmeta)) { return ''; }
        return " AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} jaam_grp_pm"
            . " JOIN {$wpdb->posts} jaam_grp_child ON jaam_grp_pm.post_id ="
            . " {$wpdb->posts}.ID AND jaam_grp_pm.meta_key = '_children' AND"
            . " (jaam_grp_pm.meta_value LIKE CONCAT('%i:', jaam_grp_child.ID, ';%')"
            . " OR jaam_grp_pm.meta_value LIKE CONCAT('%:\"', jaam_grp_child.ID, '\";%'))"
            . " WHERE jaam_grp_child.post_type = 'product' AND"
            . " (jaam_grp_child.post_status <> 'publish' OR EXISTS (SELECT 1 FROM"
            . " {$wpdb->postmeta} jaam_grp_bad WHERE jaam_grp_bad.post_id ="
            . " jaam_grp_child.ID AND ((jaam_grp_bad.meta_key = '_jaam_price_mode'"
            . " AND jaam_grp_bad.meta_value = 'inquiry') OR"
            . " (jaam_grp_bad.meta_key = '_visibility'"
            . " AND jaam_grp_bad.meta_value = 'hidden')))"
            . self::hiddenTermExclusion($wpdb, 'jaam_grp',
                'jaam_grp_tr.object_id = jaam_grp_child.ID', false) . '))';
    }

    /** Bad = inquiry or non-public (plan §3.11, all roles).
     * Grouped/variable parents aggregate child prices, so any
     * bad child makes parent price HTML/offers bad (live-found). */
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
        if (!function_exists('wc_get_product')) { return false; } foreach ($children as $childId) { if (!is_object(wc_get_product((int) $childId))) { return false; } } return \JaamStoreCore\Catalog\InquiryWall::isInquiryProduct($product, method_exists($product, 'get_id') ? (int) $product->get_id() : 0, 'grouped');
    }

    /* ---- V1: classic HTML / JSON-LD / variation JSON ---- */

    /** `woocommerce_get_price_html` (PHP_INT_MAX): the single
     * filter behind loop/single/widget/shortcode/grouped price
     * HTML. Inquiry/non-public gets the label, never the amount,
     * every role (§3.11; no editor exemption). */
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
     * `data-product_variations` JSON: neutralise price_html +
     * display prices when variation/parent is bad. */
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
     * purchasable (§3.11); also closes grouped template label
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

    /** Arm pre-query inquiry+hidden exclusion for ANY product
     * query filtering/sorting by price (archive min/max/orderby,
     * [products] shortcode, widget meta_key=_price, on-sale).
     * Editors exempt; plain secondary queries untouched. */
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
     * Woo's price-ordering clauses callback is global: any
     * later query sorting/filtering on lookup price columns
     * (or _price meta) gets the exclusion too. Editors exempt. */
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

    /** `woocommerce_price_filter_sql`: exclude inquiry+hidden
     * (term-based, `_visibility` legacy belt) inside the widget
     * bounds aggregate. Editors exempt; unknown aggregate shape
     * fails closed to NULL bounds instead of leaking. */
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
                "jaam_pf_tr.object_id = {$wpdb->posts}.ID")
            . self::groupedBadChildExclusion($wpdb);
        return substr($trimmed, 0, -1) . $exclusion . ')';
    }

    /** On-sale id lists ([sale_products] / on_sale shortcode,
     * products widget show=onsale) are post__in oracles:
     * append inquiry+hidden exclusion to those args. */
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
     * (meta_query exclusion returns empty live; resolved-state
     * filtering on the id list itself instead.)
     * @param array<string,mixed> $args @return array<string,mixed> */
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
                || (!self::isBad($states[$id]
                    ?? ['public' => false, 'inquiry' => true])
                    // Fix8: grouped parent sale flag is child's.
                    && !self::groupedChildState(
                        ['id' => $id])['bad'])));
        return $args;
    }
}
