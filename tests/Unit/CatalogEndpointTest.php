<?php
/**
 * تست‌های واحد مسیر REST کاتالوگ (جستجوی زندهٔ هدر).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\REST\CatalogEndpoint;
use PHPUnit\Framework\TestCase;

final class CatalogEndpointTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	/**
	 * ثبت مسیر با معیار دسترسی عمومی.
	 */
	public function test_routes_are_registered_with_public_access(): void {
		CatalogEndpoint::routes();

		$route = $GLOBALS['jaam_test']['rest_routes']['jaamstore/v1/catalog'] ?? null;

		$this->assertIsArray( $route );
		$this->assertSame( 'GET', $route['methods'] );
		$this->assertSame( '__return_true', $route['permission_callback'] );
		$this->assertArrayHasKey( 'q', $route['args'] );
		$this->assertArrayHasKey( 'limit', $route['args'] );
	}

	/**
	 * عبارت خالی → خروجی خالی بدون خطا.
	 */
	public function test_search_with_empty_query_returns_empty_shape(): void {
		$result = CatalogEndpoint::search( '' );

		$this->assertSame( '', $result['q'] );
		$this->assertSame( 0, $result['total'] );
		$this->assertSame( array(), $result['products'] );
		$this->assertSame( array(), $result['categories'] );
	}

	/**
	 * جستجوی واقعی: محصولات ایندکس‌شده + دسته‌های هم‌نام + قیمت به تومان.
	 */
	public function test_search_returns_products_and_matching_categories(): void {
		// کوئری ووکامرس: یک محصول منطبق.
		$GLOBALS['jaam_test']['query_posts'] = array( (object) array( 'ID' => 11 ) );
		$GLOBALS['jaam_test']['query_found']  = 1;

		$product = new \WC_Product( 11 );
		$product->set_name( 'گوشی سامسونگ گلکسی A56' );
		$product->set_price( '25000000' );
		$GLOBALS['jaam_test']['wc_products'][11] = $product;

		// دستهٔ منطبق و دستهٔ غیرمنطبق.
		$GLOBALS['jaam_test']['term_list']['product_cat'][] = (object) array(
			'term_id' => 3, 'slug' => 'samsung-phone', 'name' => 'گوشی سامسونگ', 'count' => 4, 'parent' => 0,
		);
		$GLOBALS['jaam_test']['term_list']['product_cat'][] = (object) array(
			'term_id' => 4, 'slug' => 'watch', 'name' => 'ساعت هوشمند', 'count' => 2, 'parent' => 0,
		);

		$result = CatalogEndpoint::search( 'سامسونگ' );

		$this->assertSame( 1, $result['total'] );
		$this->assertCount( 1, $result['products'] );
		$this->assertSame( 'گوشی سامسونگ گلکسی A56', $result['products'][0]['name'] );

		// قیمت ریالی ووکامرس (IRR) باید به تومان تبدیل شود.
		$this->assertSame( 2500000.0, $result['products'][0]['price'] );

		$this->assertCount( 1, $result['categories'] );
		$this->assertSame( 'samsung-phone', $result['categories'][0]['slug'] );
		$this->assertStringStartsWith( 'http', $result['categories'][0]['url'] );
	}

	/**
	 * سقف limit (۲۰) و کف (۱) روی کوئری اعمال می‌شود.
	 */
	public function test_search_clamps_limit_between_1_and_20(): void {
		$GLOBALS['jaam_test']['query_posts'] = array();

		CatalogEndpoint::search( 'ایفون', 99 );
		$this->assertSame( 20, $GLOBALS['jaam_test']['last_query']['posts_per_page'] );

		CatalogEndpoint::search( 'ایفون', 0 );
		$this->assertSame( 1, $GLOBALS['jaam_test']['last_query']['posts_per_page'] );
	}

	/**
	 * حالت full: جدول مقایسه specs/spec_groups اضافه می‌شود.
	 */
	public function test_full_flag_includes_spec_groups(): void {
		$GLOBALS['jaam_test']['query_posts'] = array( (object) array( 'ID' => 12 ) );
		$GLOBALS['jaam_test']['query_found']  = 1;

		$product = new \WC_Product( 12 );
		$product->set_name( 'آیفون ۱۷ پرو' );
		$product->set_price( '90000000' );
		$GLOBALS['jaam_test']['wc_products'][12] = $product;

		$lean = CatalogEndpoint::search( 'ایفون', 5, false );
		$this->assertArrayNotHasKey( 'spec_groups', $lean['products'][0] );

		$full = CatalogEndpoint::search( 'ایفون', 5, true );
		$this->assertArrayHasKey( 'spec_groups', $full['products'][0] );
		$this->assertArrayHasKey( 'specs', $full['products'][0] );
	}

	/**
	 * handle() پارامترهای خام REST را نرمال می‌کند.
	 */
	public function test_handle_clamps_raw_parameters(): void {
		$GLOBALS['jaam_test']['query_posts'] = array();

		$request = new \WP_REST_Request();
		$request->set_param( 'q', '  ایفون  ' );
		$request->set_param( 'limit', 500 );
		$request->set_param( 'full', '1' );

		$result = CatalogEndpoint::handle( $request );

		$this->assertSame( 'ایفون', $result['q'] );
		$this->assertSame( 20, $GLOBALS['jaam_test']['last_query']['posts_per_page'] );
	}

	/* ------------------------------------------- فیلتر دسته و صفحه (فاز ۶) */

	public function test_search_by_category_without_query(): void {
		$GLOBALS['jaam_test']['query_posts'] = array( (object) array( 'ID' => 71 ) );
		$GLOBALS['jaam_test']['query_found']  = 1;
		$product                             = new \WC_Product( 71 );
		$product->set_name( 'کالا' );
		$product->set_price( '1000' );
		$GLOBALS['jaam_test']['wc_products'][71] = $product;

		$result = CatalogEndpoint::search( '', 20, false, 'mobile-phone', 1 );

		$this->assertGreaterThan( 0, $result['total'] );
		$tax = $GLOBALS['jaam_test']['last_query']['tax_query'];
		$this->assertSame( 'mobile-phone', $tax[0]['terms'] );
	}

	public function test_search_page_moves_results(): void {
		$GLOBALS['jaam_test']['query_posts'] = array( (object) array( 'ID' => 72 ) );
		$GLOBALS['jaam_test']['query_found']  = 40;
		$product                             = new \WC_Product( 72 );
		$product->set_name( 'کالا' );
		$product->set_price( '1000' );
		$GLOBALS['jaam_test']['wc_products'][72] = $product;

		CatalogEndpoint::search( 'کیف', 20, false, '', 2 );

		$this->assertSame( 2, $GLOBALS['jaam_test']['last_query']['paged'] );
		$this->assertSame( 20, $GLOBALS['jaam_test']['last_query']['posts_per_page'] );
	}

	public function test_empty_query_and_category_stays_empty(): void {
		$result = CatalogEndpoint::search( '' );

		$this->assertSame( 0, $result['total'] );
		$this->assertNull( $GLOBALS['jaam_test']['last_query'], 'کوئری نباید بخورد.' );
	}
}
