<?php
/** Destructive fixtures. Run ONLY in a fresh, disposable WordPress installation. */
use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Catalog\{CollectionQuery,IndexStore,ProductIndex,ProductAdapter};
use JaamStore\Setup\Permalinks;

if (!defined('ABSPATH') || getenv('JAAM_DISPOSABLE') !== '1' || !current_user_can('manage_options')) {
    throw new RuntimeException('Expected a disposable site and administrator');
}
if ((int)wp_count_posts('product')->publish !== 0) { throw new RuntimeException('Use an empty catalog'); }
$checks = 0;
$expect = static function ($condition,$description) use (&$checks) {
    if (!$condition) { throw new RuntimeException($description); }
    $checks++;
};
foreach (['woocommerce_shop_order_search_fields','woocommerce_order_table_search_query_meta_keys'] as $filter) {
    $tracking = JaamStore\Commerce\Orders::META;
    $keys = apply_filters($filter, [$tracking]);
    $expect(count(array_keys($keys, $tracking, true)) === 1, 'theme preserves existing tracking key: '.$filter);
}
Permalinks::ensure_pages();
$pages = get_option('jaam_pages');
Permalinks::ensure_pages();
$expect(count(array_unique($pages)) === 14 && $pages === get_option('jaam_pages'),'page creation not idempotent');
foreach (['مقایسه'=>'compare','وبلاگ'=>'blog','لیست-علاقه-مندی'=>'wishlist','سوالات-متداول'=>'faq',
          'قوانین-و-مقررات'=>'terms','مجوز-ها'=>'licenses','ارتباط-با-ما'=>'contact'] as $path=>$key) {
    $expect(Permalinks::route('/'.rawurlencode($path).'/') === $key && jaam_page_url($key),'alias '.$path);
}
$expect(count(OptionsSchema::TABS) === 7,'tab count');
foreach (['page','post','product'] as $type) { $expect(!use_block_editor_for_post_type($type),$type); }
$expect(!wp_use_widgets_block_editor(),'widget editor');
update_option('woocommerce_currency','IRR');
$ids = [];
foreach (['Apple iPhone17 Pro','Samsung Galaxy S26','Poco X6','MacBook Air','ساعت هوشمند اپل'] as $i=>$name) {
    $p = new WC_Product_Simple();
    $p->set_name($name);
    $p->set_status('publish');
    $p->set_regular_price((string)(($i+1)*100));
    $ids[] = $p->save();
}
$bad = ['legacy',null,['value'=>'wrong'],['title'=>['bad'],'value'=>'1','group'=>'A'],
    ['group'=>'حافظه','title'=>'حافظه داخلی','value'=>'۲۵۶ گیگابایت']];
update_post_meta($ids[0],'_jaam_custom_specs',$bad);
update_post_meta($ids[0],'_jaam_colors','not an array');
update_post_meta($ids[0],'_jaam_caption',['unexpected']);
update_post_meta($ids[1],'_jaam_custom_specs','legacy format');
$parent = new WC_Product_Variable();
$parent->set_name('Variable test');
$parent->set_status('publish');
$a = new WC_Product_Attribute();
$a->set_name('حافظه داخلی');
$a->set_options(['128 GB','512 GB']);
$a->set_variation(true);
$a->set_visible(true);
$parent->set_attributes([$a]);
$variable = $parent->save();
foreach (['128 GB'=>100,'512 GB'=>600] as $size=>$price) {
    $variation = new WC_Product_Variation();
    $variation->set_parent_id($variable);
    $variation->set_attributes([sanitize_title('حافظه داخلی')=>$size]);
    $variation->set_regular_price((string)$price);
    $variation->set_stock_status($price === 100 ? 'outofstock' : 'instock');
    $variation->save();
}
WC_Product_Variable::sync($variable);
$offer = JaamStore\Setup\Seo::product(wc_get_product($variable))['offers'];
$expect($offer['lowPrice'] === 600.0 && $offer['highPrice'] === 600.0 && $offer['offerCount'] === 1,
    'structured price excludes cheaper out-of-stock variation');
// Simulate an upgrade before shutdown has a chance to process the queued IDs.
global $wpdb;
foreach (['catalog','tokens','capacities'] as $table) { $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}jaam_$table"); }
update_option(IndexStore::VERSION_KEY,'1');
wp_unschedule_hook('jaam_index_batch');
IndexStore::install();
$expect(get_option(IndexStore::VERSION_KEY) === IndexStore::VERSION,'schema migration');
$expect((bool)wp_next_scheduled('jaam_index_batch',[1]),'backfill not scheduled');
$find = static fn($params)=>array_column(CollectionQuery::run($params)['products'],'id');
foreach (['iphone17'=>0,'ایفون ۱۷'=>0,'گلکسی'=>1,'samsung'=>1,'پوکو'=>2,'مک بوک'=>3,'ساعت هوشمند'=>4,'watch'=>4] as $q=>$i) {
    $expect($find(['q'=>$q]) === [$ids[$i]],'search: '.$q);
}
$expect($find(['q'=>'phone']) === [],'substring must not match');
foreach (['اپل','سامسونگ','پوکو','اپل','اپل'] as $i=>$brand) {
    $expect(get_post_meta($ids[$i],'_jaam_brand',true) === $brand,'brand: '.$i);
}
$expect($find(['storage'=>256]) === [$ids[0]],'valid spec after malformed rows');
$expect($find(['storage'=>512,'min'=>60,'max'=>60]) === [$variable],'variable filter and in-stock price');
$expect($find(['storage'=>12]) === [],'capacity substring');
$expect(CollectionQuery::run([])['storage'] === ['128','256','512'],'storage facets');
$all = array_merge($ids,[$variable]);
$lastPage = CollectionQuery::run(['page'=>99, 'limit'=>2, 'sort'=>'cheap']);
$expect($lastPage['total'] === count($all) && $lastPage['pages'] === 3 && $lastPage['page'] === 3,
    'filtered count and out-of-range page clamp');
$expect(array_column($lastPage['products'], 'id') === array_slice($all, -2), 'last page matches sort');
$none = CollectionQuery::run(['q'=>'zzznomatch999']);
$expect($none['total'] === 0 && $none['products'] === [] && $none['brands'] === [] && $none['storage'] === [],
    'empty aggregate and facets');
foreach (['new','default','cheap','expensive'] as $sort) {
    $expect($find(['sort'=>$sort]) === ($sort === 'cheap' ? $all : array_reverse($all)),'sort '.$sort);
}
$stamp = IndexStore::stamp();
ProductIndex::sync($ids[0]);
$expect(IndexStore::stamp() === $stamp,'unchanged sync invalidated caches');
update_post_meta($ids[0],'_jaam_price_mode','inquiry');
ProductIndex::sync($ids[0]);
$expect(IndexStore::stamp() !== $stamp && $find(['q'=>'iphone','available'=>1]) === [],'stale count/availability');
$expect(ProductAdapter::card(wc_get_product($ids[0]))['mode'] === 'inquiry','malformed metadata');
$invalid = new WP_REST_Request('GET','/jaamstore/v1/catalog');
$invalid->set_query_params(['limit'=>1000]);
$expect(rest_do_request($invalid)->get_status() === 400,'REST argument validation');
// A repeated lookup must hit both aggregates, not just WordPress's post-object cache.
$probe = ['q'=>'مک بوک','available'=>'1'];
CollectionQuery::run($probe);
$misses = 0;
$observe = static function ($sql) use (&$misses) {
    if (str_contains($sql,'jaam_matches') || str_contains($sql,'SELECT DISTINCT kind,gb') || str_contains($sql,'SELECT DISTINCT brand FROM')) { $misses++; }
    return $sql;
};
add_filter('query',$observe);
CollectionQuery::run($probe);
remove_filter('query',$observe);
$expect($misses === 0,'duplicate aggregate SQL on cache hit');
wp_unschedule_hook('jaam_index_batch');
$term = wp_insert_term('شاخه آزمایشی','product_cat');
wp_set_object_terms($ids[1],[$term['term_id']],'product_cat');
wp_update_term($term['term_id'],'product_cat',['name'=>'شاخه ویرایش شده']);
$expect(!wp_next_scheduled('jaam_index_batch',[1]),'term edit caused global rebuild');
wp_delete_term($term['term_id'],'product_cat');
$expect(!wp_next_scheduled('jaam_index_batch',[1]),'term deletion caused global rebuild');
echo "$checks integration checks passed; malformed product ID: {$ids[0]}\n";
