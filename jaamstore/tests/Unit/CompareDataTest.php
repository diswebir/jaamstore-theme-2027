<?php
/**
 * تست واحد CompareData (فاز ۶ گام ۲): گروه «اطلاعات کلی» اول، فلگ
 * تفاوت روی مقادیر نرمال‌شده، «سایر مشخصات» برای کلیدهای بیرون گروه‌ها
 * و قاعده کمترین قیمت (فقط قابل‌سفارش و فقط اگر گران‌تری باشد).
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Compare\CompareData;
use PHPUnit\Framework\TestCase;

final class CompareDataTest extends TestCase {

	private function dto( array $overrides ): array {
		return array_merge(
			[
				'id'             => 1,
				'name'           => 'محصول یک',
				'short_name'     => 'محصول یک',
				'caption'        => '256 گیگابایت',
				'brand'          => 'اپل',
				'price'          => 100.0,
				'price_label'    => '۱۰۰ تومان',
				'image'          => 'https://example.test/a.png',
				'fallback_image' => '',
				'url'            => 'https://example.test/p/1',
				'can_order'      => true,
				'in_stock'       => true,
				'specs'          => [],
			],
			$overrides
		);
	}

	private function specGroups(): array {
		return [
			[ 'name' => 'نمایشگر', 'keys' => [ 'اندازه صفحه', 'نرخ نوسازی' ] ],
			[ 'name' => 'باتری', 'keys' => [ 'ظرفیت باتری' ] ],
		];
	}

	public function test_general_group_first_with_reference_keys(): void {
		$board = CompareData::build(
			[ $this->dto( [] ), $this->dto( [ 'id' => 2, 'brand' => 'سامسونگ', 'price' => 80.0, 'price_label' => '۸۰ تومان' ] ) ],
			$this->specGroups()
		);

		self::assertSame( CompareData::GENERAL_GROUP, $board['groups'][0]['name'] );
		self::assertSame(
			[ 'برند', 'قیمت ثبت‌شده', 'مدل و ظرفیت' ],
			array_column( $board['groups'][0]['rows'], 'key' )
		);

		$brand_row = $board['groups'][0]['rows'][0];
		self::assertTrue( $brand_row['differs'] );
		self::assertSame( 'اپل', $brand_row['values'][0] );

		$caption_row = $board['groups'][0]['rows'][2];
		self::assertFalse( $caption_row['differs'], 'کپشن یکسان نباید متفاوت باشد' );
	}

	public function test_groups_limited_to_union_and_extras_collected(): void {
		$a = $this->dto( [ 'specs' => [ 'اندازه صفحه' => '6.1 اینچ', 'رنگ بدنه' => 'مشکی' ] ] );
		$b = $this->dto( [ 'id' => 2, 'specs' => [ 'اندازه صفحه' => '6.7 اینچ', 'ظرفیت باتری' => '5000' ] ] );

		$board = CompareData::build( [ $a, $b ], $this->specGroups() );
		$names = array_column( $board['groups'], 'name' );

		self::assertContains( 'نمایشگر', $names );
		self::assertContains( 'باتری', $names );
		self::assertContains( 'سایر مشخصات', $names );

		$display = null;
		foreach ( $board['groups'] as $group ) {
			if ( 'نمایشگر' === $group['name'] ) {
				$display = $group;
			}
		}
		// نرخ نوسازی در هیچ محصولی نیست ← از گروه نمایشگر حذف می‌شود.
		self::assertSame( [ 'اندازه صفحه' ], array_column( $display['rows'], 'key' ) );
		self::assertTrue( $display['rows'][0]['differs'] );

		$extras = null;
		foreach ( $board['groups'] as $group ) {
			if ( 'سایر مشخصات' === $group['name'] ) {
				$extras = $group;
			}
		}
		self::assertSame( [ 'رنگ بدنه' ], array_column( $extras['rows'], 'key' ) );
		self::assertSame( '—', $extras['rows'][0]['values'][1], 'مقدار محصول دوم برای رنگ ثبت نشده' );
	}

	public function test_min_price_only_for_cheapest_orderable_when_higher_exists(): void {
		$board = CompareData::build(
			[
				$this->dto( [ 'id' => 1, 'price' => 100.0 ] ),
				$this->dto( [ 'id' => 2, 'price' => 80.0 ] ),
				// ارزان‌ترین مطلق ولی غیرقابل‌سفارش (استعلامی) نادیده گرفته می‌شود.
				$this->dto( [ 'id' => 3, 'price' => 50.0, 'can_order' => false, 'price_label' => 'استعلام قیمت' ] ),
			],
			$this->specGroups()
		);
		self::assertSame( 2, $board['min_price_id'] );

		$single = CompareData::build( [ $this->dto( [] ) ], $this->specGroups() );
		self::assertSame( 0, $single['min_price_id'], 'با یک محصول کمترین قیمت معنا ندارد' );

		$equal = CompareData::build(
			[ $this->dto( [ 'id' => 1 ] ), $this->dto( [ 'id' => 2 ] ) ],
			$this->specGroups()
		);
		self::assertSame( 0, $equal['min_price_id'], 'قیمت‌های برابر نشان نمی‌گیرند' );
	}

	public function test_empty_board(): void {
		$board = CompareData::build( [], $this->specGroups() );
		self::assertSame( [], $board['products'] );
		self::assertSame( [], $board['groups'] );
		self::assertSame( 0, $board['min_price_id'] );
	}

	public function test_differs_ignores_digit_script_differences(): void {
		$a = $this->dto( [ 'specs' => [ 'ظرفیت باتری' => '5000 mAh' ] ] );
		$b = $this->dto( [ 'id' => 2, 'specs' => [ 'ظرفیت باتری' => '۵۰۰۰ میلی‌آمپر' ] ] );
		// فقط رقم‌ها فرق دارند (لاتین/فارسی و واحد) — نرمال‌سازی جستجو واحد را حذف نمی‌کند، پس متفاوت است؛
		// اما دو مقدار صرفاً با رقم فارسی/لاتین باید یکسان تشخیص داده شوند.
		$c = $this->dto( [ 'id' => 3, 'specs' => [ 'ظرفیت باتری' => '۵۰۰۰ mAh' ] ] );

		$board = CompareData::build( [ $a, $c ], $this->specGroups() );
		foreach ( $board['groups'] as $group ) {
			if ( 'باتری' === $group['name'] ) {
				self::assertFalse( $group['rows'][0]['differs'] );
			}
		}

		$board2 = CompareData::build( [ $a, $b ], $this->specGroups() );
		foreach ( $board2['groups'] as $group ) {
			if ( 'باتری' === $group['name'] ) {
				self::assertTrue( $group['rows'][0]['differs'] );
			}
		}
	}
}
