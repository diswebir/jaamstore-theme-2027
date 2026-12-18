<?php
declare(strict_types=1);

/**
 * Loader for the reference-752 fixture (JS-P3-T22/T30).
 *
 * Real fields come from products.json (derived from the read-only
 * refrence/ source by generate.py). Fields the source does not carry
 * are derived deterministically from the product id and are SYNTHETIC:
 * sku ("REF-{id}"), date_created_gmt (2025-01-01 + id mod 365 days),
 * total_sales (id mod 500), visibility ("visible" for all).
 * Nothing here touches refrence/ at runtime.
 */

use JaamStoreCore\Catalog\Normalizer;

/** @return list<array<string,mixed>> raw fixture products */
function jaam_reference752_products(): array
{
    $path = __DIR__ . '/products.json';
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data)) {
        throw new RuntimeException('reference-752 products.json unreadable');
    }
    return $data;
}

/** Brand key from manufacturer attribute / category slug (fixture-local). */
function jaam_reference752_brand(array $p): array
{
    $maker = (string) (($p['attributes']['شرکت سازنده'][0] ?? ''));
    $map = [
        'سامسونگ' => ['samsung', 'سامسونگ'], 'شیائومی' => ['xiaomi', 'شیائومی'],
        'اپل' => ['apple', 'اپل'], 'موتورولا' => ['motorola', 'موتورولا'],
        'آنر' => ['honor', 'آنر'], 'هواوی' => ['huawei', 'هواوی'],
        'نوکیا' => ['nokia', 'نوکیا'], 'اوپو' => ['oppo', 'اوپو'],
        'ریلمی' => ['realme', 'ریلمی'], 'وان پلاس' => ['oneplus', 'وان‌پلاس'],
        'گوگل' => ['google', 'گوگل'], 'سونی' => ['sony', 'سونی'],
    ];
    foreach ($map as $fa => $pair) {
        if (str_contains($maker, $fa)) {
            return $pair;
        }
    }
    $slug = (string) (($p['categories'][0]['slug'] ?? ''));
    foreach (['samsung', 'xiaomi', 'apple', 'motorola', 'honor', 'huawei',
              'nokia', 'oppo'] as $key) {
        if (str_contains($slug, $key)) {
            return [$key, $key];
        }
    }
    // Title fallback: some source rows lack the manufacturer attribute
    // (e.g. iPhone 17 Pro Max id 28050); brand is still in the title.
    $title = mb_strtolower((string) $p['title']);
    foreach (['iphone' => 'apple', 'macbook' => 'apple', 'apple' => 'apple',
              'galaxy' => 'samsung', 'samsung' => 'samsung',
              'poco' => 'xiaomi', 'redmi' => 'xiaomi', 'xiaomi' => 'xiaomi',
              'motorola' => 'motorola', 'honor' => 'honor',
              'huawei' => 'huawei', 'nokia' => 'nokia'] as $needle => $key) {
        if (str_contains($title, $needle)) {
            return [$key, $key];
        }
    }
    return [null, null];
}

/** Storage MB from the حافظه داخلی attribute, else title, else null. */
function jaam_reference752_storage_mb(array $p): ?int
{
    $texts = array_merge(
        (array) ($p['attributes']['حافظه داخلی'] ?? []),
        [(string) $p['title']]
    );
    foreach ($texts as $text) {
        if (preg_match('/(\d+)\s*(?:گیگابایت|گیگ|GB)/iu', (string) $text, $m)) {
            $gb = (int) $m[1];
            if ($gb >= 8 && $gb <= 4096) {
                return $gb * 1024;
            }
        }
        if (preg_match('/(\d+)\s*(?:ترابایت|TB)/iu', (string) $text, $m)) {
            return (int) $m[1] * 1024 * 1024;
        }
    }
    return null;
}

/**
 * Index-shape rows (same shape QueryInMemoryIndex consumes and the
 * SQL harness inserts into the three typed tables).
 *
 * @return list<array<string,mixed>>
 */
function jaam_reference752_index_rows(): array
{
    $rows = [];
    foreach (jaam_reference752_products() as $p) {
        [$brandKey, $brandLabel] = jaam_reference752_brand($p);
        $index = Normalizer::indexTokens((string) $p['title']);
        $tokens = ['title' => $index['canonical'], 'alias' => $index['alias']];
        if (null !== $brandKey) {
            $tokens['brand'] = [$brandKey];
        }
        $facets = [];
        if (null !== $brandKey) {
            $facets[] = ['key' => 'brand', 'value' => $brandKey,
                         'label' => (string) $brandLabel, 'numeric' => null];
        }
        foreach ((array) $p['categories'] as $cat) {
            $facets[] = ['key' => 'category', 'value' => (string) $cat['id'],
                         'label' => (string) $cat['name'], 'numeric' => null];
            $catTokens = Normalizer::tokens((string) $cat['name']);
            $tokens['category'] = array_values(array_unique(array_merge(
                $tokens['category'] ?? [], $catTokens)));
        }
        $storageMb = jaam_reference752_storage_mb($p);
        if (null !== $storageMb) {
            $facets[] = ['key' => 'storage', 'value' => (string) $storageMb,
                         'label' => intdiv($storageMb, 1024) . ' گیگ',
                         'numeric' => $storageMb];
            // Attribute token so multi-token AND can match capacity
            // (plan oracle: «ایفون ۱۷ پرو ۲۵۶» — 256 is an attribute).
            $tokens['attribute'][] = (string) intdiv($storageMb, 1024);
        }
        $id = (int) $p['id'];
        // SKU tokens exactly as production IndexBuilder writes
        // them (stuck sku_norm + tokenized raw SKU, SYNTHETIC
        // sku) — the fixture previously omitted them, which
        // hid the exact-SKU flood behind missing tokens.
        $tokens['sku'] = array_values(array_unique(array_merge(
            [Normalizer::skuNorm('REF-' . $id)],
            Normalizer::tokens('REF-' . $id)
        )));
        $rows[] = [
            'product_id' => $id,
            'brand_key' => $brandKey,
            'price_min' => null === $p['price'] ? null : (int) $p['price'],
            'can_order' => !empty($p['in_stock']) ? 1 : 0,
            'has_image' => !empty($p['has_image']) ? 1 : 0,
            // SYNTHETIC (not in source): deterministic from id.
            'total_sales' => $id % 500,
            'date_created_gmt' => gmdate('Y-m-d H:i:s',
                1735689600 + ($id % 365) * 86400),
            'visibility' => 'visible',
            'sku_norm' => Normalizer::skuNorm('REF-' . $id), // SYNTHETIC
            'title_norm' => Normalizer::normalize((string) $p['title']),
            'tokens' => $tokens,
            'facets' => $facets,
        ];
    }
    return $rows;
}
