<?php
namespace JaamStore\Catalog;
use JaamStore\Bootstrap;
final class ProductAdapter
{
    static function boot()
    {
        add_action('init', static function () {
            if (function_exists('wc_get_product') && Lookup::install()) Rebuild::schedule();
        }, 20);
        add_action(Rebuild::EVENT, [Rebuild::class, 'worker']);
        add_action('jaam_retry_index', [self::class, 'queue']);
        add_action('switch_theme', static function () {
            wp_unschedule_hook(Rebuild::EVENT);
            wp_unschedule_hook('jaam_retry_index');
        });
        add_action('before_delete_post', static function ($id) {
            if (get_post_type($id) === 'product') {
                unset(self::$pending[$id]);
                Mutex::run('product:' . $id, static fn() => Lookup::remove($id));
            }
        });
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
            add_action('woocommerce_' . $event, [self::class, 'queue'], 99);
        }
        add_action(
            'set_object_terms',
            static function ($id, $terms, $tt, $taxonomy) {
                if (
                    in_array($taxonomy, ['product_brand', 'product_cat'], true) ||
                    str_starts_with($taxonomy, 'pa_')
                ) {
                    self::queue($id);
                }
            },
            20,
            4,
        );
        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action(
                $hook,
                static function ($metaId, $id, $key) {
                    if (
                        in_array(
                            $key,
                            [
                                '_thumbnail_id',
                                '_jaam_price_mode',
                                '_jaam_colors',
                                '_jaam_custom_specs',
                                '_jaam_short_name',
                                '_jaam_caption',
                            ],
                            true,
                        )
                    ) {
                        self::queue($id);
                    }
                },
                20,
                3,
            );
        }
        add_action('shutdown', [self::class, 'flush'], 50);
        add_action(
            'before_delete_post',
            function ($id, $post) {
                if (
                    $post->post_type === 'product_variation' &&
                    $post->post_parent &&
                    function_exists('wc_get_product')
                ) {
                    self::queue($post->post_parent);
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
        // Decide per summary, not per request: a page may render several single products.
        add_action('wp', static function () {
            if (!remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30)) return;
            add_action('woocommerce_single_product_summary', static function () {
                global $product;
                if (!$product instanceof \WC_Product) return;
                if (!$product->is_type(['simple','variable']) ||
                    ($product->is_in_stock() && !self::callOnly($product) && self::price($product) > 0)) {
                    woocommerce_template_single_add_to_cart();
                }
            }, 30);
        });
        add_filter(
            'woocommerce_loop_add_to_cart_link',
            function ($html, $product) {
                if (!$product->is_type(['simple','variable'])) return $html;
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
            fn($allowed, $p) => $allowed && (!$p->is_type(['simple','variable','variation']) || (!self::callOnly($p) && self::price($p) > 0)),
            100,
            2,
        );
        add_filter(
            'woocommerce_get_price_html',
            function ($html, $p) {
                if (!$p->is_type(['simple','variable','variation']) || (is_admin() && !wp_doing_ajax())) {
                    return $html;
                }
                if (!$p->is_in_stock()) {
                    return 'ناموجود';
                }
                if (self::callOnly($p)) {
                    return 'استعلام قیمت';
                }
                $price = self::price($p);
                return $price > 0 ? \JaamStore\UI\Money::html($price) : 'استعلام قیمت';
            },
            100,
            2,
        );
        add_action(
            'woocommerce_single_product_summary',
            function () {
                global $product;
                if (!$product || !$product->is_type(['simple','variable'])) {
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
                        \JaamStore\Setup\Enqueue::version('assets/js/variants.js'),
                        true,
                    );
                    // Keep palettes separate when a page renders multiple product forms.
                    $palette = wp_json_encode(AttributeMapper::read($product)['colors'], JSON_HEX_TAG | JSON_HEX_AMP);
                    wp_add_inline_script('jaam-variants', 'window.JaamVariants = window.JaamVariants || {}; window.JaamVariants[' .
                        (int) $product->get_id() . '] = ' . $palette . ';', 'before');
                }
            },
            25,
        );
        add_filter(
            'woocommerce_available_variation',
            function ($data, $parent, $child) {
                if (!is_array($data)) {
                    return $data;
                }
                if (self::callOnly($child)) {
                    $data['display_price'] = $data['display_regular_price'] = 0;
                }
                $data['price_html'] = $child->get_price_html();
                if (!self::callOnly($child) && $child->is_in_stock() && $child->is_on_sale() && (float)$child->get_price()>0) {
                    $data['price_html'] = '<del>'.\JaamStore\UI\Money::html($child->get_regular_price()).'</del> '.$data['price_html'];
                }
                if ($child->is_in_stock() && (self::callOnly($child) || (float) $child->get_price() <= 0)) {
                    $data['availability_html'] = self::callButton();
                    $data['is_purchasable'] = false;
                }
                return $data;
            },
            10,
            3,
        );
    }
    private static function callButton(): string
    {
        $mobile = Storefront::phone();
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
        $id = $product->get_id();
        if (isset(self::$prices[$id])) {
            return self::$prices[$id];
        }
        $min = null;
        foreach (OfferIndex::products($product) as $child) {
            $price = (float) $child->get_price();
            if ($child->is_in_stock() && $price > 0) {
                $min = min($min ?? $price, $price);
            }
        }
        return self::$prices[$id] = $min ?? 0;
    }

    public static function name($product): string
    {
        return get_post_meta($product->get_id(), '_jaam_short_name', true) ?:
            Normalizer::short_name($product->get_name(), true);
    }

    public static function caption($product, array $data): string
    {
        return get_post_meta($product->get_id(), '_jaam_caption', true) ?: self::automaticCaption($data);
    }

    public static function automaticCaption(array $data): string
    {
        $parts = [];
        foreach ($data['capacities'] as $role => $values) {
            if (!$values) {
                continue;
            }
            $labels = array_map(
                static fn($v) => $v % 1024 === 0 ? $v / 1024 . ' ترابایت' : $v . ' گیگابایت',
                $values,
            );
            $parts[] = ($role === 'ram' ? 'رم ' : '') . implode(' / ', $labels);
        }
        return Normalizer::fa(implode(' | ', $parts));
    }
    static function read($p)
    {
        if ($p->is_type('variation')) {
            $parent = wc_get_product($p->get_parent_id());
            if (!$parent) {
                return [];
            }
            $p = $parent;
        }
        $id = $p->get_id();
        $data = AttributeMapper::read($p);
        $meta = fn($key) => get_post_meta($id, '_jaam_' . $key, true);
        $offers = OfferIndex::build($p, $data);
        $available = $offers['available'];
        $price = $offers['price'];
        $canOrder = $available && $price > 0;
        $status = !$available ? 'ناموجود' : ($canOrder ? 'قابل خرید' : 'استعلام قیمت');
        $name = self::name($p);
        $caption = self::caption($p, $data);
        $image = get_the_post_thumbnail_url($id, 'jaam-product-card');
        $fallback = $image ? get_theme_file_uri('assets/images/fallbacks/category-tech.png') : ProductImage::fallback($p);
        $illustrative = !$image;
        $image = $image ?: $fallback;
        return $data +
            compact(
                'id',
                'name',
                'caption',
                'price',
                'available',
                'canOrder',
                'status',
                'image',
                'fallback',
                'illustrative',
            ) + [
                'regular' => $offers['regular'],
                'gallery' => $p->get_gallery_image_ids(),
                'url' => get_permalink($id),
                'summary' => Normalizer::details_summary($data['specs']),
                'warranty' => $meta('warranty'),
                'in_box' => $meta('in_box'),
            ];
    }
    private static array $prices = [];
    private static array $pending = [];
    public static function flush(): void
    {
        foreach (array_keys(self::$pending) as $id) {
            unset(self::$pending[$id]);
            if (get_post_type($id) === 'product' && !self::index($id) && !wp_next_scheduled('jaam_retry_index', [$id])) {
                wp_schedule_single_event(time()+60, 'jaam_retry_index', [$id]);
            }
        }
    }

    public static function queue($id): void
    {
        if ($id instanceof \WC_Product) $id = $id->get_id();
        if (get_post_type($id) === 'product_variation') $id = wp_get_post_parent_id($id);
        if (!$id) return;
        if (function_exists('wc_get_product') && get_post_type($id) === 'product') {
            AttributeMapper::invalidate((int)$id);
            unset(self::$prices[$id]);
            self::$pending[$id] = true;
        }
    }

    static function index($id): bool
    {
        if (is_object($id)) $id = $id->get_id();
        if (get_post_type($id) === 'product_variation') $id = wp_get_post_parent_id($id);
        if (!$id || !Lookup::install()) return false;
        return Mutex::run('product:' . $id, static fn() => self::write((int) $id));
    }

    private static function write(int $id): bool
    {
        $p = wc_get_product($id);
        if (!$p) return false;
        unset(self::$pending[$id], self::$prices[$id]);
        AttributeMapper::invalidate($id);
        // Avoid image fallback, gallery, permalink and UI work while rebuilding the index.
        $data = AttributeMapper::read($p);
        $offers = OfferIndex::build($p, $data);

        $text = implode(' ', [
            $p->get_name(),
            $p->get_sku(),
            implode(' ', $offers['skus']),
            get_post_meta($id, '_jaam_short_name', true),
            get_post_meta($id, '_jaam_caption', true),
            self::automaticCaption($data),
            $data['brand'],
            implode(' ', $data['specs']),
            implode(' ', $data['categories']),
            implode(' ', array_keys($data['colors'])),
        ]);
        $meta = array_intersect_key($data, array_flip(['brand', 'storage', 'ram'])) + [
            'search_index' => Normalizer::normalize($text),
            'can_order' => (int) ($offers['price'] > 0),
            'available' => (int) $offers['available'],
            'price' => (int) round(Normalizer::toman($offers['price'])),
            'image' => (int) has_post_thumbnail($id),
        ];
        return Lookup::write($id, $meta, $offers['rows']);
    }
}
