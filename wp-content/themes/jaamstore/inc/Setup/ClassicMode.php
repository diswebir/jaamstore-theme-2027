<?php
namespace JaamStore\Setup;
final class ClassicMode
{
    static function boot()
    {
        foreach (
            [
                'use_block_editor_for_post',
                'use_block_editor_for_post_type',
                'gutenberg_can_edit_post',
                'gutenberg_can_edit_post_type',
                'woocommerce_product_editor_enabled',
                'use_widgets_block_editor',
                'gutenberg_use_widgets_block_editor',
            ]
            as $filter
        ) {
            add_filter($filter, '__return_false', 100);
        }
        add_filter(
            'mce_external_plugins',
            fn($plugins) => $plugins + ['jaam_table' => get_theme_file_uri('assets/js/editor-table.js')],
        );
        add_filter('mce_buttons_2', fn($buttons) => [...$buttons, 'jaam_table']);
        add_filter('pre_option_woocommerce_feature_product_block_editor_enabled', fn() => 'no');
        add_filter(
            'tiny_mce_before_init',
            fn($cfg) => array_merge($cfg, ['wordpress_adv_hidden' => false, 'directionality' => 'rtl']),
        );
        add_action(
            'after_setup_theme',
            function () {
                remove_theme_support('widgets-block-editor');
                add_editor_style('assets/css/editor-style.css');
            },
            100,
        );
        // Core may add global styles again while printing late block assets.
        foreach (['wp_enqueue_scripts', 'wp_print_styles', 'wp_footer'] as $hook) {
            add_action($hook, [self::class, 'removeBlockStyles'], $hook === 'wp_footer' ? 19 : 999);
        }
    }

    public static function removeBlockStyles(): void
    {
        if (is_admin()) return;
        foreach (['wp-block-library', 'wp-block-library-theme', 'wc-blocks-style', 'global-styles', 'classic-theme-styles'] as $handle) {
            wp_dequeue_style($handle);
        }
    }
}
