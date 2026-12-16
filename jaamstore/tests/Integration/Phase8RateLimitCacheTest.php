<?php
/**
 * تست یکپارچه فاز ۸ گام ۲: محدودکننده نرخ سفارش/پیگیری و کش گذرای
 * مگامنو/خانواده دسته‌ها روی هارنس وردپرس جعلی.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Catalog\CategoryTree;
use JaamStore\Orders\RateLimiter;
use JaamStore\Setup\FrontCache;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class Phase8RateLimitCacheTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
	}

	/* ---------------- RateLimiter ---------------- */

	public function test_rate_limit_blocks_after_limit(): void {
		$ip = '203.0.113.10';
		self::assertTrue( RateLimiter::hit( 'orders_create', $ip, 3, 60 ) );
		self::assertTrue( RateLimiter::hit( 'orders_create', $ip, 3, 60 ) );
		self::assertTrue( RateLimiter::hit( 'orders_create', $ip, 3, 60 ) );
		self::assertFalse( RateLimiter::hit( 'orders_create', $ip, 3, 60 ) );
	}

	public function test_rate_limit_windows_reset(): void {
		$ip = '203.0.113.11';
		self::assertTrue( RateLimiter::hit( 'orders_track', $ip, 1, 60 ) );
		self::assertFalse( RateLimiter::hit( 'orders_track', $ip, 1, 60 ) );

		// پایان پنجره: reset_at گذشته می‌شود → شمارنده از نو شروع می‌کند.
		$key = 'jaam_rl_' . substr( hash( 'sha256', 'orders_track|' . $ip ), 0, 40 );
		$GLOBALS['jaam_fake_transients'][ $key ]['reset_at'] = time() - 1;

		self::assertTrue( RateLimiter::hit( 'orders_track', $ip, 1, 60 ) );
	}

	public function test_rate_limit_ips_independent(): void {
		self::assertTrue( RateLimiter::hit( 'orders_create', '198.51.100.1', 1, 60 ) );
		self::assertFalse( RateLimiter::hit( 'orders_create', '198.51.100.1', 1, 60 ) );
		self::assertTrue( RateLimiter::hit( 'orders_create', '198.51.100.2', 1, 60 ) );
		// باکت متفاوت روی همان IP هم مستقل است.
		self::assertTrue( RateLimiter::hit( 'orders_track', '198.51.100.1', 1, 60 ) );
	}

	public function test_rate_limit_reset_clears_bucket(): void {
		$ip = '192.0.2.5';
		self::assertTrue( RateLimiter::hit( 'orders_create', $ip, 1, 60 ) );
		self::assertFalse( RateLimiter::hit( 'orders_create', $ip, 1, 60 ) );
		RateLimiter::reset( 'orders_create', $ip );
		self::assertTrue( RateLimiter::hit( 'orders_create', $ip, 1, 60 ) );
	}

	/* ---------------- FrontCache ---------------- */

	public function test_front_cache_remember_produces_once(): void {
		$calls = 0;
		$producer = static function () use ( &$calls ): array {
			++$calls;
			return [ 'n' => $calls ];
		};

		$a = FrontCache::remember( 'families', $producer );
		$b = FrontCache::remember( 'families', $producer );
		self::assertSame( 1, $calls );
		self::assertSame( $a, $b );

		FrontCache::flush_all();
		$c = FrontCache::remember( 'families', $producer );
		self::assertSame( 2, $calls );
		self::assertSame( 2, $c['n'] );
	}

	public function test_families_cached_until_flush(): void {
		$GLOBALS['jaam_fake_terms'] = [
			1 => [ 'term_id' => 1, 'slug' => 'mobile', 'name' => 'موبایل', 'parent' => 0, 'count' => 5 ],
		];

		$first = CategoryTree::families();
		self::assertSame( 5, $first[0]['count'] );

		// تغییر داده خام بدون flush: کش مقدار قبلی را برمی‌گرداند.
		$GLOBALS['jaam_fake_terms'][1]['count'] = 9;
		$second = CategoryTree::families();
		self::assertSame( 5, $second[0]['count'] );

		FrontCache::flush_all();
		$third = CategoryTree::families();
		self::assertSame( 9, $third[0]['count'] );
	}
}
