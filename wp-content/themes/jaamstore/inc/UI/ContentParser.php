<?php
declare(strict_types=1);
namespace JaamStore\UI;

/**
 * Classic-editor HTML in, anchored HTML out: every H2/H3 that does not already
 * own an id gets a stable one so the reading sidebar can build a clickable
 * table of contents from the very same markup the reader sees.
 */
final class ContentParser
{
    /** Add unique ids to untagged H2/H3 headings. Idempotent. */
    public static function anchor(string $html): string
    {
        $used = [];
        return preg_replace_callback(
            '~<h([23])\b([^>]*)>(.*?)</h\1>~isu',
            static function (array $match) use (&$used, $html): string {
                [$full, $level, $attrs, $inner] = [$match[0], $match[1], $match[2], $match[3]];
                if (preg_match('/\sid\s*=/i', $attrs)) {
                    return $full;
                }
                $base = 'jaam-section';
                $id = $base;
                $n = 1;
                while (isset($used[$id]) || self::taken($id, $html)) {
                    $id = $base . '-' . $n++;
                }
                $used[$id] = true;
                return sprintf('<h%s id="%s"%s>%s</h%s>', $level, $id, $attrs, $inner, $level);
            },
            $html
        ) ?? $html;
    }

    /**
     * TOC entries for the anchored document: [[id, plain label], ...].
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function headings(string $html): array
    {
        $out = [];
        if (!preg_match_all('~<h([23])\b([^>]*)>(.*?)</h\1>~isu', $html, $matches, PREG_SET_ORDER)) {
            return $out;
        }
        foreach ($matches as $match) {
            if (!preg_match('/\sid\s*=\s*["\']([^"\']+)["\']/i', $match[2], $id)) {
                continue;
            }
            $label = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($match[3])) ?? '');
            $label = html_entity_decode($label, ENT_QUOTES | ENT_HTML5);
            if ($label !== '') {
                $out[] = [$id[1], $label];
            }
        }
        return $out;
    }

    private static function taken(string $id, string $html): bool
    {
        return $html !== '' && str_contains($html, 'id="' . $id . '"');
    }
}
