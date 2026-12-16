<?php
namespace JaamStore\Catalog;

final class ProductImage
{
    public static function fallback(\WC_Product $product): string
    {
        $ids = $product->get_category_ids();
        $parents = [];
        foreach ($ids as $id) {
            $url = get_term_meta($id, '_jaam_fallback_img', true);
            if ($url) return esc_url_raw($url);
            $parents = array_merge($parents, get_ancestors($id, 'product_cat', 'taxonomy'));
        }
        foreach (array_unique($parents) as $id) {
            $url = get_term_meta($id, '_jaam_fallback_img', true);
            if ($url) return esc_url_raw($url);
        }
        return get_theme_file_uri('assets/images/fallbacks/category-tech.png');
    }

    public static function boot(): void
    {
        add_action('loop_start', static function (\WP_Query $query): void {
            if (is_admin() || !taxonomy_exists('product_cat')) return;
            $terms = [];
            foreach ($query->posts as $post) {
                if (!$post instanceof \WP_Post || $post->post_type !== 'product' || has_post_thumbnail($post)) continue;
                $categories = get_the_terms($post, 'product_cat');
                if (!is_array($categories)) continue;
                foreach ($categories as $term) {
                    if (!$term instanceof \WP_Term) continue;
                    $terms[$term->term_id] = true;
                }
            }
            foreach (array_keys($terms) as $id) {
                foreach (get_ancestors($id, 'product_cat', 'taxonomy') as $parent) $terms[$parent] = true;
            }
            if ($terms) update_termmeta_cache(array_keys($terms));
        });
        add_filter('woocommerce_product_get_image', function ($html, $product) {
            if (is_admin() || $product->is_type('variation') || $product->get_image_id()) return $html;
            return self::decorate($html, $product, false);
        }, 10, 2);
        add_filter('woocommerce_single_product_image_thumbnail_html', function ($html, $attachment) {
            global $product;
            if ($attachment || !$product instanceof \WC_Product) return $html;
            return self::decorate($html, $product, true);
        }, 10, 2);
    }

    private static function decorate(string $html, \WC_Product $product, bool $gallery): string
    {
        $tag = new \WP_HTML_Tag_Processor($html);
        if (!$tag->next_tag('img')) return $html;
        $fallback = self::fallback($product);
        $tag->remove_attribute('srcset');
        $tag->set_attribute('src', $fallback);
        if ($gallery) $tag->set_attribute('data-jaam-gallery', '1');
        $html = $tag->get_updated_html();
        if ($gallery) {
            $html = preg_replace('~</div>\s*$~', '<small>تصویر نمایشی است</small></div>', $html);
        }
        return $html;
    }
}
