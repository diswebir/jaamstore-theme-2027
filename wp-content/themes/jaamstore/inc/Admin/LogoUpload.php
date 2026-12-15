<?php
namespace JaamStore\Admin;
// Accept only basic vector shapes for a logo. Never enable unrestricted SVG in Media.
final class LogoUpload
{
    static function boot()
    {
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
        add_filter('upload_mimes', fn($mimes) => $mimes + ['svg' => 'image/svg+xml']);
        $file = wp_upload_bits('jaam-logo.svg', null, $output->saveXML($output->documentElement));
        if ($file['error']) {
            wp_send_json_error();
        }
        wp_send_json_success($file['url']);
    }
    private static function copy($node, $parent)
    {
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
                self::copy($child, $clean);
            }
        }
    }
}
