<?php
declare(strict_types=1);
namespace JaamStore\Admin;

use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;

final class Fields
{
    public static function clean(array $schema, array $input = []): array
    {
        $result = [];
        // Preserve drag order only for known homepage sections.
        if ((reset($schema)['type'] ?? '') === 'section') {
            $schema = array_replace(array_intersect_key($input, $schema), $schema);
        }
        foreach ($schema as $key => $field) {
            $type = $field['type'] ?? 'text';
            $rules = $field['rules'] ?? [];
            $value = $input[$key] ?? ($field['initial'] ?? '');
            $text = is_scalar($value) ? (string) $value : '';
            $list = is_array($value) ? $value : [];
            $result[$key] = match ($type) {
                'section', 'group' => self::clean($rules, $list),
                'rows' => array_map(
                    fn($row) => self::clean($rules, $row),
                    array_values(array_filter($list, 'is_array')),
                ),
                'toggle' => in_array($value, [true, 1, '1'], true),
                'select' => isset($rules[$text]) ? $text : $field['initial'] ?? '',
                'multi' => array_values(
                    array_intersect(array_keys($rules), array_filter($list, 'is_string')),
                ),
                'image' => $text && StudioPresets::url($text) ? $text : '',
                'icon' => Icons::get($text) ? $text : '',
                'count' => max(1, min(500, (int) $text)),
                'number' => $text === '' ? '' : absint($text),
                'product', 'post', 'page' => $text && get_post_type(absint($text)) === $type ? absint($text) : 0,
                'product_cat', 'category' => $text && term_exists(absint($text), $type) ? absint($text) : 0,
                'url' => esc_url_raw($text, ['http', 'https', 'tel', 'mailto']),
                'email' => sanitize_email($text),
                'area' => sanitize_textarea_field($text),
                'rich' => wp_kses_post($text),
                'color' => sanitize_hex_color($text) ?: $field['initial'] ?? '',
                'badge' => wp_kses(
                    $text,
                    [
                        'a' => ['href' => true, 'referrerpolicy' => true, 'rel' => true],
                        'img' => ['src' => true, 'alt' => true, 'code' => true, 'referrerpolicy' => true],
                    ],
                    ['https'],
                ),
                'map' => self::map($text),
                default => sanitize_text_field($text),
            };
        }
        return $result;
    }

    private static function map(string $html): string
    {
        $tags = new \WP_HTML_Tag_Processor($html);
        if (!$tags->next_tag('iframe')) {
            return '';
        }
        $url = esc_url_raw((string) $tags->get_attribute('src'), ['https']);
        if (!preg_match('~^https://(?:www\.|maps\.)?(?:google\.com|neshan\.org|balad\.ir)/~i', $url)) {
            return '';
        }
        return '<iframe title="نقشه فروشگاه" loading="lazy" sandbox="allow-scripts allow-popups" src="' .
            esc_url($url) .
            '"></iframe>';
    }

    public static function render(string $key, array $schema, array $data): void
    {
        $json = static fn($value) => esc_attr(wp_json_encode($value, JSON_UNESCAPED_UNICODE));
        printf(
            '<div class="jaam-fields" data-schema="%s"><input type="hidden" disabled name="jaam[%s]" value="%s"></div>',
            $json($schema),
            esc_attr($key),
            $json($data),
        );
    }
}
