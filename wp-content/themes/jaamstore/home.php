<?php
// Magazine home: the posts page (page_for_posts) rendered with the Jaam shell.
get_header();
global $wp_query;
$blogId = (int) get_option('page_for_posts');
$title = $blogId ? (string) get_the_title($blogId) : '';
$title = $title !== '' ? $title : 'مجله جم';
$subtitle = '';
if ($blogId) {
    $subtitle = trim(wp_strip_all_tags((string) get_post_field('post_content', $blogId)));
}
$subtitle = $subtitle !== '' ? wp_trim_words($subtitle, 14) : 'راهنمای خرید، مقایسه و بررسی تخصصی محصولات دیجیتال';
$posts = $wp_query->posts;
$feature = null;
if (!is_paged() && $posts) {
    $featured = get_posts([
        'meta_key' => '_jaam_is_featured_post',
        'meta_value' => '1',
        'post_type' => 'post',
        'post_status' => 'publish',
        'has_password' => false,
        'numberposts' => 1,
        'fields' => 'ids',
    ]);
    if ($featured) {
        $feature = get_post((int) $featured[0]);
    }
}
get_template_part('template-parts/magazine/listing', null, [
    'title' => $title,
    'description' => $subtitle,
    'posts' => $posts,
    'feature' => $feature,
    'blogUrl' => jaam_page_url('blog'),
]);
get_footer();
