<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: oEmbed/feed/comment guards, price-text stripping, T34 probes.
 * Methods moved verbatim from StoreApiPriceGuard at fix
 * round 2 integration (ADR-027 capped seams); behaviour
 * is locked by Phase3Fix2ATest/Phase3CTest. Private
 * state/constants stay on the using class.
 */
trait PriceGuardFeedTextProbe
{
    /**
     * `oembed_response_data`: non-public product gets no
     * public embed data; inquiry product keeps its embed
     * with every price sign stripped.
     */
    public static function guardOembed(
        mixed $data, mixed $post = null,
        mixed $width = null, mixed $height = null
    ): mixed {
        if (!is_array($data) || !is_object($post)) {
            return $data;
        }
        $type = (string) ($post->post_type ?? '');
        if (!in_array($type,
            ['product', 'product_variation'], true)) {
            return $data;
        }
        $id = (int) ($post->ID ?? 0);
        $state = self::resolveStates([$id])[$id]
            ?? ['public' => false, 'inquiry' => true];
        if (!$state['public']) {
            return [];
        }
        if (!$state['inquiry']) {
            return $data;
        }
        $values = array_merge(
            self::collectPriceValues($id),
            self::collectKeyedValues($data),
            self::collectExtensionValues($data));
        $ctx = ['unknown' => [], 'list_removed' => 0];
        $data = self::nullPriceKeys($data, $ctx);
        $data = self::nullTopUnknownNumeric($data, $ctx);
        return self::stripStrings($data, $values);
    }

    /**
     * RSS query: product feeds take only published,
     * publicly-visible products.
     */
    public static function guardFeedQuery(mixed $query): void
    {
        if (!is_object($query)
            || !method_exists($query, 'get')
            || !method_exists($query, 'set')) {
            return;
        }
        $isFeed = method_exists($query, 'is_feed')
            ? (bool) $query->is_feed()
            : !empty($query->is_feed);
        if (!$isFeed) {
            return;
        }
        $types = $query->get('post_type');
        $types = is_array($types) ? $types
            : ('' === (string) $types ? [] : [(string) $types]);
        if (!in_array('product', $types, true)
            && !in_array('any', $types, true)) {
            return;
        }
        $query->set('post_status', ['publish']);
        $clause = [
            'taxonomy' => 'product_visibility',
            'field' => 'slug',
            'terms' => ['exclude-from-catalog',
                'exclude-from-search'],
            'operator' => 'NOT IN',
        ];
        $tax = $query->get('tax_query');
        if (is_array($tax) && [] !== $tax) {
            $tax = 'OR' === strtoupper(
                (string) ($tax['relation'] ?? ''))
                ? ['relation' => 'AND', $tax, $clause]
                : array_merge($tax, [$clause]);
        } else {
            $tax = [$clause];
        }
        $query->set('tax_query', $tax);
    }

    /**
     * `the_content_feed` / `the_excerpt_rss`: inquiry price
     * signs stripped; non-public product text never feeds.
     */
    public static function guardFeedContent(
        mixed $content, mixed $feedType = null
    ): mixed {
        if (!is_string($content)) {
            return $content;
        }
        $post = $GLOBALS['post'] ?? null;
        $id = is_object($post) ? (int) ($post->ID ?? 0) : 0;
        if ($id <= 0 && function_exists('get_the_ID')) {
            $id = (int) get_the_ID();
        }
        if ($id <= 0) {
            return $content;
        }
        $type = is_object($post)
            ? (string) ($post->post_type ?? '') : '';
        if ('' !== $type && !in_array($type,
            ['product', 'product_variation'], true)) {
            return $content;
        }
        $state = self::resolveStates([$id])[$id]
            ?? ['public' => false, 'inquiry' => true];
        if (!$state['public']) {
            return '';
        }
        if (!$state['inquiry']) {
            return $content;
        }
        return self::stripPriceText(
            $content, self::collectPriceValues($id));
    }

    /**
     * `comment_text_rss` (S4) + `comment_text` /
     * `get_comment_text` (R3): an approved comment quoting
     * the inquiry price must not carry it into the comments
     * feed `description` OR `content:encoded` (RSS2 and
     * Atom templates print comment_text()), nor into REST
     * comments; a comment on a non-public product shows no
     * text. The commented post comes from the comment
     * object when WordPress passes it, else the global
     * comment/post. Applied everywhere, not feed-only: the
     * price is inquiry on the product page too.
     */
    public static function guardCommentFeedContent(
        mixed $content, mixed $comment = null
    ): mixed {
        if (!is_string($content)) {
            return $content;
        }
        $commentObj = is_object($comment) ? $comment
            : ($GLOBALS['comment'] ?? null);
        $postId = is_object($commentObj)
            ? (int) ($commentObj->comment_post_ID ?? 0) : 0;
        $post = $GLOBALS['post'] ?? null;
        if ($postId <= 0 && is_object($post)) {
            $postId = (int) ($post->ID ?? 0);
        }
        if ($postId <= 0) {
            return $content;
        }
        $target = function_exists('get_post')
            ? get_post($postId) : null;
        $type = is_object($target)
            ? (string) ($target->post_type ?? '')
            : (is_object($post)
                && $postId === (int) ($post->ID ?? 0)
                ? (string) ($post->post_type ?? '') : '');
        if ('' !== $type && !in_array($type,
            ['product', 'product_variation'], true)) {
            return $content;
        }
        $state = self::resolveStates([$postId])[$postId]
            ?? ['public' => false, 'inquiry' => true];
        if (!$state['public']) {
            return '';
        }
        if (!$state['inquiry']) {
            return $content;
        }
        return self::stripPriceText(
            $content, self::collectPriceValues($postId));
    }

    /**
     * Stored price values for a product (all `_price` rows
     * of a variable parent included), for textual stripping.
     *
     * @return string[]
     */
    public static function collectPriceValues(int $id): array
    {
        $values = [];
        if (!function_exists('get_post_meta')) {
            return $values;
        }
        foreach (['_price', '_regular_price', '_sale_price',
                  '_min_variation_price',
                  '_max_variation_price',
                  '_min_variation_regular_price',
                  '_max_variation_regular_price',
                  '_min_variation_sale_price',
                  '_max_variation_sale_price'] as $key) {
            $rows = get_post_meta($id, $key, false);
            foreach (is_array($rows) ? $rows : [$rows]
                     as $row) {
                if (is_numeric($row) && (float) $row > 0) {
                    $values[] = (string) $row;
                }
            }
        }
        return array_values(array_unique($values));
    }

    /**
     * Strip every textual shape of the given prices: raw,
     * minor-unit multiples, thousand-separated (Latin and
     * Persian separators, space/dash/dot groups, R6),
     * Persian/Arabic digits, HTML numeric entities per
     * digit (decimal/hex, mixed with literals), decimal
     * shapes, and Woo price-amount markup.
     *
     * @param string[] $priceValues
     */
    public static function stripPriceText(
        string $text, array $priceValues
    ): string {
        $variants = [];
        $ints = [];
        foreach ($priceValues as $value) {
            // Sub-100 values are counters/markers, never a
            // price shape worth mangling text for.
            if (!is_numeric($value) || (float) $value < 100) {
                continue;
            }
            $number = (float) $value;
            foreach ([$number, $number * 10, $number * 100,
                      $number * 1000] as $n) {
                $int = (string) (int) round($n);
                $ints[] = $int;
                $variants[] = $int;
                $grouped = number_format($n, 0, '.', ',');
                $variants[] = $grouped;
                foreach (['٬', ' ', '-', '.', '_', "'",
                          "\u{00A0}"] as $sep) {
                    $variants[] = str_replace(
                        ',', $sep, $grouped);
                }
                $variants[] = number_format(
                    $n, 2, '.', ',');
                $variants[] = $int . '.00';
                $variants[] = $int . '٫۰۰';
            }
        }
        // R6 regex pass: each digit may be a Latin/Persian/
        // Arabic literal or a numeric entity, with an
        // optional group separator between digits, so
        // 987 654 321, 987-654-321 and &#57;87654321 all go.
        $persian = ['۰', '۱', '۲', '۳', '۴',
            '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤',
            '٥', '٦', '٧', '٨', '٩'];
        $separator = '(?:[,\s\-._\'٬٫\x{00A0}\x{200C}]'
            . '|&#0*(?:44|32|45|46);)?';
        foreach (array_unique($ints) as $int) {
            if (strlen($int) < 3) {
                continue;
            }
            $parts = [];
            foreach (str_split($int) as $digit) {
                $d = (int) $digit;
                $parts[] = '(?:' . $digit
                    . '|' . $persian[$d]
                    . '|' . $arabic[$d]
                    . '|&#0*' . (48 + $d) . ';'
                    . '|&#[xX]0*' . dechex(48 + $d) . ';'
                    . '|&#0*' . (1776 + $d) . ';'
                    . '|&#0*' . (1632 + $d) . ';)';
            }
            $pattern = '/' . implode($separator, $parts)
                . '/u';
            $stripped = preg_replace($pattern, '', $text);
            if (is_string($stripped)) {
                $text = $stripped;
            }
        }
        $all = [];
        foreach (array_unique($variants) as $variant) {
            $all[] = $variant;
            $all[] = self::toDigits($variant,
                ['۰', '۱', '۲', '۳', '۴',
                 '۵', '۶', '۷', '۸', '۹']);
            $all[] = self::toDigits($variant,
                ['٠', '١', '٢', '٣', '٤',
                 '٥', '٦', '٧', '٨', '٩']);
        }
        // Longest first so separated forms go before raw.
        usort($all, static fn (string $a, string $b): int
            => strlen($b) <=> strlen($a));
        $text = str_replace($all, '', $text);
        // Leftover Woo price markup (amount already gone).
        $text = (string) preg_replace(
            '#<span[^>]*class="[^"]*'
            . '(?:woocommerce-Price-amount|price)'
            . '[^"]*"[^>]*>(?:(?!</span>).)*</span>#is',
            '', $text);
        return $text;
    }

    /** @param string[] $digits */
    private static function toDigits(
        string $text, array $digits
    ): string {
        return strtr($text, array_combine(
            ['0', '1', '2', '3', '4',
             '5', '6', '7', '8', '9'], $digits));
    }

    /** @param string[] $values */
    private static function stripStrings(
        mixed $node, array $values, int $depth = 0
    ): mixed {
        if (is_string($node)) {
            return self::stripPriceText($node, $values);
        }
        if ($depth > self::MAX_DEPTH) {
            return (is_array($node) || is_object($node))
                ? null : $node;
        }
        if (is_array($node) || is_object($node)) {
            foreach (self::entries($node) as $key => $value) {
                $node = self::set($node, $key,
                    self::stripStrings(
                        $value, $values, $depth + 1));
            }
        }
        return $node;
    }

    /* ---------------- T34 probe ----------------------------- */

    /**
     * Probe: price-like keys (full synonym family, R4) and
     * unknown numeric extension leaves in a sampled
     * response that are not on the §3.11 allowlist.
     * Non-empty = red gate. Iterative with a node budget
     * so deep payloads cannot hide a key past depth 32;
     * budget exhaustion itself is red.
     *
     * @return string[]
     */
    public static function probeUnknownPriceKeys(
        mixed $data
    ): array {
        $found = [];
        $seen = [];
        $stack = [[$data, false]];
        $budget = 20000;
        while ([] !== $stack) {
            if ($budget-- <= 0) {
                $found[] = '__probe_budget_exceeded__';
                break;
            }
            [$node, $inExtensions] = array_pop($stack);
            if (!is_array($node) && !is_object($node)) {
                continue;
            }
            if (is_object($node)) {
                $oid = spl_object_id($node);
                if (isset($seen[$oid])) {
                    continue;
                }
                $seen[$oid] = true;
            }
            foreach (self::entries($node) as $key => $value) {
                $name = (string) $key;
                if (self::isUnknownPriceKey(
                    $name, $value, true)) {
                    $found[] = $name;
                } elseif ($inExtensions
                    && is_numeric($value)
                    && !in_array($name,
                        self::NUMERIC_SAFE_KEYS, true)
                    && !in_array($name,
                        self::SAFE_PRICE_KEYS, true)) {
                    $found[] = $name;
                }
                if (is_array($value) || is_object($value)) {
                    $stack[] = [$value, $inExtensions
                        || 'extensions' === $name];
                }
            }
        }
        $found = array_values(array_unique($found));
        sort($found);
        return $found;
    }

    /**
     * Probe: price-like meta keys (case-insensitive, no
     * leading underscore required, synonym family, S1)
     * outside the closed 11-key list (sole exception
     * `_jaam_price_mode`). Non-empty = red gate.
     *
     * @param string[] $metaKeys
     * @return string[]
     */
    public static function probeUnknownMetaKeys(
        array $metaKeys
    ): array {
        $found = [];
        foreach ($metaKeys as $key) {
            $key = (string) $key;
            if (self::isPriceMetaKey($key)
                && !in_array(strtolower($key),
                    self::META_PRICE_KEYS, true)) {
                $found[] = $key;
            }
        }
        $found = array_values(array_unique($found));
        sort($found);
        return $found;
    }

    private static function t(string $text): string
    {
        return function_exists('__')
            ? __($text, 'jaamstore-core') : $text;
    }
}
