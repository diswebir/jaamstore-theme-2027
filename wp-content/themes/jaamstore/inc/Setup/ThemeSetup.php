<?php
namespace JaamStore\Setup;
use JaamStore\Bootstrap;
final class ThemeSetup
{
    static function boot()
    {
        add_filter('woocommerce_enqueue_styles', '__return_empty_array');
        add_filter('document_title_separator', fn() => '|');
        add_action('after_setup_theme', function () {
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
        add_action('wp_enqueue_scripts', function () {
            foreach (
                [
                    'reset',
                    'fonts',
                    'navigation',
                    'storefront',
                    'shop',
                    'compare',
                    'content',
                    'orders',
                    'globals',
                    'classic',
                ]
                as $css
            ) {
                wp_enqueue_style('jaam-' . $css, get_theme_file_uri("assets/css/$css.css"), [], '1.0.0');
            }
            wp_enqueue_script('jaam-ui', get_theme_file_uri('assets/js/ui.js'), [], '1.0.0', true);
        });
        add_action(
            'wp_head',
            function () {
                echo '<link rel="preload" as="font" type="font/woff2" crossorigin href="' .
                    esc_url(get_theme_file_uri('assets/fonts/vazirmatn/variable.woff2')) .
                    '">';
            },
            1,
        );
        add_action(
            'wp_head',
            function () {
                $icon = Bootstrap::settings('identity')['favicon'] ?? '';
                if ($icon || !has_site_icon()) {
                    echo '<link rel="icon" href="' .
                        esc_url($icon ?: get_theme_file_uri('assets/images/favicon.svg')) .
                        '">';
                }
            },
            101,
        );
        add_action('wp_footer', fn() => get_template_part('template-parts/ui/dialog'));
    }
}
