<?php
/** Run after wordpress-integration.php, never on a production database. */
use JaamStore\Navigation\{MegaMenuResolver as Nav, Shell};
use JaamStore\Admin\ThemeOptions\OptionsSchema;
if (!defined('ABSPATH') || getenv('JAAM_DISPOSABLE') !== '1' || !current_user_can('manage_options')) {
    throw new RuntimeException('Expected a disposable site and administrator');
}
$checks = 0;
$expect = static function ($result, $message) use (&$checks) {
    if (!$result) {
        throw new RuntimeException($message);
    }
    $checks++;
};
$old = get_option(OptionsSchema::KEY, []);
$parent = wp_insert_term('آزمون مادر', 'product_cat')['term_id'];
$topic = wp_insert_term('آزمون مجله', 'category')['term_id'];
$article = wp_insert_post([
    'post_title' => 'خبر ویژه',
    'post_status' => 'publish',
    'post_category' => [$topic],
]);
$draft = wp_insert_post(['post_title' => 'خبر مخفی', 'post_status' => 'draft', 'post_category' => [$topic]]);
$column = [
    'title' => 'گزیده',
    'links' => [['post' => $article], ['post' => $draft], ['title' => 'فیلتر', 'url' => '/shop/?ram=8']],
];
$settings = $old;
$settings['contact'] = [
    'mobile' => '09120000000',
    'address' => 'آدرس آزمون',
    'email' => 'contact@example.test',
];
$settings['header'] = [
    'suggestions' => [['title' => 'پیشنهاد خاص', 'query' => 'الف']],
    'mega' => [
        ['title' => 'مادر', 'parent' => $parent],
        [
            'title' => 'دستی',
            'image' => 'store/buds.webp',
            'promo' => 'پیشنهاد آزمایشی',
            'mode' => 'manual',
            'columns' => array_fill(0, 4, $column),
        ],
        ['title' => 'اخبار', 'mode' => 'journal', 'topic' => $topic],
    ],
];
update_option(OptionsSchema::KEY, $settings);
$header = jaam_settings('header');
$resolve = static fn() => Nav::groups(jaam_settings('header'));
$expect(!$resolve()[0]['columns'], 'empty parent');
$children = [];
foreach (range(1, 4) as $n) {
    $children[] = wp_insert_term('زیرگروه ' . $n, 'product_cat', ['parent' => $parent])['term_id'];
}
$groups = $resolve();
$expect($groups[0]['columns'][0]['links'][0]['empty'], 'empty marker');
$header['show_empty'] = false;
$expect(!Nav::groups($header)[0]['columns'][0]['links'][0]['empty'], 'marker disabled');
$expect(
    count($groups[1]['columns']) === 3 && count($groups[1]['columns'][0]['links']) === 2,
    'manual limit and unpublished',
);
$expect($groups[1]['columns'][0]['links'][2]['url'] === '/shop/?ram=8', 'filtered URL');
$expect(array_column($groups[2]['columns'][0]['links'], 'title') === ['خبر ویژه'], 'journal topic');
$req = new WP_REST_Request('GET', '/jaamstore/v1/catalog');
$req->set_query_params(['q' => 'زیرگروه', 'limit' => 5]);
$data = rest_do_request($req)->get_data();
$expect(count($data['categories']) === 3 && !$data['products'], 'REST category limit');
$product = get_posts(['post_type' => 'product', 'numberposts' => 1])[0];
wp_set_object_terms($product->ID, [$children[0]], 'product_cat', true);
$expect(!$resolve()[0]['columns'][0]['links'][0]['empty'], 'published product removes marker');
wp_delete_term(array_pop($children), 'product_cat');
$expect(count(array_merge(...array_column($resolve()[0]['columns'], 'links'))) === 3, 'removal reflected');
$menu = wp_create_nav_menu('Navigation Fixture');
wp_update_nav_menu_item($menu, 0, [
    'menu-item-title' => 'خدمات سفارشی',
    'menu-item-url' => 'https://example.test/help',
    'menu-item-status' => 'publish',
]);
$locations = get_theme_mod('nav_menu_locations', []);
set_theme_mod('nav_menu_locations', ['footer_service' => $menu] + $locations);
ob_start();
get_header();
get_footer();
$html = ob_get_clean();
foreach (
    [
        'پیشنهاد خاص',
        'class="back-top"',
        'id="phone-menu"',
        'id="mega-menu"',
        'class="mobile-bottom"',
        'class="footer-grid"',
        'data-count="wishlist"',
        'data-count="cart"',
        'data-count="compare"',
    ]
    as $needle
) {
    $expect(str_contains($html, $needle), $needle);
}
$expect(
    substr_count($html, 'زیرگروه ۱') === 2 || substr_count($html, 'زیرگروه 1') === 2,
    'shared navigation',
);
$expect(substr_count($html, 'خدمات سفارشی') === 2, 'classic service menu in footer and drawer');
$expect(str_contains($html, 'پیشنهاد آزمایشی') && str_contains($html, 'store/buds.webp'), 'studio promo');
$expect(
    substr_count($html, 'tel:09120000000') === 3 && str_contains($html, 'آدرس آزمون'),
    'contact channels',
);
set_theme_mod('nav_menu_locations', $locations);
wp_delete_nav_menu($menu);
$expect(!str_contains($html, 'خبر مخفی'), 'draft leaked');
$expect(isset(Shell::fragments([])['i[data-count="cart"]']), 'cart fragment');
if (getenv('JAAM_NAV_HTML')) {
    file_put_contents(getenv('JAAM_NAV_HTML'), $html);
}
update_option(OptionsSchema::KEY, $old);
foreach ($children as $id) {
    wp_delete_term($id, 'product_cat');
}
wp_delete_term($parent, 'product_cat');
wp_delete_post($article, true);
wp_delete_post($draft, true);
wp_delete_term($topic, 'category');
echo "$checks navigation checks passed\n";
