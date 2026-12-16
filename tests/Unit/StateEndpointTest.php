<?php
/**
 * تست‌های واحد REST وضعیت (فاز ۶).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\REST\StateEndpoint;
use JaamStore\State\SessionStore;
use PHPUnit\Framework\TestCase;

final class StateEndpointTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
		$_COOKIE = array();
	}

	protected function tearDown(): void {
		$_COOKIE = array();
	}

	/** ساخت محصول تستی. */
	private function product( int $id, float $price, string $name = 'کالا' ): \WC_Product {
		$product = new \WC_Product( $id );
		$product->set_name( $name );
		$product->set_price( (string) $price );

		return $product;
	}

	public function test_routes_registered_with_public_access(): void {
		StateEndpoint::routes();

		$route = $GLOBALS['jaam_test']['rest_routes']['jaamstore/v1/state'] ?? null;

		$this->assertIsArray( $route );
		$methods = array_column( $route, 'methods' );
		$this->assertContains( 'GET', $methods );
		$this->assertContains( 'POST', $methods );
		foreach ( $route as $entry ) {
			$this->assertSame( '__return_true', $entry['permission_callback'] );
		}
	}

	public function test_get_hydrates_live_price_from_wc(): void {
		$GLOBALS['jaam_test']['wc_products'][11] = $this->product( 11, 100000, 'گلکسی' );
		SessionStore::save( array( 'favorites' => array( 11 ) ) );

		$response = StateEndpoint::handle_get();
		$this->assertSame( 10000.0, $response['data']['favorites'][0]['price'], 'قیمت به تومان (÷۱۰) برمی‌گردد.' );

		// تغییر قیمت در پیشخوان → همان لحظه در GET.
		$changed = $this->product( 11, 250000, 'گلکسی' );
		$GLOBALS['jaam_test']['wc_products'][11] = $changed;

		$response = StateEndpoint::handle_get();
		$this->assertSame( 25000.0, $response['data']['favorites'][0]['price'] );
	}

	public function test_get_skips_deleted_products(): void {
		$GLOBALS['jaam_test']['wc_products'][21] = $this->product( 21, 50000 );
		SessionStore::save(
			array(
				'favorites' => array( 21, 999 ),
				'compare'   => array( 999 ),
			)
		);

		$response = StateEndpoint::handle_get();

		$this->assertCount( 1, $response['data']['favorites'] );
		$this->assertSame( 21, $response['data']['favorites'][0]['id'] );
		$this->assertSame( array(), $response['data']['compare'] );
	}

	public function test_post_saves_ids_and_returns_ok(): void {
		$GLOBALS['jaam_test']['wc_products'][31] = $this->product( 31, 77000 );

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'favorites' => array( 31 ),
				'compare'   => array( '31' ),
				'cart'      => array(
					array(
						'id'       => 31,
						'quantity' => 2,
					),
				),
			)
		);

		$response = StateEndpoint::handle_post( $request );

		$this->assertTrue( $response['ok'] );
		$this->assertCount( 1, $response['data']['favorites'] );
		$this->assertSame( 2, $response['data']['cart'][0]['quantity'] );

		$stored = SessionStore::get();
		$this->assertSame( array( 31 ), $stored['favorites'] );
		$this->assertSame( array( 31 ), $stored['compare'] );
	}

	public function test_post_drops_invalid_entries_and_applies_caps(): void {
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'favorites' => array_merge( range( 1, 150 ), array( 'abc', -3, null ) ),
				'compare'   => range( 1, 9 ),
				'cart'      => array(
					array(
						'id'       => 7,
						'quantity' => 500,
					),
					array(
						'id'       => 'bad',
						'quantity' => 2,
					),
				),
			)
		);

		$response = StateEndpoint::handle_post( $request );
		$stored   = SessionStore::get();

		$this->assertCount( 100, $stored['favorites'] );
		$this->assertCount( 4, $stored['compare'] );
		$this->assertCount( 1, $stored['cart'] );
		$this->assertSame( 20, $stored['cart'][0]['quantity'] );
		$this->assertTrue( $response['ok'] );
	}

	public function test_cart_hydrates_product_dto(): void {
		$GLOBALS['jaam_test']['wc_products'][41] = $this->product( 41, 90000, 'آیفون' );
		SessionStore::save(
			array(
				'cart' => array(
					array(
						'id'       => 41,
						'quantity' => 3,
					),
				),
			)
		);

		$response = StateEndpoint::handle_get();
		$line     = $response['data']['cart'][0];

		$this->assertSame( 41, $line['id'] );
		$this->assertSame( 3, $line['quantity'] );
		$this->assertSame( 'آیفون', $line['product']['name'] );
		$this->assertSame( 9000.0, $line['product']['price'] );
	}
}
