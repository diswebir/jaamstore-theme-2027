<?php
declare(strict_types=1);
namespace JaamStore\Admin;
trait SchemaFrame
{
    public static function frame(string $html): string
    {
        $tag = new \WP_HTML_Tag_Processor($html);
        if (!$tag->next_tag('iframe')) {
            return '';
        }
        $url = (string) $tag->get_attribute('src');
        if (!preg_match('~^https://(?:[a-z0-9-]+\.)*(?:google\.com|neshan\.org|balad\.ir)/~i', $url)) {
            return '';
        }
        return '<iframe sandbox="allow-scripts" loading="lazy" src="' .
            esc_url($url) .
            '" title="نقشه"></iframe>';
    }
}
