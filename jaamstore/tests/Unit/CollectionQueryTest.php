<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\CollectionQuery;
use PHPUnit\Framework\TestCase;

/**
 * فیلترهای دیتابیسی (meta_query روی _jaam_*) در Integration تست می‌شوند؛
 * این‌جا فقط normalize_params (خالص) و sort_dtos (مرتب‌سازی درون‌حافظه‌ای
 * ریل‌ها) پوشش داده می‌شوند — هر دو عین منطق products.sort رفرنس.
 */
final class CollectionQueryTest extends TestCase {

	private function dto( int $id, array $overrides = [] ): array {
		return array_merge( [
			'id' => $id,
			'price' => 1000,
			'can_order' => true,
			'in_stock' => true,
			'image_is_original' => true,
		], $overrides );
	}

	public function test_normalize_params_iphone17_glued_search(): void {
		// «iphone17» چسبیده باید به «iphone 17» نرمال شود تا با ایندکس «ایفون ۱۷» یکی شود.
		$params = CollectionQuery::normalize_params( [ 'q' => 'iphone17' ] );
		self::assertSame( 'iphone 17', $params['q_normalized'] );
		$params_fa = CollectionQuery::normalize_params( [ 'q' => 'ایفون ۱۷' ] );
		self::assertSame( 'iphone 17', $params_fa['q_normalized'] );
	}

	public function test_normalize_params_defaults(): void {
		$params = CollectionQuery::normalize_params( [] );
		self::assertSame( '', $params['q'] );
		self::assertSame( '', $params['q_normalized'] );
		self::assertSame( 'default', $params['sort'] );
		self::assertSame( 24, $params['limit'] );
		self::assertSame( 1, $params['page'] );
		self::assertFalse( $params['available'] );
		self::assertSame( '', $params['brand'] );
		self::assertSame( '', $params['storage'] );
		self::assertSame( '', $params['ram'] );
		self::assertSame( 0.0, $params['min'] );
		self::assertSame( 0.0, $params['max'] );
	}

	public function test_normalize_params_parses_scalars(): void {
		$params = CollectionQuery::normalize_params( [
			'q' => 'آیفون ۱۳',
			'brand' => 'اپل',
			'storage' => '256',
			'ram' => '8 گیگابایت',
			'min' => '1000',
			'max' => '5000',
			'sort' => 'cheap',
			'limit' => '12',
			'page' => '۲',
			'available' => '1',
		] );
		self::assertSame( 'آیفون ۱۳', $params['q'] );
		self::assertSame( 'iphone 13', $params['q_normalized'] );
		self::assertSame( 'اپل', $params['brand'] );
		self::assertSame( '256', $params['storage'] );
		self::assertSame( '8', $params['ram'] );
		self::assertSame( 1000.0, $params['min'] );
		self::assertSame( 5000.0, $params['max'] );
		self::assertSame( 'cheap', $params['sort'] );
		self::assertSame( 12, $params['limit'] );
		self::assertSame( 2, $params['page'] );
		self::assertTrue( $params['available'] );
	}

	public function test_normalize_params_storage_one_means_one_tb(): void {
		self::assertSame( '1024', CollectionQuery::normalize_params( [ 'storage' => '1' ] )['storage'] );
		self::assertSame( '1024', CollectionQuery::normalize_params( [ 'storage' => '1TB' ] )['storage'] );
		self::assertSame( '1024', CollectionQuery::normalize_params( [ 'storage' => '1024' ] )['storage'] );
		self::assertSame( '256', CollectionQuery::normalize_params( [ 'storage' => '۲۵۶ گیگ' ] )['storage'] );
	}

	public function test_normalize_params_clamps_and_fallbacks(): void {
		self::assertSame( 'default', CollectionQuery::normalize_params( [ 'sort' => 'bogus' ] )['sort'] );
		self::assertSame( 'default', CollectionQuery::normalize_params( [ 'sort' => 'cheapest' ] )['sort'] );
		self::assertSame( 'default', CollectionQuery::normalize_params( [ 'sort' => 'recommended' ] )['sort'] );
		self::assertSame( 24, CollectionQuery::normalize_params( [ 'limit' => 0 ] )['limit'] );
		self::assertSame( 500, CollectionQuery::normalize_params( [ 'limit' => 999 ] )['limit'] );
		self::assertSame( 250, CollectionQuery::normalize_params( [ 'limit' => 250 ] )['limit'] );
		self::assertSame( 1, CollectionQuery::normalize_params( [ 'page' => 0 ] )['page'] );
		self::assertSame( 0.0, CollectionQuery::normalize_params( [ 'min' => -5 ] )['min'] );
		self::assertFalse( CollectionQuery::normalize_params( [ 'available' => '0' ] )['available'] );
		// سقف طول کوئری رفرنس: ۱۲۰ نویسه.
		$long = CollectionQuery::normalize_params( [ 'q' => str_repeat( 'a', 200 ) ] );
		self::assertSame( 120, mb_strlen( $long['q'] ) );
	}

	public function test_normalize_params_persian_digits_and_thousands_separators(): void {
		$params = CollectionQuery::normalize_params( [
			'limit' => '۱۲',
			'available' => '۱',
			'min' => '۵۰٬۰۰۰',
			'max' => '900,000',
		] );
		self::assertSame( 12, $params['limit'] );
		self::assertTrue( $params['available'] );
		self::assertSame( 50000.0, $params['min'] );
		self::assertSame( 900000.0, $params['max'] );
	}

	public function test_sort_dtos_newest_ignores_can_order(): void {
		$dtos = [
			$this->dto( 2, [ 'can_order' => false ] ),
			$this->dto( 5, [ 'can_order' => true ] ),
			$this->dto( 1, [ 'can_order' => true ] ),
		];
		$sorted = CollectionQuery::sort_dtos( $dtos, 'new' );
		self::assertSame( [ 5, 2, 1 ], array_column( $sorted, 'id' ) );
	}

	public function test_sort_dtos_default_purchasable_first_then_newest(): void {
		$dtos = [
			$this->dto( 1, [ 'can_order' => false ] ),
			$this->dto( 2, [ 'can_order' => true ] ),
			$this->dto( 3, [ 'can_order' => true ] ),
		];
		$sorted = CollectionQuery::sort_dtos( $dtos, 'default' );
		self::assertSame( [ 3, 2, 1 ], array_column( $sorted, 'id' ) );
	}

	public function test_sort_dtos_cheap_and_expensive_keep_unpurchasable_last(): void {
		$dtos = [
			$this->dto( 1, [ 'can_order' => false, 'price' => 10 ] ),
			$this->dto( 2, [ 'can_order' => true, 'price' => 900 ] ),
			$this->dto( 3, [ 'can_order' => true, 'price' => 100 ] ),
		];
		self::assertSame( [ 3, 2, 1 ], array_column( CollectionQuery::sort_dtos( $dtos, 'cheap' ), 'id' ) );
		self::assertSame( [ 2, 3, 1 ], array_column( CollectionQuery::sort_dtos( $dtos, 'expensive' ), 'id' ) );
	}

	public function test_sort_dtos_price_order_within_purchasable_group(): void {
		$dtos = [
			$this->dto( 1, [ 'price' => 0 ] ),
			$this->dto( 2, [ 'price' => 300 ] ),
			$this->dto( 3, [ 'price' => 100 ] ),
		];
		self::assertSame( [ 1, 3, 2 ], array_column( CollectionQuery::sort_dtos( $dtos, 'cheap' ), 'id' ) );
		self::assertSame( [ 2, 3, 1 ], array_column( CollectionQuery::sort_dtos( $dtos, 'expensive' ), 'id' ) );
	}

	public function test_sort_dtos_stock_before_image(): void {
		$dtos = [
			$this->dto( 1, [ 'can_order' => false, 'in_stock' => false, 'image_is_original' => true ] ),
			$this->dto( 2, [ 'can_order' => false, 'in_stock' => true, 'image_is_original' => false ] ),
		];
		self::assertSame( [ 2, 1 ], array_column( CollectionQuery::sort_dtos( $dtos, 'default' ), 'id' ) );
	}

	public function test_sort_dtos_image_before_id_tiebreak(): void {
		$dtos = [
			$this->dto( 9, [ 'image_is_original' => false ] ),
			$this->dto( 2, [ 'image_is_original' => true ] ),
		];
		self::assertSame( [ 2, 9 ], array_column( CollectionQuery::sort_dtos( $dtos, 'default' ), 'id' ) );
	}
}
