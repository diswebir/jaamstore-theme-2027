<?php
/**
 * تست‌های واحد تبدیل محصول ووکامرس به DTO و ایندکس خودکار.
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\ProductAdapter;
use PHPUnit\Framework\TestCase;

final class ProductAdapterTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	/**
	 * ساخت محصول تستی و ثبت در رجیستری wc_get_product().
	 */
	private function make_product( int $id, array $props = array() ): \WC_Product {
		$product = new \WC_Product( $id );

		foreach ( $props as $key => $value ) {
			$method = 'set_' . $key;
			if ( method_exists( $product, $method ) ) {
				$product->{$method}( $value );
			}
		}

		$GLOBALS['jaam_test']['wc_products'][ $id ] = $product;

		return $product;
	}

	/* ------------------------------------------------------------ canOrder */

	public function test_can_order_returns_buy_for_priced_in_stock(): void {
		$product = $this->make_product( 1, array( 'price' => '95000000' ) );

		$this->assertSame( 'buy', ProductAdapter::can_order( $product ) );
	}

	public function test_can_order_returns_out_when_out_of_stock(): void {
		$product = $this->make_product( 2, array( 'price' => '95000000', 'in_stock' => false ) );

		$this->assertSame( 'out', ProductAdapter::can_order( $product ) );
	}

	public function test_can_order_returns_inquiry_for_manual_inquiry_mode(): void {
		$product = $this->make_product( 3, array( 'price' => '95000000' ) );
		update_post_meta( 3, '_jaam_price_mode', 'inquiry' );

		$this->assertSame( 'inquiry', ProductAdapter::can_order( $product ) );
	}

	public function test_can_order_returns_inquiry_when_price_missing(): void {
		$product = $this->make_product( 4, array( 'price' => '0' ) );

		$this->assertSame( 'inquiry', ProductAdapter::can_order( $product ) );
	}

	/* --------------------------------------------------------- نام و زیرعنوان */

	public function test_display_name_prefers_manual_short_name(): void {
		$product = $this->make_product( 5, array( 'name' => 'نام بلند محصول' ) );
		update_post_meta( 5, '_jaam_short_name', 'نام کوتاه' );

		$this->assertSame( 'نام کوتاه', ProductAdapter::display_name( $product ) );
	}

	public function test_display_name_generates_from_title(): void {
		$product = $this->make_product(
			6,
			array( 'name' => 'گوشی موبایل اپل مدل iPhone 17 Pro | حافظه 256 گیگابایت' )
		);
		$GLOBALS['jaam_test']['postmeta'][6]['_terms_product_cat'] = array( 'mobile-phones' );

		$this->assertSame( 'آیفون ۱۷ پرو', ProductAdapter::display_name( $product ) );
	}

	public function test_display_caption_prefers_manual(): void {
		$product = $this->make_product( 7, array( 'name' => 'x' ) );
		update_post_meta( 7, '_jaam_caption', 'زیرعنوان دستی' );

		$this->assertSame( 'زیرعنوان دستی', ProductAdapter::display_caption( $product ) );
	}

	public function test_display_caption_builds_from_storage_and_ram(): void {
		$product = $this->make_product( 8, array( 'name' => 'x' ) );
		update_post_meta( 8, '_jaam_storage', '256' );
		update_post_meta( 8, '_jaam_ram', '8' );

		$this->assertSame( '۲۵۶ گیگابایت  |  رم ۸ گیگابایت', ProductAdapter::display_caption( $product ) );
	}

	/* ------------------------------------------------------- ایندکس خودکار */

	public function test_index_product_writes_helper_metas(): void {
		$this->make_product(
			9,
			array(
				'name'  => 'گوشی موبایل اپل مدل iPhone 17',
				'price' => '95000000',
			)
		);
		$GLOBALS['jaam_test']['postmeta'][9]['_terms_product_cat'] = array( 'اپل', 'mobile-phones' );

		$this->assertTrue( ProductAdapter::index_product( 9 ) );

		$this->assertSame( 'اپل', get_post_meta( 9, '_jaam_brand', true ) );
		$this->assertSame( '1', get_post_meta( 9, '_jaam_can_order', true ) );

		$index = (string) get_post_meta( 9, '_jaam_search_index', true );
		$this->assertStringContainsString( 'iphone', $index );
		// نرمال‌ساز «اپل» را به «apple» تبدیل می‌کند تا جستجوی دوزبانه یکسان یابد.
		$this->assertStringContainsString( 'apple', $index );
	}

	public function test_index_product_marks_out_of_stock(): void {
		$this->make_product( 10, array( 'name' => 'x', 'price' => '1000', 'in_stock' => false ) );

		ProductAdapter::index_product( 10 );

		$this->assertSame( '0', get_post_meta( 10, '_jaam_can_order', true ) );
	}

	/* --------------------------------------------------------------- adapt */

	public function test_adapt_returns_full_dto_structure(): void {
		$product = $this->make_product(
			11,
			array(
				'name'          => 'گوشی موبایل سامسونگ مدل Galaxy S24',
				'price'         => '85000000',
				'regular_price' => '90000000',
			)
		);

		$dto = ProductAdapter::adapt( $product );

		$this->assertSame( 11, $dto['id'] );
		$this->assertSame( 'buy', $dto['status'] );
		$this->assertTrue( $dto['can_order'] );
		$this->assertSame( 85000000.0, $dto['price'] );
		$this->assertTrue( $dto['on_sale'] );
		$this->assertTrue( $dto['in_stock'] );
		$this->assertIsString( $dto['url'] );
		$this->assertIsArray( $dto['spec_groups'] );
		$this->assertIsArray( $dto['colors'] );
		$this->assertArrayHasKey( 'short_name', $dto );
		$this->assertArrayHasKey( 'caption', $dto );
		$this->assertArrayHasKey( 'gallery', $dto );
		$this->assertArrayHasKey( 'date', $dto );
	}

	public function test_adapt_uses_fallback_image_when_no_thumbnail(): void {
		$product = $this->make_product( 12, array( 'name' => 'x', 'price' => '1000' ) );

		$dto = ProductAdapter::adapt( $product );

		$this->assertFalse( $dto['image']['original'] );
		$this->assertStringContainsString( '/assets/images/fallbacks/', $dto['image']['url'] );
	}

	public function test_adapt_resolves_relative_studio_image(): void {
		update_post_meta( 13, '_thumbnail_id', 77 );
		$GLOBALS['jaam_test']['attached_url'][77] = 'https://cdn.test/uploads/2026/01/phone.webp';

		$product = $this->make_product( 13, array( 'name' => 'x', 'price' => '1000' ) );
		$dto     = ProductAdapter::adapt( $product );

		$this->assertTrue( $dto['image']['original'] );
		$this->assertSame( 'https://cdn.test/uploads/2026/01/phone.webp', $dto['image']['url'] );
	}

	public function test_resolve_image_url_handles_relative_studio_paths(): void {
		$this->assertSame(
			JAAMSTORE_URI . '/assets/images/store/studio.webp',
			ProductAdapter::resolve_image_url( 'store/studio.webp' )
		);
		$this->assertSame(
			'https://x.test/a.webp',
			ProductAdapter::resolve_image_url( 'https://x.test/a.webp' )
		);
	}
}
