<?php
/** Query-failure regression coverage for staff reporting and delivery. */
declare(strict_types=1);

function wp_timezone(): DateTimeZone {
	return new DateTimeZone( 'UTC' );
}
function wp_next_scheduled( string $hook ): bool {
	return false;
}

final class JaamNullResultDatabase {
	public string $prefix = 'wp_';
	public int $result_queries = 0;

	public function prepare( string $query, mixed ...$args ): string {
		return $query;
	}
	public function get_results( string $query ): null {
		++$this->result_queries;
		return null;
	}
	public function get_var( string $query ): null {
		return null;
	}
}

require __DIR__ . '/../wp-content/themes/jaamstore/inc/Staff/Bale.php';
require __DIR__ . '/../wp-content/themes/jaamstore/inc/Staff/Audit.php';

$wpdb = new JaamNullResultDatabase();
$checks = 0;
$expect  = static function ( bool $condition, string $message ) use ( &$checks ): void {
	++$checks;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
};
set_error_handler(
	static function ( int $severity, string $message ): never {
		throw new ErrorException( $message, 0, $severity );
	}
);
try {
	$digest = JaamStore\Staff\Audit::digest( '2026-12-15' );
	JaamStore\Staff\Bale::flush();
} finally {
	restore_error_handler();
}
$expect( str_contains( $digest, 'بدون فعالیت ثبت‌شده' ), 'failed audit queries return an empty digest safely' );
$expect( 3 === $wpdb->result_queries, 'digest and delivery each perform expected result reads' );
echo "{$checks} staff query-failure checks passed\n";
