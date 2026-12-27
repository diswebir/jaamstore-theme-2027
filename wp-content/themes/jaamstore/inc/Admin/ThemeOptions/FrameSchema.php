<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

/** Responsive header and footer boards. Each component belongs to exactly one lane. */
final class FrameSchema {
	/** @param array<string,string> $items */
	public static function valid( mixed $value, array $items ): bool {
		if ( ! is_array( $value ) || count( $value ) !== 4 ) {
			return false;
		}
		foreach ( array( 'top', 'main', 'bottom', 'off' ) as $lane ) {
			$row = $value[ $lane ] ?? null;
			if ( ! is_array( $row ) || ! array_is_list( $row ) ) {
				return false;
			}
			foreach ( $row as $id ) {
				if ( ! is_string( $id ) || ! isset( $items[ $id ] ) ) {
					return false;
				}
				unset( $items[ $id ] );
			}
		}
		return ! $items;
	}

	/** @return array<string,string> */
	public static function variants(): array {
		return array(
			'alternate' => __( 'طرح اختصاصی دوم', 'jaamstore' ),
			'campaign'  => __( 'طرح اختصاصی سوم', 'jaamstore' ),
		);
	}

	/** @return array<string,mixed> */
	public static function overrides(): array {
		$choice = array(
			'type'    => 'select',
			'initial' => 'inherit',
			'rules'   => array(
				'inherit' => __( 'پیروی از تنظیمات قالب', 'jaamstore' ),
				'builder' => __( 'چیدمان سازنده', 'jaamstore' ),
				'classic' => __( 'چیدمان اصلی قالب', 'jaamstore' ),
				'hidden'  => __( 'بدون نمایش', 'jaamstore' ),
			) + self::variants(),
		);
		return array(
			'masthead_mode'    => array( 'label' => __( 'هدر برگه', 'jaamstore' ) ) + $choice,
			'footbuilder_mode' => array( 'label' => __( 'فوتر برگه', 'jaamstore' ) ) + $choice,
		);
	}

	/**
	 * Editor-only presentation metadata for every board component.
	 *
	 * Labels stay in the layout `rules` map (the stored contract); this map
	 * only adds a description and a registry icon key for the builder UI.
	 *
	 * @return array<string,array{description:string,icon:string}>
	 */
	public static function component_meta( bool $header ): array {
		$meta = array(
			'brand'   => array(
				'description' => __( 'لوگو و نام فروشگاه؛ هویت بصری سربرگ یا پاورقی', 'jaamstore' ),
				'icon'        => 'brand',
			),
			'links'   => array(
				'description' => __( 'لینک‌های سفارشی تعریف‌شده در تنظیمات همین بخش', 'jaamstore' ),
				'icon'        => 'external-link',
			),
			'cta'     => array(
				'description' => __( 'دکمهٔ برجسته با متن و لینک دلخواه', 'jaamstore' ),
				'icon'        => 'zap',
			),
			'content' => array(
				'description' => __( 'بلوک متن و تصویر در کنار یکدیگر', 'jaamstore' ),
				'icon'        => 'type',
			),
		);
		if ( $header ) {
			$meta += array(
				'menu'     => array(
					'description' => __( 'دکمهٔ بازکردن منوی موبایل و کشوی ناوبری', 'jaamstore' ),
					'icon'        => 'menu',
				),
				'search'   => array(
					'description' => __( 'جست‌وجوی زندهٔ محصولات همراه با پیشنهادها', 'jaamstore' ),
					'icon'        => 'search',
				),
				'account'  => array(
					'description' => __( 'ورود و دسترسی سریع به حساب کاربری', 'jaamstore' ),
					'icon'        => 'user-round',
				),
				'wishlist' => array(
					'description' => __( 'فهرست علاقه‌مندی‌ها با شمارندهٔ زنده', 'jaamstore' ),
					'icon'        => 'heart',
				),
				'cart'     => array(
					'description' => __( 'سبد خرید با شمارندهٔ زنده', 'jaamstore' ),
					'icon'        => 'shopping-cart',
				),
				'compare'  => array(
					'description' => __( 'مقایسهٔ محصولات با شمارندهٔ زنده', 'jaamstore' ),
					'icon'        => 'arrow-right-left',
				),
				'phone'    => array(
					'description' => __( 'شمارهٔ مشاوره و پشتیبانی فروشگاه', 'jaamstore' ),
					'icon'        => 'headset',
				),
			);
		} else {
			$meta += array(
				'back'      => array(
					'description' => __( 'دکمهٔ بازگشت سریع به بالای صفحه', 'jaamstore' ),
					'icon'        => 'arrow-up',
				),
				'about'     => array(
					'description' => __( 'متن معرفی فروشگاه از بخش هویت و تنظیمات عمومی', 'jaamstore' ),
					'icon'        => 'info',
				),
				'quick'     => array(
					'description' => __( 'منوی دسترسی سریع پاورقی', 'jaamstore' ),
					'icon'        => 'list',
				),
				'service'   => array(
					'description' => __( 'پیگیری سفارش، قوانین و خدمات مشتریان', 'jaamstore' ),
					'icon'        => 'headset',
				),
				'channels'  => array(
					'description' => __( 'تماس، نشانی و شبکه‌های اجتماعی فروشگاه', 'jaamstore' ),
					'icon'        => 'phone',
				),
				'copyright' => array(
					'description' => __( 'متن حقوقی و اعتبار طراح در نوار پایانی', 'jaamstore' ),
					'icon'        => 'file-badge',
				),
				'badges'    => array(
					'description' => __( 'نماد اعتماد و درگاه‌های پرداخت با لینک اعتبارسنجی', 'jaamstore' ),
					'icon'        => 'badge-check',
				),
			);
		}
		return $meta;
	}

	/** @return array<string,mixed> */
	public static function fields( bool $header ): array {
		$items = array(
			'brand'   => __( 'لوگو / نام برند', 'jaamstore' ),
			'links'   => __( 'لینک‌های سفارشی', 'jaamstore' ),
			'cta'     => __( 'دکمه اختصاصی', 'jaamstore' ),
			'content' => __( 'متن و تصویر', 'jaamstore' ),
		);
		if ( $header ) {
			$items += array(
				'menu'     => __( 'دکمه منوی کشویی', 'jaamstore' ),
				'search'   => __( 'جستجوی زنده', 'jaamstore' ),
				'account'  => __( 'حساب کاربری', 'jaamstore' ),
				'wishlist' => __( 'علاقه‌مندی‌ها', 'jaamstore' ),
				'cart'     => __( 'سبد خرید', 'jaamstore' ),
				'compare'  => __( 'مقایسه', 'jaamstore' ),
				'phone'    => __( 'تلفن پشتیبانی', 'jaamstore' ),
			);
		} else {
			$items += array(
				'back'      => __( 'بازگشت به بالا', 'jaamstore' ),
				'about'     => __( 'درباره و نشانی', 'jaamstore' ),
				'quick'     => __( 'منوی دسترسی سریع', 'jaamstore' ),
				'service'   => __( 'منوی خدمات مشتریان', 'jaamstore' ),
				'channels'  => __( 'تماس و شبکه‌ها', 'jaamstore' ),
				'copyright' => __( 'کپی‌رایت', 'jaamstore' ),
				'badges'    => __( 'نشان‌های اعتماد', 'jaamstore' ),
			);
		}
		$layout   = static function ( array $top, array $main, array $bottom ) use ( $items ): array {
			$off = array_values( array_diff( array_keys( $items ), $top, $main, $bottom ) );
			return compact( 'top', 'main', 'bottom', 'off' );
		};
		$desktop  = $header ? $layout( array(), array( 'brand', 'search', 'account', 'wishlist', 'cart' ), array() ) : $layout( array( 'brand', 'back' ), array( 'about', 'quick', 'service', 'channels' ), array( 'copyright' ) );
		$mobile   = $header ? $layout( array(), array( 'menu', 'brand', 'wishlist', 'cart' ), array( 'search' ) ) : $desktop;
		$compact  = $header ? $layout( array(), array( 'menu', 'brand', 'cart' ), array() ) : $layout( array(), array( 'brand', 'channels' ), array( 'copyright' ) );
		$extended = $header ? $layout( array( 'links', 'phone' ), array( 'brand', 'search', 'compare', 'wishlist', 'cart' ), array( 'menu', 'account', 'cta' ) ) : $layout( array( 'brand', 'links', 'back' ), array( 'about', 'quick', 'service', 'channels', 'content', 'badges' ), array( 'cta', 'copyright' ) );
		$board    = array(
			'type'     => 'layout',
			'rules'    => $items,
			'meta'     => self::component_meta( $header ),
			'compact'  => $compact,
			'extended' => $extended,
		);
		$fields   = array(
			'enabled'       => array(
				'type'  => 'toggle',
				'label' => __( 'فعال‌سازی چیدمان اختصاصی به جای چیدمان اصلی', 'jaamstore' ),
			),
			'desktop'       => array(
				'label'   => __( 'دسکتاپ', 'jaamstore' ),
				'initial' => $desktop,
			) + $board,
			'mobile'        => array(
				'label'   => __( 'موبایل و تبلت', 'jaamstore' ),
				'initial' => $mobile,
			) + $board,
			'background'    => array(
				'type'  => 'color',
				'label' => __( 'رنگ زمینه', 'jaamstore' ),
			),
			'foreground'    => array(
				'type'  => 'color',
				'label' => __( 'رنگ متن و لینک‌ها', 'jaamstore' ),
			),
			'accent'        => array(
				'type'  => 'color',
				'label' => __( 'رنگ دکمه اختصاصی', 'jaamstore' ),
			),
			'spacing'       => array(
				'type'    => 'select',
				'label'   => __( 'فاصله اجزا', 'jaamstore' ),
				'initial' => 'regular',
				'rules'   => array(
					'tight'   => __( 'فشرده', 'jaamstore' ),
					'regular' => __( 'معمولی', 'jaamstore' ),
					'airy'    => __( 'باز', 'jaamstore' ),
				),
			),
			'logo'          => array(
				'type'  => 'image',
				'label' => __( 'لوگوی اختصاصی • خالی برای لوگوی عمومی', 'jaamstore' ),
			),
			'brand_desktop' => array(
				'type'    => 'select',
				'initial' => 'both',
				'label'   => __( 'نمایش برند در دسکتاپ', 'jaamstore' ),
				'rules'   => array(
					'both' => __( 'لوگو و نام', 'jaamstore' ),
					'logo' => __( 'فقط لوگو', 'jaamstore' ),
					'name' => __( 'فقط نام', 'jaamstore' ),
				),
			),
			'brand_mobile'  => array(
				'type'    => 'select',
				'initial' => 'both',
				'label'   => __( 'نمایش برند در موبایل', 'jaamstore' ),
				'rules'   => array(
					'both' => __( 'لوگو و نام', 'jaamstore' ),
					'logo' => __( 'فقط لوگو', 'jaamstore' ),
					'name' => __( 'فقط نام', 'jaamstore' ),
				),
			),
		);
		if ( $header ) {
			$fields += array(
				'sticky' => array(
					'type'    => 'select',
					'label'   => __( 'هدر چسبان', 'jaamstore' ),
					'initial' => 'none',
					'rules'   => array(
						'none'    => __( 'خاموش', 'jaamstore' ),
						'desktop' => __( 'دسکتاپ', 'jaamstore' ),
						'mobile'  => __( 'موبایل', 'jaamstore' ),
						'both'    => __( 'هر دو', 'jaamstore' ),
					),
				),
				'nav'    => array(
					'type'    => 'toggle',
					'initial' => true,
					'label'   => __( 'مگامنو زیر ردیف‌ها در دسکتاپ', 'jaamstore' ),
				),
				'bar'    => array(
					'type'    => 'toggle',
					'initial' => true,
					'label'   => __( 'نوار ثابت پایین موبایل', 'jaamstore' ),
				),
			);
		} else {
			$fields['columns'] = array(
				'type'    => 'select',
				'label'   => __( 'ستون‌های ردیف اصلی دسکتاپ', 'jaamstore' ),
				'initial' => 'four',
				'rules'   => array(
					'two'   => '۲',
					'three' => '۳',
					'four'  => '۴',
					'five'  => '۵',
				),
			);
			$fields['badges']  = array(
				'type'  => 'rows',
				'label' => __( 'نشان‌ها با لینک اعتبارسنجی', 'jaamstore' ),
				'rules' => array(
					'title' => array( 'label' => __( 'نام نشان', 'jaamstore' ) ),
					'image' => array(
						'type'  => 'image',
						'label' => __( 'تصویر', 'jaamstore' ),
					),
					'url'   => array(
						'type'  => 'url',
						'label' => __( 'لینک', 'jaamstore' ),
					),
				),
			);
		}
		$fields += array(
			'links'    => array(
				'type'  => 'rows',
				'label' => __( 'لینک‌های سفارشی', 'jaamstore' ),
				'rules' => array(
					'title' => array( 'label' => __( 'متن لینک', 'jaamstore' ) ),
					'url'   => array(
						'type'  => 'url',
						'label' => __( 'لینک', 'jaamstore' ),
					),
					'icon'  => array(
						'type'  => 'icon',
						'label' => __( 'آیکون', 'jaamstore' ),
					),
				),
			),
			'cta_text' => array( 'label' => __( 'متن دکمه اختصاصی', 'jaamstore' ) ),
			'cta_url'  => array(
				'label' => __( 'لینک دکمه اختصاصی', 'jaamstore' ),
				'type'  => 'url',
			),
			'picture'  => array(
				'type'  => 'image',
				'label' => __( 'تصویر بخش متن و تصویر', 'jaamstore' ),
			),
			'copy'     => array(
				'type'  => 'rich',
				'label' => __( 'محتوای بخش متن و تصویر', 'jaamstore' ),
			),
		);
		$variant = $fields;
		unset( $variant['enabled'] );
		foreach ( self::variants() as $key => $label ) {
			$fields[ $key ] = array(
				'type'  => 'group',
				'label' => $label,
				'rules' => $variant,
			);
		}
		return $fields;
	}
}
