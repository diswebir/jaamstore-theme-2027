<?php
namespace JaamStore\Catalog;
final class Categories
{
    public static function read(\WP_Term $term): array
    {
        $meta = fn($key) => get_term_meta($term->term_id, '_jaam_' . $key, true);
        $link = get_term_link($term);
        return [
            'id' => $term->term_id,
            'title' => $term->name,
            'url' => is_wp_error($link) ? '' : $link,
            'label' => $meta('short_label') ?: preg_replace('/^گوشی\s+/u', '', $term->name),
            'image' =>
                $meta('cat_art') ?:
                wp_get_attachment_image_url(get_term_meta($term->term_id, 'thumbnail_id', true), 'medium'),
            'style' => $meta('orb_style') ?: 'orange',
            'cord' => (bool) $meta('cord'),
            'position' => (int) $meta('position'),
            'fallback' => $meta('fallback_img'),
        ];
    }
    public static function children(int $parent): array
    {
        $terms = get_terms(['taxonomy' => 'product_cat', 'parent' => $parent, 'hide_empty' => false]);
        return is_wp_error($terms) ? [] : array_map([self::class, 'read'], $terms);
    }
    public static function quick(): array
    {
        $terms = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
            'meta_key' => '_jaam_quick',
            'meta_value' => '1',
        ]);
        if (is_wp_error($terms)) {
            return [];
        }
        $items = array_map([self::class, 'read'], $terms);
        usort($items, fn($a, $b) => $a['position'] <=> $b['position']);
        return $items;
    }
}
