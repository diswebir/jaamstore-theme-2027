<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\CategoryTree;
use PHPUnit\Framework\TestCase;

/**
 * تجمیع دسته‌ها (فاز ۵): شمارنده خانواده شامل همه زیردسته‌ها، حذف
 * uncategorized خالی و رفتار والد گمشده.
 */
final class CategoryTreeTest extends TestCase {

	private function term( int $id, string $slug, int $parent, int $count ): object {
		$term = new \stdClass();
		$term->term_id = $id;
		$term->slug = $slug;
		$term->name = $slug;
		$term->parent = $parent;
		$term->count = $count;
		$term->taxonomy = 'product_cat';
		return $term;
	}

	public function test_family_count_includes_all_descendants(): void {
		$families = CategoryTree::aggregate(
			[
				$this->term( 1, 'mobile', 0, 1 ),
				$this->term( 2, 'apple', 1, 2 ),
				$this->term( 3, 'iphone', 2, 3 ),
				$this->term( 4, 'watch', 0, 4 ),
			]
		);
		self::assertCount( 2, $families );

		$mobile = $families[0];
		self::assertSame( 6, $mobile['count'] );
		self::assertCount( 1, $mobile['children'] );
		self::assertSame( 5, $mobile['children'][0]['count'] );
	}

	public function test_uncategorized_excluded_only_when_empty(): void {
		$families = CategoryTree::aggregate(
			[
				$this->term( 1, 'uncategorized', 0, 0 ),
				$this->term( 2, 'mobile', 0, 1 ),
			]
		);
		self::assertCount( 1, $families );
		self::assertSame( 'mobile', $families[0]['term']->slug );

		$families_with_products = CategoryTree::aggregate(
			[
				$this->term( 1, 'uncategorized', 0, 2 ),
			]
		);
		self::assertCount( 1, $families_with_products );
	}

	public function test_orphan_parent_treated_as_root(): void {
		$families = CategoryTree::aggregate(
			[
				$this->term( 5, 'orphan', 99, 2 ),
			]
		);
		self::assertCount( 1, $families );
		self::assertSame( 2, $families[0]['count'] );
	}

	public function test_empty_input(): void {
		self::assertSame( [], CategoryTree::aggregate( [] ) );
	}
}
