<?php
/**
 * تست‌های واحد REST سفارش (فاز ۶).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\REST\OrdersEndpoint;
use JaamStore\Setup\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrdersEndpointTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
		$_COOKIE = array();
	}

	protected function tearDown(): void {
		$_COOKIE = array();
	}

	/** ساخت محصول قابل‌سفارش. */
	private function buyable( int $id, float $price = 100000 ): \WC_Product {
		$product = new \WC_Product( $id );
		$product->set_name( 'کالا ' . $id );
		$product->set_price( (string) $price );
		$GLOBALS['jaam_test']['wc_products'][ $id ] = $product;

		return $product;
	}

	/** درخواست POST استاندارد. */
	private function post( array $body ): \WP_REST_Request {
		$request = new \WP_REST_Request();
		$request->set_json_params( $body );

		return $request;
	}

	public function test_valid_request_creates_wc_order_with_tracking(): void {
		$this->buyable( 5 );

		$response = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '09121234567',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'items'   => array(
						array(
							'id'       => 5,
							'quantity' => 2,
						),
					),
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$code = $response->get_data()['code'];
		$this->assertMatchesRegularExpression( '/^JM\d{7}[A-F0-9]{4}$/', $code );

		$order = OrdersEndpoint::find_by_tracking( $code );
		$this->assertNotFalse( $order );
		$this->assertSame( OrderStatus::SLUG, 'wc-' . $order->get_status() );
		$this->assertSame( '09121234567', $order->get_billing_phone() );
		$this->assertSame( 200000.0, $order->get_total(), 'قیمت لحظهٔ ثبت × تعداد.' );
	}

	public function test_invalid_phone_rejected_with_persian_message(): void {
		$this->buyable( 6 );

		$response = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '12345',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'items'   => array(
						array(
							'id'       => 6,
							'quantity' => 1,
						),
					),
				)
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( 'موبایل', $response->get_data()['error'] );
		$this->assertSame( array(), $GLOBALS['jaam_test']['orders'], 'سفارشی نباید ساخته شود.' );
	}

	public function test_persian_digits_phone_is_normalized(): void {
		$this->buyable( 7 );

		$response = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '۰۹۱۲۱۲۳۴۵۶۷',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'items'   => array(
						array(
							'id'       => 7,
							'quantity' => 1,
						),
					),
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$order = OrdersEndpoint::find_by_tracking( $response->get_data()['code'] );
		$this->assertSame( '09121234567', $order->get_billing_phone() );
	}

	public function test_short_name_or_address_rejected(): void {
		$this->buyable( 8 );

		$response = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'ع',
					'phone'   => '09121234567',
					'address' => 'کوتاه',
					'items'   => array(
						array(
							'id'       => 8,
							'quantity' => 1,
						),
					),
				)
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array(), $GLOBALS['jaam_test']['orders'] );
	}

	public function test_unstocked_or_unknown_product_rejected(): void {
		// محصول ناموجود.
		$out = new \WC_Product( 9 );
		$out->set_name( 'ناموجود' );
		$out->set_price( '1000' );
		$out->set_stock_status( 'outofstock' );
		$GLOBALS['jaam_test']['wc_products'][9] = $out;

		$response = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '09121234567',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'items'   => array(
						array(
							'id'       => 9,
							'quantity' => 1,
						),
					),
				)
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array(), $GLOBALS['jaam_test']['orders'] );

		// شناسهٔ ناشناس.
		$response = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '09121234567',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'items'   => array(
						array(
							'id'       => 424242,
							'quantity' => 1,
						),
					),
				)
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array(), $GLOBALS['jaam_test']['orders'] );
	}

	public function test_empty_items_rejected(): void {
		$response = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '09121234567',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'items'   => array(),
				)
			)
		);

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_online_mode_returns_payment_url(): void {
		OptionsSchema::update( array( 'orders' => array( 'mode' => 'online' ) ) );
		$GLOBALS['jaam_test']['gateways'] = array( 'bpay' => 'درگاه بانکی' );
		$this->buyable( 11 );

		$response = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '09121234567',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'gateway' => 'bpay',
					'items'   => array(
						array(
							'id'       => 11,
							'quantity' => 1,
						),
					),
				)
			)
		);

		$data = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayHasKey( 'payment_url', $data );
		$this->assertStringContainsString( 'order-pay', $data['payment_url'] );

		$order = OrdersEndpoint::find_by_tracking( $data['code'] );
		$this->assertSame( 'pending', $order->get_status() );
		$this->assertSame( 'bpay', $order->get_payment_method() );
	}

	public function test_online_mode_without_gateway_fails(): void {
		OptionsSchema::update( array( 'orders' => array( 'mode' => 'online' ) ) );
		$this->buyable( 12 );

		$response = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '09121234567',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'items'   => array(
						array(
							'id'       => 12,
							'quantity' => 1,
						),
					),
				)
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( 'درگاه', $response->get_data()['error'] );
		$this->assertSame( array(), $GLOBALS['jaam_test']['orders'] );
	}

	public function test_tracking_lookup_requires_matching_phone(): void {
		$this->buyable( 13 );
		$created = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '09121234567',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'items'   => array(
						array(
							'id'       => 13,
							'quantity' => 1,
						),
					),
				)
			)
		);
		$code = $created->get_data()['code'];

		// موبایل غلط → ۴۰۴.
		$request = new \WP_REST_Request();
		$request->set_param( 'code', $code );
		$request->set_param( 'phone', '09999999999' );
		$wrong = OrdersEndpoint::handle_get( $request );
		$this->assertSame( 404, $wrong->get_status() );

		// کد غلط → ۴۰۴.
		$request = new \WP_REST_Request();
		$request->set_param( 'code', 'JM0000000ZZZZ' );
		$request->set_param( 'phone', '09121234567' );
		$missing = OrdersEndpoint::handle_get( $request );
		$this->assertSame( 404, $missing->get_status() );

		// ورودی ناقص → ۴۰۰.
		$request = new \WP_REST_Request();
		$request->set_param( 'code', $code );
		$bad = OrdersEndpoint::handle_get( $request );
		$this->assertSame( 400, $bad->get_status() );

		// تطبیق درست → وضعیت زنده.
		$request = new \WP_REST_Request();
		$request->set_param( 'code', $code );
		$request->set_param( 'phone', '09121234567' );
		$ok = OrdersEndpoint::handle_get( $request );
		$this->assertSame( 200, $ok->get_status() );
		$order = $ok->get_data()['order'];
		$this->assertSame( $code, $order['code'] );
		$this->assertSame( OrderStatus::LABEL, $order['status'] );
		$this->assertNotSame( '', $order['date_fa'], 'تاریخ شمسی باید پر شود.' );
		$this->assertStringContainsString( '۱۴', $order['date_fa'] );
	}

	public function test_admin_status_change_is_visible_in_lookup(): void {
		$this->buyable( 14 );
		$created = OrdersEndpoint::handle_post(
			$this->post(
				array(
					'name'    => 'علی رضایی',
					'phone'   => '09121234567',
					'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
					'items'   => array(
						array(
							'id'       => 14,
							'quantity' => 1,
						),
					),
				)
			)
		);
		$code  = $created->get_data()['code'];
		$order = OrdersEndpoint::find_by_tracking( $code );

		// ادمین وضعیت را عوض می‌کند.
		$order->update_status( 'completed' );
		$order->save();

		$request = new \WP_REST_Request();
		$request->set_param( 'code', $code );
		$request->set_param( 'phone', '09121234567' );
		$ok = OrdersEndpoint::handle_get( $request );

		$this->assertSame( 'تکمیل‌شده', $ok->get_data()['order']['status'] );
	}

	public function test_tracking_code_uniqueness(): void {
		$first  = OrdersEndpoint::tracking_code();
		$second = OrdersEndpoint::tracking_code();

		$this->assertMatchesRegularExpression( '/^JM\d{7}[A-F0-9]{4}$/', $first );
		$this->assertNotSame( $first, $second );
	}
}
