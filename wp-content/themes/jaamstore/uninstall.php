<?php
declare(strict_types=1);
// Explicit teardown only. Theme switches must never delete shop content or admin configuration.
defined('WP_UNINSTALL_PLUGIN') || exit;
global $wpdb;
foreach (['tokens','capacities','catalog','sessions'] as $suffix) {
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}jaam_$suffix");
}
foreach (['jaam_index_batch','jaam_index_ids','jaam_cleanup'] as $hook) { wp_unschedule_hook($hook); }
foreach (['jaam_session_schema','jaam_catalog_index_version','jaam_catalog_stamp','jaam_options_write_lock'] as $key) { delete_option($key); }
