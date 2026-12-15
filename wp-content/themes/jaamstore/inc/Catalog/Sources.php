<?php
namespace JaamStore\Catalog;

/** Resolve builder selections against the current catalogue, not a copy of its content. */
final class Sources
{
    /** Resolve only enabled sections in their saved order, without querying disabled rails. */
    public static function homepage(array $config): array
    {
        $sections = [];
        foreach ($config['sections'] ?? [] as $row) {
            if (empty($row['enabled'])) {
                continue;
            }
            $key = $row['key'];
            if (!isset(\JaamStore\Admin\Schema::SECTIONS[$key])) {
                continue;
            }
            $sections[$key] = match ($key) {
                'orbs' => ($config['orb_mode'] ?? 'auto') === 'auto'
                    ? Categories::quick()
                    : self::categoryItems($config['orbs'] ?? []),
                'brands' => !empty($config['brands'])
                    ? self::categoryItems($config['brands'])
                    : (!empty($config['parent'])
                        ? Categories::children((int) $config['parent'])
                        : []),
                'first', 'second' => ['settings' => $config[$key], 'items' => self::rail($config[$key])],
                'journal' => [
                    'title' => $config['journal']['title'],
                    'items' => get_posts([
                        'post_type' => 'post',
                        'post_status' => 'publish',
                        'has_password' => false,
                        'posts_per_page' => max(1, min(100, (int) $config['journal']['count'])),
                        'cat' => absint($config['journal']['category'] ?? 0),
                    ]),
                    'benefits' => $config['benefits'] ?? [],
                ],
                default => $config[$key] ?? [],
            };
        }
        return $sections;
    }

    private static function categoryItems(array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (empty($row['category'])) {
                if (!empty($row['url'])) {
                    $items[] = $row;
                }
                continue;
            }
            $term = get_term((int) $row['category'], 'product_cat');
            if (!($term instanceof \WP_Term)) {
                continue;
            }
            $items[] = array_filter($row, static fn($value) => $value !== '') + Categories::read($term);
        }
        return $items;
    }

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
