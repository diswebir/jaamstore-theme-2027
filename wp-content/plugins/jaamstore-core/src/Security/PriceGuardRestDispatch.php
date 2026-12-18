<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: REST dispatch scope + catalog DTO
 * egress scrub (ADR-027 capped seam; locked by Fix2A/C tests).
 */
trait PriceGuardRestDispatch
{
    /** T1+U1: arm pre-query exclusion, guest Store price lists, HEAD too. */
    public static function guardRestPreDispatch(
        mixed $result, mixed $server = null, mixed $request = null): mixed {
        if (null !== $result || !is_object($request)
            || !method_exists($request, 'get_route')
            || !preg_match('#^/wc/store/v\d+/products(/collection-data)?/?$#i',
                (string) $request->get_route())
            || (method_exists($request, 'get_method') && !in_array(
                strtoupper((string) $request->get_method()),
                ['GET', 'HEAD'], true))
            || (function_exists('current_user_can')
                && current_user_can('edit_products'))) {
            return $result;
        }
        $params = method_exists($request, 'get_params')
            ? (array) $request->get_params() : [];
        if (!empty($params['min_price']) || !empty($params['max_price'])
            || 'price' === strtolower((string) ($params['orderby'] ?? ''))
            || (array_key_exists('on_sale', $params) && null !== $params['on_sale']
                && '' !== $params['on_sale'])) {
            self::$priceOracleArmed[] = spl_object_id($request);
        }
        return $result;
    }

    /** Armed: exclude inquiry+hidden (parent-aware) pre-query.
     * @param array<string,string> $clauses @return array<string,string> */
    public static function guardStorePriceOracleClauses(
        array $clauses, mixed $query = null): array {
        global $wpdb;
        $classic = is_object($query) && in_array(spl_object_id($query),
            self::$classicOracleArmed, true);
        if (([] === self::$priceOracleArmed && !$classic)
            || !is_object($wpdb ?? null) || empty($wpdb->posts)
            || empty($wpdb->postmeta)) {
            return $clauses;
        }
        $types = is_object($query) && method_exists($query, 'get')
            ? array_filter((array) $query->get('post_type')) : [];
        if ([] !== $types && !array_intersect($types,
            ['product', 'product_variation'])) {
            return $clauses;
        }
        $clauses['where'] = ($clauses['where'] ?? '')
            . " AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} jaam_oracle_pm"
            . " WHERE jaam_oracle_pm.post_id IN ({$wpdb->posts}.ID,"
            . " {$wpdb->posts}.post_parent) AND ((jaam_oracle_pm.meta_key"
            . " = '_jaam_price_mode' AND jaam_oracle_pm.meta_value = 'inquiry')"
            . " OR (jaam_oracle_pm.meta_key = '_visibility'"
            . " AND jaam_oracle_pm.meta_value = 'hidden')))";
        return $clauses;
    }

    /** `rest_post_dispatch`: wc/store + catalog route only;
     * other namespaces untouched, Store route never closed. */
    public static function guardRestPostDispatch(
        mixed $response, mixed $server = null,
        mixed $request = null
    ): mixed {
        if (is_object($request)) { // disarm price-oracle exclusion
            self::$priceOracleArmed = array_values(array_diff(
                self::$priceOracleArmed, [spl_object_id($request)]));
        }
        $route = is_object($request)
            && method_exists($request, 'get_route')
            ? (string) $request->get_route() : '';
        // R1: WP matches routes case-insensitively
        // (`@^route$@i`) and get_route() returns the route
        // as sent, so every scope here is case-insensitive;
        // batch sub-requests fire this filter per sub-route.
        $isStore = (bool) preg_match(
            '#^/wc/store/v\d+(/|$)#i', $route);
        $isCatalog = (bool) preg_match(
            '#^/jaamstore/v\d+/catalog/?$#i', $route);
        // R9: Woo products-query ability output carries
        // price/regular_price/sale_price for sellers.
        $isAbility = (bool) preg_match(
            '#^/wp-abilities/v\d+/abilities/woocommerce'
            . '/products-query/run/?$#i', $route);
        if ((!$isStore && !$isCatalog && !$isAbility)
            || !is_object($response)
            || !method_exists($response, 'get_data')
            || !method_exists($response, 'set_data')) {
            return $response;
        }
        if ($isAbility) {
            $response->set_data(self::scrubAbilityData(
                $response->get_data()));
            return $response;
        }
        if ($isCatalog) {
            [$data, $changed] = self::scrubCatalogData(
                $response->get_data());
            if ($changed) {
                $response->set_data($data);
                // ETag was computed over the pre-scrub body.
                if (method_exists($response, 'get_headers')
                    && method_exists($response, 'set_headers')) {
                    $headers = (array) $response->get_headers();
                    foreach (array_keys($headers) as $name) {
                        if ('etag' === strtolower(
                            (string) $name)) {
                            unset($headers[$name]);
                        }
                    }
                    $response->set_headers($headers);
                }
            }
            return $response;
        }
        $result = self::scrubStoreData($response->get_data());
        if ($result['root_removed']) {
            $response->set_data([
                'code' => 'rest_no_route',
                'message' => self::t('محصول پیدا نشد.'),
                'data' => ['status' => 404],
            ]);
            if (method_exists($response, 'set_status')) {
                $response->set_status(404);
            }
            return $response;
        }
        $response->set_data($result['data']);
        if ($result['list_removed'] > 0) {
            // No fabricated pagination counts.
            if (method_exists($response, 'get_headers')
                && method_exists($response, 'set_headers')) {
                $headers = (array) $response->get_headers();
                foreach (array_keys($headers) as $name) {
                    if (in_array(strtolower((string) $name),
                        ['x-wp-total', 'x-wp-totalpages'],
                        true)) {
                        unset($headers[$name]);
                    }
                }
                $response->set_headers($headers);
            }
            error_log('[jaamstore] price guard removed '
                . $result['list_removed']
                . ' non-public product node(s) from a '
                . 'Store API list');
        }
        if ([] !== $result['unknown_price_keys']) {
            error_log('[jaamstore] price guard neutralised '
                . 'unknown price key(s): '
                . implode(',', $result['unknown_price_keys']));
        }
        return $response;
    }


    /**
     * Own catalog REST egress (S2): inquiry DTO must not
     * carry any extra price-like field (discount_percent,
     * price_range, min_price_toman, cost, msrp, value,
     * charge, ...), however a future DTO names it. Public
     * items pass byte-identical. Defence behind
     * RestCatalogEndpoint::guardPrice().
     *
     * @return array{0:mixed,1:bool} [data, changed]
     */
    public static function scrubCatalogData(mixed $data): array
    {
        $changed = false;
        $seen = [];
        $out = self::scrubCatalogNode(
            $data, 0, $seen, $changed);
        return [$out, $changed];
    }

    /** @param array<int,bool> $seen */
    private static function scrubCatalogNode(
        mixed $node, int $depth, array &$seen, bool &$changed
    ): mixed {
        if ($depth > self::MAX_DEPTH) {
            // R5: past the cap the subtree fails closed
            // instead of leaking text/synonyms untouched.
            if (is_array($node) || is_object($node)) {
                $changed = true;
                return null;
            }
            return $node;
        }
        if (!is_array($node) && !is_object($node)) {
            return $node;
        }
        if (is_object($node)) {
            $oid = spl_object_id($node);
            if (isset($seen[$oid])) {
                return $node;
            }
            $seen[$oid] = true;
        }
        if (self::isInquiryDto($node)) {
            return self::neutraliseDto($node, $changed);
        }
        foreach (self::entries($node) as $key => $value) {
            $node = self::set($node, $key,
                self::scrubCatalogNode(
                    $value, $depth + 1, $seen, $changed));
        }
        return $node;
    }

    private static function isInquiryDto(mixed $node): bool
    {
        if (!empty(self::get($node, 'is_inquiry'))) {
            return true;
        }
        $price = self::get($node, 'price');
        if (!is_array($price) && !is_object($price)) {
            return false;
        }
        if (!self::has($price, 'is_inquiry')
            && !self::has($price, 'price_toman')) {
            return false;
        }
        return !empty(self::get($price, 'is_inquiry'))
            || null === self::get($price, 'price_toman');
    }

    private static function neutraliseDto(
        mixed $node, bool &$changed
    ): mixed {
        $id = self::nodeId($node);
        $values = array_merge(
            $id > 0 ? self::collectPriceValues($id) : [],
            self::collectKeyedValues($node),
            self::collectExtensionValues($node));
        $before = $node;
        $node = self::nullDtoPriceKeys($node, 0);
        $dtoCtx = ['unknown' => [], 'list_removed' => 0];
        $node = self::nullTopUnknownNumeric($node, $dtoCtx);
        // R4: unknown numeric extension values (a supplier
        // value under an invented key) never leave either.
        if (self::has($node, 'extensions')) {
            $ctx = ['unknown' => [], 'list_removed' => 0];
            $node = self::set($node, 'extensions',
                self::nullUnknownNumeric(
                    self::get($node, 'extensions'), $ctx));
        }
        $price = self::get($node, 'price');
        if (is_array($price) || is_object($price)) {
            foreach (['price_toman' => null,
                      'regular_price_toman' => null,
                      'on_sale' => false,
                      'is_inquiry' => true] as $k => $v) {
                if (self::has($price, $k)) {
                    $price = self::set($price, $k, $v);
                }
            }
            $node = self::set($node, 'price', $price);
        }
        if ([] !== $values) {
            $node = self::stripNodeStrings($node, $values);
        }
        if ($node !== $before) {
            $changed = true;
        }
        return $node;
    }

    private static function nullDtoPriceKeys(
        mixed $node, int $depth
    ): mixed {
        if ($depth > self::MAX_DEPTH) {
            return (is_array($node) || is_object($node))
                ? null : $node;
        }
        if (!is_array($node) && !is_object($node)) {
            return $node;
        }
        foreach (self::entries($node) as $key => $value) {
            $name = (string) $key;
            if (in_array($name, ['is_inquiry', 'price_toman',
                    'regular_price_toman', 'on_sale'], true)) {
                continue;
            }
            if ('price' === $name
                && (is_array($value) || is_object($value))) {
                $node = self::set($node, $key,
                    self::nullDtoPriceKeys($value, $depth + 1));
                continue;
            }
            if (self::isPriceKey($name, $value, true)
                && !in_array($name,
                    self::SAFE_PRICE_KEYS, true)) {
                $node = self::set($node, $key, null);
                continue;
            }
            if (is_array($value) || is_object($value)) {
                $node = self::set($node, $key,
                    self::nullDtoPriceKeys($value, $depth + 1));
            }
        }
        return $node;
    }
}
