<?php
namespace JaamStore\Catalog;

/** Each row describes one possible combination; never multiply options across children. */
final class OfferIndex
{
    public const KEY = '_jaam_offer';

    public static function products($product): iterable
    {
        if (!$product->is_type('variable')) {
            yield $product;
            return;
        }
        $ids = $product->get_children();
        if ($ids) {
            _prime_post_caches($ids, false, true);
        }
        foreach ($ids as $id) {
            $child = wc_get_product($id);
            if ($child && $child->is_type('variation') && $child->get_status() === 'publish') {
                yield $child;
            }
        }
    }

    private static function choices($child, array $data, string $role): array
    {
        $source = $data['sources'][$role] ?? '';
        if ($source && $child->is_type('variation')) {
            // Woo resolves taxonomy slugs to translated term names here.
            $value = $child->get_attribute($source);
            if ($value !== '') {
                return [Normalizer::capacity($value)];
            }
        }
        // A blank variation attribute means WooCommerce accepts any parent option.
        return $data['capacities'][$role] ?: [''];
    }

    public static function build($product, array $data): array
    {
        $rows = $skus = [];
        $min = null;
        $available = false;
        $call = ProductAdapter::callOnly($product);
        foreach (self::products($product) as $child) {
            $stock = (int) ($product->is_in_stock() && $child->is_in_stock());
            $price = $call ? 0 : max(0, (float) $child->get_price());
            if ($stock) {
                $available = true;
                if ($price > 0) {
                    $min = min($min ?? $price, $price);
                }
            }
            if ($child->get_sku()) {
                $skus[] = $child->get_sku();
            }
            $amount = (int) round(Normalizer::toman($price));
            $memory = self::choices($child, $data, 'ram');
            foreach (self::choices($child, $data, 'storage') as $storage) {
                foreach ($memory as $ram) {
                    $rows["$storage|$ram|$stock|$amount"] = true;
                }
            }
        }
        return [
            'rows' => array_keys($rows),
            'skus' => $skus,
            'available' => $available,
            'price' => $min ?? 0,
        ];
    }

    public static function replace(int $id, array $rows): bool
    {
        $old = get_post_meta($id, self::KEY, false);
        if (!array_diff($rows, $old) && !array_diff($old, $rows)) return false;
        foreach (array_diff($rows, $old) as $value) {
            add_post_meta($id, self::KEY, $value);
        }
        foreach (array_diff($old, $rows) as $value) {
            delete_post_meta($id, self::KEY, $value);
        }
        return true;
    }

    /** All conditions operate on a single numeric tuple. No user-provided SQL identifiers. */
    public static function conditions(array $params): string
    {
        global $wpdb;
        $conditions = ["offer.meta_key='_jaam_offer'"];
        $columns = [
            'storage' => "SUBSTRING_INDEX(offer.meta_value,'|',1)",
            'ram' => "SUBSTRING_INDEX(SUBSTRING_INDEX(offer.meta_value,'|',2),'|',-1)",
            'available' => "SUBSTRING_INDEX(SUBSTRING_INDEX(offer.meta_value,'|',3),'|',-1)",
        ];
        foreach ($columns as $key => $column) {
            if (isset($params[$key])) {
                $conditions[] = $wpdb->prepare("$column = %s", $params[$key]);
            }
        }
        if (isset($params['min']) || isset($params['max'])) {
            $conditions[] = $wpdb->prepare(
                "CAST(SUBSTRING_INDEX(offer.meta_value,'|',-1) AS UNSIGNED) BETWEEN %d AND %d",
                max(1, $params['min'] ?? 1),
                $params['max'] ?? PHP_INT_MAX,
            );
        }
        return implode(' AND ', $conditions);
    }
}
