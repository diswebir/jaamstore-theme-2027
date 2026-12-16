<?php
/**
 * jaamstore — منطق نمایشی آرشیو فروشگاه (عنوان، نوار زیرگروه‌ها، چیپ‌ها، پیجر).
 *
 * توابع خالص و قابل تست؛ بدون خروجی HTML.
 *
 * @package JaamStore
 */

namespace JaamStore\Storefront;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ArchiveView {

	/**
	 * آرگومان‌های کوئری آرشیو از پارامترهای URL + تنظیمات پنل.
	 *
	 * @param array<string, mixed> $get پارامترهای خام درخواست.
	 * @return array<string, mixed>
	 */
	public static function request( array $get ): array {
		$args             = CollectionQuery::from_request( $get );
		$args['per_page'] = max( 1, min( 100, (int) OptionsSchema::get( 'shop.per_page', 24 ) ) );
		$args['facets']   = true;
		$args['view']     = 'list' === ( isset( $get['view'] ) ? sanitize_key( (string) $get['view'] ) : '' ) ? 'list' : '';

		return $args;
	}

	/**
	 * عنوان صفحه: جستجو ← دسته ← همه محصولات.
	 *
	 * @param string               $q    عبارت جستجو.
	 * @param \WP_Term|object|null $term دستهٔ جاری.
	 */
	public static function title( string $q, $term = null ): string {
		if ( '' !== $q ) {
			return 'نتایج جستجو برای «' . $q . '»';
		}
		if ( $term && ! is_wp_error( $term ) && ! empty( $term->name ) ) {
			return (string) $term->name;
		}

		return 'همه محصولات';
	}

	/**
	 * آیتم‌های نوار کپسولی زیرگروه‌ها (`.category-strip`).
	 *
	 * قواعد رفرنس:
	 *  - دسته با فرزند → فرزندان مستقیم.
	 *  - دستهٔ برگ (بدون فرزند) → خواهرها (فرزندان والد) با هایلایت فعال.
	 *  - ریشه/بدون دسته → دسته‌های مادر (فعال فقط در ریشه نیست).
	 *
	 * @param \WP_Term|object|null $term دستهٔ جاری آرشیو.
	 * @return array<int, array{name: string, url: string, active: bool}>
	 */
	public static function strip( $term = null ): array {
		if ( $term && ! is_wp_error( $term ) && ! empty( $term->taxonomy ) ) {
			$children = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'parent'     => (int) $term->term_id,
				)
			);

			if ( is_array( $children ) && ! is_wp_error( $children ) && $children ) {
				return self::terms_to_items( $children, '' );
			}

			// برگ: خواهرها (فرزندان والد).
			$parent_id = (int) ( $term->parent ?? 0 );
			if ( $parent_id ) {
				$siblings = get_terms(
					array(
						'taxonomy'   => 'product_cat',
						'hide_empty' => false,
						'parent'     => $parent_id,
					)
				);
				if ( is_array( $siblings ) && ! is_wp_error( $siblings ) && $siblings ) {
					return self::terms_to_items( $siblings, (string) $term->slug );
				}
			}

			return array();
		}

		// ریشهٔ آرشیو: دسته‌های مادر.
		$tops = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'parent'     => 0,
			)
		);
		if ( ! is_array( $tops ) || is_wp_error( $tops ) ) {
			return array();
		}

		return self::terms_to_items( $tops, '' );
	}

	/**
	 * تبدیل فهرست ترم‌ها به آیتم‌های نوار.
	 *
	 * @param array<int, \WP_Term> $terms       ترم‌ها.
	 * @param string               $active_slug اسلگ فعال (خالی = بدون هایلایت).
	 * @return array<int, array{name: string, url: string, active: bool}>
	 */
	private static function terms_to_items( array $terms, string $active_slug ): array {
		usort(
			$terms,
			static fn( $a, $b ) => strnatcasecmp( (string) $a->name, (string) $b->name )
		);

		$items = array();
		foreach ( $terms as $term ) {
			$label = trim( (string) get_term_meta( $term->term_id, '_jaam_short_label', true ) );
			if ( '' === $label ) {
				$label = (string) $term->name;
			}
			$items[] = array(
				'name'   => $label,
				'url'    => get_term_link( $term, 'product_cat' ),
				'active' => $active_slug !== '' && (string) $term->slug === $active_slug,
			);
		}

		return $items;
	}

	/**
	 * چیپ‌های فیلتر فعال برای نوار `.applied-filters`.
	 *
	 * @param array<string, mixed> $args آرگومان‌های کوئری.
	 * @return array<int, array{key: string, label: string}>
	 */
	public static function chips( array $args ): array {
		$chips = array();

		if ( ! empty( $args['brand'] ) ) {
			$chips[] = array(
				'key'   => 'brand',
				'label' => (string) $args['brand'],
			);
		}
		if ( ! empty( $args['available'] ) ) {
			$chips[] = array(
				'key'   => 'available',
				'label' => 'فقط موجود',
			);
		}
		if ( ! empty( $args['storage'] ) ) {
			$storage = (string) $args['storage'];
			$chips[] = array(
				'key'   => 'storage',
				'label' => '1' === $storage ? 'حافظه ۱ ترابایت' : 'حافظه ' . Normalizer::fa( $storage ) . ' گیگابایت',
			);
		}
		if ( ! empty( $args['ram'] ) ) {
			$chips[] = array(
				'key'   => 'ram',
				'label' => 'رم ' . Normalizer::fa( (string) $args['ram'] ) . ' گیگابایت',
			);
		}
		if ( ! empty( $args['min'] ) ) {
			$chips[] = array(
				'key'   => 'min',
				'label' => 'از ' . self::money_fa( (float) $args['min'] ) . ' تومان',
			);
		}
		if ( ! empty( $args['max'] ) ) {
			$chips[] = array(
				'key'   => 'max',
				'label' => 'تا ' . self::money_fa( (float) $args['max'] ) . ' تومان',
			);
		}

		foreach ( (array) ( $args['tax'] ?? array() ) as $taxonomy => $slug ) {
			$term = get_term_by( 'slug', (string) $slug, (string) $taxonomy );
			$name = ( $term && ! is_wp_error( $term ) ) ? (string) $term->name : (string) $slug;
			$chips[] = array(
				'key'   => 'f_' . $taxonomy,
				'label' => $name,
			);
		}

		return $chips;
	}

	/** قالب‌بندی فارسی مبلغ. */
	private static function money_fa( float $amount ): string {
		return Normalizer::fa( number_format( $amount, 0, '.', '٬' ) );
	}

	/**
	 * آیا هیچ فیلتر/جستجویی فعال است؟
	 */
	public static function has_active( array $args, string $q = '' ): bool {
		if ( '' !== $q ) {
			return true;
		}
		foreach ( array( 'brand', 'available', 'storage', 'ram', 'min', 'max' ) as $key ) {
			if ( ! empty( $args[ $key ] ) ) {
				return true;
			}
		}
		if ( ! empty( $args['tax'] ) && is_array( $args['tax'] ) ) {
			foreach ( $args['tax'] as $slug ) {
				if ( '' !== (string) $slug ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * پارامترهایی که هنگام تغییر مرتب‌سازی باید حفظ شوند (فرم‌های GET).
	 *
	 * @param array<string, mixed> $args آرگومان‌های کوئری جاری.
	 * @return array<string, string>
	 */
	public static function preserved_params( array $args ): array {
		$out = array();

		foreach ( array( 'q', 'brand', 'available', 'storage', 'ram', 'min', 'max', 'view' ) as $key ) {
			if ( ! empty( $args[ $key ] ) ) {
				$out[ $key ] = (string) $args[ $key ];
			}
		}
		foreach ( (array) ( $args['tax'] ?? array() ) as $taxonomy => $slug ) {
			if ( '' !== (string) $slug ) {
				$out[ 'f_' . $taxonomy ] = (string) $slug;
			}
		}

		return $out;
	}

	/**
	 * گزینه‌های مرتب‌سازی (کلید رفرنس → برچسب فارسی).
	 *
	 * @return array<int, array{key: string, label: string}>
	 */
	public static function sort_options(): array {
		return array(
			array(
				'key'   => 'default',
				'label' => 'پیشنهادی',
			),
			array(
				'key'   => 'new',
				'label' => 'جدیدترین',
			),
			array(
				'key'   => 'cheap',
				'label' => 'ارزان‌ترین',
			),
			array(
				'key'   => 'expensive',
				'label' => 'گران‌ترین',
			),
		);
	}

	/**
	 * ساختار صفحه‌بندی برای نمایش: صفحهٔ جاری، اول، آخر و ±۱ با «…».
	 *
	 * @return array<int, array{type: string, n?: int}>
	 */
	public static function pager( int $page, int $pages ): array {
		if ( $pages < 2 ) {
			return array();
		}

		$out = array();
		for ( $i = 1; $i <= $pages; $i++ ) {
			$is_edge   = 1 === $i || $i === $pages;
			$is_near   = abs( $i - $page ) <= 1;
			$is_gap_at = abs( $i - $page ) === 2;

			if ( $is_edge || $is_near ) {
				$out[] = array(
					'type' => 'n',
					'n'    => $i,
				);
			} elseif ( $is_gap_at ) {
				$out[] = array( 'type' => 'gap' );
			}
		}

		return $out;
	}

	/**
	 * ویژگی‌های فیلترپذیر دلخواه از پنل (رشتهٔ جداشده با کاما → taxonomy).
	 *
	 * @return string[]
	 */
	public static function extra_filters(): array {
		$raw   = (string) OptionsSchema::get( 'shop.filter_attrs', '' );
		$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ) );

		$taxonomies = array();
		foreach ( $parts as $part ) {
			$tax = sanitize_key( str_starts_with( $part, 'pa_' ) ? $part : 'pa_' . $part );
			if ( $tax && taxonomy_exists( $tax ) ) {
				$taxonomies[] = $tax;
			}
		}

		return array_values( array_unique( $taxonomies ) );
	}
}
