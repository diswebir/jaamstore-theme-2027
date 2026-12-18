<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: Cart guards + wc/v3+v1 prepare/query guards.
 * Methods moved verbatim from StoreApiPriceGuard at fix
 * round 2 integration (ADR-027 capped seams); behaviour
 * is locked by Phase3Fix2ATest/Phase3CTest. Private
 * state/constants stay on the using class.
 */
trait PriceGuardCartWc
{
    /**
     * `woocommerce_add_to_cart_validation`: inquiry and
     * non-public products can never enter the cart.
     */
    public static function guardAddToCart(
        mixed $passed, mixed $productId = 0,
        mixed $quantity = 0, mixed $variationId = 0,
        mixed $variations = null, mixed $cartItemData = null
    ): bool {
        if (!$passed) {
            return false;
        }
        $id = (int) $variationId > 0
            ? (int) $variationId : (int) $productId;
        if ($id <= 0) {
            return true;
        }
        $state = self::resolveStates([$id])[$id]
            ?? ['public' => false, 'inquiry' => true];
        if (!self::isBad($state)) {
            return true;
        }
        if (function_exists('wc_add_notice')) {
            wc_add_notice(self::t(
                'این محصول قیمت استعلامی دارد یا قابل خرید '
                . 'نیست و به سبد افزوده نشد.'), 'error');
        }
        return false;
    }

    /**
     * `woocommerce_store_api_validate_add_to_cart` (pinned
     * source: callbacks throw to prevent the add). Defence
     * behind the validation filter above.
     */
    public static function guardStoreValidateAddToCart(
        mixed $product, mixed $request = null
    ): void {
        if (!is_object($product)) {
            return;
        }
        if (self::isBad(self::stateFromObject($product))) {
            throw new \Exception(self::t(
                'این محصول قیمت استعلامی دارد یا قابل خرید '
                . 'نیست و به سبد افزوده نشد.'));
        }
    }

    /**
     * `woocommerce_cart_item_is_purchasable` (session load
     * only): since fix round 5 inquiry/non-public products
     * are is_purchasable=false, so Woo's session load would
     * drop a flipped cart item itself with a generic error
     * notice (409 woocommerce_rest_cart_item_error) before
     * guardCartLoaded can remove it. Keep bad items through
     * the load so the guard removal below runs and checkout
     * answers 409 jaam_inquiry_item_removed with the
     * corrected cart. Normal products keep Woo's verdict.
     */
    public static function guardCartItemIsPurchasable(
        mixed $purchasable, mixed $key = null,
        mixed $values = null, mixed $product = null
    ): mixed {
        return is_object($product)
            && self::isBad(self::stateFromObject($product))
            ? true : $purchasable;
    }

    /**
     * `woocommerce_cart_loaded_from_session`: remove items
     * that became inquiry/non-public after being added, in
     * every cart read, before totals are built; recalculate
     * so totals and the session never include them.
     */
    public static function guardCartLoaded(mixed $cart): void
    {
        if (!is_object($cart)
            || !method_exists($cart, 'get_cart')
            || !method_exists($cart, 'remove_cart_item')) {
            return;
        }
        $items = $cart->get_cart();
        if (!is_array($items) || [] === $items) {
            return;
        }
        $ids = [];
        foreach ($items as $item) {
            $id = self::cartItemProductId($item);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $states = self::resolveStates(array_values($ids));
        $removed = false;
        foreach ($items as $key => $item) {
            $id = self::cartItemProductId($item);
            $state = $states[$id]
                ?? ['public' => false, 'inquiry' => true];
            if (!self::isBad($state)) {
                continue;
            }
            $title = '';
            $data = is_array($item) ? ($item['data'] ?? null)
                : null;
            if (is_object($data)
                && method_exists($data, 'get_name')) {
                $title = (string) $data->get_name();
            }
            self::$removedTitles[] = '' !== $title
                ? $title : self::t('محصول');
            $cart->remove_cart_item($key);
            $removed = true;
        }
        if ($removed && method_exists(
            $cart, 'calculate_totals')) {
            $cart->calculate_totals();
        }
    }

    private static function cartItemProductId(
        mixed $item
    ): int {
        if (!is_array($item)) {
            return 0;
        }
        $variation = (int) ($item['variation_id'] ?? 0);
        return $variation > 0
            ? $variation : (int) ($item['product_id'] ?? 0);
    }

    /**
     * `woocommerce_store_api_cart_errors`: announce this
     * request's removals. GET cart/checkout show the error
     * in `errors[]` (200, corrected cart); POST checkout
     * turns it into 409 with the corrected cart, so an order
     * is never placed at a silently changed total. The next
     * attempt (item already gone) proceeds normally.
     */
    public static function guardCartErrors(
        mixed $errors, mixed $cart = null
    ): mixed {
        if ([] === self::$removedTitles) {
            return $errors;
        }
        $titles = array_values(
            array_unique(self::$removedTitles));
        $message = sprintf(
            self::t('«%s» از سبد حذف شد چون قیمت آن '
                . 'استعلامی است یا دیگر قابل خرید نیست.'),
            implode('»، «', $titles));
        if (is_object($errors)
            && method_exists($errors, 'add')) {
            $codes = method_exists($errors, 'get_error_codes')
                ? (array) $errors->get_error_codes() : [];
            if (!in_array(self::REMOVED_CODE, $codes, true)) {
                $errors->add(self::REMOVED_CODE, $message);
            }
            return $errors;
        }
        if (is_array($errors)) {
            $errors[] = ['code' => self::REMOVED_CODE,
                'message' => $message];
        }
        return $errors;
    }

    /* ---------------- wc/v3 --------------------------------- */

    /**
     * wc/v3 product/variation prepare filters: inquiry price
     * is scrubbed for every role, including editors; price
     * editing stays in the classic admin. A non-public
     * (hidden/draft/private) product's price is also
     * scrubbed for users without `edit_products` (S5), so
     * a guest single-read cannot price a hidden product.
     */
    public static function guardWcPrepare(
        mixed $response, mixed $object = null,
        mixed $request = null
    ): mixed {
        $isResponse = is_object($response)
            && method_exists($response, 'get_data')
            && method_exists($response, 'set_data');
        $data = $isResponse ? $response->get_data() : $response;
        if (!is_array($data)) {
            return $response;
        }
        $id = self::nodeId($data);
        if ($id <= 0 && is_object($object)) {
            $id = method_exists($object, 'get_id')
                ? (int) $object->get_id()
                : (int) ($object->ID ?? 0);
        }
        $state = is_object($object)
            ? self::stateFromObject($object)
            : (self::resolveStates([$id])[$id]
                ?? ['public' => false, 'inquiry' => true]);
        $canEdit = function_exists('current_user_can')
            && current_user_can('edit_products');
        // Fix8: grouped parent aggregates child prices;
        // inquiry child scrubs for every role, non-public
        // child for non-editors (classicBadProduct mirror).
        $child = self::groupedChildState($data);
        if (is_object($object)
            && method_exists($object, 'get_children')) {
            $extra = self::groupedChildState(
                ['grouped_items' => $object->get_children()]);
            $child['bad'] = $child['bad'] || $extra['bad'];
            $child['inquiry'] = $child['inquiry']
                || $extra['inquiry'];
            $child['ids'] = array_values(array_unique(
                array_merge($child['ids'], $extra['ids'])));
        }
        if (!$state['inquiry'] && !$child['inquiry']
            && ($canEdit
                || ($state['public'] && !$child['bad']))) {
            return $response;
        }
        // Text-strip values: stored price + keyed synonyms
        // + removed meta values (collected below).
        $values = array_merge(
            $id > 0 ? self::collectPriceValues($id) : [],
            self::collectKeyedValues($data),
            self::collectExtensionValues($data));
        foreach ($child['ids'] as $childId) {
            $values = array_merge($values,
                self::collectPriceValues($childId));
        }
        foreach (['price', 'regular_price', 'sale_price',
                  'price_html'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '';
            }
        }
        foreach (['on_sale', 'purchasable'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = false;
            }
        }
        $ctx = ['unknown' => [], 'list_removed' => 0];
        if (isset($data['meta_data'])
            && is_array($data['meta_data'])) {
            // S1+R4: synonym family, unknown numeric and
            // monetary meta all go; allowlist stays.
            $data['meta_data'] = self::scrubMetaData(
                $data['meta_data'], $values, $ctx);
        }
        if (isset($data['meta'])
            && (is_array($data['meta'])
                || is_object($data['meta']))) {
            $data['meta'] = self::scrubMetaAssoc(
                $data['meta'], $values, $ctx);
        }
        foreach ($data as $key => $value) {
            if ((is_array($value) || is_object($value))
                && !in_array((string) $key,
                    self::STRUCTURAL_KEYS, true)
                && 'meta' !== (string) $key) {
                $data[$key] = self::nullPriceKeys($value, $ctx);
                continue;
            }
            if (self::isUnknownPriceKey(
                (string) $key, $value, true)) {
                $ctx['unknown'][] = (string) $key;
                $data[$key] = null;
            }
        }
        if (isset($data['extensions'])) {
            $extensions = self::nullPriceKeys(
                $data['extensions'], $ctx);
            $data['extensions'] = self::nullUnknownNumeric(
                $extensions, $ctx);
        }
        if ([] !== $ctx['unknown']) {
            error_log('[jaamstore] price guard neutralised '
                . 'unknown wc price/meta key(s): '
                . implode(',', array_unique($ctx['unknown'])));
        }
        if (array_key_exists('price_range', $data)) {
            $data['price_range'] = null;
        }
        $data = self::nullTopUnknownNumeric($data, $ctx);
        // S2: description/short_description/name (and any
        // other string, meta values included) lose every
        // textual shape of the price.
        $values = array_values(array_unique($values));
        if ([] !== $values) {
            $data = self::stripNodeStrings($data, $values);
        }
        if ($isResponse) {
            $response->set_data($data);
            return $response;
        }
        return $data;
    }

    private static function metaRowKey(mixed $row): ?string
    {
        if (is_array($row) && isset($row['key'])) {
            return (string) $row['key'];
        }
        if (is_object($row)) {
            if (method_exists($row, 'get_data')) {
                $data = $row->get_data();
                return is_array($data) && isset($data['key'])
                    ? (string) $data['key'] : null;
            }
            if (isset($row->key)) {
                return (string) $row->key;
            }
        }
        return null;
    }

    /**
     * wc/v3 list query: without `edit_products` the list is
     * limited to published, non-hidden products (S5:
     * guest/customer never see private/draft/pending/trash
     * NOR hidden published products with prices, matching
     * the Store API). Hidden = exclude-from-catalog +
     * exclude-from-search terms, or legacy `_visibility`
     * meta = hidden; both are excluded fail-closed.
     */
    public static function guardWcQuery(
        mixed $args, mixed $request = null
    ): mixed {
        if (!is_array($args)) {
            return $args;
        }
        $canEdit = function_exists('current_user_can')
            && current_user_can('edit_products');
        if ($canEdit) {
            return $args;
        }
        $args['post_status'] = ['publish'];
        $taxClause = [
            'taxonomy' => 'product_visibility',
            'field' => 'slug',
            'terms' => ['exclude-from-catalog',
                'exclude-from-search'],
            'operator' => 'NOT IN',
        ];
        $tax = $args['tax_query'] ?? null;
        $args['tax_query'] = is_array($tax) && [] !== $tax
            ? ['relation' => 'AND', $tax, $taxClause]
            : [$taxClause];
        $metaClause = [
            'relation' => 'OR',
            ['key' => '_visibility',
                'compare' => 'NOT EXISTS'],
            ['key' => '_visibility', 'value' => 'hidden',
                'compare' => '!='],
        ];
        $meta = $args['meta_query'] ?? null;
        $args['meta_query'] = is_array($meta) && [] !== $meta
            ? ['relation' => 'AND', $meta, $metaClause]
            : [$metaClause];
        return $args;
    }

    /* ---------------- wp/v2 core + search (R2) ------------ */
}
