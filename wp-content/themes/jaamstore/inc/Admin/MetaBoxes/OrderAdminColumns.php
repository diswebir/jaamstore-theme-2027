<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Store\Orders;

/**
 * The shop-facing half of the request-order cycle: the custom status inside
 * WooCommerce, the JM code and customer phone columns on both order tables,
 * and finding a request by code from the standard orders search box.
 */
final class OrderAdminColumns
{
    public static function boot(): void
    {
        add_filter('wc_order_statuses', [self::class, 'statuses']);
        add_filter('woocommerce_register_shop_order_post_statuses', [self::class, 'postStatuses']);
        // Legacy (CPT) storage.
        add_filter('manage_shop_order_posts_columns', [self::class, 'columns']);
        add_action('manage_shop_order_posts_custom_column', [self::class, 'legacyColumn'], 10, 2);
        // HPOS storage.
        add_filter('woocommerce_shop_order_list_table_columns', [self::class, 'columns']);
        add_action('woocommerce_shop_order_list_table_custom_column', [self::class, 'hposColumn'], 10, 2);
        // A JM code typed into the standard WooCommerce orders box matches the request.
        add_filter('woocommerce_order_table_search_query_meta_keys', [self::class, 'searchKeys']);
        add_filter('woocommerce_shop_order_search_fields', [self::class, 'searchKeys']);
    }

    public static function statuses(array $statuses): array
    {
        if (isset($statuses['wc-' . Orders::STATUS])) {
            return $statuses;
        }
        $out = [];
        foreach ($statuses as $key => $label) {
            $out[$key] = $label;
            if ($key === 'wc-pending') {
                $out['wc-' . Orders::STATUS] = Orders::STATUS_LABEL;
            }
        }
        if (!isset($out['wc-' . Orders::STATUS])) {
            $out['wc-' . Orders::STATUS] = Orders::STATUS_LABEL;
        }
        return $out;
    }

    /** Registered on init:9 by WooCommerce, so it lands inside the same list. */
    public static function postStatuses(array $statuses): array
    {
        if (isset($statuses['wc-' . Orders::STATUS])) {
            return $statuses;
        }
        $statuses['wc-' . Orders::STATUS] = [
            'label' => Orders::STATUS_LABEL,
            'public' => false,
            'exclude_from_search' => false,
            'show_in_admin_all_list' => true,
            'show_in_admin_status_list' => true,
            'label_count' => _n_noop(
                'در انتظار تماس و تأیید <span class="count">(%s)</span>',
                'در انتظار تماس و تأیید <span class="count">(%s)</span>',
                'jaamstore'
            ),
        ];
        return $statuses;
    }

    public static function columns(array $columns): array
    {
        if (isset($columns['jaam_code'])) {
            return $columns;
        }
        $out = [];
        foreach ($columns as $key => $label) {
            $out[$key] = $label;
            if ($key === 'order_number') {
                $out['jaam_code'] = 'کد پیگیری جم استور';
                $out['jaam_phone'] = 'موبایل مشتری';
            }
        }
        if (!isset($out['jaam_code'])) {
            $out['jaam_code'] = 'کد پیگیری جم استور';
            $out['jaam_phone'] = 'موبایل مشتری';
        }
        return $out;
    }

    public static function legacyColumn(string $column, int $orderId): void
    {
        if ($column !== 'jaam_code' && $column !== 'jaam_phone') {
            return;
        }
        $order = function_exists('wc_get_order') ? wc_get_order($orderId) : false;
        if ($order) {
            self::render($column, $order);
        }
    }

    public static function hposColumn(string $column, \WC_Order $order): void
    {
        if ($column !== 'jaam_code' && $column !== 'jaam_phone') {
            return;
        }
        self::render($column, $order);
    }

    private static function render(string $column, \WC_Order $order): void
    {
        if ($column === 'jaam_code') {
            $code = (string) $order->get_meta(Orders::META_CODE);
            echo $code !== '' ? '<bdi>' . esc_html($code) . '</bdi>' : '—';
            return;
        }
        echo '<bdi><a href="tel:' . esc_attr((string) $order->get_billing_phone()) . '">' . esc_html((string) $order->get_billing_phone()) . '</a></bdi>';
    }

    public static function searchKeys(array $keys): array
    {
        if (!in_array(Orders::META_CODE, $keys, true)) {
            $keys[] = Orders::META_CODE;
        }
        return $keys;
    }
}
