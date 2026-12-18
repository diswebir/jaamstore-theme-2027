<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Product-type slug resolution shared by the pricing
 * sync seams (GW21 split of RestDispatchGuard, entry
 * program before phase 3; ADR-027 growth-capped in
 * scripts/growth-cap-baseline.json). Method bodies are
 * the verbatim pre-split normalizeType/productType;
 * only the names shortened at the seam boundary.
 */
final class ProductTypeSlug
{
    /**
     * Product type value as Woo resolves it: sanitize_title
     * parity (the meta-box form save), which also covers
     * the REST batch classname casing. Live WP always has
     * sanitize_title; the fallback mirrors
     * sanitize_title_with_dashes for the unit environment
     * (lowercase, entities/tags stripped, dot to hyphen,
     * punctuation removed, whitespace to hyphen, hyphens
     * collapsed/trimmed), so VARIABLE / " variable" /
     * "variable." judge as the conversion Woo performs
     * while "var iable" / "variable_" do not.
     */
    public static function normalize(mixed $type): string
    {
        if (!is_scalar($type) || is_bool($type)) {
            return '';
        }
        $value = (string) $type;
        if (function_exists('sanitize_title')) {
            return (string) sanitize_title($value);
        }
        $value = strip_tags($value);
        if (preg_match('/[^\x00-\x7F]/', $value)
            && function_exists('iconv')) {
            $folded = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE',
                $value);
            if (is_string($folded)) {
                $value = $folded;
            }
        }
        $value = (string) preg_replace('/&.+?;/', '', $value);
        $value = str_replace('.', '-', strtolower($value));
        $value = (string) preg_replace('/[^%a-z0-9 _-]/', '', $value);
        $value = (string) preg_replace('/\s+/', '-', $value);
        $value = (string) preg_replace('|-+|', '-', $value);
        return trim($value, '-');
    }

    /**
     * Persisted product type slug, or null when it cannot
     * be resolved. The product_type term is read first:
     * it is written during the save itself, while a cached
     * product object can still carry the pre-save type.
     */
    public static function persisted(int $id): ?string
    {
        if (function_exists('get_the_terms')) {
            $terms = get_the_terms($id, 'product_type');
            if (is_array($terms) && [] !== $terms) {
                $term = reset($terms);
                if (is_object($term) && isset($term->slug)) {
                    return self::normalize($term->slug);
                }
            }
        }
        if (function_exists('wc_get_product')) {
            try {
                $product = wc_get_product($id);
            } catch (\Throwable) {
                $product = null;
            }
            if (is_object($product)
                && method_exists($product, 'get_type')) {
                return self::normalize($product->get_type());
            }
        }
        return null;
    }
}
