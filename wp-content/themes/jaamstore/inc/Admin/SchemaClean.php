<?php
declare(strict_types=1);
namespace JaamStore\Admin;
use JaamStore\UI\Icons;
trait SchemaClean
{
    public static function clean(array $fields, array $data): array
    {
        $out = [];
        foreach ($fields as $key => $field) {
            $type = is_array($field) ? $field[1] : 'text';
            $v = $data[$key] ?? '';
            if ($type === 'rows' || $type === 'group') {
                $rows = is_array($v) ? $v : [];
                $out[$key] =
                    $type === 'rows'
                        ? array_map(
                            fn(array $r): array => self::clean($field[2], $r),
                            array_values(array_filter($rows, 'is_array')),
                        )
                        : self::clean($field[2], $rows);
                continue;
            }
            $v = is_scalar($v) ? (string) $v : '';
            $out[$key] = match ($type) {
                'select' => array_key_exists($v, $field[2]) ? $v : array_key_first($field[2]),
                'icon' => Icons::get($v) !== '' ? $v : '',
                'check' => (bool) $v,
                'product', 'product_cat', 'category', 'page', 'number' => absint(\JaamStore\Catalog\Normalizer::digits($v)),
                'email' => sanitize_email($v),
                'color' => sanitize_hex_color($v) ?: '',
                'url', 'image' => esc_url_raw($v, ['http', 'https']),
                'area' => sanitize_textarea_field($v),
                'rich' => wp_kses_post($v),
                'badge' => self::badge(wp_kses(
                    $v,
                    [
                        'a' => ['href' => true, 'referrerpolicy' => true, 'target' => true],
                        'img' => ['src' => true, 'alt' => true, 'referrerpolicy' => true, 'id' => true],
                    ],
                    ['https'],
                )),
                'frame' => self::frame($v),
                default => sanitize_text_field($v),
            };
        }
        return $out;
    }
    private static function badge(string $html): string
    {
        $tag = new \WP_HTML_Tag_Processor($html);
        while ($tag->next_tag('a')) $tag->set_attribute('rel', 'noopener');
        return $tag->get_updated_html();
    }

}
