<?php
declare(strict_types=1);
// Explicit manual teardown only. WordPress themes do not invoke uninstall.php automatically,
// and theme switches must never delete shop content, financial ledgers, or admin configuration.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
foreach ( array( 'tokens', 'capacities', 'catalog', 'sessions', 'sms_otps', 'sms_logs', 'sms_audit' ) as $suffix ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'jaam_' . $suffix ) );
}
foreach (
	array(
		'jaam_index_batch',
		'jaam_index_ids',
		'jaam_cleanup',
		'jaam_wallet_reconcile',
		'jaam_wallet_cleanup',
		'jaam_staff_tick',
		'jaam_staff_send',
		'jaam_sms_check_credit',
		'jaam_sms_cleanup',
		'jaam_sms_poll_dlr',
		'jaam_order_unlock',
	) as $hook
) {
	wp_unschedule_hook( $hook );
}
foreach ( array( 'jaam_session_schema', 'jaam_catalog_index_version', 'jaam_catalog_stamp', 'jaam_projection_generation', 'jaam_options_write_lock' ) as $key ) {
	delete_option( $key );
}
// Immutable wallet ledger tables (jaam_wallets, jaam_wallet_tx, jaam_wallet_transfers) and HMAC secret
// (jaam_wallet_secret) are intentionally retained for accounting/audit integrity unless explicitly opted in.
if ( defined( 'JAAM_DELETE_FINANCIAL_DATA' ) && JAAM_DELETE_FINANCIAL_DATA ) {
	foreach ( array( 'wallet_transfers', 'wallet_tx', 'wallets' ) as $suffix ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'jaam_' . $suffix ) );
	}
	foreach ( array( 'jaam_wallet_schema', 'jaam_wallet_rewrite', 'jaam_wallet_secret', 'jaam_wallet_integrity_alerts' ) as $key ) {
		delete_option( $key );
	}
}
