<?php
// Post category, tag, date and author archives share the magazine shell.
get_header();
global $wp_query;
if (is_category()) {
    $term = get_queried_object();
    $title = $term->name;
    $description = (string) term_description($term->term_id);
} elseif (is_tag()) {
    $term = get_queried_object();
    $title = $term->name;
    $description = (string) term_description($term->term_id);
} else {
    $title = wp_strip_all_tags(get_the_archive_title());
    $description = (string) get_the_archive_description();
}
get_template_part('template-parts/magazine/listing', null, [
    'title' => $title !== '' ? $title : 'مجله جم',
    'description' => $description,
    'posts' => $wp_query->posts,
    'feature' => null,
    'blogUrl' => jaam_page_url('blog'),
]);
get_footer();
