<?php
declare( strict_types=1 );
/**
 * پشتیبانی‌های هسته قالب جم استور.
 *
 * پلن فاز ۱ گام ۱: title-tag با الگوی «%s | جم استور»، post-thumbnails، html5،
 * پشتیبانی ووکامرس + گالری محصول، موقعیت‌های فهرست کلاسیک و سایزهای تصویر.
 *
 * @package JaamStore
 * @subpackage Setup
 */

namespace JaamStore\Setup;

class ThemeSetup {

	public static function register(): void {
		add_action( 'after_setup_theme', [ __CLASS__, 'setup' ] );
		add_action( 'widgets_init', [ __CLASS__, 'register_sidebars' ] );
		add_filter( 'document_title_separator', [ __CLASS__, 'title_separator' ] );
		add_filter( 'document_title_parts', [ __CLASS__, 'title_parts' ] );
		add_action( 'init', [ __CLASS__, 'clean_head' ] );
	}

	public static function setup(): void {
		load_theme_textdomain( 'jaamstore', get_template_directory() . '/languages' );

		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', [ 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ] );
		add_theme_support( 'responsive-embeds' );
		add_theme_support(
			'custom-logo',
			[
				'height' => 96,
				'width' => 320,
				'flex-height' => true,
				'flex-width' => true,
			]
		);

		// ووکامرس و گالری محصول (زوم/لایت‌باکس/اسلایدر) — قالب تک‌محصول در فاز ۵.
		add_theme_support( 'woocommerce' );
		add_theme_support( 'wc-product-gallery-zoom' );
		add_theme_support( 'wc-product-gallery-lightbox' );
		add_theme_support( 'wc-product-gallery-slider' );

		register_nav_menus(
			[
				'desktop_bar' => __( 'نوار منوی اصلی هدر', 'jaamstore' ),
				'footer_quick' => __( 'فوتر: دسترسی سریع', 'jaamstore' ),
				'footer_service' => __( 'فوتر: خدمات مشتریان', 'jaamstore' ),
				'mobile_shortcuts' => __( 'میانبرهای بالای دراور موبایل', 'jaamstore' ),
			]
		);

		// سایزهای برش تصویر استاندارد قالب (پلن فاز ۱ گام ۱).
		add_image_size( 'jaam-product-card', 300, 300, false );
		add_image_size( 'jaam-article-card', 460, 260, true );
		add_image_size( 'jaam-article-cover', 820, 461, true );

		// استایل داخل ویرایشگر کلاسیک TinyMCE (فونت وزیرمتن + RTL).
		add_editor_style( 'assets/css/editor-style.css' );
	}

	/**
	 * سایدبارها: قالب طبق پلن از فهرست‌های کلاسیک و تنظیمات پنل تغذیه می‌شود
	 * و ابزارک‌های بلوکی حذف‌اند؛ با این حال دو ناحیه کلاسیک برای نیازهای
	 * جانبی مدیر (مثلاً فرم نماد اعتماد) ثبت می‌شود.
	 */
	public static function register_sidebars(): void {
		register_sidebar(
			[
				'name' => __( 'سایدبار برگه‌های خدماتی', 'jaamstore' ),
				'id' => 'jaam-service-sidebar',
				'description' => __( 'ابزارک‌های سایدبار برگه‌های خدمات مشتریان (کلاسیک).', 'jaamstore' ),
				'before_widget' => '<div class="jaam-widget %s">',
				'after_widget' => '</div>',
				'before_title' => '<h3 class="jaam-widget-title">',
				'after_title' => '</h3>',
			]
		);
	}

	public static function title_separator( $separator ): string {
		return '|';
	}

	/** الگوی «عنوان صفحه | جم استور» — نام سایت از تنظیم نام برند قالب خوانده می‌شود. */
	public static function title_parts( array $parts ): array {
		$brand = '';
		if ( function_exists( 'jaam_option' ) ) {
			$brand = (string) jaam_option( 'general', 'brand_name', '' );
		}
		if ( '' === trim( $brand ) ) {
			$brand = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'جم استور';
		}
		if ( '' !== trim( $brand ) ) {
			$parts['site'] = $brand;
		}
		return $parts;
	}

	/** پاک‌سازی هد: حذف ایموجی و generator برای کاهش حجم و عدم تداخل با استایل قالب. */
	public static function clean_head(): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		remove_action( 'wp_head', 'wp_generator' );
		// لینک‌های قدیمی RSD/WLW و خروجی کوتاه‌لینک (فاز ۸): بدون مصرف واقعی در سایت.
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
	}
}
