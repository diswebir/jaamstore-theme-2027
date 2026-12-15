<?php
/**
 * jaamstore — حالت کلاسیک سراسری (Zero Gutenberg)
 *
 * غیرفعال‌سازی کامل ویرایشگر بلوکی در نوشته‌ها، برگه‌ها، محصولات و ابزارک‌ها
 * + حرفه‌ای‌سازی ویرایشگر کلاسیک TinyMCE برای زبان فارسی و مجله جم.
 * بدون نیاز به هیچ افزونه جانبی (حتی Classic Editor).
 *
 * @package JaamStore
 */

namespace JaamStore\Setup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ClassicMode {

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		// ——— غیرفعال‌سازی کامل Block Editor در تمام بخش‌ها ———
		add_filter( 'use_block_editor_for_post', '__return_false', 100 );
		add_filter( 'use_block_editor_for_post_type', '__return_false', 100 );
		add_filter( 'gutenberg_can_edit_post', '__return_false', 100 );
		add_filter( 'use_widgets_block_editor', '__return_false', 100 );

		// ویرایشگر جدید/بلوکی محصولات ووکامرس.
		add_filter( 'woocommerce_product_editor_enabled', '__return_false', 100 );
		add_filter( 'woocommerce_new_product_editor_enabled', '__return_false', 100 );

		// ——— پاک‌سازی CSS گوتنبرگ از فرانت‌اند ———
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue_block_css' ), 100 );

		// ——— ویرایشگر کلاسیک حرفه‌ای ———
		add_action( 'admin_init', array( __CLASS__, 'editor_styles' ) );
		add_filter( 'mce_buttons_2', array( __CLASS__, 'toolbar_two' ) );
		add_filter( 'tiny_mce_before_init', array( __CLASS__, 'tinymce_config' ) );
	}

	/**
	 * حذف CSS گوتنبرگ و استایل‌های بلوک از فرانت‌اند.
	 * (جلوگیری از هرگونه تداخل با استایل قالب و کاهش حجم صفحه)
	 */
	public static function dequeue_block_css(): void {
		$styles = array(
			'wp-block-library',
			'wp-block-library-theme',
			'wp-block-library-inline',
			'wc-blocks-style',
			'wc-blocks-style-inline',
			'global-styles',
			'global-styles-inline',
			'wp-block-styles',
		);

		foreach ( $styles as $style ) {
			wp_dequeue_style( $style );
			wp_deregister_style( $style );
		}
	}

	/**
	 * اتصال استایل ادیتور کلاسیک (فونت وزیرمتن + راست‌به‌چپ).
	 */
	public static function editor_styles(): void {
		add_editor_style( 'assets/css/editor-style.css' );
	}

	/**
	 * نوار ابزار دوم TinyMCE: سرفصل‌ها، رنگ متن، چسباندن متن ساده، جدول/لیست و ترازها.
	 *
	 * @param array $buttons دکمه‌های موجود.
	 * @return array
	 */
	public static function toolbar_two( array $buttons ): array {
		$extra = array( 'formatselect', 'forecolor', 'pastetext', 'table', 'bullist', 'numlist', 'alignleft', 'aligncenter', 'alignright' );

		return array_values( array_unique( array_merge( $buttons, $extra ) ) );
	}

	/**
	 * پیکربندی پیشرفته TinyMCE برای مقالات مجله جم و توضیحات محصول.
	 *
	 * @param array $settings تنظیمات میزبان.
	 * @return array
	 */
	public static function tinymce_config( array $settings ): array {
		$settings['directionality'] = 'rtl';
		$settings['rtl_ui']         = true;
		$settings['body_class']     = 'mce-content-body jaam-editor';

		// سرفصل‌های استاندارد برای ساخت خودکار فهرست مطالب (TOC) از H2/H3.
		$settings['block_formats'] = 'Paragraph=p;Heading 2=h2;Heading 3=h3;Heading 4=h4;Pre=pre;Blockquote=blockquote';

		// فاصله خطوط استاندارد رفرنس.
		$settings['lineheight_formats'] = '1.6 1.8 2 2.2';

		$settings['toolbar1'] = implode( ',', array(
			'bold', 'italic', 'strikethrough', 'bullist', 'numlist',
			'blockquote', 'alignleft', 'aligncenter', 'alignright',
			'link', 'unlink', 'wp_adv',
		) );
		$settings['toolbar2'] = implode( ',', array(
			'formatselect', 'underline', 'forecolor', 'pastetext',
			'table', 'charmap', 'outdent', 'indent', 'undo', 'redo', 'wp_help',
		) );

		return $settings;
	}
}
