<?php
/**
 * jaamstore — منبع واحد دادهٔ ناوبری (مگامنو، دراور موبایل، فوتر)
 *
 * همهٔ پوسته‌های ناوبری از این کلاس تغذیه می‌شوند تا هر تغییر در پنل کلاسیک
 * (تب ۳) یا دسته‌بندی‌های ووکامرس، هم‌زمان در دسکتاپ، موبایل و فوتر اعمال شود.
 *
 * @package JaamStore
 */

namespace JaamStore\Navigation;

use JaamStore\Admin\ThemeOptions\OptionsSchema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MegaMenuResolver {

	/**
	 * نگاشت مسیرهای رفرنس ← عنوان برگهٔ ساخته‌شده توسط «ساخت برگه‌ها».
	 *
	 * @var array<string, string>
	 */
	private const PAGE_MAP = array(
		'/compare'     => 'مقایسه محصولات',
		'/daily-price' => 'لیست قیمت موبایل',
		'/categories'  => 'همه دسته‌بندی‌ها',
		'/faq'         => 'سوالات متداول',
		'/terms'       => 'قوانین و مقررات',
		'/licenses'    => 'مجوزهای فروشگاه',
		'/contact'     => 'ارتباط با ما',
		'/tracing'     => 'پیگیری سفارش',
		'/my_account'  => 'حساب کاربری',
		'/cart'        => 'سبد خرید جم استور',
		'/checkout'    => 'ثبت سفارش جم استور',
		'/wishlist'    => 'علاقه‌مندی‌ها',
	);

	/**
	 * کش درون‌خواست مسیرها.
	 *
	 * @var array<string, string>
	 */
	private static array $url_cache = array();

	/**
	 * @var array<int, array<string, mixed>>|null
	 */
	private static ?array $groups = null;

	/**
	 * بازنشانی کش (برای تست‌ها).
	 */
	public static function reset(): void {
		self::$url_cache = array();
		self::$groups    = null;
	}

	/* ==========================================================================
	   نگاشت مسیر رفرنس ← URL واقعی وردپرس
	   ========================================================================== */

	/**
	 * تبدیل مسیر رفرنس (مثل `/product-category/mobile-phone?max=50`) به
	 * permalink واقعی وردپرس/ووکامرس. مسیرهای ناشناخته دست‌نخورده برمی‌گردند.
	 */
	public static function url( string $ref ): string {
		$ref = trim( $ref );

		if ( '' === $ref ) {
			return home_url( '/' );
		}

		if ( isset( self::$url_cache[ $ref ] ) ) {
			return self::$url_cache[ $ref ];
		}

		$parts  = explode( '?', $ref, 2 );
		$path   = '/' === $parts[0] ? '/' : rtrim( $parts[0], '/' );
		$query  = $parts[1] ?? '';
		$result = null;

		if ( '/shop' === $path ) {
			$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
			$result  = $shop_id > 0 ? get_permalink( $shop_id ) : null;
		} elseif ( str_starts_with( $path, '/product-category/' ) ) {
			$slug = rawurldecode( substr( $path, strlen( '/product-category/' ) ) );
			$link = function_exists( 'get_term_link' ) ? get_term_link( $slug, 'product_cat' ) : false;
			if ( is_string( $link ) && '' !== $link ) {
				$result = $link;
			}
		} elseif ( '/blog' === $path ) {
			$posts_page = (int) get_option( 'page_for_posts', 0 );
			$result     = $posts_page > 0 ? get_permalink( $posts_page ) : null;
		} elseif ( str_starts_with( $path, '/blog/' ) ) {
			$slug = rawurldecode( substr( $path, strlen( '/blog/' ) ) );
			$post = get_page_by_path( $slug, ARRAY_A, 'post' );
			if ( $post && ! empty( $post['ID'] ) ) {
				$result = get_permalink( (int) $post['ID'] );
			}
		} elseif ( str_starts_with( $path, '/shop/' ) ) {
			$slug = rawurldecode( substr( $path, strlen( '/shop/' ) ) );
			$post = get_page_by_path( $slug, ARRAY_A, 'product' );
			if ( $post && ! empty( $post['ID'] ) ) {
				$result = get_permalink( (int) $post['ID'] );
			}
		} elseif ( isset( self::PAGE_MAP[ $path ] ) ) {
			$page = get_page_by_path( sanitize_title( self::PAGE_MAP[ $path ] ), ARRAY_A, 'page' );
			if ( $page && ! empty( $page['ID'] ) ) {
				$result = get_permalink( (int) $page['ID'] );
			}
		}

		if ( ! is_string( $result ) || '' === $result ) {
			$page = get_page_by_path( ltrim( $path, '/' ), ARRAY_A, 'page' );
			if ( $page && ! empty( $page['ID'] ) ) {
				$result = get_permalink( (int) $page['ID'] );
			}
		}

		if ( ! is_string( $result ) || '' === $result ) {
			$result = home_url( $ref );
		} elseif ( '' !== $query ) {
			$result .= ( str_contains( $result, '?' ) ? '&' : '?' ) . $query;
		}

		return self::$url_cache[ $ref ] = $result;
	}

	/* ==========================================================================
	   گروه‌های مگامنو (دسکتاپ + دراور موبایل)
	   ========================================================================== */

	/**
	 * فهرست نرمال‌شدهٔ گروه‌های مگامنو از تب ۳ پنل کلاسیک.
	 *
	 * @return array<int, array<string, mixed>>
	 *   هر گروه: id, title, icon, url, all, columns[title, links[title,url,badge]], promo|null
	 */
	public static function groups(): array {
		if ( null !== self::$groups ) {
			return self::$groups;
		}

		$raw = OptionsSchema::get( 'header.megamenu', array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$out = array();

		foreach ( $raw as $group ) {
			if ( ! is_array( $group ) || '' === (string) ( $group['id'] ?? '' ) ) {
				continue;
			}

			$id    = sanitize_html_class( (string) $group['id'] );
			$mode  = (string) ( $group['mode'] ?? 'manual' );
			$links = self::manual_columns( $group );

			// حالت اتصال خودکار به دستهٔ مادر: زیردسته‌های زندهٔ ووکامرس.
			if ( 'auto' === $mode && '' !== trim( (string) ( $group['auto_parent'] ?? '' ) ) ) {
				$auto = self::auto_columns( trim( (string) $group['auto_parent'] ) );
				if ( $auto ) {
					$links = $auto;
				}
			}

			// ستون مقالات مجله: آخرین مقالات در دسته‌های موضوعی (داینامیک).
			if ( 'journal' === $id ) {
				$journal = self::journal_columns();
				if ( $journal ) {
					$links = $journal;
				}
			}

			$promo = null;
			if ( ! empty( $group['promo'] ) && is_array( $group['promo'] ) ) {
				$promo = array(
					'label' => (string) ( $group['promo']['label'] ?? '' ),
					'title' => (string) ( $group['promo']['title'] ?? '' ),
					'image' => self::promo_image( (string) ( $group['promo']['image'] ?? '' ) ),
					'style' => sanitize_html_class( (string) ( $group['promo']['style'] ?? ( 'promo-' . $id ) ) ),
					'url'   => self::url( (string) ( $group['promo']['url'] ?? '' ) ),
				);
			}

			$out[] = array(
				'id'      => $id,
				'title'   => (string) ( $group['title'] ?? '' ),
				'icon'    => (string) ( $group['icon'] ?? 'LayoutGrid' ),
				'url'     => self::url( (string) ( $group['url'] ?? '' ) ),
				'all'     => (string) ( $group['all'] ?? '' ),
				'columns' => $links,
				'promo'   => $promo,
			);
		}

		return self::$groups = $out;
	}

	/**
	 * ستون‌های دستی پنل (با برچسب «بدون محصول» داینامیک).
	 *
	 * @param array<string, mixed> $group گروه خام.
	 * @return array<int, array{title: string, links: array<int, array{title: string, url: string, badge: bool}>}>
	 */
	private static function manual_columns( array $group ): array {
		$columns = array();

		foreach ( (array) ( $group['columns'] ?? array() ) as $column ) {
			if ( ! is_array( $column ) ) {
				continue;
			}

			$links = array();
			foreach ( (array) ( $column['links'] ?? array() ) as $link ) {
				if ( ! is_array( $link ) || '' === (string) ( $link['title'] ?? '' ) ) {
					continue;
				}

				$ref    = (string) ( $link['url'] ?? '' );
				$links[] = array(
					'title' => (string) $link['title'],
					'url'   => self::url( $ref ),
					'badge' => self::needs_empty_badge( $ref ),
				);
			}

			if ( $links ) {
				$columns[] = array(
					'title' => (string) ( $column['title'] ?? '' ),
					'links' => $links,
				);
			}
		}

		return $columns;
	}

	/**
	 * حالت خودکار: زیرمستقیم‌های یک دستهٔ مادر ووکامرس (داینامیک).
	 *
	 * @return array<int, array{title: string, links: array<int, array{title: string, url: string, badge: bool}>}>|null
	 */
	private static function auto_columns( string $parent_slug ): ?array {
		$parent = get_term_by( 'slug', $parent_slug, 'product_cat' );
		if ( ! $parent || is_wp_error( $parent ) ) {
			return null;
		}

		$children = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => (int) $parent->term_id,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);

		if ( is_wp_error( $children ) || ! is_array( $children ) || ! $children ) {
			return null;
		}

		$links = array();
		foreach ( $children as $child ) {
			$links[] = array(
				'title' => (string) $child->name,
				'url'   => self::url( '/product-category/' . $child->slug ),
				'badge' => self::badge_enabled() && 0 === (int) $child->count,
			);
		}

		if ( ! $links ) {
			return null;
		}

		// ستون‌بندی هر ۸ مورد؛ عنوان فقط روی ستون اول.
		$columns = array();
		foreach ( array_chunk( $links, 8 ) as $i => $chunk ) {
			$columns[] = array(
				'title' => 0 === $i ? (string) $parent->name : '',
				'links' => $chunk,
			);
		}

		return $columns;
	}

	/**
	 * ستون‌های داینامیک گروه «مجله جم»: موضوعات + آخرین مقالات.
	 *
	 * @return array<int, array{title: string, links: array<int, array{title: string, url: string, badge: bool}>}>|null
	 */
	private static function journal_columns(): ?array {
		$posts = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'numberposts' => 8,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);

		if ( ! $posts ) {
			return null;
		}

		$columns = array();

		// ۱) دسته‌های موضوعی (مانند «نقد و بررسی»، «مقایسه»).
		$topics = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false ) );
		if ( is_array( $topics ) && ! is_wp_error( $topics ) ) {
			$links = array();
			foreach ( $topics as $topic ) {
				if ( 'uncategorized' === (string) $topic->slug ) {
					continue;
				}
				$links[] = array(
					'title' => (string) $topic->name,
					'url'   => home_url( '/blog?topic=' . rawurlencode( (string) $topic->name ) ),
					'badge' => false,
				);
				if ( count( $links ) >= 5 ) {
					break;
				}
			}
			if ( $links ) {
				$columns[] = array(
					'title' => 'موضوعات',
					'links' => $links,
				);
			}
		}

		// ۲) آخرین مقالات ۲ دستهٔ پرترافیک (یا یک ستون عمومی).
		$by_cat = array();
		foreach ( $posts as $post ) {
			$cats = isset( $post->post_category ) && is_array( $post->post_category )
				? $post->post_category
				: array();
			foreach ( $cats as $cat_id ) {
				$by_cat[ (int) $cat_id ][] = $post;
			}
		}

		if ( $by_cat ) {
			uasort(
				$by_cat,
				static fn( $a, $b ) => count( $b ) <=> count( $a )
			);

			$shown = 0;
			foreach ( $by_cat as $cat_id => $cat_posts ) {
				$term = get_term( $cat_id, 'category' );
				if ( ! $term || is_wp_error( $term ) || 'uncategorized' === (string) $term->slug ) {
					continue;
				}

				$links = array();
				foreach ( array_slice( $cat_posts, 0, 4 ) as $post ) {
					$links[] = array(
						'title' => self::trim_title( (string) ( $post->post_title ?? '' ) ),
						'url'   => get_permalink( (int) $post->ID ),
						'badge' => false,
					);
				}

				if ( $links ) {
					$columns[] = array(
						'title' => (string) $term->name,
						'links' => $links,
					);
					++$shown;
				}

				if ( $shown >= 2 ) {
					break;
				}
			}
		}

		if ( ! $columns ) {
			$links = array();
			foreach ( $posts as $post ) {
				$links[] = array(
					'title' => self::trim_title( (string) ( $post->post_title ?? '' ) ),
					'url'   => get_permalink( (int) $post->ID ),
					'badge' => false,
				);
			}
			$columns[] = array(
				'title' => 'آخرین مقالات',
				'links' => $links,
			);
		}

		return $columns;
	}

	/**
	 * کوتاه‌سازی عنوان مقاله برای ستون مگامنو.
	 */
	private static function trim_title( string $title ): string {
		$title = preg_replace( '/\s*[|،:]\s*.*$/u', '', $title ) ?? $title;
		$title = trim( $title );

		return mb_strlen( $title ) > 42 ? mb_substr( $title, 0, 41 ) . '…' : $title;
	}

	/**
	 * آیا لینک اشاره‌شده به دستهٔ خالی ووکامرس دارد؟ (برچسب «بدون محصول»)
	 */
	private static function needs_empty_badge( string $ref ): bool {
		if ( ! self::badge_enabled() ) {
			return false;
		}

		$path = explode( '?', $ref, 2 )[0];

		if ( ! str_starts_with( $path, '/product-category/' ) ) {
			return false;
		}

		$slug = rawurldecode( rtrim( substr( $path, strlen( '/product-category/' ) ), '/' ) );
		$term = get_term_by( 'slug', $slug, 'product_cat' );

		return $term && ! is_wp_error( $term ) && 0 === (int) $term->count;
	}

	/**
	 * سوییچ «نمایش برچسب بدون محصول» (تب ۳ پنل).
	 */
	public static function badge_enabled(): bool {
		return (bool) OptionsSchema::get( 'header.megamenu_badge', true );
	}

	/**
	 * مسیر تصویر پرومو ← URL کامل.
	 */
	private static function promo_image( string $image ): string {
		$image = trim( $image );

		if ( '' === $image ) {
			return '';
		}
		if ( str_starts_with( $image, 'http' ) || str_starts_with( $image, '/' ) ) {
			return $image;
		}

		return JAAMSTORE_URI . '/assets/images/' . ltrim( $image, '/' );
	}

	/* ==========================================================================
	   آیتم‌های نوار منو، جستجوهای پیشنهادی و فهرست‌ها
	   ========================================================================== */

	/**
	 * آیتم‌های فعال نوار منوی دسکتاپ از تب ۳ (لینک‌ها resolve شده).
	 *
	 * @return array<int, array{title: string, url: string, path: string, trigger: bool}>
	 */
	public static function nav_items(): array {
		$raw  = OptionsSchema::get( 'header.nav_items', array() );
		$items = array();

		foreach ( (array) $raw as $item ) {
			if ( ! is_array( $item ) || empty( $item['on'] ) || '' === trim( (string) ( $item['title'] ?? '' ) ) ) {
				continue;
			}

			$ref     = trim( (string) ( $item['url'] ?? '' ) );
			$path    = explode( '?', $ref, 2 )[0];
			$items[] = array(
				'title'   => (string) $item['title'],
				'url'     => self::url( $ref ),
				'path'    => $path,
				'trigger' => '/categories' === $path,
			);
		}

		return $items;
	}

	/**
	 * جستجوهای پیشنهادی (کپسول‌های حالت خالی باکس جستجو).
	 *
	 * @return array<int, array{title: string, query: string, url: string}>
	 */
	public static function suggested(): array {
		$raw = OptionsSchema::get( 'header.suggested_searches', array() );
		$out = array();

		foreach ( (array) $raw as $item ) {
			if ( ! is_array( $item ) || '' === trim( (string) ( $item['title'] ?? '' ) ) ) {
				continue;
			}

			$query = (string) ( $item['query'] ?? $item['title'] );
			$out[] = array(
				'title' => (string) $item['title'],
				'query' => $query,
				'url'   => self::shop_url() . '?q=' . rawurlencode( $query ),
			);
		}

		return $out;
	}

	/**
	 * میانبرهای بالای دراور موبایل (فهرست کلاسیک یا پیش‌فرض).
	 *
	 * @return array<int, array{title: string, url: string}>
	 */
	public static function shortcuts(): array {
		return self::menu_links(
			'mobile_shortcuts',
			array(
				array( 'فروشگاه', '/shop' ),
				array( 'همه دسته‌بندی‌ها', '/categories' ),
				array( 'لیست قیمت', '/daily-price' ),
				array( 'مقایسه محصولات', '/compare' ),
			)
		);
	}

	/**
	 * لینک‌های «خدمات مشتریان» (دراور + فوتر).
	 *
	 * @return array<int, array{title: string, url: string}>
	 */
	public static function help_links(): array {
		return self::menu_links(
			'footer_service',
			array(
				array( 'پیگیری سفارش', '/tracing' ),
				array( 'سوالات متداول', '/faq' ),
				array( 'قوانین و مقررات', '/terms' ),
				array( 'مجوزهای فروشگاه', '/licenses' ),
				array( 'ارتباط با ما', '/contact' ),
			)
		);
	}

	/**
	 * لینک‌های «دسترسی سریع» فوتر (فهرست کلاسیک یا پیش‌فرض).
	 *
	 * @return array<int, array{title: string, url: string}>
	 */
	public static function quick_links(): array {
		return self::menu_links(
			'footer_quick',
			array(
				array( 'فروشگاه', '/shop' ),
				array( 'همه دسته‌بندی‌ها', '/categories' ),
				array( 'لیست قیمت', '/daily-price' ),
				array( 'مقایسه محصولات', '/compare' ),
				array( 'مجله جم', '/blog' ),
				array( 'حساب کاربری', '/my_account' ),
			)
		);
	}

	/**
	 * خواندن فهرست کلاسیک وردپرس با fallback به پیش‌فرض قالب.
	 *
	 * @param string                                 $location مکان فهرست.
	 * @param array<int, array{0: string, 1: string}> $defaults پیش‌فرض [عنوان، مسیر].
	 * @return array<int, array{title: string, url: string}>
	 */
	private static function menu_links( string $location, array $defaults ): array {
		$locations = function_exists( 'get_nav_menu_locations' ) ? get_nav_menu_locations() : array();
		$menu_id   = (int) ( $locations[ $location ] ?? 0 );

		if ( $menu_id > 0 && function_exists( 'wp_get_nav_menu_object' ) && function_exists( 'wp_get_nav_menu_items' ) ) {
			$menu  = wp_get_nav_menu_object( $menu_id );
			$items = $menu ? wp_get_nav_menu_items( $menu->term_id ) : false;

			if ( is_array( $items ) && $items ) {
				$out = array();
				foreach ( $items as $item ) {
					if ( ! empty( $item->menu_item_parent ) && (int) $item->menu_item_parent > 0 ) {
						continue;
					}
					$title = trim( (string) ( $item->title ?? '' ) );
					$url   = trim( (string) ( $item->url ?? '' ) );
					if ( '' === $title || '' === $url || '#' === $url ) {
						continue;
					}
					$out[] = array(
						'title' => $title,
						'url'   => str_starts_with( $url, 'http' ) ? $url : self::url( $url ),
					);
				}
				if ( $out ) {
					return $out;
				}
			}
		}

		$out = array();
		foreach ( $defaults as $pair ) {
			$out[] = array(
				'title' => (string) $pair[0],
				'url'   => self::url( (string) $pair[1] ),
			);
		}

		return $out;
	}

	/* ==========================================================================
	   اطلاعات تماس (تب ۲) و عمومی
	   ========================================================================== */

	/**
	 * دادهٔ پشتیبانی/تماس برای هدر، فوتر و دراور.
	 *
	 * @return array<string, string>
	 */
	public static function support(): array {
		return array(
			'mobile'       => (string) OptionsSchema::get( 'contact.support_mobile', '' ),
			'label'        => (string) OptionsSchema::get( 'contact.support_label', '' ),
			'office'       => (string) OptionsSchema::get( 'contact.office_phone', '' ),
			'office_label' => (string) OptionsSchema::get( 'contact.office_phone_label', '' ),
			'email'        => (string) OptionsSchema::get( 'contact.email', '' ),
			'address'      => (string) OptionsSchema::get( 'contact.address', '' ),
		);
	}

	/**
	 * شبکه‌های اجتماعی غیرخالی تب ۲.
	 *
	 * @return array<int, array{key: string, label: string, url: string}>
	 */
	public static function social(): array {
		$raw   = OptionsSchema::get( 'contact.social', array() );
		$brand = (string) OptionsSchema::get( 'general.brand_name', 'جم استور' );
		$names = array(
			'instagram' => 'اینستاگرام ' . $brand,
			'telegram'  => 'تلگرام ' . $brand,
			'whatsapp'  => 'واتس‌اپ ' . $brand,
			'eitaa'     => 'ایتا ' . $brand,
			'rubika'    => 'روبیکا ' . $brand,
		);

		$out = array();
		foreach ( (array) $raw as $key => $url ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				continue;
			}
			$out[] = array(
				'key'   => (string) $key,
				'label' => $names[ (string) $key ] ?? (string) $key,
				'url'   => $url,
			);
		}

		return $out;
	}

	/**
	 * URL صفحهٔ فروشگاه (برای فرم جستجو).
	 */
	public static function shop_url(): string {
		return self::url( '/shop' );
	}
}
