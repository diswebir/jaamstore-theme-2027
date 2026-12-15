<?php
namespace JaamStore\Catalog;

use JaamStore\Admin\ThemeOptions\StudioPresets;

final class ProductImages {
    public static function register(): void {
        add_filter('woocommerce_product_get_image',static function ($html,$product,$size,$attrs,$placeholder) {
            if (!$placeholder || is_admin() || $product->is_type('variation')) { return $html; }
            return self::decorate($html,$product,false);
        },20,5);
        add_filter('woocommerce_single_product_image_thumbnail_html',static function ($html,$id) {
            global $product;
            if (!$product instanceof \WC_Product || (int)$id !== (int)$product->get_image_id()) { return $html; }
            return self::decorate($html,$product,true);
        },20,2);
    }

    public static function fallback(int $id): string {
        $terms = get_the_terms($id,'product_cat');
        $priorities = [];
        foreach (is_array($terms) ? $terms : [] as $term) {
            $chain = array_merge([$term->term_id],get_ancestors($term->term_id,'product_cat','taxonomy'));
            foreach ($chain as $depth=>$termId) { $priorities[$termId] = count($chain)-$depth; }
        }
        arsort($priorities);
        foreach (array_keys($priorities) as $termId) {
            $url = StudioPresets::url(get_term_meta($termId,'_jaam_fallback_img',true));
            if ($url) { return $url; }
        }
        return get_theme_file_uri('assets/images/fallbacks/category-tech.png');
    }

    private static function decorate(string $html,\WC_Product $product,bool $single): string {
        $tags = new \WP_HTML_Tag_Processor($html);
        if (!$tags->next_tag('img')) { return $html; }
        $fallback = self::fallback($product->get_id());
        $tags->set_attribute('data-jaam-fallback',$fallback);
        $missing = !$product->get_image_id();
        if ($missing) {
            $tags->remove_attribute('srcset');
            $tags->set_attribute('src',$fallback);
            $tags->set_attribute('alt',$product->get_name());
        }
        $notice = $single ? '<small class="jaam-image-note"'.($missing ? '' : ' hidden').'>تصویر نمایشی است</small>' : '';
        return $tags->get_updated_html().$notice;
    }
}
