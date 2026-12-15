<?php
declare(strict_types=1);
namespace JaamStore\Setup;

final class ClassicMode {
    public static function register(): void {
        foreach (['use_block_editor_for_post', 'use_block_editor_for_post_type', 'gutenberg_can_edit_post',
                  'woocommerce_product_editor_enabled', 'use_widgets_block_editor', 'gutenberg_use_widgets_block_editor'] as $hook) {
            add_filter($hook, '__return_false', 100);
        }
        add_filter('tiny_mce_before_init', static function ($options) {
            $options['directionality'] = 'rtl';
            $options['wordpress_adv_hidden'] = false;
            return $options;
        });
        // Native forms and gallery still rely on WooCommerce's classic layout and responsive CSS.
        add_action('wp_enqueue_scripts', static function () {
            foreach (['wp-block-library', 'wp-block-library-theme', 'wc-blocks-style', 'global-styles'] as $handle) {
                wp_dequeue_style($handle);
            }
        }, 100);
    }
}
