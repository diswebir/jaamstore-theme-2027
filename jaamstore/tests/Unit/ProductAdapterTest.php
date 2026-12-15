<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\AttributeMapper;
use JaamStore\Catalog\ProductAdapter;
use PHPUnit\Framework\TestCase;

/**
 * محصول جعلی هم‌قرارداد با WC_Product برای تست to_dto/index_product_by_id.
 * فقط متدهایی که آداپتر صدا می‌زند پیاده شده‌اند.
 */
final class FakeProduct {

	/** @var array<string,mixed> */
	private array $data;

	public function __construct( array $data = [] ) {
		$this->data = array_merge( [
			'id' => 1,
			'name' => 'iPhone 15 Pro',
			'slug' => 'iphone-15-pro',
			'sku' => 'IP15P',
			'type' => 'simple',
			'price' => '100000',
			'regular_price' => '100000',
			'sale_price' => '',
			'in_stock' => true,
			'attributes' => [],
			'category_ids' => [],
			'children' => [],
			'variations' => [],
			'parent_id' => 0,
			'on_sale' => false,
			'featured' => false,
		], $data );
	}

	public function get_id() { return $this->data['id']; }
	public function get_name() { return $this->data['name']; }
	public function get_slug() { return $this->data['slug']; }
	public function get_sku() { return $this->data['sku']; }
	public function get_permalink() { return 'https://example.com/product/' . $this->data['id']; }
	public function get_category_ids() { return $this->data['category_ids']; }
	public function get_attributes() { return $this->data['attributes']; }
	public function is_type( $type ) { return $this->data['type'] === $type; }
	public function get_price() { return $this->data['price']; }
	public function get_regular_price() { return $this->data['regular_price']; }
	public function get_sale_price() { return $this->data['sale_price']; }
	public function is_in_stock() { return $this->data['in_stock']; }
	public function get_stock_status() { return $this->data['in_stock'] ? 'instock' : 'outofstock'; }
	public function get_image_id() { return 0; }
	public function is_featured() { return $this->data['featured']; }
	public function is_on_sale() { return $this->data['on_sale']; }
	public function get_parent_id() { return $this->data['parent_id']; }
	public function get_children() { return $this->data['children']; }
	public function get_available_variations() { return $this->data['variations']; }
}

/**
 * تست‌های ProductAdapter — ماتریس can_order، تبدیل ریال به تومان، قیمت متغیر
 * موجود، ترکیب search_index و reindex والد هنگام ذخیره متغیر.
 */
final class ProductAdapterTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['jaam_test_meta'] = [];
		$GLOBALS['jaam_test_products'] = [];
	}

	private function dto_options(): array {
		return [
			'attribute_map' => [],
			'spec_groups' => AttributeMapper::default_spec_groups(),
			'currency' => 'IRR',
		];
	}

	private function iphone( array $overrides = [] ): FakeProduct {
		return new FakeProduct( array_merge( [
			'id' => 11,
			'attributes' => [
				[ 'name' => 'برند', 'taxonomy' => 'pa_brand', 'terms' => [ 'اپل' ] ],
				[ 'name' => 'حافظه داخلی', 'taxonomy' => '', 'terms' => [ '256 گیگابایت' ] ],
				[ 'name' => 'حافظه رم', 'taxonomy' => '', 'terms' => [ '8 گیگابایت' ] ],
				[ 'name' => 'رنگ', 'taxonomy' => 'pa_color', 'terms' => [ 'مشکی' ] ],
			],
		], $overrides ) );
	}

	public function test_simple_product_dto_core_fields(): void {
		$dto = ProductAdapter::to_dto( $this->iphone(), $this->dto_options() );

		self::assertSame( 11, $dto['id'] );
		self::assertSame( 'اپل', $dto['brand'] );
		self::assertSame( '256', $dto['storage'] );
		self::assertSame( '8', $dto['ram'] );
		// قیمت خام ریالی (۱۰۰٬۰۰۰) در DTO تومان است (۱۰٬۰۰۰).
		self::assertEquals( 10000.0, $dto['price'] );
		self::assertEquals( 10000.0, $dto['price_toman'] );
		self::assertTrue( $dto['can_order'] );
		self::assertTrue( $dto['in_stock'] );
		self::assertSame( '۱۰٬۰۰۰ تومان', $dto['price_label'] );
		self::assertSame( 'آیفون ۱۵ پرو', $dto['short_name'] );
		self::assertSame( '۲۵۶ گیگابایت  |  رم ۸ گیگابایت', $dto['caption'] );
		self::assertSame( [ [ '#242630', 'مشکی' ] ], $dto['colors'] );
		// ایندکس جستجو نام/برند/مقادیر ویژگی‌ها را دربرمی‌گیرد (قرارداد فاز ۰ بخش ۴.۴).
		self::assertStringContainsString( 'iphone', $dto['search_index'] );
		self::assertStringContainsString( 'مشکی', $dto['search_index'] );
		self::assertStringContainsString( '256', $dto['search_index'] );
	}

	public function test_can_order_matrix_inquiry_and_out_of_stock(): void {
		$no_price = ProductAdapter::to_dto( $this->iphone( [ 'id' => 12, 'price' => '', 'regular_price' => '' ] ), $this->dto_options() );
		self::assertFalse( $no_price['can_order'] );
		self::assertSame( 'استعلام قیمت', $no_price['price_label'] );

		$out = ProductAdapter::to_dto( $this->iphone( [ 'id' => 13, 'in_stock' => false ] ), $this->dto_options() );
		self::assertFalse( $out['can_order'] );
		self::assertSame( 'ناموجود', $out['price_label'] );

		// اجبار متاباکسی: حتی با قیمت و موجودی، استعلام تلفنی است.
		update_post_meta( 14, '_jaam_price_mode', 'force_inquiry' );
		$forced = ProductAdapter::to_dto( $this->iphone( [ 'id' => 14 ] ), $this->dto_options() );
		self::assertTrue( $forced['force_inquiry'] );
		self::assertFalse( $forced['can_order'] );
		self::assertSame( 'استعلام قیمت', $forced['price_label'] );
	}

	public function test_manual_metas_override_and_fill_warranty_custom_specs(): void {
		update_post_meta( 15, '_jaam_short_name', 'نام دستی کارت' );
		update_post_meta( 15, '_jaam_caption', 'کپشن دستی' );
		update_post_meta( 15, '_jaam_warranty', 'گارانتی ۱۸ ماهه' );
		update_post_meta( 15, '_jaam_in_box', 'کابل USB-C' );
		update_post_meta( 15, '_jaam_custom_specs', [
			[ 'group' => 'سایر مشخصات', 'key' => 'وزن', 'value' => '180 گرم' ],
		] );

		$dto = ProductAdapter::to_dto( $this->iphone( [ 'id' => 15 ] ), $this->dto_options() );
		self::assertSame( 'نام دستی کارت', $dto['short_name'] );
		self::assertSame( 'کپشن دستی', $dto['caption'] );
		self::assertSame( 'گارانتی ۱۸ ماهه', $dto['warranty'] );
		self::assertSame( 'کابل USB-C', $dto['in_box'] );
		self::assertSame( '180 گرم', $dto['specs']['وزن'] );
		self::assertStringContainsString( '180', $dto['search_index'] );
	}

	public function test_storage_one_tb_attribute_normalizes_to_1024(): void {
		$product = $this->iphone( [
			'id' => 16,
			'attributes' => [
				[ 'name' => 'حافظه داخلی', 'taxonomy' => '', 'terms' => [ '۱ ترابایت' ] ],
			],
		] );
		$dto = ProductAdapter::to_dto( $product, $this->dto_options() );
		self::assertSame( '1024', $dto['storage'] );
		self::assertSame( '۱ ترابایت', $dto['caption'] );
	}

	public function test_variable_price_is_lowest_in_stock_variation_and_on_sale(): void {
		$GLOBALS['jaam_test_products'] = [
			101 => new FakeProduct( [ 'id' => 101, 'price' => '500000', 'in_stock' => false ] ),
			102 => new FakeProduct( [ 'id' => 102, 'price' => '800000', 'in_stock' => true ] ),
			103 => new FakeProduct( [ 'id' => 103, 'price' => '700000', 'in_stock' => true ] ),
		];
		$parent = new FakeProduct( [
			'id' => 200,
			'type' => 'variable',
			'price' => '',
			'regular_price' => '',
			'sale_price' => '',
			'children' => [ 101, 102, 103 ],
			'on_sale' => true,
			'attributes' => [
				[ 'name' => 'برند', 'taxonomy' => 'pa_brand', 'terms' => [ 'سامسونگ' ] ],
			],
		] );
		$GLOBALS['jaam_test_products'][200] = $parent;

		$dto = ProductAdapter::to_dto( $parent, $this->dto_options() );
		// ارزان‌ترین متغیر ناموجود (۵۰٬۰۰۰ تومان) کنار گذاشته می‌شود؛ پایه = ۷۰٬۰۰۰ تومان.
		self::assertEquals( 70000.0, $dto['price'] );
		self::assertTrue( $dto['on_sale'] );
		self::assertTrue( $dto['can_order'] );
	}

	public function test_indexing_a_variation_reindexes_its_parent(): void {
		$GLOBALS['jaam_test_products'] = [
			200 => new FakeProduct( [
				'id' => 200,
				'type' => 'variable',
				'price' => '',
				'regular_price' => '',
				'attributes' => [
					[ 'name' => 'برند', 'taxonomy' => 'pa_brand', 'terms' => [ 'سامسونگ' ] ],
				],
			] ),
			102 => new FakeProduct( [ 'id' => 102, 'price' => '800000', 'parent_id' => 200 ] ),
		];

		$dto = ProductAdapter::index_product_by_id( 102 );
		self::assertIsArray( $dto );
		self::assertSame( 200, $dto['id'] );
		self::assertSame( 'سامسونگ', get_post_meta( 200, '_jaam_brand', true ) );
		self::assertSame( '', get_post_meta( 102, '_jaam_brand', true ) );
	}
}
