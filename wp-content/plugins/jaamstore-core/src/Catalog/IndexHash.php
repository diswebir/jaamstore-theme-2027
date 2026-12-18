<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Dedupe hash (phase-3 step-1 §3.6): sha256 over canonical JSON
 * of the sorted source fields. Keys are sorted recursively so
 * read order never changes the hash; equal hash = zero writes.
 */
final class IndexHash
{
    /** @param array<string,mixed> $sourceFields */
    public static function of(array $sourceFields): string
    {
        $json = json_encode(self::canonical($sourceFields),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return hash('sha256', false === $json ? '' : $json);
    }

    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $isList = array_is_list($value);
        foreach ($value as $k => $v) {
            $value[$k] = self::canonical($v);
        }
        if (!$isList) {
            ksort($value);
        }
        return $value;
    }
}
