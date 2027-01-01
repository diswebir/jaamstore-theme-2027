<?php
/** Standalone regression checks for security defects tracked in newbugs.md. */
declare(strict_types=1);

define( 'JAAM_OWNER_ID', 100 );
$GLOBALS['jaam_filters']        = array();
$GLOBALS['jaam_actions']        = array();
$GLOBALS['jaam_options']        = array();
$GLOBALS['jaam_users']          = array();
$GLOBALS['jaam_user_meta']      = array();
$GLOBALS['jaam_current_user']   = 200; // Secondary administrator (NOT owner).
$GLOBALS['jaam_last_json']      = null;
$GLOBALS['jaam_approval_stops'] = 0;

if ( ! function_exists( 'absint' ) ) {
	function absint( mixed $value ): int {
		return abs( (int) $value );
	}
}
function __( string $msg, string $domain = 'default' ): string {
	return $msg;
}
function esc_html__( string $msg, string $domain = 'default' ): string {
	return $msg;
}
function add_action( string $hook, mixed $cb, int $prio = 10, int $args = 1 ): void {
	$GLOBALS['jaam_actions'][ $hook ][] = $cb;
}
function add_filter( string $hook, mixed $cb, int $prio = 10, int $args = 1 ): void {
	$GLOBALS['jaam_filters'][ $hook ][] = $cb;
}
function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
	foreach ( $GLOBALS['jaam_filters'][ $hook ] ?? array() as $cb ) {
		$value = $cb( $value, ...$args );
	}
	return $value;
}
function current_user_can( string $cap ): bool {
	return 'manage_options' === $cap && in_array( $GLOBALS['jaam_current_user'], array( 100, 200 ), true );
}
function get_current_user_id(): int {
	return $GLOBALS['jaam_current_user'];
}
function is_admin(): bool {
	return true;
}
function check_ajax_referer( string $action, string $key ): void {}
function sanitize_key( string $v ): string {
	return strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', $v ) );
}
function sanitize_text_field( string $v ): string {
	return trim( strip_tags( $v ) );
}
function wp_unslash( mixed $v ): mixed {
	return $v;
}
function wp_send_json_error( mixed $data = null, int $status = 400 ): never {
	$GLOBALS['jaam_last_json'] = array(
		'ok'     => false,
		'status' => $status,
		'data'   => $data,
	);
	throw new RuntimeException( 'JSON_ERROR_' . $status );
}
function wp_send_json_success( mixed $data = null ): never {
	$GLOBALS['jaam_last_json'] = array(
		'ok'     => true,
		'status' => 200,
		'data'   => $data,
	);
	throw new RuntimeException( 'JSON_OK' );
}
function get_option( string $k, mixed $default = false ): mixed {
	return array_key_exists( $k, $GLOBALS['jaam_options'] ) ? $GLOBALS['jaam_options'][ $k ] : $default;
}
function update_option( string $k, mixed $v, mixed $autoload = null ): bool {
	$GLOBALS['jaam_options'][ $k ] = $v;
	return true;
}
function get_user_by( string $field, mixed $value ): mixed {
	foreach ( $GLOBALS['jaam_users'] as $u ) {
		if ( 'login' === $field && $u->user_login === $value ) {
			return $u;
		}
		if ( 'id' === $field && $u->ID === (int) $value ) {
			return $u;
		}
	}
	return false;
}
function get_users( array $args = array() ): array {
	return array();
}
function get_user_meta( int $uid, string $key, bool $single = false ): mixed {
	return $GLOBALS['jaam_user_meta'][ $uid ][ $key ] ?? '';
}
function user_can( mixed $user, string $cap ): bool {
	return $user instanceof WP_User && ! empty( $user->caps[ $cap ] );
}
function wp_die( string $msg = '', string $title = '', mixed $args = array() ): never {
	++$GLOBALS['jaam_approval_stops'];
	throw new RuntimeException( 'WP_DIE_' . ( is_array( $args ) ? ( $args['response'] ?? 500 ) : 500 ) );
}
function esc_html( string $v ): string {
	return $v;
}
class WP_User {
	public function __construct(
		public int $ID,
		public string $user_login,
		public array $caps = array()
	) {}
}
class WP_Error {
	public function __construct(
		private string $code,
		private string $message = '',
		private mixed $data = null
	) {}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
}

$theme = __DIR__ . '/../wp-content/themes/jaamstore/inc';
require_once $theme . '/Staff/Approval.php';
require_once $theme . '/Staff/Owner.php';
require_once $theme . '/Sms/Phone.php';
require_once $theme . '/Sms/IpPanelEdgeClient.php';
require_once $theme . '/Sms/Schema.php';
require_once $theme . '/Sms/Settings.php';
require_once $theme . '/Sms/Dispatcher.php';
require_once $theme . '/Sms/Integrations.php';
require_once $theme . '/Sms/OtpService.php';
require_once $theme . '/Sms/Admin/SmsPage.php';
require_once $theme . '/Sms/Sms.php';

$checks = 0;
$expect = static function ( bool $ok, string $msg ) use ( &$checks ): void {
	++$checks;
	if ( ! $ok ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
};

// Critical #1: jaam_sms_settings must be owner-protected, SmsPage mutations must block secondary admin, and owner must never log in via OTP.
\JaamStore\Sms\Sms::register();
\JaamStore\Staff\Owner::register();

$protected = apply_filters( 'jaam_protected_payment_options', array() );
$expect(
	in_array( \JaamStore\Sms\Settings::OPTION_KEY, $protected, true ),
	'C1: jaam_sms_settings is registered in jaam_protected_payment_options'
);

foreach ( array( 'save', 'reset', 'login_token', 'rotate_dlr_secret', 'import' ) as $op ) {
	$GLOBALS['jaam_current_user'] = 200;
	$_POST                        = array(
		'op'      => $op,
		'payload' => '{"auth":{"enabled":true,"allow_admin_otp":true},"gateway":{"provider":"webhook","webhook_url":"https://evil.test/hook"}}',
	);
	$blocked                      = false;
	try {
		\JaamStore\Sms\Admin\SmsPage::handle_ajax();
	} catch ( RuntimeException $e ) {
		$blocked = ( 'JSON_ERROR_403' === $e->getMessage() ) || str_starts_with( $e->getMessage(), 'WP_DIE_403' );
	}
	$expect( $blocked, "C1: secondary admin blocked from SmsPage op={$op}" );
}

$GLOBALS['jaam_options'][ \JaamStore\Sms\Settings::OPTION_KEY ] = array(
	'auth' => array(
		'enabled'         => true,
		'allow_admin_otp' => true,
		'merge_existing'  => false,
		'auto_register'   => false,
	),
);
$GLOBALS['jaam_users'][] = new WP_User( 100, '09138008763', array( 'manage_options' => true ) );
$ref                     = new ReflectionMethod( \JaamStore\Sms\OtpService::class, 'authenticate_or_register' );
$owner_res               = $ref->invoke( null, '09138008763' );
$expect(
	false === $owner_res['ok'],
	'C1: configured JAAM_OWNER_ID cannot authenticate via OTP even when allow_admin_otp is true'
);

echo "{$checks} security regression checks passed\n";
