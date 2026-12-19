<?php
namespace JaamStore\Catalog;

/** Bridge the catalog data to classic WooCommerce templates without changing stored product names. */
final class Presentation
{
    public static function boot(): void
    {
        add_action('wp', static function () {
            if (!function_exists('is_woocommerce') || !is_woocommerce()) {
                return;
            }
            if (
                remove_action(
                    'woocommerce_shop_loop_item_title',
                    'woocommerce_template_loop_product_title',
                    10,
                )
            ) {
                add_action(
                    'woocommerce_shop_loop_item_title',
                    static function () {
                        global $product;
                        if (!($product instanceof \WC_Product)) {
                            return;
                        }
                        $name = ProductAdapter::name($product);
                        echo '<h2 class="woocommerce-loop-product__title">', esc_html($name), '</h2>';
                        $caption = ProductAdapter::caption($product, AttributeMapper::read($product));
                        if ($caption !== '') {
                            echo '<p class="detail-caption">', esc_html($caption), '</p>';
                        }
                    },
                    10,
                );
            }
            // Single product markup and tabs are rendered by woocommerce/single-product.php.
        });
    }
}
