<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;
use JaamStore\Commerce\Orders;
/** Extend both legacy and HPOS order lists. */
final class OrderAdminColumns {

    /** Register the hooks and filters for this service. */
    public static function register(): void {
        foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
            add_filter(
                "manage_{$screen}_columns",
                static fn( $cols ) => $cols + array(
                    'jaam_code'   => __( 'کد پیگیری جم استور', 'jaamstore' ),
                    'jaam_mobile' => __( 'موبایل مشتری', 'jaamstore' ),
                ),
            );
        }
        foreach (
            array( 'manage_shop_order_posts_custom_column', 'manage_woocommerce_page_wc-orders_custom_column' )
            as $hook
        ) {
            add_action(
                $hook,
                static function ( $column, $item ) {
                    if ( ! in_array( $column, array( 'jaam_code', 'jaam_mobile' ), true ) ) {
                        return;
                    }
                    $order = is_object( $item ) ? $item : wc_get_order( $item );
                    if ( ! $order ) {
                        return;
                    }
                    if ( $column === 'jaam_code' ) {
                        echo esc_html( $order->get_meta( Orders::META ) );
                    } else {
                        printf(
                            '<a href="%s">%s</a>',
                            esc_url( 'tel:' . $order->get_billing_phone() ),
                            esc_html( $order->get_billing_phone() ),
                        );
                    }
                },
                10,
                2,
            );
        }
        foreach (
            array( 'woocommerce_shop_order_search_fields', 'woocommerce_order_table_search_query_meta_keys' )
            as $hook
        ) {
            if ( ! has_filter( $hook, 'JaamStore\\OrderLookup\\search_fields' ) ) {
                add_filter( $hook, static fn( $keys ) => array_merge( $keys, array( Orders::META ) ) );
            }
        }
    }
}
