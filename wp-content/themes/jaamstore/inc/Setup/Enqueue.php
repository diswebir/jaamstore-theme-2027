<?php
namespace JaamStore\Setup;

use JaamStore\Bootstrap;
use JaamStore\Store\Orders;
use JaamStore\UI\Icons;

final class Enqueue
{
    public static function boot(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'frontend'], 30);
        add_filter('wp_preload_resources', static function (array $resources): array {
            $resources[] = [
                'href' => get_theme_file_uri('assets/fonts/vazirmatn/variable.woff2'),
                'as' => 'font', 'type' => 'font/woff2', 'crossorigin' => 'anonymous',
            ];
            return $resources;
        });
        // Core emits size-specific site icons which can override a later generic link.
        add_action('wp', static function (): void {
            if (!empty(Bootstrap::settings('identity')['favicon'])) remove_action('wp_head', 'wp_site_icon', 99);
        });
        add_action('wp_head', static function (): void {
            $icon = Bootstrap::settings('identity')['favicon'] ?? '';
            if ($icon || !has_site_icon()) {
                $url = $icon ?: get_theme_file_uri('assets/images/favicon.svg');
                echo '<link rel="icon" href="' . esc_url($url) . '">' . "\n";
            }
        }, 101);
        add_action('wp_footer', static function (): void {
            get_template_part('template-parts/ui/dialog');
            get_template_part('template-parts/ui/toast');
        });
    }

    public static function version(string $file): string
    {
        $path = get_theme_file_path($file);
        return is_file($path) ? (string) filemtime($path) : wp_get_theme()->get('Version');
    }

    public static function frontend(): void
    {
        $preview = isset($_POST['jaam_preview']) && current_user_can('manage_options');
        $commerce = function_exists('is_woocommerce') && is_woocommerce();
        $orders = function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page());
        $template = basename((string) get_page_template_slug(get_queried_object_id()), '.php');
        // The capsule category strip styles live with the browsing CSS, so the
        // magazine archives load it too; magazine.js also runs on the FAQ page.
        $magazine = is_home() || is_archive() || (is_singular() && get_post_type() === 'post');
        $styles = [
            'base.bundle' => true,
            'storefront' => is_front_page() || $commerce || $orders || is_search() || is_page(),
            'shop' => $commerce || is_search() || is_home() || is_archive() || in_array($template, ['template-daily-price','template-wishlist','template-categories','template-compare'], true),
            'compare' => $template === 'template-compare',
            'content' => !$commerce && !$orders,
            'orders' => $orders || in_array($template, ['template-account','template-cart','template-checkout','template-tracing'], true),
            'classic.bundle' => true,
        ];
        foreach ($styles as $name => $enabled) {
            if (!$enabled && !$preview) continue;
            $file = "assets/css/$name.css";
            if (!str_ends_with($name, '.bundle')) $file = "assets/css/$name.min.css";
            $name = str_replace('.bundle', '', $name);
            wp_enqueue_style("jaam-$name", get_theme_file_uri($file), [], self::version($file));
        }
        $file = 'assets/js/ui.js';
        wp_enqueue_script('jaam-ui', get_theme_file_uri($file), [], self::version($file), true);
        wp_localize_script('jaam-ui', 'JaamImages', [
            'fallback' => get_theme_file_uri('assets/images/fallbacks/category-tech.png'),
        ]);
        wp_localize_script('jaam-ui', 'JaamRest', [
            'url' => esc_url_raw(rest_url('jaamstore/v1')),
            'nonce' => wp_create_nonce('wp_rest'),
            'mode' => Orders::mode(),
            'cart' => jaam_page_url('cart'),
            'checkout' => jaam_page_url('checkout'),
            'tracing' => jaam_page_url('tracing'),
            'compare' => jaam_page_url('compare'),
            'wishlist' => jaam_page_url('wishlist'),
            'account' => jaam_page_url('my_account'),
            'shop' => function_exists('wc_get_shop_url') ? wc_get_shop_url() : home_url('/'),
        ]);
        wp_localize_script('jaam-ui', 'JaamIcons', [
            'bodies' => Icons::bodies([
                'x', 'check', 'search', 'search-x', 'loader-circle', 'refresh-ccw',
                'trash-2', 'plus', 'minus', 'arrow-right-left', 'arrow-left', 'arrow-right',
                'headset', 'circle-check-big', 'badge-check', 'phone', 'user-round',
                'chevrons-left-right', 'copy', 'clipboard', 'heart', 'shopping-cart',
                'package-check', 'chevron-down', 'chevron-up', 'chevron-left', 'chevron-right',
                'alert-circle', 'grid-2x2', 'list-filter', 'sparkles', 'clock-3',
                'calendar-days', 'external-link', 'corner-down-left', 'info', 'hash', 'eye',
            ]),
        ]);
        // The state engine, the compare picker and the order forms run on every
        // page: header badges, the tray and the toasts must stay in sync anywhere.
        $file = 'assets/js/store.js';
        wp_enqueue_script('jaam-store', get_theme_file_uri($file), ['jaam-ui'], self::version($file), true);
        wp_localize_script('jaam-store', 'JaamShop', ['cart' => jaam_page_url('cart')]);
        // Masthead: live search, mega menu and the mobile drawer run everywhere.
        $file = 'assets/js/navigation.js';
        wp_enqueue_script('jaam-navigation', get_theme_file_uri($file), ['jaam-ui'], self::version($file), true);
        foreach (['compare', 'orders'] as $name) {
            $file = "assets/js/$name.js";
            wp_enqueue_script('jaam-' . $name, get_theme_file_uri($file), ['jaam-ui', 'jaam-store'], self::version($file), true);
        }
        if ($magazine || $template === 'template-faq') {
            $file = 'assets/js/magazine.js';
            wp_enqueue_script('jaam-magazine', get_theme_file_uri($file), ['jaam-ui'], self::version($file), true);
        }
        if (is_front_page() || $commerce || $template === 'template-daily-price') {
            $file = 'assets/js/sliders.js';
            wp_enqueue_script('jaam-sliders', get_theme_file_uri($file), ['jaam-ui'], self::version($file), true);
            if (wp_script_is('wc-add-to-cart', 'registered')) {
                wp_enqueue_script('wc-add-to-cart');
            }
        }
        if (self::trayPage($template)) {
            add_action('wp_footer', static function (): void {
                get_template_part('template-parts/navigation/compare-tray');
            }, 5);
        }
    }

    /** Mirrors the reference shell: front, shop, brand/category archives, wishlist and daily price. */
    private static function trayPage(string $template): bool
    {
        if (is_front_page()) {
            return true;
        }
        if (function_exists('is_shop') && (is_shop() || is_product_category() || is_product_tag())) {
            return true;
        }
        if (function_exists('is_tax') && is_tax('product_brand')) {
            return true;
        }
        return in_array($template, ['template-wishlist', 'template-daily-price', 'template-categories'], true);
    }
}
