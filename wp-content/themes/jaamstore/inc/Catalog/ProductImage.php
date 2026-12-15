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
        add_filter('woocommerce_product_get_image', function ($html, $product) {
            if (is_admin() || $product->is_type('variation')) return $html;
            return self::decorate($html, $product, !$product->get_image_id(), false);
        }, 10, 2);
        add_filter('woocommerce_single_product_image_thumbnail_html', function ($html, $attachment) {
            global $product;
            if (!$product instanceof \WC_Product) return $html;
            return self::decorate($html, $product, !$attachment, true);
        }, 10, 2);
    }

    private static function decorate(string $html, \WC_Product $product, bool $missing, bool $gallery): string
    {
        $tag = new \WP_HTML_Tag_Processor($html);
        if (!$tag->next_tag('img')) return $html;
        $fallback = self::fallback($product);
        if ($missing) {
            $tag->remove_attribute('srcset');
            $tag->set_attribute('src', $fallback);
        } else {
            $tag->set_attribute('data-jaam-fallback', $fallback);
        }
        if ($gallery) $tag->set_attribute('data-jaam-gallery', '1');
        $html = $tag->get_updated_html();
        if ($gallery && $missing) {
            $html = preg_replace('~</div>\s*$~', '<small>تصویر نمایشی است</small></div>', $html);
        }
        return $html;
    }
}
