<?php
declare(strict_types=1);
namespace JaamStore\Setup;

use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Catalog\AttributeMapper;

/** Emit metadata when no external SEO provider owns the page. */
final class Seo {

	/** Detect whether the theme owns SEO output. */
	public static function enabled(): bool {
		return ! defined( 'WPSEO_VERSION' ) &&
			! defined( 'RANK_MATH_VERSION' ) &&
			! defined( 'AIOSEO_VERSION' ) &&
			! defined( 'SEOPRESS_VERSION' ) &&
			! defined( 'THE_SEO_FRAMEWORK_VERSION' ) &&
			! class_exists( 'WPSEO_Options', false ) &&
			! class_exists( 'WPSEO_Frontend', false ) &&
			! class_exists( 'RankMath', false );
	}
	/** Register the hooks and filters for this service. */
	public static function register(): void {
		add_action(
			'wp',
			static function () {
				if ( ! self::enabled() || is_feed() ) {
					return;
				}
				remove_action( 'wp_head', 'rel_canonical' );
				add_filter( 'document_title_separator', static fn() => '|' );
				add_filter(
					'document_title_parts',
					static function ( $parts ) {
						$name                                        = \JaamStore\Meta::populated( jaam_settings( 'brand' )['name'] ) ?? get_bloginfo( 'name' );
						$parts[ is_front_page() ? 'title' : 'site' ] = $name;
						return $parts;
					}
				);
				add_action( 'wp_head', array( self::class, 'head' ), 4 );
				add_filter(
					'woocommerce_structured_data_type_for_page',
					static fn( $types ) => array_diff( $types, array( 'product', 'breadcrumblist' ) ),
				);
			}
		);
	}
	/**
	 * Print structured data if the theme owns SEO output.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function schema( array $data ): void {
		if ( self::enabled() ) {
			echo '<script type="application/ld+json">',
				wp_json_encode(
					array( '@context' => 'https://schema.org' ) + $data,
					JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
				),
				'</script>';
		}
	}
	/**
	 * Emit breadcrumb schema for the supplied navigation trail.
	 *
	 * @param array<int,array<int,string>> $items
	 */
	public static function crumbs( array $items ): void {
		$rows = array();
		array_unshift( $items, array( __( 'خانه', 'jaamstore' ), home_url( '/' ) ) );
		foreach ( $items as $i => $item ) {
			$row = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => wp_strip_all_tags( $item[0] ),
			);
			if ( $i < count( $items ) - 1 && ! empty( $item[1] ) ) {
				$row['item'] = esc_url_raw( $item[1] );
			}
			$rows[] = $row;
		}
		self::schema(
			array(
				'@type'           => 'BreadcrumbList',
				'itemListElement' => $rows,
			)
		);
	}
	/**
	 * Return a published product or variation without a password barrier.
	 *
	 * @return array<string,mixed>
	 */
	public static function product( \WC_Product $p ): array {
		$data  = array(
			'@type' => 'Product',
			'name'  => $p->get_name(),
			'sku'   => $p->get_sku(),
			'url'   => $p->get_permalink(),
		);
		$brand = AttributeMapper::read( $p )['brand'];
		if ( $brand ) {
			$data['brand'] = array(
				'@type' => 'Brand',
				'name'  => $brand,
			);
		}
		foreach ( array_unique( array_merge( array( $p->get_image_id() ), $p->get_gallery_image_ids() ) ) as $id ) {
			$image = wp_get_attachment_image_url( $id, 'full' );
			if ( $image ) {
				$data['image'][] = $image;
			}
		}
		if (
			get_post_meta( $p->get_id(), '_jaam_price_mode', true ) !== 'inquiry' &&
			( $p instanceof \WC_Product_Variable || (float) $p->get_price() > 0 )
		) {
			$currency = get_woocommerce_currency();
			$factor   = match ( $currency ) {
				'IRT' => 10,
				'IRHT' => 10000,
				'IRHR' => 1000,
				default => 1,
			};
			$offer = array(
				'@type'         => 'Offer',
				'url'           => $data['url'],
				'priceCurrency' => 1 === $factor ? $currency : 'IRR',
				'availability'  =>
					'https://schema.org/' .
					( ! $p->is_in_stock() ? 'OutOfStock' : ( $p->is_on_backorder( 1 ) ? 'BackOrder' : 'InStock' ) ),
			);
			if ( $p instanceof \WC_Product_Variable ) {
				// The cheapest variation may be unavailable or inquiry-only.
				$prices = array();
				foreach ( $p->get_variation_prices( true )['price'] as $id => $amount ) {
					$child = wc_get_product( $id );
					if ( $child && $child->is_in_stock() && $child->is_purchasable() && (float) $amount > 0 ) {
						$prices[] = (float) $amount * $factor;
					}
				}
				if ( ! $prices ) {
					return array_filter( $data, static fn( $v ) => '' !== $v );
				}
				$offer['@type']      = 'AggregateOffer';
				$offer['lowPrice']   = min( $prices );
				$offer['highPrice']  = max( $prices );
				$offer['offerCount'] = count( $prices );
			} else {
				$offer['price'] = wc_get_price_to_display( $p ) * $factor;
			}
			$data['offers'] = $offer;
		}
		return array_filter( $data, static fn( $v ) => '' !== $v );
	}
	/** Print metadata for the current WordPress request. */
	public static function head(): void {
		if (
			! self::enabled() ||
			is_404() ||
			is_search() ||
			is_preview() ||
			( is_singular() && post_password_required() )
		) {
			return;
		}
		$brand   = jaam_settings( 'brand' );
		$contact = jaam_settings( 'contact' );
		$id      = get_queried_object_id();
		$url     = is_singular()
			? wp_get_canonical_url( $id )
			: get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ), false );
		if ( ! $url ) {
			return;
		}
		$url   = remove_query_arg(
			array( 'utm_source', 'utm_medium', 'utm_campaign', 'add-to-cart', '_wpnonce', 'mobile', 'code', 'brand', 'storage', 'ram', 'min', 'max', 'sort', 'available', 'on_sale', 'q', 'article_q', 'daily_tab', 'daily_brand' ),
			$url,
		);
		$logo  = StudioPresets::url( $brand['logo'] );
		$image = is_singular() ? get_the_post_thumbnail_url( $id, 'full' ) : false;
		$text  = \JaamStore\Meta::populated( get_bloginfo( 'description' ) ) ?? $brand['about'];
		$type  = 'website';
		if ( is_front_page() ) {
			self::schema(
				array_filter(
					array(
						'@type'     => 'Store',
						'name'      => $brand['name'],
						'url'       => home_url( '/' ),
						'logo'      => $logo,
						'telephone' => \JaamStore\Meta::populated( $contact['phone'] ) ?? $contact['mobile'],
						'email'     => $contact['email'],
						'address'   => $contact['address'],
					)
				),
			);
		}
		if ( is_singular() ) {
			$post = get_post( $id );
			if ( ! $post ) {
				return;
			}
			$text = \JaamStore\Meta::populated( $post->post_excerpt ) ?? $post->post_content;
			$p    = is_singular( 'product' ) && function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : false;
			if ( is_singular( 'post' ) ) {
				$type = 'article';
				self::schema(
					array_filter(
						array(
							'@type'            => 'Article',
							'headline'         => get_the_title( $id ),
							'image'            => $image,
							'datePublished'    => get_post_time( 'c', true, $post ),
							'dateModified'     => get_post_modified_time( 'c', true, $post ),
							'author'           => array(
								'@type' => 'Person',
								'name'  => get_the_author_meta( 'display_name', (int) $post->post_author ),
							),
							'mainEntityOfPage' => $url,
						)
					),
				);
			} elseif ( $p ) {
				$type  = 'product';
				$data  = self::product( $p );
				$specs = array();
				foreach (
					\JaamStore\Meta::rows( $p->get_meta( '_jaam_custom_specs' ), array( 'title', 'value', 'group' ) )
					as $spec
				) {
					if ( $spec['title'] && $spec['value'] ) {
						$specs[] = $spec['title'] . ': ' . $spec['value'];
					}
				}
				$text =
					\JaamStore\Meta::populated( $p->get_short_description() ) ??
					implode(
						'، ',
						array_filter(
							array(
								$p->get_name(),
								$data['brand']['name'] ?? '',
								implode( '، ', $specs ),
								$p->get_sku(),
								$p->get_description(),
							)
						),
					);
				self::schema( $data );
			}
		} elseif ( is_archive() ) {
			$text = \JaamStore\Meta::populated( get_the_archive_description() ) ?? $text;
		}
		$title = html_entity_decode( wp_get_document_title(), ENT_QUOTES, 'UTF-8' );
		$desc  = \JaamStore\Meta::populated( wp_html_excerpt( wp_strip_all_tags( strip_shortcodes( $text ), true ), 160, '…' ) ) ?? $title;
		printf(
			'<link rel="canonical" href="%s"><meta name="description" content="%s">',
			esc_url( $url ),
			esc_attr( $desc ),
		);
		foreach (
			array_filter(
				array(
					'locale'      => 'fa_IR',
					'type'        => $type,
					'title'       => $title,
					'description' => $desc,
					'url'         => $url,
					'site_name'   => $brand['name'],
					'image'       => $image ? $image : $logo,
				)
			)
			as $key => $value
		) {
			printf( '<meta property="og:%s" content="%s">', esc_attr( $key ), esc_attr( $value ) );
		}
	}
}
