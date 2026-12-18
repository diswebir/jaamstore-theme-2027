<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\WooRequestParse;

/**
 * woocommerce_bulk_edit_variations guard (fix round 6,
 * security §3.1 — the seller-reachable price bypass).
 *
 * Woo's handler needs only edit_product + the
 * bulk-edit-variations nonce, both on the seller's variable
 * product screen, and writes every variation directly with
 * $variation->save(): set regular/sale price, sale-from-
 * regular (fixed or %), price increase/decrease and the
 * sale schedule all bypassed the 20% cap, second confirm,
 * 30-day history, sale-date guard and audit, because none
 * of the named price hooks fire on this surface.
 *
 * Priority-0 pre-check, seller only (admin untouched):
 * nonce + edit_product are proven FIRST (no success or
 * rejection audit is written for a request Woo itself
 * would refuse — wp-woo §11), then every variation's
 * resulting price/sale-window is computed exactly as Woo
 * computes it and judged by the same decisions as the
 * single-variation form (CouponCapGuard::singlePriceDecision
 * with the 30-day baseline + PricingHooks::saleDateDecision).
 * Two-phase: all variations are judged before any audit
 * success row is written, so one rejected variation refuses
 * the WHOLE request with zero price/date change and no
 * falsified "changed" rows for its siblings. Allowed
 * changes are audited checked (audit failure = 500, Woo
 * never runs) and history is recorded on shutdown from the
 * persisted values. Non-money bulk actions (toggles, stock,
 * dimensions, download limit/expiry, COGS unset) are
 * audited as variation_bulk_changed; delete_all and any
 * unknown bulk_action (extension surface) are refused for
 * the seller, fail-closed.
 */
final class VariationBulkGuard
{
    /** Guard cap: variations judged per bulk request. */
    public const MAX_VARIATIONS = 1000;

    /** Bulk actions that write price and/or sale window. */
    public const MONEY_ACTIONS = [
        'variable_regular_price', 'variable_sale_price',
        'variable_sale_price_from_regular_price',
        'variable_regular_price_increase',
        'variable_regular_price_decrease',
        'variable_sale_price_increase',
        'variable_sale_price_decrease',
        'variable_sale_schedule',
    ];

    /** Known non-money Woo bulk actions: audited, allowed. */
    public const AUDITED_ACTIONS = [
        'toggle_enabled', 'toggle_downloadable', 'toggle_virtual',
        'toggle_manage_stock', 'variable_stock_status_instock',
        'variable_stock_status_outofstock',
        'variable_stock_status_onbackorder', 'variable_stock',
        'variable_low_stock_amount', 'variable_weight',
        'variable_length', 'variable_width', 'variable_height',
        'variable_download_limit', 'variable_download_expiry',
        'variable_unset_cogs_value',
    ];

    public static function register(): void
    {
        if (function_exists('add_action')) {
            add_action('wp_ajax_woocommerce_bulk_edit_variations',
                [self::class, 'guard'], 0);
        }
    }

    private static function isAdmin(): bool
    {
        return function_exists('current_user_can')
            && current_user_can('manage_options');
    }

    private static function actorId(): int
    {
        return function_exists('get_current_user_id')
            ? (int) get_current_user_id() : 0;
    }

    /** Woo nonce proof; false = Woo itself will refuse. */
    private static function nonceOk(): bool
    {
        $nonce = WooRequestParse::nonce($_REQUEST, 'security');
        return '' !== $nonce && function_exists('wp_verify_nonce')
            && wp_verify_nonce($nonce, 'bulk-edit-variations');
    }

    public static function guard(): void
    {
        if (self::isAdmin() || self::actorId() <= 0) {
            return; // admin untouched; system actor is not seller
        }
        if (!self::nonceOk()) {
            return; // Woo dies on its own nonce check; no audit
        }
        // Parse EXACTLY as Woo's handler (fix round 7,
        // security §3.1a): empty product_id/bulk_action dies
        // in Woo (no audit of ours); product_id is absint()
        // — product_id=-{id} executes on {id} in Woo and
        // must be judged here, not waved through as <= 0;
        // bulk_action/data are wc_clean(wp_unslash()).
        if (empty($_POST['product_id'])
            || empty($_POST['bulk_action'])) {
            return; // Woo dies; nothing to audit as ours
        }
        $productId = WooRequestParse::absint($_POST['product_id']);
        $action = WooRequestParse::text($_POST['bulk_action']);
        if (!function_exists('current_user_can')
            || !current_user_can('edit_product', $productId)) {
            return; // Woo refuses; nothing to audit as ours
        }
        $data = !empty($_POST['data'])
            ? WooRequestParse::clean($_POST['data']) : [];
        $data = is_array($data) ? $data : [];
        // Bounded child enumeration (seo-perf §9): Woo's own
        // set is publish/private variations, fetched with a
        // cap+1 probe instead of posts_per_page=-1; a product
        // past the guard cap is refused fail-closed rather
        // than judged partially. Rows + 30-day baselines are
        // batch-prefetched (rowsByIds/withBaselines), never
        // one currentRow()+baseline() per variation.
        $childIds = [];
        if (function_exists('get_posts')) {
            $childIds = array_map('intval', (array) get_posts([
                'post_parent' => $productId,
                'posts_per_page' => self::MAX_VARIATIONS + 1,
                'post_type' => 'product_variation', 'fields' => 'ids',
                'post_status' => ['publish', 'private'],
            ]));
        }
        if (count($childIds) > self::MAX_VARIATIONS) {
            self::refuse($productId, $action,
                'variation_count_over_guard_cap');
        }
        $rowsById = [];
        foreach (WooPriceRepository::rowsByIds($childIds) as $row) {
            $rowsById[(int) $row['id']] = $row;
        }
        $rows = [];
        foreach ($childIds as $childId) {
            if (!isset($rowsById[$childId])) {
                self::refuse($productId, $action,
                    'variation_row_unresolvable');
            }
            $rows[] = $rowsById[$childId];
        }
        $plan = self::plan($action, $data, $rows, $_REQUEST,
            static fn (int $id, ?int $reg, ?int $sale): array =>
                ['regular' => $reg, 'sale' => $sale]);
        if (!$plan['ok']) {
            foreach ($plan['audits'] as $audit) {
                AuditLog::recordRejectionRateLimited(
                    $audit['event'], self::actorId(), $audit['details'],
                    'product', $audit['object_id']);
            }
            self::refuse($productId, $action,
                (string) ($plan['error'] ?? 'price_guard_rejected'),
                false);
        }
        foreach ($plan['audits'] as $audit) {
            if (!AuditLog::recordChecked($audit['event'],
                    self::actorId(), $audit['details'],
                    'product', $audit['object_id'])) {
                if (function_exists('wp_send_json_error')) {
                    wp_send_json_error(['code' => 'audit_failed',
                        'message' => 'ثبت حسابرسی انجام نشد؛ قیمت‌ها تغییر نکردند.'], 500);
                }
                exit;
            }
        }
        if ([] !== $plan['changed_ids'] && function_exists('add_action')) {
            $changed = $plan['changed_ids'];
            // Priority 11: after Woo deferred raw sync (10), r19.
            add_action('shutdown', static function () use ($changed): void {
                foreach ($changed as $id) {
                    PricingHooks::recordSinglePrice((int) $id);
                }
            }, 11);
        }
    }

    private static function refuse(
        int $productId, string $action, string $reason,
        bool $audit = true
    ): void {
        if ($audit) {
            AuditLog::recordRejectionRateLimited(
                'price_single_rejected', self::actorId(), [
                    'product_id' => $productId,
                    'surface' => 'variation_bulk_' . $action,
                    'reasons' => [$reason],
                ], 'product', $productId);
        }
        if (function_exists('wp_send_json_error')) {
            wp_send_json_error(['code' => 'price_guard_rejected',
                'message' => 'تغییر قیمت گروهی وارییشن‌ها از سقف مجاز گذشته است یا تأیید دوم با دلیل ندارد؛ هیچ قیمتی تغییر نکرد. برای تغییر ۱۰ تا ۲۰٪ از ویرایشگر قیمت پنل یا فرم تکی هر وارییشن با تأیید دوم و دلیل استفاده کنید؛ برای تغییر بیش از ۲۰٪ با مدیر فروشگاه هماهنگ کنید.'], 403);
        }
        exit;
    }

    /**
     * Bulk value as Woo reads it FOR THIS ACTION (fix
     * round 8, wp-woo 2): the three money shapes parse
     * differently in class-wc-ajax.php and one shared
     * (float) read was a cap bypass in each direction.
     * - set regular/sale: setter wc_format_decimal, so
     *   "95e4" stores 954 (decimal mirror, null = clear).
     * - sale-from-regular: is_numeric + (float), so
     *   "9e1%" is a 90% reduction and "1,000" is a Woo
     *   no-op (invalid here, refused fail-closed).
     * - increase/decrease percent: wc_format_decimal on
     *   the part before %, so "9e0%" is 90%, not 9%.
     * - increase/decrease fixed: PHP arithmetic on the
     *   raw string, so "95e4" adjusts 950000 while
     *   "950,000" adjusts 950 (leading-numeric cast).
     */
    private static function amount(
        mixed $value, string $shape
    ): ?float {
        if (!is_scalar($value) || '' === trim((string) $value)) {
            return null;
        }
        $text = trim((string) $value);
        $amount = match ($shape) {
            'set', 'adjust_percent' =>
                WooRequestParse::decimal($text),
            'sale_from' => is_numeric($text) ? (float) $text : null,
            // adjust_fixed arithmetic; no leading number
            // is a Woo TypeError, refused cleanly instead.
            default => 1 === preg_match('/^[+-]?(\d|\.\d)/', $text)
                ? (float) $text : null,
        };
        return null !== $amount && is_finite($amount)
            && abs($amount) <= 9.0e18 ? $amount : null;
    }

    /**
     * Pure per-variation plan (unit-tested): judge every
     * variation before anything is written or audited as
     * changed. $rows are persisted currentRow shapes;
     * $baseline resolves the 30-day baseline per variation.
     *
     * @param array<string,mixed> $data Woo bulk data
     * @param array<int,array<string,mixed>> $rows
     * @param array<string,mixed> $confirmSource
     * @param callable(int,?int,?int):array{regular:?int,sale:?int} $baseline
     * @return array{ok:bool,error:?string,changed_ids:int[],
     *   audits:array<int,array{event:string,details:array,object_id:int}>}
     */
    public static function plan(
        string $action, array $data, array $rows,
        array $confirmSource, callable $baseline
    ): array {
        $fail = static fn (string $error, array $audits = []): array => [
            'ok' => false, 'error' => $error,
            'changed_ids' => [], 'audits' => $audits];
        if (in_array($action, self::AUDITED_ACTIONS, true)) {
            $ids = array_map(
                static fn (array $r): int => (int) $r['id'], $rows);
            return ['ok' => true, 'error' => null, 'changed_ids' => [],
                'audits' => [[
                    'event' => 'variation_bulk_changed',
                    'object_id' => $ids[0] ?? 0,
                    'details' => ['surface' => 'variation_bulk_' . $action,
                        'bulk_action' => $action, 'variation_ids' => $ids,
                        'value' => is_scalar($data['value'] ?? null)
                            ? (string) $data['value'] : null],
                ]]];
        }
        if (!in_array($action, self::MONEY_ACTIONS, true)) {
            // delete_all + unknown/extension actions: the
            // seller surface is closed by enumeration.
            return $fail('variation_bulk_action_forbidden');
        }
        $confirmed = PricingHooks::confirmedWithReason($confirmSource);
        $audits = [];
        $changed = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $oldReg = $row['regular_price'] ?? null;
            $oldSale = $row['sale_price'] ?? null;
            $oldFrom = $row['sale_date_from'] ?? null;
            $oldTo = $row['sale_date_to'] ?? null;
            [$newReg, $newSale, $newFrom, $newTo, $skip, $invalid] =
                self::resulting($action, $data, $row);
            if ($invalid) {
                return $fail('variation_bulk_value_invalid', [[
                    'event' => 'price_single_rejected', 'object_id' => $id,
                    'details' => ['product_id' => $id,
                        'surface' => 'variation_bulk_' . $action,
                        'attempted_amount' => WooRequestParse::amountMarker($data['value'] ?? null),
                        'reasons' => ['variation_bulk_value_invalid']],
                ]]);
            }
            if ($skip || ($newReg === $oldReg && $newSale === $oldSale
                    && $newFrom === $oldFrom && $newTo === $oldTo)) {
                continue;
            }
            $details = ['product_id' => $id,
                'surface' => 'variation_bulk_' . $action,
                'old_regular' => $oldReg, 'new_regular' => $newReg,
                'old_sale' => $oldSale, 'new_sale' => $newSale,
                'old_sale_date_from' => $oldFrom,
                'new_sale_date_from' => $newFrom,
                'old_sale_date_to' => $oldTo,
                'new_sale_date_to' => $newTo,
                // Non-scalar reason = empty, never the
                // literal "Array" (r11 security §3.2, the
                // third reason_text site).
                'reason_text' => WooRequestParse::reasonText(
                    $confirmSource['jaam_price_change_reason'] ?? '')];
            if (null === $oldReg && null === $oldSale
                && 'variable_sale_schedule' !== $action) {
                // First pricing goes through the substitute
                // guard on the single-variation form, never
                // unjudged through bulk.
                $details['reasons'] = ['bulk_variation_first_price_forbidden'];
                return $fail('bulk_variation_first_price_forbidden', [[
                    'event' => 'price_single_rejected',
                    'object_id' => $id, 'details' => $details]]);
            }
            // Prefetched rows carry their 30-day baseline
            // (rowsByIds/withBaselines, one query); the
            // callable is the fallback for rows without one.
            $base = array_key_exists('baseline_regular', $row)
                ? ['regular' => $row['baseline_regular'],
                   'sale' => $row['baseline_sale'] ?? $oldSale]
                : $baseline($id, $oldReg, $oldSale);
            $price = CouponCapGuard::singlePriceDecision(
                $oldReg, $newReg, $oldSale, $newSale,
                $base['regular'] ?? $oldReg, $base['sale'] ?? $oldSale,
                false, $confirmed);
            $dates = PricingHooks::saleDateDecision(
                $newReg ?? $oldReg, $newSale ?? $oldSale,
                $oldFrom, $oldTo, $newFrom, $newTo, false, $confirmed);
            $details['baseline_regular'] = $base['regular'] ?? $oldReg;
            $details['baseline_sale'] = $base['sale'] ?? $oldSale;
            $details['reasons'] = array_values(array_unique(array_merge(
                $price['reasons'], $dates['reasons'])));
            if ('allow' !== $price['decision']
                || 'allow' !== $dates['decision']) {
                return $fail('price_guard_rejected', [[
                    'event' => 'price_single_rejected',
                    'object_id' => $id, 'details' => $details]]);
            }
            $changed[] = $id;
            $audits[] = [
                'event' => $confirmed
                    ? 'price_single_confirmed' : 'price_single_changed',
                'object_id' => $id, 'details' => $details];
        }
        return ['ok' => true, 'error' => null,
            'changed_ids' => $changed, 'audits' => $audits];
    }

    /**
     * Resulting price/window exactly as Woo's bulk handlers
     * compute it (class-wc-ajax.php variation_bulk_action_*).
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $row
     * @return array{0:?int,1:?int,2:?int,3:?int,4:bool,5:bool}
     *   [newRegular,newSale,newFrom,newTo,skip,invalid]
     */
    private static function resulting(
        string $action, array $data, array $row
    ): array {
        $reg = $row['regular_price'] ?? null;
        $sale = $row['sale_price'] ?? null;
        $from = $row['sale_date_from'] ?? null;
        $to = $row['sale_date_to'] ?? null;
        $out = [$reg, $sale, $from, $to, false, false];
        if ('variable_sale_schedule' === $action) {
            foreach (['date_from' => 2, 'date_to' => 3] as $key => $i) {
                if (!isset($data[$key])) {
                    continue; // Woo leaves that bound untouched
                }
                if (!is_scalar($data[$key])) {
                    // Array-shaped date: Woo wc_cleans it to a
                    // nested array and strtotime()s garbage;
                    // refuse cleanly, no PHP warnings in the
                    // AJAX response (wp-woo §1).
                    $out[5] = true;
                    return $out;
                }
                if ('false' === (string) $data[$key]) {
                    continue;
                }
                if ('' === trim((string) $data[$key])) {
                    $out[$i] = null;
                    continue;
                }
                // Woo truncates to the day boundary before
                // judging/storage (security §3.1b): judge
                // the stored instant, not the posted time.
                $parsed = SaleDateClock::parseFormBound(
                    (string) $data[$key], 3 === $i);
                if (null === $parsed) {
                    $out[5] = true;
                    return $out;
                }
                $out[$i] = $parsed;
            }
            return $out;
        }
        $raw = $data['value'] ?? null;
        if ('variable_regular_price' === $action
            || 'variable_sale_price' === $action) {
            $i = 'variable_regular_price' === $action ? 0 : 1;
            if (is_scalar($raw) && '' === trim((string) $raw)) {
                $out[$i] = null; // Woo clears the price
                return $out;
            }
            if (null !== WooRequestParse::amountMarker($raw)) {
                // Overflow/non-scalar (r9): Woo stores the
                // absurd string, never a clear — refuse.
                $out[5] = true;
                return $out;
            }
            $amount = self::amount($raw, 'set');
            if (null === $amount) {
                // No digits survive wc_format_decimal: Woo
                // stores '' (cleared), judged as a clear.
                $out[$i] = null;
                return $out;
            }
            $out[$i] = (int) round($amount);
            return $out;
        }
        if ('variable_sale_price_from_regular_price' === $action) {
            if (null === $reg) {
                $out[4] = true; // Woo skips unpriced variations
                return $out;
            }
            $percent = is_scalar($raw)
                && str_ends_with(trim((string) $raw), '%');
            $amount = self::amount($percent
                ? substr(trim((string) $raw), 0, -1) : $raw,
                'sale_from');
            if (null === $amount || $amount < 0) {
                $out[5] = true;
                return $out;
            }
            $reduction = $percent ? $reg / 100 * $amount : $amount;
            $computed = max(0.0, $reg - $reduction);
            if (!is_finite($computed) || $computed > 9.0e18) {
                $out[5] = true;
                return $out;
            }
            $out[1] = (int) round($computed);
            return $out;
        }
        // Increase/decrease regular/sale, fixed or percent.
        $i = str_contains($action, '_regular_') ? 0 : 1;
        $old = 0 === $i ? $reg : $sale;
        if (null === $old) {
            $out[4] = true; // Woo skips variations without price
            return $out;
        }
        $percent = is_scalar($raw)
            && str_ends_with(trim((string) $raw), '%');
        $amount = self::amount($percent
            ? substr(trim((string) $raw), 0, -1) : $raw,
            $percent ? 'adjust_percent' : 'adjust_fixed');
        if (null === $amount) {
            $out[5] = true;
            return $out;
        }
        $delta = $percent ? $old / 100 * $amount : $amount;
        $sign = str_ends_with($action, '_decrease') ? -1 : 1;
        $computed = $old + $sign * $delta;
        if (!is_finite($computed) || abs($computed) > 9.0e18) {
            $out[5] = true;
            return $out;
        }
        $out[$i] = (int) round($computed);
        return $out;
    }
}
