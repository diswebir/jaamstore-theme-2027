<?php
// Destructive schema migration scenario. Only run on a fresh, isolated CI installation.
use JaamStore\Catalog\{CollectionQuery, Lookup, Rebuild};
use JaamStore\Setup\Permalinks;
if (!defined('WP_CLI') || !WP_CLI || getenv('JAAM_DISPOSABLE_SITE') !== 'yes' || getenv('JAAM_CI_UPGRADE') !== 'yes') return;
global $wpdb;
$assert = static function ($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
};
$assert(!wp_count_posts('product')->publish, 'requires empty database');
$ids = [];
foreach (['iPhone 17', 'Samsung Galaxy A56', 'POCO X6', 'مک‌بوک پرو', 'ساعت هوشمند MOBO'] as $name) {
    $product = new WC_Product_Simple();
    $product->set_name($name);
    $product->set_regular_price('100000');
    $ids[] = $product->save();
}
for ($i=0; $i<27; $i++) {
    $product = new WC_Product_Simple();
    $product->set_name('QA filler '.$i);
    $product->save();
}
// Simulate an existing v1 site. Do not invoke the manual rebuild endpoint or flush pending saves.
foreach (['tokens','offers','catalog'] as $table) $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}jaam_$table");
$assert($wpdb->query("ALTER TABLE {$wpdb->prefix}jaam_catalog DROP COLUMN fingerprint") !== false, 'v1 fixture');
update_option('jaam_lookup_schema', '1');
wp_clear_scheduled_hook(Rebuild::EVENT);
$assert(Lookup::install() && wp_next_scheduled(Rebuild::EVENT), 'automatic scheduling');
for ($i=0; $i<2; $i++) {
    $when = wp_next_scheduled(Rebuild::EVENT);
    $assert($when, 'scheduled batch');
    wp_unschedule_event($when, Rebuild::EVENT);
    do_action(Rebuild::EVENT);
    if (!$i) $assert(get_option('jaam_catalog_rebuild')['processed'] === 30, 'cursor');
}
$assert(!Rebuild::required(), 'completed');
foreach (['iphone17'=>0,'ایفون ۱۷'=>0,'گلکسی'=>1,'samsung'=>1,'پوکو'=>2,'مک بوک'=>3] as $term=>$offset) {
    $assert(CollectionQuery::run(['q'=>$term])['ids'] === [$ids[$offset]], $term);
}
foreach (['apple'=>[0,3], 'mobo'=>[4]] as $brand=>$offsets) {
    $found = CollectionQuery::run(['brand'=>$brand, 'available'=>1])['ids'];
    sort($found);
    $assert($found === array_map(fn($i) => $ids[$i], $offsets), $brand);
}
Permalinks::provision();
$urls = array_map([Permalinks::class,'url'], array_keys(Permalinks::PAGES));
$assert(count(array_unique(array_filter($urls))) === 14, '14 distinct published destinations');
$assert(jaam_page_url('وبلاگ') === jaam_page_url('blog'), 'blog alias');
WP_CLI::success('JaamStore migration, searches, brands and routing completed.');
