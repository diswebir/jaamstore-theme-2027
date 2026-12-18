<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Safe decoder for metabox meta (phase-3 step-1 §3.10, 00/04 §3):
 * malformed meta NEVER throws and never 500s. Accepted inputs:
 * PHP array, valid JSON, or a serialized string decoded with
 * allowed_classes=false (a serialized object is never
 * instantiated — anti object-injection). Guards: raw string over
 * 256KB or nesting deeper than 10 is not parsed at all; invalid
 * UTF-8 / NUL bytes / scalars where a list is expected fall back
 * to the safe default while healthy sibling fields survive.
 * Corruption is reported through the logger with product id and
 * meta key only — the raw value is never dumped.
 */
final class DtoMetaDecoder
{
    public const MAX_RAW_BYTES = 262144; // 256KB (00/04 §3)
    public const MAX_DEPTH = 10;

    /** @var null|callable(int,string):void */
    private $logger;
    /** @var array<string,true> one log per product+key per request */
    private array $logged = [];

    /** @param null|callable(int,string):void $logger */
    public function __construct(?callable $logger = null)
    {
        $this->logger = $logger;
    }

    /**
     * Decode any stored meta value into an array (list or map).
     * Anything unusable becomes [].
     *
     * @return array<mixed>
     */
    public function decodeArray(mixed $raw, int $productId = 0, string $key = ''): array
    {
        try {
            $value = $this->decodeValue($raw, $productId, $key);
            return is_array($value) ? $value : $this->fallback($productId, $key, []);
        } catch (\Throwable) {
            return $this->fallback($productId, $key, []);
        }
    }

    /** Decode a scalar string meta; non-scalars become the default. */
    public function decodeString(mixed $raw, string $default = '', int $productId = 0, string $key = ''): string
    {
        try {
            $value = $this->decodeValue($raw, $productId, $key);
            if (is_string($value) && $this->isCleanText($value)) {
                return trim($value);
            }
            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
            return '' === $default ? '' : $this->fallback($productId, $key, $default);
        } catch (\Throwable) {
            return $default;
        }
    }

    /**
     * _jaam_colors rows -> list<{name,hex}>; invalid rows drop,
     * healthy rows survive (MetaRegistry row shape, phase 2).
     *
     * @return list<array{name:string,hex:string}>
     */
    public function decodeColors(mixed $raw, int $productId = 0, int $maxItems = 12): array
    {
        $out = [];
        foreach ($this->decodeArray($raw, $productId, '_jaam_colors') as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = $this->cleanText($row['name'] ?? null, 32);
            $hex = strtolower(trim(is_string($row['hex'] ?? null) ? $row['hex'] : ''));
            if ('' === $name || 1 !== preg_match('/^#[0-9a-f]{6}$/', $hex)) {
                continue;
            }
            $out[] = ['name' => $name, 'hex' => $hex];
            if (count($out) >= max(0, $maxItems)) {
                break;
            }
        }
        return $out;
    }

    /**
     * _jaam_custom_specs rows -> list<{group,key,value}>.
     *
     * @return list<array{group:string,key:string,value:string}>
     */
    public function decodeSpecs(mixed $raw, int $productId = 0, int $maxItems = 60): array
    {
        $out = [];
        foreach ($this->decodeArray($raw, $productId, '_jaam_custom_specs') as $row) {
            if (!is_array($row)) {
                continue;
            }
            $k = $this->cleanText($row['key'] ?? null, 64);
            $v = $this->cleanText($row['value'] ?? null, 240);
            if ('' === $k || '' === $v) {
                continue;
            }
            $group = $this->cleanText($row['group'] ?? null, 48);
            $out[] = ['group' => '' === $group ? 'سایر مشخصات' : $group, 'key' => $k, 'value' => $v];
            if (count($out) >= max(0, $maxItems)) {
                break;
            }
        }
        return $out;
    }

    private function decodeValue(mixed $raw, int $productId, string $key): mixed
    {
        if (null === $raw || is_int($raw) || is_float($raw) || is_bool($raw)) {
            return $raw;
        }
        if (is_array($raw)) {
            return $this->depth($raw) > self::MAX_DEPTH
                ? $this->fallback($productId, $key, []) : $raw;
        }
        if (!is_string($raw)) {
            return $this->fallback($productId, $key, null); // objects etc.
        }
        if (strlen($raw) > self::MAX_RAW_BYTES || !$this->isCleanText($raw, true)) {
            return $this->fallback($productId, $key, null);
        }
        $trimmed = trim($raw);
        if ('' === $trimmed) {
            return null;
        }
        if ('{' === $trimmed[0] || '[' === $trimmed[0]) {
            $json = json_decode($trimmed, true, self::MAX_DEPTH + 2);
            if (JSON_ERROR_NONE === json_last_error() && is_array($json)) {
                return $this->depth($json) > self::MAX_DEPTH
                    ? $this->fallback($productId, $key, []) : $json;
            }
            return $this->fallback($productId, $key, null);
        }
        if (1 === preg_match('/^(a|O|C|s|i|d|b|N)[:;]/', $trimmed)) {
            // allowed_classes=false: __PHP_Incomplete_Class at
            // worst, never a real object instantiation.
            $value = @unserialize($trimmed, ['allowed_classes' => false]);
            if (false === $value && 'b:0;' !== $trimmed) {
                return $this->fallback($productId, $key, null);
            }
            if (is_array($value) && $this->depth($value) > self::MAX_DEPTH) {
                return $this->fallback($productId, $key, []);
            }
            return $this->stripObjects($value);
        }
        return $raw; // plain string meta
    }

    /** Replace any object remnants (incomplete class) with null. */
    private function stripObjects(mixed $value): mixed
    {
        if (is_object($value)) {
            return null;
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $this->stripObjects($v);
            }
        }
        return $value;
    }

    /** @param array<mixed> $value */
    private function depth(array $value, int $level = 1): int
    {
        $max = $level;
        foreach ($value as $v) {
            if (is_array($v)) {
                $max = max($max, $this->depth($v, $level + 1));
                if ($max > self::MAX_DEPTH) {
                    return $max;
                }
            }
        }
        return $max;
    }

    private function isCleanText(string $value, bool $allowNewlines = false): bool
    {
        if (str_contains($value, "\0")) {
            return false;
        }
        // Invalid UTF-8 makes preg //u return false.
        return 1 === preg_match('//u', $value);
    }

    private function cleanText(mixed $value, int $maxChars): string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (!is_string($value) || !$this->isCleanText($value)) {
            return '';
        }
        $text = trim(strip_tags($value));
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $maxChars, 'UTF-8');
        }
        return substr($text, 0, $maxChars);
    }

    private function fallback(int $productId, string $key, mixed $default): mixed
    {
        $id = $productId . '|' . $key;
        if (null !== $this->logger && !isset($this->logged[$id])) {
            $this->logged[$id] = true;
            try {
                ($this->logger)($productId, $key);
            } catch (\Throwable) {
                // Logging must never break rendering either.
            }
        }
        return $default;
    }
}
