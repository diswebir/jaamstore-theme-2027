<?php
/**
 * تست واحد مبدل تاریخ شمسی (فاز ۷ گام ۱): نوروز، کبیسه و مرز ماه‌ها.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Magazine\JalaliDate;
use PHPUnit\Framework\TestCase;

final class JalaliDateTest extends TestCase {

	public function test_nowruz_conversions(): void {
		// نوروز ۱۴۰۳ = ۲۰ مارس ۲۰۲۴، نوروز ۱۴۰۴ = ۲۱ مارس ۲۰۲۵، نوروز ۱۴۰۰ = ۲۱ مارس ۲۰۲۱.
		self::assertSame( [ 1403, 1, 1 ], JalaliDate::to_jalali( 2024, 3, 20 ) );
		self::assertSame( [ 1404, 1, 1 ], JalaliDate::to_jalali( 2025, 3, 21 ) );
		self::assertSame( [ 1400, 1, 1 ], JalaliDate::to_jalali( 2021, 3, 21 ) );
		self::assertSame( [ 1399, 1, 1 ], JalaliDate::to_jalali( 2020, 3, 20 ) );
	}

	public function test_leap_year_esfand_30(): void {
		// ۱۳۹۹ کبیسه است: روز پیش از نوروز ۱۴۰۰ باید ۳۰ اسفند ۱۳۹۹ باشد.
		self::assertSame( [ 1399, 12, 30 ], JalaliDate::to_jalali( 2021, 3, 20 ) );
		// ۱۴۰۲ کبیسه نیست: پیش از نوروز ۱۴۰۳ = ۲۹ اسفند ۱۴۰۲.
		self::assertSame( [ 1402, 12, 29 ], JalaliDate::to_jalali( 2024, 3, 19 ) );
		// ۱۴۰۳ هم کبیسه است (نوروز ۱۴۰۴ = ۲۱ مارس ۲۰۲۵): پیش از آن ۳۰ اسفند ۱۴۰۳.
		self::assertSame( [ 1403, 12, 30 ], JalaliDate::to_jalali( 2025, 3, 20 ) );
	}

	public function test_mid_year_and_month_boundaries(): void {
		self::assertSame( [ 1403, 10, 12 ], JalaliDate::to_jalali( 2025, 1, 1 ) );
		self::assertSame( [ 1403, 9, 12 ], JalaliDate::to_jalali( 2024, 12, 2 ) );
		self::assertSame( [ 1403, 7, 1 ], JalaliDate::to_jalali( 2024, 9, 22 ) );
	}

	public function test_format_ymd_persian_label(): void {
		self::assertSame( '۱ فروردین ۱۴۰۳', JalaliDate::format_ymd( '2024-03-20' ) );
		self::assertSame( '۱۲ آذر ۱۴۰۳', JalaliDate::format_ymd( '2024-12-02' ) );
		self::assertSame( '۳۰ اسفند ۱۳۹۹', JalaliDate::format_ymd( '2021-03-20' ) );
	}

	public function test_format_ymd_invalid_input(): void {
		self::assertSame( '', JalaliDate::format_ymd( 'not-a-date' ) );
		self::assertSame( '', JalaliDate::format_ymd( '2024-13-01' ) );
		self::assertSame( '', JalaliDate::format_ymd( '2023-02-29' ) );
		self::assertSame( '', JalaliDate::format_ymd( '' ) );
	}
}
