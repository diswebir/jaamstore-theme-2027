<?php
/**
 * Plugin Name: JaamStore Order Lookup
 * Description: Keep JaamStore tracking codes searchable in both WooCommerce order stores after a theme switch.
 * Version: 1.0.0
 * Requires Plugins: woocommerce
 * License: GPL-2.0-or-later
 */

namespace JaamStore\OrderLookup;

defined( 'ABSPATH' ) || exit;

const PLUGIN_FILE = __FILE__;

/** Keep historical order metadata searchable independently of the active theme. */
function search_fields( array $keys ): array {
    if ( ! in_array( '_jaam_tracking', $keys, true ) ) {
        $keys[] = '_jaam_tracking';
    }
    return $keys;
}

add_filter( 'woocommerce_shop_order_search_fields', __NAMESPACE__ . '\\search_fields' );
add_filter( 'woocommerce_order_table_search_query_meta_keys', __NAMESPACE__ . '\\search_fields' );

/** Use the standalone registration only if the JaamStore theme is not present. */
add_action(
    'before_woocommerce_init',
    static function () {
        if ( has_action( 'before_woocommerce_init', array( 'JaamStore\\Bootstrap', 'declare_compatibility' ) ) ) {
            return;
        }
        if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
            foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( $feature, PLUGIN_FILE, true );
            }
        }
    }
);
