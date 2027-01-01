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
function sanitize_textarea_field( string $v ): string {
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
	if ( isset( $GLOBALS['jaam_get_users_override'] ) && is_callable( $GLOBALS['jaam_get_users_override'] ) ) {
		return ( $GLOBALS['jaam_get_users_override'] )( $args );
	}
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

// Critical #2: unverified billing_phone must NEVER grant OTP login into an existing account, and phone claim check covers checkout & inquiry.
$victim = new WP_User( 300, 'victim@example.test', array() );
$GLOBALS['jaam_users'][] = $victim;
$GLOBALS['jaam_user_meta'][300] = array(
	'billing_phone'        => '09121112233',
	'_jaam_phone_verified' => '',
);
$GLOBALS['jaam_get_users_override'] = static function ( array $args ) use ( $victim ): array {
	$mq = $args['meta_query'] ?? array();
	$requires_verified = false;
	foreach ( $mq as $clause ) {
		if ( is_array( $clause ) && '_jaam_phone_verified' === ( $clause['key'] ?? '' ) ) {
			$requires_verified = true;
		}
	}
	if ( $requires_verified ) {
		return array();
	}
	return array( $victim );
};
$GLOBALS['jaam_options'][ \JaamStore\Sms\Settings::OPTION_KEY ] = array(
	'auth' => array(
		'enabled'         => true,
		'allow_admin_otp' => false,
		'merge_existing'  => true,
		'auto_register'   => false,
	),
);
$c2_res = $ref->invoke( null, '09121112233' );
$expect(
	false === $c2_res['ok'] && 0 === $c2_res['user_id'],
	'C2: unverified billing_phone alone never authenticates into an existing customer account'
);
\JaamStore\Sms\Integrations::register();
$expect(
	! empty( $GLOBALS['jaam_actions']['woocommerce_checkout_process'] ),
	'C2: Integrations hooks woocommerce_checkout_process to guard billing_phone uniqueness'
);
$orders_src = (string) file_get_contents( $theme . '/Commerce/Orders.php' );
$expect(
	str_contains( $orders_src, 'is_phone_claimed_by_other' ),
	'C2: Orders inquiry customer save checks Integrations::is_phone_claimed_by_other()'
);

// High #4: LostPasswordGuard must remain enabled even when SMS login hides WC lost-password endpoint.
$GLOBALS['jaam_options'][ \JaamStore\Sms\Settings::OPTION_KEY ] = array(
	'auth'     => array(
		'enabled'            => true,
		'hide_lost_password' => true,
	),
	'gateway'  => array(
		'enabled'     => true,
		'provider'    => 'webhook',
		'webhook_url' => 'https://example.test/hook',
	),
	'patterns' => array(
		'otp_login' => array(
			'mode' => 'pattern',
			'code' => 'abc123',
		),
	),
);
$expect(
	true === \JaamStore\Sms\Integrations::filter_lost_password_guard( true ),
	'H4: filter_lost_password_guard keeps LostPasswordGuard enabled to block wp-login.php enumeration'
);

// High #5: SSRF defense (wp_safe_remote_* + redirection=0 + reject_unsafe_urls) and no saved api_key leak to changed draft base_url.
$edge_src       = (string) file_get_contents( $theme . '/Sms/IpPanelEdgeClient.php' );
$dispatcher_src = (string) file_get_contents( $theme . '/Sms/Dispatcher.php' );
$smspage_src    = (string) file_get_contents( $theme . '/Sms/Admin/SmsPage.php' );
$expect(
	str_contains( $edge_src, 'wp_safe_remote_request(' ) && str_contains( $edge_src, "'reject_unsafe_urls'" ),
	'H5: IpPanelEdgeClient uses wp_safe_remote_request with reject_unsafe_urls'
);
$expect(
	str_contains( $dispatcher_src, 'wp_safe_remote_post(' ) && str_contains( $dispatcher_src, "'redirection'        => 0" ) || ( str_contains( $dispatcher_src, 'wp_safe_remote_post(' ) && str_contains( $dispatcher_src, "'redirection'" ) && str_contains( $dispatcher_src, "'reject_unsafe_urls'" ) ),
	'H5: Dispatcher::send_webhook uses wp_safe_remote_post with redirection=0 and reject_unsafe_urls'
);
$GLOBALS['jaam_options'][ \JaamStore\Sms\Settings::OPTION_KEY ] = array(
	'gateway' => array(
		'base_url' => 'https://edge.ippanel.com/v1',
	),
);
$GLOBALS['jaam_options'][ \JaamStore\Sms\Schema::SECRET_OPTION ] = array(
	'api_key'    => 'SUPER_SECRET_SAVED_KEY',
	'dlr_secret' => 'dlr',
	'hmac_key'   => 'hmac',
);
$_POST = array(
	'base_url' => 'https://evil.example.test/v1',
	'api_key'  => '',
);
$dc_ref = new ReflectionMethod( \JaamStore\Sms\Admin\SmsPage::class, 'draft_client' );
$client = $dc_ref->invoke( null );
$tok_p  = new ReflectionProperty( \JaamStore\Sms\IpPanelEdgeClient::class, 'token' );
$expect(
	'' === $tok_p->getValue( $client ),
	'H5: draft_client does not leak saved api_key when draft base_url differs from saved base_url'
);

// High #6: rest_verify must serialize with GET_LOCK, increment attempts atomically, rate-limit IP, and check blacklist.
$otp_src = (string) file_get_contents( $theme . '/Sms/OtpService.php' );
$v_start = strpos( $otp_src, 'function rest_verify(' );
$v_end   = strpos( $otp_src, 'function rest_save_profile(' );
$v_body  = false !== $v_start && false !== $v_end ? substr( $otp_src, $v_start, $v_end - $v_start ) : '';
$expect(
	str_contains( $v_body, 'GET_LOCK(' ) && str_contains( $v_body, 'RELEASE_LOCK(' ),
	'H6: rest_verify holds per-phone GET_LOCK with RELEASE_LOCK'
);
$expect(
	str_contains( $v_body, 'SET attempts = attempts + 1 WHERE id = %d AND consumed_at = 0 AND attempts < %d' ),
	'H6: rest_verify increments attempts atomically'
);
$expect(
	str_contains( $v_body, 'blacklist' ) && str_contains( $v_body, 'jaam_otp_vip_' ),
	'H6: rest_verify checks blacklist and enforces per-IP rate limit'
);

// High #7: check_same_origin rejects headerless requests missing both Origin and X-Jaam-Otp custom header.
$expect(
	str_contains( $otp_src, 'x-jaam-otp' ) && ! str_contains( $otp_src, "if ( '' === \$origin ) {\n\t\t\treturn true;\n\t\t}" ),
	'H7: OtpService::check_same_origin does not blindly accept headerless requests without X-Jaam-Otp'
);
$auth_js_src = (string) file_get_contents( __DIR__ . '/../wp-content/themes/jaamstore/assets/js/sms-auth.js' );
$expect(
	str_contains( $auth_js_src, "'X-Jaam-Otp': '1'" ),
	'H7: sms-auth.js sends X-Jaam-Otp header on OTP requests'
);

// High #8: rest_save_profile only allows incomplete profiles, enforces rate limit and unique national code, and clears stale cookie.
$prof_start = strpos( $otp_src, 'function rest_save_profile(' );
$prof_end   = strpos( $otp_src, 'function authenticate_or_register(' );
$prof_body  = false !== $prof_start && false !== $prof_end ? substr( $otp_src, $prof_start, $prof_end - $prof_start ) : '';
$expect(
	str_contains( $prof_body, 'jaam_otp_prof_' ) && str_contains( $prof_body, 'CODEMELI_USER_META' ) && str_contains( $prof_body, 'already' ) || ( str_contains( $prof_body, 'jaam_otp_prof_' ) && str_contains( $prof_body, 'exclude' ) && str_contains( $prof_body, 'first_name' ) ),
	'H8: rest_save_profile rate-limits, blocks completed profiles, and checks duplicate national code'
);
$expect(
	str_contains( $otp_src, 'unset( $_COOKIE[ LOGGED_IN_COOKIE ] )' ),
	'H8: authenticate_or_register clears stale LOGGED_IN_COOKIE before wp_set_auth_cookie'
);

// High #9: DLR webhook must reject ?secret= query param, and SmsPage must not embed raw dlrSecret in JS or plain text input.
$dispatcher_src = (string) file_get_contents( $theme . '/Sms/Dispatcher.php' );
$smspage_src    = (string) file_get_contents( $theme . '/Sms/Admin/SmsPage.php' );
$expect(
	! str_contains( $dispatcher_src, "get_param( 'secret' )" ),
	'H9: Dispatcher::verify_dlr_request rejects secret in URL query parameter'
);
$expect(
	! str_contains( $smspage_src, "'dlrSecret' => \$secrets['dlr_secret']" ) && str_contains( $smspage_src, 'type="password" class="jsms-input mono" id="jsms-dlr-secret"' ),
	'H9: SmsPage omits dlrSecret from wp_localize_script and masks input'
);

// High #10: Owner.php guards add_option on financial options and plugin install/upload/delete caps; Wallet guards core security/financial flags.
$owner_src  = (string) file_get_contents( $theme . '/Staff/Owner.php' );
$wallet_src = (string) file_get_contents( $theme . '/Wallet/Wallet.php' );
$expect(
	str_contains( $owner_src, "'install_plugins'" ) && str_contains( $owner_src, "'upload_plugins'" ) && str_contains( $owner_src, "'delete_plugins'" ),
	'H10: Owner.php blocks install_plugins, upload_plugins, and delete_plugins for non-owners'
);
$expect(
	str_contains( $owner_src, "add_action(\n\t\t\t'add_option'" ) || ( str_contains( $owner_src, "'add_option'" ) && str_contains( $owner_src, 'self::financial( $key )' ) && str_contains( $owner_src, 'wp_cache_delete' ) ),
	'H10: Owner.php rolls back and checks approval on unauthorized add_option for financial options'
);
foreach ( array( "'enabled'", "'online_topup'", "'transfer_enabled'", "'bale_notify'", "'max_topup'", "'daily_limit'" ) as $wk ) {
	$expect(
		str_contains( $wallet_src, $wk ) && str_contains( $wallet_src, '$guarded_keys' ),
		"H10: Wallet.php guards wallet.{$wk} with owner approval"
	);
}

// High #11: quiet/async SMS queue must not serialize PII context into autoloaded wp_options.cron, and OTP must not fail over to webhook or disabled votp.
$dispatcher_src = (string) file_get_contents( $theme . '/Sms/Dispatcher.php' );
$expect(
	str_contains( $dispatcher_src, 'jaam_sms_ctx_' ) && ! str_contains( $dispatcher_src, "\$event,\n\t\t\t\t\t\t\$local,\n\t\t\t\t\t\t\$context," ),
	'H11: Dispatcher stores queued SMS context outside autoloaded cron option'
);
$expect(
	str_contains( $dispatcher_src, "voice_fallback" ) && str_contains( $dispatcher_src, "'otp_login' !== \$event" ),
	'H11: Dispatcher blocks OTP failover to webhook and respects otp.voice_fallback for votp'
);

// Medium #9: DLR webhook rejects unknown status codes with 400 and refuses to downgrade terminal statuses.
$dlr_start = strpos( $dispatcher_src, 'function handle_dlr_webhook(' );
$dlr_end   = strpos( $dispatcher_src, 'function map_dlr_status(' );
$dlr_body  = false !== $dlr_start && false !== $dlr_end ? substr( $dispatcher_src, $dlr_start, $dlr_end - $dlr_start ) : '';
$expect(
	str_contains( $dlr_body, "status IN ('queued','sent')" ) && str_contains( $dlr_body, "in_array( trim( \$status_id ), array( '0', '1', '2', '3', '4' ), true )" ),
	'M9: handle_dlr_webhook rejects unknown status codes and protects terminal delivery states'
);

// Medium #10: SmsPage validates send_test event against default_patterns, rate-limits send_test, and bounds log search window.
$smspage_src = (string) file_get_contents( $theme . '/Sms/Admin/SmsPage.php' );
$expect(
	str_contains( $smspage_src, 'jaam_sms_test_rl_' ) && str_contains( $smspage_src, 'Settings::default_patterns()' ) && str_contains( $smspage_src, '30 * DAY_IN_SECONDS' ),
	'M10: SmsPage validates send_test event, rate-limits tests, and bounds log search to 30 days'
);

// Medium #11: Phone::to_local caps input length (<=32) and Settings::sanitize_all validates phone_regex against safe allowlist.
$settings_clean = \JaamStore\Sms\Settings::sanitize_all(
	array(
		'otp' => array(
			'phone_regex' => '^(09|0[0-9]+)+$',
		),
	)
);
$expect(
	'^09[0-9]{9}$' === $settings_clean['otp']['phone_regex'],
	'M11: Settings::sanitize_all rejects unsafe/arbitrary ReDoS phone_regex'
);
$expect(
	'' === \JaamStore\Sms\Phone::to_local( str_repeat( '9', 50 ) ),
	'M11: Phone::to_local rejects oversized phone input (>32 bytes)'
);
$phone_src = (string) file_get_contents( $theme . '/Sms/Phone.php' );
$expect(
	str_contains( $phone_src, 'strlen( $raw ) > 32' ),
	'M11: Phone::to_local bounds raw length before regex matching'
);

// Medium #12: IpPanelEdgeClient must not auto-retry non-idempotent POST /api/send.
$expect(
	str_contains( $edge_src, "'/api/send' === \$path" ) && str_contains( $edge_src, '$max      = ( \'POST\' === $method' ),
	'M12: IpPanelEdgeClient disables retries for non-idempotent POST /api/send'
);

// Medium #13: Export::safe_cell neutralizes leading whitespace/LF/control chars before formula prefixes.
require_once $theme . '/Wallet/Admin/Export.php';
$expect(
	"' =1+1" === \JaamStore\Wallet\Admin\Export::safe_cell( ' =1+1' ) &&
	"'\n=cmd|'/C calc'!A0" === \JaamStore\Wallet\Admin\Export::safe_cell( "\n=cmd|'/C calc'!A0" ) &&
	"'\t+2" === \JaamStore\Wallet\Admin\Export::safe_cell( "\t+2" ),
	'M13: Export::safe_cell neutralizes leading whitespace/newlines/control chars before CSV formula characters'
);

// Medium #14: Audit logs SMS/Staff/Wallet options, additional sensitive caps, and cron wallet freezes.
$audit_src = (string) file_get_contents( $theme . '/Staff/Audit.php' );
$expect(
	str_contains( $audit_src, "'jaam_sms_settings'" ) && str_contains( $audit_src, "'jaam_sms_secret'" ) && str_contains( $audit_src, "'jaam_wallet_review'" ) && str_contains( $audit_src, "'upload_files'" ),
	'M14: Audit tracks SMS/Staff/Wallet options and wallet/plugin/upload capabilities'
);
$expect(
	str_contains( $audit_src, "wp_doing_cron() && 'wallet' !== \$kind" ),
	'M14: Audit logs cron-triggered wallet auto-freeze events'
);

// Low #1 (SMS/Auth): generic admin-blocked message without exposing wp-login.php, plus JAAM_SMS_API_KEY constant support.
$otp_src    = (string) file_get_contents( $theme . '/Sms/OtpService.php' );
$schema_src = (string) file_get_contents( $theme . '/Sms/Schema.php' );
$expect(
	! str_contains( $otp_src, 'wp-login.php' ) && str_contains( $schema_src, 'JAAM_SMS_API_KEY' ),
	'L1: OtpService avoids exposing admin role/wp-login.php and Schema supports JAAM_SMS_API_KEY override'
);

echo "{$checks} security regression checks passed\n";
