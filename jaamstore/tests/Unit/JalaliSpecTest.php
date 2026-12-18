<?php
/**
 * تست‌های مشخصات‌محور تاریخ شمسی (دور ۵ — از سند فاز ۷ TASKS معیار پذیرش
 * T1 + مرزهای نوروز/کبیسه jalaali): ۱۴۰۳ و ۱۳۹۹ کبیسه‌اند.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Magazine\JalaliDate;
use PHPUnit\Framework\TestCase;

final class JalaliSpecTest extends TestCase {

	/** [gy,gm,gd] => [jy,jm,jd] — معیار پذیرش سند + مرزها. */
	public static function jalali_provider(): array {
		return [
			'Nowruz 1403 (acceptance)'  => [ [ 2024, 3, 20 ], [ 1403, 1, 1 ] ],
			'2025-01-01 (acceptance)'   => [ [ 2025, 1, 1 ], [ 1403, 10, 12 ] ],
			'leap 1399 last day'        => [ [ 2021, 3, 20 ], [ 1399, 12, 30 ] ],
			'day before Nowruz 1403'    => [ [ 2024, 3, 19 ], [ 1402, 12, 29 ] ],
			'Nowruz 1402 (Mar 21)'      => [ [ 2023, 3, 21 ], [ 1402, 1, 1 ] ],
			'day before Nowruz 1402'    => [ [ 2023, 3, 20 ], [ 1401, 12, 29 ] ],
			'gregorian leap day'        => [ [ 2024, 2, 29 ], [ 1402, 12, 10 ] ],
			'Nowruz 1399 first day'     => [ [ 2020, 3, 20 ], [ 1399, 1, 1 ] ],
			'day after leap 1399'       => [ [ 2021, 3, 21 ], [ 1400, 1, 1 ] ],
			'day before Nowruz 1404'    => [ [ 2025, 3, 20 ], [ 1403, 12, 30 ] ],
			'Nowruz 1404 (Mar 21)'      => [ [ 2025, 3, 21 ], [ 1404, 1, 1 ] ],
			'Y2K'                       => [ [ 2000, 1, 1 ], [ 1378, 10, 11 ] ],
			'1979 revolution date'      => [ [ 1979, 2, 11 ], [ 1357, 11, 22 ] ],
			'mid year sample'           => [ [ 2024, 9, 22 ], [ 1403, 7, 1 ] ],
		];
	}

	/** @dataProvider jalali_provider */
	public function test_to_jalali_boundaries(array $gregorian, array $expected): void {
		self::assertSame( $expected, JalaliDate::to_jalali( $gregorian[0], $gregorian[1], $gregorian[2] ) );
	}

	public function test_format_ymd_produces_persian_label(): void {
		self::assertSame( '۱ فروردین ۱۴۰۳', JalaliDate::format_ymd( '2024-03-20' ) );
		self::assertSame( '۱۲ دی ۱۴۰۳', JalaliDate::format_ymd( '2025-01-01' ) );
		self::assertSame( '۳۰ اسفند ۱۳۹۹', JalaliDate::format_ymd( '2021-03-20' ) );
	}

	public function test_format_ymd_invalid_input(): void {
		self::assertSame( '', JalaliDate::format_ymd( '' ) );
		self::assertSame( '', JalaliDate::format_ymd( 'not-a-date' ) );
	}
}
