<?php
/**
 * jaamstore — هوک‌های AJAX پنل کلاسیک
 *
 * ذخیره AJAX تنظیمات، بازنشانی هر بخش، جستجوی AJAX محصول/دسته،
 * ساخت برگه‌های سیستمی، بازسازی ایندکس جستجو و برون‌بری/درون‌ریزی JSON.
 *
 * @package JaamStore
 */

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Catalog\ProductAdapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AjaxHandlers {

	/**
	 * ثبت هوک‌های wp_ajax_*.
	 */
	public static function register(): void {
		add_action( 'wp_ajax_jaamstore_save_options', array( __CLASS__, 'save_options' ) );
		add_action( 'wp_ajax_jaamstore_reset_tab', array( __CLASS__, 'reset_tab' ) );
		add_action( 'wp_ajax_jaamstore_search', array( __CLASS__, 'search' ) );
		add_action( 'wp_ajax_jaamstore_build_pages', array( __CLASS__, 'build_pages' ) );
		add_action( 'wp_ajax_jaamstore_rebuild_index', array( __CLASS__, 'rebuild_index' ) );
		add_action( 'wp_ajax_jaamstore_export', array( __CLASS__, 'export' ) );
		add_action( 'wp_ajax_jaamstore_import', array( __CLASS__, 'import' ) );
	}

	/**
	 * بررسی امنیت مشترک.
	 */
	private static function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'jaamstore' ) ), 403 );
		}
		check_ajax_referer( 'jaamstore_admin', 'nonce' );
	}

	/**
	 * ذخیره یک تب از تنظیمات.
	 */
	public static function save_options(): void {
		self::guard();

		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		if ( ! isset( OptionsSchema::TABS[ $tab ] ) ) {
			wp_send_json_error( array( 'message' => __( 'تب نامعتبر.', 'jaamstore' ) ) );
		}

		$raw  = isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '{}';
		$data = json_decode( (string) $raw, true );

		if ( ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'داده ارسالی نامعتبر است.', 'jaamstore' ) ) );
		}

		$current           = OptionsSchema::all();
		$current[ $tab ]   = $data;
		$saved             = OptionsSchema::update( $current );

		wp_send_json_success( array(
			'message' => __( 'ذخیره شد ✓', 'jaamstore' ),
			'data'    => $saved[ $tab ],
		) );
	}

	/**
	 * بازنشانی یک تب به پیش‌فرض رفرنس.
	 */
	public static function reset_tab(): void {
		self::guard();

		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		if ( ! isset( OptionsSchema::TABS[ $tab ] ) ) {
			wp_send_json_error( array( 'message' => __( 'تب نامعتبر.', 'jaamstore' ) ) );
		}

		$all = OptionsSchema::reset_tab( $tab );

		wp_send_json_success( array(
			'message' => __( 'این بخش به پیش‌فرض بازنشانی شد ✓', 'jaamstore' ),
			'data'    => $all[ $tab ],
		) );
	}

	/**
	 * جستجوی AJAX محصولات و دسته‌بندی‌ها (برای انتخاب‌گرهای پنل).
	 */
	public static function search(): void {
		self::guard();

		$q       = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$type    = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'term';
		$results = array();

		if ( 'product' === $type ) {
			$query = new \WP_Query( array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				's'              => $q,
				'posts_per_page' => 12,
				'fields'         => 'ids',
			) );

			foreach ( $query->posts as $id ) {
				$results[] = array(
					'id'   => (int) $id,
					'name' => get_the_title( $id ),
				);
			}
		} else {
			$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : 'product_cat';

			$terms = get_terms( array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'search'     => $q,
				'number'     => 12,
			) );

			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$results[] = array(
						'id'   => (int) $term->term_id,
						'name' => $term->name,
					);
				}
			}
		}

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * ساخت/تکمیل برگه‌های سیستمی خالی قالب (بدون هیچ محصول یا مقاله تستی).
	 */
	public static function build_pages(): void {
		self::guard();

		$pages = array(
			'فروشگاه'          => array( 'template' => '', 'option' => 'woocommerce_shop_page_id' ),
			'همه دسته‌بندی‌ها' => array( 'template' => 'page-templates/template-categories.php' ),
			'لیست قیمت موبایل' => array( 'template' => 'page-templates/template-daily-price.php' ),
			'مقایسه محصولات'   => array( 'template' => 'page-templates/template-compare.php' ),
			'علاقه‌مندی‌ها'    => array( 'template' => 'page-templates/template-wishlist.php' ),
			'سبد خرید جم استور' => array( 'template' => 'page-templates/template-cart.php' ),
			'ثبت سفارش جم استور' => array( 'template' => 'page-templates/template-checkout.php' ),
			'پیگیری سفارش'     => array( 'template' => 'page-templates/template-tracing.php' ),
			'حساب کاربری'      => array( 'template' => 'page-templates/template-account.php' ),
			'مجله جم'          => array( 'template' => '', 'option' => 'page_for_posts' ),
			'سوالات متداول'    => array( 'template' => 'page-templates/template-faq.php' ),
			'قوانین و مقررات'  => array( 'template' => 'page-templates/template-terms.php' ),
			'مجوزهای فروشگاه'  => array( 'template' => 'page-templates/template-licenses.php' ),
			'ارتباط با ما'     => array( 'template' => 'page-templates/template-contact.php' ),
		);

		$created = 0;
		$exists  = 0;
		$report  = array();

		foreach ( $pages as $title => $meta ) {
			// آیا برگه‌ای با همین قالب از قبل وجود دارد؟
			$found = null;

			if ( $meta['template'] ) {
				$existing = get_posts( array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'meta_key'       => '_wp_page_template',
					'meta_value'     => $meta['template'],
					'posts_per_page' => 1,
					'fields'         => 'ids',
				) );
				$found = $existing ? $existing[0] : null;
			}

			if ( ! $found ) {
				$by_title = get_page_by_path( sanitize_title( $title ), ARRAY_A, 'page' );
				if ( ! $by_title ) {
					$by_title = get_posts( array(
						'post_type'   => 'page',
						'post_status' => 'publish',
						'title'       => $title,
						'numberposts' => 1,
						'fields'      => 'ids',
					) );
					$by_title = $by_title ? array( 'ID' => $by_title[0] ) : null;
				}
				$found = $by_title ? (int) $by_title['ID'] : null;
			}

			if ( $found ) {
				++$exists;
				$report[] = sprintf( '✓ %s', $title );
			} else {
				$id = wp_insert_post( array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => $title,
					'post_name'   => sanitize_title( $title ),
				) );

				if ( $id && ! is_wp_error( $id ) ) {
					$found = (int) $id;
					++$created;
					$report[] = sprintf( '+ %s', $title );
				} else {
					$report[] = sprintf( '✗ %s', $title );
					continue;
				}
			}

			if ( $meta['template'] ) {
				update_post_meta( $found, '_wp_page_template', $meta['template'] );
			}

			if ( ! empty( $meta['option'] ) ) {
				$current = (int) get_option( $meta['option'], 0 );
				if ( ! $current || ! get_post( $current ) ) {
					update_option( $meta['option'], $found );
				}
			}
		}

		flush_rewrite_rules();

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: تعداد برگه ساخته‌شده، %d: تعداد برگه موجود */
				__( '%d برگه ساخته شد و %d برگه از قبل موجود بود. هیچ محصول یا مقاله‌ای اضافه نشد.', 'jaamstore' ),
				$created,
				$exists
			),
			'report'  => $report,
		) );
	}

	/**
	 * پاک‌سازی کش شمارنده‌ها و بازسازی ایندکس جستجوی فارسی محصولات.
	 */
	public static function rebuild_index(): void {
		self::guard();

		$count = 0;

		if ( class_exists( ProductAdapter::class ) ) {
			$count = ProductAdapter::rebuild_index();
		}

		// پاک‌سازی کش‌های کمکی قالب.
		delete_transient( 'jaam_category_counts' );
		delete_transient( 'jaam_daily_price' );
		wp_cache_flush();

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: تعداد محصول */
				__( 'ایندکس %d محصول بازسازی و کش‌ها پاک شد ✓', 'jaamstore' ),
				$count
			),
		) );
	}

	/**
	 * برون‌بری کل تنظیمات قالب به صورت JSON.
	 */
	public static function export(): void {
		self::guard();

		wp_send_json_success( array(
			'file'    => 'jaamstore-options-' . gmdate( 'Y-m-d' ) . '.json',
			'options' => OptionsSchema::all(),
			'version' => JAAMSTORE_VERSION,
		) );
	}

	/**
	 * درون‌ریزی تنظیمات قالب از فایل JSON.
	 */
	public static function import(): void {
		self::guard();

		$raw  = isset( $_POST['json'] ) ? wp_unslash( $_POST['json'] ) : '';
		$data = json_decode( (string) $raw, true );

		if ( ! is_array( $data ) || ! isset( $data['general'] ) ) {
			wp_send_json_error( array( 'message' => __( 'فایل JSON نامعتبر است.', 'jaamstore' ) ) );
		}

		$saved = OptionsSchema::update( $data );

		wp_send_json_success( array(
			'message' => __( 'تنظیمات با موفقیت درون‌ریزی شد ✓', 'jaamstore' ),
			'data'    => $saved,
		) );
	}
}
