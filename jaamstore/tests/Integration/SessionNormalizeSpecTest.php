<?php
/**
 * تست‌های مشخصات‌محور normalize نشست (دور ۵ — سند فاز ۶ TASKS بند T1):
 * سقف‌ها (۱۰۰/۴/۵۰) با **برش پیش از فیلتر وجود**، dedupe با حفظ ترتیب،
 * کلمپ تعداد ۱..۲۰، سبد فقط قابل‌سفارش، شکل‌های مختلف مرجع.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Store\SessionStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class SessionNormalizeSpecTest extends TestCase {

	private function exists(): callable {
		// محصولات موجود: 301..303 و 400..449 (برای تست برش سبد).
		return static function ( int $id ): bool {
			return ( $id >= 301 && $id <= 303 ) || ( $id >= 400 && $id <= 449 );
		};
	}

	private function can_order(): callable {
		// فقط 301 و 303 قابل سفارش‌اند؛ 302 استعلامی است.
		return static function ( int $id ): bool {
			return 301 === $id || 303 === $id;
		};
	}

	public function test_favorites_cap_slices_before_existence_filter(): void {
		// ۱۰۰ ناموجود + معتبر در جایگاه ۱۰۱: برش پیش از فیلتر یعنی معتبر حذف می‌شود.
		$list = [];
		for ( $i = 0; $i < 100; $i++ ) {
			$list[] = 9000 + $i;
		}
		$list[] = 301;

		$out = SessionStore::normalize_refs( [ 'favorites' => $list ], $this->exists(), $this->can_order() );

		self::assertSame( [], $out['favorites'] );
	}

	public function test_dedupe_preserves_first_occurrence_order(): void {
		$out = SessionStore::normalize_refs(
			[ 'favorites' => [ 302, 301, 302, 303, 301 ] ],
			$this->exists(),
			$this->can_order()
		);

		self::assertSame( [ 302, 301, 303 ], $out['favorites'] );
	}

	public function test_compare_cap_four_slices_before_filter(): void {
		// چهارتای اول بریده می‌شود؛ 302 (موقعیت پنجم) هرگز به مقایسه نمی‌رسد.
		$out = SessionStore::normalize_refs(
			[ 'compare' => [ 999, 888, 777, 301, 302 ] ],
			$this->exists(),
			$this->can_order()
		);

		self::assertSame( [ 301 ], $out['compare'] );
	}

	public function test_favorites_keep_inquiry_products_but_cart_drops_them(): void {
		$out = SessionStore::normalize_refs(
			[
				'favorites' => [ 302 ],
				'cart'      => [ [ 'id' => 302, 'quantity' => 2 ], [ 'id' => 301, 'quantity' => 1 ] ],
			],
			$this->exists(),
			$this->can_order()
		);

		self::assertSame( [ 302 ], $out['favorites'], 'استعلامی در علاقه‌مندی می‌ماند' );
		self::assertSame( [ [ 'id' => 301, 'quantity' => 1 ] ], $out['cart'], 'استعلامی از سبد حذف می‌شود' );
	}

	public function test_cart_quantity_clamped_1_to_20(): void {
		$out = SessionStore::normalize_refs(
			[
				'cart' => [
					[ 'id' => 301, 'quantity' => 0 ],
					[ 'id' => 303, 'quantity' => 25 ],
				],
			],
			$this->exists(),
			$this->can_order()
		);

		self::assertSame( [
			[ 'id' => 301, 'quantity' => 1 ],
			[ 'id' => 303, 'quantity' => 20 ],
		], $out['cart'] );
	}

	public function test_cart_quantity_defaults_and_coercion(): void {
		$out = SessionStore::normalize_refs(
			[
				'cart' => [
					[ 'id' => 301 ],                          // بدون تعداد ← ۱.
					[ 'id' => 303, 'quantity' => 'abc' ],   // غیرعددی ← (int) 0 ← کلمپ ۱.
				],
			],
			$this->exists(),
			$this->can_order()
		);

		self::assertSame( [
			[ 'id' => 301, 'quantity' => 1 ],
			[ 'id' => 303, 'quantity' => 1 ],
		], $out['cart'] );
	}

	public function test_cart_slices_to_50_before_filtering(): void {
		// ۵۰ قلم غیرقابل‌سفارش + معتبر در جایگاه ۵۱: برش سقف سبد پیش از فیلتر است.
		$cart = [];
		for ( $i = 0; $i < 50; $i++ ) {
			$cart[] = [ 'id' => 400 + $i, 'quantity' => 1 ];
		}
		$cart[] = [ 'id' => 301, 'quantity' => 1 ];

		$out = SessionStore::normalize_refs( [ 'cart' => $cart ], $this->exists(), $this->can_order() );

		self::assertSame( [], $out['cart'] );
	}

	public function test_ref_shapes_and_malformed_data(): void {
		$out = SessionStore::normalize_refs(
			[
				'favorites' => [ [ 'id' => 301 ], '302', 303, 'x', null, -5 ],
				'compare'   => 'not-an-array',
				'cart'      => 'not-an-array',
			],
			$this->exists(),
			$this->can_order()
		);

		self::assertSame( [ 301, 302, 303 ], $out['favorites'] );
		self::assertSame( [], $out['compare'] );
		self::assertSame( [], $out['cart'] );

		$empty = SessionStore::normalize_refs( [], $this->exists(), $this->can_order() );
		self::assertSame( [ 'favorites' => [], 'compare' => [], 'cart' => [] ], $empty );
	}

	public function test_cart_dedupes_keeping_first(): void {
		$out = SessionStore::normalize_refs(
			[
				'cart' => [
					[ 'id' => 301, 'quantity' => 3 ],
					[ 'id' => 301, 'quantity' => 9 ],
				],
			],
			$this->exists(),
			$this->can_order()
		);

		self::assertSame( [ [ 'id' => 301, 'quantity' => 3 ] ], $out['cart'] );
	}
}
