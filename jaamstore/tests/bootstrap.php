<?php
/**
 * بوت‌استرپ تست‌های PHPUnit برای قالب جم استور.
 *
 * تست‌های Unit خالص (بدون وردپرس) روی نرمال‌ساز/مپر/سانیتایزرها کار می‌کنند و
 * به استاب‌های حداقلی توابع وردپرس نیاز دارند (همین فایل). پوشه Integration
 * در فاز ۵/۶ روی WP_UnitTestCase فعال می‌شود (README همان پوشه).
 *
 * @package JaamStore\Tests
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	// استاب‌های حداقلی توابع وردپرس مورد نیاز کلاس‌های pure.
	if ( ! function_exists( 'get_option' ) ) {
		function get_option( $key, $default = false ) { // phpcs:ignore
			return $GLOBALS['jaam_test_options'][ $key ] ?? $default;
		}
	}
	if ( ! function_exists( 'update_option' ) ) {
		function update_option( $key, $value, $autoload = null ) { // phpcs:ignore
			// رفتار واقعی وردپرس: مقدار بدون تغییر false برمی‌گرداند.
			if ( isset( $GLOBALS['jaam_test_options'][ $key ] ) && $GLOBALS['jaam_test_options'][ $key ] === $value ) {
				return false;
			}
			$GLOBALS['jaam_test_options'][ $key ] = $value;
			return true;
		}
	}
	if ( ! function_exists( 'delete_option' ) ) {
		function delete_option( $key ) { // phpcs:ignore
			unset( $GLOBALS['jaam_test_options'][ $key ] );
			return true;
		}
	}
	if ( ! function_exists( 'wp_strip_all_tags' ) ) {
		function wp_strip_all_tags( $text ) { // phpcs:ignore
			return trim( strip_tags( (string) $text ) );
		}
	}
	if ( ! function_exists( 'wp_json_encode' ) ) {
		function wp_json_encode( $data, $options = 0, $depth = 512 ) { // phpcs:ignore
			return json_encode( $data, $options, $depth );
		}
	}
	// ترجمه حداقلی (فاز ۵: کلاس‌های جدید نام‌فضادار __() صدا می‌زنند).
	if ( ! function_exists( '__' ) ) {
		function __( $text, $domain = 'default' ) { // phpcs:ignore
			return $text;
		}
	}
	if ( ! function_exists( 'esc_html__' ) ) {
		function esc_html__( $text, $domain = 'default' ) { // phpcs:ignore
			return $text;
		}
	}
	if ( ! function_exists( '_e' ) ) {
		function _e( $text, $domain = 'default' ) { // phpcs:ignore
			echo $text;
		}
	}
	if ( ! function_exists( 'sanitize_text_field' ) ) {
		function sanitize_text_field( $str ) { // phpcs:ignore
			// عین هسته وردپرس: آرایه/آبجکت ورودی رشتهٔ خالی می‌دهد (بدون هشدار).
			if ( is_array( $str ) || is_object( $str ) ) {
				return '';
			}
			$str = strip_tags( (string) $str );
			$str = (string) preg_replace( '/[\r\n\t ]+/', ' ', $str );
			return trim( $str );
		}
	}
	if ( ! function_exists( 'sanitize_textarea_field' ) ) {
		function sanitize_textarea_field( $str ) { // phpcs:ignore
			return trim( strip_tags( (string) $str ) );
		}
	}
	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ) { // phpcs:ignore
			return (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', strtolower( (string) $key ) );
		}
	}
	if ( ! function_exists( 'sanitize_email' ) ) {
		function sanitize_email( $email ) { // phpcs:ignore
			return trim( (string) preg_replace( '/\s+/', '', (string) $email ) );
		}
	}
	if ( ! function_exists( 'wp_kses' ) ) {
		function wp_kses( $data, $allowed = [] ) { // phpcs:ignore
			$tags = '';
			foreach ( array_keys( (array) $allowed ) as $tag ) {
				$tags .= '<' . $tag . '>';
			}
			return trim( strip_tags( (string) $data, $tags ) );
		}
	}
	if ( ! function_exists( 'wp_kses_post' ) ) {
		function wp_kses_post( $data ) { // phpcs:ignore
			$allowed = '<p><a><strong><b><em><i><ul><ol><li><blockquote><br>';
			return trim( strip_tags( (string) $data, $allowed ) );
		}
	}
	if ( ! function_exists( 'sanitize_url' ) ) {
		function sanitize_url( $url ) { // phpcs:ignore
			$url = trim( (string) $url );
			if ( '' === $url ) {
				return '';
			}
			// شبیه‌سازی رفتار وردپرس: پروتکل‌های غیرمجاز (javascript: و…) حذف می‌شوند.
			if ( preg_match( '#^([a-z][a-z0-9+.\-]*):#i', $url, $m ) ) {
				$scheme = strtolower( $m[1] );
				if ( ! in_array( $scheme, [ 'http', 'https', 'mailto', 'tel' ], true ) ) {
					return '';
				}
			}
			return str_replace( [ '"', "'", '<', '>', ' ' ], '', $url );
		}
	}
	if ( ! function_exists( 'esc_url' ) ) {
		function esc_url( $url ) { // phpcs:ignore
			return sanitize_url( $url );
		}
	}
	if ( ! function_exists( 'esc_html' ) ) {
		function esc_html( $text ) { // phpcs:ignore
			return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
		}
	}
	if ( ! function_exists( 'esc_attr' ) ) {
		function esc_attr( $text ) { // phpcs:ignore
			return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
		}
	}
	if ( ! function_exists( 'esc_js' ) ) {
		function esc_js( $text ) { // phpcs:ignore — escape حداقلی برای رشته JS تک‌نقل‌قولی.
			$safe = preg_replace( '/[\r\n\t]+/', ' ', (string) $text );
			return str_replace( "'", "\\'", $safe ?? '' );
		}
	}
	if ( ! function_exists( 'wp_unslash' ) ) {
		function wp_unslash( $value ) { // phpcs:ignore
			return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value );
		}
	}
	if ( ! function_exists( 'get_post_meta' ) ) {
		function get_post_meta( $id, $key, $single = false ) { // phpcs:ignore
			return $GLOBALS['jaam_test_meta'][ (int) $id ][ $key ] ?? ( $single ? '' : [] );
		}
	}
	if ( ! function_exists( 'update_post_meta' ) ) {
		function update_post_meta( $id, $key, $value ) { // phpcs:ignore
			$GLOBALS['jaam_test_meta'][ (int) $id ][ $key ] = $value;
			return true;
		}
	}
	if ( ! function_exists( 'get_term_meta' ) ) {
		function get_term_meta( $id, $key, $single = false ) { // phpcs:ignore
			return $GLOBALS['jaam_test_term_meta'][ (int) $id ][ $key ] ?? ( $single ? '' : [] );
		}
	}
	if ( ! function_exists( 'update_term_meta' ) ) {
		function update_term_meta( $id, $key, $value ) { // phpcs:ignore
			$GLOBALS['jaam_test_term_meta'][ (int) $id ][ $key ] = $value;
			return true;
		}
	}
	if ( ! function_exists( 'wc_get_product' ) ) {
		function wc_get_product( $id ) { // phpcs:ignore
			return $GLOBALS['jaam_test_products'][ (int) $id ] ?? false;
		}
	}
	if ( ! function_exists( 'get_template_directory_uri' ) ) {
		function get_template_directory_uri() { // phpcs:ignore
			return '';
		}
	}
}

// PSR-4 قالب (همان mapping Bootstrap).
spl_autoload_register( static function ( string $class ): void {
	$prefix = 'JaamStore\\';
	if ( 0 !== strpos( $class, $prefix ) ) {
		return;
	}
	$relative = substr( $class, strlen( $prefix ) );
	$relative = str_replace( '\\', '/', $relative );
	$file = dirname( __DIR__ ) . '/inc/' . $relative . '.php';
	if ( is_file( $file ) ) {
		require_once $file;
	}
} );
