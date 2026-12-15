<?php
namespace JaamStore\Catalog;

/** Resolve builder selections against the current catalogue, not a copy of its content. */
final class Sources
{
    public static function columns(array $group): array
    {
        if (($group['mode'] ?? 'auto') === 'auto') {
            if (empty($group['parent'])) {
                return [];
            }
            $children = Categories::children((int) $group['parent']);
            return array_map(fn($links) => ['title' => '', 'links' => $links], array_chunk($children, 6));
        }
        $columns = [];
        foreach ($group['columns'] ?? [] as $column) {
            $links = [];
            foreach ($column['links'] ?? [] as $link) {
                if (!empty($link['category'])) {
                    $term = get_term($link['category'], 'product_cat');
                    if (!$term || is_wp_error($term)) {
                        continue;
                    }
                    $item = Categories::read($term);
                    $link['url'] = $item['url'];
                    $link['title'] = $link['title'] ?: $item['label'];
                } elseif (!empty($link['page'])) {
                    if (get_post_status($link['page']) !== 'publish') {
                        continue;
                    }
                    $link['url'] = get_permalink($link['page']);
                    $link['title'] = $link['title'] ?: get_the_title($link['page']);
                }
                if (!empty($link['url'])) {
                    $links[] = $link;
                }
            }
            if ($links) {
                $columns[] = ['title' => $column['title'], 'links' => $links];
            }
        }
        return $columns;
    }
    public static function rail(array $config): array
    {
        if (!function_exists('wc_get_products')) {
            return [];
        }
        $limit = min(100, max(1, (int) ($config['count'] ?? 10)));
        $args = [
            'status' => 'publish',
            'limit' => $limit,
            'visibility' => 'catalog',
            'orderby' => 'date',
            'order' => 'DESC',
        ];
        if (!empty($config['category'])) {
            $args['product_category_id'] = [(int) $config['category']];
        }
        switch ($config['source'] ?? 'featured') {
            case 'manual':
                $args['include'] = array_values(
                    array_filter(array_map('absint', array_column($config['products'] ?? [], 'id'))),
                );
                $args['orderby'] = 'post__in';
                break;
            case 'sale':
                $args['include'] = wc_get_product_ids_on_sale();
                break;
            case 'latest':
                $args['stock_status'] = 'instock';
                break;
            default:
                $args['featured'] = true;
        }
        if (isset($args['include']) && !$args['include']) {
            return [];
        }
        return wc_get_products($args);
    }
}
