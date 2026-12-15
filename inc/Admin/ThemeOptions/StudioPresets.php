<?php
/**
 * jaamstore — کاتالوگ تصاویر آماده استودیویی و پیش‌فرض‌ها (انتخابگر بصری ادمین)
 *
 * ۲۳ تصویر WebP استودیویی (assets/images/store/) + ۱۰ تصویر جایگزین
 * (assets/images/fallbacks/) برای انتخاب یک‌کلیکی در پنل کلاسیک و صفحه
 * افزودن/ویرایش دسته‌بندی ووکامرس.
 *
 * @package JaamStore
 */

namespace JaamStore\Admin\ThemeOptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StudioPresets {

	/**
	 * نام‌های فارسی و توضیح ۲۳ تصویر استودیویی.
	 *
	 * @return array<string, array{label: string, group: string}>
	 */
	public static function store(): array {
		return array(
			'studio'    => array( 'label' => 'آیفون ۱۷ پرو (استودیو)', 'group' => 'بنرها' ),
			'air'       => array( 'label' => 'مک‌بوک ایر', 'group' => 'بنرها' ),
			'galaxy'    => array( 'label' => 'گلکسی اولترا', 'group' => 'بنرها' ),
			'phones'    => array( 'label' => 'مقایسه گوشی‌ها', 'group' => 'بنرها' ),
			'max'       => array( 'label' => 'ایرپاد مکس', 'group' => 'بنرها' ),
			'ultra'     => array( 'label' => 'ساعت اولترا', 'group' => 'بنرها' ),
			'orange'    => array( 'label' => 'گوی نارنجی موبایل', 'group' => 'گوی‌های دسته‌بندی' ),
			'graphite'  => array( 'label' => 'گوی تیره ساعت', 'group' => 'گوی‌های دسته‌بندی' ),
			'buds'      => array( 'label' => 'گوی کرم هندزفری', 'group' => 'گوی‌های دسته‌بندی' ),
			'speaker'   => array( 'label' => 'گوی اسپیکر', 'group' => 'گوی‌های دسته‌بندی' ),
			'battery'   => array( 'label' => 'گوی پاوربانک', 'group' => 'گوی‌های دسته‌بندی' ),
			'plug'      => array( 'label' => 'گوی شارژر', 'group' => 'گوی‌های دسته‌بندی' ),
			'cord'      => array( 'label' => 'کابل مکمل شارژر', 'group' => 'گوی‌های دسته‌بندی' ),
			'blue'      => array( 'label' => 'گوی آبی کارکرده', 'group' => 'گوی‌های دسته‌بندی' ),
			'lilac'     => array( 'label' => 'گوی یاسی', 'group' => 'گوی‌های دسته‌بندی' ),
			'sage'      => array( 'label' => 'گوی سبز', 'group' => 'گوی‌های دسته‌بندی' ),
			'sky'       => array( 'label' => 'گوی آسمانی', 'group' => 'گوی‌های دسته‌بندی' ),
			'tower'     => array( 'label' => 'برج اسپیکر', 'group' => 'گوی‌های دسته‌بندی' ),
			'midnight'  => array( 'label' => 'گوی نیمه‌شب', 'group' => 'گوی‌های دسته‌بندی' ),
			'redmi'     => array( 'label' => 'گوی ردمی', 'group' => 'گوی‌های دسته‌بندی' ),
			'note'      => array( 'label' => 'گوی نوت', 'group' => 'گوی‌های دسته‌بندی' ),
			'a57'       => array( 'label' => 'گوی A57', 'group' => 'گوی‌های دسته‌بندی' ),
			'gear'      => array( 'label' => 'گرافیک ارتباط با ما', 'group' => 'بنرها' ),
		);
	}

	/**
	 * نام‌های فارسی ۱۰ تصویر پیش‌فرض محصولات بدون عکس.
	 *
	 * @return array<string, string>
	 */
	public static function fallbacks(): array {
		return array(
			'product-iphone.png'     => 'گوشی اپل',
			'product-samsung.png'    => 'گوشی سامسونگ',
			'product-xiaomi.png'     => 'گوشی شیائومی',
			'product-watch.png'      => 'ساعت هوشمند',
			'product-buds.png'       => 'ایرپاد و هندزفری',
			'product-laptop.png'     => 'لپ‌تاپ',
			'product-powerbank.png'  => 'پاوربانک',
			'category-tech.png'      => 'کارت دسته فناوری',
			'hero-phones.png'        => 'بنر گوشی‌ها',
			'pro-studio.jpg'         => 'استودیو حرفه‌ای',
		);
	}

	/**
	 * URL پایه تصاویر.
	 */
	public static function url( string $path ): string {
		return JAAMSTORE_URI . '/assets/images/' . ltrim( $path, '/' );
	}

	/**
	 * داده کامل برای جستجوگر بصری پنل ادمین (JSON از طریق wp_localize_script).
	 *
	 * @return array{store: array<int, array<string, string>>, fallbacks: array<int, array<string, string>>}
	 */
	public static function choices(): array {
		$store = array();

		foreach ( self::store() as $file => $meta ) {
			$store[] = array(
				'file'  => 'store/' . $file . '.webp',
				'url'   => self::url( 'store/' . $file . '.webp' ),
				'label' => $meta['label'],
				'group' => $meta['group'],
			);
		}

		$fallbacks = array();

		foreach ( self::fallbacks() as $file => $label ) {
			$fallbacks[] = array(
				'file'  => 'fallbacks/' . $file,
				'url'   => self::url( 'fallbacks/' . $file ),
				'label' => $label,
				'group' => 'تصاویر پیش‌فرض محصول',
			);
		}

		return array(
			'store'     => $store,
			'fallbacks' => $fallbacks,
		);
	}
}
