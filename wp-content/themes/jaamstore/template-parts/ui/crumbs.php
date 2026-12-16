<?php
use JaamStore\UI\Icons;

$items = $args['items'] ?? [];
if (!$items) {
    $object = get_queried_object();
    $term = $object instanceof WP_Term ? $object : null;
    if (is_singular(['product', 'post'])) {
        $terms = get_the_terms(get_queried_object_id(), is_singular('product') ? 'product_cat' : 'category');
        if (is_array($terms)) {
            $depth = -1;
            foreach ($terms as $candidate) {
                $level = count(get_ancestors($candidate->term_id, $candidate->taxonomy, 'taxonomy'));
                if ($level > $depth) {
                    $term = $candidate;
                    $depth = $level;
                }
            }
        }
    }
    if ($term) {
        $ids = array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy'));
        $ids[] = $term->term_id;
        foreach ($ids as $id) {
            $ancestor = get_term($id, $term->taxonomy);
            if ($ancestor instanceof WP_Term) {
                $url = get_term_link($ancestor);
                $items[] = [$ancestor->name, is_wp_error($url) ? '' : $url];
            }
        }
    }
    if (!$items || !($object instanceof WP_Term)) {
        $items[] = [is_singular() ? get_the_title() : wp_get_document_title()];
    }
}
JaamStore\Setup\Seo::crumbs($items);
?>
<nav class="crumbs" aria-label="<?php esc_attr_e('مسیر صفحه','jaamstore'); ?>">
    <a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('خانه','jaamstore'); ?></a>
    <?php foreach ($items as $i => $item) : ?>
        <span><?php echo Icons::get('chevron-left', 14); ?>
        <?php if ($i === array_key_last($items)) : ?>
            <span aria-current="page"><?php echo esc_html($item[0]); ?></span>
        <?php elseif (!empty($item[1])) : ?>
            <a href="<?php echo esc_url($item[1]); ?>"><?php echo esc_html($item[0]); ?></a>
        <?php else : echo esc_html($item[0]); endif; ?>
        </span>
    <?php endforeach; ?>
</nav>
