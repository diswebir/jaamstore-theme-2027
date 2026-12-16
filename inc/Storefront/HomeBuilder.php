<?php
/**
 * jaamstore — سازندهٔ دادهٔ بخش‌های صفحهٔ اصلی (پویا، متصل به پنل کلاسیک).
 *
 * هر متد یک بخش از `front-page.php` را می‌سازد؛ هیچ محتوای هاردکدشده‌ای در
 * خروجی نیست و حالت خالی (سایت بدون محصول/مقاله/دسته) بدون خطا برمی‌گردد.
 *
 * @package JaamStore
 */

namespace JaamStore\Storefront;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\Catalog\ProductAdapter;
use JaamStore\Navigation\MegaMenuResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HomeBuilder {

	/** ماه‌های فارسی برای تاریخ جلالی ساده. */
	private const MONTHS = array(
		1 => 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
		'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند',
	);

	/* ==========================================================================
	   ترتیب و وضعیت بخش‌ها (تب ۴ پنل)
	   ========================================================================== */

	/**
	 * فهرست بخش‌ها با ترتیب و on/off پنل کلاسیک.
	 *
	 * @return array<int, array{id: string, on: bool}>
	 */
	public static function sections(): array {
		$rows = (array) OptionsSchema::get( 'home.sections', array() );
		$out  = array();

		foreach ( $rows as $row ) {
			$row = (array) $row;
			$id  = sanitize_key( (string) ( $row['id'] ?? '' ) );
			if ( $id ) {
				$out[] = array(
					'id' => $id,
					'on' => ! empty( $row['on'] ),
				);
			}
		}

		return $out;
	}

	/** آیا بخشی با این شناسه روشن است؟ */
	public static function section_on( string $id ): bool {
		foreach ( self::sections() as $row ) {
			if ( $row['id'] === $id ) {
				return $row['on'];
			}
		}

		return false;
	}

	/* ==========================================================================
	   ابزارهای مشترک
	   ========================================================================== */

	/**
	 * تبدیل مسیر نسبی تصویر (`store/x.webp`) به URL؛ URL مطلق دست‌نخورده.
	 */
	public static function image_url( string $path ): string {
		$path = trim( $path );
		if ( '' === $path ) {
			return '';
		}
		if ( str_starts_with( $path, 'http' ) || str_starts_with( $path, '/' ) || str_starts_with( $path, 'data:' ) ) {
			return $path;
		}

		return StudioPresets::url( $path );
	}

	/**
	 * شناسهٔ هنری اسلاید از روی نام فایل (studio.webp → studio) برای کلاس CSS.
	 */
	private static function art_from_image( string $path ): string {
		$base = basename( $path );
		$base = preg_replace( '/\\.[a-z0-9]+$/i', '', $base ) ?? $base;

		return sanitize_html_class( $base );
	}

	/**
	 * نگاشت مسیرهای سیستمی پنل به URL واقعی (با کوئری‌ست).
	 */
	public static function url( string $path ): string {
		return MegaMenuResolver::url( $path );
	}

	/**
	 * تاریخ جلالی برای کارت‌های مقاله («۲۲ آذر ۱۴۰۴»).
	 *
	 * الگوریتم Borkowski/jalaali (دقیق برای سال‌های −۶۱ تا ۳۱۷۷ جلالی).
	 */
	public static function jalali_date( string $gregorian ): string {
		$ts = strtotime( $gregorian );
		if ( ! $ts ) {
			return '';
		}

		list( $jy, $jm, $jd ) = self::to_jalaali(
			(int) date( 'Y', $ts ),
			(int) date( 'n', $ts ),
			(int) date( 'j', $ts )
		);

		return Normalizer::fa( $jd ) . ' ' . ( self::MONTHS[ $jm ] ?? '' ) . ' ' . Normalizer::fa( $jy );
	}

	/** تقسیم صحیح هم‌سو با JS (truncate به سمت صفر). */
	private static function idiv( int $a, int $b ): int {
		return intdiv( $a, $b );
	}

	/** modulo ریاضی (غیرمنفی برای مخرج مثبت). */
	private static function imod( int $a, int $b ): int {
		return $a - intdiv( $a, $b ) * $b;
	}

	/** میلادی → جلالی. */
	private static function to_jalaali( int $gy, int $gm, int $gd ): array {
		return self::d2j( self::g2d( $gy, $gm, $gd ) );
	}

	/** شمارهٔ روز جولیان از تاریخ میلادی. */
	private static function g2d( int $gy, int $gm, int $gd ): int {
		$d  = self::idiv( ( $gy + self::idiv( $gm - 8, 6 ) + 100100 ) * 1461, 4 );
		$d += self::idiv( 153 * self::imod( $gm + 9, 12 ) + 2, 5 ) + $gd - 34840408;
		$d -= self::idiv( self::idiv( $gy + 100100 + self::idiv( $gm - 8, 6 ), 100 ) * 3, 4 ) - 752;

		return $d;
	}

	/** جلالی از شمارهٔ روز جولیان. */
	private static function d2j( int $jdn ): array {
		$breaks = array( -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178 );

		// d2g:
		$j  = 4 * $jdn + 139361631;
		$j += self::idiv( self::idiv( 4 * $jdn + 183187720, 146097 ) * 3, 4 ) * 4 - 3908;
		$i   = self::idiv( self::imod( $j, 1461 ), 4 ) * 5 + 308;
		$gd  = self::idiv( self::imod( $i, 153 ), 5 ) + 1;
		$gm  = self::imod( self::idiv( $i, 153 ), 12 ) + 1;
		$gy  = self::idiv( $j, 1461 ) - 100100 + self::idiv( 8 - $gm, 6 );

		// jalCalCore:
		$jy    = min( $gy - 621, 3177 );
		$leap_j = -14;
		$jp     = $breaks[0];
		$jump   = 0;
		foreach ( array_slice( $breaks, 1 ) as $jm_break ) {
			$jump = $jm_break - $jp;
			if ( $jy < $jm_break ) {
				break;
			}
			$leap_j += self::idiv( $jump, 33 ) * 8 + self::idiv( self::imod( $jump, 33 ), 4 );
			$jp      = $jm_break;
		}
		$n      = $jy - $jp;
		$leap_j += self::idiv( $n, 33 ) * 8 + self::idiv( self::imod( $n, 33 ) + 3, 4 );
		if ( 4 === self::imod( $jump, 33 ) && 4 === $jump - $n ) {
			++$leap_j;
		}
		$gy_j   = $jy + 621;
		$leap_g = self::idiv( $gy_j, 4 ) - self::idiv( ( self::idiv( $gy_j, 100 ) + 1 ) * 3, 4 ) - 150;
		$march  = 20 + $leap_j - $leap_g;

		// leapFromCycle:
		$adjusted = $n;
		if ( $jump - $n < 6 ) {
			$adjusted = $n - $jump + self::idiv( $jump + 4, 33 ) * 33;
		}
		$leap = self::imod( self::imod( $adjusted + 1, 33 ) - 1, 4 );
		if ( -1 === $leap ) {
			$leap = 4;
		}

		// d2j:
		$k = $jdn - self::g2d( $gy_j, 3, $march );
		if ( $k >= 0 ) {
			if ( $k <= 185 ) {
				return array( $jy, 1 + self::idiv( $k, 31 ), self::imod( $k, 31 ) + 1 );
			}
			$k -= 186;
		} else {
			--$jy;
			$k += 179;
			if ( 1 === $leap ) {
				++$k;
			}
		}

		return array( $jy, 7 + self::idiv( $k, 30 ), self::imod( $k, 30 ) + 1 );
	}

	/* ==========================================================================
	   ۱+۲) هیرو و بنرهای کناری
	   ========================================================================== */

	/**
	 * اسلایدهای اصلی از `home.hero`.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function hero(): array {
		$slides = array();

		foreach ( (array) OptionsSchema::get( 'home.hero', array() ) as $row ) {
			$row   = (array) $row;
			$title = trim( (string) ( $row['title'] ?? '' ) );
			if ( '' === $title ) {
				continue;
			}
			$image = (string) ( $row['image'] ?? '' );

			$slides[] = array(
				'title'  => $title,
				'line'   => (string) ( $row['line'] ?? '' ),
				'button' => (string) ( $row['button'] ?? '' ),
				'url'    => self::url( (string) ( $row['url'] ?? '/' ) ),
				'icon'   => (string) ( $row['icon'] ?? '' ),
				'image'  => self::image_url( $image ),
				'alt'    => (string) ( $row['alt'] ?? $title ),
				'color'  => (string) ( $row['color'] ?? '' ),
				'art'    => self::art_from_image( $image ),
			);
		}

		return $slides;
	}

	/**
	 * بنرهای کناری از `home.banners` (کلیدهای a و b).
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function banners(): array {
		$raw = (array) OptionsSchema::get( 'home.banners', array() );
		$out = array();

		foreach ( array( 'a', 'b' ) as $key ) {
			$banner = (array) ( $raw[ $key ] ?? array() );
			$image  = (string) ( $banner['image'] ?? '' );
			$title  = trim( (string) ( $banner['title'] ?? '' ) );
			if ( '' === $image && '' === $title ) {
				continue;
			}

			$out[ $key ] = array(
				'image'        => self::image_url( $image ),
				'title'        => $title,
				'title_mobile' => trim( (string) ( $banner['title_mobile'] ?? '' ) ),
				'url'          => self::url( (string) ( $banner['url'] ?? '/' ) ),
				'color'        => (string) ( $banner['color'] ?? '' ),
			);
		}

		return $out;
	}

	/* ==========================================================================
	   ۳) گوی‌های دسته‌بندی سریع
	   ========================================================================== */

	/**
	 * آیتم‌های ردیف گوی‌ها: حالت auto (تیک «نمایش در صفحه اصلی») یا manual پنل.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function orbs(): array {
		$mode  = (string) OptionsSchema::get( 'home.category_row.mode', 'auto' );
		$items = array();

		if ( 'auto' === $mode ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'parent'     => 0,
				)
			);

			if ( is_array( $terms ) && ! is_wp_error( $terms ) ) {
				$flagged = array();
				foreach ( $terms as $term ) {
					if ( get_term_meta( $term->term_id, '_jaam_show_home', true ) ) {
						$flagged[] = $term;
					}
				}

				usort(
					$flagged,
					static function ( $a, $b ): int {
						$oa     = (int) get_term_meta( $a->term_id, '_jaam_home_order', true );
						$ob     = (int) get_term_meta( $b->term_id, '_jaam_home_order', true );
						$by_ord = $oa <=> $ob;

						return 0 !== $by_ord ? $by_ord : strnatcasecmp( (string) $a->name, (string) $b->name );
					}
				);

				foreach ( $flagged as $term ) {
					$style = (string) get_term_meta( $term->term_id, '_jaam_orb_style', true );
					$items[] = array(
						'title' => self::orb_label( $term ),
						'url'   => get_term_link( $term, 'product_cat' ),
						'image' => self::image_url( (string) get_term_meta( $term->term_id, '_jaam_cat_art', true ) ),
						'style' => $style ? $style : sanitize_html_class( (string) $term->slug ),
						'cord'  => (bool) get_term_meta( $term->term_id, '_jaam_orb_cord', true ),
						'icon'  => '',
					);
				}
			}
		}

		// حالت manual — یا پشتوانهٔ auto وقتی هیچ ترمی تیک نخورده (سایت تازه).
		if ( ! $items ) {
			foreach ( (array) OptionsSchema::get( 'home.category_row.items', array() ) as $row ) {
				$row   = (array) $row;
				$title = trim( (string) ( $row['title'] ?? '' ) );
				if ( '' === $title ) {
					continue;
				}
				$items[] = array(
					'title' => $title,
					'url'   => self::url( (string) ( $row['url'] ?? '/' ) ),
					'image' => self::image_url( (string) ( $row['image'] ?? '' ) ),
					'style' => (string) ( $row['style'] ?? '' ),
					'cord'  => ! empty( $row['cord'] ),
					'icon'  => '',
				);
			}
		}

		return $items;
	}

	/**
	 * برچسب گوی: عنوان کوتاه متاباکس یا نام ترم.
	 */
	private static function orb_label( $term ): string {
		$label = trim( (string) get_term_meta( $term->term_id, '_jaam_short_label', true ) );
		if ( '' !== $label ) {
			return $label;
		}

		return (string) $term->name;
	}

	/* ==========================================================================
	   ۴+۷) ریل‌های محصولات
	   ========================================================================== */

	/**
	 * دادهٔ کامل یک ریل (rail_1 یا rail_2) با کوئری زنده.
	 *
	 * @return array{key: string, title: string, icon: string, url: string, label: string, products: array<int, array<string, mixed>>}
	 */
	public static function rail( string $key ): array {
		$cfg     = (array) OptionsSchema::get( 'home.' . $key, array() );
		$source  = (string) ( $cfg['source'] ?? 'featured' );
		$count   = max( 1, min( 50, (int) ( $cfg['count'] ?? 12 ) ) );
		$ids     = array_values( array_filter( array_map( 'intval', (array) ( $cfg['ids'] ?? array() ) ) ) );
		$products = array();

		if ( 'manual' === $source ) {
			foreach ( $ids as $id ) {
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : false;
				if ( $product ) {
					$products[] = ProductAdapter::adapt( $product );
				}
				if ( count( $products ) >= $count ) {
					break;
				}
			}
			// بدون شناسهٔ دستی: جدیدترین محصولات تا پر شدن ریل.
			if ( ! $products ) {
				$products = CollectionQuery::query(
					array(
						'per_page' => $count,
						'sort'     => 'new',
					)
				)['products'];
			}
		} else {
			$args = array(
				'per_page' => $count,
				'facets'   => false,
			);

			switch ( $source ) {
				case 'featured':
					$args['featured'] = true;
					break;
				case 'sale':
					$args['sale'] = true;
					break;
				case 'new':
					$args['sort'] = 'new';
					break;
				case 'category':
					$cat = sanitize_title( (string) ( $cfg['category'] ?? '' ) );
					if ( '' !== $cat ) {
						$args['category'] = $cat;
					} else {
						// دستهٔ خالی → جدیدترین‌ها (به‌جای همهٔ کاتالوگ بی‌هدف).
						$args['sort'] = 'new';
					}
					break;
			}

			$products = CollectionQuery::query( $args )['products'];
		}

		return array(
			'key'      => $key,
			'title'    => trim( (string) ( $cfg['title'] ?? '' ) ),
			'icon'     => (string) ( $cfg['icon'] ?? '' ),
			'url'      => self::url( (string) ( $cfg['url'] ?? '/shop' ) ),
			'label'    => (string) ( $cfg['label'] ?? 'مشاهده همه' ),
			'products' => $products,
		);
	}

	/* ==========================================================================
	   ۵) یادداشت کاتالوگ، بنرهای تصمیم و مزایا
	   ========================================================================== */

	/**
	 * یادداشت زیر کاتالوگ (خاموش → خروجی خالی).
	 *
	 * @return array{on: bool, text: string}
	 */
	public static function note(): array {
		return array(
			'on'   => (bool) OptionsSchema::get( 'general.catalog_note_on', false ),
			'text' => (string) OptionsSchema::get( 'general.catalog_note', '' ),
		);
	}

	/**
	 * بنرهای دوگانهٔ تصمیم‌گیری.
	 *
	 * @return array{compare: array<string, mixed>, price: array<string, mixed>}
	 */
	public static function decision(): array {
		$raw = (array) OptionsSchema::get( 'home.decision', array() );

		$compare      = (array) ( $raw['compare'] ?? array() );
		$compare_out  = array(
			'title'   => (string) ( $compare['title'] ?? '' ),
			'line'    => (string) ( $compare['line'] ?? '' ),
			'button'  => (string) ( $compare['button'] ?? '' ),
			'url'     => self::url( (string) ( $compare['url'] ?? '/compare' ) ),
			'image_a' => self::image_url( (string) ( $compare['image_a'] ?? '' ) ),
			'image_b' => self::image_url( (string) ( $compare['image_b'] ?? '' ) ),
		);

		$price     = (array) ( $raw['price'] ?? array() );
		$price_out = array(
			'title'  => (string) ( $price['title'] ?? '' ),
			'line'   => (string) ( $price['line'] ?? '' ),
			'button' => (string) ( $price['button'] ?? '' ),
			'url'    => self::url( (string) ( $price['url'] ?? '/daily-price' ) ),
			'image'  => self::image_url( (string) ( $price['image'] ?? '' ) ),
		);

		return array(
			'compare' => $compare_out,
			'price'   => $price_out,
		);
	}

	/**
	 * نوار ۴ مزیت پایانی.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function benefits(): array {
		$out = array();

		foreach ( (array) OptionsSchema::get( 'home.benefits', array() ) as $row ) {
			$row   = (array) $row;
			$title = trim( (string) ( $row['title'] ?? '' ) );
			if ( '' === $title ) {
				continue;
			}
			$out[] = array(
				'icon'  => (string) ( $row['icon'] ?? '' ),
				'title' => $title,
				'text'  => (string) ( $row['text'] ?? '' ),
				'url'   => self::url( (string) ( $row['url'] ?? '/' ) ),
			);
		}

		return $out;
	}

	/* ==========================================================================
	   ۶) خرید بر اساس برند
	   ========================================================================== */

	/**
	 * آیتم‌های «خرید بر اساس برند»: زیردسته‌های دستهٔ مادر یا آیتم‌های دستی.
	 *
	 * @return array{title: string, url: string, items: array<int, array<string, string>>}
	 */
	public static function brands(): array {
		$mode  = (string) OptionsSchema::get( 'home.brands.mode', 'auto' );
		$title = trim( (string) OptionsSchema::get( 'home.brands.title', 'خرید بر اساس برند' ) );
		$url   = self::url( (string) OptionsSchema::get( 'home.brands.url', '/categories' ) );
		$items = array();

		if ( 'manual' === $mode ) {
			foreach ( (array) OptionsSchema::get( 'home.brands.items', array() ) as $row ) {
				$row  = (array) $row;
				$name = trim( (string) ( $row['title'] ?? $row['name'] ?? '' ) );
				if ( '' !== $name ) {
					$items[] = array(
						'name' => $name,
						'url'  => self::url( (string) ( $row['url'] ?? '/' ) ),
					);
				}
			}
		} else {
			$items = self::brand_children( (int) OptionsSchema::get( 'home.brands.parent', 0 ) );
		}

		return array(
			'title' => $title,
			'url'   => $url,
			'items' => $items,
		);
	}

	/**
	 * زیردسته‌های مستقیم دستهٔ والد (با fallback هوشمند وقتی والد خالی/نامعتبر است).
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function brand_children( int $parent_id ): array {
		$all = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);

		if ( ! is_array( $all ) || is_wp_error( $all ) || ! $all ) {
			return array();
		}

		$children_of = array();
		$parents     = array();
		foreach ( $all as $term ) {
			$parent = (int) $term->parent;
			if ( $parent ) {
				$children_of[ $parent ][] = $term;
			} else {
				$parents[ (int) $term->term_id ] = $term;
			}
		}

		// والد انتخابی پنل → فقط وقتی فرزند دارد؛ وگرنه fallback:
		// ترجیح «گوشی موبایل»، سپس اولین والدِ دارای فرزند (الفبایی طبیعی).
		if ( ! $parent_id || empty( $children_of[ $parent_id ] ) ) {
			$candidates = array();
			foreach ( $parents as $id => $term ) {
				if ( ! empty( $children_of[ $id ] ) ) {
					$candidates[ $id ] = $term;
				}
			}
			uasort(
				$candidates,
				static function ( $a, $b ): int {
					$pa = 'mobile-phone' === (string) $a->slug ? 0 : 1;
					$pb = 'mobile-phone' === (string) $b->slug ? 0 : 1;

					return ( $pa <=> $pb ) ?: strnatcasecmp( (string) $a->name, (string) $b->name );
				}
			);
			$parent_id = $candidates ? (int) array_key_first( $candidates ) : 0;
		}

		if ( ! $parent_id || empty( $children_of[ $parent_id ] ) ) {
			return array();
		}

		$kids = $children_of[ $parent_id ];
		usort(
			$kids,
			static fn( $a, $b ) => strnatcasecmp( (string) $a->name, (string) $b->name )
		);

		$items = array();
		foreach ( $kids as $term ) {
			$name = trim( (string) get_term_meta( $term->term_id, '_jaam_short_label', true ) );
			if ( '' === $name ) {
				$name = preg_replace( '/^گوشی /u', '', (string) $term->name ) ?? (string) $term->name;
			}
			$items[] = array(
				'name' => $name,
				'url'  => get_term_link( $term, 'product_cat' ),
			);
			if ( count( $items ) >= 6 ) {
				break;
			}
		}

		return $items;
	}

	/* ==========================================================================
	   ۸) تازه‌های مجله جم
	   ========================================================================== */

	/**
	 * ۳ نوشتهٔ آخر (یا تعداد پنل)؛ بدون مقاله → آرایهٔ خالی.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function magazine(): array {
		$count = max( 1, min( 12, (int) OptionsSchema::get( 'home.magazine.count', 3 ) ) );

		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => $count,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);

		$cat = (string) OptionsSchema::get( 'home.magazine.category', '' );
		if ( '' !== $cat ) {
			$args['cat'] = is_numeric( $cat ) ? (int) $cat : $cat;
		}

		$query = new \WP_Query( $args );
		$out   = array();

		foreach ( (array) $query->posts as $post ) {
			$id    = (int) $post->ID;
			$terms = wp_get_post_terms( $id, 'category', array( 'fields' => 'all' ) );
			$tag   = '';
			if ( is_array( $terms ) && ! is_wp_error( $terms ) && isset( $terms[0] ) ) {
				$tag = (string) $terms[0]->name;
			}

			$thumb_id = get_post_thumbnail_id( $id );
			$image    = $thumb_id ? (string) wp_get_attachment_image_url( (int) $thumb_id, 'medium_large' ) : '';

			$excerpt = trim( (string) ( $post->post_excerpt ?? '' ) );
			if ( '' === $excerpt ) {
				$excerpt = wp_strip_all_tags( (string) ( $post->post_content ?? '' ) );
			}
			$excerpt = wp_trim_words( $excerpt, 22, '…' );

			$out[] = array(
				'id'      => $id,
				'title'   => (string) $post->post_title,
				'url'     => get_permalink( $id ),
				'image'   => $image,
				'tag'     => $tag,
				'date'    => self::jalali_date( (string) ( $post->post_date ?? '' ) ),
				'excerpt' => Normalizer::fa( $excerpt ),
			);
		}

		return $out;
	}
}
