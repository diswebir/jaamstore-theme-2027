<?php
/**
 * تست واحد نرمال‌سازی نشست (فاز ۶ گام ۱ — SessionStore):
 * سقف‌ها پیش از فیلتر وجود برش می‌خورند (عین رفرنس)، یکتایی شناسه‌ها،
 * کلمپ تعداد سبد ۱..۲۰ و شکل‌های مختلف مرجع.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Store\SessionStore;
use PHPUnit\Framework\TestCase;

final class SessionStoreTest extends TestCase {

	public function test_new_id_matches_uuid_format_and_validates(): void {
		$id = SessionStore::new_id();
		self::assertSame( 36, strlen( $id ) );
		self::assertTrue( SessionStore::is_valid_id( $id ), 'شناسه تولیدشده باید معتبر شناخته شود' );
		self::assertTrue( SessionStore::is_valid_id( '550e8400-e29b-41d4-a716-446655440000' ) );
		self::assertFalse( SessionStore::is_valid_id( 'not-a-uuid' ) );
		self::assertFalse( SessionStore::is_valid_id( '' ) );
		self::assertFalse( SessionStore::is_valid_id( '550E8400-E29B-41D4-A716-446655440000' ) );
	}

	public function test_ref_id_accepts_all_reference_shapes(): void {
		self::assertSame( 7, SessionStore::ref_id( 7 ) );
		self::assertSame( 7, SessionStore::ref_id( '7' ) );
		self::assertSame( 7, SessionStore::ref_id( [ 'id' => 7 ] ) );
		self::assertSame( 8, SessionStore::ref_id( [ 'product_id' => 8 ] ) );
		self::assertSame( 9, SessionStore::ref_id( [ 'product' => [ 'id' => 9 ] ] ) );
		self::assertSame( 0, SessionStore::ref_id( 'abc' ) );
		self::assertSame( 0, SessionStore::ref_id( null ) );
		self::assertSame( 0, SessionStore::ref_id( [] ) );
	}

	public function test_normalize_slices_before_existence_filter(): void {
		$exists = static fn( int $id ): bool => $id !== 999;
		$can_order = static fn( int $id ): bool => true;

		$favorites = array_merge( [ 999 ], range( 1, 100 ) );
		$result = SessionStore::normalize_refs( [ 'favorites' => $favorites ], $exists, $can_order );

		// برش ۱۰۰ تایی اول ۹۹۹ و ۱..۹۹ را نگه می‌دارد؛ بعد ۹۹۹ حذف می‌شود (۹۹ مورد).
		self::assertCount( 99, $result['favorites'] );
		self::assertNotContains( 999, $result['favorites'] );
		self::assertContains( 99, $result['favorites'] );
		self::assertNotContains( 100, $result['favorites'] );
	}

	public function test_normalize_caps_dedupes_and_filters(): void {
		$exists = static fn( int $id ): bool => $id <= 50;
		$can_order = static fn( int $id ): bool => $id !== 3;

		$result = SessionStore::normalize_refs(
			[
				'favorites' => [ 1, 1, '2', [ 'id' => 3 ], 60, 0, 'x' ],
				'compare'   => [ 1, 2, 3, 4, 5, 6 ],
				'cart'      => [
					[ 'id' => 1, 'quantity' => 25 ],
					[ 'id' => 2, 'quantity' => 0 ],
					[ 'id' => 3, 'quantity' => 5 ], // غیرقابل سفارش
					[ 'id' => 60, 'quantity' => 2 ], // ناموجود
					[ 'id' => 1, 'quantity' => 3 ], // تکراری
					[ 'product' => [ 'id' => 4 ] ], // بدون تعداد
				],
			],
			$exists,
			$can_order
		);

		self::assertSame( [ 1, 2, 3 ], $result['favorites'] );
		self::assertSame( [ 1, 2, 3, 4 ], $result['compare'] );
		self::assertSame(
			[
				[ 'id' => 1, 'quantity' => 20 ],
				[ 'id' => 2, 'quantity' => 1 ],
				[ 'id' => 4, 'quantity' => 1 ],
			],
			$result['cart']
		);
	}

	public function test_normalize_empty_and_malformed_input(): void {
		$always = static fn( int $id ): bool => true;
		self::assertSame(
			[ 'favorites' => [], 'compare' => [], 'cart' => [] ],
			SessionStore::normalize_refs( [], $always, $always )
		);
		self::assertSame(
			[ 'favorites' => [], 'compare' => [], 'cart' => [] ],
			SessionStore::normalize_refs(
				[ 'favorites' => 'nope', 'compare' => 5, 'cart' => 'x' ],
				$always,
				$always
			)
		);
	}
}
