<?php
namespace JaamStore\Setup;

final class Enqueue {
    public static function register(): void {
        add_action('wp_head', static function () {
            $font = get_theme_file_uri('assets/fonts/vazirmatn/vazirmatn-arabic-wght-normal.woff2');
            printf('<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>', esc_url($font));
            $favicon = \JaamStore\Admin\ThemeOptions\StudioPresets::url(jaam_settings('brand')['favicon']);
            if ($favicon) {
                remove_action('wp_head', 'wp_site_icon', 99);
                printf('<link rel="icon" href="%s">', esc_url($favicon));
            } elseif (!has_site_icon()) {
                printf('<link rel="icon" href="%s">', esc_url(get_theme_file_uri('assets/images/favicon.svg')));
            }
        }, 1);
        add_action('wp_enqueue_scripts', static function () {
            wp_enqueue_script_module('jaam-ui', get_theme_file_uri('assets/js/main.js'), [], filemtime(get_theme_file_path('assets/js/main.js')));
            $deps = [];
            foreach (['fonts', 'reset', 'navigation', 'storefront', 'shop', 'compare', 'content', 'orders', 'globals'] as $name) {
                $file = "assets/css/$name.css";
                wp_enqueue_style("jaam-$name", get_theme_file_uri($file), $deps, filemtime(get_theme_file_path($file)));
                $deps = ["jaam-$name"];
            }
        });
    }
}
