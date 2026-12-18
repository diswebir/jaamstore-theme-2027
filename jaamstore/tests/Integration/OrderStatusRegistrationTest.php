<?php
/**
 * تست ثبت وضعیت سفارش سفارشی جم‌استور (محور ۱ آماده‌سازی تولید):
 * `register_status` باید با `register_post_status` هسته وضعیت wc-jaam-awaiting
 * را روی init ثبت کند (تابع wc_register_order_status در ووکامرس وجود ندارد)
 * و label_count مستقیم خروجی _n_noop باشد؛ هم‌زمان فیلتر wc_order_statuses
 * برچسب را به فهرست وضعیت‌های ووکامرس اضافه کند.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Orders\OrderService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class OrderStatusRegistrationTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
	}

	public function test_init_registers_wc_jaam_awaiting_post_status(): void {
		OrderService::register_status();
		jaam_fake_do_action( 'init' );

		self::assertArrayHasKey( 'wc-' . OrderService::STATUS_KEY, $GLOBALS['jaam_fake_post_statuses'] ?? [] );
		self::assertContains( 'wc-' . OrderService::STATUS_KEY, get_post_stati() );
		self::assertContains( 'wc-' . OrderService::STATUS_KEY, get_post_stati( [ 'public' => true ] ) );
	}

	public function test_registered_status_args_match_order_status_shape(): void {
		OrderService::register_status();
		jaam_fake_do_action( 'init' );

		$args = $GLOBALS['jaam_fake_post_statuses']['wc-' . OrderService::STATUS_KEY] ?? null;
		self::assertIsArray( $args );
		self::assertSame( OrderService::STATUS_LABEL, $args['label'] );
		self::assertTrue( $args['public'] );
		self::assertFalse( $args['exclude_from_search'] );
		self::assertTrue( $args['show_in_admin_all_list'] );
		self::assertTrue( $args['show_in_admin_status_list'] );
	}

	public function test_label_count_is_direct_noop_array_not_double_wrapped(): void {
		OrderService::register_status();
		jaam_fake_do_action( 'init' );

		$args = $GLOBALS['jaam_fake_post_statuses']['wc-' . OrderService::STATUS_KEY] ?? [];
		$label_count = $args['label_count'] ?? null;

		// خروجی _n_noop هسته: کلیدهای singular/plural — نه آرایه‌ای با عنصر ۰.
		self::assertIsArray( $label_count );
		self::assertArrayHasKey( 'singular', $label_count );
		self::assertArrayHasKey( 'plural', $label_count );
		self::assertArrayNotHasKey( 0, $label_count );
		self::assertStringContainsString( '(%s)', (string) $label_count['singular'] );
	}

	public function test_wc_order_statuses_filter_adds_label(): void {
		OrderService::register_status();

		$statuses = wc_get_order_statuses();
		self::assertArrayHasKey( 'wc-pending', $statuses );
		self::assertSame( OrderService::STATUS_LABEL, $statuses[ 'wc-' . OrderService::STATUS_KEY ] ?? null );
	}

	public function test_status_is_not_registered_before_init_fires(): void {
		OrderService::register_status();
		// بدون اجرای init وضعیت پست نباید ثبت شده باشد (ثبت روی init است).
		self::assertNotContains( 'wc-' . OrderService::STATUS_KEY, get_post_stati() );
		// اما فیلتر وضعیت‌ها از قبل در دسترس است.
		self::assertArrayHasKey( 'wc-' . OrderService::STATUS_KEY, wc_get_order_statuses() );
	}
}
