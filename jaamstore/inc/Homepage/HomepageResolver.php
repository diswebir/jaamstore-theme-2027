<?php
/**
 * رزولور صفحه اصلی (فاز ۵ — پلن 01).
 *
 * تنظیمات تب ۴ («صفحه اصلی») را به ساختار آماده رندر برای ۸ بخش صفحه اصلی
 * تبدیل می‌کند: ترتیب/فعال بودن بخش‌ها، اسلایدها و بنرهای کناری، ردیف گوی
 * دسته‌ها، پارامتر کوئری هر ریل، بنرهای تصمیم، برندها، مجله و مزایا.
 * قالب‌ها (`front-page.php` و `template-parts/home/*`) فقط همین ساختار را
 * رندر می‌کنند؛ منطق اینجاست تا قابل تست باشد.
 *
 * @package JaamStore
 */

namespace JaamStore\Homepage;

use JaamStore\Admin\MetaBoxes\CategoryTermMeta;
use JaamStore\Admin\ThemeOptions\OptionsStorage;
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;

/**
 * Homepage resolver.
 */
final class HomepageResolver {

	/** سقف گوی‌های ردیف دسته در حالت خودکار (هم‌اندازه رفرنس: ۸ آیتم دستی). */
	private const MAX_ORBS = 8;

	/** سقف برندهای بخش «خرید بر اساس برند» (عین رفرنس: ۶ برند اول). */
	private const MAX_BRANDS = 6;

	/**
	 * ساخت داده صفحه اصلی از تنظیمات تب ۴ (ادغام‌شده با پیش‌فرض‌ها).
	 *
	 * @param array<mixed>|null $homepage بخش homepage از OptionsStorage::get_section وقتی null.
	 * @return array{sections:array<mixed>,slides:array<mixed>,side_banners:array<mixed>,categories:array<mixed>,rails:array<mixed>,decision:array<mixed>,brands:array<mixed>,magazine:array<mixed>,benefits:array<mixed>}
	 */
	/**
	 * Resolve.
	 *
	 * @param array<mixed>|null $homepage Homepage.
	 * @return array<mixed>
	 */
	public static function resolve( ?array $homepage = null ): array {
		$h = null !== $homepage ? $homepage : OptionsStorage::get_section( 'homepage' );

		$own_enabled = array(
			'hero'         => true,
			'category_row' => ! empty( $h['category_row']['enabled'] ),
			'rail1'        => ! empty( $h['rail1']['enabled'] ),
			'decision'     => ! empty( $h['decision']['enabled'] ),
			'brands'       => ! empty( $h['brands']['enabled'] ),
			'rail2'        => ! empty( $h['rail2']['enabled'] ),
			'magazine'     => ! empty( $h['magazine']['enabled'] ),
			'benefits'     => true,
		);

		// ترتیب و فعال بودن از sections_order؛ فلگ enabled خود بخش هم باید برقرار باشد.
		$sections   = array();
		$order_rows = isset( $h['sections_order'] ) && is_array( $h['sections_order'] ) ? $h['sections_order'] : array();
		foreach ( $order_rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key = self::str( $row['key'] ?? '' );
			if ( '' === $key || ! array_key_exists( $key, $own_enabled ) ) {
				continue;
			}
			$sections[] = array(
				'key'     => $key,
				'label'   => self::str( $row['label'] ?? '' ),
				'enabled' => ! empty( $row['enabled'] ) && $own_enabled[ $key ],
			);
		}

		return array(
			'sections'     => $sections,
			'slides'       => self::resolve_slides( isset( $h['slides'] ) && is_array( $h['slides'] ) ? $h['slides'] : array() ),
			'side_banners' => self::resolve_side_banners( isset( $h['side_banners'] ) && is_array( $h['side_banners'] ) ? $h['side_banners'] : array() ),
			'categories'   => self::resolve_category_row( isset( $h['category_row'] ) && is_array( $h['category_row'] ) ? $h['category_row'] : array() ),
			'rails'        => array(
				'rail1' => self::resolve_rail( isset( $h['rail1'] ) && is_array( $h['rail1'] ) ? $h['rail1'] : array() ),
				'rail2' => self::resolve_rail( isset( $h['rail2'] ) && is_array( $h['rail2'] ) ? $h['rail2'] : array() ),
			),
			'decision'     => self::resolve_decision( isset( $h['decision'] ) && is_array( $h['decision'] ) ? $h['decision'] : array() ),
			'brands'       => self::resolve_brands( isset( $h['brands'] ) && is_array( $h['brands'] ) ? $h['brands'] : array() ),
			'magazine'     => self::resolve_magazine( isset( $h['magazine'] ) && is_array( $h['magazine'] ) ? $h['magazine'] : array() ),
			'benefits'     => self::resolve_benefits( isset( $h['benefits'] ) && is_array( $h['benefits'] ) ? $h['benefits'] : array() ),
		);
	}

	/** اسلایدهای هیرو: تصویر استودیویی به URL و کلاس `slide-{art}` تبدیل می‌شود. */
	/**
	 * Resolve slides.
	 *
	 * @param array<mixed> $rows Rows.
	 * @return array<mixed>
	 */
	private static function resolve_slides( array $rows ): array {
		$slides = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$image = self::str( $row['image'] ?? '' );
			$title = self::str( $row['title'] ?? '' );
			if ( '' === $title && '' === $image ) {
				continue;
			}
			$icon     = self::str( $row['icon'] ?? '' );
			$slides[] = array(
				'title'       => $title,
				'subtitle'    => self::str( $row['subtitle'] ?? '' ),
				'button_text' => self::str( $row['button_text'] ?? '' ),
				'url'         => self::url( self::str( $row['url'] ?? '' ) ),
				'icon'        => Icons::has( $icon ) ? $icon : '',
				'image_url'   => StudioPresets::resolve_image_value( $image ),
				'art'         => self::art_from_image( $image ),
				'background'  => self::str( $row['background'] ?? '' ),
				'alt'         => self::str( $row['alt'] ?? '' ),
			);
		}
		return $slides;
	}

	/**
	 * بنرهای کناری هیرو. نگاشت ثابت با رفرنس: top ← ad-audio (هدفون)،
	 * bottom ← ad-watch (ساعت)؛ اسکیمای تب ۴ فقط دو جایگاه top/bottom دارد.
	 */
	/**
	 * Resolve side banners.
	 *
	 * @param array<mixed> $side Side.
	 * @return array<mixed>
	 */
	private static function resolve_side_banners( array $side ): array {
		$out = array();
		foreach ( array(
			'top'    => 'ad-audio',
			'bottom' => 'ad-watch',
		) as $pos => $class ) {
			$row         = isset( $side[ $pos ] ) && is_array( $side[ $pos ] ) ? $side[ $pos ] : array();
			$out[ $pos ] = array(
				'title'        => self::str( $row['title'] ?? '' ),
				'mobile_label' => self::str( $row['mobile_label'] ?? '' ),
				'image_url'    => StudioPresets::resolve_image_value( self::str( $row['image'] ?? '' ) ),
				'url'          => self::url( self::str( $row['url'] ?? '' ) ),
				'background'   => self::str( $row['background'] ?? '' ),
				'class'        => $class,
			);
		}
		return $out;
	}

	/**
	 * ردیف گوی دسته‌ها.
	 * manual: آیتم‌های پنل عیناً. auto: دسته‌هایی که متای نمایش گوی دارند،
	 * مرتب با orb_order (تصویر/استایل/سیم از متاهای ترم).
	 */
	/**
	 * Resolve category row.
	 *
	 * @param array<mixed> $cat Cat.
	 * @return array<mixed>
	 */
	private static function resolve_category_row( array $cat ): array {
		if ( ! isset( $cat['mode'] ) || 'manual' === $cat['mode'] ) {
			$items = array();
			foreach ( ( isset( $cat['items'] ) && is_array( $cat['items'] ) ) ? $cat['items'] : array() as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$label = self::str( $row['label'] ?? '' );
				if ( '' === $label ) {
					continue;
				}
				$items[] = array(
					'label'     => $label,
					'url'       => self::url( self::str( $row['url'] ?? '' ) ),
					'image_url' => StudioPresets::resolve_image_value( self::str( $row['image'] ?? '' ) ),
					'art'       => isset( $row['style'] ) ? self::str( $row['style'] ) : self::art_from_image( self::str( $row['image'] ?? '' ) ),
					'cord'      => ! empty( $row['cord'] ),
				);
			}
			return $items;
		}

		$terms = array();
		foreach ( self::product_terms() as $term ) {
			if ( CategoryTermMeta::show_home_orb( (int) $term->term_id ) ) {
				$terms[] = $term;
			}
		}
		usort(
			$terms,
			static function ( $a, $b ): int {
				$oa = CategoryTermMeta::orb_order( (int) $a->term_id );
				$ob = CategoryTermMeta::orb_order( (int) $b->term_id );
				if ( $oa !== $ob ) {
					return $oa <=> $ob;
				}
				return strcmp( (string) $a->name, (string) $b->name );
			}
		);

		$items = array();
		foreach ( array_slice( $terms, 0, self::MAX_ORBS ) as $term ) {
			$items[] = array(
				'label'     => CategoryTermMeta::short_label( (int) $term->term_id, (string) $term->name ),
				'url'       => self::term_url( $term ),
				'image_url' => CategoryTermMeta::art_url( (int) $term->term_id ),
				'art'       => CategoryTermMeta::orb_style( (int) $term->term_id ),
				'cord'      => CategoryTermMeta::orb_cord( (int) $term->term_id ),
			);
		}
		return $items;
	}

	/** یک ریل + نگاشت منبع آن به پارامترهای CollectionQuery. */
	/**
	 * Resolve rail.
	 *
	 * @param array<mixed> $rail Rail.
	 * @return array<mixed>
	 */
	private static function resolve_rail( array $rail ): array {
		return array(
			'enabled'     => ! empty( $rail['enabled'] ),
			'title'       => self::str( $rail['title'] ?? '' ),
			'icon'        => isset( $rail['icon'] ) && Icons::has( self::str( $rail['icon'] ) ) ? self::str( $rail['icon'] ) : '',
			'url'         => self::url( self::str( $rail['url'] ?? '' ) ),
			'count'       => max( 1, min( 50, isset( $rail['count'] ) ? (int) $rail['count'] : 12 ) ),
			'source'      => isset( $rail['source'] ) ? self::str( $rail['source'] ) : 'featured',
			'category_id' => isset( $rail['category_id'] ) ? (int) $rail['category_id'] : 0,
			'manual_ids'  => isset( $rail['manual_ids'] ) && is_array( $rail['manual_ids'] ) ? array_map( 'intval', $rail['manual_ids'] ) : array(),
			'query'       => self::rail_query( $rail ),
		);
	}

	/**
	 * نگاشت منبع ریل به پارامتر CollectionQuery (موتور فاز ۳ + توسعه فاز ۵):
	 * دستی ← include با ترتیب پنل؛ ویژه ← source=featured؛ تخفیف ← source=sale؛
	 * دسته ← category + مرتب‌سازی جدیدترین.
	 */
	/**
	 * Rail query.
	 *
	 * @param array<mixed> $rail Rail.
	 * @return array<mixed>
	 */
	public static function rail_query( array $rail ): array {
		$count  = max( 1, min( 50, isset( $rail['count'] ) ? (int) $rail['count'] : 12 ) );
		$source = isset( $rail['source'] ) ? self::str( $rail['source'] ) : 'featured';

		switch ( $source ) {
			case 'manual':
				$ids = array();
				foreach ( ( isset( $rail['manual_ids'] ) && is_array( $rail['manual_ids'] ) ) ? $rail['manual_ids'] : array() as $row ) {
					$id = is_array( $row ) && isset( $row['product_id'] ) ? (int) $row['product_id'] : ( is_numeric( $row ) ? (int) $row : 0 );
					if ( $id > 0 ) {
						$ids[] = $id;
					}
				}
				return array(
					'include' => $ids,
					'limit'   => $count,
				);
			case 'sale':
				return array(
					'source' => 'sale',
					'limit'  => $count,
				);
			case 'latest_category':
				$query  = array(
					'sort'  => 'new',
					'limit' => $count,
				);
				$cat_id = isset( $rail['category_id'] ) ? (int) $rail['category_id'] : 0;
				if ( $cat_id > 0 ) {
					$query['category'] = (string) $cat_id;
				}
				return $query;
			case 'featured':
			default:
				return array(
					'source' => 'featured',
					'limit'  => $count,
				);
		}
	}

	/** بنرهای تصمیم (مقایسه + لیست قیمت روز). */
	/**
	 * Resolve decision.
	 *
	 * @param array<mixed> $decision Decision.
	 * @return array<mixed>
	 */
	private static function resolve_decision( array $decision ): array {
		$compare = isset( $decision['compare'] ) && is_array( $decision['compare'] ) ? $decision['compare'] : array();
		$price   = isset( $decision['price'] ) && is_array( $decision['price'] ) ? $decision['price'] : array();
		return array(
			'compare' => array(
				'title'      => self::str( $compare['title'] ?? '' ),
				'text'       => self::str( $compare['text'] ?? '' ),
				'link_text'  => self::str( $compare['link_text'] ?? '' ),
				'image1_url' => StudioPresets::resolve_image_value( self::str( $compare['image1'] ?? '' ) ),
				'image2_url' => StudioPresets::resolve_image_value( self::str( $compare['image2'] ?? '' ) ),
				'url'        => self::url( self::str( $compare['url'] ?? '' ) ),
			),
			'price'   => array(
				'title'     => self::str( $price['title'] ?? '' ),
				'text'      => self::str( $price['text'] ?? '' ),
				'link_text' => self::str( $price['link_text'] ?? '' ),
				'image_url' => StudioPresets::resolve_image_value( self::str( $price['image'] ?? '' ) ),
				'url'       => self::url( self::str( $price['url'] ?? '' ) ),
			),
		);
	}

	/**
	 * بخش برندها.
	 * manual: آیتم‌های پنل. auto: زیردسته‌های دسته مادر (parent_category_id)؛
	 * اگر صفر باشد عین رفرنس زیردسته‌های «گوشی موبایل» (mobile-phone) — سقف ۶.
	 */
	/**
	 * Resolve brands.
	 *
	 * @param array<mixed> $brands Brands.
	 * @return array<mixed>
	 */
	private static function resolve_brands( array $brands ): array {
		$title = self::str( $brands['title'] ?? '' );
		$url   = self::url( self::str( $brands['url'] ?? '' ) );
		$items = array();

		if ( isset( $brands['mode'] ) && 'manual' === $brands['mode'] ) {
			foreach ( ( isset( $brands['items'] ) && is_array( $brands['items'] ) ) ? $brands['items'] : array() as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$label = self::str( $row['label'] ?? '' );
				if ( '' === $label ) {
					continue;
				}
				$items[] = array(
					'label' => $label,
					'url'   => self::url( self::str( $row['url'] ?? '' ) ),
				);
			}
			return array(
				'title' => $title,
				'url'   => $url,
				'items' => $items,
			);
		}

		$parent_id = isset( $brands['parent_category_id'] ) ? (int) $brands['parent_category_id'] : 0;
		if ( 0 === $parent_id ) {
			$parent_id = self::term_id_by_slug( 'mobile-phone' );
		}
		foreach ( self::child_terms( $parent_id ) as $term ) {
			$items[] = array(
				'label' => CategoryTermMeta::short_label( (int) $term->term_id, (string) $term->name ),
				'url'   => self::term_url( $term ),
			);
			if ( count( $items ) >= self::MAX_BRANDS ) {
				break;
			}
		}
		return array(
			'title' => $title,
			'url'   => $url,
			'items' => $items,
		);
	}

	/** پارامتر بخش مجله (تعداد + دسته اختیاری). */
	/**
	 * Resolve magazine.
	 *
	 * @param array<mixed> $magazine Magazine.
	 * @return array<mixed>
	 */
	private static function resolve_magazine( array $magazine ): array {
		return array(
			'enabled'     => ! empty( $magazine['enabled'] ),
			'title'       => self::str( $magazine['title'] ?? '' ),
			'url'         => self::url( self::str( $magazine['url'] ?? '' ) ),
			'count'       => max( 1, min( 12, isset( $magazine['count'] ) ? (int) $magazine['count'] : 3 ) ),
			'category_id' => isset( $magazine['category_id'] ) ? (int) $magazine['category_id'] : 0,
		);
	}

	/** نوار مزایا. */
	/**
	 * Resolve benefits.
	 *
	 * @param array<mixed> $rows Rows.
	 * @return array<mixed>
	 */
	private static function resolve_benefits( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = self::str( $row['title'] ?? '' );
			if ( '' === $title ) {
				continue;
			}
			$icon  = self::str( $row['icon'] ?? '' );
			$out[] = array(
				'icon'  => Icons::has( $icon ) ? $icon : '',
				'title' => $title,
				'text'  => self::str( $row['text'] ?? '' ),
				'url'   => self::url( self::str( $row['url'] ?? '' ) ),
			);
		}
		return $out;
	}

	/* ---------------- کمکی‌ها ---------------- */

	/** استخراج اسلاگ استودیویی از مقدار تصویر (`store:air` ← `air`) برای کلاس slide-*. */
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
	 * Art from image.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function art_from_image( string $value ): string {
		if ( preg_match( '#^store:([a-z0-9_-]+)$#i', trim( $value ), $m ) ) {
			return strtolower( $m[1] );
		}
		return '';
	}

	/** مسیر نسبی ذخیره‌شده در تنظیمات ← URL کامل خانه؛ URL خارجی دست‌نخورده می‌ماند. */
	/**
	 * Url.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function url( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return function_exists( 'home_url' ) ? home_url( '/' ) : '/';
		}
		if ( 0 === strpos( $value, '/' ) && '//' !== substr( $value, 0, 2 ) ) {
			return function_exists( 'home_url' ) ? home_url( $value ) : $value;
		}
		return $value;
	}

	/** همه دسته‌های محصول (فیک تست آرگومان‌ها را نادیده می‌گیرد؛ فیلتر در PHP هم انجام می‌شود). */
	/**
	 * Product terms.
	 *
	 * @return array<mixed>
	 */
	private static function product_terms(): array {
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
			if ( is_object( $term ) && 'product_cat' === $term->taxonomy ) {
				$out[] = $term;
			}
		}
		return $out;
	}

	/** زیردسته‌های مستقیم یک والد (parent=0 یعنی سطح اول). */
	/**
	 * Child terms.
	 *
	 * @param int $parent_id Parent id.
	 * @return array<mixed>
	 */
	private static function child_terms( int $parent_id ): array {
		$out = array();
		foreach ( self::product_terms() as $term ) {
			if ( (int) $term->parent === $parent_id ) {
				$out[] = $term;
			}
		}
		return $out;
	}

	/**
	 * Term id by slug.
	 *
	 * @param string $slug Slug.
	 * @return int
	 */
	private static function term_id_by_slug( string $slug ): int {
		foreach ( self::product_terms() as $term ) {
			if ( (string) $term->slug === $slug ) {
				return (int) $term->term_id;
			}
		}
		return 0;
	}

	/**
	 * Term url.
	 *
	 * @param mixed $term Term.
	 * @return string
	 */
	private static function term_url( $term ): string {
		if ( function_exists( 'get_term_link' ) ) {
			$link = get_term_link( $term );
			if ( is_string( $link ) && '' !== $link ) {
				return $link;
			}
		}
		return function_exists( 'home_url' ) ? home_url( '/shop' ) : '/shop';
	}
}
