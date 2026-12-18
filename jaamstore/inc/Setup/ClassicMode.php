<?php
/**
 * حالت کلاسیک ۱۰۰٪ — حذف کامل گوتنبرگ (Zero Gutenberg).
 *
 * پلن فاز ۱ گام ۱:
 * - غیرفعال‌سازی Block Editor برای نوشته‌ها، برگه‌ها، محصولات و ابزارک‌ها
 * - غیرفعال‌سازی ویرایشگر جدید محصول ووکامرس
 * - حذف CSS گوتنبرگ از فرانت‌اند (wp-block-library و...)
 * - تقویت TinyMCE فارسی: نوار ابزار دوم + استایل ادیتور وزیرمتن RTL
 *
 * @package JaamStore
 * @subpackage Setup
 */

declare( strict_types=1 );

namespace JaamStore\Setup;

/**
 * Classic mode.
 */
class ClassicMode {

	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		// الف) غیرفعال‌سازی کامل Block Editor در تمام بخش‌ها.
		add_filter( 'use_block_editor_for_post', '__return_false', 100 );
		add_filter( 'use_block_editor_for_post_type', '__return_false', 100 );
		add_filter( 'gutenberg_can_edit_post', '__return_false', 100 );
		add_filter( 'use_widgets_block_editor', '__return_false', 100 );

		// ویرایشگر جدید محصول ووکامرس هم از مسیر use_block_editor_for_post_type تصمیم می‌گیرد
		// (خود ووکامرس برای product در اولویت ۱۰ false می‌دهد؛ اولویت ۱۰۰ ما برای همه تایپ‌ها قطعی است).

		// چک‌لیست پلن: فیلتراختصاصی woocommerce_product_editor_enabled هم false شود.
		// نکته مستند: این فیلتر در سورس فعلی ووکامرس وجود ندارد (راستی‌آزمایی با grep
		// روی درخت ووکامرس) پس فعلاً اثری ندارد؛ به‌عنوان گارد آینده ثبت می‌شود تا اگر
		// ووکامرس آن را اضافه کرد، ویرایشگر محصولِ جدید هرگز فعال نشود.
		add_filter( 'woocommerce_product_editor_enabled', '__return_false', 100 );

		// ب) پاک‌سازی CSS گوتنبرگ از فرانت‌اند.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue_block_styles' ), 100 );

		// ج) حرفه‌ای‌سازی ویرایشگر کلاسیک TinyMCE.
		add_filter( 'mce_buttons', array( __CLASS__, 'classic_toolbar' ) );
		add_filter( 'mce_buttons_2', array( __CLASS__, 'classic_toolbar_second_row' ) );
		add_filter( 'tiny_mce_before_init', array( __CLASS__, 'tinymce_rtl_init' ) );
	}

	/** حذف wp-block-library، wp-block-library-theme، wc-blocks-style و global-styles. */
	/**
	 * Dequeue block styles.
	 *
	 * @return void
	 */
	public static function dequeue_block_styles(): void {
		foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'wc-blocks-style', 'global-styles', 'wp-block-template' ) as $handle ) {
			wp_dequeue_style( $handle );
		}
	}

	/** ردیف اول نوار ابزار TinyMCE دست نخورده می‌ماند (Bold، Italic و...). */
	/**
	 * Classic toolbar.
	 *
	 * @param array<mixed> $buttons Buttons.
	 * @return array<mixed>
	 */
	public static function classic_toolbar( array $buttons ): array {
		return $buttons;
	}

	/**
	 * ردیف دوم TinyMCE به صورت پیش‌فرض فعال می‌شود: سرفصل‌ها (styleselect شامل
	 * H2/H3 برای فهرست مطالب خودکار مقاله)، رنگ متن، چسباندن به صورت متن ساده،
	 * جدول/لیست و ترازها.
	 */
	/**
	 * Classic toolbar second row.
	 *
	 * @return array<mixed>
	 */
	public static function classic_toolbar_second_row(): array {
		return array(
			'styleselect',
			'underline',
			'strikethrough',
			'alignjustify',
			'forecolor',
			'pastetext',
			'removeformat',
			'bullist',
			'numlist',
			'outdent',
			'indent',
			'blockquote',
			'table',
			'link',
			'unlink',
			'charmap',
			'fullscreen',
		);
	}

	/**
	 * Tinymce rtl init.
	 *
	 * @param array<mixed> $init Init.
	 * @return array<mixed>
	 */
	public static function tinymce_rtl_init( array $init ): array {
		$init['directionality'] = 'rtl';
		$init['language']       = 'fa';
		$init['body_class']     = 'jaam-classic-editor';
		// سرفصل‌های آماده برای مقالات مجله و توضیحات محصول (H2/H3 مبنای TOC فاز ۷ است).
		$init['block_formats'] = 'بند=p; تیتر اصلی=h2; تیتر فرعی=h3; نقل قول=blockquote';
		return $init;
	}
}
