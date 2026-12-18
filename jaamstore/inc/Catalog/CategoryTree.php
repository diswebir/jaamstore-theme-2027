<?php
/**
 * درخت دسته‌های محصول (فاز ۵ — پلن 03).
 *
 * داده صفحه «همه دسته‌بندی‌ها» و نوار دسته آرشیو: خانواده‌های سطح اول با
 * شمارنده تجمیعی (شامل همه زیردسته‌ها) و لیست فرزندان با شمارنده خودشان.
 * `aggregate` خالص است (قابل تست با ترم‌های فیک)؛ `families` واکشی وردپرس را
 * اضافه می‌کند.
 *
 * @package JaamStore
 */

namespace JaamStore\Catalog;

/**
 * Category tree.
 */
final class CategoryTree {

	/**
	 * تجمیع ترم‌ها به خانواده‌ها.
	 *
	 * هر خانواده: ['term' => ترم, 'count' => مجموع زیرشاخه, 'children' => [['term'=>, 'count'=>], ...]]
	 * دسته `uncategorized` فقط وقتی حذف می‌شود که مجموعش صفر باشد.
	 *
	 * @param array<mixed> $terms آرایه‌ای از اشیای ترم (term_id/parent/count/slug).
	 * @return array<mixed>
	 */
	/**
	 * Aggregate.
	 *
	 * @param array<mixed> $terms Terms.
	 * @return array<mixed>
	 */
	public static function aggregate( array $terms ): array {
		$by_id = array();
		foreach ( $terms as $term ) {
			if ( is_object( $term ) && isset( $term->term_id ) ) {
				$by_id[ (int) $term->term_id ] = $term;
			}
		}
		if ( ! $by_id ) {
			return array();
		}

		$children_of = array();
		foreach ( $by_id as $term ) {
			$parent = (int) ( $term->parent ?? 0 );
			// والد گمشده/ناموجود ← ریشه محسوب می‌شود.
			if ( $parent > 0 && ! isset( $by_id[ $parent ] ) ) {
				$parent = 0;
			}
			$children_of[ $parent ][] = (int) $term->term_id;
		}

		$memo          = array();
		$subtree_count = static function ( int $term_id ) use ( &$subtree_count, &$memo, $by_id, $children_of ): int {
			if ( isset( $memo[ $term_id ] ) ) {
				return $memo[ $term_id ];
			}
			// گارد چرخه در داده ناسالم.
			$memo[ $term_id ] = 0;
			$total            = isset( $by_id[ $term_id ]->count ) ? (int) $by_id[ $term_id ]->count : 0;
			foreach ( ( $children_of[ $term_id ] ?? array() ) as $child_id ) {
				$total += $subtree_count( $child_id );
			}
			$memo[ $term_id ] = $total;
			return $total;
		};

		$families = array();
		foreach ( $children_of[0] ?? array() as $root_id ) {
			$term  = $by_id[ $root_id ];
			$count = $subtree_count( $root_id );
			if ( 'uncategorized' === (string) ( $term->slug ?? '' ) && 0 === $count ) {
				continue;
			}
			$children = array();
			foreach ( $children_of[ $root_id ] ?? array() as $child_id ) {
				$children[] = array(
					'term'  => $by_id[ $child_id ],
					'count' => $subtree_count( $child_id ),
				);
			}
			$families[] = array(
				'term'     => $term,
				'count'    => $count,
				'children' => $children,
			);
		}
		return $families;
	}

	/** خانواده‌های دسته‌های محصول از وردپرس (فیلتر taxonomy در PHP هم اعمال می‌شود). */
	/**
	 * Families.
	 *
	 * @return array<mixed>
	 */
	public static function families(): array {
		// کش گذرا (فاز ۸): شمارنده‌های دسته پرهزینه‌ترین بخش‌اند؛ باطل‌سازی در FrontCache.
		return \JaamStore\Setup\FrontCache::remember(
			'families',
			static function (): array {
				return self::families_uncached();
			}
		);
	}

	/** نسخه بدون کش خانواده‌ها (برای تولیدکننده کش و تست). */
	/**
	 * Families uncached.
	 *
	 * @return array<mixed>
	 */
	public static function families_uncached(): array {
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
			if ( 'product_cat' === $term->taxonomy ) {
				$out[] = $term;
			}
		}
		return self::aggregate( $out );
	}
}
