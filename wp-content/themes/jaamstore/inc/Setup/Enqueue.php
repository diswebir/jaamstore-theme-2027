<?php
declare(strict_types=1);
namespace JaamStore\Setup;

/** Load only the assets needed by the current view. */
final class Enqueue {
    /** Register the hooks and filters for this service. */
    public static function register(): void {
        add_action(
            'wp_head',
            static function () {
                $font = get_theme_file_uri( 'assets/fonts/vazirmatn/vazirmatn-arabic-wght-normal.woff2' );
                printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>', esc_url( $font ) );
                $favicon = \JaamStore\Admin\ThemeOptions\StudioPresets::url( jaam_settings( 'brand' )['favicon'] );
                if ( $favicon ) {
                    remove_action( 'wp_head', 'wp_site_icon', 99 );
                    printf( '<link rel="icon" href="%s">', esc_url( $favicon ) );
                } elseif ( ! has_site_icon() ) {
                    printf( '<link rel="icon" href="%s">', esc_url( get_theme_file_uri( 'assets/images/favicon.svg' ) ) );
                }
            },
            1
        );
        add_action(
            'wp_enqueue_scripts',
            static function () {
                wp_enqueue_script_module( 'jaam-navigation', get_theme_file_uri( 'assets/js/navigation.js' ), array(), filemtime( get_theme_file_path( 'assets/js/navigation.js' ) ) );
                wp_enqueue_script_module( 'jaam-ui', get_theme_file_uri( 'assets/js/main.js' ), array(), filemtime( get_theme_file_path( 'assets/js/main.js' ) ) );
                $template = is_page() ? basename( (string) get_page_template_slug() ) : '';
                $bundles  = array( 'base' );
                $ordering = in_array( $template, array( 'template-cart.php', 'template-checkout.php', 'template-account.php', 'template-tracing.php' ), true )
                || ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) );
                $compare  = $template === 'template-compare.php';
                if ( is_search() || $compare || $ordering || is_front_page() || ( function_exists( 'is_woocommerce' ) && is_woocommerce() )
                || in_array( $template, array( 'template-categories.php', 'template-daily-price.php', 'template-wishlist.php' ), true ) ) {
                    $bundles[] = 'catalog';
                }
                wp_enqueue_script_module( 'jaam-session', get_theme_file_uri( 'assets/js/session.js' ), array(), filemtime( get_theme_file_path( 'assets/js/session.js' ) ) );
                if ( $compare ) {
                    wp_enqueue_script_module( 'jaam-compare', get_theme_file_uri( 'assets/js/compare.js' ), array(), filemtime( get_theme_file_path( 'assets/js/compare.js' ) ) );
                }
                if ( $ordering ) {
                    wp_enqueue_script_module( 'jaam-orders', get_theme_file_uri( 'assets/js/orders.js' ), array(), filemtime( get_theme_file_path( 'assets/js/orders.js' ) ) );
                }
                if ( in_array( 'catalog', $bundles, true ) ) {
                    wp_enqueue_script_module( 'jaam-store', get_theme_file_uri( 'assets/js/store.js' ), array(), filemtime( get_theme_file_path( 'assets/js/store.js' ) ) );
                }
                if ( $compare ) {
                    $bundles[] = 'compare';
                }
                if ( $ordering ) {
                    $bundles[] = 'orders';
                }
                if ( is_search() || is_singular( 'product' ) || is_front_page() || ! in_array( 'catalog', $bundles, true ) ) {
                    $bundles[] = 'content';
                }
                foreach ( $bundles as $name ) {
                    $file = "assets/css/$name.min.css";
                    wp_enqueue_style( "jaam-$name", get_theme_file_uri( $file ), array(), filemtime( get_theme_file_path( $file ) ) );
                }
            }
        );
    }
}
