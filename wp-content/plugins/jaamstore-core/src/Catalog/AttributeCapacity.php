<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Canonical storage/RAM numeric contract (phase-3 step-1 §3.5,
 * JS-P3-T04): both are stored as integer megabytes,
 * 1 GB = 1024 MB, 1 TB = 1048576 MB (256 GB = 262144).
 * Persian/Arabic/Latin digits and گیگ/GB/G, ترا/TB/T, مگ/MB
 * units are accepted; a bare number in a capacity attribute
 * means GB. Invalid/unknown input is null, NEVER 0.
 */
final class AttributeCapacity
{
    public const MB_PER_GB = 1024;
    public const MB_PER_TB = 1048576;

    /** Parse one capacity value to integer MB, or null. */
    public static function parse(string $raw): ?int
    {
        $text = self::latinDigits(trim($raw));
        if ('' === $text) {
            return null;
        }
        $pattern = '/^(\d+(?:[.,]\d+)?)\s*(ترابایت|ترا|tb|t|گیگابایت|گیگ|gb|g|مگابایت|مگ|mb|m)?$/iu';
        if (1 !== preg_match($pattern, $text, $m)) {
            return null;
        }
        $number = (float) str_replace(',', '.', $m[1]);
        if ($number <= 0) {
            return null;
        }
        $unit = mb_strtolower($m[2] ?? '', 'UTF-8');
        $factor = match (true) {
            in_array($unit, ['ترابایت', 'ترا', 'tb', 't'], true) => self::MB_PER_TB,
            in_array($unit, ['مگابایت', 'مگ', 'mb', 'm'], true) => 1,
            default => self::MB_PER_GB, // گیگ/GB/G and bare number
        };
        $mb = (int) round($number * $factor);
        return $mb > 0 ? $mb : null;
    }

    /**
     * Combined "RAM/storage" pattern: 8/256, ۱۲/۵۱۲ (§3.5).
     * RAM is the smaller side; equal sides record storage only.
     *
     * @return array{ram:?int,storage:?int}
     */
    public static function parsePair(string $raw): array
    {
        $text = self::latinDigits(trim($raw));
        if (1 !== preg_match('/^(\d+(?:[.,]\d+)?)\s*\/\s*(\d+(?:[.,]\d+)?)\s*(?:گیگابایت|گیگ|gb|g)?$/iu', $text, $m)) {
            return ['ram' => null, 'storage' => null];
        }
        $a = self::parse($m[1]);
        $b = self::parse($m[2]);
        if (null === $a || null === $b) {
            return ['ram' => null, 'storage' => null];
        }
        if ($a === $b) {
            return ['ram' => null, 'storage' => $a];
        }
        return ['ram' => min($a, $b), 'storage' => max($a, $b)];
    }

    /** Display label built from the canonical number (§3.5). */
    public static function label(int $mb): string
    {
        if ($mb <= 0) {
            return '';
        }
        if (0 === $mb % self::MB_PER_TB) {
            return self::faDigits((string) intdiv($mb, self::MB_PER_TB)) . ' ترابایت';
        }
        if (0 === $mb % self::MB_PER_GB) {
            return self::faDigits((string) intdiv($mb, self::MB_PER_GB)) . ' گیگابایت';
        }
        return self::faDigits((string) $mb) . ' مگابایت';
    }

    public static function latinDigits(string $text): string
    {
        return strtr($text, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٬' => '', '،' => ',',
        ]);
    }

    public static function faDigits(string $text): string
    {
        return strtr($text, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳',
            '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
    }
}
