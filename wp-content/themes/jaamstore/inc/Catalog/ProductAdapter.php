<?php
namespace JaamStore\Catalog;
use JaamStore\Bootstrap;
final class ProductAdapter
{
    static function boot()
    {
        foreach (
            [
                'new_product',
                'update_product',
                'new_product_variation',
                'update_product_variation',
                'product_set_stock',
                'variation_set_stock',
                'variation_set_stock_status',
                'product_set_stock_status',
            ]
            as $event
        ) {
            add_action('woocommerce_' . $event, [self::class, 'index'], 99);
        }
        add_action(
            'before_delete_post',
            function ($id, $post) {
                if (
                    $post->post_type === 'product_variation' &&
                    $post->post_parent &&
                    function_exists('wc_get_product')
                ) {
                    add_action('shutdown', fn() => self::index($post->post_parent));
                }
            },
            10,
            2,
        );
        add_action(
            'woocommerce_after_shop_loop_item_title',
            function () {
                global $product;
                if ($product) {
                    get_template_part('template-parts/ui/swatches', null, [
                        'colors' => AttributeMapper::read($product)['colors'],
                    ]);
                }
            },
            12,
        );
        add_action('woocommerce_before_single_product', function () {
            global $product;
            if (!$product) {
                return;
            }
            if (!$product->is_in_stock() || self::callOnly($product) || self::price($product) <= 0) {
                remove_action(
                    'woocommerce_single_product_summary',
                    'woocommerce_template_single_add_to_cart',
                    30,
                );
            }
        });
        add_filter(
            'woocommerce_loop_add_to_cart_link',
            function ($html, $product) {
                if (!$product->is_in_stock()) {
                    return '';
                }
                return self::callOnly($product) || self::price($product) <= 0 ? self::callButton() : $html;
            },
            20,
            2,
        );
        add_filter(
            'woocommerce_is_purchasable',
            fn($allowed, $p) => $allowed && !self::callOnly($p) && (float) $p->get_price() > 0,
            100,
            2,
        );
        add_filter(
            'woocommerce_get_price_html',
            function ($html, $p) {
                if (is_admin() && !wp_doing_ajax()) {
                    return $html;
                }
                if (!$p->is_in_stock()) {
                    return 'ناموجود';
                }
                if (self::callOnly($p)) {
                    return 'استعلام قیمت';
                }
                $price = self::price($p);
                return $price > 0
                    ? Normalizer::fa(number_format(Normalizer::toman($price), 0, '', '٬')) .
                            ' <small>تومان</small>'
                    : 'استعلام قیمت';
            },
            100,
            2,
        );
        add_action(
            'woocommerce_single_product_summary',
            function () {
                global $product;
                if (!$product) {
                    return;
                }
                if ($product->is_in_stock() && (self::callOnly($product) || self::price($product) <= 0)) {
                    echo self::callButton();
                    return;
                }
                if ($product->is_type('variable')) {
                    wp_enqueue_script(
                        'jaam-variants',
                        get_theme_file_uri('assets/js/variants.js'),
                        ['wc-add-to-cart-variation'],
                        '1.0.0',
                        true,
                    );
                }
            },
            25,
        );
        add_filter(
            'woocommerce_available_variation',
            function ($data, $parent, $child) {
                if (self::callOnly($child)) {
                    $data['display_price'] = $data['display_regular_price'] = 0;
                }
                $data['price_html'] = $child->get_price_html();
                return $data;
            },
            10,
            3,
        );
    }
    private static function callButton(): string
    {
        $mobile = Normalizer::digits(Bootstrap::settings('contact')['mobile']);
        $number = preg_replace('/[^0-9+]/', '', $mobile);
        return $number
            ? '<a class="button yellow" href="tel:' . esc_attr($number) . '">استعلام از فروشگاه</a>'
            : '';
    }
    static function callOnly($p)
    {
        return get_post_meta(
            $p->is_type('variation') ? $p->get_parent_id() : $p->get_id(),
            '_jaam_price_mode',
            true,
        ) === 'call';
    }
    static function price($product)
    {
        if (!$product->is_type('variable')) {
            return (float) $product->get_price();
        }
        $prices = [];
        foreach ($product->get_children() as $id) {
            $child = wc_get_product($id);
            if (
                $child &&
                $child->get_status() === 'publish' &&
                $child->is_in_stock() &&
                (float) $child->get_price() > 0
            ) {
                $prices[] = (float) $child->get_price();
            }
        }
        return $prices ? min($prices) : 0;
    }
    static function read($p)
    {
        $id = $p->get_id();
        $data = AttributeMapper::read($p);
        $meta = fn($key) => get_post_meta($id, '_jaam_' . $key, true);
        $available = $p->is_in_stock();
        $price = self::callOnly($p) ? 0 : self::price($p);
        $canOrder = $available && $price > 0;
        $status = !$available ? 'ناموجود' : ($canOrder ? 'قابل خرید' : 'استعلام قیمت');
        $name = $meta('short_name') ?: Normalizer::short_name($p->get_name());
        $caption =
            $meta('caption') ?:
            Normalizer::fa(
                implode(
                    ' | ',
                    array_filter([
                        $data['storage'] ? $data['storage'] . ' گیگابایت' : '',
                        $data['ram'] ? 'رم ' . $data['ram'] . ' گیگابایت' : '',
                    ]),
                ),
            );
        $image = get_the_post_thumbnail_url($id, 'jaam-product-card');
        if (!$image) {
            foreach ($p->get_category_ids() as $cat) {
                $image = get_term_meta($cat, '_jaam_fallback_img', true);
                if ($image) {
                    break;
                }
            }
        }
        return $data +
            compact('id', 'name', 'caption', 'price', 'available', 'canOrder', 'status', 'image') + [
                'gallery' => $p->get_gallery_image_ids(),
                'url' => get_permalink($id),
                'summary' => Normalizer::details_summary($data['specs']),
                'warranty' => $meta('warranty'),
                'in_box' => $meta('in_box'),
            ];
    }
    static function index($id)
    {
        $p = is_object($id) ? $id : wc_get_product($id);
        if (!$p) {
            return;
        }
        if ($p->is_type('variation')) {
            $id = $p->get_parent_id();
            if (!$id || !($p = wc_get_product($id))) {
                return;
            }
        }
        $id = $p->get_id();
        $data = self::read($p);
        $text = implode(' ', [
            $p->get_name(),
            $p->get_sku(),
            $data['name'],
            $data['caption'],
            $data['brand'],
            implode(' ', $data['specs']),
            implode(' ', $data['categories']),
            implode(' ', array_keys($data['colors'])),
        ]);
        $meta = array_intersect_key($data, array_flip(['brand', 'storage', 'ram'])) + [
            'search_index' => Normalizer::normalize($text),
            'can_order' => (int) $data['canOrder'],
            'available' => (int) $data['available'],
            'price' => Normalizer::toman($data['price']),
            'image' => (int) has_post_thumbnail($id),
        ];
        foreach ($meta as $key => $value) {
            update_post_meta($id, '_jaam_' . $key, $value);
        }
        delete_transient('jaam_counts');
    }
}
