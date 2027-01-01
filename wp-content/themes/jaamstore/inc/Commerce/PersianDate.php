<?php
declare(strict_types=1);
namespace JaamStore\Commerce;

use JaamStore\Catalog\Normalizer;

/** Pure-PHP Jalali (Solar Hijri) date conversion and display formatting (no intl/mbstring dependency). */
final class PersianDate {

	private const MONTHS = array(
		1  => 'فروردین',
		2  => 'اردیبهشت',
		3  => 'خرداد',
		4  => 'تیر',
		5  => 'مرداد',
		6  => 'شهریور',
		7  => 'مهر',
		8  => 'آبان',
		9  => 'آذر',
		10 => 'دی',
		11 => 'بهمن',
		12 => 'اسفند',
	);

	private const WEEKDAYS = array(
		0 => 'یکشنبه',
		1 => 'دوشنبه',
		2 => 'سه‌شنبه',
		3 => 'چهارشنبه',
		4 => 'پنج‌شنبه',
		5 => 'جمعه',
		6 => 'شنبه',
	);

	private const MACHINE_FORMATS = array(
		'Y-m-d',
		'Y-m-d H:i:s',
		'Y-m-d\TH:i:s',
		'Y-m-d\TH:i:sP',
		'Y-m-d\TH:i:sO',
		'c',
		'r',
		'U',
		'O',
		'P',
		'T',
		'Z',
		'e',
		'I',
		'Ym',
		'Y-m',
		'm-d',
	);

	/** Register WordPress and WooCommerce display-date filters (database stays Gregorian). */
	public static function register(): void {
		add_filter( 'woocommerce_date_format', static fn(): string => 'j F Y', 20 );
		add_filter( 'woocommerce_admin_order_date_format', static fn(): string => 'j F Y', 20 );
		add_filter( 'date_i18n', array( self::class, 'filter_date_i18n' ), 20, 4 );
	}

	/**
	 * Convert a Gregorian calendar date to Jalali (Solar Hijri).
	 *
	 * @return array{0:int,1:int,2:int}
	 */
	public static function to_jalali( int $gy, int $gm, int $gd ): array {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy2   = $gm > 2 ? $gy + 1 : $gy;
		$days  = 355666 + ( 365 * $gy ) + intdiv( $gy2 + 3, 4 ) - intdiv( $gy2 + 99, 100 ) + intdiv( $gy2 + 399, 400 ) + $gd + ( $g_d_m[ $gm - 1 ] ?? 0 );
		$jy    = -1595 + ( 33 * intdiv( $days, 12053 ) );
		$days %= 12053;
		$jy   += 4 * intdiv( $days, 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$jy  += intdiv( $days - 1, 365 );
			$days = ( $days - 1 ) % 365;
		}
		if ( $days < 186 ) {
			$jm = 1 + intdiv( $days, 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + intdiv( $days - 186, 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}
		return array( $jy, $jm, $jd );
	}

	/**
	 * Convert a Jalali (Solar Hijri) calendar date to Gregorian.
	 *
	 * @return array{0:int,1:int,2:int}
	 */
	public static function to_gregorian( int $jy, int $jm, int $jd ): array {
		$jy   += 1595;
		$days  = -355668 + ( 365 * $jy ) + ( intdiv( $jy, 33 ) * 8 ) + intdiv( ( $jy % 33 ) + 3, 4 ) + $jd + ( $jm < 7 ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 ) + 186 );
		$gy    = 400 * intdiv( $days, 146097 );
		$days %= 146097;
		if ( $days > 36524 ) {
			$gy   += 100 * intdiv( --$days, 36524 );
			$days %= 36524;
			if ( $days >= 365 ) {
				++$days;
			}
		}
		$gy   += 4 * intdiv( $days, 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$gy  += intdiv( $days - 1, 365 );
			$days = ( $days - 1 ) % 365;
		}
		$gd    = $days + 1;
		$leap  = ( ( 0 === $gy % 4 && 0 !== $gy % 100 ) || 0 === $gy % 400 ) ? 29 : 28;
		$sal_a = array( 0, 31, $leap, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
		$gm    = 1;
		while ( $gm <= 12 && $gd > $sal_a[ $gm ] ) {
			$gd -= $sal_a[ $gm ];
			++$gm;
		}
		return array( $gy, $gm, $gd );
	}

	/** Check whether a Jalali year is a leap year using the Gregorian roundtrip. */
	public static function is_leap_jalali( int $jy ): bool {
		list( $gy, $gm, $gd ) = self::to_gregorian( $jy, 12, 30 );
		return self::to_jalali( $gy, $gm, $gd ) === array( $jy, 12, 30 );
	}

	/** Validate a Jalali calendar date triplet. */
	public static function valid_jalali( int $jy, int $jm, int $jd ): bool {
		if ( $jy < 1200 || $jy > 1600 || $jm < 1 || $jm > 12 || $jd < 1 ) {
			return false;
		}
		$max_day = $jm <= 6 ? 31 : ( $jm <= 11 ? 30 : ( self::is_leap_jalali( $jy ) ? 30 : 29 ) );
		return $jd <= $max_day;
	}

	/** Parse a Jalali date string (YYYY/MM/DD or YYYY-MM-DD) into a Gregorian YYYY-MM-DD string. */
	public static function parse_jalali_to_gregorian( string $input ): string {
		$normalized = trim( Normalizer::latin( $input ) );
		if ( 1 !== preg_match( '/^(\d{4})[\/-](\d{1,2})[\/-](\d{1,2})$/D', $normalized, $matches ) ) {
			return '';
		}
		$jy = (int) $matches[1];
		$jm = (int) $matches[2];
		$jd = (int) $matches[3];
		if ( ! self::valid_jalali( $jy, $jm, $jd ) ) {
			return '';
		}
		list( $gy, $gm, $gd ) = self::to_gregorian( $jy, $jm, $jd );
		return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
	}

	/** Format Gregorian date/time components using PHP-style format tokens rendered in Jalali. */
	public static function format_parts(
		string $format,
		int $gy,
		int $gm,
		int $gd,
		int $hour = 0,
		int $min = 0,
		int $sec = 0,
		int $weekday = 0,
		bool $persian_digits = true
	): string {
		list( $jy, $jm, $jd ) = self::to_jalali( $gy, $gm, $gd );
		$leap                 = self::is_leap_jalali( $jy );
		$days_in_month        = $jm <= 6 ? 31 : ( $jm <= 11 ? 30 : ( $leap ? 30 : 29 ) );
		$day_of_year          = $jm <= 6 ? ( ( $jm - 1 ) * 31 + $jd - 1 ) : ( 186 + ( $jm - 7 ) * 30 + $jd - 1 );
		$hour12               = $hour % 12;
		if ( 0 === $hour12 ) {
			$hour12 = 12;
		}
		$month_name = self::MONTHS[ $jm ] ?? '';
		$day_name   = self::WEEKDAYS[ $weekday ] ?? '';
		$out        = '';
		$len        = strlen( $format );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $format[ $i ];
			if ( '\\' === $ch ) {
				++$i;
				if ( $i < $len ) {
					$out .= $format[ $i ];
				}
				continue;
			}
			$out .= match ( $ch ) {
				'Y'      => sprintf( '%04d', $jy ),
				'y'      => sprintf( '%02d', abs( $jy ) % 100 ),
				'm'      => sprintf( '%02d', $jm ),
				'n'      => (string) $jm,
				'F', 'M' => $month_name,
				'd'      => sprintf( '%02d', $jd ),
				'j'      => (string) $jd,
				'S'      => '',
				'l', 'D' => $day_name,
				'H'      => sprintf( '%02d', $hour ),
				'G'      => (string) $hour,
				'h'      => sprintf( '%02d', $hour12 ),
				'g'      => (string) $hour12,
				'i'      => sprintf( '%02d', $min ),
				's'      => sprintf( '%02d', $sec ),
				'a', 'A' => ( '' !== $out && ! ctype_space( substr( $out, -1 ) ) ? ' ' : '' ) . ( $hour < 12 ? 'ق.ظ' : 'ب.ظ' ),
				't'      => (string) $days_in_month,
				'L'      => $leap ? '1' : '0',
				'z'      => (string) $day_of_year,
				default  => $ch,
			};
		}
		return $persian_digits ? Normalizer::fa( $out ) : $out;
	}

	/** Format a localized offset timestamp (matching WordPress date_i18n semantics) in Jalali. */
	public static function format_local_timestamp( string $format, int $offset_timestamp, bool $persian_digits = true ): string {
		$gy      = (int) gmdate( 'Y', $offset_timestamp );
		$gm      = (int) gmdate( 'n', $offset_timestamp );
		$gd      = (int) gmdate( 'j', $offset_timestamp );
		$hour    = (int) gmdate( 'G', $offset_timestamp );
		$min     = (int) gmdate( 'i', $offset_timestamp );
		$sec     = (int) gmdate( 's', $offset_timestamp );
		$weekday = (int) gmdate( 'w', $offset_timestamp );
		return self::format_parts( $format, $gy, $gm, $gd, $hour, $min, $sec, $weekday, $persian_digits );
	}

	/** Format a real Unix timestamp in the site timezone using the Jalali calendar. */
	public static function format_timestamp( string $format, int $unix_timestamp, bool $persian_digits = true ): string {
		if ( $unix_timestamp <= 0 ) {
			return '';
		}
		$dt = ( new \DateTimeImmutable( '@' . $unix_timestamp ) )->setTimezone( wp_timezone() );
		return self::format_parts(
			$format,
			(int) $dt->format( 'Y' ),
			(int) $dt->format( 'n' ),
			(int) $dt->format( 'j' ),
			(int) $dt->format( 'G' ),
			(int) $dt->format( 'i' ),
			(int) $dt->format( 's' ),
			(int) $dt->format( 'w' ),
			$persian_digits
		);
	}

	/** Format a WooCommerce order WC_DateTime object in the Jalali calendar. */
	public static function format_order_date( ?\WC_DateTime $dt, string $format = 'j F Y', bool $persian_digits = true ): string {
		if ( null === $dt ) {
			return '';
		}
		return self::format_local_timestamp( $format, (int) $dt->getOffsetTimestamp(), $persian_digits );
	}

	/**
	 * Convert human-readable date_i18n() outputs to Jalali while keeping machine/ISO/form formats untouched.
	 */
	public static function filter_date_i18n( mixed $date, mixed $format, mixed $timestamp, mixed $gmt ): string {
		unset( $gmt );
		$out = is_scalar( $date ) ? (string) $date : '';
		if ( is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $out;
		}
		$fmt = is_string( $format ) ? trim( $format ) : '';
		$ts  = is_numeric( $timestamp ) ? (int) $timestamp : 0;
		if ( '' === $fmt || $ts <= 0 ) {
			return $out;
		}
		if ( in_array( $fmt, self::MACHINE_FORMATS, true ) || 1 === preg_match( '/^Y-m-d(?:$|\\\\T| H:i:s)/', $fmt ) ) {
			return $out;
		}
		$tokens = (string) preg_replace( '/\\\\./', '', $fmt );
		if ( 1 === preg_match( '/[OPTeZcrUu]/', $tokens ) || 1 === preg_match( '/^D,\s*d\s+M\s+Y/', $fmt ) ) {
			return $out;
		}
		$has_year  = ( 1 === preg_match( '/[Yy]/', $tokens ) );
		$has_month = ( 1 === preg_match( '/[FMmn]/', $tokens ) );
		$has_day   = ( 1 === preg_match( '/[dj]/', $tokens ) );
		if ( ( (int) $has_year + (int) $has_month + (int) $has_day ) < 2 || ! $has_month ) {
			return $out;
		}
		if ( str_contains( $fmt, 'jS' ) && ( str_contains( $fmt, '\o\f' ) || 1 === preg_match( '/\bof\b/', $tokens ) ) ) {
			$fmt = 'l j F Y، H:i';
		}
		return self::format_local_timestamp( $fmt, $ts, true );
	}
}
