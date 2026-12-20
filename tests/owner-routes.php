<?php
/** Standalone checks for owner-only WooCommerce REST route matching. */
declare(strict_types=1);

define( 'JAAM_OWNER_ID', 123 );
$GLOBALS['jaam_route_filters'] = array();
$GLOBALS['jaam_current_user']  = 456;

function absint( mixed $value ): int {
	return abs( (int) $value );
}
function __( string $message, string $domain = 'default' ): string {
	return $message;
}
function add_action( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void {}
function add_filter( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['jaam_route_filters'][ $hook ][] = $callback;
}
function current_user_can( string $capability ): bool {
	return 'manage_options' === $capability && 123 === $GLOBALS['jaam_current_user'];
}
function get_current_user_id(): int {
	return $GLOBALS['jaam_current_user'];
}
final class WP_Error {
	public function __construct( private string $code ) {}
	public function get_error_code(): string {
		return $this->code;
	}
}

require __DIR__ . '/../wp-content/themes/jaamstore/inc/Staff/Approval.php';
require __DIR__ . '/../wp-content/themes/jaamstore/inc/Staff/Owner.php';
\JaamStore\Staff\Owner::register();

$checks = 0;
$expect  = static function ( bool $condition, string $message ) use ( &$checks ): void {
	++$checks;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
};
$filter = $GLOBALS['jaam_route_filters']['rest_pre_dispatch'][0] ?? null;
$expect( is_callable( $filter ), 'owner route policy registered' );
$route = static fn( string $path ): object => new class( $path ) {
	public function __construct( private string $path ) {}
	public function get_route(): string {
		return $this->path;
	}
};
foreach ( array( '/wc/v3/payment_gateways/bacs', '/wc/v10/payment_gateways/bacs', '/wc/v10/settings/payment' ) as $path ) {
	$result = $filter( null, null, $route( $path ) );
	$expect( $result instanceof WP_Error && 'jaam_owner_only' === $result->get_error_code(), 'non-owner blocked: ' . $path );
}
$existing = (object) array( 'preserved' => true );
$expect( $filter( $existing, null, $route( '/wc/v10/products' ) ) === $existing, 'unrelated REST route unchanged' );
$GLOBALS['jaam_current_user'] = 123;
$expect( $filter( $existing, null, $route( '/wc/v10/payment_gateways/bacs' ) ) === $existing, 'configured owner retains access' );

echo "{$checks} owner REST route checks passed\n";
