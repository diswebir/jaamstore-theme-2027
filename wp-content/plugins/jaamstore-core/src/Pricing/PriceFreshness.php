<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Daily-price freshness (JS-P5-T28, plan 05/04 §3).
 *
 * updated-at = max price-change time over the daily-price domain,
 * never render time and never "any field edited". The stamp is
 * centralised on the product-object save comparison (before/after
 * object save), which every real path passes through: classic
 * metabox (woocommerce_process_product_meta), quick/bulk edit
 * (woocommerce_product_quick_edit_save /
 * woocommerce_product_bulk_edit_save), REST
 * (woocommerce_rest_insert_product_object), variation save
 * (woocommerce_save_product_variation) and the phase-2 bulk price
 * editor (WooPriceRepository::write -> $product->save()). The named
 * hooks are also registered explicitly; they only stamp when the
 * price tuple actually differs from the stored snapshot. A direct
 * postmeta write that bypasses the object save does NOT advance
 * the stamp (named negative case, §3). Re-saving identical prices
 * is not a change and does not advance it either.
 *
 * Storage: post meta on the product/variation itself, UTC epoch.
 * No second price table, no option copy of prices (§3/§7).
 */
final class PriceFreshness
{
    public const META_UPDATED_AT = '_jaam_price_updated_at';
    public const META_SNAPSHOT = '_jaam_price_snapshot';
    public const DEFAULT_THRESHOLD_HOURS = 24;

    /** Named save paths from §3 (all also pass the object save). */
    public const NAMED_HOOKS = [
        'woocommerce_process_product_meta',
        'woocommerce_product_quick_edit_save',
        'woocommerce_product_bulk_edit_save',
        'woocommerce_rest_insert_product_object',
        'woocommerce_save_product_variation',
    ];

    /** @var array<int,bool> product id => price differs from DB */
    private static array $pending = [];

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        // Central comparison: object_type is 'product' /
        // 'product_variation' in WooCommerce (abstract-wc-data).
        add_action('woocommerce_before_product_object_save',
            [self::class, 'beforeObjectSave'], 5);
        add_action('woocommerce_before_product_variation_object_save',
            [self::class, 'beforeObjectSave'], 5);
        add_action('woocommerce_after_product_object_save',
            [self::class, 'afterObjectSave'], 5);
        add_action('woocommerce_after_product_variation_object_save',
            [self::class, 'afterObjectSave'], 5);
        foreach (self::NAMED_HOOKS as $hook) {
            add_action($hook, [self::class, 'namedHook'], 99, 3);
        }
        add_action('admin_notices', [self::class, 'adminNotice']);
    }

    /** Snapshot the DB-vs-object price difference before saving. */
    public static function beforeObjectSave(mixed $product): void
    {
        if (!is_object($product) || !method_exists($product, 'get_id')) {
            return;
        }
        $id = (int) $product->get_id();
        if ($id <= 0) {
            return; // New product: after-save snapshot rule stamps it.
        }
        self::$pending[$id] = self::tupleFromObject($product)
            !== self::tupleFromMeta($id);
    }

    /** Stamp after save iff the price tuple really changed. */
    public static function afterObjectSave(mixed $product): void
    {
        if (!is_object($product) || !method_exists($product, 'get_id')) {
            return;
        }
        $id = (int) $product->get_id();
        if ($id <= 0 || !function_exists('update_post_meta')) {
            return;
        }
        $tuple = self::tupleFromObject($product);
        $snapshot = function_exists('get_post_meta')
            ? (string) get_post_meta($id, self::META_SNAPSHOT, true) : '';
        $changed = (self::$pending[$id] ?? false)
            || ('' !== $snapshot && $snapshot !== $tuple)
            || ('' === $snapshot && !isset(self::$pending[$id])
                && self::tupleHasPrice($tuple));
        unset(self::$pending[$id]);
        update_post_meta($id, self::META_SNAPSHOT, $tuple);
        if ($changed) {
            update_post_meta($id, self::META_UPDATED_AT, time());
        }
    }

    /**
     * Named-hook handler (§3 list). Arguments differ per hook:
     * process_product_meta($post_id), quick/bulk($product),
     * rest_insert($product,$request,$creating),
     * save_product_variation($variation_id,$i). Stamps only on a
     * real tuple change vs snapshot; first sight initialises the
     * snapshot without stamping (price age unknown, not "now").
     */
    public static function namedHook(mixed $first = null, mixed $second = null, mixed $third = null): void
    {
        $id = is_object($first) && method_exists($first, 'get_id')
            ? (int) $first->get_id() : (int) $first;
        if ($id <= 0 || !function_exists('get_post_meta')
            || !function_exists('update_post_meta')) {
            return;
        }
        if (self::$pending[$id] ?? false) {
            return; // Object-save path will stamp with the new tuple.
        }
        $tuple = self::tupleFromMeta($id);
        $snapshot = (string) get_post_meta($id, self::META_SNAPSHOT, true);
        if ('' === $snapshot) {
            update_post_meta($id, self::META_SNAPSHOT, $tuple);
            return;
        }
        if ($snapshot !== $tuple) {
            update_post_meta($id, self::META_SNAPSHOT, $tuple);
            update_post_meta($id, self::META_UPDATED_AT, time());
        }
    }

    /** Price tuple from a WC product object (normalised ints). */
    public static function tupleFromObject(object $product): string
    {
        $get = static fn (string $method): mixed => method_exists($product, $method)
            ? $product->$method() : null;
        return self::tuple(
            $get('get_regular_price'), $get('get_sale_price'),
            $get('get_price'),
            self::dateTs($get('get_date_on_sale_from')),
            self::dateTs($get('get_date_on_sale_to')));
    }

    /** Price tuple from stored post meta (the DB truth pre-save). */
    public static function tupleFromMeta(int $id): string
    {
        if (!function_exists('get_post_meta')) {
            return self::tuple(null, null, null, null, null);
        }
        return self::tuple(
            get_post_meta($id, '_regular_price', true),
            get_post_meta($id, '_sale_price', true),
            get_post_meta($id, '_price', true),
            get_post_meta($id, '_sale_price_dates_from', true),
            get_post_meta($id, '_sale_price_dates_to', true));
    }

    public static function tuple(mixed $regular, mixed $sale, mixed $price,
        mixed $saleFrom, mixed $saleTo): string
    {
        $norm = static function (mixed $v): string {
            if (null === $v || '' === $v || !is_numeric($v)) {
                return '';
            }
            return (string) (int) round((float) $v);
        };
        return implode('|', [$norm($regular), $norm($sale), $norm($price),
            $norm($saleFrom), $norm($saleTo)]);
    }

    private static function tupleHasPrice(string $tuple): bool
    {
        return '' !== trim(str_replace('|', '', $tuple));
    }

    private static function dateTs(mixed $date): ?int
    {
        if (is_object($date) && method_exists($date, 'getTimestamp')) {
            $ts = (int) $date->getTimestamp();
            return $ts > 0 ? $ts : null;
        }
        return is_numeric($date) && (int) $date > 0 ? (int) $date : null;
    }

    /** Stale = known updated-at older than the panel threshold. */
    public static function isStale(?int $updatedAt, int $now, int $thresholdHours): bool
    {
        if (null === $updatedAt || $updatedAt <= 0) {
            return false; // Never recorded: empty state, not stale (§3).
        }
        $hours = max(1, min(720, $thresholdHours));
        return $now - $updatedAt > $hours * 3600;
    }

    /** Panel threshold (tab 5), default 24h (§3). */
    public static function thresholdHours(array $options): int
    {
        $value = $options['daily_price_stale_hours'] ?? null;
        return is_numeric($value) && (int) $value >= 1
            ? min(720, (int) $value) : self::DEFAULT_THRESHOLD_HOURS;
    }

    /** Global max stamp (dashboard notice); null when none exists. */
    public static function latestUpdatedAt(): ?int
    {
        global $wpdb;
        if (!is_object($wpdb ?? null) || empty($wpdb->postmeta)
            || !method_exists($wpdb, 'get_var') || !method_exists($wpdb, 'prepare')) {
            return null;
        }
        $value = $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta}"
            . ' WHERE meta_key = %s', self::META_UPDATED_AT));
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /** Dashboard/panel stale badge §3; table/prices untouched. */
    public static function adminNotice(): void
    {
        if (!function_exists('current_user_can') || !function_exists('get_current_screen')) {
            return;
        }
        $screen = get_current_screen();
        $screenId = is_object($screen) ? (string) ($screen->id ?? '') : '';
        if (!in_array($screenId, ['dashboard', 'toplevel_page_jaamstore-panel'], true)) {
            return;
        }
        if (!current_user_can('manage_options')
            && !current_user_can('jaam_edit_prices')
            && !current_user_can('edit_products')) {
            return;
        }
        $options = [];
        if (class_exists('JaamStoreCore\\Options\\OptionsStore')) {
            $options = \JaamStoreCore\Options\OptionsStore::make()->get();
        }
        $latest = self::latestUpdatedAt();
        if (!self::isStale($latest, time(), self::thresholdHours($options))) {
            return;
        }
        echo '<div class="notice notice-warning"><p>'
            . esc_html__('قیمت روز کهنه است؛ قیمت‌ها از آستانه تعیین‌شده قدیمی‌ترند و ممکن است تغییر کرده باشند.', 'jaamstore-core')
            . '</p></div>';
    }

    /**
     * Jalali date+time in the site timezone, Persian digits (§3:
     * stored UTC, displayed Jalali). Pure conversion, no plugin.
     */
    public static function formatJalali(int $timestamp, string $timezone = 'Asia/Tehran'): string
    {
        try {
            $tz = new \DateTimeZone('' !== $timezone ? $timezone : 'Asia/Tehran');
        } catch (\Exception) {
            $tz = new \DateTimeZone('Asia/Tehran');
        }
        $date = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($tz);
        [$jy, $jm, $jd] = self::gregorianToJalali(
            (int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
        $months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
            'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
        $text = $jd . ' ' . $months[$jm - 1] . ' ' . $jy
            . '، ساعت ' . $date->format('H:i');
        return strtr($text, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳',
            '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
    }

    /**
     * Gregorian -> Jalali (standard arithmetic algorithm).
     *
     * @return array{0:int,1:int,2:int} [year, month, day]
     */
    public static function gregorianToJalali(int $gy, int $gm, int $gd): array
    {
        $gDays = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100)
            + intdiv($gy2 + 399, 400) + $gd + $gDays[$gm - 1];
        $jy = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        if ($days < 186) {
            return [$jy, 1 + intdiv($days, 31), 1 + ($days % 31)];
        }
        $days -= 186;
        return [$jy, 7 + intdiv($days, 30), 1 + ($days % 30)];
    }
}
