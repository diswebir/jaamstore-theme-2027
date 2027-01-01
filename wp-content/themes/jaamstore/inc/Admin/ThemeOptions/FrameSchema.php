<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

/**
 * Row-based header/footer builders.
 *
 * Each device (desktop/mobile) owns an ordered list of rows. Every row uses a
 * layout (`stack`, `split`, `trio` or `columns`) made of drop areas, and every
 * component is placed at most once per device. Components that are not placed
 * simply stay in the editor library, so the legacy lane boards are migrated
 * on read instead of being dropped.
 */
final class FrameSchema {

	/**
	 * Validate one device's row list.
	 *
	 * @param array<string,string> $items
	 * @return bool
	 */
	private static function valid_rows( mixed $rows, array $items, bool $allow_empty = false ): bool {
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || ( ! $allow_empty && ! $rows ) || count( $rows ) > 6 ) {
			return false;
		}
		$seen = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || count( $row ) !== 3 || ! isset( $row['layout'], $row['areas'] ) || ! array_key_exists( 'border', $row ) ) {
				return false;
			}
			if ( ! is_string( $row['layout'] ) || ! is_bool( $row['border'] ) || ! is_array( $row['areas'] ) || ! array_is_list( $row['areas'] ) ) {
				return false;
			}
			$areas = $row['areas'];
			$valid = match ( $row['layout'] ) {
				'stack'   => 1 === count( $areas ),
				'split'   => 2 === count( $areas ),
				'trio'    => 3 === count( $areas ),
				'columns' => count( $areas ) >= 2 && count( $areas ) <= 5,
				default   => false,
			};
			if ( ! $valid ) {
				return false;
			}
			foreach ( $areas as $area ) {
				if ( ! is_array( $area ) || ! array_is_list( $area ) ) {
					return false;
				}
				foreach ( $area as $id ) {
					if ( ! is_string( $id ) || ! isset( $items[ $id ] ) || in_array( $id, $seen, true ) ) {
						return false;
					}
					$seen[] = $id;
				}
			}
		}
		return true;
	}

	/**
	 * Validate a complete two-device layout value.
	 *
	 * @param array<string,string> $items
	 */
	public static function valid( mixed $value, array $items ): bool {
		if ( ! is_array( $value ) || count( $value ) !== 2 || ! isset( $value['desktop'], $value['mobile'] ) ) {
			return false;
		}
		return self::valid_rows( $value['desktop'], $items, false ) && self::valid_rows( $value['mobile'], $items, true );
	}

	/**
	 * Build one canonical builder row.
	 *
	 * @param array<int,array<int,string>> $areas
	 * @return array{layout:string,areas:array<int,array<int,string>>,border:bool}
	 */
	private static function row( string $layout, array $areas, bool $border = false ): array {
		return array(
			'layout' => $layout,
			'areas'  => array_values( $areas ),
			'border' => $border,
		);
	}

	/** @return array<string,string> */
	private static function items( bool $header ): array {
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
		return $items;
	}

	/**
	 * Default row sets for both devices.
	 *
	 * @return array{desktop:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>,mobile:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>}
	 */
	private static function defaults( bool $header ): array {
		if ( $header ) {
			return array(
				'desktop' => array(
					self::row( 'split', array( array( 'brand', 'search' ), array( 'account', 'wishlist', 'cart' ) ) ),
				),
				'mobile'  => array(
					self::row( 'split', array( array( 'menu', 'brand' ), array( 'wishlist', 'cart' ) ) ),
					self::row( 'stack', array( array( 'search' ) ) ),
				),
			);
		}
		$footer = array(
			self::row( 'split', array( array( 'brand' ), array( 'back' ) ) ),
			self::row( 'columns', array( array( 'about' ), array( 'quick' ), array( 'service' ), array( 'channels' ) ) ),
			self::row( 'stack', array( array( 'copyright' ) ), true ),
		);
		return array(
			'desktop' => $footer,
			'mobile'  => $footer,
		);
	}

	/**
	 * One-click row templates; each template ships desktop and mobile rows.
	 *
	 * @return array<string,array{desktop:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>,mobile:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>}>
	 */
	public static function templates( bool $header ): array {
		$standard = self::defaults( $header );
		if ( $header ) {
			return array(
				'standard' => $standard,
				'minimal'  => array(
					'desktop' => array(
						self::row( 'trio', array( array(), array( 'brand' ), array( 'account', 'cart' ) ) ),
					),
					'mobile'  => array(
						self::row( 'split', array( array( 'menu', 'brand' ), array( 'cart' ) ) ),
					),
				),
				'extended' => array(
					'desktop' => array(
						self::row( 'stack', array( array( 'links', 'phone' ) ) ),
						self::row( 'trio', array( array( 'brand' ), array( 'search' ), array( 'account', 'wishlist', 'compare', 'cart' ) ) ),
						self::row( 'stack', array( array( 'cta' ) ) ),
					),
					'mobile'  => array(
						self::row( 'split', array( array( 'menu', 'brand' ), array( 'wishlist', 'cart' ) ) ),
						self::row( 'stack', array( array( 'search' ) ) ),
						self::row( 'stack', array( array( 'cta' ) ) ),
					),
				),
			);
		}
		return array(
			'standard' => $standard,
			'minimal'  => array(
				'desktop' => array(
					self::row( 'split', array( array( 'brand' ), array( 'back' ) ) ),
					self::row( 'stack', array( array( 'copyright' ) ), true ),
				),
				'mobile'  => array(
					self::row( 'split', array( array( 'brand' ), array( 'back' ) ) ),
					self::row( 'stack', array( array( 'copyright' ) ), true ),
				),
			),
			'extended' => array(
				'desktop' => array(
					self::row( 'split', array( array( 'brand', 'links' ), array( 'back' ) ) ),
					self::row( 'columns', array( array( 'about' ), array( 'quick' ), array( 'service' ), array( 'channels' ) ) ),
					self::row( 'stack', array( array( 'content', 'badges' ) ), true ),
					self::row( 'split', array( array( 'copyright' ), array( 'cta' ) ) ),
				),
				'mobile'  => array(
					self::row( 'split', array( array( 'brand' ), array( 'back' ) ) ),
					self::row( 'columns', array( array( 'about', 'quick' ), array( 'service', 'channels' ) ) ),
					self::row( 'stack', array( array( 'copyright' ) ), true ),
				),
			),
		);
	}

	/**
	 * Convert one legacy lane board (top/main/bottom/off) into builder rows.
	 *
	 * @param array<string,mixed>  $board
	 * @param array<string,string> $items
	 * @return array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>
	 */
	private static function convert_board( array $board, array $items, bool $header, string $device, int $columns = 4 ): array {
		$lane = static function ( string $name ) use ( $board, $items ): array {
			$ids    = array();
			$source = is_array( $board[ $name ] ?? null ) ? $board[ $name ] : array();
			foreach ( $source as $id ) {
				if ( is_string( $id ) && isset( $items[ $id ] ) && ! in_array( $id, $ids, true ) ) {
					$ids[] = $id;
				}
			}
			return $ids;
		};
		$rows = array();
		$top  = $lane( 'top' );
		if ( $top ) {
			$rows[] = self::row( 'stack', array( $top ) );
		}
		$main = $lane( 'main' );
		// Keep each legacy component once even if an old board repeated it across lanes.
		foreach ( $rows as $existing ) {
			$main = array_values( array_diff( $main, $existing['areas'][0] ) );
		}
		if ( $main ) {
			if ( $header ) {
				$start_set = array_flip( array( 'menu', 'brand', 'search', 'links', 'phone' ) );
				$start     = array_values( array_filter( $main, static fn( string $id ): bool => isset( $start_set[ $id ] ) ) );
				$end       = array_values( array_filter( $main, static fn( string $id ): bool => ! isset( $start_set[ $id ] ) ) );
				$rows[]    = $start && $end ? self::row( 'split', array( $start, $end ) ) : self::row( 'stack', array( $main ) );
			} elseif ( 1 === count( $main ) ) {
				$rows[] = self::row( 'stack', array( $main ) );
			} else {
				$cols  = min( 5, max( 2, min( $columns, count( $main ) ) ) );
				$areas = array();
				foreach ( $main as $index => $id ) {
					$areas[ min( $index, $cols - 1 ) ][] = $id;
				}
				$rows[] = self::row( 'columns', array_values( $areas ) );
			}
		}
		$placed = array();
		foreach ( $rows as $existing ) {
			foreach ( $existing['areas'] as $area ) {
				$placed = array_merge( $placed, $area );
			}
		}
		$bottom = array_values( array_diff( $lane( 'bottom' ), $placed ) );
		if ( $bottom ) {
			$rows[] = self::row( 'stack', array( $bottom ), ! $header );
		}
		if ( ! $rows ) {
			$has_explicit_board = isset( $board['top'] ) || isset( $board['main'] ) || isset( $board['bottom'] ) || isset( $board['off'] );
			if ( 'mobile' === $device && $has_explicit_board ) {
				return array();
			}
			return 'mobile' === $device ? self::defaults( $header )['mobile'] : self::defaults( $header )['desktop'];
		}
		if ( count( $rows ) > 6 ) {
			$head      = array_slice( $rows, 0, 6 );
			$last_area = count( $head[5]['areas'] ) - 1;
			foreach ( array_slice( $rows, 6 ) as $overflow ) {
				foreach ( $overflow['areas'] as $area ) {
					$head[5]['areas'][ $last_area ] = array_merge( $head[5]['areas'][ $last_area ], $area );
				}
			}
			return $head;
		}
		return $rows;
	}

	/**
	 * Normalize any stored layout value into the row-based format, migrating
	 * legacy lane boards and falling back to the default rows for bad data.
	 *
	 * @param array<string,string> $items
	 * @return array{desktop:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>,mobile:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>}
	 */
	public static function migrate_value( mixed $value, array $items, bool $header ): array {
		if ( self::valid( $value, $items ) ) {
			/** @var array{desktop:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>,mobile:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>} $value */
			return $value;
		}
		if ( is_array( $value ) && ( isset( $value['top'] ) || isset( $value['main'] ) || isset( $value['bottom'] ) || isset( $value['off'] ) ) ) {
			return array(
				'desktop' => self::convert_board( $value, $items, $header, 'desktop' ),
				'mobile'  => self::convert_board( $value, $items, $header, 'mobile' ),
			);
		}
		return self::defaults( $header );
	}

	/**
	 * Build the row layout for a whole stored builder section (used when an
	 * old section still carries `desktop`/`mobile` lane boards).
	 *
	 * @param array<string,mixed>  $section
	 * @param array<string,string> $items
	 * @return array{desktop:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>,mobile:array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}>}
	 */
	public static function migrate_section( array $section, array $items, bool $header ): array {
		if ( isset( $section['layout'] ) ) {
			return self::migrate_value( $section['layout'], $items, $header );
		}
		$columns = array(
			'two'   => 2,
			'three' => 3,
			'four'  => 4,
			'five'  => 5,
		)[ is_string( $section['columns'] ?? null ) ? $section['columns'] : '' ] ?? 4;
		$desktop = is_array( $section['desktop'] ?? null ) ? $section['desktop'] : array();
		$mobile  = is_array( $section['mobile'] ?? null ) ? $section['mobile'] : array();
		return array(
			'desktop' => self::convert_board( $desktop, $items, $header, 'desktop', $columns ),
			'mobile'  => self::convert_board( $mobile, $items, $header, 'mobile', $columns ),
		);
	}

	/**
	 * Upgrade a stored/exported builder section in place: replace legacy lane
	 * boards with the row layout, including per-page variant groups.
	 *
	 * @param array<string,mixed> $section
	 * @return array<string,mixed>
	 */
	public static function upgrade_section( array $section, bool $header ): array {
		if ( array_key_exists( 'layout', $section ) || array_key_exists( 'desktop', $section ) || array_key_exists( 'mobile', $section ) ) {
			$section['layout'] = self::migrate_section( $section, self::items( $header ), $header );
			unset( $section['desktop'], $section['mobile'] );
		}
		foreach ( array_keys( self::variants() ) as $variant ) {
			if ( is_array( $section[ $variant ] ?? null ) ) {
				$section[ $variant ] = self::upgrade_section( $section[ $variant ], $header );
			}
		}
		return $section;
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
		$templates = self::templates( $header );
		$fields    = array(
			'enabled'       => array(
				'type'  => 'toggle',
				'label' => __( 'فعال‌سازی چیدمان اختصاصی به جای چیدمان اصلی', 'jaamstore' ),
			),
			'layout'        => array(
				'type'      => 'layout',
				'label'     => __( 'سازنده ردیفی چیدمان', 'jaamstore' ),
				'rules'     => self::items( $header ),
				'meta'      => self::components( $header ),
				'variant'   => $header ? 'header' : 'footer',
				'initial'   => $templates['standard'],
				'templates' => $templates,
			),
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
			$fields['badges'] = array(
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
