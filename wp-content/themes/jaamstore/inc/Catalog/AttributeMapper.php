<?php
namespace JaamStore\Catalog;
use JaamStore\{Bootstrap, Admin\Schema};
final class AttributeMapper
{
    const ROLES = [
        'brand' => ['برند', 'شرکت سازنده', 'سازنده', 'manufacturer', 'brand', 'product_brand'],
        'storage' => ['حافظه داخلی', 'ظرفیت حافظه داخلی', 'internal storage', 'ظرفیت', 'حافظه', 'storage'],
        'ram' => ['حافظه رم', 'رم', 'ram'],
        'color' => ['رنگ', 'رنگ بندی', 'رنگ‌بندی', 'colour', 'color'],
    ];
    static function key($s)
    {
        return str_replace(' ', '', Normalizer::normalize(preg_replace('/^pa_/', '', urldecode($s))));
    }
    private static array $cache = [];

    public static function invalidate(int $id): void
    {
        unset(self::$cache[$id]);
    }

    static function read($product)
    {
        if (!$product instanceof \WC_Product) return [];
        if ($product->is_type('variation')) {
            $product = wc_get_product($product->get_parent_id());
        }
        if (!$product) {
            return [];
        }
        $id = $product->get_id();
        if (!$id || is_admin() || $product->get_changes()) {
            return self::map($product);
        }
        if (count(self::$cache) >= 100) {
            self::$cache = [];
        }
        return self::$cache[$id] ??= self::map($product);
    }

    private static function map($product): array
    {
        $settings = Bootstrap::settings('shop');
        static $rules, $lastGroups, $aliases;
        if ($lastGroups !== $settings['groups']) {
            $lastGroups = $settings['groups'];
            $rules = new SpecGroups($lastGroups);
        }
        $aliases ??= array_map(fn($names) => array_map([self::class, 'key'], $names), self::ROLES);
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
        $specs = $groups = $mapped = $auto = $sources = $placed = [];
        foreach ($rows as [$slug, $label, $values, $group]) {
            $values = array_values(array_filter(array_map('trim', $values), 'strlen'));
            if (!$values) {
                continue;
            }
            $keys = [self::key($slug), self::key($label)];
            foreach ($aliases as $role => $names) {
                if (($settings[$role] ?? '') === $slug) {
                    $mapped[$role] = $values;
                    $sources[$role] = $slug;
                } elseif (array_intersect($keys, $names)) {
                    $auto[$role] = array_merge($auto[$role] ?? [], $values);
                    $sources[$role] ??= $slug;
                }
            }
            $group = $group ?: ($placed[$label] ?? $rules->resolve($keys));
            if (isset($placed[$label]) && $placed[$label] !== $group) {
                $previous = $placed[$label];
                unset($groups[$previous][$label]);
                if (!$groups[$previous]) unset($groups[$previous]);
            }
            $placed[$label] = $group;
            $existing = isset($specs[$label]) ? explode('، ', $specs[$label]) : [];
            $specs[$label] = implode('، ', array_unique([...$existing, ...$values]));
            $groups[$group][$label] = $specs[$label];
        }
        $roles = $mapped + $auto;
        $terms = get_the_terms($id, 'product_cat');
        $categories = is_array($terms) ? wp_list_pluck($terms, 'name') : [];
        $brand = $roles['brand'][0] ?? '';
        if (!$brand && taxonomy_exists('product_brand')) {
            $brands = wp_get_post_terms($id, 'product_brand', ['fields' => 'names']);
            if (!is_wp_error($brands)) {
                $brand = $brands[0] ?? '';
            }
        }
        if (!$brand || ($settings['brand'] ?? '') === 'category') {
            $categoryOnly = ($settings['brand'] ?? '') === 'category' && $categories;
            $source = Normalizer::normalize(
                implode(' ', $categories) . ($categoryOnly ? '' : ' ' . $product->get_name()),
            );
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
        if (in_array($brand, ['iphone','macbook'], true)) $brand = 'apple';
        $capacities = [
            'storage' => Normalizer::capacities($roles['storage'] ?? []),
            'ram' => Normalizer::capacities($roles['ram'] ?? []),
        ];
        $storage = $capacities['storage'][0] ?? '';
        $ram = $capacities['ram'][0] ?? '';
        $colors = [];
        $english = [
            'black' => 'مشکی',
            'white' => 'سفید',
            'blue' => 'آبی',
            'green' => 'سبز',
            'silver' => 'نقره‌ای',
            'navy' => 'سرمه‌ای',
            'titanium' => 'تیتانیوم',
            'pink' => 'صورتی',
            'purple' => 'بنفش',
            'gold' => 'طلایی',
            'red' => 'قرمز',
            'orange' => 'نارنجی',
            'yellow' => 'زرد',
            'gray' => 'خاکستری',
            'grey' => 'خاکستری',
        ];
        foreach ($roles['color'] ?? [] as $name) {
            foreach (preg_split('/[,،|]/u', $name) as $v) {
                $colorKey = self::key($v);
                if (isset($english[$colorKey])) {
                    $colors[trim($v)] = Schema::PALETTE[$english[$colorKey]];
                    continue;
                }
                foreach (Schema::PALETTE as $key => $hex) {
                    if (str_contains($colorKey, self::key(str_replace('‌ای', '', $key)))) {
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
        $groups = $rules->ordered($groups);
        return compact(
            'brand',
            'storage',
            'ram',
            'colors',
            'specs',
            'groups',
            'categories',
            'capacities',
            'sources',
        );
    }
}
