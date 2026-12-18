<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * The one Persian/Latin normalizer (phase 3 step 2 §3.1).
 *
 * The SAME pipeline runs on index tokens (builder A) and on the
 * query (this builder); there is no second implementation. Any rule
 * change bumps VERSION, which builder A's backfill keys on
 * (index_version), so index and query never run different versions.
 *
 * Pipeline order (§3.1): NFC, strip diacritics/tatweel, fold
 * ي/ى→ی ك→ک ة→ه آ→ا, Persian/Arabic digits→Latin, ZWNJ/space/
 * hyphen/underscore are token separators, punctuation dropped,
 * letter↔digit glue split both ways, bilingual alias table on
 * whole tokens, Latin lower-cased, tokens shorter than 2 chars
 * dropped except digits and series letters, query capped at 8
 * tokens (truncated, never an error).
 */
final class Normalizer
{
    /** Bump on ANY rule change; triggers builder A backfill. */
    public const VERSION = 1;

    public const MAX_QUERY_TOKENS = 8;
    public const MAX_QUERY_CHARS = 64;

    /** Character folds applied before tokenizing. */
    private const FOLDS = [
        'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ة' => 'ه',
        'آ' => 'ا', 'ؤ' => 'و', 'إ' => 'ا', 'أ' => 'ا',
        'ۀ' => 'ه', 'ئ' => 'ی',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /**
     * Normalize free text to the canonical token list.
     * Used identically for index text and query text.
     *
     * @return list<string>
     */
    public static function tokens(string $text): array
    {
        $text = self::fold($text);
        // Separators: ZWNJ/ZWJ, whitespace, hyphen, underscore, slash.
        $parts = preg_split('/[\s\x{200C}\x{200D}\-_\/\\\\]+/u', $text) ?: [];
        $raw = [];
        foreach ($parts as $part) {
            // Drop punctuation/symbols, keep letters and digits.
            $part = preg_replace('/[^\p{L}\p{N}]+/u', '', $part) ?? '';
            if ('' === $part) {
                continue;
            }
            // Split letter↔digit glue both ways: iphone17, 17pro, a56.
            $split = preg_split(
                '/(?<=\p{L})(?=\p{N})|(?<=\p{N})(?=\p{L})/u',
                $part
            ) ?: [];
            foreach ($split as $piece) {
                if ('' !== $piece) {
                    $raw[] = $piece;
                }
            }
        }
        $raw = self::collapsePhrases($raw);
        $out = [];
        $count = count($raw);
        for ($i = 0; $i < $count; $i++) {
            $token = $raw[$i];
            $next = $raw[$i + 1] ?? null;
            // Series letter before a number: ای 56 -> a 56 (§3.1.5).
            if (null !== $next && ctype_digit($next)
                && isset(NormalizeAliases::SERIES_LETTERS[$token])) {
                $token = NormalizeAliases::SERIES_LETTERS[$token];
            }
            $token = NormalizeAliases::canonical($token);
            if (!self::keep($token, $next)) {
                continue;
            }
            $out[] = $token;
        }
        return $out;
    }

    /**
     * Query tokens: same pipeline, capped at MAX_QUERY_TOKENS
     * (excess truncated, §3.1 rule 6 — never an error).
     *
     * @return list<string>
     */
    public static function queryTokens(string $query): array
    {
        return array_slice(self::tokens($query), 0, self::MAX_QUERY_TOKENS);
    }

    /**
     * Canonical normalized string (title_norm / phrase matching):
     * canonical tokens joined by one space. Builder A stores this
     * in jaam_catalog_index.title_norm; the query phrase is built
     * the same way, so phrase scoring compares like with like.
     */
    public static function normalize(string $text): string
    {
        return implode(' ', self::tokens($text));
    }

    /**
     * Index token set for one text field: canonical tokens PLUS the
     * pre-alias spelling of each aliased token, so the index holds
     * both scripts (§3.1 rule 5) while the query only needs the
     * canonical form. Builder A stores these with the field's
     * token_type; alias-spelling rows use token_type 'alias'.
     *
     * @return array{canonical: list<string>, alias: list<string>}
     */
    public static function indexTokens(string $text): array
    {
        $canonical = self::tokens($text);
        $alias = [];
        foreach (NormalizeAliases::GROUPS as $canon => $variants) {
            if (in_array($canon, $canonical, true)) {
                foreach ($variants as $variant) {
                    $alias[] = str_replace('آ', 'ا', $variant);
                }
                $alias[] = $canon;
            }
        }
        return [
            'canonical' => $canonical,
            'alias' => array_values(array_unique($alias)),
        ];
    }

    /**
     * SKU normalization (index sku_norm, §3.2 step 1): lower-case,
     * digits Latin, separators removed, glue KEPT (exact-code
     * search must not lose the stuck form, §3.1 rule 4).
     */
    public static function skuNorm(string $sku): string
    {
        $sku = self::fold($sku);
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $sku) ?? '';
    }

    /** Latin digits → Persian digits for display (§3.1 rule 2). */
    public static function fa(string|int $value): string
    {
        return strtr((string) $value, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }

    /**
     * Short card name (§3.1, JS-P3-T18): the manager's manual short
     * name always wins; otherwise template prefixes are trimmed.
     * Never returns empty (fallback: title cut at a word boundary).
     */
    public static function shortName(string $title, ?string $manual): string
    {
        $manual = trim((string) $manual);
        if ('' !== $manual) {
            return $manual;
        }
        $name = trim($title);
        $prefixes = [
            'گوشی موبایل', 'گوشی', 'دو سیم کارت', 'دو سیم‌کارت',
            'تک سیم کارت', 'موبایل',
        ];
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($prefixes as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    $rest = trim(mb_substr($name, mb_strlen($prefix)));
                    $rest = preg_replace('/^[\s\-–—|،:]+/u', '', $rest) ?? $rest;
                    if ('' !== $rest) {
                        $name = $rest;
                        $changed = true;
                    }
                }
            }
            // «ظرفیت …» tail segment.
            if (preg_match('/^(.*?)\s*[-–—|،]?\s*ظرفیت\s+\S+(?:\s+\S+)?$/u', $name, $m)
                && '' !== trim($m[1])) {
                $name = trim($m[1]);
                $changed = true;
            }
        }
        if ('' === $name) {
            $name = trim($title);
        }
        if (mb_strlen($name) > 60) {
            $cut = mb_substr($name, 0, 60);
            $space = mb_strrpos($cut, ' ');
            $name = trim(false !== $space && $space > 20
                ? mb_substr($cut, 0, $space) : $cut);
        }
        return '' !== $name ? $name : trim($title);
    }

    /**
     * Details summary (§3.1, JS-P3-T18): at most 6 short features,
     * preferring the named key features when present, otherwise the
     * shortest manager-recorded ones. Input is label => value.
     *
     * @param array<string, string> $features
     * @return list<array{label: string, value: string}>
     */
    public static function detailsSummary(array $features): array
    {
        $preferred = ['حافظه', 'رم', 'نمایشگر', 'دوربین', 'باتری', 'تراشه'];
        $picked = [];
        $rest = [];
        foreach ($features as $label => $value) {
            $label = trim((string) $label);
            $value = trim((string) $value);
            if ('' === $label || '' === $value) {
                continue;
            }
            $isPreferred = false;
            foreach ($preferred as $needle) {
                if (str_contains($label, $needle)) {
                    $isPreferred = true;
                    break;
                }
            }
            if ($isPreferred) {
                $picked[] = ['label' => $label, 'value' => $value];
            } else {
                $rest[] = ['label' => $label, 'value' => $value];
            }
        }
        usort(
            $rest,
            static fn (array $a, array $b): int =>
                mb_strlen($a['value']) <=> mb_strlen($b['value'])
        );
        return array_slice(array_merge($picked, $rest), 0, 6);
    }

    /** NFC + diacritic/tatweel strip + folds + Latin lower-case. */
    private static function fold(string $text): string
    {
        if (class_exists(\Normalizer::class)) {
            $nfc = \Normalizer::normalize($text, \Normalizer::FORM_C);
            if (is_string($nfc)) {
                $text = $nfc;
            }
        }
        // Arabic diacritics (harakat), superscript marks, tatweel.
        $text = preg_replace(
            '/[\x{064B}-\x{0652}\x{0670}\x{0640}\x{0654}\x{0655}]/u',
            '',
            $text
        ) ?? $text;
        $text = strtr($text, self::FOLDS);
        return mb_strtolower($text);
    }

    /**
     * Collapse multi-token alias phrases (§3.1 rule 5).
     *
     * @param list<string> $raw
     * @return list<string>
     */
    private static function collapsePhrases(array $raw): array
    {
        $out = [];
        $count = count($raw);
        for ($i = 0; $i < $count; $i++) {
            if ($i + 1 < $count) {
                $pair = $raw[$i] . ' ' . $raw[$i + 1];
                if (isset(NormalizeAliases::PHRASES[$pair])) {
                    $out[] = NormalizeAliases::PHRASES[$pair];
                    $i++;
                    continue;
                }
            }
            $out[] = $raw[$i];
        }
        return $out;
    }

    /**
     * Token length rule (§3.1 rule 6): shorter than 2 chars is
     * dropped, except digits and series letters (a single Latin
     * letter directly before a number, e.g. the a in a56).
     */
    private static function keep(string $token, ?string $next): bool
    {
        if (mb_strlen($token) >= 2) {
            return true;
        }
        if (ctype_digit($token)) {
            return true;
        }
        return null !== $next && ctype_digit($next)
            && 1 === preg_match('/^[a-z]$/', $token);
    }
}
