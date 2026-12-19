<?php
/**
 * تست ستون‌های سفارش پیشخوان (محور ۱ آماده‌سازی تولید):
 * هوک رندر سلول کلاسیک باید manage_shop_order_posts_custom_column باشد
 * (هسته این هوک را فایر می‌کند؛ manage_edit-shop_order_custom_column هرگز
 * فایر نمی‌شود)، ستون‌ها بعد از order_number بیایند و جستجوی JM/موبایل در
 * هر دو ذخیره‌ساز کلاسیک و HPOS با فیلترهای ووکامرس کار کند.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Admin\Orders\OrderAdminColumns;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

if ( ! class_exists( __NAMESPACE__ . '\\JaamFakeColumnOrder', false ) ) {
	/** سفارش جعلی حداقلی برای رندر سلول ستون‌ها. */
	class JaamFakeColumnOrder {
		/** @var array<string,string> */
		public array $meta = [];

		public function get_meta( string $key ): string {
			return $this->meta[ $key ] ?? '';
		}

		public function update_meta_data( string $key, string $value ): void {
			$this->meta[ $key ] = $value;
		}

		public function get_billing_phone(): string {
			return $this->meta['_jaam_billing_phone'] ?? '';
		}

		public function save(): void {}
	}
}

final class OrderAdminColumnsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
	}

	protected function tearDown(): void {
		jaam_fake_reset_state();
		parent::tearDown();
	}

	public function test_classic_cell_hook_is_the_core_posts_column_action(): void {
		OrderAdminColumns::register();

		$actions = $GLOBALS['jaam_fake_hooks']['actions'] ?? [];
		self::assertArrayHasKey( 'manage_shop_order_posts_custom_column', $actions );
		self::assertArrayNotHasKey( 'manage_edit-shop_order_custom_column', $actions );
		// ستون‌ها و HPOS همچنان روی هوک‌های درست خودشان هستند.
		$filters = $GLOBALS['jaam_fake_hooks']['filters'] ?? [];
		self::assertArrayHasKey( 'manage_edit-shop_order_columns', $filters );
		self::assertArrayHasKey( 'manage_woocommerce_page_wc-orders_columns', $filters );
		self::assertArrayHasKey( 'manage_woocommerce_page_wc-orders_custom_column', $actions );
	}

	public function test_columns_inserted_after_order_number(): void {
		$columns = OrderAdminColumns::add_columns(
			[
				'cb'           => '<input>',
				'order_number' => 'سفارش',
				'order_date'   => 'تاریخ',
			]
		);

		self::assertSame(
			[ 'cb', 'order_number', OrderAdminColumns::CODE_COLUMN, OrderAdminColumns::MOBILE_COLUMN, 'order_date' ],
			array_keys( $columns )
		);
	}

	public function test_columns_appended_when_order_number_missing(): void {
		$columns = OrderAdminColumns::add_columns( [ 'order_date' => 'تاریخ' ] );
		self::assertSame( [ 'order_date', OrderAdminColumns::CODE_COLUMN, OrderAdminColumns::MOBILE_COLUMN ], array_keys( $columns ) );
	}

	public function test_search_meta_keys_extended_for_classic_and_hpos(): void {
		// متاسرچ سفارش‌ها و اعلام سازگاری HPOS در افزونه مکمل jaamstore-orders است.
		require_once dirname( __DIR__, 3 ) . '/jaamstore-orders/jaamstore-orders.php';

		$actions = $GLOBALS['jaam_fake_hooks']['actions'] ?? [];
		self::assertArrayHasKey( 'before_woocommerce_init', $actions );
		self::assertArrayHasKey( 'pre_get_posts', $actions );

		$classic = jaam_fake_apply_filters(
			'woocommerce_shop_order_search_fields',
			[ '_billing_address_index', '_billing_email' ]
		);
		self::assertContains( '_billing_address_index', $classic );
		self::assertContains( '_jaam_tracking_code', $classic );
		self::assertContains( '_jaam_mobile', $classic );

		$hpos = jaam_fake_apply_filters(
			'woocommerce_order_table_search_query_meta_keys',
			[ '_billing_address_index', '_shipping_address_index' ]
		);
		self::assertContains( '_shipping_address_index', $hpos );
		self::assertContains( '_jaam_tracking_code', $hpos );
		self::assertContains( '_jaam_mobile', $hpos );

		// تکرار ثبت هوک، کلید تکراری نمی‌سازد.
		$again = jaamstore_orders_extend_search_meta_keys( $classic );
		self::assertSame( $classic, $again );
	}

	public function test_render_classic_column_outputs_tracking_code(): void {
		$order = new JaamFakeColumnOrder();
		$order->meta = [ '_jaam_tracking_code' => 'JM1234567AB' ];
		$GLOBALS['jaam_fake_orders'][456] = $order;

		ob_start();
		OrderAdminColumns::render_classic_column( OrderAdminColumns::CODE_COLUMN, 456 );
		$output = (string) ob_get_clean();

		self::assertSame( 'JM1234567AB', $output );
	}

	public function test_render_classic_column_outputs_mobile_tel_link(): void {
		$order = new JaamFakeColumnOrder();
		$order->meta = [ '_jaam_billing_phone' => '0912 123-4567' ];
		$GLOBALS['jaam_fake_orders'][457] = $order;

		ob_start();
		OrderAdminColumns::render_classic_column( OrderAdminColumns::MOBILE_COLUMN, 457 );
		$output = (string) ob_get_clean();

		self::assertStringContainsString( 'href="tel:09121234567"', $output );
		self::assertStringContainsString( '0912 123-4567', $output );
	}

	public function test_render_unknown_column_and_missing_order_are_silent(): void {
		ob_start();
		OrderAdminColumns::render_classic_column( 'some_other_column', 999 );
		OrderAdminColumns::render_classic_column( OrderAdminColumns::CODE_COLUMN, 999 );
		$output = (string) ob_get_clean();

		self::assertSame( '', $output );
	}

	public function test_filter_search_jm_refines_main_shop_order_query(): void {
		// منطق فیلتر JM در افزونه مکمل jaamstore-orders است.
		require_once dirname( __DIR__, 3 ) . '/jaamstore-orders/jaamstore-orders.php';

		$GLOBALS['jaam_fake_is_admin'] = true;
		$query = new class {
			/** @var array<string,mixed> */
			public array $vars = [ 'post_type' => 'shop_order', 's' => 'jm1234567ab' ];

			public function get( $key ) {
				return $this->vars[ $key ] ?? null;
			}

			public function set( $key, $value ): void {
				$this->vars[ $key ] = $value;
			}

			public function is_main_query(): bool {
				return true;
			}
		};

		jaamstore_orders_filter_search( $query );

		self::assertSame( '_jaam_tracking_code', $query->vars['meta_key'] ?? null );
		self::assertSame( 'JM1234567AB', $query->vars['meta_value'] ?? null );
		self::assertSame( '', $query->vars['s'] ?? null );
	}

	public function test_filter_search_ignores_non_jm_and_frontend(): void {
		require_once dirname( __DIR__, 3 ) . '/jaamstore-orders/jaamstore-orders.php';

		$GLOBALS['jaam_fake_is_admin'] = true;
		$query = new class {
			/** @var array<string,mixed> */
			public array $vars = [ 'post_type' => 'shop_order', 's' => 'علی رضایی' ];

			public function get( $key ) {
				return $this->vars[ $key ] ?? null;
			}

			public function set( $key, $value ): void {
				$this->vars[ $key ] = $value;
			}

			public function is_main_query(): bool {
				return true;
			}
		};

		jaamstore_orders_filter_search( $query );
		self::assertSame( 'علی رضایی', $query->vars['s'] );
		self::assertArrayNotHasKey( 'meta_key', $query->vars );

		// فرانت: حتی با عبارت JM نباید دست‌کاری شود.
		$GLOBALS['jaam_fake_is_admin'] = false;
		$query->vars['s'] = 'JM9999999ZZ';
		jaamstore_orders_filter_search( $query );
		self::assertSame( 'JM9999999ZZ', $query->vars['s'] );
		self::assertArrayNotHasKey( 'meta_key', $query->vars );
	}
}
