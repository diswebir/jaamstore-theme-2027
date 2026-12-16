<?php
/**
 * تست‌های مشخصات‌محور resolve_items سفارش (دور ۵ — سند فاز ۶ TASKS بند T3):
 * اقلام ≤۵۰، تعداد صحیح ۱..۲۰، فقط کالای قابل سفارش، کل رد می‌شود با پیام
 * واحد؛ سبد خالی در این مرحله رد نمی‌شود؛ جمع از قیمت زنده DTO.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Orders\OrderService;
use JaamStore\Rest\StateController;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class OrderResolveSpecTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		$GLOBALS['jaam_test_products'] = [];
		$this->reset_dto_cache();
		$this->seed_products();
	}

	private function reset_dto_cache(): void {
		if ( ! class_exists( StateController::class ) ) {
			return;
		}
		$prop = new \ReflectionProperty( StateController::class, 'dto_cache' );
		$prop->setAccessible( true );
		$prop->setValue( null, [] );
	}

	private function seed_products(): void {
		$products = [
			401 => new \JaamFakeWCProduct( [
				'id'            => 401,
				'name'          => 'آیفون ۱۵',
				'slug'          => 'iphone15',
				'price'         => '5000000',
				'regular_price' => '5000000',
			] ),
			402 => new \JaamFakeWCProduct( [
				'id'            => 402,
				'name'          => 'کالای استعلامی',
				'slug'          => 'inquiry-item',
				'price'         => '0',
				'regular_price' => '0',
			] ),
		];
		foreach ( $products as $id => $product ) {
			$GLOBALS['jaam_test_products'][ $id ] = $product;
			jaam_fake_add_post( $id, 'product', 'publish', (string) $product->get_slug(), 1700000000 + $id );
		}
	}

	public function test_valid_items_resolve_with_live_total(): void {
		$out = OrderService::resolve_items( [ [ 'id' => 401, 'quantity' => 2 ] ] );

		self::assertTrue( $out['ok'] );
		self::assertNull( $out['error'] );
		self::assertCount( 1, $out['items'] );
		self::assertSame( 401, $out['items'][0]['id'] );
		self::assertSame( 5000000.0, $out['items'][0]['price'] );
		self::assertSame( 2, $out['items'][0]['quantity'] );
		self::assertSame( 10000000.0, $out['total'] );
	}

	public function test_product_id_key_variant_is_accepted(): void {
		$out = OrderService::resolve_items( [ [ 'product_id' => 401, 'quantity' => '3' ] ] );

		self::assertTrue( $out['ok'] );
		self::assertSame( 3, $out['items'][0]['quantity'] );
		self::assertSame( 15000000.0, $out['total'] );
	}

	public function test_empty_cart_passes_resolution(): void {
		$out = OrderService::resolve_items( [] );

		self::assertTrue( $out['ok'] );
		self::assertSame( [], $out['items'] );
		self::assertSame( 0.0, $out['total'] );
	}

	public function test_invalid_inputs_fail_with_single_message(): void {
		$cases = [
			'not array'        => 'x',
			'null'             => null,
			'inquiry product'  => [ [ 'id' => 402, 'quantity' => 1 ] ],
			'nonexistent'      => [ [ 'id' => 999, 'quantity' => 1 ] ],
			'qty zero'         => [ [ 'id' => 401, 'quantity' => 0 ] ],
			'qty 21'           => [ [ 'id' => 401, 'quantity' => 21 ] ],
			'qty fractional'   => [ [ 'id' => 401, 'quantity' => 1.5 ] ],
			'qty missing'      => [ [ 'id' => 401 ] ],
			'qty non-numeric'  => [ [ 'id' => 401, 'quantity' => 'two' ] ],
			'entry not array'  => [ 'just-a-string' ],
		];
		foreach ( $cases as $label => $raw ) {
			$out = OrderService::resolve_items( $raw );
			self::assertFalse( $out['ok'], $label );
			self::assertSame( 'سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.', $out['error'], $label );
			self::assertSame( [], $out['items'], $label );
		}
	}

	public function test_more_than_50_items_rejected(): void {
		$items = [];
		for ( $i = 0; $i < 51; $i++ ) {
			$items[] = [ 'id' => 401, 'quantity' => 1 ];
		}

		$out = OrderService::resolve_items( $items );

		self::assertFalse( $out['ok'] );
		self::assertSame( 'سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.', $out['error'] );
	}

	public function test_many_valid_items_sum_total(): void {
		$items = [];
		for ( $i = 0; $i < 50; $i++ ) {
			$items[] = [ 'id' => 401, 'quantity' => 1 ];
		}

		$out = OrderService::resolve_items( $items );

		self::assertTrue( $out['ok'] );
		self::assertCount( 50, $out['items'] );
		self::assertSame( 250000000.0, $out['total'] );
	}
}
