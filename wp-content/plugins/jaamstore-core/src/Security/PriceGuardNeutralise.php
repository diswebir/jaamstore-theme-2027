<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: Product neutralisation, meta/extensions scrub, value collection.
 * Methods moved verbatim from StoreApiPriceGuard at fix
 * round 2 integration (ADR-027 capped seams); behaviour
 * is locked by Phase3Fix2ATest/Phase3CTest. Private
 * state/constants stay on the using class.
 */
trait PriceGuardNeutralise
{
    /** Inquiry product node: closed field list -> null/''. */
    private static function neutraliseProduct(
        mixed $node, array &$ctx
    ): mixed {
        $prices = self::get($node, 'prices');
        if (is_array($prices) || is_object($prices)) {
            foreach (['price', 'regular_price', 'sale_price']
                     as $key) {
                if (self::has($prices, $key)) {
                    $prices = self::set($prices, $key, null);
                }
            }
            $range = self::get($prices, 'price_range');
            $hadRange = is_array($range) || is_object($range);
            if ($hadRange) {
                foreach (['min_amount', 'max_amount',
                          'min_price', 'max_price'] as $key) {
                    if (self::has($range, $key)) {
                        $range = self::set($range, $key, null);
                    }
                }
                $range = self::nullPriceKeys($range, $ctx);
                $prices = self::set(
                    $prices, 'price_range', $range);
            }
            $prices = self::nullPriceKeys($prices, $ctx);
            if ($hadRange && (is_array($prices)
                    || is_object($prices))) {
                // Keep the standard prices shape with nulled
                // amounts; every other price_range is null.
                $prices = self::set(
                    $prices, 'price_range', $range);
            }
            $node = self::set($node, 'prices', $prices);
        }
        if (self::has($node, 'price_html')) {
            $node = self::set($node, 'price_html', '');
        }
        // R5: bare {id, price|amount|regular_price|...}
        // shapes lose the scalar too.
        foreach (['price', 'amount', 'regular_price',
                  'sale_price'] as $key) {
            if (self::has($node, $key)
                && is_scalar(self::get($node, $key))) {
                $node = self::set($node, $key, null);
            }
        }
        foreach (['on_sale', 'is_purchasable'] as $flag) {
            if (self::has($node, $flag)) {
                $node = self::set($node, $flag, false);
            }
        }
        if (self::has($node, 'price_range')) {
            $node = self::set($node, 'price_range', null);
        }
        // Values before nulling (stored + keyed synonyms,
        // extensions included) so textual copies in
        // description/name/innocent strings strip too (S2).
        $id = self::nodeId($node);
        $values = array_merge(
            $id > 0 ? self::collectPriceValues($id) : [],
            self::collectKeyedValues($node),
            self::collectExtensionValues($node));
        if (self::has($node, 'extensions')) {
            $extensions = self::nullPriceKeys(
                self::get($node, 'extensions'), $ctx);
            $node = self::set($node, 'extensions',
                self::nullUnknownNumeric($extensions, $ctx));
        }
        // Meta surfaces on a product node, if an extension
        // added them to the Store shape (R4).
        $metaValues = [];
        if (is_array(self::get($node, 'meta_data'))) {
            $node = self::set($node, 'meta_data',
                self::scrubMetaData(
                    self::get($node, 'meta_data'),
                    $metaValues, $ctx));
            $values = array_merge($values, $metaValues);
        }
        if (is_array(self::get($node, 'meta'))
            || is_object(self::get($node, 'meta'))) {
            $node = self::set($node, 'meta',
                self::scrubMetaAssoc(
                    self::get($node, 'meta'),
                    $metaValues, $ctx));
            $values = array_merge($values, $metaValues);
        }
        // Synonym subtrees outside extensions
        // (supplier.wholesale) and unknown price-like keys
        // on the node itself.
        foreach (self::entries($node) as $key => $value) {
            $name = (string) $key;
            if ((is_array($value) || is_object($value))
                && !in_array($name,
                    self::STRUCTURAL_KEYS, true)
                && 'meta' !== $name) {
                $node = self::set($node, $key,
                    self::nullPriceKeys($value, $ctx));
                continue;
            }
            if (self::isUnknownPriceKey($name, $value, true)) {
                $ctx['unknown'][] = $name;
                $node = self::set($node, $key, null);
            }
        }
        $node = self::nullTopUnknownNumeric($node, $ctx);
        if ([] !== $values) {
            $node = self::stripNodeStrings($node, $values);
        }
        return $node;
    }

    /**
     * Numeric scalars under price-like keys anywhere in a
     * node, collected before nulling for text stripping.
     *
     * @return string[]
     */
    private static function collectKeyedValues(
        mixed $node
    ): array {
        // Iterative with a node budget: deep payloads are
        // collected too, cycles cannot hang the guard.
        $values = [];
        $seen = [];
        $stack = [$node];
        $budget = 20000;
        while ([] !== $stack && $budget-- > 0) {
            $current = array_pop($stack);
            if (!is_array($current) && !is_object($current)) {
                continue;
            }
            if (is_object($current)) {
                $oid = spl_object_id($current);
                if (isset($seen[$oid])) {
                    continue;
                }
                $seen[$oid] = true;
            }
            foreach (self::entries($current) as $key => $value) {
                if (self::isPriceKey(
                        (string) $key, $value, true)
                    && is_numeric($value)
                    && (float) $value > 0) {
                    $values[] = (string) $value;
                }
                if (is_array($value) || is_object($value)) {
                    $stack[] = $value;
                }
            }
        }
        return array_values(array_unique($values));
    }

    /**
     * Strip price shapes from every string except identity
     * fields (slug/permalink/sku/guid).
     *
     * @param string[] $values
     */
    private static function stripNodeStrings(
        mixed $node, array $values, int $depth = 0
    ): mixed {
        if ($depth > self::MAX_DEPTH) {
            return (is_array($node) || is_object($node))
                ? null : $node;
        }
        if (!is_array($node) && !is_object($node)) {
            return $node;
        }
        $numeric = [];
        foreach ($values as $value) {
            if (is_numeric($value) && (float) $value >= 100) {
                foreach ([1, 10, 100, 1000] as $mult) {
                    $numeric[] = (string) (int) round(
                        (float) $value * $mult);
                }
            }
        }
        foreach (self::entries($node) as $key => $value) {
            if (in_array((string) $key,
                ['slug', 'permalink', 'sku', 'guid',
                 'id', 'parent', 'total_sales'], true)) {
                continue;
            }
            if ((is_int($value) || is_float($value))
                && in_array((string) (int) $value,
                    $numeric, true)
                && (float) $value === (float) (int) $value) {
                // Innocent key, price itself as a number.
                $node = self::set($node, $key, null);
            } elseif (is_string($value)) {
                $node = self::set($node, $key,
                    self::stripPriceText($value, $values));
            } elseif (is_array($value) || is_object($value)) {
                $node = self::set($node, $key,
                    self::stripNodeStrings(
                        $value, $values, $depth + 1));
            }
        }
        return $node;
    }

    /**
     * Recursively null every price-pattern value (extensions
     * of a neutralised node, totals, past-depth payloads);
     * named safe keys keep their value.
     */
    private static function nullPriceKeys(
        mixed $node, array &$ctx, int $depth = 0
    ): mixed {
        if ($depth > self::MAX_DEPTH) {
            return (is_array($node) || is_object($node))
                ? null : $node;
        }
        if (!is_array($node) && !is_object($node)) {
            return $node;
        }
        foreach (self::entries($node) as $key => $value) {
            $name = (string) $key;
            // R5: any price_range in an extensions/totals
            // subtree is null whole, no structural keeper.
            if (self::isPriceKey($name, $value, true)
                && !in_array($name,
                    self::SAFE_PRICE_KEYS, true)) {
                if (self::isUnknownPriceKey(
                    $name, $value, true)) {
                    $ctx['unknown'][] = $name;
                }
                $node = self::set($node, $key, null);
                continue;
            }
            if (is_array($value) || is_object($value)) {
                $node = self::set($node, $key,
                    self::nullPriceKeys(
                        $value, $ctx, $depth + 1));
            }
        }
        return $node;
    }

    /**
     * R4: unknown numeric leaves inside extensions (an
     * invented key carrying a supplier value) are null;
     * named counters and non-numeric strings stay.
     */
    private static function nullUnknownNumeric(
        mixed $node, array &$ctx, int $depth = 0
    ): mixed {
        if ($depth > self::MAX_DEPTH) {
            return (is_array($node) || is_object($node))
                ? null : $node;
        }
        if (!is_array($node) && !is_object($node)) {
            return $node;
        }
        foreach (self::entries($node) as $key => $value) {
            $name = (string) $key;
            if (is_array($value) || is_object($value)) {
                $node = self::set($node, $key,
                    self::nullUnknownNumeric(
                        $value, $ctx, $depth + 1));
                continue;
            }
            if (is_numeric($value)
                && !in_array($name,
                    self::NUMERIC_SAFE_KEYS, true)
                && !in_array($name,
                    self::SAFE_PRICE_KEYS, true)) {
                $ctx['unknown'][] = $name;
                $node = self::set($node, $key, null);
            }
        }
        return $node;
    }

    /**
     * Unknown numeric scalar at a neutralised node's top
     * level (invented key, supplier value): null. Named
     * counters/ids/dimensions stay.
     *
     * @param array{unknown:string[],list_removed:int} $ctx
     */
    private static function nullTopUnknownNumeric(
        mixed $node, array &$ctx
    ): mixed {
        foreach (self::entries($node) as $key => $value) {
            $name = (string) $key;
            if (is_numeric($value)
                && !in_array($name,
                    self::NUMERIC_SAFE_KEYS, true)
                && !in_array($name,
                    self::SAFE_PRICE_KEYS, true)
                // Standard price fields are handled by the
                // caller per surface (public ability price
                // stays; inquiry price already scrubbed).
                && !in_array($name,
                    ['price', 'regular_price', 'sale_price'],
                    true)) {
                $ctx['unknown'][] = $name;
                $node = self::set($node, $key, null);
            }
        }
        return $node;
    }

    /**
     * Numeric leaves under `extensions`, collected before
     * nulling so a textual copy of a different supplier
     * value in description/name strips too (R4).
     *
     * @return string[]
     */
    private static function collectExtensionValues(
        mixed $node
    ): array {
        $extensions = self::get($node, 'extensions');
        if (!is_array($extensions) && !is_object($extensions)) {
            return [];
        }
        return self::numericLeaves($extensions);
    }

    /**
     * R4 meta_data rows: price-family keys, unknown numeric
     * values and monetary strings are removed; the explicit
     * allowlist and plain text rows stay. Removed numeric
     * values are collected for textual stripping.
     *
     * @param array<int,mixed> $rows
     * @param string[] $values
     * @param array{unknown:string[],list_removed:int} $ctx
     * @return array<int,mixed>
     */
    private static function scrubMetaData(
        array $rows, array &$values, array &$ctx
    ): array {
        $kept = [];
        foreach ($rows as $row) {
            $key = self::metaRowKey($row);
            if (null === $key) {
                $kept[] = $row;
                continue;
            }
            $rowValue = is_array($row)
                ? ($row['value'] ?? null)
                : (is_object($row)
                    ? ($row->value ?? null) : null);
            if (!self::metaRowIsLeak($key, $rowValue)) {
                $kept[] = $row;
                continue;
            }
            if (!in_array(strtolower($key),
                self::META_PRICE_KEYS, true)) {
                $ctx['unknown'][] = $key;
            }
            foreach (self::numericLeaves($rowValue) as $leaf) {
                $values[] = $leaf;
            }
        }
        return $kept;
    }

    /**
     * Assoc meta object (wp/v2 `meta`, extension `meta`):
     * same rule as meta_data rows.
     *
     * @param string[] $values
     * @param array{unknown:string[],list_removed:int} $ctx
     */
    private static function scrubMetaAssoc(
        mixed $meta, array &$values, array &$ctx
    ): mixed {
        if (!is_array($meta) && !is_object($meta)) {
            return $meta;
        }
        foreach (self::entries($meta) as $key => $value) {
            if (!self::metaRowIsLeak((string) $key, $value)) {
                continue;
            }
            $ctx['unknown'][] = (string) $key;
            foreach (self::numericLeaves($value) as $leaf) {
                $values[] = $leaf;
            }
            if (is_array($meta)) {
                unset($meta[$key]);
            } elseif (is_object($meta)) {
                unset($meta->$key);
            }
        }
        return $meta;
    }

    private static function metaRowIsLeak(
        string $key, mixed $value
    ): bool {
        if (in_array(strtolower($key),
            self::META_PRICE_KEYS, true)
            || self::isPriceMetaKey($key, $value, true)) {
            return true;
        }
        if (in_array(strtolower($key),
            self::META_SAFE_KEYS, true)) {
            return false;
        }
        // Unknown key: any numeric/monetary payload is a
        // supplier value until allowlisted (R4).
        return [] !== self::numericLeaves($value)
            || self::looksMonetary($value);
    }

    /** @return string[] Positive numeric leaves as strings. */
    private static function numericLeaves(
        mixed $value, int $depth = 0
    ): array {
        if ($depth > self::MAX_DEPTH) {
            return ['1']; // fail closed marker
        }
        if (is_numeric($value)) {
            return (float) $value > 0
                ? [(string) $value] : [];
        }
        if (is_array($value) || is_object($value)) {
            $out = [];
            foreach (self::entries($value) as $leaf) {
                $out = array_merge($out,
                    self::numericLeaves($leaf, $depth + 1));
            }
            return $out;
        }
        return [];
    }

    /** Formatted money string: 800,000,000 تومان / ۸۰۰٬۰۰۰ */
    private static function looksMonetary(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $text = trim(html_entity_decode(
            strip_tags($value), ENT_QUOTES, 'UTF-8'));
        if (preg_match('/[\d۰-۹٠-٩]/u', $text)
            && preg_match(
                '/تومان|ریال|میلیون|میلیارد/u', $text)) {
            return true;
        }
        if (!preg_match(
            '/^[\d۰-۹٠-٩][\d۰-۹٠-٩,٬.\s\-]*'
            . '(تومان|ریال|IRT|IRR)?$/u', $text)) {
            return false;
        }
        $digits = preg_replace(
            '/[^\d۰-۹٠-٩]/u', '', $text) ?? '';
        return mb_strlen($digits) >= 4;
    }

    /* ---------------- node signature helpers ---------------- */
}
