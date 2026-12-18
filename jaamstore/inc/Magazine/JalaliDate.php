<?php
/**
 * مبدل میلادی ← شمسی (خالص، بدون وابستگی) برای تاریخ مقالات (فاز ۷ گام ۱).
 *
 * الگوریتم استاندارد jalaali با جدول سال‌های کبیسه (breaks) و توابع
 * jalCal/g2d/d2g؛ خروجی `format_ymd` به شکل «۱۲ آذر ۱۴۰۳».
 *
 * @package JaamStore
 * @subpackage Magazine
 */

declare( strict_types=1 );

namespace JaamStore\Magazine;

use JaamStore\Catalog\Normalizer;

/**
 * Jalali date.
 */
final class JalaliDate {

	/** نام ماه‌های شمسی. */
	private const MONTHS = array(
		'فروردین',
		'اردیبهشت',
		'خرداد',
		'تیر',
		'مرداد',
		'شهریور',
		'مهر',
		'آبان',
		'آذر',
		'دی',
		'بهمن',
		'اسفند',
	);

	/** تقسیم صحیح رو به صفر (~~ در JS). */
	/**
	 * Div.
	 *
	 * @param int $a Value.
	 * @param int $b Value.
	 * @return int
	 */
	private static function div( int $a, int $b ): int {
		return intdiv( $a, $b );
	}

	/** باقی‌مانده متناسب با div بالا. */
	/**
	 * Mod.
	 *
	 * @param int $a Value.
	 * @param int $b Value.
	 * @return int
	 */
	private static function mod( int $a, int $b ): int {
		return $a - self::div( $a, $b ) * $b;
	}

	/**
	 * مشخصات سال شمسی: سال میلادی آغاز، روز نوروز در مارس و کبیسه بودن.
	 *
	 * @return array{leap:int,gy:int,march:int} leap=1 یعنی سال کبیسه است.
	 */
	/**
	 * Jal cal.
	 *
	 * @param int $jy Value.
	 * @return array<mixed>
	 */
	private static function jal_cal( int $jy ): array {
		$breaks = array( -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178 );

		$gy     = $jy + 621;
		$leap_j = -14;
		$jp     = $breaks[0];
		$jump   = 0;

		for ( $i = 1, $bl = count( $breaks ); $i < $bl; $i++ ) {
			$jm   = $breaks[ $i ];
			$jump = $jm - $jp;
			if ( $jy < $jm ) {
				break;
			}
			$leap_j += self::div( $jump, 33 ) * 8 + self::div( self::mod( $jump, 33 ), 4 );
			$jp      = $jm;
		}

		$n       = $jy - $jp;
		$leap_j += self::div( $n, 33 ) * 8 + self::div( self::mod( $n, 33 ) + 3, 4 );
		if ( self::mod( $jump, 33 ) === 4 && 4 === $jump - $n ) {
			++$leap_j;
		}

		$leap_g = self::div( $gy, 4 ) - self::div( ( self::div( $gy, 100 ) + 1 ) * 3, 4 ) - 150;
		$march  = 20 + $leap_j - $leap_g;

		if ( $jump - $n < 6 ) {
			$n = $n - $jump + self::div( $jump + 4, 33 ) * 33;
		}
		$leap = self::mod( self::mod( $n + 1, 33 ) - 1, 4 );
		if ( -1 === $leap ) {
			$leap = 4;
		}

		return array(
			'leap'  => 0 === $leap ? 1 : 0,
			'gy'    => $gy,
			'march' => $march,
		);
	}

	/** روز ژولیانی تاریخ میلادی. */
	/**
	 * G2d.
	 *
	 * @param int $gy Value.
	 * @param int $gm Value.
	 * @param int $gd Value.
	 * @return int
	 */
	private static function g2d( int $gy, int $gm, int $gd ): int {
		$d = self::div( ( $gy + self::div( $gm - 8, 6 ) + 100100 ) * 1461, 4 )
			+ self::div( 153 * self::mod( $gm + 9, 12 ) + 2, 5 )
			+ $gd - 34840408;
		$d = $d - self::div( self::div( $gy + 100100 + self::div( $gm - 8, 6 ), 100 ) * 3, 4 ) + 752;
		return $d;
	}

	/** سال میلادی از روز ژولیانی. */
	/**
	 * D2g year.
	 *
	 * @param int $jdn Jdn.
	 * @return int
	 */
	private static function d2g_year( int $jdn ): int {
		$j  = 4 * $jdn + 139361631;
		$j += self::div( self::div( 4 * $jdn + 183187720, 146097 ) * 3, 4 ) * 4 - 3908;
		$i  = self::div( self::mod( $j, 1461 ), 4 ) * 5 + 308;
		$gm = self::mod( self::div( $i, 153 ), 12 ) + 1;
		return self::div( $j, 1461 ) - 100100 + self::div( 8 - $gm, 6 );
	}

	/**
	 * تبدیل تاریخ میلادی به شمسی.
	 *
	 * @return array{0:int,1:int,2:int} [سال، ماه، روز] شمسی.
	 */
	/**
	 * To jalali.
	 *
	 * @param int $gy Value.
	 * @param int $gm Value.
	 * @param int $gd Value.
	 * @return array<mixed>
	 */
	public static function to_jalali( int $gy, int $gm, int $gd ): array {
		$jdn   = self::g2d( $gy, $gm, $gd );
		$jy    = self::d2g_year( $jdn ) - 621;
		$r     = self::jal_cal( $jy );
		$jdn1f = self::g2d( $r['gy'], 3, $r['march'] );
		$k     = $jdn - $jdn1f;

		if ( $k >= 0 ) {
			if ( $k <= 185 ) {
				return array( $jy, 1 + self::div( $k, 31 ), self::mod( $k, 31 ) + 1 );
			}
			$k -= 186;
		} else {
			--$jy;
			$k += 179;
			// سال قبل از نوروز (jy پس از کم‌شدن) اگر کبیسه باشد یک روز اضافه دارد.
			if ( 1 === self::jal_cal( $jy )['leap'] ) {
				++$k;
			}
		}

		return array( $jy, 7 + self::div( $k, 30 ), self::mod( $k, 30 ) + 1 );
	}

	/**
	 * قالب نمایشی از تاریخ میلادی «Y-m-d» (مثلاً 2024-12-02 ← «۱۲ آذر ۱۴۰۳»).
	 * ورودی نامعتبر ← رشته خالی.
	 */
	/**
	 * Format ymd.
	 *
	 * @param string $ymd Ymd.
	 * @return string
	 */
	public static function format_ymd( string $ymd ): string {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $ymd ), $m ) ) {
			return '';
		}
		$gy = (int) $m[1];
		$gm = (int) $m[2];
		$gd = (int) $m[3];
		if ( ! checkdate( $gm, $gd, $gy ) ) {
			return '';
		}
		[ $jy, $jm, $jd ] = self::to_jalali( $gy, $gm, $gd );

		return Normalizer::fa( (string) $jd ) . ' ' . self::MONTHS[ $jm - 1 ] . ' ' . Normalizer::fa( (string) $jy );
	}
}
