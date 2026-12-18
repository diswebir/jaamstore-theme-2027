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
 *
 * get_params() is read only after the route/method gate
 * of the check that needs it (r11 seo-perf §3): this
 * guard runs on every non-admin REST request, including
 * anonymous storefront traffic. After these checks the
 * create-id dispatch guard runs (RestSaleDates::
 * guardRestCreateIds, likewise suffix-anchored).
 */
final class RestDispatchGuard
{
    /** Woo abilities a non-admin may run (readonly, r11). */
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
        // wc/v3, wc-analytics and generic-batch
        // subrequests land here; wc/v1 and the abilities
        // product-delete already refused above. Trash
        // (force absent/false) passes untouched.
        if ('DELETE' === $method && 1 === preg_match(
                '#/(products|coupons)/(\d+)'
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

    /**
     * Type change to variable/grouped clears the parent's
     * prices, sale bounds and _price in Woo's save (fix
     * round 10, wp-woo §3) even when no price/date key is
     * posted — that clear must be judged/audited like an
     * explicit clear, and it seeds the baseline lock. True
     * only when a persisted priced/dated row would lose
     * something; an already-variable parent (row prices
     * read empty) or a fresh create clears nothing.
     *
     * @param array<string,mixed>|null $row persisted currentRow
     */
    public static function typeClears(mixed $type, ?array $row): bool
    {
        // The posted VALUE is normalized exactly as Woo
        // resolves it (r12 security §3.1): the form save
        // runs sanitize_title(product-type), so VARIABLE,
        // " variable" and "variable." all convert, and
        // the REST batch classname lookup is likewise
        // case-insensitive — a strict compare judged none
        // of those spellings. A REST "variable." Woo
        // itself falls back from is over-judged here; the
        // purge type proof drops it, audit-only.
        if (null === $row || !in_array(
                self::normalizeType($type),
                ['variable', 'grouped'], true)) {
            return false;
        }
        if (null !== ($row['regular_price'] ?? null)
            || null !== ($row['sale_price'] ?? null)
            || null !== ($row['sale_date_from'] ?? null)
            || null !== ($row['sale_date_to'] ?? null)) {
            return true;
        }
        if (!function_exists('get_post_meta')) {
            return false;
        }
        $price = get_post_meta(
            (int) ($row['id'] ?? 0), '_price', true);
        if (is_array($price)) {
            $price = $price[0] ?? '';
        }
        return '' !== (string) $price;
    }

    /**
     * Retained price meta purged after a type-clear; every
     * key is snapshotted and purged per-key (r12
     * architect: a _price sync during the save must not
     * defeat purging the other keys).
     */
    private const TYPE_CLEAR_META = [
        '_regular_price', '_sale_price', '_price',
        '_sale_price_dates_from', '_sale_price_dates_to',
    ];

    /**
     * Type-clears awaiting their save, id => snapshot of
     * the retained price meta at queue time (r11
     * architect §1).
     *
     * @var array<int,array<string,string>>
     */
    private static array $pendingTypeClear = [];

    /**
     * Grouped/variable parents awaiting the unified
     * post-save sync resync, id => true (r16 merchant
     * §4 empty-row heal, widened r17 architect/merchant/
     * wp-woo to every named save surface and to stale
     * non-empty rows). Separate from the type-clear
     * purge queue: the sync writes only the exact
     * validated child rows + lookup, purges no retained
     * meta and audits nothing; retained-meta purge stays
     * on the type-clear queue alone.
     *
     * @var array<int,bool>
     */
    private static array $pendingSyncHeal = [];

    /**
     * Bind the purge queue to one save attempt: an allowed
     * type-clear queues it, any later judged save of the
     * same id that is not a type-clear clears a stale
     * entry, so a purge queued by a save that then failed
     * (batch item error, no insert hook) can never land
     * on the next item for that id. Every actor binds,
     * admin included: retained meta after an admin
     * type-clear is the same data-integrity defect, not a
     * price decision (r11 architect §1).
     */
    public static function bindTypeClear(
        int $id, bool $typeClear
    ): void {
        if ($typeClear) {
            self::queueTypeClear($id);
        } else {
            self::clearTypeClear($id);
        }
    }

    /**
     * Queue the meta purge for an allowed type-clear
     * (E live r10): Woo's variable/grouped save clears the
     * sale bounds but RETAINS _regular_price/_sale_price/
     * _price meta, so REST still showed price=1000000 and
     * purchasable on the cleared parent. The purge runs in
     * the post-save record hooks, after Woo writes. Every
     * retained key is snapshotted so apply can prove,
     * per key, it is purging this save's residue, not a
     * later save's judged price.
     */
    public static function queueTypeClear(int $id): void
    {
        if ($id > 0) {
            self::$pendingTypeClear[$id] = self::priceMeta($id);
        }
    }

    /** Drop a queued purge without applying it. */
    public static function clearTypeClear(int $id): void
    {
        unset(self::$pendingTypeClear[$id]);
    }

    /** Queued purge ids (unit seam / diagnostics). */
    public static function pendingTypeClearIds(): array
    {
        return array_keys(self::$pendingTypeClear);
    }

    /**
     * True when a save should queue the unified grouped/
     * variable sync resync (r17 architect §2, merchant
     * §4, wp-woo §2): the posted type normalizes to
     * grouped/variable OR the persisted type already is
     * one — regardless of whether the stored _price rows
     * are empty (r16 heal), stale (child repriced, parent
     * never resynced) or poisoned by Woo's raw grouped
     * sync in the same save (REST grouped_products adding
     * a draft cheap child with no type key: rows
     * ["50000","950000"] + lookup min 50000 stood with
     * zero audit). Every named surface binds it — form,
     * REST, quick-edit, bulk-edit — so correctness no
     * longer depends on which surface or which posted
     * keys the save carried. The final type is re-proved
     * at apply, so a padded REST spelling Woo fell back
     * from (type stayed simple) drops the resync.
     *
     * Perf (r17 seo-perf): an explicitly posted
     * non-parent type (the form's product-type=simple on
     * most of the catalogue, REST type=simple/external)
     * fast-rejects with NO productType() taxonomy read;
     * a conversion away from grouped/variable needs no
     * resync either (apply would drop it on the final-
     * type re-proof). Only a missing/empty posted type
     * pays the persisted-type read, which P1/P4 require.
     */
    public static function syncNeeded(
        int $id, mixed $postedType
    ): bool {
        if ($id <= 0 || !function_exists('get_post_meta')) {
            return false;
        }
        $posted = self::normalizeType($postedType);
        if ('' !== $posted) {
            return in_array($posted,
                ['variable', 'grouped'], true);
        }
        return in_array(self::productType($id),
            ['variable', 'grouped'], true);
    }

    /**
     * Bind the sync queue to one save attempt, exactly
     * like bindTypeClear: an allowed save queues it, any
     * later judged save of the same id that does not
     * need it clears a stale entry, so a resync queued
     * by a save that then failed can never land on the
     * next item for that id. Every actor binds, admin
     * included: filter/REST price truth is not a price
     * decision.
     */
    public static function bindSyncHeal(
        int $id, bool $needed
    ): void {
        if ($needed && $id > 0) {
            self::$pendingSyncHeal[$id] = true;
        } else {
            unset(self::$pendingSyncHeal[$id]);
        }
    }

    /** Queued heal ids (unit seam / diagnostics). */
    public static function pendingSyncHealIds(): array
    {
        return array_keys(self::$pendingSyncHeal);
    }

    /**
     * REST create sync bind (r18 security §3.1 / wp-woo
     * §2.1): on create the pre-insert id is 0, so the
     * guard's routine/priced bindSyncQueue queued nothing
     * and Woo's raw grouped create sync (no status check
     * over _children) planted a draft/private child's
     * price in the published parent's _price rows +
     * lookup, seller+admin, zero audit. The insert hook
     * (recordProductRest) knows the final id, so bind the
     * unified sync there for a created grouped/variable
     * parent, before recordSinglePrice applies it in the
     * same moment — single create, batch create items and
     * wc-analytics create all reach the same insert hook
     * per item, routine and priced branches alike (the
     * bind no longer depends on which guard branch ran).
     * The object is Woo's re-read saved object, so its
     * type is canonical: simple/external/variation
     * creates fast-reject with no taxonomy read, and
     * applySyncHeal still re-proves the persisted term,
     * so a type Woo fell back from drops with rows
     * untouched. Empty-validated stays/purges to empty,
     * zero audit (heal semantics, as every sync apply).
     */
    public static function bindRestCreateSync(
        mixed $product, mixed $creating
    ): void {
        if (empty($creating) || !is_object($product)
            || !method_exists($product, 'get_id')) {
            return;
        }
        $id = (int) $product->get_id();
        $type = method_exists($product, 'get_type')
            ? self::normalizeType($product->get_type()) : '';
        if ($id > 0 && (in_array($type,
                ['variable', 'grouped'], true)
                || ('' === $type
                    && self::syncNeeded($id, null)))) {
            self::bindSyncHeal($id, true);
        }
    }

    /**
     * REST response-body price refresh (r18 wp-woo §3):
     * Woo's save_object re-reads the product BEFORE the
     * insert hook, so its price prop carries Woo's raw
     * synced min (the draft child's 50000 on P1) while
     * the guard sync then writes exact rows/lookup to
     * meta only — stored/GET exact, PUT/batch/create
     * response body pre-sync. The insert hook receives
     * the SAME object Woo then prepares the response
     * from (create_item/update_item in the pinned CRUD
     * controller; batch_items collects each item's
     * response, wc-analytics re-registers the same v3
     * controllers), so after recordSinglePrice applies
     * the sync, refresh the grouped/variable object's
     * price prop from the final stored rows (first row
     * is the validated min; empty-validated is '').
     * No save follows in Woo's flow, so the prop change
     * is response-only; simple/variation objects are
     * untouched (their price prop is their own judged
     * price, already exact).
     */
    public static function refreshRestPrice(
        mixed $product
    ): void {
        if (!is_object($product)
            || !method_exists($product, 'get_id')
            || !method_exists($product, 'set_price')
            || !method_exists($product, 'get_type')
            || !in_array(self::normalizeType(
                    $product->get_type()),
                ['variable', 'grouped'], true)
            || !function_exists('get_post_meta')) {
            return;
        }
        $rows = self::priceRows((int) $product->get_id());
        $product->set_price($rows[0] ?? '');
    }

    /**
     * Grouped parents with a shutdown resync already
     * registered this request, id => true (r18): one
     * registration per parent however many variation
     * saves/deletes queue it; the closure clears its own
     * entry when it fires.
     *
     * @var array<int,bool>
     */
    private static array $pendingParentSyncShutdown = [];

    /**
     * Variation save under a grouped parent (r18 wp-woo
     * §2.2): Woo sets a variation's parent_id with no
     * parent-type check, and EVERY variation save/delete
     * defers a parent sync (maybe_defer_product_sync ->
     * shutdown priority 10 do_deferred_product_sync);
     * for a grouped parent that is the raw
     * update_prices_from_children over _children incl.
     * any draft/private child still listed, re-poisoning
     * exact rows + lookup at shutdown with zero audit.
     * Hooked on woocommerce_after_product_object_save —
     * the same save every surface (REST single/batch/
     * analytics, form, bulk, nested) funnels through,
     * fired after Woo registers its deferred sync — and
     * on woocommerce_pre_delete_product for deletes
     * (below). A grouped parent queues the unified sync
     * applied at shutdown priority 11, strictly after
     * Woo's deferred raw sync (10) and before the
     * exact-restore flush (999): validated rows/lookup
     * exact, zero audit, seller+admin (truth, not a
     * price decision; a refused variation save never
     * reaches the after-save hook, so nothing queues).
     * A variable parent queues nothing: Woo's deferred
     * variable sync is DISTINCT visible-child rows,
     * validated parity, so no double scan is paid on
     * the normal variation path — one cached term read
     * to prove the parent type is the whole cost.
     * Parentless products (the whole normal catalogue,
     * grouped children included) fast-reject on the
     * parent_id prop before any read. The child's own
     * type is not checked: Woo defers the parent sync
     * for ANY saved/deleted object with a parent_id, so
     * a simple product reparented under a grouped
     * parent re-poisons it exactly as a variation does.
     */
    /**
     * Wire the parent resync hooks: variation-under-
     * grouped save/delete (r18) plus grouped-child
     * trash/restore/delete post events (r19, below).
     */
    public static function registerVariationParentSync(): void
    {
        add_action('woocommerce_after_product_object_save',
            [self::class, 'queueGroupedParentSync']);
        add_filter('woocommerce_pre_delete_product',
            [self::class, 'queueGroupedParentSyncOnDelete'],
            10, 2);
        add_action('wp_trash_post',
            [self::class, 'queueParentSyncOnChildEvent'],
            10, 2);
        add_action('before_delete_post',
            [self::class, 'queueParentSyncOnChildEvent'],
            10, 2);
        add_action('untrashed_post',
            [self::class, 'queueParentSyncOnUntrash'],
            10, 2);
        add_action('transition_post_status',
            [self::class,
                'queueParentSyncOnStatusTransition'],
            10, 3);
    }

    public static function queueGroupedParentSync(
        mixed $object
    ): void {
        if (!is_object($object)
            || !method_exists($object, 'get_parent_id')) {
            return;
        }
        $parentId = (int) $object->get_parent_id();
        if ($parentId <= 0
            || 'grouped' !== self::productType($parentId)) {
            return;
        }
        self::queueShutdownSync($parentId);
    }

    /**
     * Queue the unified sync at shutdown priority 11 —
     * strictly after Woo's deferred raw parent sync
     * (shutdown 10, registered at Woo init) and before
     * the exact-restore flush (999). One registration
     * per parent per request however many saves/events
     * queue it. The closure RE-BINDS before applying
     * (r19 architect §2 / QA §4 queue-consume leak):
     * a later same-request parent save can consume the
     * pending entry in its record hook (routine/priced
     * form or REST save, generic/products batch item,
     * type-clear conversion) or stale-clear it (refused
     * priced save bind-false), and Woo's deferred raw
     * sync at shutdown 10 would then re-poison exact
     * rows with the priority-11 closure a no-op. The
     * registration itself is the obligation, not the
     * consumable entry; applySyncHeal still re-proves
     * the final persisted type, so a parent converted
     * to simple or deleted in the same request drops
     * with rows untouched and nothing resurrects.
     * Quick/bulk bindSyncQueue registers through here
     * too (r19): its closure sat at the default
     * priority 10, after Woo's only by registration
     * order, with the same consume leak.
     */
    public static function queueShutdownSync(int $id): void
    {
        if ($id <= 0) {
            return;
        }
        self::bindSyncHeal($id, true);
        if (isset(self::$pendingParentSyncShutdown[$id])
            || !function_exists('add_action')) {
            return;
        }
        self::$pendingParentSyncShutdown[$id] = true;
        add_action('shutdown',
            static function () use ($id): void {
                unset(self::$pendingParentSyncShutdown[$id]);
                self::applyShutdownSync($id);
            }, 11);
    }

    /**
     * Conversion save to grouped/variable (r19 architect
     * §2 variant): a variation save earlier in the same
     * request under the then-variable parent queued no
     * shutdown resync (Woo's deferred variable sync is
     * validated parity), but if the parent then converts
     * to grouped in the same request (generic batch),
     * Woo's deferred sync at shutdown 10 runs the raw
     * grouped sync over _children and re-poisons the
     * rows the conversion record just proved exact.
     * Register the shutdown-11 resync on conversion
     * saves only — same-type saves pay no extra scan,
     * and the final-type re-proof drops a conversion
     * Woo fell back from. Persisted type is read only
     * when a grouped/variable type was posted.
     */
    public static function queueShutdownSyncOnConversion(
        int $id, mixed $postedType
    ): void {
        $posted = self::normalizeType($postedType);
        if ($id > 0 && in_array($posted,
                ['variable', 'grouped'], true)
            && self::productType($id) !== $posted) {
            self::queueShutdownSync($id);
        }
    }

    /**
     * Shutdown-11 apply: a queued type-clear purge
     * resyncs the exact rows itself (and consumes the
     * sync entry by design, one child scan), so only
     * re-bind when no purge was pending — the re-bind
     * is what survives an in-request record apply or
     * stale-clear consuming the entry (see above).
     */
    private static function applyShutdownSync(int $id): void
    {
        $hadClear = in_array($id,
            self::pendingTypeClearIds(), true);
        self::applyTypeClear($id);
        if (!$hadClear) {
            self::bindSyncHeal($id, true);
        }
        self::applySyncHeal($id);
    }

    /**
     * Grouped child trash/delete (r19 wp-woo §2.1): a
     * grouped child is a simple product with parent_id
     * 0, so neither Woo's deferred parent sync nor the
     * variation queue above ever fires for it, and REST
     * product delete bypasses the WC object entirely
     * (wp_trash_post / wp_delete_post in the pinned
     * posts controller) — trashing the published 900k
     * child left the parent rows/lookup/REST price at
     * 900000 while only the 950k child showed, seller+
     * admin, zero audit, indefinitely. Hook the post
     * events every surface funnels through
     * (wp_trash_post, before_delete_post; untrashed_post
     * below), reverse-lookup the grouped parents whose
     * persisted _children lists the child, and queue
     * the same shutdown-11 sync. Seller+admin and
     * system actors (cron empty-trash) alike: filter/
     * REST truth, zero audit. Non-product posts
     * fast-reject on the post type before any query.
     * A trashed parent is not queued (its rows stand
     * unpublished; restore re-queues, below), and the
     * parent itself trashing queues only a grandparent
     * listing it — never its own sync.
     *
     * @param mixed $postId @param mixed $post post object
     *        (before_delete_post) or previous status
     *        (wp_trash_post)
     */
    public static function queueParentSyncOnChildEvent(
        mixed $postId, mixed $post = null
    ): void {
        $childId = (int) $postId;
        if ($childId <= 0
            || !self::isProductPost($childId, $post)) {
            return;
        }
        foreach (self::parentsListingChild($childId)
                 as $parentId) {
            self::queueShutdownSync($parentId);
        }
    }

    /**
     * Restore (untrashed_post): the child-event reverse
     * lookup, plus the restored product's OWN sync when
     * it is a grouped/variable parent — children may
     * have been trashed/deleted while the parent sat
     * in trash (child events skip trashed parents), so
     * the restored parent re-proves its rows exact at
     * shutdown 11 instead of standing stale. A restored
     * simple child queues only its grouped parents.
     *
     * @param mixed $postId @param mixed $post previous
     *        status (untrashed_post)
     */
    public static function queueParentSyncOnUntrash(
        mixed $postId, mixed $post = null
    ): void {
        self::queueParentSyncOnChildEvent($postId, $post);
        $id = (int) $postId;
        if ($id > 0 && self::isProductPost($id, $post)
            && in_array(self::productType($id),
                ['variable', 'grouped'], true)) {
            self::queueShutdownSync($id);
        }
    }

    /**
     * Publish-ness transition without a trash/untrash
     * event (r19 E live): REST restore is a status PUT
     * trash -> publish, and publish -> draft/private
     * unpublishes a grouped child the same way — no
     * wp_trash_post/untrashed_post fires, so the parent
     * stood stale. Queue the same reverse-lookup sync
     * (plus own sync for a restored grouped/variable
     * parent). Trash entry is excluded (wp_trash_post
     * already queues it); creation transitions
     * (new/auto-draft/inherit) never queue.
     *
     * @param mixed $newStatus @param mixed $oldStatus
     * @param mixed $post post object
     */
    public static function queueParentSyncOnStatusTransition(
        mixed $newStatus, mixed $oldStatus, mixed $post = null
    ): void {
        $new = (string) $newStatus;
        $old = (string) $oldStatus;
        if (('publish' === $new) === ('publish' === $old)
            || 'trash' === $new
            || in_array($old,
                ['new', 'auto-draft', 'inherit'], true)
            || !is_object($post) || !isset($post->ID)) {
            return;
        }
        self::queueParentSyncOnUntrash(
            (int) $post->ID, $post);
    }

    /** Product/variation post check for child events. */
    private static function isProductPost(
        int $id, mixed $post
    ): bool {
        if (!is_object($post)
            || !isset($post->post_type)) {
            $post = function_exists('get_post')
                ? get_post($id) : null;
        }
        return is_object($post) && in_array(
            (string) ($post->post_type ?? ''),
            ['product', 'product_variation'], true);
    }

    /**
     * Grouped/variable parents whose persisted
     * _children lists $childId, bounded: one query
     * over the meta_key-indexed _children rows joined
     * to non-trashed product posts, LIMIT 250
     * candidate rows; every candidate is then
     * verified in PHP (canonicalChildren really
     * contains the child — index-position, nested-
     * array and longer-id LIKE false positives drop
     * — final type grouped/variable, not the child
     * itself, not trashed), so a crafted _children
     * on a simple product queues nothing. Variable
     * parents persist no _children (children derive
     * from post_parent; variation object delete
     * defers Woo's validated sync), so in practice
     * this finds grouped parents; a stale _children
     * left by a grouped→variable conversion still
     * resyncs exact.
     *
     * Patterns cover every spelling Woo absints to
     * the child at read (r20 wp-woo §2), not only
     * the canonical int/string pair: negative int,
     * float integral/fractional (d:{id}; / d:{id}.…),
     * numeric strings ending or starting with the
     * id (leading-zero, padded, signed, "4301.0"),
     * and a scalar meta_value starting or ending
     * with the id (scalar 4301 / "04301" / " 4301"
     * persisted verbatim via meta_data). This is
     * defence for rows planted before normalization
     * or through a raw surface with no unified sync;
     * the sync itself rewrites the row canonical
     * (normalizePersistedChildren), so later events
     * match the first pattern. Verification is the
     * truth, patterns only nominate candidates.
     *
     * @return int[]
     */
    private static function parentsListingChild(
        int $childId
    ): array {
        global $wpdb;
        if (!is_object($wpdb)
            || !method_exists($wpdb, 'get_col')
            || !method_exists($wpdb, 'prepare')
            || empty($wpdb->postmeta)
            || empty($wpdb->posts)) {
            return [];
        }
        $esc = static fn (string $inner): string =>
            method_exists($wpdb, 'esc_like')
                ? $wpdb->esc_like($inner) : $inner;
        $id = (string) $childId;
        // Only the % wildcards below are LIKE syntax;
        // every literal run is esc_like-escaped.
        $patterns = [
            '%' . $esc('i:' . $id . ';') . '%',
            '%' . $esc('i:-' . $id . ';') . '%',
            '%' . $esc(':"') . '%' . $id
                . $esc('";') . '%',
            '%' . $esc(':"' . $id) . '%'
                . $esc('";') . '%',
            '%' . $esc('d:' . $id . ';') . '%',
            '%' . $esc('d:' . $id . '.') . '%',
            '%' . $esc('d:-' . $id . ';') . '%',
            '%' . $esc('d:-' . $id . '.') . '%',
            $id . '%',
            '%' . $id,
        ];
        $likes = implode(' OR ', array_fill(
            0, count($patterns),
            'pm.meta_value LIKE %s'));
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT pm.post_id FROM {$wpdb->postmeta} pm"
            . " INNER JOIN {$wpdb->posts} p"
            . " ON p.ID = pm.post_id"
            . " WHERE pm.meta_key = '_children'"
            . " AND p.post_type = 'product'"
            . " AND p.post_status <> 'trash'"
            . " AND ({$likes}) LIMIT 250",
            ...$patterns));
        $parents = [];
        foreach ((array) $ids as $parentId) {
            $parentId = (int) $parentId;
            if ($parentId <= 0 || $parentId === $childId
                || isset($parents[$parentId])) {
                continue;
            }
            $children = self::groupedChildIds($parentId);
            $listed = null !== $children && in_array(
                $childId, $children, true);
            if (!$listed
                || !in_array(self::productType($parentId),
                    ['variable', 'grouped'], true)) {
                continue;
            }
            $parent = function_exists('get_post')
                ? get_post($parentId) : null;
            if (is_object($parent)
                && 'trash' === (string) (
                    $parent->post_status ?? '')) {
                continue;
            }
            $parents[$parentId] = $parentId;
        }
        return array_values($parents);
    }

    /**
     * Variation delete/trash under a grouped parent:
     * woocommerce_pre_delete_product fires before Woo's
     * object delete defers the same raw parent sync at
     * shutdown; queue the identical priority-11 resync
     * and return the check value untouched (null =
     * deletion proceeds; a non-null check from an
     * earlier filter means no delete and no deferred
     * sync, so nothing queues). Covers REST single/
     * batch/analytics variation delete and the form
     * remove-variations ajax, which all delete through
     * the Woo object.
     */
    public static function queueGroupedParentSyncOnDelete(
        mixed $check, mixed $object = null
    ): mixed {
        if (null === $check) {
            self::queueGroupedParentSync($object);
        }
        return $check;
    }

    /**
     * Resync a grouped/variable parent after a save on
     * any named surface: write the exact validated child
     * rows (applySyncedPrice) and sync the lookup, zero
     * audit — empty rows heal, stale rows resync, exact
     * rows stand with no write. The entry is consumed on
     * every attempt. Drops when the final type is not
     * really grouped/variable (a padded REST spelling
     * Woo fell back from, a rejected conversion). Rows
     * Woo wrote during the save are re-proved, not
     * trusted: a children-list change in the same save
     * makes Woo's raw grouped sync write a draft child's
     * row into the parent, which resyncs/purges to the
     * validated set here exactly as on the type-clear
     * queue. Empty validated rows with empty stored rows
     * stay empty (no price is invented, lookup
     * untouched); empty validated rows purge stored
     * poison/stale rows to empty + lookup null.
     */
    public static function applySyncHeal(int $id): void
    {
        if (!isset(self::$pendingSyncHeal[$id])) {
            return;
        }
        unset(self::$pendingSyncHeal[$id]);
        $type = self::productType($id);
        if (!in_array($type, ['variable', 'grouped'], true)
            || !function_exists('get_post_meta')) {
            return;
        }
        if (self::applySyncedPrice($id, $type)) {
            self::afterPriceRowsChanged($id);
        }
    }

    /** Lookup + transients follow a guard row write. */
    private static function afterPriceRowsChanged(
        int $id
    ): void {
        // E live r14: Woo's save already wrote the lookup
        // from the pre-write rows, and no pinned-Woo
        // listener updates it on the action below — write
        // the lookup from the final rows directly.
        self::syncLookup($id);
        if (function_exists('do_action')) {
            do_action('woocommerce_updated_product_price', $id);
        }
        if (function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($id);
        }
    }

    /**
     * Purge retained price meta after a queued type-clear.
     * The entry is consumed on every attempt, applied or
     * not, so it never leaks to a later save. The type
     * gate drops the whole purge when the product is not
     * really variable/grouped now (a failed type-clear
     * save, or an over-judged REST spelling such as
     * "variable." / " variable" that Woo fell back from,
     * leaves the type simple: audit-only, storage stands,
     * deep-cut backstop untouched). Inside that gate the
     * purge is PER KEY against the queued snapshot (r12
     * architect) for regular/sale/dates: a key changed by
     * this save stands, retained keys purge.
     *
     * The _price rows are judged against the exact rows
     * Woo's child sync would write from VALIDATED children
     * (r14 security/architect/seo-perf; see
     * syncedPriceRows): exact rows stand; any other stored
     * rows RESYNC to the exact validated rows whenever
     * those are non-empty — stale (one child, every child
     * or the only child repriced since sync), duplicated
     * or poisoned alike, on a routine save and on a
     * conversion (r15 wp-woo §3 / security §3.1 /
     * merchant §4: the r14 has-current gate purged
     * all-stale rows wholesale and never healed; resync
     * replaces poison with the exact truthful rows, so
     * poison still never stands). Rows purge only when
     * the validated rows are empty (no priced validated
     * child). Empty stored rows heal the same way (r16
     * merchant §4): non-empty validated rows are written
     * exact — they are read from published children, not
     * invented — and empty validated rows stay empty.
     */
    public static function applyTypeClear(int $id): void
    {
        if (!isset(self::$pendingTypeClear[$id])) {
            return;
        }
        $snapshot = self::$pendingTypeClear[$id];
        unset(self::$pendingTypeClear[$id]);
        // r17 seo-perf: this apply runs the same validated
        // child scan + applySyncedPrice the unified sync
        // queue would, in the same record moment — consume
        // the sync entry so a combined type-clear+sync
        // save never scans the children twice. When the
        // type gate below drops the purge (final type
        // simple), the sync apply would drop on its own
        // final-type re-proof with the same final state.
        unset(self::$pendingSyncHeal[$id]);
        $type = self::productType($id);
        if (null !== $type
            && !in_array($type, ['variable', 'grouped'], true)) {
            return;
        }
        $current = self::priceMeta($id);
        $changed = false;
        if (function_exists('delete_post_meta')) {
            foreach (self::TYPE_CLEAR_META as $key) {
                if ('_price' === $key) {
                    $changed = self::applySyncedPrice(
                        $id, $type) || $changed;
                    continue;
                }
                if ($current[$key] === ($snapshot[$key] ?? '')) {
                    delete_post_meta($id, $key);
                    $changed = true;
                }
            }
        }
        if ($changed) {
            self::afterPriceRowsChanged($id);
        }
    }

    /**
     * Restore price meta to a pre-save snapshot (null =
     * delete), then sync the lookup. r15 wp-woo §2: the
     * active _price and sale dates are the exact pre-save
     * meta (WooPriceRepository::priceSnapshot), never the
     * sale price blindly — the r14 revert wrote _price =
     * sale unconditionally, so a padded deep cut against
     * a future/expired scheduled sale activated that sale
     * purchasable outside its window under a rejection
     * audit (lookup onsale=1, cron would not repair a
     * future window). Snapshots without exact meta (the
     * created-product null snapshot) fall back to Woo
     * is_on_sale('edit') parity (pinned
     * abstract-wc-product: sale active only when
     * '' !== sale, regular > sale and
     * from <= now <= to; Woo's save writes _price = sale
     * on sale, regular otherwise). In-window sale stands
     * as active; no sale reverts to regular.
     *
     * @param array<string,mixed> $snapshot
     */
    public static function revertPriceMeta(
        int $productId, array $snapshot
    ): void {
        if (!function_exists('update_post_meta')) {
            return;
        }
        $regular = $snapshot['regular_price'] ?? null;
        $sale = $snapshot['sale_price'] ?? null;
        $from = $snapshot['sale_date_from'] ?? null;
        $to = $snapshot['sale_date_to'] ?? null;
        $now = time();
        $onSale = null !== $sale && null !== $regular
            && $sale < $regular
            && (null === $from || $from <= $now)
            && (null === $to || $to >= $now);
        $active = $onSale ? $sale : $regular;
        $values = [
            '_regular_price' => null === $regular
                ? null : (string) (int) $regular,
            '_sale_price' => null === $sale
                ? null : (string) (int) $sale,
            '_sale_price_dates_from' => array_key_exists(
                '_sale_from_meta', $snapshot)
                ? $snapshot['_sale_from_meta']
                : (null === $from
                    ? null : (string) (int) $from),
            '_sale_price_dates_to' => array_key_exists(
                '_sale_to_meta', $snapshot)
                ? $snapshot['_sale_to_meta']
                : (null === $to
                    ? null : (string) (int) $to),
            '_price' => array_key_exists(
                '_price_meta', $snapshot)
                ? $snapshot['_price_meta']
                : (null === $active
                    ? null : (string) (int) $active),
        ];
        foreach ($values as $meta => $value) {
            if (null === $value || '' === $value) {
                if (function_exists('delete_post_meta')) {
                    delete_post_meta($productId, $meta);
                }
            } else {
                update_post_meta(
                    $productId, $meta, (string) $value);
            }
        }
        if (function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($productId);
        }
        // Lookup follows reverted meta, not refused price.
        self::syncLookup($productId);
    }

    /**
     * Post-save final-meta review for a seller REST save
     * with a pre-save snapshot (PricingHooks::
     * recordProductRest seam, extracted here under the
     * ADR-027 growth cap like revertPriceMeta in r15).
     * Triggers on a price diff OR a sale-date diff (r16
     * security §3.1): a padded/over-judged REST type
     * (" variable", "variable.", " grouped") is judged
     * pre-insert as a type-clear with null bounds, but
     * Woo does not convert those spellings — the product
     * stays simple and Woo writes the posted sale dates,
     * activating a future sale early, resurrecting an
     * expired one or clearing the window purchasable at
     * the sale price, while the old backstop re-judged
     * only when a price key moved, so dates-only (or an
     * allowed-band price + dates) stood under a
     * type-clear audit. The window expansion is now
     * re-judged with PricingHooks::saleDateDecision(
     * final regular, final sale, snapshot bounds, final
     * bounds, confirmed) — the same bands as the
     * pre-insert no-type path, so a confirm-band move
     * with second confirm + reason stands and a shrink/
     * delay passes. A true conversion clears final
     * prices to null, which saleDateDecision passes.
     * Either decision rejecting/confirming reverts exact
     * to the snapshot (revertPriceMeta: regular, sale,
     * both date strings, active _price, lookup) with ONE
     * rest_post_save rejection carrying both reason sets.
     * The history baseline is read (and seeded) only on
     * a price diff, exactly as before.
     *
     * @param array<string,mixed> $snapshot
     * @param array<string,mixed> $final
     * @param mixed $history PriceHistory|null
     */
    public static function reviewPostSaveRest(
        int $id, array $snapshot, array $final,
        mixed $history, bool $confirmed, int $actorId
    ): void {
        $priceChanged =
            ($final['regular_price'] ?? null)
                !== ($snapshot['regular_price'] ?? null)
            || ($final['sale_price'] ?? null)
                !== ($snapshot['sale_price'] ?? null);
        $dateChanged =
            ($final['sale_date_from'] ?? null)
                !== ($snapshot['sale_date_from'] ?? null)
            || ($final['sale_date_to'] ?? null)
                !== ($snapshot['sale_date_to'] ?? null);
        if (!$priceChanged && !$dateChanged) {
            return;
        }
        $decision = ['decision' => 'allow', 'reasons' => []];
        if ($priceChanged) {
            $baseline = is_object($history)
                && method_exists($history, 'baseline')
                ? $history->baseline($id,
                    $snapshot['regular_price'] ?? null,
                    $snapshot['sale_price'] ?? null, $actorId)
                : ['regular' => $snapshot['regular_price'] ?? null,
                    'sale' => $snapshot['sale_price'] ?? null];
            $decision = CouponCapGuard::singlePriceDecision(
                $snapshot['regular_price'] ?? null,
                $final['regular_price'] ?? null,
                $snapshot['sale_price'] ?? null,
                $final['sale_price'] ?? null,
                $baseline['regular'], $baseline['sale'],
                false, $confirmed);
        }
        $dateDecision = $dateChanged
            ? PricingHooks::saleDateDecision(
                $final['regular_price'] ?? null,
                $final['sale_price'] ?? null,
                $snapshot['sale_date_from'] ?? null,
                $snapshot['sale_date_to'] ?? null,
                $final['sale_date_from'] ?? null,
                $final['sale_date_to'] ?? null,
                false, $confirmed)
            : ['decision' => 'allow', 'reasons' => [],
                'gap_percent' => null];
        if ('allow' === $decision['decision']
            && 'allow' === $dateDecision['decision']) {
            return;
        }
        self::revertPriceMeta($id, $snapshot);
        AuditLog::recordRejection('price_single_rejected',
            $actorId, [
                'product_id' => $id,
                'surface' => 'rest_post_save',
                'reasons' => array_values(array_unique(
                    array_merge($decision['reasons'],
                        $dateDecision['reasons']))),
                'old_regular' =>
                    $snapshot['regular_price'] ?? null,
                'new_regular' =>
                    $final['regular_price'] ?? null,
                'old_sale' => $snapshot['sale_price'] ?? null,
                'new_sale' => $final['sale_price'] ?? null,
                'old_sale_date_from' =>
                    $snapshot['sale_date_from'] ?? null,
                'new_sale_date_from' =>
                    $final['sale_date_from'] ?? null,
                'old_sale_date_to' =>
                    $snapshot['sale_date_to'] ?? null,
                'new_sale_date_to' =>
                    $final['sale_date_to'] ?? null,
                'gap_percent' => $dateDecision['gap_percent'],
            ], 'product', $id);
    }

    /**
     * Rewrite wc_product_meta_lookup from the final stored
     * price meta after every guard write that changes it
     * post-save (type-clear purge/resync, deep-cut
     * revert), because Woo's own lookup write already ran
     * on the stale rows (r14 E live seam).
     *
     * r15 architect: delegate to Woo's own public seam,
     * the product data store's
     * refresh_product_lookup_table() (pinned Woo 11.3.2,
     * since 10.8), instead of hand-rolling its writer —
     * the copy diverged on a zero sale price (sale '0'
     * beside row '0' wrote onsale=1; Woo's
     * `$sale_price && $price === $sale_price` with
     * wc_format_decimal('0') === '0' falsy writes 0) and
     * was update-only where Woo $wpdb->replace creates a
     * missing lookup row and refreshes every column. The
     * lookup cache is deleted first: Woo's
     * update_lookup_table skips the replace when the
     * cached data equals the recomputed data, which
     * would leave a missing/divergent DB row unrepaired
     * behind a truthful cache.
     *
     * Two shapes stay hand-written, with Woo-parity
     * onsale (wc_format_decimal compare, falsy sale —
     * zero sale is never onsale) and update-or-insert so
     * a missing row is created: empty _price rows, where
     * Woo's get_data_for_lookup_table yields
     * min/max = false (reset/end of no rows) instead of
     * the null/null the r14 live probe proved correct
     * for price filter/sort; and no callable Woo data
     * store (unit/no-Woo fallback).
     */
    public static function syncLookup(int $id): void
    {
        if (!function_exists('get_post_meta')) {
            return;
        }
        $rows = self::priceRows($id);
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(
                'lookup_table', 'object_' . $id);
        }
        if ([] !== $rows
            && self::refreshLookupViaWoo($id)) {
            return;
        }
        global $wpdb;
        if (!is_object($wpdb)
            || !isset($wpdb->wc_product_meta_lookup)
            || !method_exists($wpdb, 'update')) {
            return;
        }
        $sale = get_post_meta($id, '_sale_price', true);
        $sale = is_array($sale) ? ($sale[0] ?? '') : $sale;
        $format = static fn (mixed $value): string =>
            function_exists('wc_format_decimal')
                ? (string) wc_format_decimal($value)
                : (string) $value;
        $saleFormatted = $format($sale);
        $data = [
            'min_price' => [] === $rows ? null : $rows[0],
            'max_price' => [] === $rows
                ? null : $rows[count($rows) - 1],
            'onsale' => $saleFormatted
                && [] !== $rows
                && $format($rows[0]) === $saleFormatted
                ? 1 : 0,
        ];
        $updated = $wpdb->update(
            $wpdb->wc_product_meta_lookup, $data,
            ['product_id' => $id]);
        if (0 === $updated
            && method_exists($wpdb, 'get_var')
            && method_exists($wpdb, 'prepare')
            && method_exists($wpdb, 'insert')) {
            // Missing lookup row: create it (Woo replace
            // parity) instead of leaving filter/sort blind.
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT product_id FROM "
                . "{$wpdb->wc_product_meta_lookup} "
                . "WHERE product_id = %d", $id));
            if (null === $exists) {
                $wpdb->insert(
                    $wpdb->wc_product_meta_lookup,
                    ['product_id' => $id] + $data);
            }
        }
    }

    /**
     * Delegate the lookup rewrite to Woo's product data
     * store when callable (the has_callable guard Woo
     * itself uses in wc-product-functions). False when
     * Woo/data store is unavailable or throws, so the
     * caller falls back to the parity hand-write.
     */
    private static function refreshLookupViaWoo(
        int $id
    ): bool {
        if (!class_exists('WC_Data_Store')) {
            return false;
        }
        try {
            $store = \WC_Data_Store::load('product');
            if (!is_object($store)
                || !method_exists($store, 'has_callable')
                || !$store->has_callable(
                    'refresh_product_lookup_table')) {
                return false;
            }
            $store->refresh_product_lookup_table($id);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Stand / resync / purge / heal the parent _price
     * rows against the exact validated synced rows:
     * exact rows stand; non-empty validated rows always
     * resync exact (all-stale, single-child repriced and
     * poison alike — r15, has-current gate dropped);
     * empty validated rows purge stored rows and leave
     * empty stored rows empty (no invented price). Empty
     * stored rows beside non-empty validated rows heal
     * (r16 merchant §4: draft child purged the parent,
     * child published, routine save must restore the
     * exact filter/REST rows; the child scan is the
     * chunk-primed validated read, queued only on a
     * grouped/variable save — see syncNeeded). A
     * non-canonical persisted _children is rewritten
     * canonical first (normalizePersistedChildren).
     * Returns true when the price rows changed.
     */
    private static function applySyncedPrice(
        int $id, ?string $type
    ): bool {
        if (!function_exists('get_post_meta')
            || !function_exists('delete_post_meta')) {
            return false;
        }
        $rows = self::priceRows($id);
        $product = function_exists('wc_get_product')
            ? wc_get_product($id) : null;
        $expected = self::syncedPriceRows(
            $product, $type,
            self::normalizePersistedChildren($id, $type));
        if ($rows === $expected) {
            return false;
        }
        delete_post_meta($id, '_price');
        if ([] !== $expected
            && function_exists('add_post_meta')) {
            foreach ($expected as $row) {
                add_post_meta($id, '_price', $row, false);
            }
        }
        return true;
    }

    /**
     * Child ids exactly as Woo displays them:
     * set_children() is array_filter(
     * wp_parse_id_list((array) $children)) — scalar
     * values absint-ed (float/leading-zero/padded/
     * signed numeric spellings all land on the id),
     * non-scalars (nested arrays/objects) and zeros
     * dropped, duplicates removed keeping the first
     * occurrence, order and keys preserved. A scalar
     * _children is a one-child list, never a
     * comma/space list ((array) cast runs first).
     * Membership is never judged here: draft, dead,
     * variation and self ids stand as listed; only
     * the spelling canonicalizes (r20 wp-woo §2).
     *
     * @return int[]
     */
    private static function canonicalChildren(
        mixed $raw
    ): array {
        $out = [];
        $seen = [];
        foreach ((array) $raw as $key => $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $childId = function_exists('absint')
                ? (int) absint($value)
                : abs((int) $value);
            if (0 === $childId || isset($seen[$childId])) {
                continue;
            }
            $seen[$childId] = true;
            $out[$key] = $childId;
        }
        return $out;
    }

    /**
     * Grouped child ids as persisted in _children
     * meta (post-save truth; a cached product object
     * can still carry the pre-save children prop),
     * canonicalized to the displayed ids, or null
     * to fall back to the product object when no
     * meta row exists. An existing empty/non-list
     * row is an empty list, not a fallback.
     *
     * @return int[]|null
     */
    private static function groupedChildIds(int $id): ?array
    {
        if (!function_exists('get_post_meta')) {
            return null;
        }
        if (!function_exists('metadata_exists')) {
            $children = get_post_meta($id, '_children', true);
            return is_array($children)
                ? self::canonicalChildren($children) : null;
        }
        if (!metadata_exists('post', $id, '_children')) {
            return null;
        }
        return self::canonicalChildren(
            get_post_meta($id, '_children', true));
    }

    /**
     * Rewrite a non-canonical persisted _children
     * to the canonical int array of the displayed
     * children whenever the unified sync applies
     * (r20 wp-woo §2): meta_data[_children] is not
     * an internal/sensitive key, so a scalar, float
     * or padded-numeric spelling planted by seller
     * or admin on create/update persisted verbatim,
     * displayed and synced exact, yet missed the
     * reverse lookup on a later child trash/restore/
     * delete/status — parent stale, zero audit.
     * Normalizing at the seam that already proves
     * the rows closes every spelling at plant time,
     * zero audit (truth, not a price decision);
     * canonical rows are not rewritten, a missing
     * row is never created, and a simple/unknown
     * type is never touched (crafted _children on
     * a simple product stays inert). Returns the
     * canonical ids for the row proof, or null for
     * the product-object fallback. The rewrite
     * alone is not a price-row change: exact rows
     * and lookup stand without a lookup rewrite.
     *
     * @return int[]|null
     */
    private static function normalizePersistedChildren(
        int $id, ?string $type
    ): ?array {
        if (!function_exists('get_post_meta')
            || !function_exists('metadata_exists')
            || !metadata_exists('post', $id, '_children')) {
            return self::groupedChildIds($id);
        }
        $raw = get_post_meta($id, '_children', true);
        $canonical = self::canonicalChildren($raw);
        if ($raw !== $canonical
            && in_array($type,
                ['variable', 'grouped'], true)
            && function_exists('update_post_meta')) {
            update_post_meta($id, '_children', $canonical);
        }
        return $canonical;
    }

    /** @return string[] non-empty stored _price rows */
    private static function priceRows(int $id): array
    {
        $rows = get_post_meta($id, '_price', false);
        $rows = is_array($rows) ? $rows : [$rows];
        $out = [];
        foreach ($rows as $row) {
            if (is_scalar($row) && '' !== (string) $row) {
                $out[] = (string) $row;
            }
        }
        return $out;
    }

    /**
     * Clear price/date props on the REST product object for
     * an allowed type-clear (r13 wp-woo §2.2): prepare has
     * already written any posted regular/sale price and
     * sale dates onto the object, so an allowed-band price
     * (or changed dates) beside type=variable/grouped was
     * kept by the per-key purge while the audit recorded a
     * clear to null — storage/audit divergence, and the
     * retained window resurfaced on a later reprice. The
     * judged clear is what storage must match, exactly as
     * the form guard blanks the posted fields. Only a
     * spelling Woo REST itself converts clears props:
     * Woo resolves the type through the product factory
     * classname lookup with NO trimming, so the converting
     * set is exactly the case-variants of the bare word
     * (r14 wp-woo §2). A padded spelling (" variable",
     * "grouped ", tab/newline variants) or an over-judged
     * one ("variable.") falls back to the stored simple
     * type in Woo and stays audit-only here with the purge
     * dropped by the type proof, as locked in r12 —
     * clearing props there would wipe prices on a product
     * that stays simple. The post-save deep-cut backstop
     * in recordProductRest is untouched and still
     * re-judges whatever final meta a save writes.
     */
    public static function clearTypeClearProps(
        mixed $product, mixed $postedType
    ): void {
        if (!is_object($product) || !is_scalar($postedType)
            || is_bool($postedType)
            || !in_array(strtolower((string) $postedType),
                ['variable', 'grouped'], true)) {
            return;
        }
        foreach (['set_regular_price', 'set_sale_price',
                  'set_price'] as $setter) {
            // E live r13: clearing the price prop of a
            // priced-children parent deletes its synced
            // _price rows on save; a price that is a real
            // validated synced row stands (applyTypeClear
            // re-proves the stored rows post-save). An
            // empty price prop exits before any child
            // scan (r14 seo-perf).
            if ('set_price' === $setter
                && method_exists($product, 'get_price')) {
                $price = (string) $product->get_price();
                if ('' !== $price && isset(array_flip(
                    self::syncedPriceRows($product))[$price])) {
                    continue;
                }
            }
            if (method_exists($product, $setter)) {
                $product->$setter('');
            }
        }
        foreach (['set_date_on_sale_from',
                  'set_date_on_sale_to'] as $setter) {
            if (method_exists($product, $setter)) {
                $product->$setter(null);
            }
        }
    }

    /**
     * Exact parent _price rows Woo's child sync writes
     * from VALIDATED children, mirroring the pinned Woo
     * 11.3.2 data stores (r14 security §3.1, architect,
     * seo-perf):
     *
     * - Variable: sync_price() reads DISTINCT _price
     *   meta values of get_visible_children() only
     *   (published variations, minus out-of-stock when
     *   hide-OOS is on), sorted numeric, empty skipped
     *   ("0" kept). Each visible id is re-validated as a
     *   published product_variation of THIS parent, so a
     *   private/hidden, fake or wrong-parent variation
     *   injected through the children filter cannot
     *   legitimise a retained row.
     * - Grouped: update_prices_from_children() writes
     *   exactly [min, max] of the child prices (a single
     *   priced child writes the price twice; "" and "0"
     *   are array_filter-ed out). Woo reads the raw
     *   _children ids with no status check, which let a
     *   fake, self, variation, non-product or draft/
     *   private cheap child legitimise a cheap parent
     *   row under a clear audit while the storefront
     *   grouped display itself only shows viewable
     *   (published) children. The validated set is
     *   therefore published `product` posts with no
     *   parent of their own, excluding the parent
     *   itself; draft/private/trash/pending children
     *   are excluded even though Woo's sync includes
     *   them, because the row they would produce is a
     *   display/filter price for a child nobody can
     *   view or buy. Legit published children keep
     *   their exact [min, max] rows.
     *
     * Child post caches are primed in chunks of 250
     * (never slicing the child set: correctness needs
     * every child), meta only for validated children
     * (r17 seo-perf), so the per-child reads below are
     * cache hits, not N cold queries (r14 seo-perf).
     *
     * @param int[]|null $groupedIds persisted _children
     * @return string[]
     */
    private static function syncedPriceRows(
        mixed $product,
        ?string $typeOverride = null,
        ?array $groupedIds = null
    ): array {
        if (!is_object($product)
            || !function_exists('get_post_meta')
            || !function_exists('get_post')) {
            return [];
        }
        $type = $typeOverride ?? (method_exists(
            $product, 'get_type')
            ? self::normalizeType($product->get_type())
            : '');
        $parentId = method_exists($product, 'get_id')
            ? (int) $product->get_id() : 0;
        if ('variable' === $type) {
            if (!method_exists(
                $product, 'get_visible_children')) {
                return [];
            }
            $childIds = (array) $product
                ->get_visible_children();
        } elseif ('grouped' === $type) {
            $childIds = $groupedIds ?? (method_exists(
                $product, 'get_children')
                ? (array) $product->get_children('edit')
                : []);
        } else {
            return [];
        }
        $ids = [];
        foreach ($childIds as $childId) {
            $childId = (int) $childId;
            if ($childId > 0 && $childId !== $parentId) {
                $ids[$childId] = $childId;
            }
        }
        if ([] === $ids) {
            return [];
        }
        // Prime post caches chunked (250), filter to
        // validated children first, and prime meta only
        // for those (r17 seo-perf): a legitimately-empty
        // parent (draft/private children only) pays no
        // meta prime at all, and a mixed parent primes
        // meta for published valid children only. The
        // validation itself is unchanged.
        foreach (array_chunk(array_values($ids), 250)
                 as $chunk) {
            if (function_exists('_prime_post_caches')) {
                _prime_post_caches($chunk, false, false);
            }
        }
        $valid = [];
        foreach ($ids as $childId) {
            $post = get_post($childId);
            if (!is_object($post)
                || 'publish' !== (string) ($post->post_status
                    ?? '')) {
                continue;
            }
            $postParent = (int) ($post->post_parent ?? 0);
            if ('variable' === $type
                ? 'product_variation' === (string) (
                        $post->post_type ?? '')
                    && $postParent === $parentId
                : 'product' === (string) (
                        $post->post_type ?? '')
                    && 0 === $postParent) {
                $valid[] = $childId;
            }
        }
        if ([] === $valid) {
            return [];
        }
        foreach (array_chunk($valid, 250) as $chunk) {
            if (function_exists('update_postmeta_cache')) {
                update_postmeta_cache($chunk);
            }
        }
        $prices = [];
        foreach ($valid as $childId) {
            if ('variable' === $type) {
                foreach (self::priceRows($childId) as $row) {
                    $prices[$row] = $row;
                }
            } else {
                $rows = self::priceRows($childId);
                $price = $rows[0] ?? '';
                if ('' !== $price && '0' !== $price) {
                    $prices[] = $price;
                }
            }
        }
        if ([] === $prices) {
            return [];
        }
        if ('variable' === $type) {
            $rows = array_values($prices);
            sort($rows, SORT_NUMERIC);
            return $rows;
        }
        return [(string) min($prices),
            (string) max($prices)];
    }

    /** @return array<string,string> retained price meta */
    private static function priceMeta(int $id): array
    {
        $meta = [];
        foreach (self::TYPE_CLEAR_META as $key) {
            $value = function_exists('get_post_meta')
                ? get_post_meta($id, $key, true) : '';
            if (is_array($value)) {
                $value = $value[0] ?? '';
            }
            $meta[$key] = (string) $value;
        }
        return $meta;
    }

    /**
     * Product type value as Woo resolves it: sanitize_title
     * parity (the meta-box form save), which also covers
     * the REST batch classname casing. Live WP always has
     * sanitize_title; the fallback mirrors
     * sanitize_title_with_dashes for the unit environment
     * (lowercase, entities/tags stripped, dot to hyphen,
     * punctuation removed, whitespace to hyphen, hyphens
     * collapsed/trimmed), so VARIABLE / " variable" /
     * "variable." judge as the conversion Woo performs
     * while "var iable" / "variable_" do not.
     */
    private static function normalizeType(mixed $type): string
    {
        if (!is_scalar($type) || is_bool($type)) {
            return '';
        }
        $value = (string) $type;
        if (function_exists('sanitize_title')) {
            return (string) sanitize_title($value);
        }
        $value = strip_tags($value);
        if (preg_match('/[^\x00-\x7F]/', $value)
            && function_exists('iconv')) {
            $folded = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE',
                $value);
            if (is_string($folded)) {
                $value = $folded;
            }
        }
        $value = (string) preg_replace('/&.+?;/', '', $value);
        $value = str_replace('.', '-', strtolower($value));
        $value = (string) preg_replace('/[^%a-z0-9 _-]/', '', $value);
        $value = (string) preg_replace('/\s+/', '-', $value);
        $value = (string) preg_replace('|-+|', '-', $value);
        return trim($value, '-');
    }

    /**
     * Persisted product type slug, or null when it cannot
     * be resolved. The product_type term is read first:
     * it is written during the save itself, while a cached
     * product object can still carry the pre-save type.
     */
    private static function productType(int $id): ?string
    {
        if (function_exists('get_the_terms')) {
            $terms = get_the_terms($id, 'product_type');
            if (is_array($terms) && [] !== $terms) {
                $term = reset($terms);
                if (is_object($term) && isset($term->slug)) {
                    return self::normalizeType($term->slug);
                }
            }
        }
        if (function_exists('wc_get_product')) {
            try {
                $product = wc_get_product($id);
            } catch (\Throwable) {
                $product = null;
            }
            if (is_object($product)
                && method_exists($product, 'get_type')) {
                return self::normalizeType($product->get_type());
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
}
