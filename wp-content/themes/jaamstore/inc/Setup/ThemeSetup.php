<?php
namespace JaamStore\Setup;

final class ThemeSetup {
    public static function register(): void {
        foreach (['custom-logo', 'title-tag', 'post-thumbnails', 'woocommerce', 'wc-product-gallery-zoom', 'wc-product-gallery-lightbox', 'wc-product-gallery-slider'] as $feature) {
            add_theme_support($feature);
        }
        add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);
        add_filter('document_title_separator', static fn() => '|');
        register_nav_menus([
            'desktop_bar' => 'منوی اصلی', 'footer_quick' => 'دسترسی سریع',
            'footer_service' => 'خدمات مشتریان', 'mobile_shortcuts' => 'میانبرهای موبایل',
        ]);
        add_image_size('jaam-product-card', 300, 300, false);
        add_image_size('jaam-article-card', 460, 260, true);
        add_image_size('jaam-article-cover', 820, 461, true);
        add_editor_style('assets/css/editor-style.css');
    }
}
