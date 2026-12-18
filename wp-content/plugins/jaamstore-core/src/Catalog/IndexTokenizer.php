<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Default index tokenizer seam. The governing normalizer is the
 * single pipeline of phase-3 step-2 §3.1 (builder B owns
 * Normalize* in this folder); the integrator injects it into
 * IndexBuilder so index and query share one version. This
 * fallback implements the same fold rules (NFC-ish fold, fa/ar
 * digits to latin, ZWNJ/dash separators, letter-digit split,
 * latin lowercase, <2-char tokens dropped except numbers) so
 * builder A works standalone and tests are deterministic.
 */
final class IndexTokenizer
{
    public const VERSION = 1;

    /** @return list<string> normalized tokens of one text */
    public static function tokenize(string $text): array
    {
        $folded = BrandAliases::fold(AttributeCapacity::latinDigits($text));
        $folded = (string) preg_replace('/([a-z])(\d)/u', '$1 $2', $folded);
        $folded = (string) preg_replace('/(\d)([a-z])/u', '$1 $2', $folded);
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $folded) ?: [];
        $out = [];
        foreach ($parts as $part) {
            if ('' === $part) {
                continue;
            }
            $length = function_exists('mb_strlen') ? mb_strlen($part, 'UTF-8') : strlen($part);
            if ($length < 2 && !is_numeric($part)) {
                continue;
            }
            $out[] = mb_substr($part, 0, 64, 'UTF-8');
        }
        return array_values(array_unique($out));
    }

    /** Normalized full title for phrase ranking (title_norm). */
    public static function titleNorm(string $title): string
    {
        return mb_substr(implode(' ', self::tokenize($title)), 0, 255, 'UTF-8');
    }

    /** SKU normalized: lowercase, no spaces/dashes (§3.2). */
    public static function skuNorm(string $sku): ?string
    {
        $sku = mb_strtolower(trim($sku), 'UTF-8');
        $sku = (string) preg_replace('/[\s\-_]+/u', '', $sku);
        return '' === $sku ? null : mb_substr($sku, 0, 100, 'UTF-8');
    }
}
