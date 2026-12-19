<?php
/**
 * تست بافت‌های هرس فرانت (محور ۲ آماده‌سازی تولید):
 * jQuery و وابستگی‌هایش فقط بیرون از بافت فروشگاهی حذف می‌شوند؛ تک‌محصول
 * (از جمله متغیر که is_product ووکامرس برایش true است)، آرشیو، سبد،
 * تسویه آنلاین و حساب کاربری jQuery را نگه می‌دارند تا فرم محصول متغیر
 * و درگاه پرداخت هرگز بی‌jQuery نمانند. wc-cart-fragments/select2 فقط در
 * سبد/تسویه/حساب می‌مانند.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Setup\FrontendPerformance;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class FrontendPerformanceTest extends TestCase {

	/** @var string[] */
	private const ALL_PRUNED_OUTSIDE_SHOP = [ 'jquery-migrate', 'jquery', 'wc-cart-fragments', 'select2' ];

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
	}

	/**
	 * تنظیم بافت جاری و اجرای prune؛ فهرست هندل‌های dequeue شده برمی‌گردد.
	 *
	 * @param string[] $context_on
	 * @return string[]
	 */
	private function prune_in_context( array $context_on ): array {
		foreach ( [ 'is_product', 'is_shop', 'is_product_category', 'is_product_tag', 'is_cart', 'is_checkout', 'is_account_page' ] as $flag ) {
			$GLOBALS[ 'jaam_fake_' . $flag ] = in_array( $flag, $context_on, true );
		}
		FrontendPerformance::prune_scripts();
		return $GLOBALS['jaam_fake_dequeued_scripts'] ?? [];
	}

	public function test_single_product_keeps_jquery(): void {
		// تک‌محصول ساده و متغیر هر دو is_product=true در ووکامرس‌اند.
		$dequeued = $this->prune_in_context( [ 'is_product' ] );
		self::assertNotContains( 'jquery', $dequeued );
		self::assertNotContains( 'jquery-migrate', $dequeued );
		// خارج از بافت تراکنشی: قطعات سبد و select2 حذف می‌شوند.
		self::assertContains( 'wc-cart-fragments', $dequeued );
		self::assertContains( 'select2', $dequeued );
	}

	public function test_online_checkout_keeps_everything(): void {
		$dequeued = $this->prune_in_context( [ 'is_checkout' ] );
		self::assertSame( [], $dequeued );
	}

	public function test_cart_and_account_keep_everything(): void {
		self::assertSame( [], $this->prune_in_context( [ 'is_cart' ] ) );

		jaam_fake_reset_state();
		self::assertSame( [], $this->prune_in_context( [ 'is_account_page' ] ) );
	}

	public function test_shop_archive_keeps_jquery_drops_fragments(): void {
		$dequeued = $this->prune_in_context( [ 'is_shop' ] );
		self::assertNotContains( 'jquery', $dequeued );
		self::assertNotContains( 'jquery-migrate', $dequeued );
		self::assertContains( 'wc-cart-fragments', $dequeued );

		jaam_fake_reset_state();
		$dequeued = $this->prune_in_context( [ 'is_product_category' ] );
		self::assertNotContains( 'jquery', $dequeued );

		jaam_fake_reset_state();
		$dequeued = $this->prune_in_context( [ 'is_product_tag' ] );
		self::assertNotContains( 'jquery', $dequeued );
	}

	public function test_non_shop_pages_drop_jquery_and_fragments(): void {
		$dequeued = $this->prune_in_context( [] );
		foreach ( self::ALL_PRUNED_OUTSIDE_SHOP as $handle ) {
			self::assertContains( $handle, $dequeued, $handle );
		}
	}

	public function test_context_predicates_matrix(): void {
		self::assertFalse( FrontendPerformance::is_shop_context() );
		self::assertFalse( FrontendPerformance::is_transactional_context() );

		$GLOBALS['jaam_fake_is_product'] = true;
		self::assertTrue( FrontendPerformance::is_shop_context() );
		self::assertFalse( FrontendPerformance::is_transactional_context() );

		$GLOBALS['jaam_fake_is_product'] = false;
		$GLOBALS['jaam_fake_is_checkout'] = true;
		self::assertTrue( FrontendPerformance::is_shop_context() );
		self::assertTrue( FrontendPerformance::is_transactional_context() );

		$GLOBALS['jaam_fake_is_checkout'] = false;
		$GLOBALS['jaam_fake_is_shop'] = true;
		self::assertTrue( FrontendPerformance::is_shop_context() );
		self::assertFalse( FrontendPerformance::is_transactional_context() );
	}

	public function test_add_defer_only_for_theme_scripts(): void {
		$tag = '<script src="https://example.test/jaam.js" id="jaamstore-main-js"></script>';
		self::assertSame(
			'<script defer src="https://example.test/jaam.js" id="jaamstore-main-js"></script>',
			FrontendPerformance::add_defer( $tag, 'jaamstore-main' )
		);

		// هندل خارجی دست نمی‌خورد.
		self::assertSame( $tag, FrontendPerformance::add_defer( $tag, 'jquery-core' ) );

		// idempotent: defer دوم اضافه نمی‌شود.
		$deferred = FrontendPerformance::add_defer( $tag, 'jaamstore-main' );
		self::assertSame( $deferred, FrontendPerformance::add_defer( $deferred, 'jaamstore-main' ) );
	}
}
