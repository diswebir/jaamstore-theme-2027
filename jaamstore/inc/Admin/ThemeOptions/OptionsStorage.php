<?php
declare( strict_types=1 );
/**
 * ذخیره‌سازی تنظیمات قالب جم‌استور.
 *
 * خواندن/ادغام با پیش‌فرض‌ها و ذخیره هر تب؛ تفکیک‌شده از OptionsSchema (فاساد).
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

namespace JaamStore\Admin\ThemeOptions;

final class OptionsStorage {

	/** کش درون‌درخواستی خروجی get_options (با اثر انگشت مقدار خام) — merge_defaults در هر فراخوانی تکرار نمی‌شود. */
	private static $merged_cache = null;

	private static $merged_fingerprint = null;

	/** کلید آپشن شمارنده revision (کنترل هم‌زمانی ذخیره تنظیمات). */
	private const REVISION_OPTION = 'jaamstore_options_rev';

	/** revision فعلی تنظیمات؛ با هر ذخیره موفق بالا می‌رود. */
	public static function revision(): int {
		$rev = function_exists( 'get_option' ) ? (int) get_option( self::REVISION_OPTION, 0 ) : 0;
		return max( 0, $rev );
	}

	/** بالا بردن revision؛ مقدار تازه برمی‌گردد. */
	public static function bump_revision(): int {
		$next = self::revision() + 1;
		if ( function_exists( 'update_option' ) ) {
			update_option( self::REVISION_OPTION, $next, false );
		}
		return $next;
	}

	public static function get_options(): array {
		$saved = [];
		if ( function_exists( 'get_option' ) ) {
			$raw = get_option( OptionsSchema::OPTION_KEY, [] );
			$saved = is_array( $raw ) ? $raw : [];
		}
		$fingerprint = md5( serialize( $saved ) );
		if ( null !== self::$merged_cache && self::$merged_fingerprint === $fingerprint ) {
			return self::$merged_cache;
		}
		$merged = self::merge_defaults( OptionsDefaults::defaults(), $saved );
		self::$merged_cache = $merged;
		self::$merged_fingerprint = $fingerprint;
		return $merged;
	}

	public static function get_section( string $section ): array {
		$options = self::get_options();
		return isset( $options[ $section ] ) && is_array( $options[ $section ] ) ? $options[ $section ] : [];
	}

	/** ادغام عمیق: آرایه‌های انجمنی بازگشتی، لیست‌ها (تکرارگرها) جایگزین می‌شوند. */
	public static function merge_defaults( array $defaults, array $saved ): array {
		$out = $defaults;
		foreach ( $saved as $key => $value ) {
			if ( isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && is_array( $value )
				&& ! self::is_sequential( $defaults[ $key ] ) && ! self::is_sequential( $value )
			) {
				$out[ $key ] = self::merge_defaults( $defaults[ $key ], $value );
			} else {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/* ---------------- ذخیره / بازنشانی ---------------- */
	private static function is_sequential( array $arr ): bool {
		if ( [] === $arr ) {
			return true;
		}
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}

	/** ذخیره یک تب (خروجی sanitize_section با $from_form=true). */
	public static function update_section( string $section, array $sanitized ): bool {
		if ( ! isset( OptionsSchema::sections()[ $section ] ) ) {
			return false;
		}
		$stored = [];
		if ( function_exists( 'get_option' ) ) {
			$raw = get_option( OptionsSchema::OPTION_KEY, [] );
			$stored = is_array( $raw ) ? $raw : [];
		}
		$existing = isset( $stored[ $section ] ) ? $stored[ $section ] : null;
		if ( $existing === $sanitized ) {
			// مقدار بدون تغییر: update_option وردپرس false می‌دهد ولی ذخیره موفق است.
			return true;
		}
		$stored[ $section ] = $sanitized;
		if ( ! function_exists( 'update_option' ) ) {
			return false;
		}
		// autoload=false: آپشن بزرگ تنظیمات نباید در هر بارگذاری وردپرس لود شود.
		if ( update_option( OptionsSchema::OPTION_KEY, $stored, false ) ) {
			self::bump_revision();
			return true;
		}
		// fallback: اگر مقدار تازه دقیقاً با مقدار ذخیره‌شده برابر است، موفق حساب شود.
		// مقایسه strict: برابری شل ('0' == 0 و…) می‌توانست ذخیره ناموفق را موفق جلوه دهد.
		$now = function_exists( 'get_option' ) ? get_option( OptionsSchema::OPTION_KEY, [] ) : [];
		$written = is_array( $now ) && isset( $now[ $section ] ) && $now[ $section ] === $sanitized;
		if ( $written ) {
			self::bump_revision();
		}
		return $written;
	}

	public static function reset_section( string $section ): bool {
		$defaults = OptionsDefaults::defaults();
		if ( ! isset( $defaults[ $section ] ) ) {
			return false;
		}
		return self::update_section( $section, $defaults[ $section ] );
	}
}
