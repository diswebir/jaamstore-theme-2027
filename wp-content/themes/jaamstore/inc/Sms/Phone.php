<?php
declare(strict_types=1);
namespace JaamStore\Sms;

/** Iranian mobile, sender line, and IP list normalization helpers. */
final class Phone {

	private const FA_AR_DIGITS = array(
		'۰' => '0',
		'۱' => '1',
		'۲' => '2',
		'۳' => '3',
		'۴' => '4',
		'۵' => '5',
		'۶' => '6',
		'۷' => '7',
		'۸' => '8',
		'۹' => '9',
		'٠' => '0',
		'١' => '1',
		'٢' => '2',
		'٣' => '3',
		'٤' => '4',
		'٥' => '5',
		'٦' => '6',
		'٧' => '7',
		'٨' => '8',
		'٩' => '9',
	);

	/** Convert Persian and Arabic-Indic digits into ASCII digits. */
	public static function normalize_digits( string $raw ): string {
		return strtr( $raw, self::FA_AR_DIGITS );
	}

	/** Normalize an Iranian mobile input into canonical 09xxxxxxxxx format, or empty string when invalid. */
	public static function to_local( string $raw, string $regex = '^09[0-9]{9}$' ): string {
		$clean = preg_replace( '/[\s\-()._]+/', '', self::normalize_digits( trim( $raw ) ) );
		if ( ! is_string( $clean ) || '' === $clean ) {
			return '';
		}
		if ( str_starts_with( $clean, '+98' ) ) {
			$clean = '0' . substr( $clean, 3 );
		} elseif ( str_starts_with( $clean, '0098' ) ) {
			$clean = '0' . substr( $clean, 4 );
		} elseif ( str_starts_with( $clean, '98' ) && 12 === strlen( $clean ) ) {
			$clean = '0' . substr( $clean, 2 );
		} elseif ( str_starts_with( $clean, '9' ) && 10 === strlen( $clean ) ) {
			$clean = '0' . $clean;
		}
		$pattern = '/' . str_replace( '/', '\/', trim( $regex, '/' ) ) . '/';
		$valid   = @preg_match( $pattern, $clean ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Guard against admin-entered malformed regex.
		if ( 1 === $valid ) {
			return $clean;
		}
		return 1 === preg_match( '/^09[0-9]{9}$/', $clean ) ? $clean : '';
	}

	/** Convert an Iranian mobile input into E.164 format (+989xxxxxxxxx) required by IPPanel Edge. */
	public static function to_e164( string $raw, string $regex = '^09[0-9]{9}$' ): string {
		$local = self::to_local( $raw, $regex );
		if ( '' === $local ) {
			return '';
		}
		return '+98' . ltrim( $local, '0' );
	}

	/** Convert a sender line (e.g. 3000505, +983000505, 00983000505) into E.164 format (+98...). */
	public static function sender_to_e164( string $raw ): string {
		$clean = preg_replace( '/[\s\-()._]+/', '', self::normalize_digits( trim( $raw ) ) );
		if ( ! is_string( $clean ) || '' === $clean ) {
			return '';
		}
		if ( str_starts_with( $clean, '+98' ) ) {
			$digits = substr( $clean, 3 );
		} elseif ( str_starts_with( $clean, '0098' ) ) {
			$digits = substr( $clean, 4 );
		} elseif ( str_starts_with( $clean, '98' ) && strlen( $clean ) >= 9 ) {
			$digits = substr( $clean, 2 );
		} elseif ( str_starts_with( $clean, '0' ) ) {
			$digits = ltrim( $clean, '0' );
		} else {
			$digits = $clean;
		}
		$digits = preg_replace( '/\D+/', '', $digits );
		if ( ! is_string( $digits ) || strlen( $digits ) < 4 ) {
			return '';
		}
		return '+98' . $digits;
	}

	/** Mask a phone number for privacy-safe admin logs (e.g. 0913***8763). */
	public static function mask( string $raw ): string {
		$local = self::to_local( $raw );
		if ( '' !== $local ) {
			return substr( $local, 0, 4 ) . '***' . substr( $local, -4 );
		}
		$clean = preg_replace( '/\D+/', '', self::normalize_digits( $raw ) );
		if ( ! is_string( $clean ) || strlen( $clean ) < 6 ) {
			return '***';
		}
		return substr( $clean, 0, 3 ) . '***' . substr( $clean, -3 );
	}

	/**
	 * Parse newline/comma/semicolon-separated phone numbers or IP addresses into unique trimmed entries.
	 *
	 * @return list<string>
	 */
	public static function parse_list( string $raw ): array {
		$parts = preg_split( '/[\r\n,;]+/', self::normalize_digits( $raw ) );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		$out = array();
		foreach ( $parts as $item ) {
			$val = trim( $item );
			if ( '' !== $val && ! in_array( $val, $out, true ) ) {
				$out[] = $val;
			}
		}
		return $out;
	}

	/**
	 * Parse a list of Iranian mobile numbers into unique canonical 09xxxxxxxxx values.
	 *
	 * @return list<string>
	 */
	public static function parse_mobiles( string $raw ): array {
		$out = array();
		foreach ( self::parse_list( $raw ) as $item ) {
			$local = self::to_local( $item );
			if ( '' !== $local && ! in_array( $local, $out, true ) ) {
				$out[] = $local;
			}
		}
		return $out;
	}

	/** Check whether a phone number or IP appears in a raw list string. */
	public static function matches_list( string $list_raw, string $phone_local, string $ip ): bool {
		foreach ( self::parse_list( $list_raw ) as $entry ) {
			if ( '' !== $ip && $entry === $ip ) {
				return true;
			}
			$entry_phone = self::to_local( $entry );
			if ( '' !== $phone_local && '' !== $entry_phone && $entry_phone === $phone_local ) {
				return true;
			}
		}
		return false;
	}

	/** Resolve a privacy-safe client IP address from the current request. */
	public static function client_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] )
			? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) )
			: '';
		return false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';
	}
}
