<?php
/** Standalone regression checks for Backend, Catalog, Setup, and Admin defects tracked in newbugs.md. */
declare(strict_types=1);

$theme  = __DIR__ . '/../wp-content/themes/jaamstore/inc';
$checks = 0;
$expect = static function ( bool $ok, string $msg ) use ( &$checks ): void {
	++$checks;
	if ( ! $ok ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
};

// High #22: IndexStore::ready() must cache readiness (avoid per-request information_schema), skip sync batch(1) on empty, and avoid rotating projection generation on repair.
$idx_src = (string) file_get_contents( $theme . '/Catalog/IndexStore.php' );
$expect(
	str_contains( $idx_src, 'jaam_idx_ready' ) && str_contains( $idx_src, 'if ( ! $repair )' ) && ! str_contains( $idx_src, "if ( \$empty ) {\n\t\t\tself::install( true );\n\t\t}" ),
	'H22: IndexStore caches readiness, preserves generation on repair, and schedules async warm instead of sync install(true) on GET'
);

echo "{$checks} backend regression checks passed\n";
