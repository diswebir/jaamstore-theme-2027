<?php
/**
 * تست اعلام سازگاری ووکامرس: HPOS و بلاک‌های سبد/تسویه روی
 * before_woocommerce_init با FeaturesUtil اعلام می‌شوند. این اعلام از
 * قالب به افزونه مکمل jaamstore-orders منتقل شده است (قالب نباید هوک را
 * ثبت کند؛ FeaturesUtil::declare_compatibility باید با فایل افزونه صدا
 * شود، چون ووکامرس مالکیت اعلام را با فایل فراخواننده تطبیق می‌دهد).
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\WooCommerce\Utilities {

	if ( ! \class_exists( FeaturesUtil::class, false ) ) {
		/** FeaturesUtil جعلی برای ثبت اعلام‌های سازگاری. */
		class FeaturesUtil {
			/** @var array<string,array{0:string,1:bool}> */
			public static $declared = [];

			public static function declare_compatibility( string $feature, string $file, bool $compatible = true ): void {
				self::$declared[ $feature ] = [ $file, $compatible ];
			}
		}
	}
}

namespace JaamStore\Tests\Integration {

	use JaamStore\Bootstrap;
	use PHPUnit\Framework\TestCase;

	require_once __DIR__ . '/FakeWordPress.php';

	final class WcCompatibilityTest extends TestCase {

		protected function setUp(): void {
			parent::setUp();
			jaam_fake_reset_state();
			unset( $GLOBALS['jaam_fake_hooks'] );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::$declared = [];
		}

		public function test_compatibility_declared_on_woocommerce_init(): void {
			// افزونه مکمل اعلام سازگاری را ثبت می‌کند؛ قالب نباید ثبت کند.
			if ( ! function_exists( 'jaamstore_orders_declare_compatibility' ) ) {
				require_once dirname( __DIR__, 3 ) . '/jaamstore-orders/jaamstore-orders.php';
			} else {
				add_action( 'before_woocommerce_init', 'jaamstore_orders_declare_compatibility' );
			}

			Bootstrap::init();

			$callbacks = $GLOBALS['jaam_fake_hooks']['actions']['before_woocommerce_init'] ?? [];
			self::assertNotEmpty( $callbacks, 'هوک before_woocommerce_init ثبت شده باشد' );
			foreach ( $callbacks as $cb ) {
				call_user_func( $cb );
			}

			$declared = \Automattic\WooCommerce\Utilities\FeaturesUtil::$declared;
			self::assertArrayHasKey( 'custom_order_tables', $declared );
			self::assertArrayHasKey( 'cart_checkout_blocks', $declared );
			self::assertTrue( $declared['custom_order_tables'][1], 'سازگاری HPOS فعال اعلام شود' );
			self::assertTrue( $declared['cart_checkout_blocks'][1] );
			self::assertStringEndsWith( 'jaamstore-orders.php', $declared['custom_order_tables'][0] );
		}
	}
}
