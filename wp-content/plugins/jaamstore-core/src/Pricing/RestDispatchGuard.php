<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

use JaamStoreCore\Roles\AuditLog;

/**
 * rest_pre_dispatch guards that must run BEFORE WooCommerce
 * prepares a REST write (fix rounds 10-11).
 *
 * Route matching is case-insensitive everywhere: WordPress
 * matches REST routes with the @i flag and does not
 * lowercase the path before rest_pre_dispatch, so a seller
 * write to /wc/V1/PRODUCTS/{id} lands in the same handler
 * as the lowercase spelling (r11 security §3.1). Audit
 * details keep the route exactly as supplied.
 *
 * 1. WooCommerce Abilities API writes are refused
 *    fail-closed for non-admins (r11 wp-woo §2). Woo
 *    11.3.2 registers eight woocommerce/* abilities, all
 *    show_in_rest, executed by WP 7.2 on
 *    wp-abilities/v1/abilities/{name}/run with only the
 *    ability's own permission_callback: readonly
 *    products-query, orders-query, order-notes-query;
 *    writes product-create, product-update, product-delete,
 *    order-update-status, order-add-note. The write
 *    abilities call the product/order setters + save()
 *    directly — no woocommerce_rest_pre_insert_*_object,
 *    no process_product_meta — so a seller price cut,
 *    substitute create or refunded status change would
 *    skip judging, audit and price history entirely.
 *    Rather than mirror the decision stack onto this
 *    surface, every non-admin run of a woocommerce/*
 *    ability that is not a known readonly one is refused
 *    with an audited 403; an ability Woo adds later (a
 *    coupon write, say) is therefore closed by default
 *    until it is enumerated readonly here. The legitimate
 *    seller paths (wc/v3, forms) and admins are untouched.
 *
 * 2. wc/v1 product/coupon writes are refused fail-closed
 *    for non-admins. The v2/v3/v4 controllers fire
 *    woocommerce_rest_pre_insert_{type}_object, which
 *    PricingHooks judges, but the v1 controllers fire
 *    woocommerce_rest_pre_insert_{type} WITHOUT _object
 *    and write price, sale dates and nested variations[]
 *    straight through. The pattern is narrowed to the
 *    product/coupon routes themselves (collection, id,
 *    batch, nested variations): the sibling v1 families
 *    under products/ — categories, attributes and their
 *    terms, tags, shipping_classes, {id}/reviews — carry
 *    no seller price/coupon write (edit_product_terms /
 *    moderation caps by design) and stay seller-allowed
 *    as enumerated; orders/order-refunds sit under
 *    MetaCapGuard's dispatch guard, the rest are
 *    admin/manage_woocommerce class caps the seller
 *    matrix does not grant.
 *
 * 3. Crafted non-scalar money/date values in batch items
 *    are refused before Woo's batch prepare: in batch
 *    subrequests there is no schema validation, so
 *    date_on_sale_from_gmt:[] reaches strtotime(array)
 *    and regular_price:{} reaches wc_format_decimal —
 *    a 500 with no audit instead of a clean 403. The
 *    route match is suffix-anchored, not namespace-bound:
 *    wc-analytics re-registers the v3 product/coupon/
 *    variation controllers under its own namespace, so
 *    the same batch write exists there (r11 wp-woo §3).
 *    Null stays legal (isset semantics: Woo does not
 *    write it).
 *
 * 4. Seller permanent force-delete is refused at
 *    dispatch (r19 wp-woo §2.2): the capability matrix
 *    grants the seller trash/restore only
 *    (delete_product/delete_coupon null), but the
 *    meta-cap decision cannot see the REST force flag,
 *    and batch delete forces every item — a single
 *    DELETE ?force=true or a products/coupons/variations
 *    batch delete would permanently delete with no
 *    trash recovery. Suffix-anchored like §3 so
 *    wc/v2, wc/v3 and wc-analytics spellings all land
 *    here (wc/v1 and abilities already refuse above);
 *    trash (no force, force=false) and restore pass,
 *    admins pass at the guard entry. The pre_delete_post
 *    backstop in MetaCapGuard stays as defence in depth
 *    for non-REST surfaces; this layer gives the clean
 *    audited 403 instead of Woo's 500 cannot-delete.
 *    GW21 also widened the single-delete pattern to
 *    the singular wp/v2/product/{id} CPT base (the
 *    disclosed r20/r21 residual), so that shape gets
 *    the same clean audited 403 at dispatch; trash
 *    (no force / force=false) still passes.
 *
 * get_params() is read only after the route/method gate
 * of the check that needs it (r11 seo-perf §3): this
 * guard runs on every non-admin REST request, including
 * anonymous storefront traffic. After these checks the
 * create-id dispatch guard runs (RestSaleDates::
 * guardRestCreateIds, likewise suffix-anchored).
 *
 * GW21 split (entry program, ADR-027): this class is
 * now only the dispatch-refusal seam above plus
 * delegating facades. The type-clear/heal queue
 * lives in TypeClearSync, post-save check/revert/
 * lookup in PostSavePriceReview, grouped-child
 * resync in GroupedChildSync, the validated-row
 * proof in ParentPriceSync and type-slug resolution
 * in ProductTypeSlug — each growth-capped in
 * scripts/growth-cap-baseline.json.
 */
final class RestDispatchGuard
{
    public const ABILITIES_READONLY = [
        'woocommerce/products-query',
        'woocommerce/orders-query',
        'woocommerce/order-notes-query',
    ];
    /** Known Woo write abilities (refused; unknown too). */

    public const ABILITIES_WRITE_KNOWN = [
        'woocommerce/product-create',
        'woocommerce/product-update',
        'woocommerce/product-delete',
        'woocommerce/order-update-status',
        'woocommerce/order-add-note',
    ];

    /** Money/date keys per batch family (Woo setter inputs). */

    private const PRODUCT_KEYS = [
        'regular_price', 'sale_price',
        'date_on_sale_from', 'date_on_sale_from_gmt',
        'date_on_sale_to', 'date_on_sale_to_gmt',
    ];

    private const COUPON_KEYS = [
        'amount', 'minimum_amount', 'maximum_amount',
        'date_expires', 'date_expires_gmt',
    ];

    /**
     * rest_pre_dispatch entry point.
     *
     * @param mixed $result @param mixed $server
     * @param mixed $request WP_REST_Request
     * @return mixed
     */
    public static function guard($result, $server = null, $request = null)
    {
        if (null !== $result || !is_object($request)
            || !method_exists($request, 'get_route')
            || (function_exists('current_user_can')
                && current_user_can('manage_options'))) {
            return $result;
        }
        $route = (string) $request->get_route();
        $method = strtoupper((string) $request->get_method());

        // 1. Woo write abilities: fail-closed. HEAD/OPTIONS
        // cannot execute an ability (WP validates the
        // method per annotation), so they are not refused.
        if (!in_array($method, ['HEAD', 'OPTIONS'], true)
            && 1 === preg_match(
                '#/wp-abilities/v1/abilities/'
                . '(woocommerce/[a-z0-9\-_/.]+?)/run/?$#i',
                $route, $m)) {
            $ability = strtolower($m[1]);
            if (!in_array($ability, self::ABILITIES_READONLY, true)) {
                return self::refuse($route,
                    'rest_ability_write_forbidden',
                    'ability_' . strtr($ability, ['/' => '_',
                        '-' => '_']) . '_write_forbidden',
                    'این مسیر برای فروشنده بسته است؛ محصول و سفارش را از پنل فروشگاه یا مسیر رسمی ویرایش کنید. چیزی ذخیره نشد.',
                    null, ['ability' => $ability]);
            }
        }

        // 2. wc/v1 product/coupon writes: fail-closed,
        // narrowed to collection/id/batch/variations.
        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)
            && 1 === preg_match(
                '#/wc/v1/(products|coupons)'
                . '(?:/(?:batch|\d+(?:/variations'
                . '(?:/\d+|/batch)?)?))?$#i', $route, $m)) {
            return self::refuse($route, 'rest_v1_write_forbidden',
                'wc_v1_' . strtolower($m[1]) . '_write_forbidden',
                'این مسیر قدیمی برای فروشنده بسته است؛ قیمت و کوپن را از پنل فروشگاه یا مسیر رسمی ویرایش کنید. چیزی ذخیره نشد.');
        }

        // 4. Permanent force-delete (r19 wp-woo §2.2):
        // single DELETE with a truthy force flag, and
        // batch delete (Woo forces every batch item).
        // Suffix-anchored, case-insensitive, so wc/v2,
        // wc/v3, wc-analytics, generic-batch
        // subrequests and the singular wp/v2/product
        // CPT base land here (GW21 widening of the
        // disclosed residual: clean audited 403 at
        // dispatch instead of the pre_delete_post
        // backstop's generic error); wc/v1 and the
        // abilities
        // product-delete already refused above. Trash
        // (force absent/false) passes untouched.
        if ('DELETE' === $method && 1 === preg_match(
                '#/(products?|coupons)/(\d+)'
                . '(?:/variations/(\d+))?$#i', $route, $m)) {
            $force = method_exists($request, 'get_param')
                ? $request->get_param('force')
                : ((array) $request->get_params())['force']
                    ?? null;
            if (self::forceFlag($force)) {
                $family = strtolower($m[1]);
                return self::refuse($route,
                    'rest_force_delete_forbidden',
                    rtrim($family, 's')
                        . '_force_delete_forbidden',
                    'حذف دائمی برای فروشنده بسته است؛ '
                    . 'آن را به زباله‌دان بفرستید تا قابل '
                    . 'برگشت باشد. چیزی حذف نشد.',
                    null, ['product_id' => (int) $m[2]]);
            }
        }
        if ('POST' === $method && 1 === preg_match(
                '#/(products|coupons)(/\d+/variations)?'
                . '/batch$#i', $route, $m)) {
            $params = method_exists($request, 'get_params')
                ? (array) $request->get_params() : [];
            $delete = $params['delete'] ?? null;
            if (is_array($delete)
                && self::batchDeleteCount($delete) > 0) {
                $family = strtolower($m[1]);
                return self::refuse($route,
                    'rest_batch_delete_forbidden',
                    rtrim($family, 's')
                        . '_batch_delete_forbidden',
                    'حذف گروهی دائمی برای فروشنده بسته '
                    . 'است؛ آن‌ها را به زباله‌دان بفرستید '
                    . 'تا قابل برگشت باشند. هیچ‌کدام از '
                    . 'آیتم‌های این دسته (ساخت، '
                    . 'به‌روزرسانی و حذف) انجام نشد.',
                    null, ['delete_count' =>
                        self::batchDeleteCount($delete)]);
            }
        }

        // 3. Crafted batch money/date types, every batch
        // namespace (wc/v*, wc-analytics, any casing).
        if ('POST' === $method && 1 === preg_match(
                '#/(products|coupons)(/\d+/variations)?/batch$#i',
                $route, $m)) {
            $params = method_exists($request, 'get_params')
                ? (array) $request->get_params() : [];
            $keys = 'coupons' === strtolower($m[1])
                ? self::COUPON_KEYS : self::PRODUCT_KEYS;
            $field = self::craftedBatchField($params, $keys);
            if (null !== $field) {
                return self::refuse($route, 'rest_batch_crafted_type',
                    'batch_field_invalid_type',
                    'قیمت یا تاریخ با قالب نامعتبر ارسال شده است؛ چیزی ذخیره نشد.',
                    $field);
            }
        }

        return RestSaleDates::guardRestCreateIds(
            $result, $server, $request);
    }

    /**
     * REST force flag as WP will sanitize it AFTER
     * pre_dispatch (rest_sanitize_boolean parity: the
     * strings 'false'/'0' are false, every other
     * non-empty value true) — a client sending
     * ?force=false is trashing, not force-deleting,
     * and must pass.
     */
    private static function forceFlag(mixed $force): bool
    {
        if (is_string($force)
            && in_array(strtolower($force),
                ['false', '0'], true)) {
            return false;
        }
        return (bool) $force;
    }

    /**
     * Batch delete items Woo would actually process
     * (batch_items skips id 0; an array item forces
     * with its id). Zero means the delete list is a
     * no-op and the batch passes.
     */
    private static function batchDeleteCount(
        array $delete
    ): int {
        $count = 0;
        foreach ($delete as $item) {
            $id = is_array($item)
                ? (int) ($item['id'] ?? 0) : (int) $item;
            if (0 !== $id) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * First crafted (bool/array/object) money/date field in
     * batch create/update items, or null. Nested
     * variations[] rows inside a product item are walked
     * with the product keys.
     *
     * @param string[] $keys
     */
    public static function craftedBatchField(
        array $params, array $keys
    ): ?string {
        // Woo copies top-level (query) params into batch
        // CREATE subrequests, so a crafted top-level money/
        // date key rides into every create item lacking it.
        if ([] !== (array) ($params['create'] ?? [])) {
            $field = self::craftedField($params, $keys);
            if (null !== $field) {
                return 'create.' . $field;
            }
            foreach ((array) ($params['variations'] ?? []) as $row) {
                if (is_array($row)
                    && null !== ($field = self::craftedField(
                        $row, self::PRODUCT_KEYS))) {
                    return 'create.variations.' . $field;
                }
            }
        }
        foreach (['create', 'update'] as $verb) {
            foreach ((array) ($params[$verb] ?? []) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $field = self::craftedField($item, $keys);
                if (null !== $field) {
                    return $verb . '.' . $field;
                }
                foreach ((array) ($item['variations'] ?? []) as $row) {
                    if (is_array($row)
                        && null !== ($field = self::craftedField(
                            $row, self::PRODUCT_KEYS))) {
                        return $verb . '.variations.' . $field;
                    }
                }
            }
        }
        return null;
    }

    private static function craftedField(array $item, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($item[$key])
                && (!is_scalar($item[$key]) || is_bool($item[$key]))) {
                return $key;
            }
        }
        return null;
    }

    /** Audited (rate-limited) clean 403, zero change. */

    private static function refuse(
        string $route, string $surface, string $reason,
        string $message, ?string $field = null,
        array $extra = []
    ) {
        $details = ['surface' => $surface, 'reason' => $reason,
            'route' => $route] + $extra;
        if (null !== $field) {
            $details['field'] = $field;
        }
        AuditLog::recordRejectionRateLimited(
            'price_single_rejected',
            function_exists('get_current_user_id')
                ? (int) get_current_user_id() : 0,
            $details, 'product', 0);
        return class_exists('WP_Error')
            ? new \WP_Error('price_guard_rejected', $message,
                ['status' => 403,
                 'details' => ['reason' => $reason]])
            : null;
    }

    /* ---- GW21 seam facades (compatibility API) ----
     * Implementation and queue state moved to
     * TypeClearSync / PostSavePriceReview /
     * GroupedChildSync; these delegations keep the
     * pre-split public API (callers, tests, pending
     * diagnostics) reading the same state. New code
     * calls the seam classes directly. */

    public static function typeClears(mixed $type, ?array $row): bool
    {
        return TypeClearSync::typeClears($type, $row);
    }

    public static function bindTypeClear(int $id, bool $typeClear): void
    {
        TypeClearSync::bindTypeClear($id, $typeClear);
    }

    public static function queueTypeClear(int $id): void
    {
        TypeClearSync::queueTypeClear($id);
    }

    public static function clearTypeClear(int $id): void
    {
        TypeClearSync::clearTypeClear($id);
    }

    public static function pendingTypeClearIds(): array
    {
        return TypeClearSync::pendingTypeClearIds();
    }

    public static function syncNeeded(int $id, mixed $postedType): bool
    {
        return TypeClearSync::syncNeeded($id, $postedType);
    }

    public static function bindSyncHeal(int $id, bool $needed): void
    {
        TypeClearSync::bindSyncHeal($id, $needed);
    }

    public static function pendingSyncHealIds(): array
    {
        return TypeClearSync::pendingSyncHealIds();
    }

    public static function bindRestCreateSync(mixed $product, mixed $creating): void
    {
        TypeClearSync::bindRestCreateSync($product, $creating);
    }

    public static function applySyncHeal(int $id): void
    {
        TypeClearSync::applySyncHeal($id);
    }

    public static function applyTypeClear(int $id): void
    {
        TypeClearSync::applyTypeClear($id);
    }

    public static function clearTypeClearProps(mixed $product, mixed $postedType): void
    {
        TypeClearSync::clearTypeClearProps($product, $postedType);
    }

    public static function reviewPostSaveRest(int $id, array $snapshot, array $final, mixed $history, bool $confirmed, int $actorId): void
    {
        PostSavePriceReview::reviewPostSaveRest($id, $snapshot, $final, $history, $confirmed, $actorId);
    }

    public static function revertPriceMeta(int $productId, array $snapshot): void
    {
        PostSavePriceReview::revertPriceMeta($productId, $snapshot);
    }

    public static function syncLookup(int $id): void
    {
        PostSavePriceReview::syncLookup($id);
    }

    public static function refreshRestPrice(mixed $product): void
    {
        PostSavePriceReview::refreshRestPrice($product);
    }

    public static function registerVariationParentSync(): void
    {
        GroupedChildSync::registerVariationParentSync();
    }

    public static function queueGroupedParentSync(mixed $object): void
    {
        GroupedChildSync::queueGroupedParentSync($object);
    }

    public static function queueParentSyncOnChildEvent(mixed $postId, mixed $post = null): void
    {
        GroupedChildSync::queueParentSyncOnChildEvent($postId, $post);
    }

    public static function queueParentSyncOnUntrash(mixed $postId, mixed $post = null): void
    {
        GroupedChildSync::queueParentSyncOnUntrash($postId, $post);
    }

    public static function queueParentSyncOnStatusTransition(mixed $newStatus, mixed $oldStatus, mixed $post = null): void
    {
        GroupedChildSync::queueParentSyncOnStatusTransition($newStatus, $oldStatus, $post);
    }

    public static function queueGroupedParentSyncOnDelete(mixed $check, mixed $object = null): mixed
    {
        return GroupedChildSync::queueGroupedParentSyncOnDelete($check, $object);
    }
}
