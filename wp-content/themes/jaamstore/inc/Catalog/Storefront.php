<?php
declare(strict_types=1);
namespace JaamStore\Catalog;
use JaamStore\Meta;
use JaamStore\UI\Icons;
use JaamStore\Admin\ThemeOptions\StudioPresets;

/** Supply shared catalog template data and actions. */
final class Storefront {

	/** Read a sanitized scalar catalog query parameter. */
	public static function input( string $key ): string {
		return \JaamStore\PublicQuery::text( $key );
	}
	/**
	 * Read selected public attribute filters.
	 *
	 * @return array<string,int>
	 */
	public static function attributes(): array {
		$values = array();
		foreach ( jaam_settings( 'shop' )['filters'] as $key ) {
			$id = absint( self::input( 'facet_' . $key ) );
			if ( $id && taxonomy_exists( $key ) ) {
				$values[ $key ] = $id;
			}
		}
		return $values;
	}
	/** Resolve category artwork for the storefront. */
	public static function art( int $id ): string {
		return \JaamStore\Meta::populated( StudioPresets::url( Meta::text( get_term_meta( $id, '_jaam_cat_art', true ) ) ) ) ??
			(string) wp_get_attachment_image_url(
				absint( Meta::text( get_term_meta( $id, 'thumbnail_id', true ) ) ),
				'medium',
			);
	}
	/**
	 * Classify a brand label, slug or title into a priority bucket.
	 */
	public static function brand_group_from_text( string $text ): string {
		$norm = strtr(
			Normalizer::lower( rawurldecode( $text ) ),
			array(
				'ي' => 'ی',
				'ى' => 'ی',
				'ك' => 'ک',
			)
		);
		if ( 1 === preg_match( '/(?:apple|iphone|آیفون|ایفون|آیفن|ایفن|اپل)/iu', $norm ) ) {
			return 'apple';
		}
		if ( 1 === preg_match( '/(?:samsung|galaxy|سامسونگ|گلکسی)/iu', $norm ) ) {
			return 'samsung';
		}
		if ( 1 === preg_match( '/(?:xiaomi|redmi|poco|شیائومی|شیایومی|شیاومی|ردمی|پوکو)/iu', $norm ) ) {
			return 'xiaomi';
		}
		return 'other';
	}

	/**
	 * Resolve a brand category slug or label to a minimal inline logo key.
	 */
	public static function brand_mark_key( string $text ): string {
		$group = self::brand_group_from_text( $text );
		if ( 'other' !== $group ) {
			return $group;
		}
		$norm = strtr(
			Normalizer::lower( rawurldecode( $text ) ),
			array(
				'ي' => 'ی',
				'ى' => 'ی',
				'ك' => 'ک',
			)
		);
		if ( 1 === preg_match( '/(?:motorola|\bmoto\b|موتورولا)/iu', $norm ) ) {
			return 'motorola';
		}
		if ( 1 === preg_match( '/(?:honor|هانر|آنر|انر)/iu', $norm ) ) {
			return 'honor';
		}
		if ( 1 === preg_match( '/(?:nokia|نوکیا)/iu', $norm ) ) {
			return 'nokia';
		}
		return '';
	}

	/**
	 * Return the default display priority rank for a brand category term.
	 */
	public static function brand_term_priority( \WP_Term $term ): int {
		return match ( self::brand_group_from_text( $term->slug . ' ' . $term->name ) ) {
			'apple'   => 0,
			'samsung' => 1,
			'xiaomi'  => 2,
			default   => 3,
		};
	}

	/**
	 * Sort brand category terms with Apple, Samsung, and Xiaomi first, then by count descending.
	 *
	 * @param array<int,\WP_Term> $terms
	 * @return list<\WP_Term>
	 */
	public static function sort_brand_terms( array $terms ): array {
		$list = array_values( $terms );
		usort(
			$list,
			static function ( \WP_Term $a, \WP_Term $b ): int {
				$pa = self::brand_term_priority( $a );
				$pb = self::brand_term_priority( $b );
				if ( $pa !== $pb ) {
					return $pa <=> $pb;
				}
				if ( (int) $b->count !== (int) $a->count ) {
					return (int) $b->count <=> (int) $a->count;
				}
				return (int) $a->term_id <=> (int) $b->term_id;
			}
		);
		return $list;
	}

	/**
	 * Detect the priority brand bucket for a product without triggering N+1 queries.
	 */
	public static function product_brand_group( \WP_Post $post ): string {
		$manual = trim( Meta::text( get_post_meta( $post->ID, '_jaam_manual_brand', true ) ) );
		if ( '' !== $manual ) {
			$group = self::brand_group_from_text( $manual );
			if ( 'other' !== $group ) {
				return $group;
			}
		}
		if ( taxonomy_exists( 'product_cat' ) ) {
			$cats = get_the_terms( $post->ID, 'product_cat' );
			if ( is_array( $cats ) ) {
				$cat_parts = array();
				foreach ( $cats as $term ) {
					if ( in_array( $term->slug, array( 'mobile-phone', 'stock' ), true ) ) {
						continue;
					}
					$cat_parts[] = $term->slug . ' ' . $term->name;
				}
				if ( $cat_parts ) {
					$group = self::brand_group_from_text( implode( ' ', $cat_parts ) );
					if ( 'other' !== $group ) {
						return $group;
					}
				}
			}
		}
		if ( taxonomy_exists( 'product_brand' ) ) {
			$brands = get_the_terms( $post->ID, 'product_brand' );
			if ( is_array( $brands ) ) {
				$brand_parts = array();
				foreach ( $brands as $term ) {
					$brand_parts[] = $term->slug . ' ' . $term->name;
				}
				if ( $brand_parts ) {
					$group = self::brand_group_from_text( implode( ' ', $brand_parts ) );
					if ( 'other' !== $group ) {
						return $group;
					}
				}
			}
		}
		return self::brand_group_from_text( $post->post_title );
	}

	/**
	 * Determine whether a product belongs to the used/stock category.
	 */
	public static function is_stock_product( \WP_Post $post ): bool {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return false;
		}
		$terms = get_the_terms( $post->ID, 'product_cat' );
		if ( ! is_array( $terms ) ) {
			return false;
		}
		foreach ( $terms as $term ) {
			$slug = rawurldecode( $term->slug );
			if ( 'stock' === $slug || str_contains( $slug, 'کارکرده' ) || str_contains( $term->name, 'کارکرده' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Curate one offer tier so Apple, Samsung, and Xiaomi appear first (max 2 each),
	 * keeping brand-new items ahead of used/stock items within each brand, then diversifying onward.
	 *
	 * @param list<\WP_Post> $tier_posts
	 * @return list<\WP_Post>
	 */
	private static function curate_brand_tier( array $tier_posts, int $max_items ): array {
		if ( $max_items <= 0 || ! $tier_posts ) {
			return array();
		}
		$fresh = array(
			'apple'   => array(),
			'samsung' => array(),
			'xiaomi'  => array(),
			'other'   => array(),
		);
		$used  = array(
			'apple'   => array(),
			'samsung' => array(),
			'xiaomi'  => array(),
			'other'   => array(),
		);
		foreach ( $tier_posts as $post ) {
			$brand = self::product_brand_group( $post );
			if ( self::is_stock_product( $post ) ) {
				$used[ $brand ][] = $post;
			} else {
				$fresh[ $brand ][] = $post;
			}
		}
		$queues = array(
			'apple'   => array_merge( $fresh['apple'], $used['apple'] ),
			'samsung' => array_merge( $fresh['samsung'], $used['samsung'] ),
			'xiaomi'  => array_merge( $fresh['xiaomi'], $used['xiaomi'] ),
			'other'   => array_merge( $fresh['other'], $used['other'] ),
		);
		$out    = array();
		// Phase 1: opening showcase (at most 2 each of Apple, Samsung, Xiaomi).
		foreach ( array( 'apple', 'samsung', 'xiaomi' ) as $brand ) {
			if ( count( $out ) >= $max_items ) {
				return $out;
			}
			foreach ( array_splice( $queues[ $brand ], 0, min( 2, $max_items - count( $out ) ) ) as $next ) {
				$out[] = $next;
			}
		}
		// Phase 2: introduce other brands/categories around slot 6-7.
		if ( count( $out ) < $max_items ) {
			foreach ( array_splice( $queues['other'], 0, min( 2, $max_items - count( $out ) ) ) as $next ) {
				$out[] = $next;
			}
		}
		// Round-robin remainder starting with Samsung, then other, Xiaomi, Apple.
		$cycle = array( 'samsung', 'other', 'xiaomi', 'apple' );
		while ( count( $out ) < $max_items ) {
			$progressed = false;
			foreach ( $cycle as $brand ) {
				$next = array_shift( $queues[ $brand ] );
				if ( null === $next ) {
					continue;
				}
				$out[]      = $next;
				$progressed = true;
				if ( count( $out ) >= $max_items ) {
					break;
				}
			}
			if ( ! $progressed ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Interleave products so buyable Apple, Samsung, and Xiaomi appear first (up to 2 each),
	 * keeping new products ahead of stock items within each brand, then diversifying onward.
	 *
	 * @param array<int,\WP_Post> $posts
	 * @return list<\WP_Post>
	 */
	public static function interleave_priority_brands( array $posts, int $count ): array {
		$limit = max( 1, $count );
		$seen  = array();
		$tiers = array(
			'buy'         => array(),
			'inquiry'     => array(),
			'unavailable' => array(),
		);
		foreach ( $posts as $post ) {
			if ( isset( $seen[ $post->ID ] ) ) {
				continue;
			}
			$seen[ $post->ID ] = true;
			$product           = wc_get_product( $post->ID );
			$mode              = $product ? ProductAdapter::offer( $product )['mode'] : 'unavailable';
			$tiers[ $mode ][]  = $post;
		}
		$result = self::curate_brand_tier( $tiers['buy'], $limit );
		if ( count( $result ) < $limit ) {
			$result = array_merge( $result, self::curate_brand_tier( $tiers['inquiry'], $limit - count( $result ) ) );
		}
		if ( count( $result ) < $limit ) {
			$result = array_merge( $result, self::curate_brand_tier( $tiers['unavailable'], $limit - count( $result ) ) );
		}
		return $result;
	}

	/**
	 * Resolve a configured product rail in display order.
	 *
	 * @param array<string,mixed> $rail
	 * @return array<int,\WP_Post>
	 */
	public static function products( array $rail, int $exclude = 0 ): array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$visibility = wc_get_product_visibility_term_ids();
		$base_tax   = array(
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'term_taxonomy_id',
				'terms'    => array( $visibility['exclude-from-catalog'], $visibility['outofstock'] ),
				'operator' => 'NOT IN',
			),
		);
		if ( ! empty( $rail['category'] ) ) {
			$base_tax[] = array(
				'taxonomy' => 'product_cat',
				'terms'    => (array) $rail['category'],
			);
		}
		if ( ! empty( $rail['exclude_category'] ) ) {
			$base_tax[] = array(
				'taxonomy'         => 'product_cat',
				'terms'            => (array) $rail['exclude_category'],
				'include_children' => true,
				'operator'         => 'NOT IN',
			);
		}
		$count          = max( 1, (int) $rail['count'] );
		$brand_priority = ! empty( $rail['brand_priority'] ) && 'manual' !== $rail['source'];
		$pool_size      = $brand_priority ? max( 60, $count * 6 ) : $count;
		$args           = array(
			'post_type'    => 'product',
			'post_status'  => 'publish',
			'has_password' => false,
			'numberposts'  => $pool_size,
			'exclude'      => array( $exclude ),
		);
		$by_offer       = static function ( array $posts ): array {
			$buckets = array(
				'buy'         => array(),
				'inquiry'     => array(),
				'unavailable' => array(),
			);
			foreach ( $posts as $post ) {
				$product            = wc_get_product( $post->ID );
				$mode               = $product ? ProductAdapter::offer( $product )['mode'] : 'unavailable';
				$buckets[ $mode ][] = $post;
			}
			return array_merge( $buckets['buy'], $buckets['inquiry'], $buckets['unavailable'] );
		};
		$priced_meta    = array(
			'relation' => 'AND',
			array(
				'key'     => '_price',
				'value'   => 0,
				'compare' => '>',
				'type'    => 'NUMERIC',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => '_jaam_price_mode',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_jaam_price_mode',
					'value'   => 'inquiry',
					'compare' => '!=',
				),
			),
		);
		$tiered         = static function ( array $tax, array $query_args, bool $prioritize = false ) use ( $count, $pool_size, $exclude, $by_offer, $priced_meta ): array {
			$priced = get_posts(
				$query_args + array(
					'tax_query'  => $tax,
					'meta_query' => $priced_meta,
				)
			);
			$posts  = $priced;
			if ( $prioritize && taxonomy_exists( 'product_cat' ) ) {
				$brand_counts = array(
					'apple'   => 0,
					'samsung' => 0,
					'xiaomi'  => 0,
				);
				foreach ( $posts as $candidate ) {
					$product = wc_get_product( $candidate->ID );
					if ( ! $product || 'buy' !== ProductAdapter::offer( $product )['mode'] ) {
						continue;
					}
					$group = self::product_brand_group( $candidate );
					if ( isset( $brand_counts[ $group ] ) ) {
						++$brand_counts[ $group ];
					}
				}
				foreach ( array(
					'apple'   => 'apple-phone',
					'samsung' => 'samsung-phone',
					'xiaomi'  => 'xiaomi-phone',
				) as $brand_key => $brand_slug ) {
					if ( $brand_counts[ $brand_key ] >= 2 ) {
						continue;
					}
					$term = get_term_by( 'slug', $brand_slug, 'product_cat' );
					if ( ! ( $term instanceof \WP_Term ) ) {
						continue;
					}
					$skip                      = array_values( array_unique( array_filter( array_merge( array( $exclude ), array_column( $posts, 'ID' ) ) ) ) );
					$extra_tax                 = $tax;
					$extra_tax[]               = array(
						'taxonomy'         => 'product_cat',
						'terms'            => array( $term->term_id ),
						'include_children' => true,
					);
					$extra_args                = $query_args;
					$extra_args['numberposts'] = 4;
					if ( ! empty( $extra_args['post__in'] ) && is_array( $extra_args['post__in'] ) ) {
						$remaining = array_values( array_diff( $extra_args['post__in'], $skip ) );
						if ( ! $remaining ) {
							continue;
						}
						$extra_args['post__in'] = $remaining;
						unset( $extra_args['exclude'] );
					} else {
						$extra_args['exclude'] = $skip;
					}
					$brand_posts = get_posts(
						$extra_args + array(
							'tax_query'  => $extra_tax,
							'meta_query' => $priced_meta,
						)
					);
					if ( $brand_posts ) {
						$posts = array_merge( $posts, $brand_posts );
					}
				}
			}
			$target = $prioritize ? $pool_size : $count;
			$left   = $target - count( $posts );
			if ( $left > 0 ) {
				$skip                     = array_values( array_unique( array_filter( array_merge( array( $exclude ), array_column( $posts, 'ID' ) ) ) ) );
				$fill_args                = $query_args;
				$fill_args['numberposts'] = $left;
				if ( ! empty( $fill_args['post__in'] ) && is_array( $fill_args['post__in'] ) ) {
					$remaining = array_values( array_diff( $fill_args['post__in'], $skip ) );
					if ( ! $remaining ) {
						return $prioritize ? self::interleave_priority_brands( $posts, $count ) : $by_offer( $posts );
					}
					$fill_args['post__in'] = $remaining;
					unset( $fill_args['exclude'] );
				} else {
					$fill_args['exclude'] = $skip;
				}
				$extra = get_posts( $fill_args + array( 'tax_query' => $tax ) );
				$posts = array_merge( $posts, $extra );
			}
			return $prioritize ? self::interleave_priority_brands( $posts, $count ) : $by_offer( $posts );
		};
		if ( in_array( $rail['source'], array( 'manual', 'sale' ), true ) ) {
			if ( 'sale' === $rail['source'] ) {
				$ids = array();
				foreach ( wc_get_product_ids_on_sale() as $raw_id ) {
					$parent_id = wp_get_post_parent_id( (int) $raw_id );
					$ids[]     = $parent_id ? $parent_id : (int) $raw_id;
				}
				$ids = array_values( array_unique( array_filter( $ids ) ) );
			} else {
				$ids = array_filter( array_column( $rail['products'], 'product' ) );
			}
			$ids = array_values( array_diff( $ids, array( $exclude ) ) );
			if ( ! $ids ) {
				return array();
			}
			unset( $args['exclude'] );
			$args['post__in'] = $ids;
			if ( 'manual' === $rail['source'] ) {
				$args['orderby'] = 'post__in';
				$posts           = get_posts( $args + array( 'tax_query' => $base_tax ) );
			} else {
				$posts = $tiered( $base_tax, $args, $brand_priority );
			}
			ProductImages::prime( $posts );
			return $posts;
		}
		if ( 'featured' === $rail['source'] ) {
			$featured_tax   = $base_tax;
			$featured_tax[] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'term_taxonomy_id',
				'terms'    => array( $visibility['featured'] ),
			);
			$posts          = $tiered( $featured_tax, $args, $brand_priority );
			if ( $posts ) {
				ProductImages::prime( $posts );
				return $posts;
			}
		}
		// Prefer buyable priced products first, then inquiry, while excluding out-of-stock items.
		$posts = $tiered( $base_tax, $args, $brand_priority );
		ProductImages::prime( $posts );
		return $posts;
	}
	/**
	 * Compute displayed available stock count for a simple or variable product.
	 * For variable products, picks the highest managed stock quantity among in-stock variations.
	 *
	 * @return array{managed:bool,qty:int,in_stock:bool,label:string,is_low:bool,is_mid:bool}
	 */
	public static function stock_info( \WC_Product $product ): array {
		$best_qty     = null;
		$any_in_stock = false;
		if ( $product->is_type( 'variable' ) ) {
			/** @var \WC_Product_Variable $variable */
			$variable = $product;
			foreach ( $variable->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( ! $variation || 'publish' !== $variation->get_status() || ! $variation->is_in_stock() ) {
					continue;
				}
				$any_in_stock = true;
				if ( $variation->managing_stock() ) {
					$qty = $variation->get_stock_quantity();
					if ( is_numeric( $qty ) && (int) $qty > 0 && ( null === $best_qty || (int) $qty > $best_qty ) ) {
						$best_qty = (int) $qty;
					}
				}
			}
			if ( null === $best_qty && $product->is_in_stock() && $product->managing_stock() ) {
				$parent_qty = $product->get_stock_quantity();
				if ( is_numeric( $parent_qty ) && (int) $parent_qty > 0 ) {
					$best_qty = (int) $parent_qty;
				}
			}
			if ( ! $any_in_stock && ! $product->is_in_stock() ) {
				return array(
					'managed'  => false,
					'qty'      => 0,
					'in_stock' => false,
					'label'    => __( 'ناموجود', 'jaamstore' ),
					'is_low'   => true,
					'is_mid'   => false,
				);
			}
		} else {
			if ( ! $product->is_in_stock() ) {
				return array(
					'managed'  => false,
					'qty'      => 0,
					'in_stock' => false,
					'label'    => __( 'ناموجود', 'jaamstore' ),
					'is_low'   => true,
					'is_mid'   => false,
				);
			}
			if ( $product->managing_stock() ) {
				$qty = $product->get_stock_quantity();
				if ( is_numeric( $qty ) && (int) $qty > 0 ) {
					$best_qty = (int) $qty;
				}
			}
		}
		if ( null !== $best_qty ) {
			return array(
				'managed'  => true,
				'qty'      => $best_qty,
				'in_stock' => true,
				'label'    => sprintf(
					/* translators: %s: available stock quantity */
					__( '%s عدد', 'jaamstore' ),
					Normalizer::fa( (string) $best_qty )
				),
				'is_low'   => $best_qty <= 3,
				'is_mid'   => $best_qty > 3 && $best_qty <= 7,
			);
		}
		return array(
			'managed'  => false,
			'qty'      => 0,
			'in_stock' => true,
			'label'    => __( 'موجود', 'jaamstore' ),
			'is_low'   => false,
			'is_mid'   => false,
		);
	}

	/**
	 * Extract structured warranty duration/type lines from product meta and attributes.
	 *
	 * @param array<string,mixed> $card
	 * @return list<array{label:string,value:string}>
	 */
	public static function warranty_lines( array $card ): array {
		$lines    = array();
		$seen     = array();
		$push     = static function ( string $label, string $value ) use ( &$lines, &$seen ): void {
			$clean_val = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
			if ( '' === $clean_val ) {
				return;
			}
			$fa_val = Normalizer::fa( $clean_val );
			$norm   = Normalizer::lower( $fa_val );
			if ( isset( $seen[ $norm ] ) ) {
				return;
			}
			$seen[ $norm ] = true;
			$shown_label   = ( 'گارانتی' === $label && 1 === preg_match( '/^گارانتی(?:\s|:|$)/u', $fa_val ) ) ? '' : $label;
			$lines[]       = array(
				'label' => $shown_label,
				'value' => $fa_val,
			);
		};
		$duration = '';
		$type     = '';
		$general  = '';
		foreach ( is_array( $card['groups'] ?? null ) ? $card['groups'] : array() as $rows ) {
			if ( ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $key => $val ) {
				if ( ! is_string( $key ) || ! is_scalar( $val ) ) {
					continue;
				}
				$val_str = trim( (string) $val );
				if ( '' === $val_str ) {
					continue;
				}
				if ( '' === $duration && 1 === preg_match( '/(?:مدت|زمان).*(?:گارانتی|ضمانت)/iu', $key ) ) {
					$duration = $val_str;
				} elseif ( '' === $type && 1 === preg_match( '/نوع.*(?:گارانتی|ضمانت)/iu', $key ) ) {
					$type = $val_str;
				} elseif ( '' === $general && 1 === preg_match( '/گارانتی|ضمانت|warranty/iu', $key ) ) {
					$general = $val_str;
				}
			}
		}
		if ( '' !== $duration ) {
			$push( __( 'مدت گارانتی', 'jaamstore' ), $duration );
		}
		if ( '' !== $type ) {
			$push( __( 'نوع گارانتی', 'jaamstore' ), $type );
		}
		if ( ! $lines && '' !== $general ) {
			$push( __( 'گارانتی', 'jaamstore' ), $general );
		}
		if ( ! empty( $card['warranty'] ) && is_string( $card['warranty'] ) ) {
			$push( __( 'گارانتی', 'jaamstore' ), $card['warranty'] );
		}
		return array_slice( $lines, 0, 2 );
	}

	/**
	 * Compute the highest discount percentage among active variations (or simple price).
	 */
	public static function discount_percent( \WC_Product $product, int $regular = 0, int $price = 0 ): int {
		if ( $regular > $price && $price > 0 ) {
			return (int) round( ( ( $regular - $price ) / $regular ) * 100 );
		}
		if ( $product->is_type( 'variable' ) ) {
			/** @var \WC_Product_Variable $variable */
			$variable = $product;
			$max      = 0;
			foreach ( $variable->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( ! $variation || 'publish' !== $variation->get_status() ) {
					continue;
				}
				$reg  = (float) $variation->get_regular_price();
				$sale = (float) $variation->get_sale_price();
				if ( $reg > 0 && $sale > 0 && $sale < $reg ) {
					$pct = (int) round( ( ( $reg - $sale ) / $reg ) * 100 );
					if ( $pct > $max ) {
						$max = $pct;
					}
				}
			}
			return $max;
		}
		$reg  = (float) $product->get_regular_price();
		$sale = (float) $product->get_sale_price();
		return ( $reg > 0 && $sale > 0 && $sale < $reg )
			? (int) round( ( ( $reg - $sale ) / $reg ) * 100 )
			: 0;
	}

	/**
	 * Resolve discounted products for the homepage special offers showcase.
	 *
	 * @param array<string,mixed> $config
	 * @return array<int,\WP_Post>
	 */
	public static function offers( array $config ): array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$visibility  = wc_get_product_visibility_term_ids();
		$include_oos = ! empty( $config['include_oos'] );
		$exclude     = array( $visibility['exclude-from-catalog'] );
		if ( ! $include_oos && ! empty( $visibility['outofstock'] ) ) {
			$exclude[] = $visibility['outofstock'];
		}
		$tax = array(
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'term_taxonomy_id',
				'terms'    => array_values( array_filter( $exclude ) ),
				'operator' => 'NOT IN',
			),
		);
		if ( ! empty( $config['category'] ) ) {
			$tax[] = array(
				'taxonomy'         => 'product_cat',
				'terms'            => array( (int) $config['category'] ),
				'include_children' => true,
			);
		}
		$count  = max( 1, min( 40, (int) ( $config['count'] ?? 12 ) ) );
		$source = (string) ( $config['source'] ?? 'sale' );
		$posts  = array();
		if ( 'manual' === $source ) {
			$ids = array_values( array_filter( array_map( 'absint', array_column( is_array( $config['products'] ?? null ) ? $config['products'] : array(), 'product' ) ) ) );
			if ( $ids ) {
				$posts = get_posts(
					array(
						'post_type'    => 'product',
						'post_status'  => 'publish',
						'has_password' => false,
						'numberposts'  => $count,
						'post__in'     => $ids,
						'orderby'      => 'post__in',
						'tax_query'    => $tax,
					)
				);
			}
		} else {
			$raw_sale = array_map( 'intval', wc_get_product_ids_on_sale() );
			if ( $raw_sale && function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( $raw_sale, false, false );
			}
			$sale_ids = array();
			foreach ( $raw_sale as $raw_id ) {
				$parent_id  = wp_get_post_parent_id( $raw_id );
				$sale_ids[] = $parent_id ? $parent_id : $raw_id;
			}
			$sale_ids = array_values( array_unique( array_filter( $sale_ids ) ) );
			if ( $sale_ids ) {
				$posts = get_posts(
					array(
						'post_type'    => 'product',
						'post_status'  => 'publish',
						'has_password' => false,
						'numberposts'  => max( 48, $count * 4 ),
						'post__in'     => $sale_ids,
						'tax_query'    => $tax,
					)
				);
				$rank  = array();
				foreach ( $posts as $post ) {
					$product = wc_get_product( $post->ID );
					$offer   = $product ? ProductAdapter::offer( $product ) : array(
						'mode'    => 'unavailable',
						'regular' => 0,
						'price'   => 0,
					);
					$tier    = match ( $offer['mode'] ) {
						'buy'     => 2,
						'inquiry' => 1,
						default   => 0,
					};
					$pct               = $product ? self::discount_percent( $product, (int) $offer['regular'], (int) $offer['price'] ) : 0;
					$rank[ $post->ID ] = array( $tier, $pct );
				}
				usort(
					$posts,
					static function ( \WP_Post $a, \WP_Post $b ) use ( $rank ): int {
						$ra = $rank[ $a->ID ] ?? array( 0, 0 );
						$rb = $rank[ $b->ID ] ?? array( 0, 0 );
						if ( $ra[0] !== $rb[0] ) {
							return $rb[0] <=> $ra[0];
						}
						if ( $ra[1] !== $rb[1] ) {
							return $rb[1] <=> $ra[1];
						}
						return $b->ID <=> $a->ID;
					}
				);
				$posts = array_slice( $posts, 0, $count );
			}
			if ( ! $posts && 'sale_or_latest' === $source ) {
				$posts = self::products(
					array(
						'source'   => 'latest',
						'category' => (int) ( $config['category'] ?? 0 ),
						'count'    => $count,
						'products' => array(),
					)
				);
			}
		}
		if ( $posts ) {
			ProductImages::prime( $posts );
		}
		return $posts;
	}

	/**
	 * Render wishlist and comparison controls.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function actions( array $data, bool $compare_only = false ): void {
		$item = wp_json_encode(
			array_intersect_key( $data, array_flip( array( 'id', 'title', 'url', 'image', 'slug' ) ) ),
		);
		foreach (
			array(
				'favorites' => array( 'heart', esc_html__( 'علاقه‌مندی', 'jaamstore' ) ),
				'compare'   => array( 'arrow-right-left', esc_html__( 'مقایسه', 'jaamstore' ) ),
			)
			as $key => [$icon, $title]
		) {
			if ( $compare_only && 'compare' !== $key ) {
				continue;
			}
			printf(
				'<button type="button" class="icon-button %s-action" aria-label="%s" aria-pressed="false" data-list="%s" data-item="%s">%s%s</button>',
				'compare' === $key ? 'compare' : 'favorite',
				esc_attr( $title ),
				esc_attr( $key ),
				esc_attr( (string) $item ),
				wp_kses( Icons::get( $icon ), \JaamStore\UI\Icons::allowed() ),
				$compare_only ? esc_html__( 'مقایسه', 'jaamstore' ) : '',
			);
		}
	}
	/**
	 * Render a price or availability label.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function money( array $data ): void {
		if ( 'buy' !== $data['mode'] ) {
			echo '<span class="inquiry">',
				'inquiry' === $data['mode'] ? esc_html__( 'استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ),
				'</span>';
			return;
		}
		if ( ! empty( $data['regular'] ) ) {
			echo '<del>';
			get_template_part(
				'template-parts/ui/money',
				null,
				array(
					'amount'   => $data['regular'],
					'currency' => 'IRT',
				)
			);
			echo '</del>';
		}
		get_template_part(
			'template-parts/ui/money',
			null,
			array(
				'amount'   => $data['price'],
				'currency' => 'IRT',
			)
		);
	}
	/** Resolve the configured product card design variant for a storefront section. */
	public static function card_style( string $context = 'default' ): string {
		$cards   = jaam_settings( 'appearance' )['cards'] ?? array();
		$allowed = array( 'classic', 'modern', 'commerce', 'compact', 'dark', 'ticket', 'tray' );
		$choice  = is_array( $cards ) ? (string) ( $cards[ $context ] ?? 'inherit' ) : 'inherit';
		if ( in_array( $choice, $allowed, true ) ) {
			return $choice;
		}
		$fallback = is_array( $cards ) ? (string) ( $cards['default'] ?? 'classic' ) : 'classic';
		return in_array( $fallback, $allowed, true ) ? $fallback : 'classic';
	}

	/** Render page links for the requested query key. */
	public static function pagination( int $page, int $pages, string $key ): void {
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'      => add_query_arg( $key, '%#%', remove_query_arg( $key ) ),
				'current'   => $page,
				'total'     => $pages,
				'type'      => 'array',
				'prev_text' => '→',
				'next_text' => '←',
			)
		);
		echo '<nav class="pages-links">';
		foreach ( (array) $links as $link ) {
			echo wp_kses_post(
				preg_replace_callback( '~>([0-9]+)<~', fn( $m ) => '>' . Normalizer::fa( $m[1] ) . '<', $link ),
			);
		}
		echo '</nav>';
	}
}
