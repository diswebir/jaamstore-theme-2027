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
 * - صفحه‌بندی کامل در SQL (posts_per_page محدود + offset گروهی)؛ کش فقط
 *   شمارنده گروه‌ها و facets را نگه می‌دارد و هیچ واکشی نامحدودی در کار نیست
 * - حالت‌های خاص رفرنس: «ساعت» تنها ← دسته ساعت، «هدفون» تنها ← هندزفری،
 *   iphone بدون airpod ← حذف هندزفری‌ها، airpod ← فقط برند اپل
 *   (در نسخه WP دسته‌ها از روی درخت واقعی سایت پیدا می‌شوند، نه اسلاگ هاردکد)
 *
 * این کلاس سازندهٔ کوئری کاتالوگ است و فیلترهای متا/تکسونومی ذاتِ آن‌اند؛
 * مسیر اصلی فروشگاه‌های بزرگ ایندکس جدولی CatalogIndex است و این مسیر
 * fallback کاتالوگ کوچک/بدون ایندکس است؛ فراخوانی‌های WP_Query با
 * phpcs:ignore خطی پوشش داده شده‌اند (بدون disable سراسری).
 *
 * @package JaamStore
 * @subpackage Catalog
 */

declare( strict_types=1 );

namespace JaamStore\Catalog;

/**
 * Collection query.
 */
class CollectionQuery {
	/**
	 * در این درخواست کوئری از ایندکس تایپ‌دار آمده است (CatalogIndex) یا نه.
	 *
	 * @var bool
	 */
	private static bool $table_driven = false;

	/**
	 * نرمال‌سازی و اعتبارسنجی پارامترهای خام ورودی (قابل تست بدون وردپرس).
	 *
	 * @param array<mixed> $raw Raw.
	 *
	 * @return array<mixed>
	 */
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
		// سقف ۵۰۰ هم‌خوان با سقف تنظیم per_page لیست قیمت روز (رفرنس: ۱۰۰ ثابت
		// برای daily-price و ۲۴ برای فروشگاه پیش‌فرض‌اند؛ سقف داخلی ۵۰۰ است تا
		// تنظیم ادمین تا ۵۰۰ واقعاً اعمال شود — ممیزی BUG-5).
		if ( $limit > 500 ) {
			$limit = 500;
		}

		$page = isset( $raw['page'] ) ? (int) Normalizer::latin_digits( (string) $raw['page'] ) : 1;
		if ( $page < 1 ) {
			$page = 1;
		}

		// جداکننده هزارگان (۵۰٬۰۰۰ / 50,000) پیش از تبدیل عددی حذف می‌شود.
		$parse_money = static function ( $value ): float {
			$digits = str_replace( array( ',', '٬' ), '', Normalizer::latin_digits( (string) $value ) );
			return (float) $digits;
		};
		$min         = isset( $raw['min'] ) ? $parse_money( $raw['min'] ) : 0.0;
		$max         = isset( $raw['max'] ) ? $parse_money( $raw['max'] ) : 0.0;
		if ( $min < 0 ) {
			$min = 0.0;
		}
		if ( $max < 0 ) {
			$max = 0.0;
		}

		$sort = isset( $raw['sort'] ) ? (string) $raw['sort'] : 'default';
		if ( ! in_array( $sort, array( 'default', 'new', 'cheap', 'expensive', 'manual' ), true ) ) {
			$sort = 'default';
		}

		// منبع ریل صفحه اصلی (فاز ۵): ویژه/تخفیف‌دار روی متاهای ایندکس.
		$source = isset( $raw['source'] ) ? (string) $raw['source'] : '';
		if ( ! in_array( $source, array( '', 'featured', 'sale' ), true ) ) {
			$source = '';
		}

		// فهرست دستی شناسه‌ها (ریل دستی پنل) — ترتیب ارسال حفظ می‌شود؛ سقف ۵۰ شناسه.
		$include = array();
		if ( isset( $raw['include'] ) ) {
			$raw_include = is_array( $raw['include'] ) ? $raw['include'] : explode( ',', (string) $raw['include'] );
			foreach ( $raw_include as $id ) {
				$id = (int) Normalizer::latin_digits( (string) $id );
				if ( $id > 0 && ! in_array( $id, $include, true ) ) {
					$include[] = $id;
				}
				if ( count( $include ) >= 50 ) {
					break;
				}
			}
		}
		// ریل دستی بدون sort صریح: ترتیب پنل عیناً حفظ می‌شود.
		if ( $include && ! isset( $raw['sort'] ) ) {
			$sort = 'manual';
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

		return array(
			'q'            => $q,
			'q_normalized' => Normalizer::normalize_search( $q ),
			'category'     => isset( $raw['category'] ) ? trim( (string) $raw['category'] ) : '',
			'brand'        => isset( $raw['brand'] ) ? trim( (string) $raw['brand'] ) : '',
			'storage'      => $storage,
			'ram'          => isset( $raw['ram'] ) ? AttributeMapper::normalize_ram_value( (string) $raw['ram'] ) : '',
			'min'          => $min,
			'max'          => $max,
			'available'    => isset( $raw['available'] ) && '1' === Normalizer::latin_digits( (string) $raw['available'] ),
			'source'       => $source,
			'include'      => $include,
			'sort'         => $sort,
			'page'         => $page,
			'limit'        => $limit,
			'slug'         => isset( $raw['slug'] ) ? trim( (string) $raw['slug'] ) : '',
		);
	}

	/**
	 * مدت کش کاتالوگ (ثانیه).
	 *
	 * @return int
	 */
	private static function cache_ttl(): int {
		$ttl = 300;
		if ( function_exists( 'apply_filters' ) ) {
			$ttl = (int) apply_filters( 'jaamstore_catalog_cache_ttl', $ttl );
		}
		return max( 0, $ttl );
	}

	/**
	 * نسخه ایندکس برای کلیدهای کش؛ با ذخیره محصول بالا می‌رود.
	 *
	 * @return int
	 */
	public static function cache_version(): int {
		$version = function_exists( 'get_option' ) ? (int) get_option( 'jaamstore_coll_ver', 1 ) : 1;
		return $version > 0 ? $version : 1;
	}

	/**
	 * بالا بردن نسخه کش کاتالوگ (ذخیره/ایندکس محصول و بازسازی ایندکس).
	 * در بازسازی گروهی حداکثر هر ۱۰ ثانیه یک بار (بقیه با $force در پایان بازسازی).
	 *
	 * @param bool $force Force.
	 *
	 * @return void
	 */
	public static function bump_cache_version( bool $force = false ): void {
		if ( ! function_exists( 'update_option' ) || ! function_exists( 'get_option' ) ) {
			return;
		}
		if ( ! $force && time() - (int) get_option( 'jaamstore_coll_ver_at', 0 ) < 10 ) {
			return;
		}
		update_option( 'jaamstore_coll_ver', self::cache_version() + 1 );
		update_option( 'jaamstore_coll_ver_at', time() );
	}

	/**
	 * Cache get.
	 *
	 * @param string $key Key.
	 *
	 * @return mixed
	 */
	private static function cache_get( string $key ) {
		return function_exists( 'get_transient' ) ? get_transient( $key ) : false;
	}

	/**
	 * Cache set.
	 *
	 * @param string $key Key.
	 * @param mixed  $value Value.
	 * @param int    $ttl Ttl.
	 *
	 * @return void
	 */
	private static function cache_set( string $key, $value, int $ttl ): void {
		if ( $ttl > 0 && function_exists( 'set_transient' ) ) {
			set_transient( $key, $value, $ttl );
		}
	}

	/**
	 * Cache key.
	 *
	 * @param array<mixed> $params Params.
	 * @param string       $kind Kind.
	 * @param mixed        $extra_category_ids Extra category ids.
	 *
	 * @return string
	 */
	private static function cache_key( array $params, string $kind, $extra_category_ids ): string {
		$material = array(
			'v'         => self::cache_version(),
			'kind'      => $kind,
			'q'         => $params['q_normalized'],
			'category'  => $params['category'],
			'extra'     => is_array( $extra_category_ids ) ? $extra_category_ids : null,
			'brand'     => $params['brand'],
			'storage'   => $params['storage'],
			'ram'       => $params['ram'],
			'min'       => $params['min'],
			'max'       => $params['max'],
			'available' => $params['available'],
			'source'    => $params['source'] ?? '',
			'include'   => $params['include'] ?? array(),
			'slug'      => $params['slug'],
			'sort'      => $params['sort'],
		);
		return 'jaam_coll_' . $kind . '_' . md5( (string) wp_json_encode( $material ) );
	}

	/**
	 * شناسه محصولات دسته هندزفری (حذف از نتایج iphone) — کش‌شده با نسخه ایندکس.
	 *
	 * @return array<mixed>
	 */
	private static function headphone_ids_cached(): array {
		if ( ! class_exists( 'WP_Query' ) ) {
			return array();
		}
		$key    = 'jaam_hphones_' . self::cache_version();
		$cached = self::cache_get( $key );
		if ( is_array( $cached ) ) {
			return array_map( 'intval', $cached );
		}
		$headphone_ids = self::find_category_ids_by_keywords( array( 'handsf', 'هدفون', 'هندزفری' ) );
		if ( ! $headphone_ids ) {
			return array();
		}
		$ids = self::fetch_ids_chunked(
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
				'tax_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
					array(
						'taxonomy'         => 'product_cat',
						'field'            => 'term_id',
						'terms'            => $headphone_ids,
						'include_children' => true,
					),
				),
			)
		);
		self::cache_set( $key, $ids, self::cache_ttl() );
		return $ids;
	}

	/** اندازه هر تکه واکشی شناسه (facets روی miss)؛ هیچ واکشی نامحدودی در مسیر کاتالوگ نیست. */
	private const ID_CHUNK = 500;

	/**
	 * واکشی شناسه‌ها در تکه‌های ۵۰۰تایی (صفحه‌بندی SQL) — جایگزین واکشی نامحدود.
	 * فقط روی miss کش برای facets/هندزفری استفاده می‌شود؛ صفحه محصول همیشه با
	 * posts_per_page محدود واکشی می‌شود.
	 *
	 * @param array<mixed> $args Args.
	 *
	 * @return array<mixed>
	 */
	private static function fetch_ids_chunked( array $args ): array {
		$args['fields']                 = 'ids';
		$args['posts_per_page']         = self::ID_CHUNK;
		$args['no_found_rows']          = true;
		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;
		unset( $args['offset'] );
		$ids   = array();
		$paged = 1;
		do {
			$args['paged'] = $paged;
			$query         = new \WP_Query( $args ); // phpcs:ignore WordPress.DB.SlowDBQuery -- مسیر fallback کاتالوگ بدون ایندکس (رجوع به داک‌بلاک فایل).
			$batch         = array_map( 'intval', (array) $query->posts );
			$ids           = array_merge( $ids, $batch );
			$batch_count   = count( $batch );
			++$paged;
		} while ( self::ID_CHUNK === $batch_count );
		return $ids;
	}

	/**
	 * آرگومان‌های یک گروه مرتب‌سازی: a=قابل‌خرید، b=ایندکس‌شده غیرقابل‌خرید،
	 * c=هنوز ایندکس نشده (بدون متای _jaam_can_order، بر اساس تاریخ در انتها).
	 *
	 * @param array<mixed> $base_args Base args.
	 * @param array<mixed> $params Params.
	 * @param string       $group Group.
	 *
	 * @return array<mixed>
	 */
	private static function group_args( array $base_args, array $params, string $group ): array {
		$args = $base_args;
		if ( 'c' === $group ) {
			$args['orderby'] = 'date';
			$args['order']   = 'DESC';
			$clause          = array(
				'key'     => '_jaam_can_order',
				'compare' => 'NOT EXISTS',
			);
		} else {
			list( $group_orderby, $group_meta_key ) = self::group_order( $params['sort'] );
			$args['orderby']                        = $group_orderby;
			$args['meta_key']                       = $group_meta_key; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
			$clause                                 = 'a' === $group
				? array(
					'key'     => '_jaam_can_order',
					'value'   => '1',
					'compare' => '=',
				)
				: array(
					'key'     => '_jaam_can_order',
					'value'   => '1',
					'compare' => '!=',
				);
		}
		$args['meta_query']   = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array( 'relation' => 'AND' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
		$args['meta_query'][] = $clause; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
		return $args;
	}

	/**
	 * شمارش مطابق‌ها با یک کوئری سبک (found_posts) — بدون واکشی همه ردیف‌ها.
	 *
	 * @param array<mixed> $args Args.
	 *
	 * @return int
	 */
	private static function count_query( array $args ): int {
		$args['posts_per_page']         = 1;
		$args['fields']                 = 'ids';
		$args['no_found_rows']          = false;
		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;
		unset( $args['offset'], $args['paged'] );
		$query = new \WP_Query( $args ); // phpcs:ignore WordPress.DB.SlowDBQuery -- مسیر fallback کاتالوگ بدون ایندکس (رجوع به داک‌بلاک فایل).
		return (int) $query->found_posts;
	}

	/**
	 * برش صفحه جاری از روی شمارنده گروه‌ها؛ هر کوئری حداکثر به اندازه سهم همان صفحه.
	 *
	 * @param array<mixed> $base_args Base args.
	 * @param array<mixed> $params Params.
	 * @param bool         $is_new Is new.
	 * @param array<mixed> $counts Counts.
	 * @param int          $page Page.
	 * @param int          $limit Limit.
	 *
	 * @return array<mixed>
	 */
	private static function fetch_page_ids( array $base_args, array $params, bool $is_new, array $counts, int $page, int $limit ): array {
		if ( $is_new ) {
			$args                   = $base_args;
			$args['posts_per_page'] = $limit;
			$args['paged']          = max( 1, $page );
			if ( ! empty( $params['include'] ) ) {
				// ترتیب دستی پنل (post__in) — WP_Query آن را عیناً حفظ می‌کند.
				$args['orderby'] = 'post__in';
				$args['order']   = 'ASC';
			} else {
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
			}
			$args['no_found_rows'] = true;
			unset( $args['offset'] );
			return array_map( 'intval', (array) ( new \WP_Query( $args ) )->posts ); // phpcs:ignore WordPress.DB.SlowDBQuery -- مسیر fallback کاتالوگ بدون ایندکس (رجوع به داک‌بلاک فایل).
		}

		$ids       = array();
		$skip      = ( $page - 1 ) * $limit;
		$remaining = $limit;
		foreach ( array( 'a', 'b', 'c' ) as $group ) {
			if ( $remaining <= 0 ) {
				break;
			}
			$count = (int) ( $counts[ $group ] ?? 0 );
			if ( $skip >= $count ) {
				$skip -= $count;
				continue;
			}
			$need = min( $remaining, $count - $skip );
			if ( $need > 0 ) {
				$args                   = self::group_args( $base_args, $params, $group );
				$args['posts_per_page'] = $need;
				$args['offset']         = $skip;
				$args['no_found_rows']  = true;
				unset( $args['paged'] );
				$ids        = array_merge( $ids, array_map( 'intval', (array) ( new \WP_Query( $args ) )->posts ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- مسیر fallback کاتالوگ بدون ایندکس (رجوع به داک‌بلاک فایل).
				$remaining -= $need;
			}
			$skip = 0;
		}
		return $ids;
	}

	/**
	 * ساخت payload کش روی miss: فقط شمارنده گروه‌ها + فهرست‌های facets (حجم کوچک).
	 * شناسه‌های صفحه در هر درخواست با کوئری محدود SQL واکشی می‌شوند، نه از کش.
	 * facets در مسیر دوگروهی از اجتماع گروه‌ها (همان مجموعه «جستجو+دسته» پس از
	 * فیلترهای فرعی، رفتار فعلی) و در مسیر slug/new از کوئری facets جدا می‌آید.
	 *
	 * @param array<mixed> $base_args Base args.
	 * @param array<mixed> $params Params.
	 * @param array<mixed> $q_terms Q terms.
	 * @param bool         $is_new Is new.
	 *
	 * @return array<mixed>
	 */
	private static function build_payload( array $base_args, array $params, array $q_terms, bool $is_new ): array {
		$payload = array(
			'total'   => 0,
			'counts'  => array(),
			'brands'  => array(),
			'storage' => array(),
			'ram'     => array(),
		);

		if ( $is_new ) {
			$payload['counts']['new'] = self::count_query( $base_args );
			$payload['total']         = $payload['counts']['new'];
			$facet_ids                = self::query_facet_ids( $base_args, $params, $q_terms );
		} else {
			foreach ( array( 'a', 'b', 'c' ) as $group ) {
				$payload['counts'][ $group ] = self::count_query( self::group_args( $base_args, $params, $group ) );
			}
			$payload['total'] = array_sum( $payload['counts'] );

			if ( '' === $params['slug'] ) {
				$facet_ids = array();
				foreach ( array( 'a', 'b', 'c' ) as $group ) {
					$facet_ids = array_merge( $facet_ids, self::fetch_ids_chunked( self::group_args( $base_args, $params, $group ) ) );
				}
			} else {
				$facet_ids = self::query_facet_ids( $base_args, $params, $q_terms );
			}
		}
		list( $payload['brands'], $payload['storage'], $payload['ram'] ) = self::compute_facet_lists( $facet_ids );

		return $payload;
	}

	/**
	 * کوئری مجموعه facets («جستجو+دسته» بدون فیلترهای فرعی) — مسیرهای slug و new؛ واکشی تکه‌ای.
	 *
	 * @param array<mixed> $base_args Base args.
	 * @param array<mixed> $params Params.
	 * @param array<mixed> $q_terms Q terms.
	 *
	 * @return array<mixed>
	 */
	private static function query_facet_ids( array $base_args, array $params, array $q_terms ): array {
		$facet_args = $base_args;
		unset( $facet_args['orderby'], $facet_args['meta_key'], $facet_args['offset'], $facet_args['paged'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
		if ( '' !== $params['slug'] ) {
			unset( $facet_args['post_name__in'] );
		}
		if ( self::$table_driven ) {
			// facets از مجموعه «جستجو+دسته» بدون فیلترهای فرعی: شناسه‌های تایپ‌دار
			// فقط با ترم جستجو (و قانون airpod) دوباره حل می‌شوند؛ دسته با tax_query می‌ماند.
			$facet_ids = CatalogIndex::query_ids(
				array(
					'terms'             => array_values( $q_terms ),
					'force_brand_apple' => in_array( 'airpod', $q_terms, true ),
				)
			);
			if ( null !== $facet_ids ) {
				if ( ! $facet_ids ) {
					return array();
				}
				$facet_args['post__in'] = $facet_ids;
				unset( $facet_args['meta_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
				return self::fetch_ids_chunked( $facet_args );
			}
		}
		$facet_meta = self::build_meta_query( $params, false );
		// محدودیت خاص airpod (فقط برند اپل) در facets هم حفظ می‌شود.
		if ( in_array( 'airpod', $q_terms, true ) ) {
			$facet_meta   = is_array( $facet_meta ) && $facet_meta ? $facet_meta : array( 'relation' => 'AND' );
			$facet_meta[] = array(
				'key'     => '_jaam_brand',
				'value'   => 'اپل',
				'compare' => '=',
			);
		}
		if ( $facet_meta ) {
			$facet_args['meta_query'] = $facet_meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
		} else {
			unset( $facet_args['meta_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
		}
		return self::fetch_ids_chunked( $facet_args );
	}

	/**
	 * محاسبه فهرست‌های facets از شناسه‌ها با یک بار prime کش متا.
	 *
	 * @param array<mixed> $facet_ids Facet ids.
	 *
	 * @return array<mixed>
	 */
	private static function compute_facet_lists( array $facet_ids ): array {
		$brands       = array();
		$storage_list = array();
		$ram_list     = array();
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
		return array( array_keys( $brands ), $storage_values, $ram_values );
	}

	/**
	 * مرتب‌سازی لیست DTO در حافظه  /**
	 * مرتب‌سازی لیست DTO در حافظه (معادل products.sort در رفرنس) — برای ریل‌ها
	 * و لیست‌های دستی؛ کوئری WP با meta ordering همین منطق را روی دیتابیس اجرا می‌کند.
	 *
	 * @param array<mixed> $dtos Dtos.
	 * @param string       $sort Sort.
	 *
	 * @return array<mixed>
	 */
	public static function sort_dtos( array $dtos, string $sort = 'default' ): array {
		// ریل دستی (فاز ۵): ترتیب پنل عیناً می‌ماند.
		if ( 'manual' === $sort ) {
			return $dtos;
		}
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

	/**
	 * یافتن شناسه دسته‌های منطبق با کلیدواژه (برای حالت‌های خاص جستجو) — memo درون‌درخواستی + کش ترنزینت با نسخه ایندکس.
	 *
	 * @param array<mixed> $keywords Keywords.
	 *
	 * @return array<mixed>
	 */
	private static function find_category_ids_by_keywords( array $keywords ): array {
		static $memo = array();
		$memo_key    = implode( '|', $keywords );
		if ( isset( $memo[ $memo_key ] ) ) {
			return $memo[ $memo_key ];
		}
		$cache_key = 'jaam_catkw_' . md5( $memo_key . '|' . self::cache_version() );
		$cached    = self::cache_get( $cache_key );
		if ( is_array( $cached ) ) {
			$memo[ $memo_key ] = $cached;
			return $cached;
		}

		$ids = array();
		if ( function_exists( 'get_terms' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
				)
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$slug = (string) $term->slug;
					$name = (string) $term->name;
					foreach ( $keywords as $keyword ) {
						if ( false !== strpos( $slug, $keyword ) || false !== strpos( $name, $keyword ) ) {
							$ids[] = (int) $term->term_id;
							break;
						}
					}
				}
			}
		}

		self::cache_set( $cache_key, $ids, self::cache_ttl() );
		$memo[ $memo_key ] = $ids;
		return $ids;
	}

	/**
	 * Build meta query.
	 *
	 * @param array<mixed> $params Params.
	 * @param bool         $with_facets With facets.
	 *
	 * @return array<mixed>
	 */
	private static function build_meta_query( array $params, bool $with_facets ): array {
		$meta_query = array( 'relation' => 'AND' );

		$q_terms = array_filter(
			explode( ' ', $params['q_normalized'] ),
			static function ( $term ) {
				return '' !== $term;
			}
		);
		foreach ( $q_terms as $term ) {
			$meta_query[] = array(
				'key'     => '_jaam_search_index',
				'value'   => $term,
				'compare' => 'LIKE',
			);
		}

		if ( $with_facets ) {
			if ( $params['available'] ) {
				$meta_query[] = array(
					'key'     => '_jaam_can_order',
					'value'   => '1',
					'compare' => '=',
				);
			}
			if ( '' !== $params['brand'] ) {
				$meta_query[] = array(
					'key'     => '_jaam_brand',
					'value'   => $params['brand'],
					'compare' => '=',
				);
			}
			if ( '' !== $params['storage'] ) {
				$meta_query[] = array(
					'key'     => '_jaam_storage',
					'value'   => $params['storage'],
					'compare' => '=',
				);
			}
			if ( '' !== $params['ram'] ) {
				$meta_query[] = array(
					'key'     => '_jaam_ram',
					'value'   => $params['ram'],
					'compare' => '=',
				);
			}
			if ( $params['min'] > 0 ) {
				$meta_query[] = array(
					'key'     => '_jaam_price',
					'value'   => $params['min'],
					'compare' => '>=',
					'type'    => 'DECIMAL',
				);
			}
			if ( $params['max'] > 0 ) {
				$meta_query[] = array(
					'key'     => '_jaam_price',
					'value'   => $params['max'],
					'compare' => '<=',
					'type'    => 'DECIMAL',
				);
			}
			// عین رفرنس: با حضور بازه قیمت فقط قابل‌خریدها می‌مانند.
			if ( $params['min'] > 0 || $params['max'] > 0 ) {
				$meta_query[] = array(
					'key'     => '_jaam_can_order',
					'value'   => '1',
					'compare' => '=',
				);
			}
			// منبع ریل صفحه اصلی (فاز ۵).
			if ( 'featured' === ( $params['source'] ?? '' ) ) {
				$meta_query[] = array(
					'key'     => '_jaam_featured',
					'value'   => '1',
					'compare' => '=',
				);
			} elseif ( 'sale' === ( $params['source'] ?? '' ) ) {
				$meta_query[] = array(
					'key'     => '_jaam_on_sale',
					'value'   => '1',
					'compare' => '=',
				);
			}
		}

		return count( $meta_query ) > 1 ? $meta_query : array();
	}

	/**
	 * مرتب‌سازی درون‌گروهی (قابل‌خریدها / بقیه) با یک meta_key منفرد WP_Query.
	 * WP_Query مرتب‌سازی چند-meta را قابل اتکا پشتیبانی نمی‌کند، پس دو گروه
	 * جدا کوئری می‌شوند و به هم چسبانده می‌شوند (قابل‌خریدها همیشه اول،
	 * عین products.sort رفرنس؛ مرتب‌سازی قیمتی ناموجودها را به انتها می‌برد).
	 *
	 * @return array{0:array<mixed>,1:string} [orderby، meta_key]
	 *
	 * @param string $sort Sort.
	 */
	private static function group_order( string $sort ): array {
		switch ( $sort ) {
			case 'cheap':
				return array(
					array(
						'meta_value_num' => 'ASC',
						'date'           => 'DESC',
					),
					'_jaam_price',
				);
			case 'expensive':
				return array(
					array(
						'meta_value_num' => 'DESC',
						'date'           => 'DESC',
					),
					'_jaam_price',
				);
			default:
				return array(
					array(
						'meta_value' => 'DESC', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
						'date'       => 'DESC',
					),
					'_jaam_has_image',
				);
		}
	}

	/**
	 * اجرای کوئری روی ووکامرس.
	 *
	 * @return array{products:array<mixed>,total:int,page:int,pages:int,brands:string[],storage:string[],ram:string[]}
	 *
	 * @param array<mixed> $raw_params Raw params.
	 */
	public static function query( array $raw_params ): array {
		$params = self::normalize_params( $raw_params );
		$empty  = array(
			'products' => array(),
			'total'    => 0,
			'page'     => 1,
			'pages'    => 1,
			'brands'   => array(),
			'storage'  => array(),
			'ram'      => array(),
		);

		if ( ! class_exists( 'WP_Query' ) || ! function_exists( 'wc_get_product' ) ) {
			return $empty;
		}

		$q_terms = array_filter(
			explode( ' ', (string) ( $params['q_normalized'] ?? '' ) ),
			static function ( $term ) {
				return '' !== $term;
			}
		);

		$tax_query          = array();
		$extra_category_ids = null;
		if ( count( $q_terms ) === 1 && 'ساعت' === $params['q_normalized'] ) {
			$extra_category_ids = self::find_category_ids_by_keywords( array( 'watch', 'ساعت' ) );
		} elseif ( count( $q_terms ) === 1 && 'هدفون' === $params['q_normalized'] ) {
			$extra_category_ids = self::find_category_ids_by_keywords( array( 'handsf', 'هدفون', 'هندزفری' ) );
		}

		if ( null !== $extra_category_ids ) {
			if ( ! $extra_category_ids ) {
				return $empty;
			}
			$tax_query[] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'term_id',
				'terms'            => $extra_category_ids,
				'include_children' => true,
			);
		} elseif ( '' !== $params['category'] ) {
			$field       = is_numeric( $params['category'] ) ? 'term_id' : 'slug';
			$tax_query[] = array(
				'taxonomy'         => 'product_cat',
				'field'            => $field,
				'terms'            => $params['category'],
				'include_children' => true,
			);
		}

		// حذف هندزفری‌ها وقتی iphone در کوئری است و airpod نیست (عین منطق رفرنس)؛ شناسه‌ها کش می‌شوند.
		$post__not_in = array();
		if ( in_array( 'iphone', $q_terms, true ) && ! in_array( 'airpod', $q_terms, true ) ) {
			$post__not_in = self::headphone_ids_cached();
		}

		$base_args = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			// خروجی فقط شناسه است؛ prime کش متا/ترم در WP_Query بیهوده است (متا برای برش صفحه و facets جدا prime می‌شود).
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( $tax_query ) {
			$base_args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
		}
		// مسیر تایپ‌دار (بند B): جستجو و همه فست‌ها از جدول CatalogIndex حل
		// می‌شوند و به post__in تبدیل می‌گردند؛ meta_query جستجو/فست دیگر ساخته
		// نمی‌شود. اگر جدول در دسترس نبود (مثلاً محیط تست) مسیر قدیمی متا فعال است.
		self::$table_driven = false;
		$needs_index        = (bool) $q_terms
			|| '' !== $params['brand']
			|| '' !== $params['storage']
			|| '' !== $params['ram']
			|| $params['min'] > 0
			|| $params['max'] > 0
			|| $params['available']
			|| in_array( 'featured', array( (string) ( $params['source'] ?? '' ) ), true )
			|| in_array( 'sale', array( (string) ( $params['source'] ?? '' ) ), true );
		if ( $needs_index && CatalogIndex::ensure_ready() ) {
			$table_ids = CatalogIndex::query_ids(
				array(
					'terms'             => array_values( $q_terms ),
					'brand'             => $params['brand'],
					'storage'           => $params['storage'],
					'ram'               => $params['ram'],
					'min'               => $params['min'],
					'max'               => $params['max'],
					'available'         => $params['available'],
					'require_orderable' => $params['min'] > 0 || $params['max'] > 0,
					'source'            => (string) ( $params['source'] ?? '' ),
					'force_brand_apple' => in_array( 'airpod', $q_terms, true ),
				)
			);
			if ( null !== $table_ids ) {
				if ( ! empty( $params['include'] ) ) {
					$include   = array_map( 'intval', (array) $params['include'] );
					$table_ids = array_values(
						array_filter(
							$include,
							static function ( $id ) use ( $table_ids ) {
								return in_array( $id, $table_ids, true );
							}
						)
					);
				}
				if ( ! $table_ids ) {
					return $empty;
				}
				$base_args['post__in'] = $table_ids;
				self::$table_driven    = true;
			}
		}

		if ( ! self::$table_driven ) {
			$meta_facets = self::build_meta_query( $params, true );
			if ( $meta_facets ) {
				$base_args['meta_query'] = $meta_facets; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
			}
		}
		if ( $post__not_in ) {
			$base_args['post__not_in'] = $post__not_in;
		}
		if ( '' !== $params['slug'] ) {
			$base_args['post_name__in'] = array( $params['slug'] );
		}
		if ( ! empty( $params['include'] ) && ! self::$table_driven ) {
			$base_args['post__in'] = $params['include'];
		}
		// جستجوی airpod فقط برند اپل (عین رفرنس) — در مسیر تایپ‌دار force_brand_apple همین کار را کرد.
		if ( in_array( 'airpod', $q_terms, true ) && ! self::$table_driven ) {
			// @phpstan-ignore-next-line -- meta_query ممکن است در مسیر fallback ست نشده باشد؛ این گارد دفاعی عمداً نگه داشته شده است.
			$base_args['meta_query']   = isset( $base_args['meta_query'] ) && is_array( $base_args['meta_query'] ) ? $base_args['meta_query'] : array( 'relation' => 'AND' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
			$base_args['meta_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- مسیر fallback بدون ایندکس (رجوع به داک‌بلاک فایل).
				'key'     => '_jaam_brand',
				'value'   => 'اپل',
				'compare' => '=',
			);
		}

		// کش ترنزینت فقط شمارنده گروه‌ها و facets را نگه می‌دارد (کلید هش فیلتر + نسخه
		// ایندکس)؛ شناسه‌های صفحه جاری در هر درخواست با کوئری محدود SQL (صفحه‌بندی در
		// دیتابیس، بدون واکشی نامحدود و بدون برش در PHP) واکشی می‌شوند.
		// ریل دستی (include) مثل مسیر new تک‌کوئری است تا ترتیب پنل حفظ شود.
		$is_new    = 'new' === $params['sort'] || ! empty( $params['include'] );
		$cache_key = self::cache_key( $params, $is_new ? 'new2' : 'groups2', $extra_category_ids );
		$payload   = self::cache_get( $cache_key );
		if ( ! is_array( $payload ) || ! isset( $payload['counts'] ) ) {
			$payload = self::build_payload( $base_args, $params, $q_terms, $is_new );
			self::cache_set( $cache_key, $payload, self::cache_ttl() );
		}

		$total       = (int) ( $payload['total'] ?? 0 );
		$pages       = max( 1, (int) ceil( $total / max( 1, $params['limit'] ) ) );
		$page        = max( 1, min( $pages, $params['page'] ) );
		$ordered_ids = self::fetch_page_ids( $base_args, $params, $is_new, (array) ( $payload['counts'] ?? array() ), $page, $params['limit'] );

		if ( $ordered_ids && function_exists( 'update_post_meta_cache' ) ) {
			update_post_meta_cache( $ordered_ids );
		}

		$products = array();
		foreach ( $ordered_ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				$products[] = ProductAdapter::to_dto( $product );
			}
		}
		if ( 'new' !== $params['sort'] && 'manual' !== $params['sort'] && $products ) {
			// بازمرتب‌سازی درون صفحه با همان منطق sort_dtos (حفظ گروه‌ها و قیمت).
			$products = self::sort_dtos( $products, $params['sort'] );
		}

		$brands         = (array) ( $payload['brands'] ?? array() );
		$storage_values = (array) ( $payload['storage'] ?? array() );
		$ram_values     = (array) ( $payload['ram'] ?? array() );

		return array(
			'products' => $products,
			'total'    => $total,
			'page'     => $page,
			'pages'    => $pages,
			'brands'   => $brands,
			'storage'  => $storage_values,
			'ram'      => $ram_values,
		);
	}
}
