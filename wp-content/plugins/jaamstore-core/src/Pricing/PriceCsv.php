<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Price CSV (JS-P2-T52; canon tab 5): UTF-8 BOM, columns exactly
 * sku,regular_price,sale_price,stock_status, SKU is the row key.
 * Formula neutralization with the canon full-apostrophe escape so the
 * SKU round-trip is exact and unique (see escapeCell/unescapeCell).
 * Import validates first and returns per-row errors; applying goes
 * through the same preview + one-time token as the grid.
 */
final class PriceCsv
{
    public const COLUMNS = ['sku', 'regular_price', 'sale_price', 'stock_status'];
    public const MAX_BYTES = 2097152; // 2MB
    public const MAX_ROWS = 5000;

    /**
     * Export escape (canon): prepend exactly one apostrophe at the
     * absolute start if the cell starts with an apostrophe (any
     * continuation), or if after an optional [ \t\r]* prefix it starts
     * with =, +, - or @. LF/VT/FF are not prefix chars.
     */
    public static function escapeCell(string $cell): string
    {
        if (str_starts_with($cell, "'")
            || 1 === preg_match('/^[ \t\r]*[=+\-@]/', $cell)) {
            return "'" . $cell;
        }
        return $cell;
    }

    /**
     * Import unescape (canon order): first, two leading apostrophes ->
     * drop exactly one; else apostrophe + optional [ \t\r]* + formula
     * char -> drop that one apostrophe, prefix preserved verbatim.
     */
    public static function unescapeCell(string $cell): string
    {
        if (str_starts_with($cell, "''")) {
            return substr($cell, 1);
        }
        if (1 === preg_match("/^'[ \t\r]*[=+\\-@]/", $cell)) {
            return substr($cell, 1);
        }
        return $cell;
    }

    /**
     * @param iterable<int,array<string,mixed>> $rows editor rows
     */
    public static function export(iterable $rows): string
    {
        return self::exportChunk($rows, true);
    }

    /**
     * One streamed export chunk (fix round 4, seo-perf §1): the
     * CSV handler echoes page-sized chunks from
     * WooPriceRepository::rowsChunked() so a full-catalog export
     * never holds every row (or the whole CSV) in memory. Only
     * the first chunk carries BOM + header; concatenating all
     * chunks is byte-identical to export() over the same rows.
     *
     * @param iterable<int,array<string,mixed>> $rows editor rows
     */
    public static function exportChunk(iterable $rows, bool $withHeader): string
    {
        $out = $withHeader
            ? "\xEF\xBB\xBF" . implode(',', self::COLUMNS) . "\r\n" : '';
        foreach ($rows as $row) {
            $cells = [
                self::escapeCell((string) ($row['sku'] ?? '')),
                null === ($row['regular_price'] ?? null) ? '' : (string) (int) $row['regular_price'],
                null === ($row['sale_price'] ?? null) ? '' : (string) (int) $row['sale_price'],
                self::escapeCell((string) ($row['stock_status'] ?? '')),
            ];
            $out .= implode(',', array_map([self::class, 'quote'], $cells)) . "\r\n";
        }
        return $out;
    }

    private static function quote(string $cell): string
    {
        if (1 === preg_match('/[",\r\n]/', $cell)) {
            return '"' . str_replace('"', '""', $cell) . '"';
        }
        return $cell;
    }

    /**
     * Parse + validate an import file against known SKUs.
     *
     * @param array<string,int> $skuToId exact SKU => row id
     * @return array{changes:array<int,array<string,mixed>>,errors:array<int,array{line:int,sku:string,error:string}>,file_hash:string}
     */
    public static function parseImport(string $csv, array $skuToId, array $catalogDuplicates = []): array
    {
        $errors = [];
        $changes = [];
        $fileHash = hash('sha256', $csv);
        if (strlen($csv) > self::MAX_BYTES) {
            return ['changes' => [], 'errors' => [['line' => 0, 'sku' => '', 'error' => 'file_too_large']], 'file_hash' => $fileHash];
        }
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        // Stream parse: quoted multiline cells survive (security S9).
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);
        $header = fgetcsv($stream, 0, ',', '"', '');
        if (false === $header
            || self::COLUMNS !== array_map(static fn ($c): string => trim((string) $c), $header)) {
            fclose($stream);
            return ['changes' => [], 'errors' => [['line' => 1, 'sku' => '', 'error' => 'bad_header']], 'file_hash' => $fileHash];
        }
        $lines = [];
        while (false !== ($cells = fgetcsv($stream, 0, ',', '"', ''))) {
            $lines[] = $cells;
        }
        fclose($stream);
        if (count($lines) > self::MAX_ROWS) {
            return ['changes' => [], 'errors' => [['line' => 0, 'sku' => '', 'error' => 'too_many_rows']], 'file_hash' => $fileHash];
        }
        $seen = [];
        $duplicateKeys = array_map(
            static fn (string $sku): string => strtolower(trim($sku)), $catalogDuplicates
        );
        foreach ($lines as $i => $cells) {
            $lineNo = $i + 2;
            if ([null] === $cells || [] === $cells
                || (1 === count($cells) && '' === trim((string) $cells[0]))) {
                continue;
            }
            if (4 !== count($cells)) {
                $errors[] = ['line' => $lineNo, 'sku' => '', 'error' => 'bad_column_count'];
                continue;
            }
            [$skuRaw, $regular, $sale, $stock] = $cells;
            $sku = self::unescapeCell((string) $skuRaw);
            if ('' === trim($sku)) {
                $errors[] = ['line' => $lineNo, 'sku' => $sku, 'error' => 'missing_sku'];
                continue;
            }
            $normalizedSku = strtolower(trim($sku));
            if (isset($seen[$normalizedSku])) {
                $errors[] = ['line' => $lineNo, 'sku' => $sku, 'error' => 'duplicate_sku'];
                continue;
            }
            $seen[$normalizedSku] = true;
            if (in_array($normalizedSku, $duplicateKeys, true)) {
                $errors[] = ['line' => $lineNo, 'sku' => $sku, 'error' => 'duplicate_sku_in_catalog'];
                continue;
            }
            if (!isset($skuToId[$sku])) {
                $errors[] = ['line' => $lineNo, 'sku' => $sku, 'error' => 'unknown_sku'];
                continue;
            }
            $regular = trim((string) $regular);
            $sale = trim((string) $sale);
            $stock = self::unescapeCell(trim((string) $stock));
            if ('' !== $regular && !preg_match('/^\d+$/', $regular)) {
                $errors[] = ['line' => $lineNo, 'sku' => $sku, 'error' => 'invalid_regular_price'];
                continue;
            }
            if ('' !== $sale && !preg_match('/^\d+$/', $sale)) {
                $errors[] = ['line' => $lineNo, 'sku' => $sku, 'error' => 'invalid_sale_price'];
                continue;
            }
            foreach (['regular' => $regular, 'sale' => $sale] as $price) {
                if ('' !== $price && strlen(ltrim($price, '0')) > 15) {
                    $errors[] = ['line' => $lineNo, 'sku' => $sku, 'error' => 'price_too_large'];
                    continue 2;
                }
            }
            if ('' !== $sale && '' !== $regular && (int) $sale >= (int) $regular) {
                $errors[] = ['line' => $lineNo, 'sku' => $sku, 'error' => 'sale_not_below_regular'];
                continue;
            }
            if ('' !== $stock && !in_array($stock, ['instock', 'outofstock', 'onbackorder'], true)) {
                $errors[] = ['line' => $lineNo, 'sku' => $sku, 'error' => 'invalid_stock_status'];
                continue;
            }
            $change = [];
            if ('' !== $regular) {
                $change['regular_price'] = (int) $regular;
            }
            // Empty sale_price cell = remove discount (explicit in preview).
            $change['sale_price'] = '' === $sale ? null : (int) $sale;
            if ('' !== $stock) {
                $change['stock_status'] = $stock;
            }
            $changes[(int) $skuToId[$sku]] = $change;
        }
        return ['changes' => $changes, 'errors' => $errors, 'file_hash' => $fileHash];
    }

    /** Downloadable per-row error report (UTF-8 BOM). */
    public static function errorReport(array $errors): string
    {
        $out = "\xEF\xBB\xBFline,sku,error\r\n";
        foreach ($errors as $e) {
            $out .= (int) $e['line'] . ','
                . self::quote(self::escapeCell((string) $e['sku'])) . ','
                . self::quote((string) $e['error']) . "\r\n";
        }
        return $out;
    }
}
