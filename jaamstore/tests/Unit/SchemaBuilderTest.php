<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Seo\SchemaBuilder;
use PHPUnit\Framework\TestCase;

/**
 * اسکیماهای JSON-LD (فاز ۸ گام ۱): بسازهای خالص Product/FAQ/Breadcrumb.
 */
final class SchemaBuilderTest extends TestCase {

	public function test_product_schema_in_stock(): void {
		$schema = SchemaBuilder::product( [
			'name'        => 'آیفون ۱۷',
			'details'     => 'حافظه ۲۵۶ گیگ',
			'image'       => 'https://example.test/a.jpg',
			'brand'       => 'اپل',
			'sku'         => 'IP17-256',
			'price_toman' => 85000000,
			'in_stock'    => true,
		], 'https://example.test/product/iphone17' );

		self::assertSame( 'Product', $schema['@type'] );
		self::assertSame( 'اپل', $schema['brand']['name'] );
		self::assertSame( 'IP17-256', $schema['sku'] );
		self::assertSame( '850000000', $schema['offers']['price'] );
		self::assertSame( 'IRR', $schema['offers']['priceCurrency'] );
		self::assertStringEndsWith( 'InStock', $schema['offers']['availability'] );
		// JSON معتبر
		self::assertNotFalse( json_decode( (string) json_encode( $schema, JSON_UNESCAPED_UNICODE ), true ) );
	}

	public function test_product_description_falls_back_to_caption_when_details_is_array(): void {
		// details واقعی DTO آرایه ردیف‌هاست (ProductAdapter)؛ description باید از caption بیاید، نه cast آرایه به رشته.
		$schema = SchemaBuilder::product( [
			'name'        => 'آیفون ۱۷',
			'details'     => [ [ 'حافظه', '۲۵۶' ] ],
			'caption'     => 'کپشن محصول',
			'price_toman' => 100,
			'in_stock'    => true,
		], 'https://example.test/p' );

		self::assertSame( 'کپشن محصول', $schema['description'] );
	}

	public function test_product_schema_out_of_stock_and_no_brand(): void {
		$schema = SchemaBuilder::product( [
			'name'        => 'کالای ناموجود',
			'price_toman' => 100,
			'in_stock'    => false,
		], 'https://example.test/p' );

		self::assertStringEndsWith( 'OutOfStock', $schema['offers']['availability'] );
		self::assertArrayNotHasKey( 'brand', $schema );
		self::assertArrayNotHasKey( 'sku', $schema );
		self::assertArrayNotHasKey( 'image', $schema );
	}

	public function test_faq_schema_from_sections(): void {
		$schema = SchemaBuilder::faq( [
			[
				'title'     => 'خرید',
				'questions' => [
					[ 'q' => 'چطور سفارش بدهم؟', 'a' => 'از دکمه افزودن به سبد استفاده کنید.' ],
					[ 'q' => '', 'a' => 'ناقص' ],
				],
			],
		] );

		self::assertNotNull( $schema );
		self::assertSame( 'FAQPage', $schema['@type'] );
		self::assertCount( 1, $schema['mainEntity'] );
		self::assertSame( 'چطور سفارش بدهم؟', $schema['mainEntity'][0]['name'] );
		self::assertSame( 'Answer', $schema['mainEntity'][0]['acceptedAnswer']['@type'] );
	}

	public function test_faq_schema_empty_returns_null(): void {
		self::assertNull( SchemaBuilder::faq( [] ) );
		self::assertNull( SchemaBuilder::faq( [ [ 'questions' => [ [ 'q' => 'س', 'a' => '' ] ] ] ] ) );
	}

	public function test_breadcrumb_positions(): void {
		$schema = SchemaBuilder::breadcrumb( [
			[ 'name' => 'خانه', 'url' => 'https://example.test/' ],
			[ 'name' => 'موبایل', 'url' => 'https://example.test/cat/mobile' ],
			[ 'name' => 'آیفون ۱۷', 'url' => '' ],
		] );

		self::assertSame( 'BreadcrumbList', $schema['@type'] );
		self::assertSame( [ 1, 2, 3 ], array_column( $schema['itemListElement'], 'position' ) );
		self::assertSame( 'آیفون ۱۷', $schema['itemListElement'][2]['name'] );
		self::assertArrayNotHasKey( 'item', $schema['itemListElement'][2] );
	}
}
