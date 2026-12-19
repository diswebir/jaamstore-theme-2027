<?php
defined('ABSPATH') && defined('JAAM_REMOVAL_REQUEST') || exit;
return static function (): void {
    global $wpdb;
    wp_unschedule_hook('jaam_backfill');
    wp_unschedule_hook('jaam_retry_index');
    wp_unschedule_hook('jaam_retire_logo');
    foreach (['catalog','tokens','offers','sessions'] as $table) {
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}jaam_$table");
    }
    foreach (['identity','contact','header','home','shop','order','sessions_schema','catalog_stamp','catalog_rebuild','lookup_schema',
        'page_categories','page_daily-price','page_compare','page_wishlist','page_tracing','page_faq','page_terms','page_licenses','page_contact'] as $key) {
        delete_option('jaam_' . $key);
    }
    foreach (['jaam_counts','jaam_catalog_rebuild','jaam_studio'] as $key) delete_transient($key);
};
