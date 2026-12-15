<?php
namespace JaamStore\Setup;

use JaamStore\Bootstrap;

final class Enqueue
{
    // Preserve the reference import order: general rules follow the six modules.
    private const STYLES = ['reset', 'fonts', 'navigation', 'storefront', 'shop', 'compare',
        'content', 'orders', 'globals', 'classic'];

    public static function boot(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'frontend']);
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
        $dependencies = [];
        foreach (self::STYLES as $name) {
            $file = "assets/css/$name.css";
            wp_enqueue_style("jaam-$name", get_theme_file_uri($file), $dependencies, self::version($file));
            $dependencies = ["jaam-$name"];
        }
        $file = 'assets/js/ui.js';
        wp_enqueue_script('jaam-ui', get_theme_file_uri($file), [], self::version($file), true);
    }
}
