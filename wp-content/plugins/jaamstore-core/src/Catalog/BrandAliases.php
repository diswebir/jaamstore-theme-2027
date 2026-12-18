<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Title alias -> canonical brand table (phase-3 step-1 §3.4).
 * One data table, extendable through the `jaam_brand_aliases`
 * filter: alias (lowercase, ZWNJ folded to space) =>
 * [brand_key, Persian label]. Matching is whole-token only,
 * never substring (pineapple is not Apple).
 */
final class BrandAliases
{
    /** @return array<string,array{0:string,1:string}> */
    public static function table(): array
    {
        $table = [
            'iphone' => ['apple', 'اپل'], 'آیفون' => ['apple', 'اپل'],
            'ایفون' => ['apple', 'اپل'], 'macbook' => ['apple', 'اپل'],
            'مک بوک' => ['apple', 'اپل'], 'ipad' => ['apple', 'اپل'],
            'آیپد' => ['apple', 'اپل'], 'airpods' => ['apple', 'اپل'],
            'ایرپاد' => ['apple', 'اپل'], 'apple' => ['apple', 'اپل'],
            'اپل' => ['apple', 'اپل'],
            'galaxy' => ['samsung', 'سامسونگ'], 'گلکسی' => ['samsung', 'سامسونگ'],
            'samsung' => ['samsung', 'سامسونگ'], 'سامسونگ' => ['samsung', 'سامسونگ'],
            'xiaomi' => ['xiaomi', 'شیائومی'], 'شیائومی' => ['xiaomi', 'شیائومی'],
            'redmi' => ['xiaomi', 'شیائومی'], 'ردمی' => ['xiaomi', 'شیائومی'],
            'poco' => ['xiaomi', 'شیائومی'], 'پوکو' => ['xiaomi', 'شیائومی'],
            'honor' => ['honor', 'آنر'], 'آنر' => ['honor', 'آنر'],
            'huawei' => ['huawei', 'هواوی'], 'هواوی' => ['huawei', 'هواوی'],
            'motorola' => ['motorola', 'موتورولا'], 'موتورولا' => ['motorola', 'موتورولا'],
            'nokia' => ['nokia', 'نوکیا'], 'نوکیا' => ['nokia', 'نوکیا'],
            'realme' => ['realme', 'ریلمی'], 'ریلمی' => ['realme', 'ریلمی'],
            'nothing' => ['nothing', 'ناتینگ'], 'ناتینگ' => ['nothing', 'ناتینگ'],
            'asus' => ['asus', 'ایسوس'], 'ایسوس' => ['asus', 'ایسوس'],
            'lenovo' => ['lenovo', 'لنوو'], 'لنوو' => ['lenovo', 'لنوو'],
            'sony' => ['sony', 'سونی'], 'سونی' => ['sony', 'سونی'],
            'lg' => ['lg', 'ال‌جی'],
            'anker' => ['anker', 'انکر'], 'انکر' => ['anker', 'انکر'],
            'jbl' => ['jbl', 'جی‌بی‌ال'],
            'hp' => ['hp', 'اچ‌پی'], 'dell' => ['dell', 'دل'],
            'msi' => ['msi', 'ام‌اس‌آی'], 'acer' => ['acer', 'ایسر'],
        ];
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('jaam_brand_aliases', $table);
            if (is_array($filtered)) {
                $clean = [];
                foreach ($filtered as $alias => $row) {
                    if (is_string($alias) && is_array($row)
                        && isset($row[0], $row[1]) && is_string($row[0]) && is_string($row[1])
                        && 1 === preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $row[0])) {
                        $clean[self::fold($alias)] = [$row[0], $row[1]];
                    }
                }
                if ([] !== $clean) {
                    $table = $clean;
                }
            }
        }
        return $table;
    }

    /** Fold an alias/title fragment for matching: lowercase, ZWNJ/dash to space. */
    public static function fold(string $text): string
    {
        $text = str_replace(["\u{200C}", '-', '_'], ' ', $text);
        $text = strtr($text, ['ي' => 'ی', 'ك' => 'ک', 'ة' => 'ه']);
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text, 'UTF-8')));
    }

    /**
     * Whole-token split of a title for alias matching. Letter/digit
     * glue splits too (iphone17 -> iphone, 17) so model titles match.
     *
     * @return list<string>
     */
    public static function tokens(string $title): array
    {
        $folded = self::fold(AttributeCapacity::latinDigits($title));
        $folded = (string) preg_replace('/([a-z])(\d)/u', '$1 $2', $folded);
        $folded = (string) preg_replace('/(\d)([a-z])/u', '$1 $2', $folded);
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $folded) ?: [];
        return array_values(array_filter($parts, static fn (string $p): bool => '' !== $p));
    }
}
