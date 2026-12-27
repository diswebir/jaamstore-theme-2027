<?php
/** Disposable site only, after wordpress-integration.php. */
use JaamStore\Catalog\{Storefront, CollectionQuery};
use JaamStore\Admin\ThemeOptions\OptionsSchema;
if (!defined('ABSPATH') || getenv('JAAM_DISPOSABLE') !== '1' || !current_user_can('manage_options')) {
    throw new RuntimeException('Disposable site required');
}
$n = 0;
$assert = static function ($ok, $name) use (&$n) {
    if (!$ok) {
        throw new RuntimeException($name);
    }
    $n++;
};
$old = get_option(OptionsSchema::KEY, []);
$pages = get_option('jaam_pages');
$fixtureId = CollectionQuery::run(['q' => 'iphone17'])['products'][0]['id'];
$root = wp_insert_term('خانواده آزمون', 'product_cat')['term_id'];
$child = wp_insert_term('شاخه فروشگاه', 'product_cat', ['parent' => $root])['term_id'];
wp_set_object_terms($fixtureId, [$child], 'product_cat', true);
update_term_meta($child, '_jaam_show_orb', 1);
$settings = $old;
$settings['home'] = [
    'first' => ['source' => 'latest'],
    'second' => ['enabled' => false],
    'brands' => ['parent' => $root],
];
$settings['shop']['daily_count'] = 2;
update_option(OptionsSchema::KEY, $settings);
$rail = jaam_settings('home')['first'];
$assert(count(Storefront::products($rail)) === 6, 'latest rail');
$rail['source'] = 'manual';
$rail['products'] = [];
$assert(Storefront::products($rail) === [], 'empty manual must not leak full catalog');
$rail['products'] = [['product' => $fixtureId]];
$assert(array_column(Storefront::products($rail), 'ID') === [$fixtureId], 'manual selection');
$assert(Storefront::products($rail, $fixtureId) === [], 'manual rail excludes current product without leaking catalog');
$rail['category'] = $child;
$assert(count(Storefront::products($rail)) === 1, 'category');
$assert(jaam_settings('shop')['page_size'] === 24, 'archive default');
$assert(CollectionQuery::run(['category' => $child], 0, true)['brands'] === ['اپل'], 'scoped facet');
$assert(CollectionQuery::run(['available' => 1], 2)['pages'] === 3, 'daily pagination');
$render = static function ($template, $query) {
    global $post, $product, $wp_query;
    query_posts($query);
    ob_start();
    try {
        include get_theme_file_path($template . '.php');
        return ob_get_contents();
    } finally {
        ob_end_clean();
        wp_reset_query();
    }
};
$home = $render('front-page', '');
$assert(substr_count($home, 'data-slide ') === 4, 'hero slides');
$assert(substr_count($home, 'class="product-card"') === 6, 'shared cards');
$assert(str_contains($home, 'rail-arrows'), 'rail threshold');
$assert(str_contains($home, 'شاخه فروشگاه'), 'orb');
$assert(str_contains($home, 'decision-art') && str_contains($home, 'sage.webp'), 'decision pair');
$assert(str_contains($home, 'class="benefits"'), 'benefits');
$articleId = wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'آیفون ۱۷']);
$found = $render('search', ['s'=>'آیفون ۱۷']);
$assert(str_contains($found,'class="product-card"') && str_contains($found,'class="article-card"'), 'search mixed Persian results');
$assert(str_contains($found,'name="s"') && !str_contains($found,'class="empty-state"'), 'search form');
wp_delete_post($articleId,true);
$missing = $render('search', ['s'=>'jaam-no-result-975ab']);
$assert(str_contains($missing,'class="empty-state"') && str_contains($missing,'بازگشت به فروشگاه'), 'search empty');
$categories = $render('page-templates/template-categories', 'page_id=' . $pages['categories']);
$assert(str_contains($categories, 'خانواده آزمون') && str_contains($categories, 'شاخه فروشگاه'), 'family');
$brokenLink = static fn($url, $term) => $term->term_id === $child && is_page() ? new WP_Error('missing_link') : $url;
add_filter('term_link', $brokenLink, 99, 2);
try {
    $partial = $render('page-templates/template-categories', 'page_id=' . $pages['categories']);
    $assert(str_contains($partial, 'خانواده آزمون') && !str_contains($partial, '>شاخه فروشگاه<small>'), 'skip invalid child link');
} finally {
    remove_filter('term_link', $brokenLink, 99);
}
$daily = $render('page-templates/template-daily-price', 'page_id=' . $pages['daily-price']);
$assert(substr_count($daily, 'class="daily-line"') === 2, 'daily limit');
$assert(!str_contains($daily, 'data-product_id="'.$fixtureId.'"') && !str_contains($daily, 'استعلام قیمت'), 'daily excludes inquiry');
$assert(str_contains($daily,'pg=2'),'daily next page');
$archive = $render('woocommerce/archive-product', 'post_type=product');
$assert(str_contains($archive, 'filter-sheet') && str_contains($archive, 'name="storage"'), 'mobile filter');
$assert(str_contains($archive, 'product-card'), 'archive cards');
$detail = $render('woocommerce/single-product', 'post_type=product&p=' . $fixtureId);
foreach (
    ['detail-layout', 'image-viewer', 'استعلام از فروشگاه', 'specs-panel', 'مشخصات فنی', 'data-pane']
    as $marker
) {
    $assert(str_contains($detail, $marker), $marker);
}
$assert(!str_contains($detail, 'jaam-thumbs'), 'single image');
$attachments=[];
foreach(['one','two'] as $image){
    $attachment=wp_insert_attachment(['post_title'=>$image,'post_status'=>'inherit','post_mime_type'=>'image/jpeg','guid'=>home_url('/'.$image.'.jpg')]);
    update_post_meta($attachment,'_wp_attached_file','fixture/'.$image.'.jpg');
    $attachments[]=$attachment;
}
$gallery=wc_get_product($fixtureId);
$gallery->set_gallery_image_ids($attachments);
$gallery->save();
$detail=$render('woocommerce/single-product','post_type=product&p='.$fixtureId);
$assert(substr_count($detail,'class="jaam-thumbs"')===2 && substr_count($detail,'data-photo=')===4,'mirrored gallery');
$gallery->set_gallery_image_ids([]);$gallery->save();
foreach($attachments as $attachment)wp_delete_attachment($attachment,true);
$variable = get_posts(['post_type' => 'product', 'name' => 'variable-test', 'numberposts' => 1])[0];
$variant = $render('woocommerce/single-product', 'post_type=product&p=' . $variable->ID);
$assert(str_contains($variant, 'variations_form'), 'native variations');
if (getenv('JAAM_NAV_HTML')) {
    file_put_contents(getenv('JAAM_NAV_HTML') . '.shop', $home . $archive . $detail);
}
wp_delete_term($child, 'product_cat');
wp_delete_term($root, 'product_cat');
$custom=get_option(OptionsSchema::KEY,[]);
$custom['appearance']=['palette'=>['yellow'=>'#2468ce','ink'=>'red;}body{display:none'], 'columns'=>'v3','footer'=>false,'page_title'=>false];
$custom['labels']=['general'=>['account'=>'My account test']];
$custom['placements']=['items'=>[['position'=>'notice','title'=>'Store announcement','body'=>'<strong>Safe</strong><script>alert(1)</script>'],['enabled'=>false,'title'=>'Disabled announcement']]];
update_option(OptionsSchema::KEY,$custom);
$css=JaamStore\Setup\Enqueue::design();
$assert(str_contains($css,'--yellow:#2468ce') && str_contains($css,'repeat(3,') && !str_contains($css,'display:none'),'safe appearance');
$landing=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Landing','post_content'=>'Builder content','page_template'=>'page-templates/template-builder.php'],true);
$assert(!is_wp_error($landing),'builder page registration');
// Core loads header.php and footer.php once per request. Render them explicitly in this multi-page CLI fixture.
$builder=$render('header','page_id='.$landing).$render('page-templates/template-builder','page_id='.$landing).$render('footer','page_id='.$landing);
$assert(str_contains($builder,'jaam-builder') && str_contains($builder,'Builder content') && !str_contains($builder,'classic-page'),'full width without plugin');
$assert(str_contains($builder,'My account test') && !str_contains($builder,'<footer class="footer"'),'labels and footer');
$assert(str_contains($builder,'Store announcement') && !str_contains($builder,'Disabled announcement') && !str_contains($builder,'<script>alert(1)'),'safe placement');
wp_update_post(['ID'=>$landing,'page_template'=>'default']);
$styled=$render('page','page_id='.$landing);
$assert(str_contains($styled,'classic-page') && str_contains($styled,'Builder content') && !str_contains($styled,'class="page-head"'),'switch back without losing content');
$custom['masthead']['alternate']=['sticky'=>'both','bar'=>false,'nav'=>false,'background'=>'#112233'];
$custom['footbuilder']['campaign']=['foreground'=>'#445566','layout'=>['desktop'=>[['layout'=>'columns','areas'=>[['about'],['quick'],['service'],['channels'],['badges']],'border'=>false],['layout'=>'stack','areas'=>[['copyright']],'border'=>true]],'mobile'=>[['layout'=>'columns','areas'=>[['about'],['quick'],['service'],['channels'],['badges']],'border'=>false],['layout'=>'stack','areas'=>[['copyright']],'border'=>true]]]];
update_option(OptionsSchema::KEY,$custom);
update_post_meta($landing,'_jaam_masthead_mode','alternate');
update_post_meta($landing,'_jaam_footbuilder_mode','campaign');
$head=$render('header','page_id='.$landing);
$foot=$render('footer','page_id='.$landing);
$assert(str_contains($head,'data-sticky="both"') && str_contains($head,'--frame-background:#112233') && !str_contains($head,'class="mobile-bottom"'),'alternate header');
$assert(substr_count($head,'id="search-results"')===1 && !str_contains($head,'class="desktop-nav"'),'one search and optional navigation');
$assert(str_contains($foot,'--dcols:5') && str_contains($foot,'--frame-foreground:#445566'),'campaign footer');
update_post_meta($landing,'_jaam_masthead_mode','hidden');
$assert(!str_contains($render('header','page_id='.$landing),'<header class="site-header"'),'hidden header');
wp_delete_post($landing,true);
update_option(OptionsSchema::KEY, $old);
echo "$n storefront checks passed\n";
