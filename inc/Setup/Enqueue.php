<?php
/**
 * jaamstore — بارگذاری دارایی‌ها (فونت، CSS، JS فرانت‌اند و استایل پنل ادمین)
 *
 * @package JaamStore
 */

namespace JaamStore\Setup;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Navigation\MegaMenuResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Enqueue {

	/**
	 * ماژول‌های CSS فرانت‌اند با ترتیب دقیق بارگذاری.
	 *
	 * @var string[]
	 */
	private const FRONT_CSS = array(
		'reset',
		'fonts',
		'globals',
		'navigation',
		'storefront',
		'shop',
		'compare',
		'content',
		'orders',
	);

	/**
	 * ماژول‌های JS فرانت‌اند (در فازهای بعدی اضافه می‌شوند؛ در صورت وجود بارگذاری می‌شوند).
	 *
	 * @var string[]
	 */
	private const FRONT_JS = array(
		'main',
		'store',
		'navigation',
		'sliders',
		'catalog',
		'compare',
		'orders',
		'content',
	);

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front' ) );
		add_action( 'wp_head', array( __CLASS__, 'preload_fonts' ), 1 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin' ) );
	}

	/**
	 * بارگذاری CSS و JS فرانت‌اند.
	 */
	public static function front(): void {
		foreach ( self::FRONT_CSS as $name ) {
			$file = JAAMSTORE_DIR . '/assets/css/' . $name . '.css';
			if ( ! is_readable( $file ) ) {
				continue;
			}
			wp_enqueue_style(
				'jaamstore-' . $name,
				JAAMSTORE_URI . '/assets/css/' . $name . '.css',
				array(),
				self::version( $file )
			);
		}

		$enqueued = array();

		foreach ( self::FRONT_JS as $name ) {
			$file = JAAMSTORE_DIR . '/assets/js/' . $name . '.js';
			if ( ! is_readable( $file ) ) {
				continue;
			}
			wp_enqueue_script(
				'jaamstore-' . $name,
				JAAMSTORE_URI . '/assets/js/' . $name . '.js',
				array(),
				self::version( $file ),
				true
			);
			$enqueued[] = $name;
		}

		// پیکربندی ناوبری فقط وقتی navigation.js بارگذاری شده باشد.
		if ( in_array( 'navigation', $enqueued, true ) ) {
			wp_localize_script( 'jaamstore-navigation', 'JaamNav', self::nav_config() );
		}
	}

	/**
	 * پیکربندی JS ناوبری (جستجوی زنده، لینک‌ها، متن‌های فارسی).
	 *
	 * @return array<string, mixed>
	 */
	private static function nav_config(): array {
		$suggested = array();
		foreach ( MegaMenuResolver::suggested() as $item ) {
			$suggested[] = array(
				'title' => $item['title'],
				'query' => $item['query'],
			);
		}

		return array(
			'rest'        => esc_url_raw( rest_url( 'jaamstore/v1/catalog' ) ),
			'shopUrl'     => MegaMenuResolver::shop_url(),
			'placeholder' => (string) OptionsSchema::get( 'header.search_placeholder', 'جستجو در محصولات، برندها و دسته‌بندی‌ها…' ),
			'suggested'   => $suggested,
			'urls'        => array(
				'home'       => home_url( '/' ),
				'categories' => MegaMenuResolver::url( '/categories' ),
				'compare'    => MegaMenuResolver::url( '/compare' ),
				'cart'       => MegaMenuResolver::url( '/cart' ),
				'checkout'   => MegaMenuResolver::url( '/checkout' ),
				'wishlist'   => MegaMenuResolver::url( '/wishlist' ),
				'tracing'    => MegaMenuResolver::url( '/tracing' ),
				'account'    => MegaMenuResolver::url( '/my_account' ),
			),
			'support'     => MegaMenuResolver::support(),
			'i18n'        => array(
				'searching' => 'در حال جستجو…',
				'retry'     => 'تلاش دوباره',
				'notFound'  => 'نتیجه‌ای پیدا نشد. نام دیگری را امتحان کنید.',
				'inquiry'   => 'استعلام قیمت',
				'out'       => 'ناموجود',
				'toman'     => 'تومان',
			),
		);
	}

	/**
	 * preload فایل فونت اصلی برای نمایش فوری متن بدون پرش چیدمان (CLS = 0).
	 */
	public static function preload_fonts(): void {
		$main = JAAMSTORE_URI . '/assets/fonts/vazirmatn/vazirmatn-arabic-400-normal.woff2';

		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin />' . "\n",
			esc_url( $main )
		);
	}

	/**
	 * بارگذاری استایل‌های پیشخوان: پنل کلاسیک جم استور، متاباکس‌ها و ادیتور.
	 *
	 * @param string $hook_suffix هوک صفحه جاری.
	 */
	public static function admin( string $hook_suffix ): void {
		$screen        = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id     = $screen ? $screen->id : $hook_suffix;
		$is_theme_page = ( 'toplevel_page_jaamstore' === $screen_id );
		$is_edit       = in_array( $screen_id, array( 'post', 'page', 'product', 'edit-product_cat', 'edit-category', 'edit-post_tag' ), true )
			|| ( $screen && in_array( $screen->post_type, array( 'post', 'page', 'product' ), true ) )
			|| ( $screen && 'product_cat' === $screen->taxonomy );

		if ( ! $is_theme_page && ! $is_edit ) {
			return;
		}

		// رسانه وردپرس برای دکمه «آپلود / انتخاب از رسانه» در فیلدهای تصویر پنل و متاباکس‌ها.
		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}

		// فونت وزیرمتن + استایل پنل/متاباکس‌های کلاسیک جم استور.
		$css = JAAMSTORE_DIR . '/assets/css/admin-panel.css';
		if ( is_readable( $css ) ) {
			wp_enqueue_style(
				'jaamstore-admin-panel',
				JAAMSTORE_URI . '/assets/css/admin-panel.css',
				array(),
				self::version( $css )
			);
		}

		// فونت وزیرمتن در کل پیشخوان (تجربه یکپارچه).
		wp_add_inline_style( 'jaamstore-admin-panel', self::admin_font_css() );

		// اسکریپت مشترک پنل و متاباکس‌ها (رسانه، گالری استودیویی، رنگ، آیکون).
		$js = JAAMSTORE_DIR . '/assets/js/admin-panel.js';
		if ( is_readable( $js ) ) {
			wp_enqueue_script(
				'jaamstore-admin-panel',
				JAAMSTORE_URI . '/assets/js/admin-panel.js',
				array( 'jquery', 'jquery-ui-sortable' ),
				self::version( $js ),
				true
			);
			wp_localize_script( 'jaamstore-admin-panel', 'JaamAdmin', array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'jaamstore_admin' ),
					'studio'  => Admin\ThemeOptions\StudioPresets::choices(),
					'i18n'    => array(
						'saved'       => __( 'ذخیره شد ✓', 'jaamstore' ),
						'confirmDel'  => __( 'آیا این آیتم حذف شود؟', 'jaamstore' ),
						'pickStudio'  => __( 'انتخاب از گالری استودیویی جم استور', 'jaamstore' ),
						'useMedia'    => __( 'آپلود / انتخاب از رسانه وردپرس', 'jaamstore' ),
						'noResults'   => __( 'نتیجه‌ای پیدا نشد.', 'jaamstore' ),
						'searching'   => __( 'در حال جستجو…', 'jaamstore' ),
					),
				) );
		}
	}

	/**
	 * کد CSS تزریقی فونت وزیرمتن برای پیشخوان.
	 *
	 * @return string
	 */
	private static function admin_font_css(): string {
		$base = JAAMSTORE_URI . '/assets/fonts/vazirmatn/';
		$css  = '';

		foreach ( array( 400, 500, 600, 700, 800, 900 ) as $weight ) {
			foreach ( array( 'arabic', 'latin' ) as $subset ) {
				$css .= sprintf(
					"@font-face{font-family:'Vazirmatn';font-style:normal;font-display:swap;font-weight:%d;src:url('%s') format('woff2');}",
					$weight,
					esc_url( $base . "vazirmatn-{$subset}-{$weight}-normal.woff2" )
				);
			}
		}

		$css .= sprintf(
			"@font-face{font-family:'Vazirmatn';font-style:normal;font-display:swap;font-weight:100 900;src:url('%s') format('woff2-variations');}",
			esc_url( $base . 'vazirmatn-arabic-wght-normal.woff2' )
		);
		$css .= "body,#adminmenumain,#wpadminbar,.wp-core-ui,.mce-content-body{font-family:'Vazirmatn',Tahoma,sans-serif !important;}";

		return $css;
	}

	/**
	 * نسخه استاتیک فایل برای کش‌شکنی (mtime) با حفظ نسخه قالب.
	 *
	 * @param string $file مسیر کامل فایل.
	 * @return string
	 */
	private static function version( string $file ): string {
		$mtime = @filemtime( $file );

		return $mtime ? (string) $mtime : JAAMSTORE_VERSION;
	}
}
