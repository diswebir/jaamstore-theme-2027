<?php
namespace JaamStore\UI;

final class Breadcrumbs
{
    public static function boot(): void
    {
        add_action('wp', static function (): void {
            if (!function_exists('is_woocommerce') || !is_woocommerce()) return;
            remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);
            add_action('woocommerce_before_main_content', static function (): void {
                $args = is_shop() ? ['title' => woocommerce_page_title(false), 'term' => false] : [];
                get_template_part('template-parts/ui/crumbs', null, $args);
            }, 20);
        });
    }

    private static function deepest(\WP_Post $post): ?\WP_Term
    {
        $taxonomy = match ($post->post_type) {
            'product' => 'product_cat', 'post' => 'category', default => null,
        };
        if (!$taxonomy) return null;
        $terms = get_the_terms($post, $taxonomy);
        if (!$terms || is_wp_error($terms)) return null;
        $selected = null;
        $depth = -1;
        foreach ($terms as $term) {
            $level = count(get_ancestors($term->term_id, $taxonomy, 'taxonomy'));
            if ($level > $depth || ($level === $depth && $term->term_id < $selected->term_id)) {
                $selected = $term;
                $depth = $level;
            }
        }
        return $selected;
    }

    public static function trail($object, string $title = ''): array
    {
        $links = [['خانه', home_url('/')]];
        $term = $object instanceof \WP_Term ? $object : null;
        if ($object instanceof \WP_Post) {
            $title = $title ?: get_the_title($object);
            $term = self::deepest($object);
            foreach (array_reverse(get_post_ancestors($object)) as $id) {
                if (get_post_status($id) === 'publish') $links[] = [get_the_title($id), get_permalink($id)];
            }
        }
        if ($term) {
            $ids = array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy'));
            if ($object instanceof \WP_Post) $ids[] = $term->term_id;
            else $title = $title ?: $term->name;
            foreach ($ids as $id) {
                $parent = get_term($id, $term->taxonomy);
                if (!$parent instanceof \WP_Term) continue;
                $url = get_term_link($parent);
                if (!is_wp_error($url)) $links[] = [$parent->name, $url];
            }
        }
        $links[] = [$title ?: wp_strip_all_tags(wp_get_document_title()), ''];
        return $links;
    }
}
