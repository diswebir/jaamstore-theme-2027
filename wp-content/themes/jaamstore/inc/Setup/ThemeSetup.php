<?php
namespace JaamStore\Setup;

use JaamStore\Bootstrap;

final class ThemeSetup
{
    static function boot()
    {
        add_filter('woocommerce_enqueue_styles', '__return_empty_array');
        add_filter('document_title_separator', fn() => '|');
        add_filter('document_title_parts', static function (array $parts): array {
            $name = trim(Bootstrap::settings('identity')['name'] ?? '');
            if ($name !== '' && isset($parts['site'])) $parts['site'] = $name;
            return $parts;
        });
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
        Enqueue::boot();
    }
}
