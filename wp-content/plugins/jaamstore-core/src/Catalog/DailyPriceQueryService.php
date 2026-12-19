<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

use JaamStoreCore\Pricing\PriceFreshness;

/**
 * Daily-price table data (JS-P5-T27, plan 05/04 §3).
 *
 * Single price source: every row price is the current WooCommerce
 * price of that product/variation at render time. There is no
 * separate daily-price table or option copy to drift (§7 risk).
 * Inquiry products carry null prices in the row itself, so neither
 * the server table nor the client JSON island can leak a stored
 * price. Variable rows show a valid default variation's price with
 * an explicit label, or a range — never an invented single price.
 */
final class DailyPriceQueryService
{
    public const MAX_VISIBLE_ROWS = 100;
    /** Hard row cap for the whole island (phase5 fix1 #9):
     * query, HTML and JSON never grow past this, however large
     * the catalog gets. Client show-more pages within the cap. */
    public const MAX_ROWS = 500;
    public const CACHE_TTL = DailyPriceCache::TTL;

    public static function register(): void { DailyPriceCache::register(); }
    public static function invalidate(mixed $arg = null): void
    { DailyPriceCache::invalidate($arg); }

    /**
     * Pure row builder (unit-testable without WordPress).
     *
     * Input product: {id,title,url,image:?{src,alt},brand,storage,ram,
     *   type,inquiry,in_stock,purchasable,price,regular_price,
     *   variations:list<{price,in_stock,purchasable,enabled,is_default}>,
     *   updated_at:?int}
     *
     * @param list<array<string,mixed>> $products
     * @return array{rows:list<array<string,mixed>>,brands:list<string>,
     *   updated_at:?int}
     */
    public static function buildRows(array $products): array
    {
        $rows = [];
        $brands = [];
        $updatedAt = null;
        foreach ($products as $product) {
            if (!is_array($product) || (int) ($product['id'] ?? 0) <= 0) {
                continue;
            }
            if (isset($product['visibility'])
                && !in_array((string) $product['visibility'],
                    ['visible', 'catalog'], true)) {
                continue; // search-only/hidden: never a daily row
            }
            $stamp = isset($product['updated_at']) && is_numeric($product['updated_at'])
                && (int) $product['updated_at'] > 0 ? (int) $product['updated_at'] : null;
            if (null !== $stamp) {
                $updatedAt = null === $updatedAt ? $stamp : max($updatedAt, $stamp);
            }
            $brand = trim((string) ($product['brand'] ?? ''));
            if ('' !== $brand) {
                $brands[$brand] = true;
            }
            $rows[] = self::row($product, $brand);
        }
        $brandList = array_keys($brands);
        sort($brandList, SORT_STRING);
        return ['rows' => $rows, 'brands' => $brandList, 'updated_at' => $updatedAt];
    }

    /** @param array<string,mixed> $product @return array<string,mixed> */
    private static function row(array $product, string $brand): array
    {
        $inquiry = !empty($product['inquiry']);
        $inStock = (bool) ($product['in_stock'] ?? false);
        $state = 'inquiry';
        $price = null;
        $regular = null;
        $min = null;
        $max = null;
        if (!$inquiry && 'variable' === (string) ($product['type'] ?? '')) {
            $variations = array_values(array_filter(
                (array) ($product['variations'] ?? []),
                static fn ($v): bool => is_array($v) && ($v['enabled'] ?? true)
                    && isset($v['price']) && is_numeric($v['price'])
                    && (int) $v['price'] > 0));
            $default = null;
            foreach ($variations as $v) {
                if (!empty($v['is_default']) && !empty($v['in_stock'])
                    && !empty($v['purchasable'])) {
                    $default = $v;
                    break;
                }
            }
            if (null !== $default) {
                $state = 'default_variation';
                $price = (int) $default['price'];
                $min = $max = $price;
                $inStock = true;
            } elseif ([] !== $variations) {
                $inStockPool = array_filter($variations,
                    static fn (array $v): bool => !empty($v['in_stock']));
                $pool = [] !== $inStockPool ? $inStockPool : $variations;
                $prices = array_map(static fn (array $v): int => (int) $v['price'], $pool);
                $min = min($prices);
                $max = max($prices);
                $state = $min === $max ? 'priced' : 'range';
                $price = $min === $max ? $min : null;
                $inStock = [] !== $inStockPool;
            }
        } elseif (!$inquiry) {
            $raw = $product['price'] ?? null;
            if (is_numeric($raw) && (int) $raw > 0) {
                $state = 'priced';
                $price = (int) $raw;
                $min = $max = $price;
                $rawRegular = $product['regular_price'] ?? null;
                $regular = is_numeric($rawRegular) && (int) $rawRegular > $price
                    ? (int) $rawRegular : null;
            }
        }
        return [
            'id' => (int) $product['id'],
            'title' => trim((string) ($product['title'] ?? '')),
            'url' => (string) ($product['url'] ?? ''),
            'image' => is_array($product['image'] ?? null)
                && '' !== trim((string) ($product['image']['src'] ?? ''))
                ? ['src' => (string) $product['image']['src'],
                    'alt' => (string) ($product['image']['alt'] ?? '')] : null,
            'brand' => $brand,
            'storage' => trim((string) ($product['storage'] ?? '')),
            'ram' => trim((string) ($product['ram'] ?? '')),
            'price_state' => $state,
            'price_toman' => $price,
            'regular_price_toman' => $regular,
            'price_min' => $min,
            'price_max' => $max,
            'in_stock' => $inStock,
            'is_inquiry' => 'inquiry' === $state,
            // Direct buy only for simple priced purchasable
            // in-stock rows; variable/inquiry/grouped never
            // buy from the daily list (phase-6 integration).
            'can_buy' => 'priced' === $state && $inStock
                && 'simple' === (string) ($product['type'] ?? '')
                && !empty($product['purchasable']),
        ];
    }

    /**
     * Live domain query: published, catalog-visible products in the
     * tab-5 category (0 = all priced-domain products), prices read
     * from WooCommerce objects at render time. Search/filter/sort
     * are client-side over this island; no URL parameters (§3).
     *
     * @param array<string,mixed> $options panel options (tab 5/2)
     * @return array{rows:list<array<string,mixed>>,brands:list<string>,
     *   updated_at:?int,per_page:int}
     */
    public static function query(array $options): array
    {
        $perPage = isset($options['daily_price_per_page'])
            && is_numeric($options['daily_price_per_page'])
            ? max(10, min(self::MAX_VISIBLE_ROWS, (int) $options['daily_price_per_page']))
            : self::MAX_VISIBLE_ROWS;
        $empty = ['rows' => [], 'brands' => [], 'updated_at' => null,
            'per_page' => $perPage, 'total' => 0, 'capped' => false];
        if (!function_exists('wc_get_product') || !function_exists('get_posts')) {
            return $empty;
        }
        $cacheKey = DailyPriceCache::key($options);
        if (function_exists('get_transient')) {
            $cached = get_transient($cacheKey);
            if (is_array($cached) && isset($cached['rows'], $cached['brands'])) {
                return $cached;
            }
        }
        $categoryId = isset($options['daily_price_category_id'])
            && is_numeric($options['daily_price_category_id'])
            ? (int) $options['daily_price_category_id'] : 0;
        // Catalog-visible only: search-only (exclude-from-catalog)
        // and hidden never enter the daily table (fix1 #1).
        $taxQuery = [[
            'taxonomy' => 'product_visibility', 'field' => 'slug',
            'terms' => ['exclude-from-catalog'], 'operator' => 'NOT IN',
        ]];
        if ($categoryId > 0) {
            $taxQuery[] = [
                'taxonomy' => 'product_cat', 'field' => 'term_id',
                'terms' => [$categoryId], 'include_children' => true,
            ];
        }
        $args = [
            'post_type' => 'product', 'post_status' => 'publish',
            // Cap+1 probe: capped flag is honest, never silent.
            'posts_per_page' => self::MAX_ROWS + 1, 'fields' => 'ids',
            'orderby' => 'title', 'order' => 'ASC',
            'no_found_rows' => true, 'tax_query' => $taxQuery,
        ];
        $ids = array_map('intval', (array) get_posts($args));
        if ([] === $ids) {
            return $empty;
        }
        if (function_exists('update_postmeta_cache')) {
            update_postmeta_cache($ids);
        }
        if (function_exists('update_object_term_cache')) {
            update_object_term_cache($ids, 'product');
        }
        $capped = count($ids) > self::MAX_ROWS;
        $ids = array_slice($ids, 0, self::MAX_ROWS);
        $products = [];
        foreach ($ids as $id) {
            $product = wc_get_product($id);
            if (!is_object($product)
                || !IndexWooSource::catalogVisible($product)) {
                continue;
            }
            $products[] = self::productArray($product, $options);
        }
        $result = self::buildRows($products) + [
            'per_page' => $perPage, 'total' => count($products),
            'capped' => $capped];
        if (function_exists('set_transient')) {
            set_transient($cacheKey, $result, DailyPriceCache::TTL);
        }
        return $result;
    }

    /**
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private static function productArray(object $product, array $options): array
    {
        $id = (int) $product->get_id();
        $type = method_exists($product, 'get_type') ? (string) $product->get_type() : 'simple';
        // Same inquiry wall as the index (grouped child bad =>
        // parent inquiry, synced min price never renders).
        $inquiry = IndexWooSource::isInquiryProduct($product, $id, $type);
        $imageId = method_exists($product, 'get_image_id') ? (int) $product->get_image_id() : 0;
        $image = null;
        if ($imageId > 0 && function_exists('wp_get_attachment_image_src')) {
            $src = wp_get_attachment_image_src($imageId, 'thumbnail');
            if (is_array($src) && '' !== (string) ($src[0] ?? '')) {
                $image = ['src' => (string) $src[0], 'alt' => function_exists('get_post_meta')
                    ? (string) get_post_meta($imageId, '_wp_attachment_image_alt', true) : ''];
            }
        }
        $variations = [];
        $updatedAt = self::stamp($id);
        if ('variable' === $type && method_exists($product, 'get_children')) {
            $defaults = method_exists($product, 'get_default_attributes')
                ? (array) $product->get_default_attributes() : [];
            foreach ((array) $product->get_children() as $childId) {
                $variation = wc_get_product((int) $childId);
                if (!is_object($variation)) {
                    continue;
                }
                $childStamp = self::stamp((int) $childId);
                if (null !== $childStamp) {
                    $updatedAt = null === $updatedAt ? $childStamp
                        : max($updatedAt, $childStamp);
                }
                $attrs = method_exists($variation, 'get_variation_attributes')
                    ? (array) $variation->get_variation_attributes() : [];
                $isDefault = [] !== $defaults;
                foreach ($defaults as $key => $value) {
                    $attrValue = (string) ($attrs['attribute_' . $key] ?? '');
                    if ('' !== $attrValue && $attrValue !== (string) $value) {
                        $isDefault = false;
                        break;
                    }
                }
                $variations[] = [
                    'price' => method_exists($variation, 'get_price')
                        ? $variation->get_price() : null,
                    'in_stock' => method_exists($variation, 'is_in_stock')
                        && (bool) $variation->is_in_stock(),
                    'purchasable' => method_exists($variation, 'is_purchasable')
                        && (bool) $variation->is_purchasable(),
                    'enabled' => !method_exists($variation, 'get_status')
                        || 'publish' === (string) $variation->get_status(),
                    'is_default' => $isDefault,
                ];
            }
        }
        return [
            'id' => $id,
            'title' => method_exists($product, 'get_name') ? (string) $product->get_name() : '',
            'url' => function_exists('get_permalink') ? (string) get_permalink($id) : '',
            'image' => $image,
            'brand' => self::brand($product, $options),
            'storage' => self::attributeText($product, (string) ($options['attr_storage'] ?? '')),
            'ram' => self::attributeText($product, (string) ($options['attr_ram'] ?? '')),
            'type' => $type, 'inquiry' => $inquiry,
            'in_stock' => method_exists($product, 'is_in_stock')
                && (bool) $product->is_in_stock(),
            'purchasable' => method_exists($product, 'is_purchasable')
                && (bool) $product->is_purchasable(),
            'price' => method_exists($product, 'get_price') ? $product->get_price() : null,
            'regular_price' => method_exists($product, 'get_regular_price')
                ? $product->get_regular_price() : null,
            'variations' => $variations,
            'updated_at' => $updatedAt,
        ];
    }

    private static function stamp(int $id): ?int
    {
        if (!function_exists('get_post_meta')) {
            return null;
        }
        $value = get_post_meta($id, PriceFreshness::META_UPDATED_AT, true);
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /** @param array<string,mixed> $options */
    private static function brand(object $product, array $options): string
    {
        $id = (int) $product->get_id();
        foreach (['product_brand', (string) ($options['attr_brand'] ?? '')] as $taxonomy) {
            if ('' === $taxonomy || !function_exists('wp_get_post_terms')) {
                continue;
            }
            $terms = wp_get_post_terms($id, $taxonomy, ['fields' => 'names']);
            if (is_array($terms) && [] !== $terms) {
                return trim((string) $terms[0]);
            }
        }
        return '';
    }

    private static function attributeText(object $product, string $taxonomy): string
    {
        if ('' === $taxonomy || !method_exists($product, 'get_attribute')) {
            return '';
        }
        return trim((string) $product->get_attribute($taxonomy));
    }
}
