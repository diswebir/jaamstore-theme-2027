<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

use JaamStoreCore\Roles\AuditLog;

/**
 * Post-save price check + revert + lookup seam (GW21
 * split of RestDispatchGuard): the final-meta review
 * of a seller REST save, exact snapshot revert, the
 * wc_product_meta_lookup rewrite after guard row
 * writes, and the REST response-body price refresh.
 * Bodies are verbatim pre-split code. ADR-027
 * growth-capped (scripts/growth-cap-baseline.json).
 */
final class PostSavePriceReview
{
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
        $rows = ParentPriceSync::storedRows($id);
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

    public static function afterPriceRowsChanged(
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
            || !in_array(ProductTypeSlug::normalize(
                    $product->get_type()),
                ['variable', 'grouped'], true)
            || !function_exists('get_post_meta')) {
            return;
        }
        $rows = ParentPriceSync::storedRows((int) $product->get_id());
        $product->set_price($rows[0] ?? '');
    }
}
