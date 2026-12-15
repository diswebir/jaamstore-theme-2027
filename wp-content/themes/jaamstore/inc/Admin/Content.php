<?php
namespace JaamStore\Admin;
use JaamStore\Bootstrap;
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
                    'body' => wp_kses_post($parts[$i + 1]),
                ];
            }
        }
        return $data;
    }
}
