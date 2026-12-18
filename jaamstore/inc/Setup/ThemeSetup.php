<?php
/**
 * پشتیبانی‌های هسته قالب جم استور.
 *
 * پلن فاز ۱ گام ۱: title-tag با الگوی «%s | جم استور»، post-thumbnails، html5،
 * پشتیبانی ووکامرس + گالری محصول، موقعیت‌های فهرست کلاسیک و سایزهای تصویر.
 *
 * @package JaamStore
 * @subpackage Setup
 */

declare( strict_types=1 );

namespace JaamStore\Setup;

/**
 * Theme setup.
 */
class ThemeSetup {

	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'after_setup_theme', array( __CLASS__, 'setup' ) );
		add_action( 'widgets_init', array( __CLASS__, 'register_sidebars' ) );
		add_filter( 'document_title_separator', array( __CLASS__, 'title_separator' ) );
		add_filter( 'document_title_parts', array( __CLASS__, 'title_parts' ) );
		add_action( 'init', array( __CLASS__, 'clean_head' ) );
	}

	/**
	 * Setup.
	 *
	 * @return void
	 */
	public static function setup(): void {
		load_theme_textdomain( 'jaamstore', get_template_directory() . '/languages' );

		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support( 'responsive-embeds' );
		add_theme_support(
			'custom-logo',
			array(
				'height'      => 96,
				'width'       => 320,
				'flex-height' => true,
				'flex-width'  => true,
			)
		);

		// ووکامرس و گالری محصول (زوم/لایت‌باکس/اسلایدر) — قالب تک‌محصول در فاز ۵.
		add_theme_support( 'woocommerce' );
		add_theme_support( 'wc-product-gallery-zoom' );
		add_theme_support( 'wc-product-gallery-lightbox' );
		add_theme_support( 'wc-product-gallery-slider' );

		register_nav_menus(
			array(
				'desktop_bar'      => __( 'نوار منوی اصلی هدر', 'jaamstore' ),
				'footer_quick'     => __( 'فوتر: دسترسی سریع', 'jaamstore' ),
				'footer_service'   => __( 'فوتر: خدمات مشتریان', 'jaamstore' ),
				'mobile_shortcuts' => __( 'میانبرهای بالای دراور موبایل', 'jaamstore' ),
			)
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
	/**
	 * Register sidebars.
	 *
	 * @return void
	 */
	public static function register_sidebars(): void {
		register_sidebar(
			array(
				'name'          => __( 'سایدبار برگه‌های خدماتی', 'jaamstore' ),
				'id'            => 'jaam-service-sidebar',
				'description'   => __( 'ابزارک‌های سایدبار برگه‌های خدمات مشتریان (کلاسیک).', 'jaamstore' ),
				'before_widget' => '<div class="jaam-widget %s">',
				'after_widget'  => '</div>',
				'before_title'  => '<h3 class="jaam-widget-title">',
				'after_title'   => '</h3>',
			)
		);
	}

	/**
	 * Title separator.
	 *
	 * @return string
	 */
	public static function title_separator(): string {
		return '|';
	}

	/** الگوی «عنوان صفحه | جم استور» — نام سایت از تنظیم نام برند قالب خوانده می‌شود. */
	/**
	 * Title parts.
	 *
	 * @param array<mixed> $parts Parts.
	 * @return array<mixed>
	 */
	public static function title_parts( array $parts ): array {
		$brand = '';
		if ( function_exists( 'jaam_option' ) ) {
			$brand = (string) jaam_option( 'general', 'brand_name', '' );
		}
		if ( '' === trim( $brand ) ) {
			$brand = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'جم استور';
		}
		$brand = trim( $brand );
		if ( '' !== $brand ) {
			$parts['site'] = $brand;
		}

		// عنوان تک‌محصول: نام کوتاه عین generateMetadata رفرنس (shortName)،
		// نه نام کامل وردپرس (ممیزی BUG-6).
		if ( function_exists( 'is_product' ) && is_product() && function_exists( 'wc_get_product' ) && function_exists( 'get_the_ID' ) ) {
			$product = wc_get_product( get_the_ID() );
			if ( $product ) {
				$dto   = \JaamStore\Catalog\ProductAdapter::to_dto( $product );
				$short = trim( (string) ( $dto['short_name'] ?? '' ) );
				if ( '' !== $short ) {
					$parts['title'] = $short;
				}
			}
		}

		// ۴۰۴: عبارت عین رفرنس (صفحه پیدا نشد)، نه ترجمه پیش‌فرض هسته (BUG-10).
		if ( function_exists( 'is_404' ) && is_404() ) {
			$parts['title'] = __( 'صفحه پیدا نشد', 'jaamstore' );
		}

		// صفحه اصلی: وقتی عنوان هسته با نام برند یکی است («جم استور | جم استور»
		// تکراری می‌شود)، عنوان پیش‌فرض رفرنس ساخته می‌شود:
		// «جم استور | فروشگاه موبایل و لوازم جانبی» (BUG-10).
		$is_home_ctx   = ( function_exists( 'is_front_page' ) && is_front_page() )
			|| ( function_exists( 'is_home' ) && is_home() );
		$current_title = trim( (string) ( $parts['title'] ?? '' ) );
		if ( $is_home_ctx && '' !== $brand && ( '' === $current_title || $current_title === $brand ) ) {
			$parts['title'] = $brand;
			unset( $parts['site'] );
			$tagline = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'description' ) ) : '';
			// شعار پیش‌فرض لاتین وردپرس («Just another…») هرگز در عنوان نمی‌آید.
			if ( '' === $tagline || ! preg_match( '/[\x{0600}-\x{06FF}]/u', $tagline ) ) {
				$tagline = 'فروشگاه موبایل و لوازم جانبی';
			}
			if ( $tagline !== $brand ) {
				$parts['tagline'] = $tagline;
			}
		}

		return $parts;
	}

	/** پاک‌سازی هد: حذف ایموجی و generator برای کاهش حجم و عدم تداخل با استایل قالب. */
	/**
	 * Clean head.
	 *
	 * @return void
	 */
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
