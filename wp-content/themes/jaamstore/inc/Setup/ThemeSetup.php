<?php
declare(strict_types=1);
namespace JaamStore\Setup;

use JaamStore\Bootstrap;

final class ThemeSetup
{
    public static function boot(): void
    {
        add_filter('woocommerce_enqueue_styles', '__return_empty_array');
        // WooCommerce JS registers through this filter; the storefront drives
        // cart and checkout through jaamstore/v1 with vanilla ES6 instead.
        add_filter('woocommerce_enqueue_scripts', '__return_empty_array');
        add_action('wp_enqueue_scripts', [self::class, 'stripFrontend'], 100);
        add_filter('document_title_separator', fn(): string => '|');
        add_filter('document_title_parts', static function (array $parts): array {
            $name = trim(Bootstrap::settings('identity')['name'] ?? '');
            if ($name !== '' && isset($parts['site'])) $parts['site'] = $name;
            return $parts;
        });
        add_action('after_setup_theme', function (): void {
            foreach (
                [
                    'title-tag',
                    'post-thumbnails',
                    'woocommerce',
                    'wc-product-gallery-zoom',
                    'wc-product-gallery-lightbox',
                    'wc-product-gallery-slider',
                ]
                as $s
            ) {
                add_theme_support($s);
            }
            add_theme_support('html5', [
                'search-form',
                'comment-form',
                'comment-list',
                'gallery',
                'caption',
                'style',
                'script',
            ]);
            register_nav_menus([
                'desktop_bar' => 'منوی اصلی',
                'footer_quick' => 'دسترسی سریع',
                'footer_service' => 'خدمات مشتریان',
                'mobile_shortcuts' => 'میانبرهای موبایل',
            ]);
            add_image_size('jaam-product-card', 300, 300, false);
            add_image_size('jaam-article-card', 460, 260, true);
            add_image_size('jaam-article-cover', 820, 461, true);
        });
        Enqueue::boot();
    }

    /**
     * Keep the storefront free of Gutenberg block CSS, jQuery and the
     * WooCommerce frontend scripts — every theme module is ES6 with defer.
     */
    public static function stripFrontend(): void
    {
        foreach (
            [
                'wp-block-library',
                'wp-block-library-inline-css',
                'wp-block-styles',
                'wc-blocks-style',
                'wc-blocks-widgets-style',
            ] as $style
        ) {
            wp_dequeue_style($style);
            wp_deregister_style($style);
        }
        $scripts = ['wp-block-library'];
        // jQuery stays only where the WooCommerce interaction stack needs it:
        // variations (jaam-variants → wc-add-to-cart-variation), the product
        // gallery and AJAX add-to-cart. Everywhere else the storefront is ES6.
        $woo = (function_exists('is_product') && is_product())
            || (function_exists('is_woocommerce') && is_woocommerce())
            || (function_exists('is_shop') && is_shop())
            || is_search();
        if (!$woo) {
            $scripts = array_merge($scripts, ['jquery', 'jquery-core', 'jquery-migrate']);
        }
        foreach ($scripts as $script) {
            wp_dequeue_script($script);
            wp_deregister_script($script);
        }
    }
}
