<?php
namespace JaamStore\Admin;
// Accept only basic vector shapes for a logo. Never enable unrestricted SVG in Media.
final class LogoUpload
{
    static function boot()
    {
        // Only retire an owned logo once the replacement has actually been saved.
        $retire = static function ($old, $new) {
            $url = $old['logo'] ?? '';
            if (!$url || $url === ($new['logo'] ?? '')) return;
            $id = attachment_url_to_postid($url);
            if ($id && get_post_meta($id, '_jaam_owned_logo', true)) {
                wp_schedule_single_event(time()+300, 'jaam_retire_logo', [$id]);
            }
        };
        add_action('update_option_jaam_identity', $retire, 10, 2);
        add_action('delete_option_jaam_identity', static function () use ($retire) {
            $retire(get_option('jaam_identity'), []);
        });
        add_action('wp_ajax_jaam_logo', [self::class, 'upload']);
    }
    static function upload()
    {
        check_ajax_referer('jaam_panel', 'nonce');
        if (!current_user_can('manage_options') || !current_user_can('upload_files')) {
            wp_send_json_error(null, 403);
        }
        $source = wp_unslash($_POST['svg'] ?? '');
        if (
            !class_exists('DOMDocument') ||
            !is_string($source) ||
            strlen($source) > 250000 ||
            stripos($source, '<!') !== false
        ) {
            wp_send_json_error();
        }
        $input = new \DOMDocument();
        if (!@$input->loadXML($source, LIBXML_NONET) || $input->documentElement->tagName !== 'svg') {
            wp_send_json_error();
        }
        $output = new \DOMDocument();
        self::copy($input->documentElement, $output);
        $allow = static fn($mimes) => $mimes + ['svg' => 'image/svg+xml'];
        add_filter('upload_mimes', $allow);
        try {
            $file = wp_upload_bits('jaam-logo.svg', null, $output->saveXML($output->documentElement));
        } finally {
            remove_filter('upload_mimes', $allow);
        }
        if ($file['error']) {
            wp_send_json_error();
        }
        $id = wp_insert_attachment([
            'post_title'=>'لوگوی جم استور', 'post_mime_type'=>'image/svg+xml', 'post_status'=>'inherit',
        ], $file['file'], 0, true);
        if (is_wp_error($id) || !$id) {
            wp_delete_file($file['file']);
            wp_send_json_error();
        }
        update_post_meta($id, '_jaam_owned_logo', 1);
        wp_send_json_success($file['url']);
    }
    private static function copy($node, $parent, int $depth = 0)
    {
        if ($depth > 32) wp_send_json_error();
        $doc = $parent instanceof \DOMDocument ? $parent : $parent->ownerDocument;
        if (
            !in_array(
                $node->tagName,
                ['svg', 'g', 'path', 'circle', 'rect', 'line', 'ellipse', 'polygon', 'polyline'],
                true,
            )
        ) {
            wp_send_json_error();
        }
        $clean = $doc->createElementNS('http://www.w3.org/2000/svg', $node->tagName);
        $parent->appendChild($clean);
        foreach ($node->attributes as $attr) {
            if (
                !in_array(
                    $attr->name,
                    [
                        'viewBox',
                        'width',
                        'height',
                        'x',
                        'y',
                        'x1',
                        'x2',
                        'y1',
                        'y2',
                        'cx',
                        'cy',
                        'r',
                        'rx',
                        'ry',
                        'd',
                        'points',
                        'fill',
                        'fill-rule',
                        'stroke',
                        'stroke-linecap',
                        'stroke-linejoin',
                        'stroke-width',
                        'opacity',
                        'transform',
                    ],
                    true,
                )
            ) {
                continue;
            }
            if (
                !preg_match('/^[a-z0-9#.,% +()\-]+$/iD', $attr->value) ||
                stripos($attr->value, 'url') !== false
            ) {
                wp_send_json_error();
            }
            $clean->setAttribute($attr->name, $attr->value);
        }
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                self::copy($child, $clean, $depth + 1);
            }
        }
    }
}
