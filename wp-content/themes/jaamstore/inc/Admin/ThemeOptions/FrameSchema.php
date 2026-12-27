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
	 * Describe every builder component with an icon and a short editor hint.
	 *
	 * @return array<string,array{icon:string,desc:string}>
	 */
	public static function components( bool $header ): array {
		$meta = array(
			'brand'   => array(
				'icon' => 'brand',
				'desc' => __( 'لوگو و نام فروشگاه؛ از تنظیمات هویت خوانده می‌شود.', 'jaamstore' ),
			),
			'links'   => array(
				'icon' => 'arrow-up-left',
				'desc' => __( 'پیوندهای سفارشی تعریف‌شده در پایین همین بخش.', 'jaamstore' ),
			),
			'cta'     => array(
				'icon' => 'zap',
				'desc' => __( 'دکمه برجسته با متن و لینک اختصاصی.', 'jaamstore' ),
			),
			'content' => array(
				'icon' => 'type',
				'desc' => __( 'بلوک متن و تصویر اختصاصی این بخش.', 'jaamstore' ),
			),
		);
		if ( $header ) {
			$meta += array(
				'menu'     => array(
					'icon' => 'menu',
					'desc' => __( 'دکمه بازکردن منوی موبایل و کشوی ناوبری.', 'jaamstore' ),
				),
				'search'   => array(
					'icon' => 'search',
					'desc' => __( 'جستجوی زنده محصولات با پیشنهادهای جستجو.', 'jaamstore' ),
				),
				'account'  => array(
					'icon' => 'user-round',
					'desc' => __( 'ورود و حساب کاربری مشتری.', 'jaamstore' ),
				),
				'wishlist' => array(
					'icon' => 'heart',
					'desc' => __( 'علاقه‌مندی‌ها با شمارنده.', 'jaamstore' ),
				),
				'cart'     => array(
					'icon' => 'shopping-cart',
					'desc' => __( 'سبد خرید با شمارنده زنده.', 'jaamstore' ),
				),
				'compare'  => array(
					'icon' => 'arrow-right-left',
					'desc' => __( 'صفحه مقایسه محصولات.', 'jaamstore' ),
				),
				'phone'    => array(
					'icon' => 'headset',
					'desc' => __( 'تلفن مشاوره خرید از تنظیمات تماس.', 'jaamstore' ),
				),
			);
		} else {
			$meta += array(
				'back'      => array(
					'icon' => 'arrow-up',
					'desc' => __( 'پیوند بازگشت به ابتدای صفحه.', 'jaamstore' ),
				),
				'about'     => array(
					'icon' => 'info',
					'desc' => __( 'متن «درباره فروشگاه» از بخش هویت.', 'jaamstore' ),
				),
				'quick'     => array(
					'icon' => 'layout-grid',
					'desc' => __( 'منوی دسترسی سریع فوتر.', 'jaamstore' ),
				),
				'service'   => array(
					'icon' => 'headset',
					'desc' => __( 'منوی خدمات مشتریان فوتر.', 'jaamstore' ),
				),
				'channels'  => array(
					'icon' => 'phone',
					'desc' => __( 'تلفن‌ها، ایمیل، نشانی و شبکه‌های اجتماعی.', 'jaamstore' ),
				),
				'copyright' => array(
					'icon' => 'badge-check',
					'desc' => __( 'کپی‌رایت و اعتبار طراحی دیس وب.', 'jaamstore' ),
				),
				'badges'    => array(
					'icon' => 'shield-check',
					'desc' => __( 'نمادهای اعتماد و درگاه‌های پرداخت.', 'jaamstore' ),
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
			'meta'     => self::components( $header ),
			'variant'  => $header ? 'header' : 'footer',
			'compact'  => $compact,
			'extended' => $extended,
		);
		$fields   = array(
			'enabled'       => array(
				'type'  => 'toggle',
				'label' => __( 'فعال‌سازی چیدمان اختصاصی به جای چیدمان اصلی', 'jaamstore' ),
			),
			'desktop'       => array(
				'label'   => __( 'چیدمان واکنش‌گرا (دسکتاپ + موبایل)', 'jaamstore' ),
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
