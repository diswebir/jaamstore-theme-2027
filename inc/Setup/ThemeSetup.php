<?php
/**
 * jaamstore — پشتیبانی‌های هسته قالب
 *
 * عنوان برگه، تصاویر شاخص، HTML5، ووکامرس، فهرست‌های کلاسیک، سایزهای
 * برش استاندارد و پاک‌سازی هد.
 *
 * @package JaamStore
 */

namespace JaamStore\Setup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ThemeSetup {

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'after_setup_theme', array( __CLASS__, 'setup' ), 10 );
		add_filter( 'document_title_separator', array( __CLASS__, 'title_separator' ) );
		add_action( 'wp_head', array( __CLASS__, 'clean_head' ), 1 );
		add_action( 'after_setup_theme', array( __CLASS__, 'image_sizes' ), 11 );
	}

	/**
	 * پشتیبانی‌های استاندارد قالب.
	 */
	public static function setup(): void {
		load_theme_textdomain( 'jaamstore', JAAMSTORE_DIR . '/languages' );

		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'automatic-feed-links' );
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'custom-logo', array(
			'height'      => 48,
			'width'       => 180,
			'flex-height' => true,
			'flex-width'  => true,
		) );

		add_theme_support( 'html5', array(
			'search-form',
			'comment-form',
			'comment-list',
			'gallery',
			'caption',
			'style',
			'script',
			'navigation-widgets',
		) );

		// یکپارچگی کامل با ووکامرس (به همراه پشتیبانی گالری محصول).
		add_theme_support( 'woocommerce', array(
			'thumbnail_image_width' => 300,
			'single_image_width'    => 600,
			'product_grid'          => array(
				'default_columns' => 4,
				'min_columns'     => 2,
				'max_columns'     => 5,
			),
		) );
		add_theme_support( 'wc-product-gallery-zoom' );
		add_theme_support( 'wc-product-gallery-lightbox' );
		add_theme_support( 'wc-product-gallery-slider' );

		// فهرست‌های کلاسیک وردپرس (نمایش ← فهرست‌ها).
		register_nav_menus( array(
			'desktop_bar'     => __( 'نوار منوی اصلی هدر (دسکتاپ)', 'jaamstore' ),
			'footer_quick'    => __( 'ستون «دسترسی سریع» فوتر', 'jaamstore' ),
			'footer_service'  => __( 'ستون «خدمات مشتریان» فوتر و سایدبار خدماتی', 'jaamstore' ),
			'mobile_shortcuts' => __( 'میانبرهای بالای دراور موبایل', 'jaamstore' ),
		) );
	}

	/**
	 * جداکننده عنوان برگه: الگوی «%s | جم استور».
	 *
	 * @param string $separator جداکننده پیش‌فرض وردپرس.
	 * @return string
	 */
	public static function title_separator( string $separator ): string {
		return '|';
	}

	/**
	 * سایزهای برش تصویر استاندارد قالب.
	 */
	public static function image_sizes(): void {
		// کارت محصول: ۳۰۰×۳۰۰ بدون برش مخرب (حفظ تناسب کالا).
		add_image_size( 'jaam-product-card', 300, 300, false );

		// کارت‌های مجله جم: ۱۶:۹.
		add_image_size( 'jaam-article-card', 460, 260, true );

		// تصویر شاخص بالای صفحه مطالعه مقاله.
		add_image_size( 'jaam-article-cover', 820, 461, true );
	}

	/**
	 * پاک‌سازی تگ‌های غیرضروری از هد سایت.
	 */
	public static function clean_head(): void {
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10, 0 );
		remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10, 0 );
		remove_action( 'wp_head', 'start_post_rel_link', 10, 0 );
		remove_action( 'wp_head', 'parent_post_rel_link', 10, 0 );
		remove_action( 'wp_head', 'index_rel_link' );
		remove_action( 'wp_head', 'rel_canonical' );
	}
}
