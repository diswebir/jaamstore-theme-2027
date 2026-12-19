<?php
namespace JaamStore\Admin;
use JaamStore\Bootstrap;
use JaamStore\Catalog\Categories;
final class Content
{
    // Read defaults without copying global contact information to individual pages.
    static function values(string $tab, int $id): array
    {
        $values = Schema::defaults($tab);
        $type = $tab === 'product_cat' ? 'term' : 'post';
        foreach (Schema::fields($tab) as $key => $field) {
            if ($id && metadata_exists($type, $id, '_jaam_' . $key)) {
                $values[$key] = get_metadata($type, $id, '_jaam_' . $key, true);
            }
        }
        return $values;
    }
    static function service(int $id): array
    {
        $tab = MetaBoxes::SERVICES[basename(get_page_template_slug($id) ?: '')] ?? '';
        $data = self::values($tab, $id);
        if ($tab === 'contact_page') {
            $data['contact'] = Bootstrap::settings('contact');
        }
        if ($tab === 'terms' && empty($data['clauses'])) {
            $text = get_post_field('post_content', $id);
            $parts = preg_split('~<h[23]\\b[^>]*>(.*?)</h[23]>~isu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
            for ($i = 1; $i < count($parts); $i += 2) {
                $data['clauses'][] = [
                    'title' => wp_strip_all_tags($parts[$i]),
                    'body' => wp_kses_post($parts[$i + 1] ?? ''),
                ];
            }
        }
        return $data;
    }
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

    private static function rail(array $config): array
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
            $term = get_term((int)$config['category'],'product_cat');
            if (!$term instanceof \WP_Term) return [];
            $args['category'] = [$term->slug];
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
