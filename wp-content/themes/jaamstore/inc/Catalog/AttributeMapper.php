<?php
namespace JaamStore\Catalog;
use JaamStore\{Bootstrap, Admin\Schema};
final class AttributeMapper
{
    const ROLES = [
        'brand' => ['برند', 'شرکت سازنده', 'brand', 'product_brand'],
        'storage' => ['حافظه داخلی', 'ظرفیت', 'حافظه', 'storage'],
        'ram' => ['حافظه رم', 'رم', 'ram'],
        'color' => ['رنگ', 'رنگ بندی', 'رنگ‌بندی', 'color'],
    ];
    static function key($s)
    {
        return str_replace(' ', '', Normalizer::normalize(preg_replace('/^pa_/', '', urldecode($s))));
    }
    static function read($product)
    {
        $settings = Bootstrap::settings('shop');
        $id = $product->get_id();
        $rows = [];
        foreach ($product->get_attributes() as $attribute) {
            $slug = $attribute->get_name();
            $label = wc_attribute_label($slug, $product);
            $values = $attribute->is_taxonomy()
                ? wp_list_pluck($attribute->get_terms() ?: [], 'name')
                : $attribute->get_options();
            $rows[] = [$slug, $label, $values, ''];
        }
        foreach ((array) get_post_meta($id, '_jaam_custom_specs', true) as $row) {
            if (!empty($row['key'])) {
                $rows[] = [$row['key'], $row['key'], [$row['value'] ?? ''], $row['group'] ?? ''];
            }
        }
        $specs = $groups = $mapped = $auto = [];
        foreach ($rows as [$slug, $label, $values, $group]) {
            $values = array_values(array_filter(array_map('trim', $values), 'strlen'));
            if (!$values) {
                continue;
            }
            $keys = [self::key($slug), self::key($label)];
            foreach (self::ROLES as $role => $aliases) {
                if (($settings[$role] ?? '') === $slug) {
                    $mapped[$role] = $values;
                }
                if (array_intersect($keys, array_map([self::class, 'key'], $aliases))) {
                    $auto[$role] = array_merge($auto[$role] ?? [], $values);
                }
            }
            if (!$group) {
                foreach ($settings['groups'] as $g) {
                    foreach (preg_split('/[,،\n]/u', $g['keys']) as $part) {
                        $token = self::key($part);
                        if (
                            $token !== '' &&
                            (str_contains($keys[0], $token) || str_contains($keys[1], $token))
                        ) {
                            $group = $g['title'];
                            break 2;
                        }
                    }
                }
            }
            $specs[$label] = $groups[$group ?: 'سایر مشخصات'][$label] = implode('، ', $values);
        }
        $roles = $mapped + $auto;
        $categories = wp_get_post_terms($id, 'product_cat', ['fields' => 'names']);
        $categories = is_wp_error($categories) ? [] : $categories;
        $brand = $roles['brand'][0] ?? '';
        if (!$brand && taxonomy_exists('product_brand')) {
            $brands = wp_get_post_terms($id, 'product_brand', ['fields' => 'names']);
            if (!is_wp_error($brands)) {
                $brand = $brands[0] ?? '';
            }
        }
        if (!$brand || ($settings['brand'] ?? '') === 'category') {
            $source = Normalizer::normalize(implode(' ', $categories) . ' ' . $product->get_name());
            if (
                preg_match(
                    '/\b(apple|iphone|macbook|samsung|galaxy|xiaomi|redmi|poco|honor|huawei|motorola)\b/',
                    $source,
                    $m,
                )
            ) {
                $brand = match ($m[1]) {
                    'iphone', 'macbook' => 'apple',
                    'galaxy' => 'samsung',
                    'redmi', 'poco' => 'xiaomi',
                    default => $m[1],
                };
            } elseif (($settings['brand'] ?? '') === 'category') {
                $brand = preg_replace('/^گوشی\s+/u', '', $categories[0] ?? '');
            }
        }
        $brand = Normalizer::normalize($brand);
        $storage = Normalizer::capacity($roles['storage'][0] ?? '');
        $ram = Normalizer::capacity($roles['ram'][0] ?? '');
        $colors = [];
        foreach ($roles['color'] ?? [] as $name) {
            foreach (preg_split('/[,،|]/u', $name) as $v) {
                foreach (Schema::PALETTE as $key => $hex) {
                    if (str_contains(self::key($v), self::key(str_replace('‌ای', '', $key)))) {
                        $colors[trim($v)] = $hex;
                        break;
                    }
                }
            }
        }
        foreach ((array) get_post_meta($id, '_jaam_colors', true) as $color) {
            if (!empty($color['hex'])) {
                $colors[$color['name'] ?: $color['hex']] = $color['hex'];
            }
        }
        $ordered = [];
        foreach ($settings['groups'] as $g) {
            if (isset($groups[$g['title']])) {
                $ordered[$g['title']] = $groups[$g['title']];
            }
        }
        $groups = $ordered + $groups;
        return compact('brand', 'storage', 'ram', 'colors', 'specs', 'groups', 'categories');
    }
}
