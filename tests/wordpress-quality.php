<?php
use JaamStore\Setup\Seo;
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\Commerce\Orders;
if (!defined('ABSPATH') || getenv('JAAM_DISPOSABLE') !== '1' || !current_user_can('manage_options')) {
    throw new RuntimeException('Disposable site only');
}
$checks = 0;
$check = static function ($ok, $label) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    $checks++;
};
foreach (['post', 'page', 'product'] as $type) {
    $check(!apply_filters('use_block_editor_for_post_type', true, $type), 'classic ' . $type);
}
$check(!apply_filters('use_widgets_block_editor', true), 'widgets');
$check(!apply_filters('woocommerce_enqueue_styles', ['wc']), 'WC styles');
$check(
    count(
        array_filter(
            array_keys(JaamStore\Admin\ThemeOptions\StudioPresets::all()),
            static fn($key) => str_starts_with($key, 'store/'),
        ),
    ) === 23,
    'art',
);
$nav = jaam_settings('header');
Nav::groups($nav);
Nav::categories();
$check(
    is_array(get_transient('jaam_mega')) && is_array(get_transient('jaam_category_counts')),
    'warm caches',
);
$term = wp_insert_term('آزمون شمارنده', 'product_cat')['term_id'];
$check(
    false === get_transient('jaam_mega') && false === get_transient('jaam_category_counts'),
    'term invalidation',
);
Nav::categories();
Nav::groups($nav);
$p = new WC_Product_Simple();
$p->set_name('نمونه فنی');
$p->set_regular_price('120');
$p->set_category_ids([$term]);
$p->set_sku('quality8');
$p->save();
$check(
    false === get_transient('jaam_mega') && false === get_transient('jaam_category_counts'),
    'product invalidation',
);
$check((int) wp_list_pluck(Nav::categories(), 'count', 'term_id')[$term] === 1, 'counts');
$schema = Seo::product($p);
$check(
    $schema['sku'] === 'quality8' && $schema['offers']['availability'] === 'https://schema.org/InStock',
    'offer',
);
$currency = static fn() => 'IRT';
add_filter('woocommerce_currency', $currency);
$offer = Seo::product($p)['offers'];
remove_filter('woocommerce_currency', $currency);
$check($offer['priceCurrency'] === 'IRR' && (float) $offer['price'] === 1200.0, 'IRT to IRR');
$p->set_stock_status('outofstock');
$check(str_ends_with(Seo::product($p)['offers']['availability'], 'OutOfStock'), 'stock');
update_post_meta($p->get_id(), '_jaam_price_mode', 'inquiry');
$check(!isset(Seo::product($p)['offers']), 'no inquiry offer');
$p->delete(true);
wp_delete_term($term, 'product_cat');
$article = wp_insert_post([
    'post_title' => 'Quality article',
    'post_status' => 'publish',
    'post_excerpt' => 'Dynamic summary',
]);
query_posts('p=' . $article);
ob_start();
Seo::head();
Seo::crumbs([['Quality article']]);
$html = ob_get_clean();
wp_reset_query();
wp_delete_post($article, true);
$check(
    str_contains($html, 'og:locale" content="fa_IR') && str_contains($html, 'Dynamic summary'),
    'metadata',
);
$check(substr_count($html, 'rel="canonical"') === 1, 'canonical');
$check(
    str_contains($html, '"@type":"Article"') && str_contains($html, '"@type":"BreadcrumbList"'),
    'schemas',
);
ob_start();
Seo::schema(['name' => '</script><script>']);
$safe = ob_get_clean();
$check(substr_count($safe, '</script>') === 1, 'safe JSON');
foreach (['POST' => 10, 'GET' => 30] as $method => $max) {
    $key = 'jaam_rate_' . md5(($_SERVER['REMOTE_ADDR'] ?? '') . ($method === 'POST' ? 'write' : 'read'));
    delete_transient($key);
    $request = new WP_REST_Request($method, '/jaamstore/v1/orders');
    for ($i = 0; $i < $max; $i++) {
        $result = Orders::handle($request);
    }
    $check($result->get_error_data()['status'] === 400, 'validation before limit');
    $check(Orders::handle($request)->get_error_data()['status'] === 429, 'rate ' . $method);
    delete_transient($key);
}
$autoloads = [];
$probe = static function ($class) use (&$autoloads) { $autoloads[] = $class; };
spl_autoload_register($probe, true, true);
try {
    $check(Seo::enabled() && !$autoloads, 'provider detection must not autoload');
} finally {
    spl_autoload_unregister($probe);
}
define('WPSEO_VERSION', 'fixture');
ob_start();
Seo::head();
Seo::crumbs([['x']]);
$check(ob_get_clean() === '' && !Seo::enabled(), 'SEO handoff');
echo "$checks quality checks passed\n";
