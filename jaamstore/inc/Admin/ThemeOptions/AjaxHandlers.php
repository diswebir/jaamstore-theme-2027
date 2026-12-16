<?php
declare( strict_types=1 );
/**
 * هندلرهای AJAX پنل کلاسیک جم استور.
 *
 * همه اکشن‌ها: نیازمند manage_options + nonce یکتای پنل (jaam_admin_nonce).
 * - jaam_save_options           ذخیره آنی یک تب
 * - jaam_reset_options_section  بازنشانی یک تب به پیش‌فرض رفرنس
 * - jaam_search_products        جستجوی AJAX محصول (انتخابگر دستی ریل‌ها)
 * - jaam_search_categories      جستجوی AJAX دسته ووکامرس
 * - jaam_search_post_categories جستجوی AJAX دسته نوشته‌های مجله (تب ۴ ← مجله)
 * - jaam_create_system_pages    ساخت برگه‌های سیستمی خالی (Permalinks)
 * - jaam_rebuild_index          بازسازی ایندکس جستجوی فارسی (ProductAdapter)
 * - jaam_import_options         درون‌ریزی JSON تنظیمات
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Catalog\ProductAdapter;
use JaamStore\Setup\Permalinks;

class AjaxHandlers {

	public static function register(): void {
		add_action( 'wp_ajax_jaam_save_options', [ __CLASS__, 'save_options' ] );
		add_action( 'wp_ajax_jaam_reset_options_section', [ __CLASS__, 'reset_section' ] );
		add_action( 'wp_ajax_jaam_search_products', [ __CLASS__, 'search_products' ] );
		add_action( 'wp_ajax_jaam_search_categories', [ __CLASS__, 'search_categories' ] );
		add_action( 'wp_ajax_jaam_search_post_categories', [ __CLASS__, 'search_post_categories' ] );
		add_action( 'wp_ajax_jaam_create_system_pages', [ __CLASS__, 'create_system_pages' ] );
		add_action( 'wp_ajax_jaam_rebuild_index', [ __CLASS__, 'rebuild_index' ] );
		add_action( 'wp_ajax_jaam_import_options', [ __CLASS__, 'import_options' ] );
	}

	private static function guard(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'دسترسی کافی ندارید.', 'jaamstore' ) ], 403 );
		}
		check_ajax_referer( 'jaam_admin_nonce' );
		return true;
	}

	/**
	 * کنترل هم‌زمانی (optimistic locking): فرم باید revision نمایش‌داده‌شده را
	 * برگرداند؛ اگر تب دیگری در این فاصله ذخیره کرده باشد، ذخیره با 409 رد می‌شود.
	 */
	private static function guard_revision(): void {
		$raw = isset( $_POST['revision'] ) ? wp_unslash( $_POST['revision'] ) : ( isset( $_POST['jaam_revision'] ) ? wp_unslash( $_POST['jaam_revision'] ) : null );
		// آرایه هرگز revision معتبر نیست؛ (int)آرایه برابر ۱ می‌شد و در revision=۱ قفل را دور می‌زد.
		$sent = is_scalar( $raw ) ? (int) $raw : -1;
		if ( $sent !== OptionsSchema::revision() ) {
			wp_send_json_error( [ 'message' => __( 'تنظیمات در جای دیگری تغییر کرده است؛ صفحه را تازه کنید و دوباره ذخیره کنید.', 'jaamstore' ) ], 409 );
		}
	}

	/** مقدار اسکالر امن از POST (آرایه هرگز به توابع رشته‌ای نمی‌رسد؛ sanitize_key روی آرایه فتال می‌دهد). */
	private static function post_string( string $key ): string {
		if ( ! isset( $_POST[ $key ] ) ) {
			return '';
		}
		$value = wp_unslash( $_POST[ $key ] );
		return is_scalar( $value ) ? (string) $value : '';
	}

	public static function save_options(): void {
		self::guard();

		$section = sanitize_key( self::post_string( 'section' ) );
		if ( ! isset( OptionsSchema::sections()[ $section ] ) || 'tools' === $section ) {
			wp_send_json_error( [ 'message' => __( 'تب ارسال‌شده معتبر نیست.', 'jaamstore' ) ], 400 );
		}

		$input = isset( $_POST['jaam_options'][ $section ] ) && is_array( $_POST['jaam_options'][ $section ] )
			? wp_unslash( $_POST['jaam_options'][ $section ] )
			: [];

		self::guard_revision();

		$sanitized = OptionsSchema::sanitize_section( $section, $input, true );
		if ( ! OptionsSchema::update_section( $section, $sanitized ) ) {
			wp_send_json_error( [ 'message' => __( 'ذخیره تنظیمات ناموفق بود.', 'jaamstore' ) ], 500 );
		}

		wp_send_json_success(
			[
				'message' => __( 'تنظیمات این تب ذخیره شد.', 'jaamstore' ),
				'section' => $section,
				'revision' => OptionsSchema::revision(),
			]
		);
	}

	public static function reset_section(): void {
		self::guard();

		$section = sanitize_key( self::post_string( 'section' ) );
		if ( ! isset( OptionsSchema::sections()[ $section ] ) || 'tools' === $section ) {
			wp_send_json_error( [ 'message' => __( 'تب ارسال‌شده معتبر نیست.', 'jaamstore' ) ], 400 );
		}

		self::guard_revision();

		if ( ! OptionsSchema::reset_section( $section ) ) {
			wp_send_json_error( [ 'message' => __( 'بازنشانی ناموفق بود.', 'jaamstore' ) ], 500 );
		}

		wp_send_json_success( [ 'message' => __( 'این تب به پیش‌فرض برگشت.', 'jaamstore' ), 'section' => $section, 'revision' => OptionsSchema::revision() ] );
	}

	public static function search_products(): void {
		self::guard();

		$query = sanitize_text_field( self::post_string( 'q' ) );
		$items = [];

		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $query ) : strlen( $query ) ) >= 2 && class_exists( 'WP_Query' ) ) {
			// جستجوی استاندارد وردپرس روی عنوان/اسلاگ + تطابق نرمال‌شده روی ایندکس برای فارسی/لاتین.
			$args = [
				'post_type' => 'product',
				'post_status' => 'publish',
				'posts_per_page' => 10,
				'no_found_rows' => true,
				'orderby' => 'date',
				'order' => 'DESC',
			];
			$normalized = \JaamStore\Catalog\Normalizer::normalize_search( $query );
			$terms      = array_values( array_filter( explode( ' ', $normalized ) ) );
			$typed_ids  = null;
			if ( $terms && \JaamStore\Catalog\CatalogIndex::ensure_ready() ) {
				$typed_ids = \JaamStore\Catalog\CatalogIndex::query_ids( [ 'terms' => $terms ] );
			}
			if ( null !== $typed_ids ) {
				// مسیر تایپ‌دار (بند B): LIKE روی postmeta حذف شد؛ خالی یعنی بدون نتیجه
				// (و مسیر fallback عنوان پایین‌تر همچنان فعال است).
				$args['post__in'] = $typed_ids ? $typed_ids : [ 0 ];
			} elseif ( $terms ) {
				$meta_query = [ 'relation' => 'AND' ];
				foreach ( $terms as $term ) {
					$meta_query[] = [ 'key' => '_jaam_search_index', 'value' => $term, 'compare' => 'LIKE' ];
				}
				$args['meta_query'] = $meta_query;
			} else {
				$args['s'] = $query;
			}

			$product_query = new \WP_Query( $args );
			foreach ( (array) $product_query->posts as $post ) {
				$items[] = self::product_item( (int) $post->ID );
			}
			if ( ! $items ) {
				// محصولاتی که ایندکس جستجو ندارند (پیش از فعال‌سازی قالب ساخته شده‌اند)
				// با جستجوی عنوان وردپرس هم پیدا شوند؛ بازسازی کامل با دکمه تب ۷ ممکن است.
				$fallback_query = new \WP_Query(
					[
						'post_type' => 'product',
						'post_status' => 'publish',
						'posts_per_page' => 10,
						'no_found_rows' => true,
						's' => $query,
						'orderby' => 'date',
						'order' => 'DESC',
					]
				);
				foreach ( (array) $fallback_query->posts as $post ) {
					$items[] = self::product_item( (int) $post->ID );
				}
			}
		}

		wp_send_json_success( [ 'items' => array_values( array_filter( $items ) ) ] );
	}

	private static function product_item( int $id ): ?array {
		$title = function_exists( 'get_the_title' ) ? (string) get_the_title( $id ) : '';
		if ( '' === $title ) {
			return null;
		}
		$image = '';
		$sub = '';
		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$dto = ProductAdapter::to_dto( $product );
				$image = is_scalar( $dto['image'] ?? null ) ? (string) $dto['image'] : '';
				$sub = is_scalar( $dto['price_label'] ?? null ) ? (string) $dto['price_label'] : '';
			}
		}
		return [
			'id' => $id,
			'title' => $title,
			'sub' => $sub,
			'image' => $image,
		];
	}

	public static function search_categories(): void {
		self::search_terms( 'product_cat' );
	}

	public static function search_post_categories(): void {
		self::search_terms( 'category' );
	}

	private static function search_terms( string $taxonomy ): void {
		self::guard();

		$query = sanitize_text_field( self::post_string( 'q' ) );
		$items = [];
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $query ) : strlen( $query ) ) >= 2 && function_exists( 'get_terms' ) ) {
			$terms = get_terms(
				[
					'taxonomy' => $taxonomy,
					'hide_empty' => false,
					'search' => $query,
					'number' => 10,
				]
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$items[] = [
						'id' => (int) $term->term_id,
						'title' => (string) $term->name,
						'sub' => (string) $term->slug,
						'image' => '',
					];
				}
			}
		}

		wp_send_json_success( [ 'items' => $items ] );
	}

	public static function create_system_pages(): void {
		self::guard();

		$result = Permalinks::create_system_pages();
		wp_send_json_success(
			[
				'message' => __( 'برگه‌های سیستمی آماده شدند.', 'jaamstore' ),
				'created' => $result['created'],
				'skipped' => $result['skipped'],
				'created_count' => count( $result['created'] ),
				'skipped_count' => count( $result['skipped'] ),
			]
		);
	}

	public static function rebuild_index(): void {
		self::guard();

		$paged = max( 1, (int) self::post_string( 'paged' ) );

		// بازسازی بچِ قابل ادامه: در هر درخواست چند بچ ۳۰تایی تا سقف زمانی،
		// با cursor برگشتی؛ فرانت تا done شدن ادامه می‌دهد.
		$deadline = time() + 20;
		$done = false;
		$total = 0;
		do {
			$result = ProductAdapter::rebuild_batch( $paged );
			$paged = (int) $result['paged'];
			$done = (bool) $result['done'];
			$total = (int) $result['total'];
		} while ( ! $done && time() < $deadline );

		if ( $done ) {
			$message = sprintf(
				/* translators: %d: تعداد محصولات ایندکس‌شده */
				__( 'ایندکس جستجو برای %d محصول بازسازی شد.', 'jaamstore' ),
				$total
			);
		} else {
			$message = __( 'بازسازی ایندکس در حال انجام است…', 'jaamstore' );
		}

		wp_send_json_success(
			[
				'message' => $message,
				'count' => $total,
				'done' => $done,
				'paged' => $paged,
			]
		);
	}

	public static function import_options(): void {
		self::guard();
		self::guard_revision();

		$json = self::post_string( 'json' );
		$sanitized = OptionsSchema::sanitize_import( $json );
		if ( null === $sanitized ) {
			wp_send_json_error( [ 'message' => __( 'فایل JSON معتبر نیست.', 'jaamstore' ) ], 400 );
		}

		if ( ! function_exists( 'update_option' ) || ! update_option( OptionsSchema::OPTION_KEY, $sanitized, false ) ) {
			// update_option اگر مقدار بدون تغییر باشد false می‌دهد؛ فقط وقتی مقدار
			// فعلی دقیقاً همان درون‌ریزی‌شده است موفق حساب می‌شود (نه صرف وجود کلید).
			$current = function_exists( 'get_option' ) ? get_option( OptionsSchema::OPTION_KEY, null ) : null;
			if ( $current !== $sanitized ) {
				wp_send_json_error( [ 'message' => __( 'درون‌ریزی تنظیمات ناموفق بود.', 'jaamstore' ) ], 500 );
			}
		}

		OptionsSchema::bump_revision();

		wp_send_json_success( [ 'message' => __( 'تنظیمات درون‌ریزی شد.', 'jaamstore' ), 'revision' => OptionsSchema::revision() ] );
	}
}
