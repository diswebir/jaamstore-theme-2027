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
            if (!is_product()) {
                return;
            }
            if (remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_title', 5)) {
                add_action(
                    'woocommerce_single_product_summary',
                    static function () {
                        global $product;
                        echo '<h1 class="product_title entry-title">',
                            esc_html(ProductAdapter::name($product)),
                            '</h1>';
                    },
                    5,
                );
            }
            add_action(
                'woocommerce_single_product_summary',
                static function () {
                    global $product;
                    $data = AttributeMapper::read($product);
                    get_template_part('template-parts/catalog/features', null, [
                        'caption' => ProductAdapter::caption($product, $data),
                        'summary' => Normalizer::details_summary($data['specs']),
                    ]);
                },
                18,
            );
            add_filter('woocommerce_product_tabs', [self::class, 'tabs'], 20);
        });
    }

    public static function tabs(array $tabs): array
    {
        global $product;
        if (!($product instanceof \WC_Product)) {
            return $tabs;
        }
        $groups = AttributeMapper::read($product)['groups'];
        $other = 'سایر مشخصات';
        if ($product->has_weight()) {
            $groups[$other]['وزن کالا'] = wc_format_weight($product->get_weight());
        }
        if ($product->has_dimensions()) {
            $groups[$other]['ابعاد کالا'] = wc_format_dimensions($product->get_dimensions(false));
        }
        foreach (['warranty' => 'گارانتی', 'in_box' => 'اقلام همراه'] as $key => $label) {
            $value = get_post_meta($product->get_id(), '_jaam_' . $key, true);
            if ($value !== '') {
                $groups[$other][$label] = $value;
            }
        }
        if (!$groups) {
            return $tabs;
        }
        $tabs['additional_information'] = [
            'title' => 'مشخصات فنی',
            'priority' => 20,
            'callback' => static function () use ($groups, $product) {
                get_template_part('template-parts/catalog/specs', null, [
                    'groups' => $groups,
                    'name' => ProductAdapter::name($product),
                ]);
            },
        ];
        return $tabs;
    }
}
