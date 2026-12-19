<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Spec canonicalization for comparison (JS-P6-T11; plan 06/02 §2.2).
 * Pure: no WordPress calls. Input spec entry shape:
 * {spec_key, label, value, source: woo|metabox|panel|general,
 *  group, mapped: bool, order: int}
 *
 * - Same spec_key = one row, whatever the display label is.
 * - Duplicate inside one product: source priority decides the
 *   winner (woo > panel > metabox by default; a per-key priority
 *   override from the panel mapping may reverse it).
 * - Value equality for diff detection normalizes whitespace/ZWNJ,
 *   Persian/Arabic/Latin digits, Latin case and synonymous units
 *   (GB = گیگابایت …). Display always keeps the original value.
 * - Empty values never win over a real value and never form a row.
 */
final class SpecCanonicalizer
{
    /** Default source priority (higher wins). */
    public const SOURCE_PRIORITY = [
        'general' => 40, 'woo' => 30, 'panel' => 20, 'metabox' => 10,
    ];

    /** Synonymous units -> canonical token (diff equality only). */
    private const UNITS = [
        'گیگابایت' => 'gb', 'گیگ' => 'gb', 'gb' => 'gb',
        'مگابایت' => 'mb', 'مگ' => 'mb', 'mb' => 'mb',
        'ترابایت' => 'tb', 'tb' => 'tb',
        'اینچ' => 'inch', 'inch' => 'inch', '″' => 'inch', '"' => 'inch',
        'هرتز' => 'hz', 'hz' => 'hz',
        'وات' => 'w', 'w' => 'w',
        'میلی‌متر' => 'mm', 'میلیمتر' => 'mm', 'mm' => 'mm',
        'سانتی‌متر' => 'cm', 'سانتیمتر' => 'cm', 'cm' => 'cm',
        'کیلوگرم' => 'kg', 'kg' => 'kg',
        'گرم' => 'g', 'g' => 'g',
        // ZWNJ folds to space before unit matching, so spaced
        // spellings are the ones that actually match.
        'میلی آمپر ساعت' => 'mah', 'میلی آمپرساعت' => 'mah',
        'میلی‌آمپر ساعت' => 'mah', 'mah' => 'mah',
        'میلی متر' => 'mm', 'سانتی متر' => 'cm',
        'مگاپیکسل' => 'mp', 'mp' => 'mp',
        'دقیقه' => 'min', 'ساعت' => 'h',
    ];

    /**
     * @param list<array<string,mixed>> $entries raw entries of ONE product
     * @param array<string,list<string>> $priorityOverrides spec_key => sources best-first
     * @return array<string,array{spec_key:string,label:string,value:string,source:string,group:string,mapped:bool,order:int}>
     *         winning entry per spec_key, keyed by spec_key
     */
    public function canonicalize(array $entries, array $priorityOverrides = []): array
    {
        $winners = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $key = trim((string) ($entry['spec_key'] ?? ''));
            $value = trim((string) ($entry['value'] ?? ''));
            if ('' === $key || '' === $value) {
                continue; // empty never forms/wins a row (§2.2)
            }
            $candidate = [
                'spec_key' => $key,
                'label' => trim((string) ($entry['label'] ?? '')) ?: $key,
                'value' => $value,
                'source' => (string) ($entry['source'] ?? 'metabox'),
                'group' => trim((string) ($entry['group'] ?? '')),
                'mapped' => !empty($entry['mapped']),
                'order' => (int) ($entry['order'] ?? 0),
            ];
            $current = $winners[$key] ?? null;
            if (null === $current
                || $this->rank($candidate, $priorityOverrides)
                    > $this->rank($current, $priorityOverrides)) {
                $winners[$key] = $candidate;
            }
        }
        return $winners;
    }

    /** @param array<string,mixed> $entry @param array<string,list<string>> $overrides */
    private function rank(array $entry, array $overrides): int
    {
        $list = $overrides[(string) $entry['spec_key']] ?? null;
        if (is_array($list) && [] !== $list) {
            $pos = array_search((string) $entry['source'], $list, true);
            return false === $pos ? 0 : (count($list) - $pos) * 10;
        }
        return self::SOURCE_PRIORITY[(string) $entry['source']] ?? 0;
    }

    /**
     * Canonical form of a value for equality/diff only; never
     * displayed. Digits fold to Latin, ZWNJ/extra spaces collapse,
     * Latin lower-cases, thousand separators drop, synonymous
     * units fold to one token.
     */
    public static function normalizeValue(string $value): string
    {
        $v = strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            'ي' => 'ی', 'ك' => 'ک', 'ة' => 'ه',
            "\u{200C}" => ' ', "\u{00A0}" => ' ',
            '٬' => '', ',' => '',
        ]);
        $v = mb_strtolower(trim($v), 'UTF-8');
        // Longest unit first so «میلی‌آمپر ساعت» beats «ساعت».
        $units = self::UNITS;
        uksort($units, static fn (string $a, string $b): int =>
            mb_strlen($b) <=> mb_strlen($a));
        foreach ($units as $unit => $canon) {
            $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($unit, '/')
                . '(?![\p{L}])/u';
            $v = preg_replace($pattern, $canon, $v) ?? $v;
            // Glued form: 256GB / ۲۵۶گیگابایت (digit directly before unit).
            $glued = '/(\d)' . preg_quote($unit, '/') . '(?![\p{L}])/u';
            $v = preg_replace($glued, '$1 ' . $canon, $v) ?? $v;
        }
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        return trim($v);
    }

    /** Two display values are the same spec value (§2.2). */
    public static function valuesEqual(string $a, string $b): bool
    {
        return self::normalizeValue($a) === self::normalizeValue($b);
    }
}
