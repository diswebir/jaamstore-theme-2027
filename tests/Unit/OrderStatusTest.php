<?php
/**
 * تست‌های واحد وضعیت سفارش سفارشی (فاز ۶).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Setup\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	public function test_register_status_stores_persian_label(): void {
		OrderStatus::register_status();

		$this->assertSame(
			OrderStatus::LABEL,
			$GLOBALS['jaam_test']['post_statuses'][ OrderStatus::SLUG ]
		);
		$this->assertSame( 'در انتظار تماس و تأیید', OrderStatus::LABEL );
		$this->assertStringStartsWith( 'wc-', OrderStatus::SLUG );
	}

	public function test_wc_order_statuses_puts_custom_status_first(): void {
		$statuses = OrderStatus::add_status(
			array(
				'wc-completed' => 'تکمیل‌شده',
				'wc-pending'   => 'در انتظار',
			)
		);

		$this->assertSame( OrderStatus::SLUG, array_key_first( $statuses ) );
		$this->assertSame( OrderStatus::LABEL, $statuses[ OrderStatus::SLUG ] );
		$this->assertSame( 'تکمیل‌شده', $statuses['wc-completed'] );
		$this->assertCount( 3, $statuses );
	}

	public function test_label_for_maps_custom_and_wc_statuses(): void {
		OrderStatus::register_status();

		$this->assertSame( OrderStatus::LABEL, OrderStatus::label_for( OrderStatus::SLUG ) );
		$this->assertSame( 'تکمیل‌شده', OrderStatus::label_for( 'wc-completed' ) );
		$this->assertSame( 'wc-unknown-x', OrderStatus::label_for( 'wc-unknown-x' ) );
	}

	public function test_thankyou_renders_tracking_box_or_stays_silent(): void {
		$order = new \WC_Order( 77 );
		$order->update_meta_data( OrderStatus::META_TRACKING, 'JM1234567ABCD' );
		$order->save();
		$GLOBALS['jaam_test']['orders'][77] = $order;

		ob_start();
		OrderStatus::thankyou( 77 );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'JM1234567ABCD', $html );
		$this->assertStringContainsString( 'success-box', $html );
		$this->assertStringContainsString( 'data-copy-code', $html );

		// سفارش بدون کد → بدون خروجی.
		$plain = new \WC_Order( 78 );
		$plain->save();
		$GLOBALS['jaam_test']['orders'][78] = $plain;

		ob_start();
		OrderStatus::thankyou( 78 );
		$this->assertSame( '', (string) ob_get_clean() );

		// شناسهٔ ناشناس → بدون خروجی.
		ob_start();
		OrderStatus::thankyou( 999999 );
		$this->assertSame( '', (string) ob_get_clean() );
	}
}
