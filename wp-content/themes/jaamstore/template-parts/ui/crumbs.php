<?php use JaamStore\UI\Icons;
$term = $args['term'] ?? get_queried_object();
$last = $args['title'] ?? '';
if ($term instanceof WP_Post) {
    $last = $last ?: get_the_title($term);
    $terms = get_the_terms($term, $term->post_type === 'product' ? 'product_cat' : 'category');
    $term = $terms[0] ?? null;
}
?><nav class="crumbs" aria-label="مسیر صفحه"><a href="<?php echo esc_url(home_url('/')); ?>">خانه</a><?php
if ($term instanceof WP_Term) {
    $ids = array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy'));
    if ($last) {
        $ids[] = $term->term_id;
    } else {
        $last = $term->name;
    }
    foreach ($ids as $id) {
        $parent = get_term($id, $term->taxonomy);
        $url = get_term_link($parent);
        if (!is_wp_error($url)) {
            echo '<span>',
                Icons::get('chevron-left', 14),
                '<a href="',
                esc_url($url),
                '">',
                esc_html($parent->name),
                '</a></span>';
        }
    }
}
echo '<span>', Icons::get('chevron-left', 14);
?><span aria-current="page"><?php echo esc_html($last ?: wp_get_document_title()); ?></span></span></nav>
