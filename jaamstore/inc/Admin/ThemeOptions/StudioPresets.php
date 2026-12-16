<?php
declare( strict_types=1 );
/**
 * کاتالوگ دارایی‌های گرافیکی آماده قالب برای انتخابگر بصری پنل کلاسیک.
 *
 * - ۲۳ تصویر استودیویی refrence/public/store/*.webp ← assets/images/store/
 * - ۱۰ تصویر جایگزین refrence/public/images/* ← assets/images/fallbacks/
 *
 * مقدار ذخیره‌شده تصویر در تنظیمات/متاباکس‌ها یکی از این شکل‌هاست:
 *   'store:orange' | 'fallback:product-iphone.png' | '123' (شناسه رسانه) | URL کامل
 * و resolve_image_value() همه را به URL نهایی تبدیل می‌کند.
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

namespace JaamStore\Admin\ThemeOptions;

class StudioPresets {


	public static function store_presets(): array {
		return [
			[ 'slug' => 'studio', 'label' => 'آیفون ۱۷ پرو (بنر هیرو)' ],
			[ 'slug' => 'air', 'label' => 'مک‌بوک ایر' ],
			[ 'slug' => 'galaxy', 'label' => 'سامسونگ گلکسی اولترا' ],
			[ 'slug' => 'phones', 'label' => 'مقایسه گوشی‌ها' ],
			[ 'slug' => 'max', 'label' => 'هدفون ایرپاد مکس' ],
			[ 'slug' => 'ultra', 'label' => 'ساعت هوشمند اولترا' ],
			[ 'slug' => 'orange', 'label' => 'گوی نارنجی موبایل' ],
			[ 'slug' => 'graphite', 'label' => 'گوی تیره ساعت' ],
			[ 'slug' => 'buds', 'label' => 'هندزفری و ایرپاد' ],
			[ 'slug' => 'speaker', 'label' => 'اسپیکر' ],
			[ 'slug' => 'battery', 'label' => 'پاوربانک' ],
			[ 'slug' => 'plug', 'label' => 'کابل و شارژر' ],
			[ 'slug' => 'cord', 'label' => 'کابل مکمل شارژر' ],
			[ 'slug' => 'blue', 'label' => 'گوی آبی کارکرده' ],
			[ 'slug' => 'lilac', 'label' => 'گوی یاسی گارد و گلس' ],
			[ 'slug' => 'sage', 'label' => 'گوی سبز مریم‌گلی' ],
			[ 'slug' => 'sky', 'label' => 'مک‌بوک آسمانی' ],
			[ 'slug' => 'tower', 'label' => 'برج اسپیکر' ],
			[ 'slug' => 'midnight', 'label' => 'گوی نیمه‌شب اپل' ],
			[ 'slug' => 'redmi', 'label' => 'ردمی شیائومی' ],
			[ 'slug' => 'note', 'label' => 'ردمی نوت' ],
			[ 'slug' => 'a57', 'label' => 'گلکسی A57' ],
			[ 'slug' => 'gear', 'label' => 'کارت فروشگاه (تماس با ما)' ],
		];
	}

	public static function fallback_presets(): array {
		return [
			[ 'file' => 'product-iphone.png', 'label' => 'آیفون (جایگزین)' ],
			[ 'file' => 'product-samsung.png', 'label' => 'سامسونگ (جایگزین)' ],
			[ 'file' => 'product-xiaomi.png', 'label' => 'شیائومی (جایگزین)' ],
			[ 'file' => 'product-watch.png', 'label' => 'ساعت هوشمند (جایگزین)' ],
			[ 'file' => 'product-buds.png', 'label' => 'هندزفری (جایگزین)' ],
			[ 'file' => 'product-laptop.png', 'label' => 'لپ‌تاپ (جایگزین)' ],
			[ 'file' => 'product-powerbank.png', 'label' => 'پاوربانک (جایگزین)' ],
			[ 'file' => 'category-tech.png', 'label' => 'دسته‌بندی عمومی' ],
			[ 'file' => 'hero-phones.png', 'label' => 'هیرو گوشی‌ها' ],
			[ 'file' => 'pro-studio.jpg', 'label' => 'استودیو پرو' ],
		];
	}

	public static function store_url( string $slug ): string {
		$slug = ltrim( trim( $slug ), '/' );
		$slug = preg_replace( '/\.webp$/i', '', $slug );
		if ( '' === $slug || false !== strpos( $slug, '..' ) ) {
			return '';
		}
		$known = false;
		foreach ( self::store_presets() as $preset ) {
			if ( $preset['slug'] === $slug ) {
				$known = true;
				break;
			}
		}
		if ( ! $known ) {
			return '';
		}
		$base = function_exists( 'get_template_directory_uri' )
			? get_template_directory_uri()
			: '';
		return $base . '/assets/images/store/' . $slug . '.webp';
	}

	public static function fallback_url( string $file ): string {
		$file = ltrim( trim( $file ), '/' );
		if ( '' === $file || false !== strpos( $file, '..' ) || false !== strpos( $file, '/' ) ) {
			return '';
		}
		$known = false;
		foreach ( self::fallback_presets() as $preset ) {
			if ( $preset['file'] === $file ) {
				$known = true;
				break;
			}
		}
		if ( ! $known ) {
			return '';
		}
		$base = function_exists( 'get_template_directory_uri' )
			? get_template_directory_uri()
			: '';
		return $base . '/assets/images/fallbacks/' . $file;
	}

	/**
	 * تبدیل مقدار ذخیره‌شده تصویر به URL نهایی.
	 * ورودی: 'store:slug' | 'fallback:file' | شناسه عددی رسانه | URL | ''.
	 */
	public static function resolve_image_value( $value ): string {
		// مقدار خراب (آرایه) هرگز cast نمی‌شود؛ تصویر خالی برمی‌گردد.
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		if ( is_numeric( $value ) && (int) $value > 0 ) {
			if ( function_exists( 'wp_get_attachment_image_url' ) ) {
				$url = wp_get_attachment_image_url( (int) $value, 'full' );
				return $url ? (string) $url : '';
			}
			return '';
		}

		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 0 === strpos( $value, 'store:' ) ) {
			return self::store_url( substr( $value, strlen( 'store:' ) ) );
		}
		if ( 0 === strpos( $value, 'fallback:' ) ) {
			return self::fallback_url( substr( $value, strlen( 'fallback:' ) ) );
		}
		if ( preg_match( '#^https?://#i', $value ) || 0 === strpos( $value, '//' ) || 0 === strpos( $value, '/' ) ) {
			return $value;
		}

		// فقط اسلاگ استودیویی خام (سازگاری با مقادیر قدیمی/دستی).
		$url = self::store_url( $value );
		if ( '' !== $url ) {
			return $url;
		}
		return $value;
	}

	/** همه presetها برای رندر شبکه انتخابگر: [['value','url','label']...] */
	public static function picker_items(): array {
		$items = [];
		foreach ( self::store_presets() as $preset ) {
			$items[] = [
				'value' => 'store:' . $preset['slug'],
				'url' => self::store_url( $preset['slug'] ),
				'label' => $preset['label'],
			];
		}
		foreach ( self::fallback_presets() as $preset ) {
			$items[] = [
				'value' => 'fallback:' . $preset['file'],
				'url' => self::fallback_url( $preset['file'] ),
				'label' => $preset['label'],
			];
		}
		return $items;
	}
}
