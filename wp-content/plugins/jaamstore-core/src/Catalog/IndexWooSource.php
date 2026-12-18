<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/TypedIndexSource.php';

/**
 * WooCommerce implementation of IndexSource. Read-only against
 * Woo data (the index never rewrites price/stock/title, §2).
 * Every WP/Woo call is guarded: without WooCommerce the phase
 * disables itself silently and the theme never 500s.
 */
final class IndexWooSource implements TypedIndexSource
{
    public function product(int $productId): ?array
    {
        return $this->productRow($productId, false);
    }

    /** Typed product boundary (fix round 2, A5). */
    public function productSource(int $productId): ?ProductSource
    {
        $row = $this->productRow($productId, false);
        return null === $row ? null : ProductSource::fromArray($row);
    }

    /**
     * Batch light-card load, typed (fix round 2, A5).
     *
     * @param list<int> $productIds
     * @return array<int, ProductSource>
     */
    public function productsBatchTyped(array $productIds): array
    {
        $out = [];
        foreach ($this->productsBatch($productIds) as $id => $row) {
            $out[$id] = ProductSource::fromArray($row);
        }
        return $out;
    }

    /**
     * Batch light-card load (fix round 1, builder B contract):
     * prime post/meta/term/thumbnail caches for the whole page
     * in bulk, then build light rows — gallery and variations
     * are NOT read for a card/summary. One page never becomes
     * per-card queries against unprimed caches.
     *
     * @param list<int> $productIds
     * @return array<int, array<string, mixed>> id => product row
     */
    public function productsBatch(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $productIds),
            static fn (int $id): bool => $id > 0)));
        if ([] === $ids) {
            return [];
        }
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($ids, true, true);
        }
        if (function_exists('update_postmeta_cache')) {
            update_postmeta_cache($ids);
        }
        if (function_exists('update_object_term_cache')) {
            update_object_term_cache($ids, 'product');
        }
        // Thumbnail posts primed in bulk too (image ids come
        // from the just-primed postmeta cache).
        if (function_exists('get_post_meta')
            && function_exists('_prime_post_caches')) {
            $imageIds = [];
            foreach ($ids as $id) {
                $imageId = (int) get_post_meta($id, '_thumbnail_id', true);
                if ($imageId > 0) {
                    $imageIds[] = $imageId;
                }
            }
            if ([] !== $imageIds) {
                _prime_post_caches(array_values(array_unique($imageIds)),
                    true, true);
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $row = $this->productRow($id, true);
            if (null !== $row) {
                $out[$id] = $row;
            }
        }
        return $out;
    }

    /** @return array<string, mixed>|null */
    private function productRow(int $productId, bool $light): ?array
    {
        if (!function_exists('wc_get_product') || !function_exists('get_post_status')) {
            return null;
        }
        $product = wc_get_product($productId);
        if (!is_object($product) || !method_exists($product, 'get_id')) {
            return null;
        }
        if (method_exists($product, 'get_parent_id') && $product->get_parent_id() > 0) {
            $product = wc_get_product((int) $product->get_parent_id());
            if (!is_object($product)) {
                return null;
            }
            $productId = (int) $product->get_id();
        }
        $type = method_exists($product, 'get_type') ? (string) $product->get_type() : 'simple';
        $imageId = method_exists($product, 'get_image_id') ? (int) $product->get_image_id() : 0;
        return [
            'id' => $productId,
            'slug' => function_exists('get_post_field')
                ? (string) get_post_field('post_name', $productId) : '',
            'url' => function_exists('get_permalink') ? (string) get_permalink($productId) : '',
            'title' => method_exists($product, 'get_name') ? (string) $product->get_name() : '',
            'short_name' => $this->meta($productId, '_jaam_short_name'),
            'type' => in_array($type, ['simple', 'variable', 'grouped', 'external'], true)
                ? $type : 'simple',
            'status' => (string) get_post_status($productId),
            'visibility' => method_exists($product, 'get_catalog_visibility')
                ? (string) $product->get_catalog_visibility() : 'visible',
            'sku' => method_exists($product, 'get_sku') ? (string) $product->get_sku() : '',
            'price' => $this->money($product, 'get_price'),
            'regular_price' => $this->money($product, 'get_regular_price'),
            'stock_status' => method_exists($product, 'get_stock_status')
                ? (string) $product->get_stock_status() : 'instock',
            'inquiry' => $this->isInquiry($product, $productId, $type),
            'purchasable' => method_exists($product, 'is_purchasable')
                ? (bool) $product->is_purchasable() : false,
            'image' => $this->image($imageId),
            'gallery' => $light ? [] : $this->gallery($product),
            'rating_avg' => method_exists($product, 'get_average_rating')
                ? (float) $product->get_average_rating() : null,
            'rating_count' => method_exists($product, 'get_rating_count')
                ? (int) $product->get_rating_count() : 0,
            'total_sales' => method_exists($product, 'get_total_sales')
                ? (int) $product->get_total_sales() : 0,
            'date_created_gmt' => $this->date($product, 'get_date_created'),
            'date_modified_gmt' => $this->date($product, 'get_date_modified'),
            'categories' => $this->categories($productId),
            'attributes' => $this->attributes($product),
            'brand_terms' => $this->terms($productId, 'product_brand'),
            'manual_brand' => $this->manualBrand($productId),
            'colors_meta' => $this->rawMeta($productId, '_jaam_colors'),
            'specs_meta' => $this->rawMeta($productId, '_jaam_custom_specs'),
            'warranty' => $this->meta($productId, '_jaam_warranty'),
            'included_items' => $this->includedItems($productId),
            'variations' => !$light && 'variable' === $type
                ? $this->variations($product) : [],
        ];
    }

    public function publishedIdsAfter(int $cursor, int $limit): array
    {
        global $wpdb;
        if (!is_object($wpdb ?? null) || !method_exists($wpdb, 'get_col')) {
            return [];
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product'"
            . " AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d",
            $cursor, max(1, $limit)));
        return array_map('intval', is_array($ids) ? $ids : []);
    }

    public function publishedCount(): int
    {
        global $wpdb;
        if (!is_object($wpdb ?? null) || !method_exists($wpdb, 'get_var')) {
            return 0;
        }
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts}"
            . " WHERE post_type = 'product' AND post_status = 'publish'");
    }

    /** Fix8: grouped parent price aggregates children, so a
     * bad (inquiry/hidden/non-public/missing) child makes the
     * parent inquiry in the index (no price_min/max oracle). */
    private function isInquiry(object $product, int $id, string $type): bool
    {
        if ('inquiry' === $this->meta($id, '_jaam_price_mode')) {
            return true;
        }
        if ('grouped' !== $type || !method_exists($product, 'get_children')) {
            return false;
        }
        foreach ((array) $product->get_children() as $childId) {
            $childId = (int) $childId;
            if ('inquiry' === $this->meta($childId, '_jaam_price_mode')) {
                return true;
            }
            $child = wc_get_product($childId);
            if (!is_object($child)
                || (method_exists($child, 'get_status')
                    && 'publish' !== (string) $child->get_status())
                || (method_exists($child, 'get_catalog_visibility')
                    && 'hidden' === (string) $child->get_catalog_visibility())) {
                return true;
            }
        }
        return false;
    }

    /** Fix8: grouped parents listing $productId in the
     * serialized `_children` meta (child change re-index).
     * @return list<int> */
    public function groupedParentIds(int $productId): array
    {
        global $wpdb;
        if (!is_object($wpdb ?? null) || empty($wpdb->postmeta)
            || !method_exists($wpdb, 'get_col')
            || !method_exists($wpdb, 'prepare')) {
            return [];
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}"
            . " WHERE meta_key = '_children' AND (meta_value LIKE %s"
            . " OR meta_value LIKE %s)",
            '%i:' . $productId . ';%',
            '%:"' . $productId . '";%'));
        return array_values(array_map('intval', (array) $ids));
    }

    public function parentId(int $productId): int
    {
        if (function_exists('get_post_type') && 'product_variation' === get_post_type($productId)
            && function_exists('wp_get_post_parent_id')) {
            $parent = (int) wp_get_post_parent_id($productId);
            return $parent > 0 ? $parent : $productId;
        }
        return $productId;
    }

    /**
     * Product ids carrying a term. $limit > 0 caps the result
     * at exactly $limit (callers probe limit+1 to detect
     * overflow); $limit <= 0 returns every id. Never silently
     * truncates below the requested limit (audit wp-woo 5).
     *
     * @return list<int>
     */
    public function productIdsForTerm(string $taxonomy, int $termId, int $limit = 500): array
    {
        if (!function_exists('get_objects_in_term')) {
            return [];
        }
        $ids = get_objects_in_term($termId, $taxonomy);
        if (!is_array($ids)) {
            return [];
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        return $limit > 0 ? array_slice($ids, 0, $limit) : $ids;
    }

    /** @return list<array<string,mixed>> */
    private function attributes(object $product): array
    {
        if (!method_exists($product, 'get_attributes')) {
            return [];
        }
        $out = [];
        foreach ((array) $product->get_attributes() as $attribute) {
            if (!is_object($attribute)) {
                continue;
            }
            $isTaxonomy = method_exists($attribute, 'is_taxonomy') && $attribute->is_taxonomy();
            $slug = $isTaxonomy && method_exists($attribute, 'get_taxonomy')
                ? (string) $attribute->get_taxonomy()
                : (method_exists($attribute, 'get_name') ? (string) $attribute->get_name() : '');
            $terms = [];
            if ($isTaxonomy && method_exists($attribute, 'get_terms')) {
                foreach ((array) $attribute->get_terms() as $term) {
                    if (is_object($term)) {
                        $terms[] = $this->termRow($term);
                    }
                }
            } elseif (method_exists($attribute, 'get_options')) {
                foreach ((array) $attribute->get_options() as $option) {
                    $name = trim((string) $option);
                    if ('' !== $name) {
                        $terms[] = ['slug' => str_replace(' ', '-',
                            BrandAliases::fold($name)), 'name' => $name,
                            'term_id' => 0, 'term_order' => 0];
                    }
                }
            }
            $out[] = ['slug' => $slug,
                'name' => method_exists($attribute, 'get_name')
                    ? $this->attributeLabel($slug, (string) $attribute->get_name()) : $slug,
                'taxonomy' => $isTaxonomy, 'terms' => $terms];
        }
        return $out;
    }

    private function attributeLabel(string $slug, string $fallback): string
    {
        if (str_starts_with($slug, 'pa_') && function_exists('wc_attribute_label')) {
            $label = (string) wc_attribute_label($slug);
            return '' !== $label ? $label : $fallback;
        }
        return $fallback;
    }

    /** @return list<array<string,mixed>> */
    private function variations(object $product): array
    {
        $out = [];
        $children = method_exists($product, 'get_children') ? (array) $product->get_children() : [];
        foreach ($children as $childId) {
            $variation = function_exists('wc_get_product') ? wc_get_product((int) $childId) : null;
            if (!is_object($variation)) {
                continue;
            }
            $attrs = [];
            $raw = method_exists($variation, 'get_variation_attributes')
                ? (array) $variation->get_variation_attributes() : [];
            foreach ($raw as $key => $value) {
                $taxonomy = str_starts_with((string) $key, 'attribute_')
                    ? substr((string) $key, 10) : (string) $key;
                $label = $this->attributeLabel($taxonomy, $taxonomy);
                $name = (string) $value;
                if (function_exists('get_term_by')) {
                    $term = get_term_by('slug', $name, $taxonomy);
                    if (is_object($term) && isset($term->name)) {
                        $name = (string) $term->name;
                    }
                }
                $attrs[] = ['key' => $taxonomy, 'label' => $label, 'value' => $name];
            }
            $imageId = method_exists($variation, 'get_image_id')
                ? (int) $variation->get_image_id() : 0;
            $out[] = [
                'id' => (int) $childId,
                'price' => $this->money($variation, 'get_price'),
                'regular_price' => $this->money($variation, 'get_regular_price'),
                'stock_status' => method_exists($variation, 'get_stock_status')
                    ? (string) $variation->get_stock_status() : 'instock',
                'purchasable' => method_exists($variation, 'is_purchasable')
                    ? (bool) $variation->is_purchasable() : true,
                'attributes' => $attrs,
                'image' => $imageId > 0 ? $this->image($imageId) : null,
            ];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> categories with ancestors */
    private function categories(int $productId): array
    {
        $out = [];
        foreach ($this->terms($productId, 'product_cat') as $term) {
            $ancestors = [];
            if (function_exists('get_ancestors') && function_exists('get_term')) {
                foreach ((array) get_ancestors($term['term_id'], 'product_cat', 'taxonomy') as $ancestorId) {
                    $ancestor = get_term((int) $ancestorId, 'product_cat');
                    if (is_object($ancestor)) {
                        $ancestors[] = ['id' => (int) $ancestor->term_id,
                            'slug' => (string) $ancestor->slug, 'name' => (string) $ancestor->name];
                    }
                }
            }
            $out[] = ['id' => $term['term_id'], 'slug' => $term['slug'],
                'name' => $term['name'], 'ancestors' => $ancestors];
        }
        return $out;
    }

    /** @return list<array{term_id:int,slug:string,name:string,term_order:int}> */
    private function terms(int $productId, string $taxonomy): array
    {
        if (!function_exists('wp_get_post_terms')) {
            return [];
        }
        $terms = wp_get_post_terms($productId, $taxonomy);
        if (!is_array($terms)) {
            return [];
        }
        $out = [];
        foreach ($terms as $term) {
            if (is_object($term)) {
                $out[] = $this->termRow($term);
            }
        }
        return $out;
    }

    /** @return array{term_id:int,slug:string,name:string,term_order:int} */
    private function termRow(object $term): array
    {
        return ['term_id' => (int) ($term->term_id ?? 0),
            'slug' => (string) ($term->slug ?? ''),
            'name' => (string) ($term->name ?? ''),
            'term_order' => (int) ($term->term_order ?? 0)];
    }

    /**
     * Manual brand: _jaam_brand_term_id (00/04 §7) validated as a
     * product_brand term; the phase-2 _jaam_brand_key meta is the
     * fallback manual key. Invalid => valid=false (falls through).
     *
     * @return array{term_id:int,slug:string,name:string,valid:bool}|null
     */
    private function manualBrand(int $productId): ?array
    {
        $termId = (int) $this->meta($productId, '_jaam_brand_term_id');
        if ($termId > 0) {
            if (function_exists('get_term')) {
                $term = get_term($termId, 'product_brand');
                if (is_object($term) && isset($term->slug)) {
                    return ['term_id' => $termId, 'slug' => (string) $term->slug,
                        'name' => (string) ($term->name ?? ''), 'valid' => true];
                }
            }
            return ['term_id' => $termId, 'slug' => '', 'name' => '', 'valid' => false];
        }
        $key = trim($this->meta($productId, '_jaam_brand_key'));
        if ('' !== $key) {
            return ['term_id' => 0, 'slug' => $key, 'name' => '',
                'valid' => 1 === preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $key)];
        }
        return null;
    }

    /** @return array{src:string,srcset:string,alt:string,is_fallback:bool}|null */
    private function image(int $imageId): ?array
    {
        if ($imageId <= 0 || !function_exists('wp_get_attachment_image_src')) {
            return null;
        }
        $src = wp_get_attachment_image_src($imageId, 'woocommerce_thumbnail');
        if (!is_array($src) || empty($src[0])) {
            return null;
        }
        return ['src' => (string) $src[0],
            'srcset' => function_exists('wp_get_attachment_image_srcset')
                ? (string) wp_get_attachment_image_srcset($imageId, 'woocommerce_thumbnail') : '',
            'alt' => function_exists('get_post_meta')
                ? (string) get_post_meta($imageId, '_wp_attachment_image_alt', true) : '',
            'is_fallback' => false];
    }

    /** @return list<array<string,mixed>> */
    private function gallery(object $product): array
    {
        $out = [];
        $ids = method_exists($product, 'get_gallery_image_ids')
            ? (array) $product->get_gallery_image_ids() : [];
        foreach ($ids as $id) {
            $image = $this->image((int) $id);
            if (null !== $image) {
                $out[] = $image;
            }
        }
        return $out;
    }

    /** @return list<string> */
    private function includedItems(int $productId): array
    {
        $raw = trim($this->meta($productId, '_jaam_in_box'));
        if ('' === $raw) {
            return [];
        }
        $parts = preg_split('/[\n،,]+/u', $raw) ?: [];
        return array_values(array_filter(array_map('trim', $parts)));
    }

    private function money(object $product, string $method): ?int
    {
        if (!method_exists($product, $method)) {
            return null;
        }
        $value = $product->$method();
        if ('' === $value || null === $value || !is_numeric($value)) {
            return null;
        }
        $int = (int) round((float) $value);
        return $int > 0 ? $int : null;
    }

    private function date(object $product, string $method): string
    {
        if (!method_exists($product, $method)) {
            return '';
        }
        $date = $product->$method();
        if (is_object($date) && method_exists($date, 'date')) {
            // WC_DateTime carries the site offset; format in UTC.
            $timestamp = method_exists($date, 'getTimestamp') ? (int) $date->getTimestamp() : 0;
            return $timestamp > 0 ? gmdate('Y-m-d H:i:s', $timestamp) : '';
        }
        return '';
    }

    private function meta(int $productId, string $key): string
    {
        $value = $this->rawMeta($productId, $key);
        return is_scalar($value) ? (string) $value : '';
    }

    private function rawMeta(int $productId, string $key): mixed
    {
        return function_exists('get_post_meta') ? get_post_meta($productId, $key, true) : null;
    }
}
