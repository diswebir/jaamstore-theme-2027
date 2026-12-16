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

final class HomepageResolver {

	/** سقف گوی‌های ردیف دسته در حالت خودکار (هم‌اندازه رفرنس: ۸ آیتم دستی). */
	private const MAX_ORBS = 8;

	/** سقف برندهای بخش «خرید بر اساس برند» (عین رفرنس: ۶ برند اول). */
	private const MAX_BRANDS = 6;

	/**
	 * ساخت داده صفحه اصلی از تنظیمات تب ۴ (ادغام‌شده با پیش‌فرض‌ها).
	 *
	 * @param array|null $homepage بخش homepage از OptionsStorage::get_section وقتی null.
	 * @return array{sections:array,slides:array,side_banners:array,categories:array,rails:array,decision:array,brands:array,magazine:array,benefits:array}
	 */
	public static function resolve( ?array $homepage = null ): array {
		$h = null !== $homepage ? $homepage : OptionsStorage::get_section( 'homepage' );

		$own_enabled = [
			'hero'         => true,
			'category_row' => ! empty( $h['category_row']['enabled'] ),
			'rail1'        => ! empty( $h['rail1']['enabled'] ),
			'decision'     => ! empty( $h['decision']['enabled'] ),
			'brands'       => ! empty( $h['brands']['enabled'] ),
			'rail2'        => ! empty( $h['rail2']['enabled'] ),
			'magazine'     => ! empty( $h['magazine']['enabled'] ),
			'benefits'     => true,
		];

		// ترتیب و فعال بودن از sections_order؛ فلگ enabled خود بخش هم باید برقرار باشد.
		$sections = [];
		$order_rows = isset( $h['sections_order'] ) && is_array( $h['sections_order'] ) ? $h['sections_order'] : [];
		foreach ( $order_rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key = isset( $row['key'] ) ? (string) $row['key'] : '';
			if ( '' === $key || ! array_key_exists( $key, $own_enabled ) ) {
				continue;
			}
			$sections[] = [
				'key'     => $key,
				'label'   => isset( $row['label'] ) ? (string) $row['label'] : '',
				'enabled' => ! empty( $row['enabled'] ) && $own_enabled[ $key ],
			];
		}

		return [
			'sections'     => $sections,
			'slides'       => self::resolve_slides( isset( $h['slides'] ) && is_array( $h['slides'] ) ? $h['slides'] : [] ),
			'side_banners' => self::resolve_side_banners( isset( $h['side_banners'] ) && is_array( $h['side_banners'] ) ? $h['side_banners'] : [] ),
			'categories'   => self::resolve_category_row( isset( $h['category_row'] ) && is_array( $h['category_row'] ) ? $h['category_row'] : [] ),
			'rails'        => [
				'rail1' => self::resolve_rail( isset( $h['rail1'] ) && is_array( $h['rail1'] ) ? $h['rail1'] : [] ),
				'rail2' => self::resolve_rail( isset( $h['rail2'] ) && is_array( $h['rail2'] ) ? $h['rail2'] : [] ),
			],
			'decision'     => self::resolve_decision( isset( $h['decision'] ) && is_array( $h['decision'] ) ? $h['decision'] : [] ),
			'brands'       => self::resolve_brands( isset( $h['brands'] ) && is_array( $h['brands'] ) ? $h['brands'] : [] ),
			'magazine'     => self::resolve_magazine( isset( $h['magazine'] ) && is_array( $h['magazine'] ) ? $h['magazine'] : [] ),
			'benefits'     => self::resolve_benefits( isset( $h['benefits'] ) && is_array( $h['benefits'] ) ? $h['benefits'] : [] ),
		];
	}

	/** اسلایدهای هیرو: تصویر استودیویی به URL و کلاس `slide-{art}` تبدیل می‌شود. */
	private static function resolve_slides( array $rows ): array {
		$slides = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$image = isset( $row['image'] ) ? (string) $row['image'] : '';
			$title = isset( $row['title'] ) ? (string) $row['title'] : '';
			if ( '' === $title && '' === $image ) {
				continue;
			}
			$icon = isset( $row['icon'] ) ? (string) $row['icon'] : '';
			$slides[] = [
				'title'       => $title,
				'subtitle'    => isset( $row['subtitle'] ) ? (string) $row['subtitle'] : '',
				'button_text' => isset( $row['button_text'] ) ? (string) $row['button_text'] : '',
				'url'         => self::url( isset( $row['url'] ) ? (string) $row['url'] : '' ),
				'icon'        => Icons::has( $icon ) ? $icon : '',
				'image_url'   => StudioPresets::resolve_image_value( $image ),
				'art'         => self::art_from_image( $image ),
				'background'  => isset( $row['background'] ) ? (string) $row['background'] : '',
				'alt'         => isset( $row['alt'] ) ? (string) $row['alt'] : '',
			];
		}
		return $slides;
	}

	/**
	 * بنرهای کناری هیرو. نگاشت ثابت با رفرنس: top ← ad-audio (هدفون)،
	 * bottom ← ad-watch (ساعت)؛ اسکیمای تب ۴ فقط دو جایگاه top/bottom دارد.
	 */
	private static function resolve_side_banners( array $side ): array {
		$out = [];
		foreach ( [ 'top' => 'ad-audio', 'bottom' => 'ad-watch' ] as $pos => $class ) {
			$row = isset( $side[ $pos ] ) && is_array( $side[ $pos ] ) ? $side[ $pos ] : [];
			$out[ $pos ] = [
				'title'        => isset( $row['title'] ) ? (string) $row['title'] : '',
				'mobile_label' => isset( $row['mobile_label'] ) ? (string) $row['mobile_label'] : '',
				'image_url'    => StudioPresets::resolve_image_value( isset( $row['image'] ) ? (string) $row['image'] : '' ),
				'url'          => self::url( isset( $row['url'] ) ? (string) $row['url'] : '' ),
				'background'   => isset( $row['background'] ) ? (string) $row['background'] : '',
				'class'        => $class,
			];
		}
		return $out;
	}

	/**
	 * ردیف گوی دسته‌ها.
	 * manual: آیتم‌های پنل عیناً. auto: دسته‌هایی که متای نمایش گوی دارند،
	 * مرتب با orb_order (تصویر/استایل/سیم از متاهای ترم).
	 */
	private static function resolve_category_row( array $cat ): array {
		if ( ! isset( $cat['mode'] ) || 'manual' === $cat['mode'] ) {
			$items = [];
			foreach ( ( isset( $cat['items'] ) && is_array( $cat['items'] ) ) ? $cat['items'] : [] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$label = isset( $row['label'] ) ? (string) $row['label'] : '';
				if ( '' === $label ) {
					continue;
				}
				$items[] = [
					'label'     => $label,
					'url'       => self::url( isset( $row['url'] ) ? (string) $row['url'] : '' ),
					'image_url' => StudioPresets::resolve_image_value( isset( $row['image'] ) ? (string) $row['image'] : '' ),
					'art'       => isset( $row['style'] ) ? (string) $row['style'] : self::art_from_image( isset( $row['image'] ) ? (string) $row['image'] : '' ),
					'cord'      => ! empty( $row['cord'] ),
				];
			}
			return $items;
		}

		$terms = [];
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

		$items = [];
		foreach ( array_slice( $terms, 0, self::MAX_ORBS ) as $term ) {
			$items[] = [
				'label'     => CategoryTermMeta::short_label( (int) $term->term_id, (string) $term->name ),
				'url'       => self::term_url( $term ),
				'image_url' => CategoryTermMeta::art_url( (int) $term->term_id ),
				'art'       => CategoryTermMeta::orb_style( (int) $term->term_id ),
				'cord'      => CategoryTermMeta::orb_cord( (int) $term->term_id ),
			];
		}
		return $items;
	}

	/** یک ریل + نگاشت منبع آن به پارامترهای CollectionQuery. */
	private static function resolve_rail( array $rail ): array {
		return [
			'enabled'     => ! empty( $rail['enabled'] ),
			'title'       => isset( $rail['title'] ) ? (string) $rail['title'] : '',
			'icon'        => isset( $rail['icon'] ) && Icons::has( (string) $rail['icon'] ) ? (string) $rail['icon'] : '',
			'url'         => self::url( isset( $rail['url'] ) ? (string) $rail['url'] : '' ),
			'count'       => max( 1, min( 50, isset( $rail['count'] ) ? (int) $rail['count'] : 12 ) ),
			'source'      => isset( $rail['source'] ) ? (string) $rail['source'] : 'featured',
			'category_id' => isset( $rail['category_id'] ) ? (int) $rail['category_id'] : 0,
			'manual_ids'  => isset( $rail['manual_ids'] ) && is_array( $rail['manual_ids'] ) ? array_map( 'intval', $rail['manual_ids'] ) : [],
			'query'       => self::rail_query( $rail ),
		];
	}

	/**
	 * نگاشت منبع ریل به پارامتر CollectionQuery (موتور فاز ۳ + توسعه فاز ۵):
	 * دستی ← include با ترتیب پنل؛ ویژه ← source=featured؛ تخفیف ← source=sale؛
	 * دسته ← category + مرتب‌سازی جدیدترین.
	 */
	public static function rail_query( array $rail ): array {
		$count = max( 1, min( 50, isset( $rail['count'] ) ? (int) $rail['count'] : 12 ) );
		$source = isset( $rail['source'] ) ? (string) $rail['source'] : 'featured';

		switch ( $source ) {
			case 'manual':
				$ids = [];
				foreach ( ( isset( $rail['manual_ids'] ) && is_array( $rail['manual_ids'] ) ) ? $rail['manual_ids'] : [] as $row ) {
					$id = is_array( $row ) && isset( $row['product_id'] ) ? (int) $row['product_id'] : ( is_numeric( $row ) ? (int) $row : 0 );
					if ( $id > 0 ) {
						$ids[] = $id;
					}
				}
				return [ 'include' => $ids, 'limit' => $count ];
			case 'sale':
				return [ 'source' => 'sale', 'limit' => $count ];
			case 'latest_category':
				$query = [ 'sort' => 'new', 'limit' => $count ];
				$cat_id = isset( $rail['category_id'] ) ? (int) $rail['category_id'] : 0;
				if ( $cat_id > 0 ) {
					$query['category'] = (string) $cat_id;
				}
				return $query;
			case 'featured':
			default:
				return [ 'source' => 'featured', 'limit' => $count ];
		}
	}

	/** بنرهای تصمیم (مقایسه + لیست قیمت روز). */
	private static function resolve_decision( array $decision ): array {
		$compare = isset( $decision['compare'] ) && is_array( $decision['compare'] ) ? $decision['compare'] : [];
		$price = isset( $decision['price'] ) && is_array( $decision['price'] ) ? $decision['price'] : [];
		return [
			'compare' => [
				'title'      => isset( $compare['title'] ) ? (string) $compare['title'] : '',
				'text'       => isset( $compare['text'] ) ? (string) $compare['text'] : '',
				'link_text'  => isset( $compare['link_text'] ) ? (string) $compare['link_text'] : '',
				'image1_url' => StudioPresets::resolve_image_value( isset( $compare['image1'] ) ? (string) $compare['image1'] : '' ),
				'image2_url' => StudioPresets::resolve_image_value( isset( $compare['image2'] ) ? (string) $compare['image2'] : '' ),
				'url'        => self::url( isset( $compare['url'] ) ? (string) $compare['url'] : '' ),
			],
			'price' => [
				'title'      => isset( $price['title'] ) ? (string) $price['title'] : '',
				'text'       => isset( $price['text'] ) ? (string) $price['text'] : '',
				'link_text'  => isset( $price['link_text'] ) ? (string) $price['link_text'] : '',
				'image_url'  => StudioPresets::resolve_image_value( isset( $price['image'] ) ? (string) $price['image'] : '' ),
				'url'        => self::url( isset( $price['url'] ) ? (string) $price['url'] : '' ),
			],
		];
	}

	/**
	 * بخش برندها.
	 * manual: آیتم‌های پنل. auto: زیردسته‌های دسته مادر (parent_category_id)؛
	 * اگر صفر باشد عین رفرنس زیردسته‌های «گوشی موبایل» (mobile-phone) — سقف ۶.
	 */
	private static function resolve_brands( array $brands ): array {
		$title = isset( $brands['title'] ) ? (string) $brands['title'] : '';
		$url = self::url( isset( $brands['url'] ) ? (string) $brands['url'] : '' );
		$items = [];

		if ( isset( $brands['mode'] ) && 'manual' === $brands['mode'] ) {
			foreach ( ( isset( $brands['items'] ) && is_array( $brands['items'] ) ) ? $brands['items'] : [] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$label = isset( $row['label'] ) ? (string) $row['label'] : '';
				if ( '' === $label ) {
					continue;
				}
				$items[] = [ 'label' => $label, 'url' => self::url( isset( $row['url'] ) ? (string) $row['url'] : '' ) ];
			}
			return [ 'title' => $title, 'url' => $url, 'items' => $items ];
		}

		$parent_id = isset( $brands['parent_category_id'] ) ? (int) $brands['parent_category_id'] : 0;
		if ( 0 === $parent_id ) {
			$parent_id = self::term_id_by_slug( 'mobile-phone' );
		}
		foreach ( self::child_terms( $parent_id ) as $term ) {
			$items[] = [
				'label' => CategoryTermMeta::short_label( (int) $term->term_id, (string) $term->name ),
				'url'   => self::term_url( $term ),
			];
			if ( count( $items ) >= self::MAX_BRANDS ) {
				break;
			}
		}
		return [ 'title' => $title, 'url' => $url, 'items' => $items ];
	}

	/** پارامتر بخش مجله (تعداد + دسته اختیاری). */
	private static function resolve_magazine( array $magazine ): array {
		return [
			'enabled'     => ! empty( $magazine['enabled'] ),
			'title'       => isset( $magazine['title'] ) ? (string) $magazine['title'] : '',
			'url'         => self::url( isset( $magazine['url'] ) ? (string) $magazine['url'] : '' ),
			'count'       => max( 1, min( 12, isset( $magazine['count'] ) ? (int) $magazine['count'] : 3 ) ),
			'category_id' => isset( $magazine['category_id'] ) ? (int) $magazine['category_id'] : 0,
		];
	}

	/** نوار مزایا. */
	private static function resolve_benefits( array $rows ): array {
		$out = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = isset( $row['title'] ) ? (string) $row['title'] : '';
			if ( '' === $title ) {
				continue;
			}
			$icon = isset( $row['icon'] ) ? (string) $row['icon'] : '';
			$out[] = [
				'icon'  => Icons::has( $icon ) ? $icon : '',
				'title' => $title,
				'text'  => isset( $row['text'] ) ? (string) $row['text'] : '',
				'url'   => self::url( isset( $row['url'] ) ? (string) $row['url'] : '' ),
			];
		}
		return $out;
	}

	/* ---------------- کمکی‌ها ---------------- */

	/** استخراج اسلاگ استودیویی از مقدار تصویر (`store:air` ← `air`) برای کلاس slide-*. */
	private static function art_from_image( string $value ): string {
		if ( preg_match( '#^store:([a-z0-9_-]+)$#i', trim( $value ), $m ) ) {
			return strtolower( $m[1] );
		}
		return '';
	}

	/** مسیر نسبی ذخیره‌شده در تنظیمات ← URL کامل خانه؛ URL خارجی دست‌نخورده می‌ماند. */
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
	private static function product_terms(): array {
		if ( ! function_exists( 'get_terms' ) ) {
			return [];
		}
		$terms = get_terms(
			[
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			]
		);
		if ( ! is_array( $terms ) ) {
			return [];
		}
		$out = [];
		foreach ( $terms as $term ) {
			if ( is_object( $term ) && isset( $term->taxonomy ) && 'product_cat' === $term->taxonomy ) {
				$out[] = $term;
			}
		}
		return $out;
	}

	/** زیردسته‌های مستقیم یک والد (parent=0 یعنی سطح اول). */
	private static function child_terms( int $parent_id ): array {
		$out = [];
		foreach ( self::product_terms() as $term ) {
			if ( (int) $term->parent === $parent_id ) {
				$out[] = $term;
			}
		}
		return $out;
	}

	private static function term_id_by_slug( string $slug ): int {
		foreach ( self::product_terms() as $term ) {
			if ( (string) $term->slug === $slug ) {
				return (int) $term->term_id;
			}
		}
		return 0;
	}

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
