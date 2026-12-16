<?php
/**
 * تست‌های واحد جدول و کوکی نشست (فاز ۶).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\State\SessionStore;
use PHPUnit\Framework\TestCase;

final class SessionStoreTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
		$_COOKIE = array();
	}

	protected function tearDown(): void {
		$_COOKIE = array();
	}

	public function test_save_and_get_roundtrip_with_dedup(): void {
		$saved = SessionStore::save(
			array(
				'favorites' => array( 5, 5, 7, 0, -1 ),
				'compare'   => array( 3 ),
				'cart'      => array(
					array(
						'id'       => 9,
						'quantity' => 3,
					),
				),
			)
		);

		$this->assertSame( array( 5, 7 ), $saved['favorites'] );
		$this->assertSame( array( 3 ), $saved['compare'] );
		$this->assertSame(
			array(
				array(
					'id'       => 9,
					'quantity' => 3,
				),
			),
			$saved['cart']
		);

		// خواندن واقعی از «جدول» پس از پاک‌سازی کش (کوکی حفظ می‌شود).
		$session_id = SessionStore::session_id();
		SessionStore::reset();
		$_COOKIE[ SessionStore::COOKIE ] = $session_id;
		$fresh = SessionStore::get();

		$this->assertSame( $saved, $fresh );
		$this->assertNotEmpty( $GLOBALS['jaam_test']['sessions'], 'ردیف جدول باید نوشته شود.' );
		$this->assertArrayHasKey( $session_id, $GLOBALS['jaam_test']['sessions'] );
	}

	public function test_caps_truncate_on_save(): void {
		$favorites = range( 1, 150 );
		$compare   = range( 1, 6 );
		$cart      = array();
		for ( $i = 1; $i <= 60; $i++ ) {
			$cart[] = array(
				'id'       => $i,
				'quantity' => 99,
			);
		}

		$clean = SessionStore::save(
			array(
				'favorites' => $favorites,
				'compare'   => $compare,
				'cart'      => $cart,
			)
		);

		$this->assertCount( SessionStore::MAX_FAVORITES, $clean['favorites'] );
		$this->assertSame( range( 1, 100 ), $clean['favorites'] );
		$this->assertCount( SessionStore::MAX_COMPARE, $clean['compare'] );
		$this->assertCount( SessionStore::MAX_CART_LINES, $clean['cart'] );
		$this->assertSame( SessionStore::MAX_QTY, $clean['cart'][0]['quantity'], 'سقف تعداد ردیف باید ۲۰ باشد.' );
	}

	public function test_cart_quantity_clamped_between_1_and_20(): void {
		$clean = SessionStore::save(
			array(
				'cart' => array(
					array(
						'id'       => 1,
						'quantity' => 0,
					),
					array(
						'id'       => 2,
						'quantity' => 25,
					),
				),
			)
		);

		$this->assertSame( 1, $clean['cart'][0]['quantity'] );
		$this->assertSame( 20, $clean['cart'][1]['quantity'] );
	}

	public function test_cookie_params_flags(): void {
		$session = SessionStore::session_id();
		$params  = SessionStore::cookie_params();

		$this->assertSame( SessionStore::COOKIE, $params['name'] );
		$this->assertSame( $session, $params['value'] );
		$this->assertTrue( $params['httponly'] );
		$this->assertSame( 'Lax', $params['samesite'] );
		$this->assertSame( '/', $params['path'] );
		$this->assertGreaterThan( time() + 89 * DAY_IN_SECONDS, $params['expires'] );
		$this->assertLessThanOrEqual( time() + 90 * DAY_IN_SECONDS, $params['expires'] );
	}

	public function test_valid_cookie_is_reused_and_invalid_replaced(): void {
		$_COOKIE[ SessionStore::COOKIE ] = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';
		$this->assertSame( 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6', SessionStore::session_id() );

		SessionStore::reset();
		$_COOKIE[ SessionStore::COOKIE ] = 'not-a-valid-session!';
		$replaced                        = SessionStore::session_id();

		$this->assertMatchesRegularExpression( '/^[a-f0-9]{32}$/', $replaced );
		$this->assertNotSame( 'not-a-valid-session!', $replaced );
	}

	public function test_logged_in_user_id_is_bound_on_save(): void {
		$GLOBALS['jaam_test']['current_user'] = 42;
		SessionStore::save( array( 'compare' => array( 1 ) ) );

		$id      = SessionStore::session_id();
		$session = $GLOBALS['jaam_test']['sessions'][ $id ];

		$this->assertSame( '42', $session['user_id'] );
	}

	public function test_ensure_table_is_idempotent(): void {
		SessionStore::install();
		$version = get_option( 'jaam_sessions_db_version' );
		$this->assertSame( SessionStore::SCHEMA_VERSION, $version );

		// فراخوانی مجدد بدون خطا و بدون تغییر.
		SessionStore::install();
		$this->assertSame( $version, get_option( 'jaam_sessions_db_version' ) );
	}

	public function test_empty_get_returns_normalized_shape(): void {
		$state = SessionStore::get();

		$this->assertSame( array(), $state['favorites'] );
		$this->assertSame( array(), $state['compare'] );
		$this->assertSame( array(), $state['cart'] );
	}
}
