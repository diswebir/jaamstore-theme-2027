<?php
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

declare( strict_types=1 );

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Catalog\ProductAdapter;
use JaamStore\Setup\Permalinks;

/**
 * Ajax handlers.
 */
class AjaxHandlers {

	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_ajax_jaam_save_options', array( __CLASS__, 'save_options' ) );
		add_action( 'wp_ajax_jaam_reset_options_section', array( __CLASS__, 'reset_section' ) );
		add_action( 'wp_ajax_jaam_search_products', array( __CLASS__, 'search_products' ) );
		add_action( 'wp_ajax_jaam_search_categories', array( __CLASS__, 'search_categories' ) );
		add_action( 'wp_ajax_jaam_search_post_categories', array( __CLASS__, 'search_post_categories' ) );
		add_action( 'wp_ajax_jaam_create_system_pages', array( __CLASS__, 'create_system_pages' ) );
		add_action( 'wp_ajax_jaam_rebuild_index', array( __CLASS__, 'rebuild_index' ) );
		add_action( 'wp_ajax_jaam_import_options', array( __CLASS__, 'import_options' ) );
	}

	/**
	 * Guard.
	 *
	 * @return bool
	 */
	private static function guard(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی کافی ندارید.', 'jaamstore' ) ), 403 );
		}
		check_ajax_referer( 'jaam_admin_nonce' );
		return true;
	}

	/**
	 * کنترل هم‌زمانی (optimistic locking): فرم باید revision نمایش‌داده‌شده را
	 * برگرداند؛ اگر تب دیگری در این فاصله ذخیره کرده باشد، ذخیره با 409 رد می‌شود.
	 */
	/**
	 * Guard revision.
	 *
	 * @return void
	 */
	private static function guard_revision(): void {
		// نانس در guard() (check_ajax_referer) در همه فراخواننده‌ها پیش از این متد بررسی می‌شود.
		$raw = null;
		if ( isset( $_POST['revision'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- نانس در guard() بررسی شده است.
			// آرایه هرگز revision معتبر نیست؛ (int)آرایه برابر ۱ می‌شد و در revision=۱ قفل را دور می‌زد.
			$raw = ! is_array( $_POST['revision'] ) ? sanitize_text_field( wp_unslash( $_POST['revision'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- نانس در guard() بررسی شده است.
		} elseif ( isset( $_POST['jaam_revision'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- نانس در guard() بررسی شده است.
			$raw = ! is_array( $_POST['jaam_revision'] ) ? sanitize_text_field( wp_unslash( $_POST['jaam_revision'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- نانس در guard() بررسی شده است.
		}
		$sent = null === $raw ? -1 : (int) $raw;
		if ( OptionsSchema::revision() !== $sent ) {
			wp_send_json_error( array( 'message' => __( 'تنظیمات در جای دیگری تغییر کرده است؛ صفحه را تازه کنید و دوباره ذخیره کنید.', 'jaamstore' ) ), 409 );
		}
	}

	/** مقدار اسکالر امن از POST (آرایه هرگز به توابع رشته‌ای نمی‌رسد؛ sanitize_key روی آرایه فتال می‌دهد). */
	/**
	 * Post string.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function post_string( string $key ): string {
		return isset( $_POST[ $key ] ) && ! is_array( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- نانس در guard() پیش از فراخوانی بررسی شده است.
	}

	/**
	 * Save options.
	 *
	 * @return void
	 */
	public static function save_options(): void {
		self::guard();

		$section = sanitize_key( self::post_string( 'section' ) );
		if ( ! isset( OptionsSchema::sections()[ $section ] ) || 'tools' === $section ) {
			wp_send_json_error( array( 'message' => __( 'تب ارسال‌شده معتبر نیست.', 'jaamstore' ) ), 400 );
		}

		$input = isset( $_POST['jaam_options'][ $section ] ) && is_array( $_POST['jaam_options'][ $section ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- نانس در guard() بررسی شده است.
			? wp_unslash( $_POST['jaam_options'][ $section ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- نانس در guard() بررسی و آرایه در sanitize_section پاک‌سازی می‌شود.
			: array();

		self::guard_revision();

		$sanitized = OptionsSchema::sanitize_section( $section, $input, true );
		if ( ! OptionsSchema::update_section( $section, $sanitized ) ) {
			wp_send_json_error( array( 'message' => __( 'ذخیره تنظیمات ناموفق بود.', 'jaamstore' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'message'  => __( 'تنظیمات این تب ذخیره شد.', 'jaamstore' ),
				'section'  => $section,
				'revision' => OptionsSchema::revision(),
			)
		);
	}

	/**
	 * Reset section.
	 *
	 * @return void
	 */
	public static function reset_section(): void {
		self::guard();

		$section = sanitize_key( self::post_string( 'section' ) );
		if ( ! isset( OptionsSchema::sections()[ $section ] ) || 'tools' === $section ) {
			wp_send_json_error( array( 'message' => __( 'تب ارسال‌شده معتبر نیست.', 'jaamstore' ) ), 400 );
		}

		self::guard_revision();

		if ( ! OptionsSchema::reset_section( $section ) ) {
			wp_send_json_error( array( 'message' => __( 'بازنشانی ناموفق بود.', 'jaamstore' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'message'  => __( 'این تب به پیش‌فرض برگشت.', 'jaamstore' ),
				'section'  => $section,
				'revision' => OptionsSchema::revision(),
			)
		);
	}

	/**
	 * Search products.
	 *
	 * @return void
	 */
	public static function search_products(): void {
		self::guard();

		$query = sanitize_text_field( self::post_string( 'q' ) );
		$items = array();

		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $query ) : strlen( $query ) ) >= 2 && class_exists( 'WP_Query' ) ) {
			// جستجوی استاندارد وردپرس روی عنوان/اسلاگ + تطابق نرمال‌شده روی ایندکس برای فارسی/لاتین.
			$args       = array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 10,
				'no_found_rows'  => true,
				'orderby'        => 'date',
				'order'          => 'DESC',
			);
			$normalized = \JaamStore\Catalog\Normalizer::normalize_search( $query );
			$terms      = array_values( array_filter( explode( ' ', $normalized ) ) );
			$typed_ids  = null;
			if ( $terms && \JaamStore\Catalog\CatalogIndex::ensure_ready() ) {
				$typed_ids = \JaamStore\Catalog\CatalogIndex::query_ids( array( 'terms' => $terms ) );
			}
			if ( null !== $typed_ids ) {
				// مسیر تایپ‌دار (بند B): LIKE روی postmeta حذف شد؛ خالی یعنی بدون نتیجه
				// (و مسیر fallback عنوان پایین‌تر همچنان فعال است).
				$args['post__in'] = $typed_ids ? $typed_ids : array( 0 );
			} elseif ( $terms ) {
				$meta_query = array( 'relation' => 'AND' );
				foreach ( $terms as $term ) {
					$meta_query[] = array(
						'key'     => '_jaam_search_index',
						'value'   => $term,
						'compare' => 'LIKE',
					);
				}
				$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- جستجو روی ستون ایندکس داخلی _jaam_search_index انجام می‌شود.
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
					array(
						'post_type'      => 'product',
						'post_status'    => 'publish',
						'posts_per_page' => 10,
						'no_found_rows'  => true,
						's'              => $query,
						'orderby'        => 'date',
						'order'          => 'DESC',
					)
				);
				foreach ( (array) $fallback_query->posts as $post ) {
					$items[] = self::product_item( (int) $post->ID );
				}
			}
		}

		wp_send_json_success( array( 'items' => array_values( array_filter( $items ) ) ) );
	}

	/**
	 * Product item.
	 *
	 * @param int $id Value.
	 * @return array<mixed>|null
	 */
	private static function product_item( int $id ): ?array {
		$title = function_exists( 'get_the_title' ) ? (string) get_the_title( $id ) : '';
		if ( '' === $title ) {
			return null;
		}
		$image = '';
		$sub   = '';
		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$dto   = ProductAdapter::to_dto( $product );
				$image = is_scalar( $dto['image'] ?? null ) ? (string) $dto['image'] : '';
				$sub   = is_scalar( $dto['price_label'] ?? null ) ? (string) $dto['price_label'] : '';
			}
		}
		return array(
			'id'    => $id,
			'title' => $title,
			'sub'   => $sub,
			'image' => $image,
		);
	}

	/**
	 * Search categories.
	 *
	 * @return void
	 */
	public static function search_categories(): void {
		self::search_terms( 'product_cat' );
	}

	/**
	 * Search post categories.
	 *
	 * @return void
	 */
	public static function search_post_categories(): void {
		self::search_terms( 'category' );
	}

	/**
	 * Search terms.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	private static function search_terms( string $taxonomy ): void {
		self::guard();

		$query = sanitize_text_field( self::post_string( 'q' ) );
		$items = array();
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $query ) : strlen( $query ) ) >= 2 && function_exists( 'get_terms' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'search'     => $query,
					'number'     => 10,
				)
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$items[] = array(
						'id'    => (int) $term->term_id,
						'title' => (string) $term->name,
						'sub'   => (string) $term->slug,
						'image' => '',
					);
				}
			}
		}

		wp_send_json_success( array( 'items' => $items ) );
	}

	/**
	 * Create system pages.
	 *
	 * @return void
	 */
	public static function create_system_pages(): void {
		self::guard();

		$result = Permalinks::create_system_pages();
		wp_send_json_success(
			array(
				'message'       => __( 'برگه‌های سیستمی آماده شدند.', 'jaamstore' ),
				'created'       => $result['created'],
				'skipped'       => $result['skipped'],
				'created_count' => count( $result['created'] ),
				'skipped_count' => count( $result['skipped'] ),
			)
		);
	}

	/**
	 * Rebuild index.
	 *
	 * @return void
	 */
	public static function rebuild_index(): void {
		self::guard();

		$paged = max( 1, (int) self::post_string( 'paged' ) );

		// بازسازی بچِ قابل ادامه: در هر درخواست چند بچ ۳۰تایی تا سقف زمانی،
		// با cursor برگشتی؛ فرانت تا done شدن ادامه می‌دهد.
		$deadline = time() + 20;
		$done     = false;
		$total    = 0;
		do {
			$result = ProductAdapter::rebuild_batch( $paged );
			$paged  = (int) $result['paged'];
			$done   = (bool) $result['done'];
			$total  = (int) $result['total'];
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
			array(
				'message' => $message,
				'count'   => $total,
				'done'    => $done,
				'paged'   => $paged,
			)
		);
	}

	/**
	 * Import options.
	 *
	 * @return void
	 */
	public static function import_options(): void {
		self::guard();
		self::guard_revision();

		$json      = self::post_string( 'json' );
		$sanitized = OptionsSchema::sanitize_import( $json );
		if ( null === $sanitized ) {
			wp_send_json_error( array( 'message' => __( 'فایل JSON معتبر نیست.', 'jaamstore' ) ), 400 );
		}

		if ( ! function_exists( 'update_option' ) || ! update_option( OptionsSchema::OPTION_KEY, $sanitized, false ) ) {
			// update_option اگر مقدار بدون تغییر باشد false می‌دهد؛ فقط وقتی مقدار
			// فعلی دقیقاً همان درون‌ریزی‌شده است موفق حساب می‌شود (نه صرف وجود کلید).
			$current = function_exists( 'get_option' ) ? get_option( OptionsSchema::OPTION_KEY, null ) : null;
			if ( $current !== $sanitized ) {
				wp_send_json_error( array( 'message' => __( 'درون‌ریزی تنظیمات ناموفق بود.', 'jaamstore' ) ), 500 );
			}
		}

		OptionsSchema::bump_revision();

		wp_send_json_success(
			array(
				'message'  => __( 'تنظیمات درون‌ریزی شد.', 'jaamstore' ),
				'revision' => OptionsSchema::revision(),
			)
		);
	}
}
