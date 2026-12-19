<?php
/** Run in a separate WP bootstrap after activating exactly one SEO plugin. */
use JaamStore\Setup\Seo;
if (!defined('ABSPATH') || getenv('JAAM_DISPOSABLE') !== '1' || !current_user_can('manage_options')) {
    throw new RuntimeException('Disposable site required');
}
$expected = getenv('JAAM_TEST_PROVIDER');
$providers = array_intersect(['wordpress-seo/wp-seo.php','seo-by-rank-math/rank-math.php'],get_option('active_plugins',[]));
if (!in_array($expected, $providers, true) || !defined($expected==='wordpress-seo/wp-seo.php' ? 'WPSEO_VERSION' : 'RANK_MATH_VERSION') || count($providers)!==1 || ($expected && !in_array($expected,$providers,true)) || Seo::enabled()) {
    throw new RuntimeException('SEO handoff failed for '.$expected.' active: '.implode(',', $providers).' built-in: '.(int)Seo::enabled());
}
$pages = get_option('jaam_pages');
$faq = (int) $pages['faq'];
$old = get_post_meta($faq, '_jaam_faq_sections', true);
$exists = metadata_exists('post',$faq,'_jaam_faq_sections');
try {
    update_post_meta($faq, '_jaam_faq_sections', [[
        'title'=>'FAQ','questions'=>[['title'=>'Question', 'answer'=>'Plugin handoff']],
    ]]);
    query_posts('page_id='.$faq);
    the_post();
    ob_start();
    Seo::head();
    Seo::crumbs([['FAQ']]);
    get_template_part('template-parts/service/faq');
    $output = ob_get_clean();
    if (!str_contains($output,'Plugin handoff') || str_contains($output,'application/ld+json') ||
        str_contains($output,'og:') || str_contains($output,'rel="canonical"')) {
        throw new RuntimeException('Theme SEO output overlaps the provider or loses FAQ content');
    }
} finally {
    wp_reset_query();
    if ($exists) {
        update_post_meta($faq,'_jaam_faq_sections',$old);
    } else {
        delete_post_meta($faq,'_jaam_faq_sections');
    }
}
echo "SEO handoff $expected OK\n";
