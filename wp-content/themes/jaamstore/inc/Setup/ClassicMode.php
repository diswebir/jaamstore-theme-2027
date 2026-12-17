<?php
declare(strict_types=1);
namespace JaamStore\Setup;

/** Keep the classic editing and storefront integration paths active. */
final class ClassicMode {

    /** Register the hooks and filters for this service. */
    public static function register(): void {
        foreach (
            array(
                'use_block_editor_for_post',
                'use_block_editor_for_post_type',
                'gutenberg_can_edit_post',
                'woocommerce_product_editor_enabled',
                'use_widgets_block_editor',
                'gutenberg_use_widgets_block_editor',
            )
            as $hook
        ) {
            add_filter( $hook, '__return_false', 100 );
        }
        add_filter(
            'tiny_mce_before_init',
            static function ( $options ) {
                $options['directionality']       = 'rtl';
                $options['wordpress_adv_hidden'] = false;
                return $options;
            }
        );
        // Woo block CSS can be a dependency even after dequeueing the top-level handle.
        add_filter(
            'style_loader_tag',
            static function ( $tag, $handle ) {
                return ! is_admin() &&
                    in_array( $handle, array( 'wc-blocks-style', 'wp-block-library', 'wp-block-library-theme' ), true )
                    ? ''
                    : $tag;
            },
            100,
            2,
        );
        add_filter( 'woocommerce_enqueue_styles', '__return_empty_array' );
        add_action(
            'wp_footer',
            static function () {
                if ( is_singular( 'product' ) ) {
                    wp_dequeue_script( 'wc-add-to-cart-variation' );
                }
            },
            1,
        );
        add_action(
            'wp_enqueue_scripts',
            static function () {
                // Leave dependencies registered for gateways and third-party integrations.
                if (
                    ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) ||
                    ( function_exists( 'is_checkout' ) && is_checkout() && jaam_settings( 'orders' )['mode'] === 'online' )
                ) {
                    return;
                }
                foreach (
                    array(
                        'woocommerce',
                        'wc-add-to-cart',
                        'wc-cart-fragments',
                        'wc-single-product',
                        'zoom',
                        'flexslider',
                        'photoswipe-ui-default',
                        'wc-product-gallery',
                        'wc-add-to-cart-variation',
                        'wc-cart',
                        'wc-checkout',
                        'wc-account-i18n',
                        'wc-country-select',
                        'wc-address-i18n',
                        'selectWoo',
                        'jquery',
                    )
                    as $handle
                ) {
                    wp_dequeue_script( $handle );
                }
            },
            999,
        );
        add_action(
            'wp_enqueue_scripts',
            static function () {
                foreach (
                    array( 'wp-block-library', 'wp-block-library-theme', 'wc-blocks-style', 'global-styles' )
                    as $handle
                ) {
                    wp_dequeue_style( $handle );
                }
            },
            PHP_INT_MAX,
        );
    }
}
