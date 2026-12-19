<?php
/**
 * تست یکپارچه اندپوینت REST کاتالوگ (فاز ۴ گام ۱) روی هارنس وردپرس جعلی:
 * خروجی شکل‌گرفته جستجوی زنده، کپسول‌های دسته، سقف limit و مسیر کوئری خالی.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Catalog\ProductAdapter;
use JaamStore\Rest\CatalogController;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class CatalogRestTest extends TestCase {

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
					'id'             => 101,
					'name'           => 'iPhone 17 Pro آیفون ۱۷ پرو',
					'slug'           => 'iphone-17-pro',
					'price'          => '90000000',
					'regular_price'  => '95000000',
					'category_ids'   => [ 11 ],
					'attributes'     => [
						$this->attr( 'برند', 'pa_brand', [ 'اپل' ] ),
						$this->attr( 'حافظه داخلی', '', [ '256 گیگابایت' ] ),
						$this->attr( 'حافظه رم', '', [ '8 گیگابایت' ] ),
						$this->attr( 'رنگ', '', [ 'مشکی' ] ),
					],
				]
			),
			102 => new \JaamFakeWCProduct(
				[
					'id'             => 102,
					'name'           => 'گوشی موبایل سامسونگ Galaxy S24',
					'slug'           => 'galaxy-s24',
					'price'          => '60000000',
					'regular_price'  => '60000000',
					'category_ids'   => [ 12 ],
					'attributes'     => [
						$this->attr( 'برند', 'pa_brand', [ 'سامسونگ' ] ),
						$this->attr( 'حافظه داخلی', '', [ '256 گیگابایت' ] ),
						$this->attr( 'حافظه رم', '', [ '8 گیگابایت' ] ),
					],
				]
			),
		];

		$GLOBALS['jaam_test_products'] = $products;
		$base_ts                       = 1700000000;
		foreach ( $products as $id => $product ) {
			jaam_fake_add_post( $id, 'product', 'publish', (string) $product->get_slug(), $base_ts + $id * 100, (array) $product->get_category_ids() );
		}
		foreach ( array_keys( $products ) as $id ) {
			ProductAdapter::index_product_by_id( $id );
		}

		$GLOBALS['jaam_fake_terms'] = [
			11 => [ 'term_id' => 11, 'slug' => 'apple-phones', 'name' => 'گوشی اپل', 'parent' => 0, 'count' => 1 ],
			12 => [ 'term_id' => 12, 'slug' => 'samsung-phones', 'name' => 'گوشی سامسونگ', 'parent' => 0, 'count' => 1 ],
			13 => [ 'term_id' => 13, 'slug' => 'mobile-acc', 'name' => 'موبایل و لوازم جانبی', 'parent' => 0, 'count' => 0 ],
		];
	}

	/** درخواست REST جعلی با get_param. */
	private function request( array $params ) {
		return new class( $params ) {
			/** @var array<string,mixed> */
			private $params;

			/** @param array<string,mixed> $params */
			public function __construct( array $params ) {
				$this->params = $params;
			}

			/** @return mixed */
			public function get_param( string $key ) {
				return $this->params[ $key ] ?? null;
			}
		};
	}

	public function test_live_search_returns_shaped_products(): void {
		$result = CatalogController::handle_catalog( $this->request( [ 'q' => 'iphone17', 'limit' => 5 ] ) );

		self::assertSame( 'iphone17', $result['q'] );
		self::assertGreaterThanOrEqual( 1, $result['total'] );

		$ids = array_map( static fn( $row ) => (int) $row['id'], $result['products'] );
		self::assertContains( 101, $ids );

		$first = $result['products'][0];
		self::assertArrayHasKey( 'short_name', $first );
		self::assertArrayHasKey( 'price_label', $first );
		self::assertArrayHasKey( 'url', $first );
		self::assertArrayNotHasKey( 'specs', $first, 'پاسخ جستجوی زنده باید سبک بماند.' );
		self::assertNotSame( '', (string) $first['short_name'] );
	}

	public function test_category_pills_match_query_max_three(): void {
		$result = CatalogController::handle_catalog( $this->request( [ 'q' => 'گوشی', 'limit' => 5 ] ) );

		self::assertLessThanOrEqual( 3, count( $result['categories'] ) );
		self::assertNotEmpty( $result['categories'] );
		$names = array_column( $result['categories'], 'name' );
		self::assertContains( 'گوشی اپل', $names );
		foreach ( $result['categories'] as $category ) {
			self::assertArrayHasKey( 'url', $category );
			self::assertStringContainsString( 'product-category', (string) $category['url'] );
		}
	}

	public function test_empty_query_short_circuits(): void {
		$result = CatalogController::handle_catalog( $this->request( [ 'q' => '  ', 'limit' => 5 ] ) );

		self::assertSame( '', $result['q'] );
		self::assertSame( 0, $result['total'] );
		self::assertSame( [], $result['products'] );
		self::assertSame( [], $result['categories'] );
	}

	public function test_limit_is_respected_and_clamped(): void {
		$one = CatalogController::handle_catalog( $this->request( [ 'q' => 'گوشی', 'limit' => 1 ] ) );
		self::assertLessThanOrEqual( 1, count( $one['products'] ) );

		$huge = CatalogController::handle_catalog( $this->request( [ 'q' => 'گوشی', 'limit' => 999 ] ) );
		self::assertLessThanOrEqual( 10, count( $huge['products'] ) );

		$invalid = CatalogController::handle_catalog( $this->request( [ 'q' => 'iphone17', 'limit' => 'abc' ] ) );
		self::assertGreaterThanOrEqual( 1, count( $invalid['products'] ) );
	}

	public function test_no_match_returns_zero_total(): void {
		$result = CatalogController::handle_catalog( $this->request( [ 'q' => 'zzznomatch', 'limit' => 5 ] ) );

		self::assertSame( 0, $result['total'] );
		self::assertSame( [], $result['products'] );
	}
}
