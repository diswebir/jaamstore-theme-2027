<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * SKU health report (JS-P2-T59): missing, duplicate (trim + Latin
 * case-insensitive) and invalid SKUs, with a fix list. The system
 * never rewrites an existing unique SKU automatically; exemptions
 * are explicit admin decisions recorded by the caller.
 */
final class SkuGovernance
{
    /**
     * @param array<int,array<string,mixed>> $rows id,title,sku,status,type
     * @param int[] $exemptIds rows with an explicit admin exemption
     * @return array{total:int,missing:array,duplicates:array,invalid:array,fix_list:array,launch_ready:bool}
     */
    public static function report(array $rows, array $exemptIds = []): array
    {
        $missing = $invalid = $fix = [];
        $groups = [];
        foreach ($rows as $row) {
            $sku = (string) ($row['sku'] ?? '');
            $entry = [
                'id' => (int) $row['id'],
                'title' => (string) ($row['title'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'sku' => $sku,
            ];
            if ('' === trim($sku)) {
                $missing[] = $entry;
                if (!in_array((int) $row['id'], $exemptIds, true)) {
                    $fix[] = $entry + ['issue' => 'missing_sku'];
                }
                continue;
            }
            $key = strtolower(trim($sku));
            $groups[$key][] = $entry;
            if (1 === preg_match('/[\s\x00-\x1F\x7F]/', $sku)) {
                $invalid[] = $entry;
                $fix[] = $entry + ['issue' => 'invalid_sku'];
            }
        }
        $duplicates = [];
        foreach ($groups as $key => $entries) {
            if (count($entries) > 1) {
                $duplicates[$key] = $entries;
                foreach ($entries as $entry) {
                    $fix[] = $entry + ['issue' => 'duplicate_sku'];
                }
            }
        }
        return [
            'total' => count($rows),
            'missing' => $missing,
            'duplicates' => $duplicates,
            'invalid' => $invalid,
            'fix_list' => $fix,
            // Launch gate: zero duplicates; every missing SKU assigned
            // or explicitly exempted (checked at launch, not G2).
            'launch_ready' => [] === $duplicates
                && [] === array_filter($fix, static fn ($f) => 'missing_sku' === $f['issue']),
        ];
    }
}
