<?php
/**
 * JaamStore theme bootstrap entry point.
 *
 * Contract (phase 1 step 1, section 3.2): this file contains ONLY the
 * extra-header registration, the version guard, the PSR-4 autoloader
 * for JaamStore\ and the call to Bootstrap::boot(). It is written in
 * PHP 7.4-compatible syntax so an older PHP reaches the guard and gets
 * a clear Persian admin notice instead of a parse fatal. Everything
 * under inc/ may use PHP 8.4 syntax because it is loaded only after
 * the guard passes.
 *
 * @package JaamStore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the custom compatibility header with WordPress (00/02
 * section 2) so get_file_data( ..., 'theme' ) and WP_Theme expose it.
 * Registered before the version guard: header registration is inert
 * and must also work on an incompatible runtime.
 */
add_filter(
	'extra_theme_headers',
	static function ( $headers ) {
		$headers   = is_array( $headers ) ? $headers : array();
		$headers[] = 'Requires JaamStore Core';
		return array_values( array_unique( $headers ) );
	}
);

$jaamstore_wp_version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '0';

if ( version_compare( PHP_VERSION, '8.4', '<' ) || version_compare( $jaamstore_wp_version, '7.2', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( function_exists( 'current_user_can' )
				&& ! current_user_can( 'activate_plugins' )
				&& ! current_user_can( 'manage_woocommerce' )
				&& ! current_user_can( 'jaam_manage_storefront' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>'
				. esc_html__( 'قالب جم استور برای اجرا به PHP نسخه 8.4 یا بالاتر و وردپرس نسخه 7.2 یا بالاتر نیاز دارد. سرویس‌های قالب ثبت نشده‌اند؛ لطفاً محیط را به‌روز کنید.', 'jaamstore' )
				. '</p></div>';
		}
	);
	return;
}
unset( $jaamstore_wp_version );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'JaamStore\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		// Class-name containment (security S-9): only a plain PSR-4
		// name may become a path; ".." segments never reach require.
		if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $relative ) ) {
			return;
		}
		$base = realpath( __DIR__ . '/inc' );
		$file = __DIR__ . '/inc/' . str_replace( '\\', '/', $relative ) . '.php';
		$real = is_readable( $file ) ? realpath( $file ) : false;
		if ( false !== $base && false !== $real
			&& 0 === strpos( $real, $base . DIRECTORY_SEPARATOR ) ) {
			require_once $real;
		}
	}
);

\JaamStore\Bootstrap::boot();
