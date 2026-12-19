<?php
/**
 * تست یکپارچه فاز ۶ روی هارنس وردپرس جعلی:
 * چرخه ذخیره/بازیابی نشست با wpdb جعلی، هایدریت DTO زنده، resolve اقلام
 * سفارش و چسباندن کد پیگیری حالت آنلاین.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Orders\OrderService;
use JaamStore\Rest\StateController;
use JaamStore\Store\SessionStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

/** wpdb درون‌حافظه‌ای حداقلی برای SessionStore (prepare/replace/get_row). */
class JaamFakeSessionWpdb {
	public string $prefix = 'wp_';
	public string $charset = 'utf8mb4';
	/** @var array<string,array<string,mixed>> */
	public array $rows = [];
	private string $last_query = '';
	/** @var array<int,mixed> */
	private array $last_args = [];

	public function prepare( string $query, ...$args ): string {
		$value_args = array();
		$i          = 0;
		$query      = (string) preg_replace_callback(
			'/%[sdfi]/',
			static function ( $m ) use ( &$i, $args, &$value_args ) {
				$v = $args[ $i ] ?? '';
				$i++;
				if ( '%i' === $m[0] ) {
					return '`' . str_replace( '`', '``', (string) $v ) . '`';
				}
				$value_args[] = $v;
				return $m[0];
			},
			$query
		);
		$this->last_query = $query;
		$this->last_args  = $value_args;
		return $query;
	}

	public function get_row( string $query, $output = null ) {
		if ( false !== strpos( $query, 'WHERE user_id' ) ) {
			$user_id = (int) ( $this->last_args[0] ?? 0 );
			$found = null;
			foreach ( $this->rows as $row ) {
				if ( (int) $row['user_id'] === $user_id ) {
					if ( null === $found || (string) $row['updated_at'] > (string) $found['updated_at'] ) {
						$found = $row;
					}
				}
			}
			return $found;
		}
		$id = (string) ( $this->last_args[0] ?? '' );
		return $this->rows[ $id ] ?? null;
	}

	public function replace( string $table, array $data, $formats = null ): int {
		$this->rows[ (string) $data['id'] ] = $data;
		return 1;
	}

	/** DELETE ... WHERE updated_at < cutoff LIMIT n — فقط برای هرس نشست‌ها. */
	public function query( string $query ): int {
		if ( false === strpos( $query, 'DELETE' ) ) {
			return 0;
		}
		$cutoff = (string) ( $this->last_args[0] ?? '' );
		$limit  = 500;
		if ( 1 === preg_match( '/LIMIT\s+(\d+)/i', $query, $m ) ) {
			$limit = (int) $m[1];
		}
		$removed = 0;
		foreach ( array_keys( $this->rows ) as $id ) {
			if ( $removed >= $limit ) {
				break;
			}
			if ( (string) $this->rows[ $id ]['updated_at'] < $cutoff ) {
				unset( $this->rows[ $id ] );
				++$removed;
			}
		}
		return $removed;
	}
}

/** سفارش جعلی برای attach_tracking_code. */
class JaamFakeOrder {
	/** @var array<string,string> */
	public array $meta = [];

	public function get_meta( string $key ): string {
		return $this->meta[ $key ] ?? '';
	}

	public function update_meta_data( string $key, string $value ): void {
		$this->meta[ $key ] = $value;
	}

	public function save(): void {}
}

final class Phase6StateOrdersTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		$GLOBALS['wpdb'] = new JaamFakeSessionWpdb();
		unset( $_COOKIE[ SessionStore::COOKIE_NAME ] );
		$this->reset_dto_cache();
		$this->seed_products();
	}

	protected function tearDown(): void {
		unset( $_COOKIE[ SessionStore::COOKIE_NAME ], $GLOBALS['wpdb'], $GLOBALS['jaam_fake_orders'] );
		parent::tearDown();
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
			301 => new \JaamFakeWCProduct(
				[
					'id'    => 301,
					'name'  => 'آیفون ۱۵ پرو',
					'slug'  => 'iphone-15-pro',
					'price' => '12000000',
					'regular_price' => '12000000',
				]
			),
			302 => new \JaamFakeWCProduct(
				[
					'id'    => 302,
					'name'  => 'کالای استعلامی',
					'slug'  => 'inquiry-only',
					'price' => '0',
					'regular_price' => '0',
				]
			),
			303 => new \JaamFakeWCProduct(
				[
					'id'    => 303,
					'name'  => 'گلکسی S24',
					'slug'  => 'galaxy-s24',
					'price' => '9000000',
					'regular_price' => '9000000',
				]
			),
		];
		foreach ( $products as $id => $product ) {
			$GLOBALS['jaam_test_products'][ $id ] = $product;
			jaam_fake_add_post( $id, 'product', 'publish', (string) $product->get_slug(), 1700000000 + $id );
		}
	}

	public function test_session_save_load_cycle(): void {
		$id = SessionStore::new_id();
		$data = [
			'favorites' => [ 301 ],
			'compare'   => [ 303 ],
			'cart'      => [ [ 'id' => 301, 'quantity' => 2 ] ],
		];
		self::assertTrue( SessionStore::save( $id, $data ) );

		$_COOKIE[ SessionStore::COOKIE_NAME ] = $id;
		$loaded = SessionStore::load_for_request();
		self::assertSame( $id, $loaded['id'] );
		self::assertSame( $data, $loaded['data'] );
	}

	public function test_prune_expired_removes_only_old_sessions(): void {
		/** @var JaamFakeSessionWpdb $wpdb */
		$wpdb = $GLOBALS['wpdb'];
		$old_id = SessionStore::new_id();
		$new_id = SessionStore::new_id();
		$wpdb->replace( 'wp_jaam_sessions', [ 'id' => $old_id, 'user_id' => 0, 'data' => '[]', 'updated_at' => '2020-01-01 00:00:00' ] );
		$wpdb->replace( 'wp_jaam_sessions', [ 'id' => $new_id, 'user_id' => 0, 'data' => '[]', 'updated_at' => date( 'Y-m-d H:i:s' ) ] );

		$removed = SessionStore::prune_expired();

		self::assertSame( 1, $removed );
		self::assertArrayNotHasKey( $old_id, $wpdb->rows );
		self::assertArrayHasKey( $new_id, $wpdb->rows );
		// اجرای دوباره چیزی برای حذف ندارد.
		self::assertSame( 0, SessionStore::prune_expired() );
	}

	public function test_session_unknown_cookie_has_no_data(): void {
		$_COOKIE[ SessionStore::COOKIE_NAME ] = SessionStore::new_id();
		$loaded = SessionStore::load_for_request();
		self::assertNull( $loaded['data'] );
		self::assertTrue( SessionStore::is_valid_id( $loaded['id'] ) );
	}

	public function test_state_normalize_with_live_checks_and_hydrate(): void {
		$normalized = SessionStore::normalize_refs(
			[
				'favorites' => [ 301, 302, 999 ],
				'compare'   => [ 303 ],
				'cart'      => [
					[ 'id' => 301, 'quantity' => 3 ],
					[ 'id' => 302, 'quantity' => 1 ], // استعلامی ← حذف از سبد
				],
			],
			[ StateController::class, 'product_exists' ],
			[ StateController::class, 'product_can_order' ]
		);

		self::assertSame( [ 301, 302 ], $normalized['favorites'], 'علاقه‌مندی استعلامی مجاز است، ناموجود نه' );
		self::assertSame( [ [ 'id' => 301, 'quantity' => 3 ] ], $normalized['cart'] );

		$hydrated = StateController::hydrate( $normalized );
		self::assertCount( 2, $hydrated['favorites'] );
		self::assertSame( 12000000.0, (float) $hydrated['favorites'][0]['price'] );
		self::assertTrue( $hydrated['favorites'][0]['can_order'] );
		self::assertFalse( $hydrated['favorites'][1]['can_order'] );
		self::assertSame( 301, $hydrated['cart'][0]['product']['id'] );
		self::assertSame( 3, $hydrated['cart'][0]['quantity'] );
	}

	public function test_dto_for_unknown_product_is_null(): void {
		self::assertNull( StateController::dto_for_id( 999 ) );
		self::assertFalse( StateController::product_exists( 999 ) );
		self::assertTrue( StateController::product_exists( 301 ) );
	}

	public function test_resolve_items_ok_snapshots_live_prices(): void {
		$resolved = OrderService::resolve_items(
			[
				[ 'id' => 301, 'quantity' => 2 ],
				[ 'product_id' => 303, 'quantity' => 1 ],
			]
		);
		self::assertTrue( $resolved['ok'] );
		self::assertSame( 2 * 12000000.0 + 9000000.0, $resolved['total'] );
		self::assertSame( 'آیفون ۱۵ پرو', $resolved['items'][0]['name'] );
		self::assertSame( 12000000.0, $resolved['items'][0]['price'] );
	}

	public function test_resolve_items_rejects_bad_entries(): void {
		$expect_fail = static function ( $items ): void {
			$resolved = OrderService::resolve_items( $items );
			self::assertFalse( $resolved['ok'] );
			self::assertStringContainsString( 'سبد خرید را بازبینی کنید', (string) $resolved['error'] );
		};

		$expect_fail( [ [ 'id' => 301, 'quantity' => 21 ] ] );
		$expect_fail( [ [ 'id' => 301, 'quantity' => 0 ] ] );
		$expect_fail( [ [ 'id' => 999, 'quantity' => 1 ] ] );
		$expect_fail( [ [ 'id' => 302, 'quantity' => 1 ] ] ); // قابل سفارش نیست
		$expect_fail( array_fill( 0, 51, [ 'id' => 301, 'quantity' => 1 ] ) );
		$expect_fail( 'nope' );
	}

	public function test_resolve_items_empty_cart_is_ok_but_empty(): void {
		$resolved = OrderService::resolve_items( [] );
		self::assertTrue( $resolved['ok'] );
		self::assertSame( [], $resolved['items'] );
		self::assertSame( 0.0, $resolved['total'] );
	}

	public function test_attach_tracking_code_only_when_missing(): void {
		$GLOBALS['jaam_fake_orders'] = [
			501 => new JaamFakeOrder(),
			502 => ( function (): JaamFakeOrder {
				$order = new JaamFakeOrder();
				$order->meta['_jaam_tracking_code'] = 'JM1234567ABCD';
				return $order;
			} )(),
		];

		OrderService::attach_tracking_code( 501 );
		self::assertMatchesRegularExpression(
			'/^JM\d{7}[0-9A-F]{4}$/',
			$GLOBALS['jaam_fake_orders'][501]->get_meta( '_jaam_tracking_code' )
		);

		OrderService::attach_tracking_code( 502 );
		self::assertSame( 'JM1234567ABCD', $GLOBALS['jaam_fake_orders'][502]->get_meta( '_jaam_tracking_code' ) );
	}
}
