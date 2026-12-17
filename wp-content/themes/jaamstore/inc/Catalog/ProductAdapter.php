<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

use JaamStore\Meta;

/** Convert WooCommerce products to storefront offers and cards. */
final class ProductAdapter {

    /** Register the hooks and filters for this service. */
    public static function register(): void {
        foreach ( array( 'woocommerce_is_purchasable', 'woocommerce_variation_is_purchasable' ) as $hook ) {
            add_filter(
                $hook,
                static fn( $allowed, $product ) => $allowed &&
                    ! self::forced( $product ) &&
                    ( $product->is_type( 'variable' ) || (float) $product->get_price() > 0 ),
                20,
                2,
            );
        }
        add_filter(
            'woocommerce_get_price_html',
            static function ( $html, $product ) {
                if (
                    ( is_admin() && ! wp_doing_ajax() ) ||
                    ! $product->is_type( array( 'simple', 'variable', 'variation' ) )
                ) {
                    return $html;
                }
                return self::priceHtml( self::offer( $product ) );
            },
            20,
            2,
        );
        add_filter(
            'woocommerce_available_variation',
            static function ( $data, $parent, $variation ) {
                if ( ! $data ) {
                    return $data;
                }
                $offer              = self::offer( $variation );
                $data['price_html'] = self::priceHtml( $offer );
                if ( ! $offer['canOrder'] ) {
                    $data['is_purchasable'] = false;
                    $data['display_price']  = $data['display_regular_price'] = 0;
                }
                return $data;
            },
            20,
            3,
        );
        add_action(
            'woocommerce_single_product_summary',
            static function () {
                global $product;
                if ( ! ( $product instanceof \WC_Product ) ) {
                    return;
                }
                $data = self::card( $product );
                get_template_part( 'template-parts/ui/product-summary', null, $data );
            },
            12,
        );
        add_action(
            'wp_enqueue_scripts',
            static function () {
                if ( is_singular( 'product' ) && function_exists( 'wc_get_product' ) ) {
                    wp_enqueue_script_module(
                        'jaam-variations',
                        get_theme_file_uri( 'assets/js/variations.js' ),
                        array(),
                        filemtime( get_theme_file_path( 'assets/js/variations.js' ) ),
                    );
                }
            }
        );
        add_action(
            'woocommerce_after_shop_loop',
            static function () {
                $brand = jaam_settings( 'brand' );
                if ( $brand['show_note'] && $brand['note'] ) {
                    printf( '<p class="catalog-note">%s</p>', esc_html( $brand['note'] ) );
                }
            }
        );
        add_action(
            'woocommerce_shop_loop_item_title',
            static function () {
                global $product;
                if ( ! ( $product instanceof \WC_Product ) ) {
                    return;
                }
                $data = self::card( $product );
                echo '<h2 class="woocommerce-loop-product__title">', esc_html( $data['title'] ), '</h2>';
                if ( $data['caption'] ) {
                    echo '<small>', esc_html( $data['caption'] ), '</small>';
                }
                echo '<span class="swatches">';
                foreach ( $data['colors'] as $item ) {
                    printf(
                        '<span title="%s" style="background-color:%s"></span>',
                        esc_attr( $item['title'] ),
                        esc_attr( sanitize_hex_color( $item['color'] ) ),
                    );
                }
                echo '</span>';
            }
        );
        add_action(
            'wp',
            static function () {
                if ( is_admin() ) {
                    return;
                }
                remove_action( 'woocommerce_shop_loop_item_title', 'woocommerce_template_loop_product_title', 10 );
                if ( is_singular( 'product' ) ) {
                    remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_title', 5 );
                    add_action(
                        'woocommerce_single_product_summary',
                        static function () {
                            echo '<h1 class="product_title entry-title">',
                            esc_html(
                                Meta::text(
                                    get_post_meta( get_queried_object_id(), '_jaam_short_name', true ),
                                ) ?:
                                Normalizer::short_name( get_the_title() ),
                            ),
                            '</h1>';
                        },
                        5,
                    );
                }
            }
        );
        add_filter(
            'woocommerce_product_tabs',
            static function ( $tabs ) {
                global $product;
                if ( ! ( $product instanceof \WC_Product ) ) {
                    return $tabs;
                }
                $data = self::card( $product );
                if ( $data['groups'] || $data['warranty'] || $data['in_box'] ) {
                    $tabs['jaam_specs'] = array(
                        'title'    => __( 'مشخصات فنی', 'jaamstore' ),
                        'priority' => 15,
                        'callback' => static function () use ( $data ) {
                            get_template_part( 'template-parts/ui/specs', null, $data );
                        },
                    );
                }
                return $tabs;
            }
        );
    }

    private static function forced( \WC_Product $product ): bool {
        $id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
        return get_post_meta( $id, '_jaam_price_mode', true ) === 'inquiry';
    }

    /**
     * Resolve stock, pricing and orderability for the displayed product.
     *
     * @return array{regular:int,price:int,inStock:bool,canOrder:bool,mode:string}
     */
    public static function offer( \WC_Product $product ): array {
        $stock  = $product->is_in_stock();
        $price  = 0;
        $priced = $product;
        if ( $stock && ! self::forced( $product ) ) {
            if ( $product->is_type( 'variable' ) ) {
                // WooCommerce sorts the active variation prices in ascending order.
                /** @var \WC_Product_Variable $variable */
                $variable = $product;
                foreach ( $variable->get_variation_prices( false )['price'] as $id => $amount ) {
                    if ( (float) $amount <= 0 ) {
                        continue;
                    }
                    $child = wc_get_product( $id );
                    if ( $child && $child->is_in_stock() && $child->is_purchasable() ) {
                        $price  = (float) $amount;
                        $priced = $child;
                        break;
                    }
                }
            } elseif ( $product->is_purchasable() ) {
                $price = (float) $product->get_price();
            }
        }
        $toman   = (int) round( $price / ( get_woocommerce_currency() === 'IRR' ? 10 : 1 ) );
        $regular = $price ? (float) $priced->get_regular_price() : 0;
        return array(
            'regular'  => $regular > $price ? (int) round( $regular / ( get_woocommerce_currency() === 'IRR' ? 10 : 1 ) ) : 0,
            'price'    => max( 0, $toman ),
            'inStock'  => $stock,
            'canOrder' => $toman > 0,
            'mode'     => ! $stock ? 'unavailable' : ( $toman > 0 ? 'buy' : 'inquiry' ),
        );
    }

    /**
     * @param array<string,mixed> $offer
     */
    private static function priceHtml( array $offer ): string {
        if ( ! $offer['inStock'] ) {
            return esc_html__( 'ناموجود', 'jaamstore' );
        }
        if ( ! $offer['canOrder'] ) {
            return esc_html__( 'استعلام قیمت', 'jaamstore' );
        }
        $previous = $offer['regular'] ? '<del>' . Normalizer::fa( number_format( $offer['regular'], 0, '', '٬' ) ) . '</del> ' : '';
        return $previous . '<span class="money">' .
            Normalizer::fa( number_format( $offer['price'], 0, '', '٬' ) ) .
            ' <small>' . esc_html__( 'تومان', 'jaamstore' ) . '</small></span>';
        }

    /**
     * Build the product card payload shared by templates and REST.
     *
     * @return array<string,mixed>
     */
    public static function card( \WC_Product $product ): array {
        $attributes = AttributeMapper::read( $product );
        $image      = wp_get_attachment_image_url( (int) $product->get_image_id(), 'jaam-product-card' );
        $caption    = implode(
            ' | ',
            array_filter( array( $attributes['storage'], $attributes['ram'] ? 'رم ' . $attributes['ram'] : '' ) ),
        );
        return $attributes +
            self::offer( $product ) + array(
                'id'              => $product->get_id(),
                'slug'            => $product->get_slug(),
                'url'             => $product->get_permalink(),
                'image'           => $image ?: ProductImages::fallback( $product->get_id() ),
                'imageIsOriginal' => (bool) $image,
                'name'            => $product->get_name(),
                'title'           =>
                    Meta::text( $product->get_meta( '_jaam_short_name' ) ) ?:
                    Normalizer::short_name( $product->get_name() ),
                'caption'         => Meta::text( $product->get_meta( '_jaam_caption' ) ) ?: Normalizer::fa( $caption ),
                'summary'         => Normalizer::details_summary( $attributes ),
                'warranty'        => Meta::text( $product->get_meta( '_jaam_warranty' ) ),
                'in_box'          => Meta::text( $product->get_meta( '_jaam_in_box' ) ),
            );
        }
}
