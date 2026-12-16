<?php
namespace JaamStore\Setup;

use JaamStore\Bootstrap;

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
        $styles = [
            'base.bundle' => true,
            'storefront' => is_front_page() || $commerce || $orders || is_search() || is_page(),
            'shop' => $commerce || is_search() || in_array($template, ['template-daily-price','template-wishlist','template-categories','template-compare'], true),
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
        if (is_front_page() || $commerce || $template === 'template-daily-price') {
            foreach (['store','sliders'] as $name) {
                $file = "assets/js/$name.js";
                wp_enqueue_script('jaam-'.$name,get_theme_file_uri($file),['jaam-ui'],self::version($file),true);
            }
            if (wp_script_is('wc-add-to-cart','registered')) wp_enqueue_script('wc-add-to-cart');
            wp_localize_script('jaam-store','JaamShop',['cart'=>jaam_page_url('cart')]);
        }
        $file = 'assets/js/ui.js';
        wp_enqueue_script('jaam-ui', get_theme_file_uri($file), [], self::version($file), true);
        wp_localize_script('jaam-ui', 'JaamImages', [
            'fallback' => get_theme_file_uri('assets/images/fallbacks/category-tech.png'),
        ]);
    }
}
