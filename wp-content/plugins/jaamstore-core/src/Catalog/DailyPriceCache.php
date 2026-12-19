<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/** Daily-price cache seam (ADR-027 split). */
final class DailyPriceCache
{
    public const TTL = 300;
    private const PREFIX = 'jaam_daily_price_';

    /** Meta keys whose direct write changes a daily row. */
    private const PRICE_META_KEYS = [
        '_price', '_regular_price', '_sale_price', '_stock_status',
        '_jaam_price_mode', '_jaam_price_updated_at', '_children',
        '_visibility', '_thumbnail_id',
    ];

    /** Cache invalidation: any product/variation/term change
     * drops every daily variant (generation option in the key),
     * so a bulk-price apply is visible on the next read (T30).
     * Direct price-meta writes outside the product-save path
     * (external tools, fix round 2) invalidate too — the daily
     * table never waits out the TTL on a stale price. */
    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        foreach (['save_post_product', 'deleted_post',
                  'woocommerce_update_product',
                  'woocommerce_save_product_variation',
                  'set_object_terms', 'update_option'] as $hook) {
            add_action($hook, [self::class, 'invalidate'], 20, 1);
        }
        foreach (['updated_post_meta', 'added_post_meta',
                  'deleted_post_meta'] as $hook) {
            add_action($hook, [self::class, 'invalidateMeta'], 20, 4);
        }
    }

    /** updated/added/deleted_post_meta: ($id, $object, $key, $value). */
    public static function invalidateMeta(
        mixed $metaId = null, mixed $objectId = null,
        mixed $metaKey = null, mixed $metaValue = null
    ): void {
        if (!in_array((string) $metaKey, self::PRICE_META_KEYS, true)) {
            return;
        }
        self::invalidate();
    }

    public static function invalidate(mixed $arg = null): void
    {
        if ('update_option' === (function_exists('current_filter')
                ? current_filter() : '')
            && 'jaamstore_options' !== $arg) {
            return;
        }
        if (function_exists('update_option')) {
            update_option('jaam_daily_price_gen',
                (int) (function_exists('get_option')
                    ? get_option('jaam_daily_price_gen', 0) : 0) + 1,
                false);
        }
    }

    /** @param array<string,mixed> $options */
    public static function key(array $options): string
    {
        $gen = function_exists('get_option')
            ? (int) get_option('jaam_daily_price_gen', 0) : 0;
        $relevant = array_intersect_key($options, array_flip([
            'daily_price_category_id', 'daily_price_per_page',
            'attr_brand', 'attr_storage', 'attr_ram']));
        return self::PREFIX . $gen . '_'
            . substr(hash('sha256', (string) json_encode($relevant)), 0, 24);
    }

}
