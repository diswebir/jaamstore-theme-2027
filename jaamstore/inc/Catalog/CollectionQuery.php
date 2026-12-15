<?php
/**
 * موتور کوئری و فیلتر فروشگاه روی محصولات واقعی ووکامرس.
 *
 * پلن فاز ۳ گام ۲ + فرانت‌های رفرنس (queryCollection در source-catalog.ts):
 * - دسته جاری شامل زیردسته‌ها (tax_query استاندارد ووکامرس)
 * - عبارت جستجوی نرمال‌شده روی _jaam_search_index (هر ترم LIKE جدا)
 * - موجود/قابل‌خرید، برند، حافظه، رم، بازه قیمت (تومان)
 * - استخراج پویای گزینه‌های فعلی فیلترها از مجموعه «جستجو+دسته» (عین رفرنس:
 *   facets قبل از اعمال فیلترهای برند/حافظه/قیمت محاسبه می‌شوند)
 * - ۴ حالت مرتب‌سازی با قرارگیری ناموجود/استعلامی در انتهای مرتب‌سازی قیمتی
 * - حالت‌های خاص رفرنس: «ساعت» تنها ← دسته ساعت، «هدفون» تنها ← هندزفری،
 *   iphone بدون airpod ← حذف هندزفری‌ها، airpod ← فقط برند اپل
 *   (در نسخه WP دسته‌ها از روی درخت واقعی سایت پیدا می‌شوند، نه اسلاگ هاردکد)
 *
 * @package JaamStore
 * @subpackage Catalog
 */

namespace JaamStore\Catalog;

class CollectionQuery {

	/** نرمال‌سازی و اعتبارسنجی پارامترهای خام ورودی (قابل تست بدون وردپرس). */
	public static function normalize_params( array $raw ): array {
		$q = isset( $raw['q'] ) ? (string) $raw['q'] : '';
		// سقف طول رفرنس: ۱۲۰ نویسه پیش از نرمال‌سازی.
		if ( function_exists( 'mb_substr' ) ) {
			$q = mb_substr( $q, 0, 120, 'UTF-8' );
		} else {
			$q = substr( $q, 0, 120 );
		}

		$limit = isset( $raw['limit'] ) ? (int) Normalizer::latin_digits( (string) $raw['limit'] ) : 24;
		if ( $limit < 1 ) {
			$limit = 24;
		}
		if ( $limit > 100 ) {
			$limit = 100;
		}

		$page = isset( $raw['page'] ) ? (int) Normalizer::latin_digits( (string) $raw['page'] ) : 1;
		if ( $page < 1 ) {
			$page = 1;
		}

		// جداکننده هزارگان (۵۰٬۰۰۰ / 50,000) پیش از تبدیل عددی حذف می‌شود.
		$parse_money = static function ( $value ): float {
			$digits = str_replace( [ ',', '٬' ], '', Normalizer::latin_digits( (string) $value ) );
			return (float) $digits;
		};
		$min = isset( $raw['min'] ) ? $parse_money( $raw['min'] ) : 0.0;
		$max = isset( $raw['max'] ) ? $parse_money( $raw['max'] ) : 0.0;
		if ( $min < 0 ) {
			$min = 0.0;
		}
		if ( $max < 0 ) {
			$max = 0.0;
		}

		$sort = isset( $raw['sort'] ) ? (string) $raw['sort'] : 'default';
		if ( ! in_array( $sort, [ 'default', 'new', 'cheap', 'expensive' ], true ) ) {
			$sort = 'default';
		}

		$storage = isset( $raw['storage'] ) ? trim( (string) $raw['storage'] ) : '';
		if ( '' !== $storage ) {
			// storage=1 در فهرست ظرفیت رفرنس یعنی ۱ ترابایت (1024 گیگ استاندارد ما) — هم‌ارز می‌شود.
			if ( '1' === Normalizer::latin_digits( $storage ) ) {
				$storage = '1024';
			} else {
				$storage = AttributeMapper::normalize_storage_value( $storage );
			}
			if ( '' === $storage && isset( $raw['storage'] ) ) {
				// مقدار غیرعددی با خود مقدار خام (لاتین‌شده) مقایسه می‌شود.
				$storage = Normalizer::latin_digits( trim( (string) $raw['storage'] ) );
			}
		}

		return [
			'q' => $q,
			'q_normalized' => Normalizer::normalize_search( $q ),
			'category' => isset( $raw['category'] ) ? trim( (string) $raw['category'] ) : '',
			'brand' => isset( $raw['brand'] ) ? trim( (string) $raw['brand'] ) : '',
			'storage' => $storage,
			'ram' => isset( $raw['ram'] ) ? AttributeMapper::normalize_ram_value( (string) $raw['ram'] ) : '',
			'min' => $min,
			'max' => $max,
			'available' => isset( $raw['available'] ) && '1' === Normalizer::latin_digits( (string) $raw['available'] ),
			'sort' => $sort,
			'page' => $page,
			'limit' => $limit,
			'slug' => isset( $raw['slug'] ) ? trim( (string) $raw['slug'] ) : '',
		];
	}

	/**
	 * مرتب‌سازی لیست DTO در حافظه (معادل products.sort در رفرنس) — برای ریل‌ها
	 * و لیست‌های دستی؛ کوئری WP با meta ordering همین منطق را روی دیتابیس اجرا می‌کند.
	 */
	public static function sort_dtos( array $dtos, string $sort = 'default' ): array {
		usort(
			$dtos,
			static function ( array $a, array $b ) use ( $sort ): int {
				if ( 'new' === $sort ) {
					return ( (int) ( $b['id'] ?? 0 ) ) <=> ( (int) ( $a['id'] ?? 0 ) );
				}
				$a_can = ! empty( $a['can_order'] );
				$b_can = ! empty( $b['can_order'] );
				if ( $a_can !== $b_can ) {
					return $b_can ? 1 : -1;
				}
				if ( $a_can && 'cheap' === $sort ) {
					return (float) $a['price'] <=> (float) $b['price'];
				}
				if ( $a_can && 'expensive' === $sort ) {
					return (float) $b['price'] <=> (float) $a['price'];
				}
				$a_stock = ! empty( $a['in_stock'] ) ? 1 : 0;
				$b_stock = ! empty( $b['in_stock'] ) ? 1 : 0;
				if ( $a_stock !== $b_stock ) {
					return $b_stock - $a_stock;
				}
				$a_img = ! empty( $a['image_is_original'] ) ? 1 : 0;
				$b_img = ! empty( $b['image_is_original'] ) ? 1 : 0;
				if ( $a_img !== $b_img ) {
					return $b_img - $a_img;
				}
				return ( (int) ( $b['id'] ?? 0 ) ) <=> ( (int) ( $a['id'] ?? 0 ) );
			}
		);
		return $dtos;
	}

	/** یافتن شناسه دسته‌های منطبق با کلیدواژه (برای حالت‌های خاص جستجو). */
	private static function find_category_ids_by_keywords( array $keywords ): array {
		if ( ! function_exists( 'get_terms' ) ) {
			return [];
		}
		$terms = get_terms(
			[
				'taxonomy' => 'product_cat',
				'hide_empty' => false,
			]
		);
		if ( ! is_array( $terms ) ) {
			return [];
		}
		$ids = [];
		foreach ( $terms as $term ) {
			$slug = isset( $term->slug ) ? (string) $term->slug : '';
			$name = isset( $term->name ) ? (string) $term->name : '';
			foreach ( $keywords as $keyword ) {
				if ( false !== strpos( $slug, $keyword ) || false !== strpos( $name, $keyword ) ) {
					$ids[] = (int) $term->term_id;
					break;
				}
			}
		}
		return $ids;
	}

	private static function build_meta_query( array $params, bool $with_facets ): array {
		$meta_query = [ 'relation' => 'AND' ];

		$q_terms = array_filter( explode( ' ', $params['q_normalized'] ), static function ( $term ) {
			return '' !== $term;
		} );
		foreach ( $q_terms as $term ) {
			$meta_query[] = [
				'key' => '_jaam_search_index',
				'value' => $term,
				'compare' => 'LIKE',
			];
		}

		if ( $with_facets ) {
			if ( $params['available'] ) {
				$meta_query[] = [ 'key' => '_jaam_can_order', 'value' => '1', 'compare' => '=' ];
			}
			if ( '' !== $params['brand'] ) {
				$meta_query[] = [ 'key' => '_jaam_brand', 'value' => $params['brand'], 'compare' => '=' ];
			}
			if ( '' !== $params['storage'] ) {
				$meta_query[] = [ 'key' => '_jaam_storage', 'value' => $params['storage'], 'compare' => '=' ];
			}
			if ( '' !== $params['ram'] ) {
				$meta_query[] = [ 'key' => '_jaam_ram', 'value' => $params['ram'], 'compare' => '=' ];
			}
			if ( $params['min'] > 0 ) {
				$meta_query[] = [ 'key' => '_jaam_price', 'value' => $params['min'], 'compare' => '>=', 'type' => 'DECIMAL' ];
			}
			if ( $params['max'] > 0 ) {
				$meta_query[] = [ 'key' => '_jaam_price', 'value' => $params['max'], 'compare' => '<=', 'type' => 'DECIMAL' ];
			}
			// عین رفرنس: با حضور بازه قیمت فقط قابل‌خریدها می‌مانند.
			if ( $params['min'] > 0 || $params['max'] > 0 ) {
				$meta_query[] = [ 'key' => '_jaam_can_order', 'value' => '1', 'compare' => '=' ];
			}
		}

		return count( $meta_query ) > 1 ? $meta_query : [];
	}

	/**
	 * مرتب‌سازی درون‌گروهی (قابل‌خریدها / بقیه) با یک meta_key منفرد WP_Query.
	 * WP_Query مرتب‌سازی چند-meta را قابل اتکا پشتیبانی نمی‌کند، پس دو گروه
	 * جدا کوئری می‌شوند و به هم چسبانده می‌شوند (قابل‌خریدها همیشه اول،
	 * عین products.sort رفرنس؛ مرتب‌سازی قیمتی ناموجودها را به انتها می‌برد).
	 *
	 * @return array{0:array,1:string} [orderby، meta_key]
	 */
	private static function group_order( string $sort ): array {
		switch ( $sort ) {
			case 'cheap':
				return [ [ 'meta_value_num' => 'ASC', 'date' => 'DESC' ], '_jaam_price' ];
			case 'expensive':
				return [ [ 'meta_value_num' => 'DESC', 'date' => 'DESC' ], '_jaam_price' ];
			default:
				return [ [ 'meta_value' => 'DESC', 'date' => 'DESC' ], '_jaam_has_image' ];
		}
	}

	/**
	 * اجرای کوئری روی ووکامرس.
	 *
	 * @return array{products:array,total:int,page:int,pages:int,brands:string[],storage:string[],ram:string[]}
	 */
	public static function query( array $raw_params ): array {
		$params = self::normalize_params( $raw_params );
		$empty = [
			'products' => [],
			'total' => 0,
			'page' => 1,
			'pages' => 1,
			'brands' => [],
			'storage' => [],
			'ram' => [],
		];

		if ( ! class_exists( 'WP_Query' ) || ! function_exists( 'wc_get_product' ) ) {
			return $empty;
		}

		$q_terms = array_filter( explode( ' ', $params['q_normalized'] ), static function ( $term ) {
			return '' !== $term;
		} );

		$tax_query = [];
		$extra_category_ids = null;
		if ( count( $q_terms ) === 1 && 'ساعت' === $params['q_normalized'] ) {
			$extra_category_ids = self::find_category_ids_by_keywords( [ 'watch', 'ساعت' ] );
		} elseif ( count( $q_terms ) === 1 && 'هدفون' === $params['q_normalized'] ) {
			$extra_category_ids = self::find_category_ids_by_keywords( [ 'handsf', 'هدفون', 'هندزفری' ] );
		}

		if ( null !== $extra_category_ids ) {
			if ( ! $extra_category_ids ) {
				return $empty;
			}
			$tax_query[] = [
				'taxonomy' => 'product_cat',
				'field' => 'term_id',
				'terms' => $extra_category_ids,
				'include_children' => true,
			];
		} elseif ( '' !== $params['category'] ) {
			$field = is_numeric( $params['category'] ) ? 'term_id' : 'slug';
			$tax_query[] = [
				'taxonomy' => 'product_cat',
				'field' => $field,
				'terms' => $params['category'],
				'include_children' => true,
			];
		}

		// حذف هندزفری‌ها وقتی iphone در کوئری است و airpod نیست (عین منطق رفرنس).
		$post__not_in = [];
		if ( in_array( 'iphone', $q_terms, true ) && ! in_array( 'airpod', $q_terms, true ) ) {
			$headphone_ids = self::find_category_ids_by_keywords( [ 'handsf', 'هدفون', 'هندزفری' ] );
			if ( $headphone_ids ) {
				$headphones = new \WP_Query(
					[
						'post_type' => 'product',
						'post_status' => 'publish',
						'fields' => 'ids',
						'posts_per_page' => 5000,
						'no_found_rows' => true,
						'tax_query' => [
							[ 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $headphone_ids, 'include_children' => true ],
						],
					]
				);
				$post__not_in = array_map( 'intval', (array) $headphones->posts );
			}
		}

		$base_args = [
			'post_type' => 'product',
			'post_status' => 'publish',
			'fields' => 'ids',
			'no_found_rows' => false,
		];
		if ( $tax_query ) {
			$base_args['tax_query'] = $tax_query;
		}
		$meta_facets = self::build_meta_query( $params, true );
		if ( $meta_facets ) {
			$base_args['meta_query'] = $meta_facets;
		}
		if ( $post__not_in ) {
			$base_args['post__not_in'] = $post__not_in;
		}
		if ( '' !== $params['slug'] ) {
			$base_args['post_name__in'] = [ $params['slug'] ];
		}
		// جستجوی airpod فقط برند اپل (عین رفرنس).
		if ( in_array( 'airpod', $q_terms, true ) ) {
			$base_args['meta_query'] = isset( $base_args['meta_query'] ) && is_array( $base_args['meta_query'] ) ? $base_args['meta_query'] : [ 'relation' => 'AND' ];
			$base_args['meta_query'][] = [ 'key' => '_jaam_brand', 'value' => 'اپل', 'compare' => '=' ];
		}

		// اجرای کوئری: «new» تک‌گروهی بر اساس تاریخ؛ بقیه دوگروهی (قابل‌خرید اول).
		$ordered_ids = [];
		$total = 0;
		if ( 'new' === $params['sort'] ) {
			$args = $base_args;
			$args['posts_per_page'] = $params['limit'];
			$args['paged'] = $params['page'];
			$args['orderby'] = 'date';
			$args['order'] = 'DESC';
			$query = new \WP_Query( $args );
			$total = (int) $query->found_posts;
			$ordered_ids = array_map( 'intval', (array) $query->posts );
			$pages_preview = max( 1, (int) ceil( $total / max( 1, $params['limit'] ) ) );
			if ( $params['page'] > $pages_preview && $total > 0 ) {
				// صفحه درخواستی بیرون از بازه بود: آخرین صفحه خوانده می‌شود (سازگار با clamp خروجی).
				$args['paged'] = $pages_preview;
				$last_query = new \WP_Query( $args );
				$ordered_ids = array_map( 'intval', (array) $last_query->posts );
			}
		} else {
			list( $group_orderby, $group_meta_key ) = self::group_order( $params['sort'] );

			$group_a = $base_args;
			$group_a['posts_per_page'] = -1;
			$group_a['paged'] = 1;
			$group_a['orderby'] = $group_orderby;
			$group_a['meta_key'] = $group_meta_key;
			$group_a['meta_query'] = isset( $group_a['meta_query'] ) && is_array( $group_a['meta_query'] ) ? $group_a['meta_query'] : [ 'relation' => 'AND' ];
			$group_a['meta_query'][] = [ 'key' => '_jaam_can_order', 'value' => '1', 'compare' => '=' ];

			$group_b = $base_args;
			$group_b['posts_per_page'] = -1;
			$group_b['paged'] = 1;
			$group_b['orderby'] = $group_orderby;
			$group_b['meta_key'] = $group_meta_key;
			$group_b['meta_query'] = isset( $group_b['meta_query'] ) && is_array( $group_b['meta_query'] ) ? $group_b['meta_query'] : [ 'relation' => 'AND' ];
			// گروه دوم: ایندکس شده ولی قابل‌خرید نیست.
			$group_b['meta_query'][] = [ 'key' => '_jaam_can_order', 'value' => '1', 'compare' => '!=' ];

			// گروه سوم: هنوز ایندکس نشده‌اند (متای _jaam_can_order ندارند). چون مرتب‌سازی
			// روی meta_key ناموجودها را از JOIN حذف می‌کند، این گروه جدا و بر اساس تاریخ
			// در انتهای فهرست می‌آید تا محصول پیش از بازسازی ایندکس (تب ۷) هم دیده شود.
			$group_c = $base_args;
			$group_c['posts_per_page'] = -1;
			$group_c['paged'] = 1;
			$group_c['orderby'] = 'date';
			$group_c['order'] = 'DESC';
			$group_c['meta_query'] = isset( $group_c['meta_query'] ) && is_array( $group_c['meta_query'] ) ? $group_c['meta_query'] : [ 'relation' => 'AND' ];
			$group_c['meta_query'][] = [ 'key' => '_jaam_can_order', 'compare' => 'NOT EXISTS' ];

			$query_a = new \WP_Query( $group_a );
			$query_b = new \WP_Query( $group_b );
			$query_c = new \WP_Query( $group_c );
			$ids_a = array_map( 'intval', (array) $query_a->posts );
			$ids_b = array_map( 'intval', (array) $query_b->posts );
			$ids_c = array_map( 'intval', (array) $query_c->posts );
			$total = (int) $query_a->found_posts + (int) $query_b->found_posts + (int) $query_c->found_posts;
			$ordered_ids = array_merge( $ids_a, $ids_b, $ids_c );
			// صفحه پیش از برش clamp می‌شود (عین رفرنس)؛ وگرنه صفحه بیرون از بازه،
			// فهرست خالی ولی شماره صفحه اصلاح‌شده برمی‌گرداند.
			$pages_count = max( 1, (int) ceil( $total / max( 1, $params['limit'] ) ) );
			$page = max( 1, min( $pages_count, $params['page'] ) );
			$offset = ( $page - 1 ) * $params['limit'];
			$ordered_ids = array_slice( $ordered_ids, $offset, $params['limit'] );
		}

		$pages = max( 1, (int) ceil( $total / max( 1, $params['limit'] ) ) );
		$page = max( 1, min( $pages, $params['page'] ) );

		// clamp صفحه در هر دو مسیر اجرا شده است (new: بازخوانی آخرین صفحه؛ دوگروهی: پیش از برش).
		if ( $ordered_ids && function_exists( 'update_post_meta_cache' ) ) {
			update_post_meta_cache( $ordered_ids );
		}

		$products = [];
		foreach ( $ordered_ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				$products[] = ProductAdapter::to_dto( $product );
			}
		}
		if ( 'new' !== $params['sort'] && $products ) {
			// بازمرتب‌سازی درون صفحه با همان منطق sort_dtos (حفظ گروه‌ها و قیمت).
			$products = self::sort_dtos( $products, $params['sort'] );
		}

		// Facets از مجموعه «جستجو+دسته» (بدون فیلترهای فرعی) — عین رفرنس.
		$facet_args = $base_args;
		$facet_args['posts_per_page'] = -1;
		$facet_args['paged'] = 1;
		$facet_args['fields'] = 'ids';
		$facet_args['no_found_rows'] = true;
		unset( $facet_args['orderby'], $facet_args['meta_key'] );
		if ( '' !== $params['slug'] ) {
			unset( $facet_args['post_name__in'] );
		}
		$facet_meta = self::build_meta_query( $params, false );
		// محدودیت خاص airpod (فقط برند اپل) در facets هم حفظ می‌شود.
		if ( in_array( 'airpod', $q_terms, true ) ) {
			$facet_meta = is_array( $facet_meta ) && $facet_meta ? $facet_meta : [ 'relation' => 'AND' ];
			$facet_meta[] = [ 'key' => '_jaam_brand', 'value' => 'اپل', 'compare' => '=' ];
		}
		if ( $facet_meta ) {
			$facet_args['meta_query'] = $facet_meta;
		} else {
			unset( $facet_args['meta_query'] );
		}

		$brands = [];
		$storage_list = [];
		$ram_list = [];
		$facet_query = new \WP_Query( $facet_args );
		$facet_ids = array_map( 'intval', (array) $facet_query->posts );
		if ( $facet_ids && function_exists( 'update_post_meta_cache' ) ) {
			update_post_meta_cache( $facet_ids );
		}
		foreach ( $facet_ids as $facet_id ) {
			if ( function_exists( 'get_post_meta' ) ) {
				$brand = (string) get_post_meta( $facet_id, '_jaam_brand', true );
				if ( '' !== $brand ) {
					$brands[ $brand ] = true;
				}
				$storage_value = (string) get_post_meta( $facet_id, '_jaam_storage', true );
				if ( '' !== $storage_value ) {
					$storage_list[ $storage_value ] = true;
				}
				$ram_value = (string) get_post_meta( $facet_id, '_jaam_ram', true );
				if ( '' !== $ram_value ) {
					$ram_list[ $ram_value ] = true;
				}
			}
		}

		$brands = array_keys( $brands );
		$storage_values = array_keys( $storage_list );
		usort(
			$storage_values,
			static function ( $a, $b ) {
				return (float) $a <=> (float) $b;
			}
		);
		$ram_values = array_keys( $ram_list );
		usort(
			$ram_values,
			static function ( $a, $b ) {
				return (float) $a <=> (float) $b;
			}
		);

		return [
			'products' => $products,
			'total' => $total,
			'page' => $page,
			'pages' => $pages,
			'brands' => $brands,
			'storage' => $storage_values,
			'ram' => $ram_values,
		];
	}
}
