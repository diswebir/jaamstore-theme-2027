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
					( $product instanceof \WC_Product ) &&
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
					! ( $product instanceof \WC_Product ) ||
					! $product->is_type( array( 'simple', 'variable', 'variation' ) )
				) {
					return $html;
				}
				return self::price_html( self::offer( $product ) );
			},
			20,
			2,
		);
		add_filter(
			'woocommerce_available_variation',
			static function ( $data, $parent_product, $variation ) {
				if ( ! $data || ! ( $variation instanceof \WC_Product ) ) {
					return $data;
				}
				$offer                    = self::offer( $variation );
				$data['price_html']       = self::price_html( $offer );
				$stock_info               = Storefront::stock_info( $variation );
				$data['jaam_stock_tone']  = ! $stock_info['in_stock'] ? 'out' : ( $stock_info['is_low'] ? 'low' : 'ok' );
				$data['jaam_stock_qty']   = $stock_info['managed'] ? $stock_info['qty'] : null;
				$data['jaam_stock_label'] = $stock_info['managed']
					? sprintf(
						/* translators: %s: variation stock count */
						$stock_info['is_low'] ? __( 'تنها %s عدد', 'jaamstore' ) : __( '%s عدد در انبار', 'jaamstore' ),
						Normalizer::fa( (string) $stock_info['qty'] )
					)
					: $stock_info['label'];
				$data['jaam_discount'] = Storefront::discount_percent( $variation, (int) $offer['regular'], (int) $offer['price'] );
				if ( ! $offer['canOrder'] ) {
					$data['is_purchasable']        = false;
					$data['display_price']         = 0;
					$data['display_regular_price'] = 0;
					if ( 'inquiry' === $offer['mode'] ) {
						$data['jaam_stock_tone']  = 'inq';
						$data['jaam_stock_label'] = __( 'نیاز به استعلام', 'jaamstore' );
					}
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
						\JaamStore\Setup\Enqueue::asset_ver( 'assets/js/variations.js' ),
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
								\JaamStore\Meta::populated(
									Meta::text(
										get_post_meta( get_queried_object_id(), '_jaam_short_name', true ),
									)
								) ??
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
				// WooCommerce sorts the active variation prices in ascending order (tax-display aligned with Seo.php).
				/** @var \WC_Product_Variable $variable */
				$variable = $product;
				$prices   = $variable->get_variation_prices( true )['price'];
				if ( $prices && function_exists( '_prime_post_caches' ) ) {
					_prime_post_caches( array_map( 'intval', array_keys( $prices ) ), false, true );
				}
				foreach ( $prices as $id => $amount ) {
					if ( (float) $amount <= 0 ) {
						continue;
					}
					$child = wc_get_product( $id );
					if ( ( $child instanceof \WC_Product ) && $child->is_in_stock() && $child->is_purchasable() ) {
						$price  = (float) $amount;
						$priced = $child;
						break;
					}
				}
			} elseif ( $product->is_purchasable() ) {
				$price = function_exists( 'wc_get_price_to_display' ) ? (float) wc_get_price_to_display( $product ) : (float) $product->get_price();
			}
		}
		$toman   = \JaamStore\Wallet\Wallet::toman_from_wc( $price );
		$regular = 0.0;
		if ( $price > 0 ) {
			$raw_regular = (float) $priced->get_regular_price();
			$regular     = ( $raw_regular > 0 && function_exists( 'wc_get_price_to_display' ) )
				? (float) wc_get_price_to_display( $priced, array( 'price' => $raw_regular ) )
				: $raw_regular;
		}
		return array(
			'regular'  => $regular > $price ? \JaamStore\Wallet\Wallet::toman_from_wc( $regular ) : 0,
			'price'    => max( 0, $toman ),
			'inStock'  => $stock,
			'canOrder' => $toman > 0,
			'mode'     => ! $stock ? 'unavailable' : ( $toman > 0 ? 'buy' : 'inquiry' ),
		);
	}

	/**
	 * @param array<string,mixed> $offer
	 */
	private static function price_html( array $offer ): string {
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
	 * Keep only colors backed by at least one active, in-stock, purchasable variation when a product is buyable.
	 * Inquiry and out-of-stock products retain the full list of attribute colors.
	 *
	 * @param array<int,array<string,string>> $colors
	 * @return array<int,array<string,string>>
	 */
	private static function available_colors( \WC_Product $product, string $color_key, array $colors, string $mode ): array {
		if ( 'buy' !== $mode || ! $product->is_type( 'variable' ) || '' === $color_key || ! $colors ) {
			return $colors;
		}
		/** @var \WC_Product_Variable $product */
		$has_variation_color = false;
		$has_wildcard        = false;
		$allowed_names       = array();
		$allowed_slugs       = array();
		$tax                 = taxonomy_exists( $color_key ) ? $color_key : '';
		$child_ids           = array_values( array_map( 'intval', $product->get_children() ) );
		if ( $child_ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $child_ids, false, true );
		}
		foreach ( $child_ids as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! ( $variation instanceof \WC_Product ) || 'publish' !== $variation->get_status() ) {
				continue;
			}
			$v_attrs = $variation->get_attributes();
			if ( ! array_key_exists( $color_key, $v_attrs ) ) {
				continue;
			}
			$has_variation_color = true;
			if ( ! $variation->is_in_stock() || ! $variation->is_purchasable() || (float) $variation->get_price() <= 0 ) {
				continue;
			}
			$raw_val = trim( (string) $v_attrs[ $color_key ] );
			if ( '' === $raw_val ) {
				$has_wildcard = true;
				break;
			}
			$decoded                                        = rawurldecode( $raw_val );
			$allowed_slugs[ strtolower( $raw_val ) ]        = true;
			$allowed_slugs[ strtolower( $decoded ) ]        = true;
			$allowed_names[ Normalizer::lower( $decoded ) ] = true;
			if ( '' !== $tax ) {
				$term = get_term_by( 'slug', $raw_val, $tax );
				if ( ! ( $term instanceof \WP_Term ) && $decoded !== $raw_val ) {
					$term = get_term_by( 'slug', $decoded, $tax );
				}
				if ( $term instanceof \WP_Term ) {
					$allowed_names[ Normalizer::lower( trim( $term->name ) ) ]  = true;
					$allowed_slugs[ strtolower( rawurldecode( $term->slug ) ) ] = true;
				}
			}
		}
		if ( ! $has_variation_color || $has_wildcard ) {
			return $colors;
		}
		$filtered = array();
		foreach ( $colors as $item ) {
			$title = trim( (string) ( $item['title'] ?? '' ) );
			if ( '' === $title ) {
				continue;
			}
			$norm_title = Normalizer::lower( $title );
			$slug_title = strtolower( rawurldecode( sanitize_title( $title ) ) );
			if ( isset( $allowed_names[ $norm_title ] ) || isset( $allowed_slugs[ $slug_title ] ) ) {
				$filtered[] = $item;
			}
		}
		return $filtered;
	}

	/**
	 * Build the product card payload shared by templates and REST.
	 *
	 * @return array<string,mixed>
	 */
	public static function card( \WC_Product $product ): array {
		$attributes           = AttributeMapper::read( $product );
		$offer                = self::offer( $product );
		$all_colors           = is_array( $attributes['colors'] ?? null ) ? $attributes['colors'] : array();
		$attributes['colors'] = self::available_colors( $product, (string) ( $attributes['color_key'] ?? '' ), $all_colors, (string) $offer['mode'] );
		$image                = wp_get_attachment_image_url( (int) $product->get_image_id(), 'jaam-product-card' );
		$ram                  = trim( (string) $attributes['ram'] );
		$ram_label            = '' !== $ram ? ( 1 === preg_match( '/^(?:رم|ram)(?:\s|$)/iu', $ram ) ? $ram : 'رم ' . $ram ) : '';
		$caption              = implode(
			' | ',
			array_filter( array( $attributes['storage'], $ram_label ) ),
		);
		return $attributes +
			$offer + array(
				'all_colors'      => $all_colors,
				'id'              => $product->get_id(),
				'slug'            => $product->get_slug(),
				'url'             => $product->get_permalink(),
				'image'           => $image ? $image : ProductImages::fallback( $product->get_id() ),
				'imageIsOriginal' => (bool) $image,
				'name'            => $product->get_name(),
				'title'           =>
					\JaamStore\Meta::populated( Meta::text( $product->get_meta( '_jaam_short_name' ) ) ) ??
					Normalizer::short_name( $product->get_name() ),
				'caption'         => \JaamStore\Meta::populated( Meta::text( $product->get_meta( '_jaam_caption' ) ) ) ?? Normalizer::fa( $caption ),
				'summary'         => Normalizer::details_summary( $attributes ),
				'warranty'        => Meta::text( $product->get_meta( '_jaam_warranty' ) ),
				'in_box'          => Meta::text( $product->get_meta( '_jaam_in_box' ) ),
			);
	}
}
