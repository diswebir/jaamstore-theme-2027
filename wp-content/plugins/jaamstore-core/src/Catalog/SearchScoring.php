<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Ranking oracle (phase 3 step 2 §3.2). One score table, consumed
 * by the in-memory reader directly and interpolated into the SQL
 * reader's CASE expression, so the two readers cannot drift.
 *
 * Multi-token meaning: AND first; only when AND is empty, one OR
 * pass with a rank penalty (plan fixes the penalty's existence,
 * not its size — OR_PENALTY_PER_MISSING is this implementation's
 * documented choice). The DTO carries no approximate flag (§3.2
 * explicit product decision).
 */
final class SearchScoring
{
    public const SKU_EXACT = 1000;
    public const SKU_PREFIX = 400;
    public const PHRASE = 300;

    /** Per-token score by token_type. */
    public const TYPE_SCORES = [
        'title'     => 100,
        'brand'     => 80,
        'alias'     => 60,
        'attribute' => 30,
        'category'  => 20,
        // A stuck SKU token matched per-token scores as SKU prefix;
        // full-query SKU equality is the SKU_EXACT bonus instead.
        'sku'       => self::SKU_PREFIX,
    ];

    /** Title-token prefix match: half the type score, min 3 chars. */
    public const PREFIX_MIN_CHARS = 3;

    /** OR-fallback penalty per unmatched query token. */
    public const OR_PENALTY_PER_MISSING = 100;

    /**
     * Score one product against canonical query tokens.
     *
     * @param list<string> $queryTokens canonical tokens
     * @param array<string, list<string>> $productTokens token_type => tokens
     * @param string $skuNorm index sku_norm ('' when none)
     * @param string $titleNorm index title_norm (canonical, space-joined)
     * @return array{score: int, matched: int} matched = query tokens hit
     */
    public static function score(
        array $queryTokens,
        array $productTokens,
        string $skuNorm,
        string $titleNorm
    ): array {
        $score = 0;
        $matched = 0;
        foreach ($queryTokens as $token) {
            $best = self::tokenScore($token, $productTokens, $skuNorm);
            if ($best > 0) {
                $matched++;
                $score += $best;
            }
        }
        if (0 === $matched
            && !self::skuHit(implode('', $queryTokens), $skuNorm)) {
            return ['score' => 0, 'matched' => 0];
        }
        $compactQuery = implode('', $queryTokens);
        if (self::skuHit($compactQuery, $skuNorm)) {
            // Whole-query SKU match counts as matching every
            // token (fix round 1): «REF-28050» is one SKU, not
            // two words — per-token sku_norm prefix matching
            // flooded the exact-SKU search to the whole catalog
            // via the shared REF prefix + OR fallback.
            $matched = count($queryTokens);
            $score += $skuNorm === $compactQuery
                ? self::SKU_EXACT : self::SKU_PREFIX;
        }
        $phrase = implode(' ', $queryTokens);
        if ('' !== $phrase && str_contains($titleNorm, $phrase)) {
            $score += self::PHRASE;
        }
        return ['score' => $score, 'matched' => $matched];
    }

    /**
     * Whole-query SKU hit: compact query (tokens joined) is a
     * prefix of sku_norm, at least 4 chars and carrying a digit
     * (SKU-like; a plain word prefix never floods via SKU).
     * Mirrored in QuerySqlIndex's candidate subquery.
     */
    public static function skuHit(string $compactQuery, string $skuNorm): bool
    {
        return '' !== $skuNorm
            && mb_strlen($compactQuery) >= 4
            && 1 === preg_match('/\p{N}/u', $compactQuery)
            && str_starts_with($skuNorm, $compactQuery);
    }

    /**
     * Best score for one query token across the product's tokens.
     *
     * @param array<string, list<string>> $productTokens
     */
    public static function tokenScore(
        string $token,
        array $productTokens,
        string $skuNorm
    ): int {
        $best = 0;
        foreach (self::TYPE_SCORES as $type => $points) {
            $tokens = $productTokens[$type] ?? [];
            if (in_array($token, $tokens, true)) {
                $best = max($best, $points);
                continue;
            }
            if ('title' === $type
                && mb_strlen($token) >= self::PREFIX_MIN_CHARS) {
                foreach ($tokens as $candidate) {
                    if (str_starts_with($candidate, $token)) {
                        $best = max($best, intdiv($points, 2));
                        break;
                    }
                }
            }
        }
        // No per-token sku_norm prefix match (fix round 1): a
        // shared SKU prefix token («ref», «sm») matched every
        // product carrying it at SKU_PREFIX score. SKU matching
        // is whole-query compact form only (skuHit()); the
        // indexed sku tokens still match exactly above.
        return $best;
    }

    /**
     * Deterministic tie-breaker ending every ordering (§3.2):
     * score DESC, can_order DESC, has_image DESC,
     * date_created_gmt DESC, product_id ASC.
     *
     * @param array<string, mixed> $a index row (+score)
     * @param array<string, mixed> $b index row (+score)
     */
    public static function tieBreak(array $a, array $b): int
    {
        return [(int) ($b['score'] ?? 0), (int) $b['can_order'],
                (int) $b['has_image'], (string) $b['date_created_gmt'],
                (int) $a['product_id']]
            <=> [(int) ($a['score'] ?? 0), (int) $a['can_order'],
                 (int) $a['has_image'], (string) $a['date_created_gmt'],
                 (int) $b['product_id']];
    }
}
