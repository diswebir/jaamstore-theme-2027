<?php
/**
 * تست یکپارچه ایندکس و جستجوی کاتالوگ روی هارنس وردپرس جعلی:
 * جستجوهای زنده بریف (iphone17، «ایفون ۱۷»، «گلکسی»، samsung، «پوکو»)،
 * یکدست‌بودن برند مک‌بوک («اپل»)، صفحه‌بندی SQL و نبود هرگونه واکشی نامحدود.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\ProductAdapter;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class CatalogSearchTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		$this->reset_adapter_memo();
		$this->seed_store();
	}

	/** memo درون‌درخواستی ایندکسر بین تست‌ها در یک فرایند ریست شود. */
	private function reset_adapter_memo(): void {
		if ( class_exists( ProductAdapter::class ) ) {
			$prop = new \ReflectionProperty( ProductAdapter::class, 'indexed_in_request' );
			$prop->setAccessible( true );
			$prop->setValue( null, [] );
		}
	}

	private function attr( string $name, string $taxonomy, array $terms ): array {
		return [ 'name' => $name, 'taxonomy' => $taxonomy, 'terms' => $terms ];
	}

	private function seed_store(): void {
		$products = [
			101 => new \JaamFakeWCProduct(
				[
					'id' => 101,
					'name' => 'iPhone 17 Pro آیفون ۱۷ پرو',
					'slug' => 'iphone-17-pro',
					'price' => '90000000',
					'regular_price' => '95000000',
					'category_ids' => [ 11 ],
					'attributes' => [
						$this->attr( 'برند', 'pa_brand', [ 'اپل' ] ),
						$this->attr( 'حافظه داخلی', '', [ '256 گیگابایت' ] ),
						$this->attr( 'حافظه رم', '', [ '8 گیگابایت' ] ),
						$this->attr( 'رنگ', 'pa_color', [ 'مشکی' ] ),
					],
				]
			),
			102 => new \JaamFakeWCProduct(
				[
					'id' => 102,
					'name' => 'گوشی موبایل سامسونگ Galaxy S24',
					'slug' => 'galaxy-s24',
					'price' => '60000000',
					'regular_price' => '60000000',
					'category_ids' => [ 12 ],
					'attributes' => [
						$this->attr( 'برند', 'pa_brand', [ 'سامسونگ' ] ),
						$this->attr( 'حافظه داخلی', '', [ '256 گیگابایت' ] ),
						$this->attr( 'حافظه رم', '', [ '8 گیگابایت' ] ),
					],
				]
			),
			103 => new \JaamFakeWCProduct(
				[
					'id' => 103,
					'name' => 'گوشی پوکو Poco X6',
					'slug' => 'poco-x6',
					'price' => '20000000',
					'regular_price' => '22000000',
					'category_ids' => [ 16 ],
					'attributes' => [
						$this->attr( 'برند', 'pa_brand', [ 'پوکو' ] ),
						$this->attr( 'حافظه داخلی', '', [ '256 گیگابایت' ] ),
						$this->attr( 'حافظه رم', '', [ '8 گیگابایت' ] ),
					],
				]
			),
			104 => new \JaamFakeWCProduct(
				[
					'id' => 104,
					'name' => 'مک‌بوک پرو MacBook Pro M3',
					'slug' => 'macbook-pro-m3',
					'price' => '150000000',
					'regular_price' => '150000000',
					'category_ids' => [ 17 ],
					'attributes' => [
						// همان داده خام فروشگاه که فیلتر «آیفون، Apple» می‌ساخت.
						$this->attr( 'برند', 'pa_brand', [ 'آیفون', 'Apple' ] ),
						$this->attr( 'حافظه داخلی', '', [ '512 گیگابایت' ] ),
						$this->attr( 'حافظه رم', '', [ '16 گیگابایت' ] ),
					],
				]
			),
			105 => new \JaamFakeWCProduct(
				[
					'id' => 105,
					'name' => 'ایرپاد پرو Apple AirPod Pro',
					'slug' => 'airpod-pro',
					'price' => '12000000',
					'regular_price' => '12000000',
					'category_ids' => [ 14 ],
					'attributes' => [
						$this->attr( 'برند', 'pa_brand', [ 'اپل' ] ),
					],
				]
			),
		];

		$GLOBALS['jaam_test_products'] = $products;
		$base_ts = 1700000000;
		foreach ( $products as $id => $product ) {
			jaam_fake_add_post( $id, 'product', 'publish', (string) $product->get_slug(), $base_ts + $id * 100, (array) $product->get_category_ids() );
		}

		// ایندکس‌سازی واقعی مسیر تولید (نوشتن متاها).
		foreach ( array_keys( $products ) as $id ) {
			ProductAdapter::index_product_by_id( $id );
		}
	}

	private function result_ids( array $result ): array {
		return array_map( static fn( $dto ) => (int) $dto['id'], (array) $result['products'] );
	}

	public function test_live_searches_from_the_fix_brief(): void {
		$cases = [
			'iphone17' => 101,
			'ایفون ۱۷' => 101,
			'گلکسی' => 102,
			'samsung' => 102,
			'پوکو' => 103,
		];
		foreach ( $cases as $query => $expected_id ) {
			$result = CollectionQuery::query( [ 'q' => $query ] );
			self::assertContains( $expected_id, $this->result_ids( $result ), 'جستجو: ' . $query );
		}
	}

	public function test_macbook_brand_is_canonical_apple(): void {
		self::assertSame( 'اپل', (string) get_post_meta( 104, '_jaam_brand', true ) );

		$result = CollectionQuery::query( [] );
		self::assertContains( 'اپل', $result['brands'] );
		self::assertNotContains( 'آیفون، Apple', $result['brands'] );
	}

	public function test_no_unbounded_query_and_sql_pagination(): void {
		CollectionQuery::query( [ 'limit' => 2, 'page' => 1 ] );
		CollectionQuery::query( [ 'q' => 'iphone17' ] );
		CollectionQuery::query( [ 'sort' => 'new' ] );

		$queries = $GLOBALS['jaam_fake_queries'] ?? [];
		self::assertNotEmpty( $queries );
		foreach ( $queries as $args ) {
			if ( isset( $args['posts_per_page'] ) ) {
				self::assertGreaterThanOrEqual( 1, (int) $args['posts_per_page'], 'واکشی نامحدود در مسیر کاتالوگ مجاز نیست' );
			}
		}
	}

	public function test_pagination_pages_are_disjoint_and_cover_the_set(): void {
		$page1 = CollectionQuery::query( [ 'limit' => 2, 'page' => 1 ] );
		$page2 = CollectionQuery::query( [ 'limit' => 2, 'page' => 2 ] );

		self::assertSame( 5, (int) $page1['total'] );
		self::assertSame( 2, count( $page1['products'] ) );
		self::assertSame( 2, count( $page2['products'] ) );
		self::assertEmpty( array_intersect( $this->result_ids( $page1 ), $this->result_ids( $page2 ) ) );
	}

	public function test_price_sort_keeps_cheapest_purchasable_first(): void {
		$result = CollectionQuery::query( [ 'sort' => 'cheap', 'limit' => 100 ] );
		self::assertNotEmpty( $result['products'] );
		// ارزان‌ترین محصول قابل‌خرید ایرپاد (۱۲ میلیون) است.
		self::assertSame( 105, (int) $result['products'][0]['id'] );
	}
}
