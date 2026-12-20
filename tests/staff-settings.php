<?php
/** Standalone regression coverage for persisted staff notification settings. */
declare(strict_types=1);

$GLOBALS['jaam_staff_fixture_option'] = false;
$GLOBALS['jaam_bale_fixture_token']  = '';

function get_option( string $option, mixed $default = false ): mixed {
	if ( 'jaam_staff_settings' === $option ) {
		return $GLOBALS['jaam_staff_fixture_option'];
	}
	return 'jaam_bale_secret' === $option ? $GLOBALS['jaam_bale_fixture_token'] : $default;
}

require __DIR__ . '/../wp-content/themes/jaamstore/inc/Staff/Bale.php';

$checks = 0;
$expect  = static function ( bool $condition, string $message ) use ( &$checks ): void {
	++$checks;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
};
$defaults = array(
	'daily'    => false,
	'purchase' => false,
	'pending'  => false,
	'ids'      => array(),
	'hour'     => 8,
	'days'     => 90,
);

$expect( JaamStore\Staff\Bale::settings() === $defaults, 'missing option uses safe defaults' );
$expect( JaamStore\Staff\Bale::token() === '', 'missing notification token is empty' );
$GLOBALS['jaam_bale_fixture_token'] = 'fixture:bot-token';
$expect( JaamStore\Staff\Bale::token() === 'fixture:bot-token', 'string notification token is preserved' );
$GLOBALS['jaam_bale_fixture_token'] = array( 'malformed' );
$expect( JaamStore\Staff\Bale::token() === '!invalid!' && ! JaamStore\Staff\Bale::send( '123', 'test' ), 'malformed token fails closed without transport' );
$GLOBALS['jaam_staff_fixture_option'] = 'corrupt option';
$expect( JaamStore\Staff\Bale::settings() === $defaults, 'non-array option uses safe defaults' );
$GLOBALS['jaam_staff_fixture_option'] = array(
	'daily'    => 'false',
	'purchase' => '1',
	'pending'  => 'on',
	'ids'      => '123,456',
	'hour'     => 99,
	'days'     => 31,
);
$expect(
	JaamStore\Staff\Bale::settings() === array(
		'daily'    => false,
		'purchase' => true,
		'pending'  => false,
		'ids'      => array(),
		'hour'     => 23,
		'days'     => 90,
	),
	'malformed booleans, recipients, hour and retention are normalized',
);
$GLOBALS['jaam_staff_fixture_option'] = array(
	'daily'    => true,
	'purchase' => 1,
	'pending'  => '1',
	'ids'      => array( '111', 222, '-333', '111', '0', true, 44.5, array(), 'invalid', '123456789012345678901' ),
	'hour'     => '06',
	'days'     => '365',
);
$expect(
	JaamStore\Staff\Bale::settings() === array(
		'daily'    => true,
		'purchase' => true,
		'pending'  => true,
		'ids'      => array( '111', '222', '-333' ),
		'hour'     => 6,
		'days'     => 365,
	),
	'valid recipients and supported schedule values are retained while corrupt values are rejected',
);
$GLOBALS['jaam_staff_fixture_option'] = array( 'ids' => array_map( 'strval', range( 1, 25 ) ) );
$expect( count( JaamStore\Staff\Bale::settings()['ids'] ) === 20, 'recipient count is capped at twenty' );

echo "{$checks} staff settings checks passed\n";
