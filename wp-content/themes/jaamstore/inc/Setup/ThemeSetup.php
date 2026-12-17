<?php
declare(strict_types=1);
namespace JaamStore\Setup;

/** Render trusted local SVG paths and editor choices. */
final class ThemeSetup {
    /** Register the hooks and filters for this service. */
    public static function register(): void {
        load_theme_textdomain( 'jaamstore', get_template_directory() . '/languages' );
        foreach ( array( 'custom-logo', 'title-tag', 'post-thumbnails', 'woocommerce' ) as $feature ) {
            add_theme_support( $feature );
        }
        add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
        register_nav_menus(
            array(
                'desktop_bar'      => __( 'منوی اصلی', 'jaamstore' ),
                'footer_quick'     => __( 'دسترسی سریع', 'jaamstore' ),
                'footer_service'   => __( 'خدمات مشتریان', 'jaamstore' ),
                'mobile_shortcuts' => __( 'میانبرهای موبایل', 'jaamstore' ),
            )
        );
        add_image_size( 'jaam-product-card', 300, 300, false );
        add_image_size( 'jaam-article-card', 460, 260, true );
        add_image_size( 'jaam-article-cover', 820, 461, true );
        add_editor_style( 'assets/css/editor-style.css' );
    }
}
