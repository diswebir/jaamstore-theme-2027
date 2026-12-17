<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

use JaamStore\Meta;

use JaamStore\Admin\ThemeOptions\OptionsSchema;

/** Map WooCommerce attributes to catalog roles. */
final class AttributeMapper
{
    private const ALIASES = [
        'brand' => ['برند', 'شرکت سازنده', 'brand', 'productbrand'],
        'ram' => ['رم', 'حافظه رم', 'ram'],
        'storage' => ['حافظه داخلی', 'حافظه', 'ظرفیت', 'storage'],
        'color' => ['رنگ', 'رنگ بندی', 'color', 'colour'],
    ];

    private static function normalize(string $name): string
    {
        $name = strtr(rawurldecode(strtolower($name)), ['ي' => 'ی', 'ك' => 'ک']);
        return preg_replace('/^pa_|[\s‌_-]+/u', '', $name);
    }

    /**
     * @param array<string,mixed> $settings
     */
    private static function role(string $name, string $label, array $settings): ?string
    {
        foreach (self::ALIASES as $role => $aliases) {
            if ($settings[$role] !== 'auto' && $settings[$role] === $name) {
                return $role;
            }
        }
        $names = [self::normalize($name), self::normalize($label)];
        foreach (self::ALIASES as $role => $aliases) {
            if (
                $settings[$role] === 'auto' &&
                array_intersect($names, array_map([self::class, 'normalize'], $aliases))
            ) {
                return $role;
            }
        }
        return null;
    }

    private static function brand(\WC_Product $product, string $method): string
    {
        $id = $product->get_id();
        if ($method === 'auto' && taxonomy_exists('product_brand')) {
            $brands = get_the_terms($id, 'product_brand');
            if (is_array($brands) && $brands) {
                return $brands[0]->name;
            }
        }
        $terms = get_the_terms($id, 'product_cat');
        $labels = [];
        foreach (is_array($terms) ? $terms : [] as $term) {
            $label =
                Meta::text(get_term_meta($term->term_id, '_jaam_short_label', true)) ?:
                preg_replace('/^گوشی\s+/u', '', $term->name);
            if ($term->parent) {
                array_unshift($labels, $label);
            } else {
                $labels[] = $label;
            }
        }
        if ($method === 'category') {
            return $labels[0] ?? '';
        }
        $dictionary = [
            'apple' => 'اپل',
            'iphone' => 'اپل',
            'macbook' => 'اپل',
            'airpod' => 'اپل',
            'samsung' => 'سامسونگ',
            'galaxy' => 'سامسونگ',
            'xiaomi' => 'شیائومی',
            'redmi' => 'شیائومی',
            'poco' => 'پوکو',
            'motorola' => 'موتورولا',
            'honor' => 'آنر',
            'huawei' => 'هواوی',
        ];
        foreach (
            explode(' ', Normalizer::search(implode(' ', $labels) . ' ' . $product->get_name()))
            as $token
        ) {
            if (isset($dictionary[$token])) {
                return $dictionary[$token];
            }
        }
        return is_array($terms) && !empty($terms[0]->parent) ? $labels[0] : '';
    }

    /**
     * @return array<string,mixed>
     */
    public static function read(\WC_Product $product): array
    {
        $settings = jaam_settings('shop');
        $roles = array_fill_keys(array_keys(self::ALIASES), '');
        $colors = [];
        $colorKey = '';
        static $compiled;
        if (($compiled['source'] ?? null) !== $settings['groups']) {
            $groups = $mapping = [];
            foreach ($settings['groups'] as $group) {
                if (!$group['title']) {
                    continue;
                }
                $groups[$group['title']] = [];
                foreach ($group['attributes'] as $key) {
                    $mapping[$key] = $group['title'];
                }
            }
            $compiled = ['source' => $settings['groups'], 'groups' => $groups, 'mapping' => $mapping];
        }
        ['groups' => $groups, 'mapping' => $mapping] = $compiled;
        foreach ($product->get_attributes() as $attr) {
            if (
                !($attr instanceof \WC_Product_Attribute) ||
                (!$attr->get_visible() && !$attr->get_variation())
            ) {
                continue;
            }
            $name = Meta::text($attr->get_name());
            if ($name === '') {
                continue;
            }
            $label = Meta::text(wc_attribute_label($name, $product));
            $value = Meta::text($product->get_attribute($name));
            if ($value === '') {
                continue;
            }
            if ($attr->get_visible()) {
                $groups[$mapping[$name] ?? 'سایر مشخصات'][$label] = $value;
            }
            $role = self::role($name, $label, $settings);
            if ($role) {
                $roles[$role] = $value;
            }
            if ($role === 'color') {
                $colorKey = sanitize_title($name);
            }
        }
        foreach (Meta::rows($product->get_meta('_jaam_custom_specs'), ['title', 'value', 'group']) as $spec) {
            if ($spec['title'] === '') {
                continue;
            }
            $groups[$spec['group'] ?: 'سایر مشخصات'][$spec['title']] = $spec['value'];
            $role = self::role($spec['title'], $spec['title'], $settings);
            if ($role && !$roles[$role]) {
                $roles[$role] = $spec['value'];
            }
        }
        if (!$roles['brand'] && in_array($settings['brand'], ['auto', 'category'], true)) {
            $roles['brand'] = self::brand($product, $settings['brand']);
        }
        foreach (['storage' => 'حافظه(?: داخلی)?|ظرفیت', 'ram' => 'رم|ram'] as $key => $pattern) {
            if (
                !$roles[$key] &&
                $settings[$key] === 'auto' &&
                preg_match(
                    '/(?:' . $pattern . ')\s*:?\s*(\d+\s*(?:gb|tb|گیگابایت|ترابایت|گیگ)?)/iu',
                    Normalizer::latin($product->get_name()),
                    $match,
                )
            ) {
                $roles[$key] = trim($match[1]);
            }
            $roles[$key . '_gb'] = Normalizer::capacities($roles[$key]);
        }
        foreach (preg_split('/[,،|]/u', $roles['color']) as $part) {
            foreach (OptionsSchema::COLORS as $title => $color) {
                if (
                    str_contains(self::normalize($part), preg_replace('/ای$/u', '', self::normalize($title)))
                ) {
                    $colors[$color] = ['title' => trim($part), 'color' => $color];
                    break;
                }
            }
        }
        foreach (Meta::rows($product->get_meta('_jaam_colors'), ['title', 'color']) as $item) {
            if (preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $item['color'])) {
                $colors[$item['color']] = $item;
            }
        }
        return $roles + [
            'groups' => array_filter($groups),
            'colors' => array_values($colors),
            'color_key' => $colorKey,
        ];
    }
}
