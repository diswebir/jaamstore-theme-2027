<?php
/**
 * jaamstore — موتور کوئری و فیلتر فروشگاه
 *
 * پشتیبانی کامل از پارامترهای ترکیبی روی محصولات ووکامرس:
 * دسته (با زیردسته‌ها)، عبارت جستجوی نرمال‌شده، موجودی، برند، حافظه داخلی،
 * رم، بازه قیمت + استخراج پویای گزینه‌های موجود در مجموعه فعلی
 * و ۴ حالت مرتب‌سازی استاندارد رفرنس.
 *
 * @package JaamStore
 */

namespace JaamStore\Catalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CollectionQuery {

	/**
	 * ثبت هوک‌ها.
	 */
	public static function init(): void {
		// بدون هوک سراسری — صدازدهی مستقیم از قالب‌های فروشگاه و REST.
	}

	/**
	 * اجرای کوئری کامل مجموعه.
	 *
	 * @param array $args آرگومان‌ها:
	 *   q (string), category (slug), available (bool), brand, storage, ram,
	 *   min/max (تومان), sort (default|new|cheap|expensive), page, per_page,
	 *   facets (bool).
	 * @return array{products: array<int, array<string, mixed>>, total: int, page: int, pages: int, brands: string[], storage: string[], ram: string[], facets: array<string, array<string>>}
	 */
	public static function query( array $args ): array {
		$args = array_merge( array(
			'q'         => '',
			'category'  => '',
			'available' => false,
			'brand'     => '',
			'storage'   => '',
			'ram'       => '',
			'min'       => 0,
			'max'       => 0,
			'sort'      => 'default',
			'page'      => 1,
			'per_page'  => 24,
			'facets'    => false,
		), $args );

		// ————— ساختار فیلترها —————
		$tax_query  = array();
		$meta_query = array( 'relation' => 'AND' );

		if ( $args['category'] ) {
			$tax_query[] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'slug',
				'terms'            => $args['category'],
				'include_children' => true,
			);
		}

		// جستجوی نرمال‌شده روی ایندکس سریع (AND روی همه کلمات).
		$terms = array_filter( explode( ' ', Normalizer::normalize_search( (string) $args['q'] ) ) );
		foreach ( array_values( $terms ) as $i => $term ) {
			$meta_query[ 'jaam_q' . $i ] = array(
				'key'     => '_jaam_search_index',
				'value'   => $term,
				'compare' => 'LIKE',
			);
		}

		if ( $args['available'] ) {
			$meta_query['jaam_available'] = array(
				'key'     => '_jaam_can_order',
				'value'   => '1',
				'compare' => '=',
			);
		}

		if ( '' !== $args['brand'] && null !== $args['brand'] ) {
			$meta_query['jaam_brand'] = array(
				'key'     => '_jaam_brand',
				'value'   => $args['brand'],
				'compare' => '=',
			);
		}

		if ( '' !== $args['storage'] && null !== $args['storage'] ) {
			$meta_query['jaam_storage'] = array(
				'key'     => '_jaam_storage',
				'value'   => Normalizer::latin( (string) $args['storage'] ),
				'compare' => '=',
			);
		}

		if ( '' !== $args['ram'] && null !== $args['ram'] ) {
			$meta_query['jaam_ram'] = array(
				'key'     => '_jaam_ram',
				'value'   => Normalizer::latin( (string) $args['ram'] ),
				'compare' => '=',
			);
		}

		// بازه قیمت (پارامترها به تومان وارد می‌شوند؛ ذخیره ووکامرس ممکن است ریال باشد).
		$min = (float) Normalizer::latin( (string) $args['min'] );
		$max = (float) Normalizer::latin( (string) $args['max'] );
		if ( $min > 0 || $max > 0 ) {
			$min = self::to_wc_currency( $min );
			$max = self::to_wc_currency( $max );

			$price_filter = array(
				'key'     => '_price',
				'type'    => 'NUMERIC',
				'compare' => 'BETWEEN',
				'value'   => array( $min > 0 ? $min : 0, $max > 0 ? $max : PHP_INT_MAX ),
			);
			$meta_query['jaam_price'] = $price_filter;
		}

		// کلیدهای مرتب‌سازی: کلایت‌های نام‌دار (بدون حذف محصولات بدون متا).
		$meta_query['jaam_can'] = array(
			'relation' => 'OR',
			array(
				'key'     => '_jaam_can_order',
				'compare' => 'EXISTS',
				'type'    => 'CHAR',
			),
			array(
				'key'     => '_jaam_can_order',
				'compare' => 'NOT EXISTS',
			),
		);
		$meta_query['jaam_price_sort'] = array(
			'relation' => 'OR',
			array(
				'key'     => '_price',
				'type'    => 'NUMERIC',
				'compare' => 'EXISTS',
			),
			array(
				'key'     => '_price',
				'compare' => 'NOT EXISTS',
			),
		);
		$meta_query['jaam_img'] = array(
			'relation' => 'OR',
			array(
				'key'     => '_jaam_has_image',
				'compare' => 'EXISTS',
				'type'    => 'CHAR',
			),
			array(
				'key'     => '_jaam_has_image',
				'compare' => 'NOT EXISTS',
			),
		);

		// ————— ۴ حالت مرتب‌سازی —————
		switch ( $args['sort'] ) {
			case 'new':
				$orderby = array( 'date' => 'DESC' );
				break;
			case 'cheap':
				$orderby = array( 'jaam_can' => 'DESC', 'jaam_price_sort' => 'ASC' );
				break;
			case 'expensive':
				$orderby = array( 'jaam_can' => 'DESC', 'jaam_price_sort' => 'DESC' );
				break;
			default:
				// پیشنهادی: اولویت قابل خرید/موجود، سپس دارای تصویر شاخص، سپس جدیدترین.
				$orderby = array( 'jaam_can' => 'DESC', 'jaam_img' => 'DESC', 'date' => 'DESC' );
		}

		$per_page = max( 1, min( 100, (int) $args['per_page'] ) );
		$page     = max( 1, (int) $args['page'] );

		$query_args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => $orderby,
			'order'          => 'DESC',
			'meta_query'     => $meta_query, // phpcs:ignore -- ساختار استاندارد WP_Query
		);

		if ( $tax_query ) {
			$query_args['tax_query'] = $tax_query; // phpcs:ignore -- ساختار استاندارد
		}

		$query = new \WP_Query( $query_args );

		$products = array();
		foreach ( $query->posts as $post ) {
			$product = wc_get_product( $post->ID );
			if ( $product ) {
				$products[] = ProductAdapter::adapt( $product );
			}
		}

		$facets = array(
			'brands'  => array(),
			'storage' => array(),
			'ram'     => array(),
		);

		if ( $args['facets'] ) {
			$facets = self::facets( $query_args );
		}

		return array(
			'products' => $products,
			'total'    => (int) $query->found_posts,
			'page'     => $page,
			'pages'    => (int) max( 1, $query->max_num_pages ),
			'brands'   => $facets['brands'],
			'storage'  => $facets['storage'],
			'ram'      => $facets['ram'],
			'facets'   => $facets,
		);
	}

	/**
	 * استخراج پویای گزینه‌های موجود (برندها، ظرفیت‌ها، رم) در مجموعه فعلی
	 * تا در سایدبار فقط گزینه‌های واقعی و دارای محصول نمایش داده شوند.
	 *
	 * @param array $query_args آرگومان کوئری (بدون صفحه‌بندی).
	 * @return array{brands: string[], storage: string[], ram: string[]}
	 */
	private static function facets( array $query_args ): array {
		$facet_args = $query_args;
		unset( $facet_args['paged'], $facet_args['posts_per_page'], $facet_args['orderby'], $facet_args['order'] );
		$facet_args['posts_per_page'] = - 1;
		$facet_args['fields']         = 'ids';
		$facet_args['no_found_rows']  = true;
		$facet_args['cache_results']  = false;

		$ids = get_posts( $facet_args );

		$brands  = array();
		$storage = array();
		$ram     = array();

		if ( $ids ) {
			update_meta_cache( 'post', $ids );

			foreach ( $ids as $id ) {
				$brand = get_post_meta( $id, '_jaam_brand', true );
				$stor  = get_post_meta( $id, '_jaam_storage', true );
				$rm    = get_post_meta( $id, '_jaam_ram', true );

				if ( '' !== $brand ) {
					$brands[ $brand ] = true;
				}
				if ( '' !== $stor && null !== $stor ) {
					$storage[ (string) $stor ] = true;
				}
				if ( '' !== $rm && null !== $rm ) {
					$ram[ (string) $rm ] = true;
				}
			}
		}

		ksort( $brands, SORT_NATURAL | SORT_FLAG_CASE );

		$storage_keys = array_keys( $storage );
		usort(
			$storage_keys,
			static function ( $a, $b ): int {
				$va = '1' === $a ? 1024 : (float) $a;
				$vb = '1' === $b ? 1024 : (float) $b;

				return $va <=> $vb;
			}
		);

		$ram_keys = array_map( 'intval', array_keys( $ram ) );
		sort( $ram_keys );

		return array(
			'brands'  => array_keys( $brands ),
			'storage' => $storage_keys,
			'ram'     => array_map( 'strval', $ram_keys ),
		);
	}

	/**
	 * تبدیل بازه قیمت ورودی (تومان) به واحد ذخیره‌شده در ووکامرس.
	 *
	 * اگر واحد ووکامرس «ریال» (IRR) باشد، مبالغ ×۱۰ می‌شوند.
	 */
	public static function to_wc_currency( float $toman ): float {
		if ( $toman <= 0 ) {
			return $toman;
		}

		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRR';

		if ( in_array( strtoupper( $currency ), array( 'IRR', 'RIAL' ), true ) ) {
			return $toman * 10;
		}

		return $toman;
	}

	/**
	 * ساخت آرگومان کوئری از پارامترهای URL (برای صفحات آرشیو).
	 *
	 * @param array $query $_GET خام.
	 * @return array
	 */
	public static function from_request( array $query ): array {
		$sort = isset( $query['sort'] ) ? sanitize_key( $query['sort'] ) : 'default';
		if ( ! in_array( $sort, array( 'default', 'new', 'cheap', 'expensive' ), true ) ) {
			$sort = 'default';
		}

		return array(
			'q'         => isset( $query['q'] ) ? sanitize_text_field( $query['q'] ) : '',
			'category'  => isset( $query['category'] ) ? sanitize_title( $query['category'] ) : '',
			'available' => ! empty( $query['available'] ),
			'brand'     => isset( $query['brand'] ) ? sanitize_text_field( $query['brand'] ) : '',
			'storage'   => isset( $query['storage'] ) ? sanitize_text_field( $query['storage'] ) : '',
			'ram'       => isset( $query['ram'] ) ? sanitize_text_field( $query['ram'] ) : '',
			'min'       => isset( $query['min'] ) ? (float) Normalizer::latin( sanitize_text_field( $query['min'] ) ) : 0,
			'max'       => isset( $query['max'] ) ? (float) Normalizer::latin( sanitize_text_field( $query['max'] ) ) : 0,
			'sort'      => $sort,
			'page'      => isset( $query['paged'] ) ? (int) $query['paged'] : ( isset( $query['page'] ) ? (int) $query['page'] : 1 ),
			'per_page'  => isset( $query['per_page'] ) ? (int) $query['per_page'] : 24,
			'facets'    => ! empty( $query['facets'] ),
		);
	}
}
