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
		$count    = max( 1, (int) $rail['count'] );
		$args     = array(
			'post_type'    => 'product',
			'post_status'  => 'publish',
			'has_password' => false,
			'numberposts'  => $count,
			'exclude'      => array( $exclude ),
		);
		$by_offer = static function ( array $posts ): array {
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
		$tiered   = static function ( array $tax, array $query_args ) use ( $count, $exclude, $by_offer ): array {
			$priced = get_posts(
				$query_args + array(
					'tax_query'  => $tax,
					'meta_query' => array(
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
					),
				)
			);
			$posts  = $priced;
			$left   = $count - count( $posts );
			if ( $left > 0 ) {
				$skip                     = array_values( array_unique( array_filter( array_merge( array( $exclude ), array_column( $posts, 'ID' ) ) ) ) );
				$fill_args                = $query_args;
				$fill_args['numberposts'] = $left;
				if ( ! empty( $fill_args['post__in'] ) && is_array( $fill_args['post__in'] ) ) {
					$remaining = array_values( array_diff( $fill_args['post__in'], $skip ) );
					if ( ! $remaining ) {
						return $by_offer( $posts );
					}
					$fill_args['post__in'] = $remaining;
					unset( $fill_args['exclude'] );
				} else {
					$fill_args['exclude'] = $skip;
				}
				$extra = get_posts( $fill_args + array( 'tax_query' => $tax ) );
				$posts = array_merge( $posts, $extra );
			}
			return $by_offer( $posts );
		};
		if ( in_array( $rail['source'], array( 'manual', 'sale' ), true ) ) {
			$ids =
				'sale' === $rail['source']
					? wc_get_product_ids_on_sale()
					: array_filter( array_column( $rail['products'], 'product' ) );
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
				$posts = $tiered( $base_tax, $args );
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
			$posts          = $tiered( $featured_tax, $args );
			if ( $posts ) {
				ProductImages::prime( $posts );
				return $posts;
			}
		}
		// Prefer buyable priced products first, then inquiry, while excluding out-of-stock items.
		$posts = $tiered( $base_tax, $args );
		ProductImages::prime( $posts );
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
		$allowed = array( 'classic', 'modern', 'commerce', 'compact' );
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
