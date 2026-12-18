<?php
/**
 * حل‌کننده داده مگامنو و ناوبری (فاز ۴ گام‌های ۲ و ۳).
 *
 * تنظیمات تب «هدر» را با دسته‌های واقعی ووکامرس ترکیب می‌کند و یک ساختار
 * یکدست تحویل قالب‌ها می‌دهد؛ هر سه سطح ناوبری (مگامنوی دسکتاپ، دراور
 * موبایل و گروه‌های نوار پایین) از همین خروجی رندر می‌شوند.
 *
 * - حالت auto متصل به دسته مادر: ستون اول از زیردسته‌های مستقیم دسته انتخابی
 *   ساخته می‌شود؛ ستون‌های دستی تنظیمات بعد از آن می‌آیند. دسته نامعتبر یا
 *   صفر یعنی فقط ستون‌های دستی، و نبود هر ستونی یعنی فال‌بک به دسته‌های
 *   سطح‌یک فروشگاه.
 * - برچسب «بدون محصول» داینامیک است: برای لینک‌های خودکار از `term->count` و
 *   برای لینک‌های دستی از روی اسلاگ داخل URL و نگاشت اسلاگ به شمارنده دسته.
 * - نوار دسکتاپ از `desktop_bar_items` و گروه‌ها ساخته می‌شود: آیتم نوار که
 *   URLاش با `href` یک گروه برابر باشد به دکمه همان گروه تبدیل می‌شود و
 *   گروه‌های باقی‌مانده بلافاصله بعد از اولین آیتم نوار درج می‌شوند.
 *
 * @package JaamStore
 * @subpackage Navigation
 */

declare( strict_types=1 );

namespace JaamStore\Navigation;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;

/**
 * Mega menu resolver.
 */
class MegaMenuResolver {

	/** سقف لینک در هر ستون خودکار. */
	private const MAX_AUTO_LINKS = 12;

	/**
	 * حل داده مگامنو و نوار دسکتاپ.
	 *
	 * @param array<mixed>|null $header_settings تنظیمات تب «هدر»؛ null یعنی خواندن از تنظیمات ذخیره‌شده.
	 * @return array{groups: array<int,array<string,mixed>>, bar: array<int,array<string,mixed>>}
	 */
	/**
	 * Resolve.
	 *
	 * @param array<mixed>|null $header_settings Header settings.
	 * @return array<mixed>
	 */
	public static function resolve( ?array $header_settings = null ): array {
		if ( null === $header_settings ) {
			// کش گذرا (فاز ۸): فقط وقتی تنظیمات از ذخیره خوانده می‌شود؛ باطل‌سازی در FrontCache.
			return \JaamStore\Setup\FrontCache::remember(
				'megamenu',
				static function (): array {
					$options = OptionsSchema::get_options();
					$header  = isset( $options['header'] ) && is_array( $options['header'] ) ? $options['header'] : array();
					return self::resolve( $header );
				}
			);
		}

		$raw_groups = isset( $header_settings['megamenu'] ) && is_array( $header_settings['megamenu'] ) ? $header_settings['megamenu'] : array();
		$bar_items  = isset( $header_settings['desktop_bar_items'] ) && is_array( $header_settings['desktop_bar_items'] ) ? $header_settings['desktop_bar_items'] : array();

		$terms       = self::product_categories();
		$slug_counts = self::slug_count_map( $terms );
		$groups      = array();
		$index       = 0;
		foreach ( $raw_groups as $raw ) {
			++$index;
			if ( ! is_array( $raw ) || empty( $raw['enabled'] ) ) {
				continue;
			}
			$groups[] = self::build_group( $raw, $index, $terms, $slug_counts );
		}

		return array(
			'groups' => $groups,
			'bar'    => self::desktop_bar( $bar_items, $groups ),
		);
	}

	/**
	 * ساخت یک گروه نرمال‌شده از ردیف تنظیمات.
	 *
	 * @param array<int|string,mixed> $raw         ردیف گروه در تنظیمات.
	 * @param int                     $index       شماره گروه (برای id پایدار).
	 * @param array<int,object>       $terms       همه دسته‌های محصول.
	 * @param array<string,int>       $slug_counts نگاشت اسلاگ به شمارنده محصول.
	 * @return array<string,mixed>
	 */
	/**
	 * Build group.
	 *
	 * @param array<mixed> $raw Raw.
	 * @param int          $index Index.
	 * @param array<mixed> $terms Terms.
	 * @param array<mixed> $slug_counts Slug counts.
	 * @return array<mixed>
	 */
	private static function build_group( array $raw, int $index, array $terms, array $slug_counts ): array {
		$title = trim( self::str( $raw['title'] ?? '' ) );
		$icon  = trim( self::str( $raw['icon'] ?? '' ) );
		if ( '' === $icon || ! Icons::has( $icon ) ) {
			$icon = 'layout-grid';
		}
		$mode     = 'manual' === self::str( $raw['mode'] ?? 'auto' ) ? 'manual' : 'auto';
		$auto_id  = isset( $raw['auto_category_id'] ) ? (int) $raw['auto_category_id'] : 0;
		$parent   = null;
		$children = array();
		if ( $auto_id > 0 ) {
			foreach ( $terms as $term ) {
				if ( (int) $term->term_id === $auto_id ) {
					$parent = $term;
					break;
				}
			}
			if ( null !== $parent ) {
				foreach ( $terms as $term ) {
					if ( (int) $term->parent === $auto_id ) {
						$children[] = $term;
					}
				}
			}
		}

		$href = trim( self::str( $raw['href'] ?? '' ) );
		if ( '' === $href && null !== $parent ) {
			$href = self::term_url( $parent );
		}

		$columns   = array();
		$link_rows = array();
		foreach ( $children as $child ) {
			$link_rows[] = array(
				'label' => (string) $child->name,
				'url'   => self::term_url( $child ),
				'count' => (int) ( $child->count ?? 0 ),
			);
		}
		if ( $link_rows ) {
			$columns[] = self::column_from_links( $link_rows, (string) $parent->name );
		}

		$manual_columns = isset( $raw['columns'] ) && is_array( $raw['columns'] ) ? $raw['columns'] : array();
		$manual_columns = self::normalize_columns( $manual_columns );
		$manual_columns = self::mark_empty_links( $manual_columns, $slug_counts );
		$columns        = array_merge( $columns, $manual_columns );

		if ( ! $columns ) {
			$top_links = array();
			foreach ( $terms as $term ) {
				if ( 0 === (int) $term->parent ) {
					$top_links[] = array(
						'label' => (string) $term->name,
						'url'   => self::term_url( $term ),
						'count' => (int) ( $term->count ?? 0 ),
					);
				}
			}
			if ( $top_links ) {
				$columns[] = self::column_from_links( $top_links, __( 'دسته‌بندی‌ها', 'jaamstore' ) );
			}
		}

		$promo = self::build_promo( isset( $raw['promo'] ) && is_array( $raw['promo'] ) ? $raw['promo'] : array(), $href );

		return array(
			'id'           => 'group-' . $index,
			'title'        => $title,
			'icon'         => $icon,
			'href'         => $href,
			'href_display' => '' !== $href ? $href : self::shop_url(),
			'mode'         => $mode,
			'columns'      => $columns,
			'promo'        => $promo,
			'heading'      => self::heading_text( $title, $promo ),
			'drawer_first' => self::drawer_first_text( $promo ),
			'is_journal'   => null !== $promo && 'promo-journal' === $promo['style'],
		);
	}

	/**
	 * ساخت پرومو گروه؛ اگر عنوان و تصویر هر دو خالی باشند null برگردانده می‌شود.
	 *
	 * @param array<string,mixed> $raw_promo ردیف پرومو در تنظیمات.
	 * @param string              $fallback_href لینک جایگزین وقتی پرومو href ندارد.
	 * @return array<string,string>|null
	 */
	/**
	 * Build promo.
	 *
	 * @param array<mixed> $raw_promo Raw promo.
	 * @param string       $fallback_href Fallback href.
	 * @return array<mixed>|null
	 */
	private static function build_promo( array $raw_promo, string $fallback_href ): ?array {
		if ( ! $raw_promo ) {
			return null;
		}
		$style = trim( self::str( $raw_promo['style'] ?? 'promo-phones' ) );
		if ( '' === $style ) {
			$style = 'promo-phones';
		}
		$image = self::resolve_image( trim( self::str( $raw_promo['image'] ?? '' ) ) );
		$title = trim( self::str( $raw_promo['title'] ?? '' ) );
		if ( '' === $title && '' === $image ) {
			return null;
		}
		$href = trim( self::str( $raw_promo['href'] ?? '' ) );

		return array(
			'label' => trim( self::str( $raw_promo['label'] ?? '' ) ),
			'title' => $title,
			'image' => $image,
			'style' => $style,
			'href'  => '' !== $href ? $href : ( '' !== $fallback_href ? $fallback_href : self::shop_url() ),
			'cta'   => 'promo-journal' === $style
				? __( 'مشاهده مقاله', 'jaamstore' )
				: __( 'مشاهده مدل‌ها', 'jaamstore' ),
		);
	}

	/** تبدیل مقدار تصویر پرومو به URL (پیشوند `store:` یعنی پرست استودیویی). */
	/** رشته امن از مقدار احتمالاً خراب تنظیمات (آرایه هرگز cast نمی‌شود). */
	/**
	 * Str.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function str( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Resolve image.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function resolve_image( string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		if ( 0 === strpos( $value, 'store:' ) ) {
			return StudioPresets::store_url( substr( $value, strlen( 'store:' ) ) );
		}
		return StudioPresets::resolve_image_value( $value );
	}

	/** متن لینک هدر پنل گروه. */
	/**
	 * Heading text.
	 *
	 * @param string            $title Title.
	 * @param array<mixed>|null $promo Promo.
	 * @return string
	 */
	private static function heading_text( string $title, ?array $promo ): string {
		if ( null !== $promo && 'promo-journal' === $promo['style'] ) {
			return __( 'همه مقاله‌ها', 'jaamstore' );
		}
		if ( '' === $title ) {
			return __( 'همه محصولات', 'jaamstore' );
		}
		/* translators: %s: نام دسته یا گروه */
		return sprintf( __( 'همهٔ %s', 'jaamstore' ), $title );
	}

	/** متن لینک اول آکاردئون دراور برای گروه. */
	/**
	 * Drawer first text.
	 *
	 * @param array<mixed>|null $promo Promo.
	 * @return string
	 */
	private static function drawer_first_text( ?array $promo ): string {
		if ( null !== $promo && 'promo-journal' === $promo['style'] ) {
			return __( 'تمام مقالات', 'jaamstore' );
		}
		return __( 'همه محصولات این دسته', 'jaamstore' );
	}

	/**
	 * ساخت نوار دسکتاپ از آیتم‌های تنظیمات و گروه‌های فعال.
	 *
	 * خروجی هر آیتم یکی از این دو شکل است:
	 * - `['type' => 'link', 'label' => ..., 'url' => ..., 'class' => ...]`
	 * - `['type' => 'group', 'group_id' => ..., 'label' => ...]`
	 *
	 * @param array<int,mixed>               $bar_items ردیف‌های desktop_bar_items.
	 * @param array<int,array<string,mixed>> $groups گروه‌های نرمال‌شده فعال.
	 * @return array<int,array<string,string>>
	 */
	/**
	 * Desktop bar.
	 *
	 * @param array<mixed> $bar_items Bar items.
	 * @param array<mixed> $groups Groups.
	 * @return array<mixed>
	 */
	public static function desktop_bar( array $bar_items, array $groups ): array {
		$group_by_href = array();
		foreach ( $groups as $group ) {
			$href = isset( $group['href'] ) ? (string) $group['href'] : '';
			if ( '' !== $href ) {
				$group_by_href[ self::url_path_key( $href ) ] = $group;
			}
		}

		$entries  = array();
		$consumed = array();
		foreach ( $bar_items as $item ) {
			if ( ! is_array( $item ) || empty( $item['enabled'] ) ) {
				continue;
			}
			$url   = trim( self::str( $item['url'] ?? '' ) );
			$label = trim( self::str( $item['label'] ?? '' ) );
			if ( '' === $url && '' === $label ) {
				continue;
			}
			$key = self::url_path_key( $url );
			if ( isset( $group_by_href[ $key ] ) && ! isset( $consumed[ $group_by_href[ $key ]['id'] ] ) ) {
				$group                    = $group_by_href[ $key ];
				$consumed[ $group['id'] ] = true;
				$entries[]                = array(
					'type'     => 'group',
					'group_id' => (string) $group['id'],
					'label'    => (string) $group['title'],
				);
				continue;
			}
			$entries[] = array(
				'type'  => 'link',
				'label' => '' !== $label ? $label : $url,
				'url'   => $url,
				'class' => self::bar_link_class( $url ),
			);
		}

		$leftover = array();
		foreach ( $groups as $group ) {
			if ( ! isset( $consumed[ $group['id'] ] ) ) {
				$leftover[] = array(
					'type'     => 'group',
					'group_id' => (string) $group['id'],
					'label'    => (string) $group['title'],
				);
			}
		}

		if ( ! $entries ) {
			return $leftover;
		}
		$first = array_shift( $entries );
		return array_merge( array( $first ), $leftover, $entries );
	}

	/** کلاس اختصاصی آیتم نوار بر اساس مسیر URL (مثل رفرنس). */
	/**
	 * Bar link class.
	 *
	 * @param string $url Url.
	 * @return string
	 */
	private static function bar_link_class( string $url ): string {
		$key = self::url_path_key( $url );
		if ( false !== strpos( $key, 'compare' ) ) {
			return 'compare-nav';
		}
		if ( false !== strpos( $key, 'daily-price' ) ) {
			return 'price-nav';
		}
		if ( false !== strpos( $key, 'shop' ) ) {
			return 'store-nav';
		}
		return '';
	}

	/** کلید مقایسه مسیر URL: مسیر بدون اسلش ابتدا/انتها (برای تطبیق href گروه با آیتم نوار). */
	/**
	 * Url path key.
	 *
	 * @param string $url Url.
	 * @return string
	 */
	private static function url_path_key( string $url ): string {
		$path = parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- تابع خالص بدون وابستگی به وردپرس؛ ورودی مسیر داخلی است.
		if ( ! is_string( $path ) ) {
			$path = $url;
		}
		return trim( urldecode( $path ), '/' );
	}

	/**
	 * ساخت یک ستون از ردیف لینک‌های خام (خالص؛ بدون وابستگی به وردپرس).
	 *
	 * @param array<int,array{label?:string,url?:string,count?:int|string}> $links
	 */
	/**
	 * Column from links.
	 *
	 * @param array<mixed> $links Links.
	 * @param string       $title Title.
	 * @return array<mixed>
	 */
	public static function column_from_links( array $links, string $title ): array {
		$out = array();
		foreach ( array_slice( $links, 0, self::MAX_AUTO_LINKS ) as $link ) {
			$label = trim( self::str( $link['label'] ?? '' ) );
			$url   = trim( self::str( $link['url'] ?? '' ) );
			if ( '' === $label && '' === $url ) {
				continue;
			}
			$out[] = array(
				'label' => $label,
				'url'   => $url,
				'empty' => isset( $link['count'] ) && 0 === (int) $link['count'],
			);
		}
		return array(
			'title' => $title,
			'links' => $out,
		);
	}

	/**
	 * نرمال‌سازی ستون‌های دستی تنظیمات به شکل خروجی یکدست (بدون پرچم empty).
	 *
	 * @param array<int,mixed> $columns
	 * @return array<int,array{title:string,links:array<int,array{label:string,url:string,empty:bool}>}>
	 */
	/**
	 * Normalize columns.
	 *
	 * @param array<mixed> $columns Columns.
	 * @return array<mixed>
	 */
	private static function normalize_columns( array $columns ): array {
		$out = array();
		foreach ( $columns as $column ) {
			if ( ! is_array( $column ) ) {
				continue;
			}
			$links     = array();
			$raw_links = isset( $column['links'] ) && is_array( $column['links'] ) ? $column['links'] : array();
			foreach ( $raw_links as $link ) {
				if ( ! is_array( $link ) ) {
					continue;
				}
				$label = trim( self::str( $link['label'] ?? '' ) );
				$url   = trim( self::str( $link['url'] ?? '' ) );
				if ( '' === $label && '' === $url ) {
					continue;
				}
				$links[] = array(
					'label' => $label,
					'url'   => $url,
					'empty' => false,
				);
			}
			$out[] = array(
				'title' => trim( self::str( $column['title'] ?? '' ) ),
				'links' => $links,
			);
		}
		return $out;
	}

	/**
	 * پرچم «بدون محصول» لینک‌های دستی بر اساس اسلاگ دسته در URL (خالص).
	 *
	 * @param array<int,array{title:string,links:array<int,array{label:string,url:string,empty:bool}>}> $columns
	 * @param array<string,int>                                                                         $slug_counts نگاشت اسلاگ دسته به شمارنده محصول.
	 */
	/**
	 * Mark empty links.
	 *
	 * @param array<mixed> $columns Columns.
	 * @param array<mixed> $slug_counts Slug counts.
	 * @return array<mixed>
	 */
	public static function mark_empty_links( array $columns, array $slug_counts ): array {
		foreach ( $columns as $i => $column ) {
			foreach ( $column['links'] as $j => $link ) {
				$slug = self::category_slug_from_url( (string) $link['url'] );
				if ( null !== $slug && array_key_exists( $slug, $slug_counts ) ) {
					$columns[ $i ]['links'][ $j ]['empty'] = 0 === (int) $slug_counts[ $slug ];
				}
			}
		}
		return $columns;
	}

	/** استخراج اسلاگ دسته محصول از URL لینک (بخش بعد از product-category). */
	/**
	 * Category slug from url.
	 *
	 * @param string $url Url.
	 * @return string|null
	 */
	private static function category_slug_from_url( string $url ): ?string {
		$path = parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- تابع خالص بدون وابستگی به وردپرس؛ ورودی مسیر داخلی است.
		if ( ! is_string( $path ) ) {
			return null;
		}
		$segments = explode( '/', trim( $path, '/' ) );
		$pos      = array_search( 'product-category', $segments, true );
		if ( false === $pos || ! isset( $segments[ $pos + 1 ] ) || '' === $segments[ $pos + 1 ] ) {
			return null;
		}
		return urldecode( $segments[ $pos + 1 ] );
	}

	/**
	 * همه دسته‌های محصول (با شمارنده، شامل خالی‌ها).
	 *
	 * فیلتر روی taxonomy/parent در PHP هم انجام می‌شود تا با WP_Query جعلی تست
	 * (که آرگومان‌ها را نادیده می‌گیرد) هم درست کار کند.
	 *
	 * @return array<int,object>
	 */
	/**
	 * Product categories.
	 *
	 * @return array<mixed>
	 */
	private static function product_categories(): array {
		if ( ! function_exists( 'get_terms' ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$out = array();
		foreach ( $terms as $term ) {
			if ( ! is_object( $term ) ) {
				continue;
			}
			if ( 'product_cat' !== (string) $term->taxonomy ) {
				continue;
			}
			$out[] = $term;
		}
		return $out;
	}

	/**
	 * نگاشت اسلاگ دسته به شمارنده محصول.
	 *
	 * @param array<int,object> $terms
	 * @return array<string,int>
	 */
	/**
	 * Slug count map.
	 *
	 * @param array<mixed> $terms Terms.
	 * @return array<mixed>
	 */
	private static function slug_count_map( array $terms ): array {
		$map = array();
		foreach ( $terms as $term ) {
			if ( isset( $term->slug ) && '' !== (string) $term->slug ) {
				$map[ (string) $term->slug ] = (int) ( $term->count ?? 0 );
			}
		}
		return $map;
	}

	/** URL یک دسته محصول؛ با get_term_link و فال‌بک مسیر استاندارد ووکامرس. */
	/**
	 * Term url.
	 *
	 * @param mixed $term Term.
	 * @return string
	 */
	public static function term_url( $term ): string {
		if ( function_exists( 'get_term_link' ) ) {
			$url = get_term_link( $term );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		$slug = '';
		if ( is_object( $term ) ) {
			$slug = (string) ( $term->slug ?? '' );
		} elseif ( is_array( $term ) ) {
			$slug = self::str( $term['slug'] ?? '' );
		}
		$path = '/product-category/' . $slug;
		return function_exists( 'home_url' ) ? home_url( $path ) : $path;
	}

	/** URL صفحه فروشگاه (فال‌بک لینک‌های خالی گروه). */
	/**
	 * Shop url.
	 *
	 * @return string
	 */
	private static function shop_url(): string {
		return function_exists( 'home_url' ) ? home_url( '/shop' ) : '/shop';
	}

	/**
	 * قالب نمایشی شماره تماس با ارقام فارسی: موبایل (شروع با ۰۹) = «۰۹۱۳ ۸۰۰ ۸۷۶۳»
	 * (گروه‌های ۴-۳-۴) و ثابت (پیش‌شماره سه‌رقمی) = «۰۳۱ ۳۲۲۴ ۵۵۰۰» (۳-۴-۴).
	 * ورودی غیراستاندارد عیناً (trim‌شده) برمی‌گردد.
	 */
	/**
	 * Phone label.
	 *
	 * @param string $raw Raw.
	 * @return string
	 */
	public static function phone_label( string $raw ): string {
		$raw    = trim( $raw );
		$digits = (string) preg_replace( '/[^0-9]/', '', $raw );
		if ( 11 === strlen( $digits ) ) {
			$first   = '09' === substr( $digits, 0, 2 ) ? 4 : 3;
			$grouped = substr( $digits, 0, $first ) . ' ' . substr( $digits, $first, 11 - $first - 4 ) . ' ' . substr( $digits, 7 );
			return self::fa_digits( $grouped );
		}
		return $raw;
	}

	/** لینک tel: فقط رقم و + در href می‌ماند. */
	/**
	 * Tel href.
	 *
	 * @param string $raw Raw.
	 * @return string
	 */
	public static function tel_href( string $raw ): string {
		return (string) preg_replace( '/[^0-9+]/', '', trim( $raw ) );
	}

	/** تبدیل ارقام لاتین به فارسی. */
	/**
	 * Fa digits.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function fa_digits( string $text ): string {
		return strtr(
			$text,
			array(
				'0' => '۰',
				'1' => '۱',
				'2' => '۲',
				'3' => '۳',
				'4' => '۴',
				'5' => '۵',
				'6' => '۶',
				'7' => '۷',
				'8' => '۸',
				'9' => '۹',
			)
		);
	}
}
