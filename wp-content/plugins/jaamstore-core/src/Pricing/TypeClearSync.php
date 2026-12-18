<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Type-clear purge + unified grouped/variable sync
 * heal queue (GW21 split of RestDispatchGuard): type
 * normalization proof, the pending purge/heal queues
 * bound to each save attempt, their post-save apply,
 * the REST create bind and the type-clear prop clear.
 * Queue state lives here alone; RestDispatchGuard
 * keeps delegating facades so existing callers and
 * the pending-id diagnostics read the same state.
 * Bodies are verbatim pre-split code. ADR-027
 * growth-capped (scripts/growth-cap-baseline.json).
 */
final class TypeClearSync
{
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
                ProductTypeSlug::normalize($type),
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
        $posted = ProductTypeSlug::normalize($postedType);
        if ('' !== $posted) {
            return in_array($posted,
                ['variable', 'grouped'], true);
        }
        return in_array(ProductTypeSlug::persisted($id),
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
            ? ProductTypeSlug::normalize($product->get_type()) : '';
        if ($id > 0 && (in_array($type,
                ['variable', 'grouped'], true)
                || ('' === $type
                    && self::syncNeeded($id, null)))) {
            self::bindSyncHeal($id, true);
        }
    }

    /**
     * Resync a grouped/variable parent after a save on
     * any named surface: write the exact validated child
     * rows (ParentPriceSync::apply) and sync the lookup, zero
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
        $type = ProductTypeSlug::persisted($id);
        if (!in_array($type, ['variable', 'grouped'], true)
            || !function_exists('get_post_meta')) {
            return;
        }
        if (ParentPriceSync::apply($id, $type)) {
            PostSavePriceReview::afterPriceRowsChanged($id);
        }
    }

    /** Lookup + transients follow a guard row write. */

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
     * ParentPriceSync::expectedRows): exact rows stand; any other stored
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
        // child scan + ParentPriceSync::apply the unified sync
        // queue would, in the same record moment — consume
        // the sync entry so a combined type-clear+sync
        // save never scans the children twice. When the
        // type gate below drops the purge (final type
        // simple), the sync apply would drop on its own
        // final-type re-proof with the same final state.
        unset(self::$pendingSyncHeal[$id]);
        $type = ProductTypeSlug::persisted($id);
        if (null !== $type
            && !in_array($type, ['variable', 'grouped'], true)) {
            return;
        }
        $current = self::priceMeta($id);
        $changed = false;
        if (function_exists('delete_post_meta')) {
            foreach (self::TYPE_CLEAR_META as $key) {
                if ('_price' === $key) {
                    $changed = ParentPriceSync::apply(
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
            PostSavePriceReview::afterPriceRowsChanged($id);
        }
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
                    ParentPriceSync::expectedRows($product))[$price])) {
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
}
