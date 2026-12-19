<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/** Daily-price cache seam (ADR-027 split). */
final class DailyPriceCache
{
    public const TTL = 300;
    private const PREFIX = 'jaam_daily_price_';

    /** Cache invalidation: any product/variation/term change
     * drops every daily variant (generation option in the key),
     * so a bulk-price apply is visible on the next read (T30). */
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
