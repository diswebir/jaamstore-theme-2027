<?php
declare(strict_types=1);

namespace JaamStoreCore\Options;

/**
 * Single grapheme implementation for the whole core (plan 02/01
 * §3.2 counting unit; fix round 1 architect A5). Options, Meta and
 * Notifications all delegate here so caps can never disagree when
 * the intl extension is absent: the fallback counts extended
 * grapheme clusters (\X), never code points.
 */
final class Grapheme
{
    public static function nfc(string $text): string
    {
        if (class_exists('Normalizer')) {
            $out = \Normalizer::normalize($text, \Normalizer::FORM_C);
            if (is_string($out)) {
                return $out;
            }
        }
        return $text;
    }

    /** Grapheme-cluster length after NFC. */
    public static function length(string $text): int
    {
        $text = self::nfc($text);
        if (function_exists('grapheme_strlen')) {
            $len = grapheme_strlen($text);
            if (false !== $len) {
                return (int) $len;
            }
        }
        return (int) preg_match_all('/\X/u', $text);
    }

    public static function truncate(string $text, int $max): string
    {
        $text = self::nfc($text);
        if ($max <= 0) {
            return '';
        }
        if (function_exists('grapheme_substr')) {
            $out = grapheme_substr($text, 0, $max);
            if (false !== $out) {
                return $out;
            }
        }
        preg_match_all('/\X/u', $text, $m);
        return implode('', array_slice($m[0], 0, $max));
    }
}
