<?php
declare(strict_types=1);
// Explicit teardown only. Theme switches must never delete shop content or admin configuration.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
foreach ( array( 'tokens', 'capacities', 'catalog', 'sessions' ) as $suffix ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'jaam_' . $suffix ) );
}
foreach ( array( 'jaam_index_batch', 'jaam_index_ids', 'jaam_cleanup' ) as $hook ) {
	wp_unschedule_hook( $hook );
}
foreach ( array( 'jaam_session_schema', 'jaam_catalog_index_version', 'jaam_catalog_stamp', 'jaam_projection_generation', 'jaam_options_write_lock' ) as $key ) {
	delete_option( $key );
}
