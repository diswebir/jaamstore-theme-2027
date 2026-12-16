<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\CollectionQuery;
use PHPUnit\Framework\TestCase;

/**
 * توسعه فاز ۵ موتور کوئری: پارامتر source (ویژه/تخفیف‌دار ریل‌ها)، فهرست دستی
 * include با ترتیب پنل و sort=manual.
 */
final class CollectionQueryPhase5Test extends TestCase {

	public function test_source_validation(): void {
		self::assertSame( 'featured', CollectionQuery::normalize_params( [ 'source' => 'featured' ] )['source'] );
		self::assertSame( 'sale', CollectionQuery::normalize_params( [ 'source' => 'sale' ] )['source'] );
		self::assertSame( '', CollectionQuery::normalize_params( [ 'source' => 'bogus' ] )['source'] );
		self::assertSame( '', CollectionQuery::normalize_params( [] )['source'] );
	}

	public function test_include_parsing_dedupes_and_caps(): void {
		$params = CollectionQuery::normalize_params( [ 'include' => '3,1,3,x,2' ] );
		self::assertSame( [ 3, 1, 2 ], $params['include'] );

		$many = implode( ',', range( 1, 60 ) );
		$params_many = CollectionQuery::normalize_params( [ 'include' => $many ] );
		self::assertCount( 50, $params_many['include'] );
	}

	public function test_include_implies_manual_sort_only_without_explicit_sort(): void {
		$params = CollectionQuery::normalize_params( [ 'include' => [ 4, 5 ] ] );
		self::assertSame( 'manual', $params['sort'] );

		$params_explicit = CollectionQuery::normalize_params( [ 'include' => [ 4, 5 ], 'sort' => 'cheap' ] );
		self::assertSame( 'cheap', $params_explicit['sort'] );
	}

	public function test_sort_dtos_manual_preserves_order(): void {
		$dtos = [
			[ 'id' => 9, 'price' => 5, 'can_order' => false, 'in_stock' => false ],
			[ 'id' => 2, 'price' => 1, 'can_order' => true, 'in_stock' => true ],
		];
		$sorted = CollectionQuery::sort_dtos( $dtos, 'manual' );
		self::assertSame( [ 9, 2 ], array_column( $sorted, 'id' ) );
	}
}
