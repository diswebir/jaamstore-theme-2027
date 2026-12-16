<?php
/**
 * تست واحد شکل‌دهنده‌های CatalogController (فاز ۴ گام ۱):
 * برش DTO محصول و دسته به فیلدهای سبک پنل جستجوی زنده.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Rest\CatalogController;
use PHPUnit\Framework\TestCase;

final class CatalogControllerTest extends TestCase {

	public function test_shape_product_keeps_only_live_search_fields(): void {
		$dto = [
			'id'          => 101,
			'name'        => 'iPhone 17 Pro آیفون ۱۷ پرو',
			'short_name'  => 'آیفون ۱۷ پرو',
			'caption'     => '256 گیگابایت · مشکی',
			'price'       => 90000000,
			'price_label' => '۹۰٬۰۰۰٬۰۰۰ تومان',
			'image'       => 'https://example.test/product.png',
			'url'         => 'https://example.test/product/iphone-17-pro/',
			'can_order'   => 1,
			'in_stock'    => 0,
			'sku'         => 'IP17P',
			'specs'       => [ [ 'name' => 'برند', 'value' => 'اپل' ] ],
		];

		$shaped = CatalogController::shape_product( $dto );

		self::assertSame(
			[ 'id', 'short_name', 'caption', 'price_label', 'image', 'url', 'can_order', 'in_stock' ],
			array_keys( $shaped )
		);
		self::assertSame( 101, $shaped['id'] );
		self::assertSame( 'آیفون ۱۷ پرو', $shaped['short_name'] );
		self::assertTrue( $shaped['can_order'] );
		self::assertFalse( $shaped['in_stock'] );
	}

	public function test_shape_product_falls_back_to_name_and_defaults(): void {
		$shaped = CatalogController::shape_product( [ 'id' => '7', 'name' => 'فقط نام' ] );

		self::assertSame( 7, $shaped['id'] );
		self::assertSame( 'فقط نام', $shaped['short_name'] );
		self::assertSame( '', $shaped['caption'] );
		self::assertSame( '', $shaped['price_label'] );
		self::assertSame( '', $shaped['image'] );
		self::assertSame( '', $shaped['url'] );
		self::assertFalse( $shaped['can_order'] );
		self::assertFalse( $shaped['in_stock'] );
	}

	public function test_shape_category(): void {
		$shaped = CatalogController::shape_category(
			[
				'name'  => 'گوشی اپل',
				'slug'  => 'apple-phones',
				'url'   => 'https://example.test/product-category/apple-phones/',
				'count' => '4',
				'extra' => 'حذف شود',
			]
		);

		self::assertSame(
			[
				'name'  => 'گوشی اپل',
				'slug'  => 'apple-phones',
				'url'   => 'https://example.test/product-category/apple-phones/',
				'count' => 4,
			],
			$shaped
		);
	}

	public function test_shape_category_defaults(): void {
		$shaped = CatalogController::shape_category( [] );

		self::assertSame( '', $shaped['name'] );
		self::assertSame( '', $shaped['slug'] );
		self::assertSame( '', $shaped['url'] );
		self::assertSame( 0, $shaped['count'] );
	}
}
