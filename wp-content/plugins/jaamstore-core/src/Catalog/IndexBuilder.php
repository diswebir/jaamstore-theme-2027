<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Index row builder (JS-P3-T07): product source -> catalog row +
 * tokens + facets + dedupe hash. Only publish + visible/catalog/
 * search products get a row; draft/private/pending/trash/hidden
 * return null (deleted, never flagged — §3.2). Inquiry products
 * get price NULL + an `inquiry` facet row; registered tab-5
 * extra attributes get `attr:{slug}` facets + attribute tokens;
 * categories sit in facets with all ancestors. Token cap 200
 * with title/brand/SKU priority (§3.2ب).
 */
final class IndexBuilder
{
    public const MAX_TOKENS = 200;
    /** Token weights = ranking scores of step-2 §3.2 (sku exact via sku_norm). */
    private const WEIGHTS = ['title' => 100, 'sku' => 100, 'brand' => 80,
        'alias' => 60, 'attribute' => 30, 'category' => 20];

    /** @var callable(string):list<string> */
    private $tokenize;
    /** @var callable():string GMT 'Y-m-d H:i:s' */
    private $clock;

    /**
     * @param null|callable(string):list<string> $tokenize governing
     *        normalizer (builder B) injected by the integrator
     * @param null|callable():string $clock
     */
    public function __construct(
        private DtoProductAdapter $adapter = new DtoProductAdapter(),
        ?callable $tokenize = null,
        ?callable $clock = null,
        private int $tokenizerVersion = IndexTokenizer::VERSION,
    ) {
        $this->tokenize = $tokenize ?? IndexTokenizer::tokenize(...);
        $this->clock = $clock ?? static fn (): string => gmdate('Y-m-d H:i:s');
    }

    public static function isIndexable(array $product): bool
    {
        return 'publish' === (string) ($product['status'] ?? '')
            && in_array((string) ($product['visibility'] ?? 'visible'),
                ['visible', 'catalog', 'search'], true);
    }

    /**
     * @param array<string,mixed> $product
     * @param array<string,mixed> $config panel tab-5 config
     * @return array{row:array<string,mixed>,tokens:list<array<string,mixed>>,facets:list<array<string,mixed>>,hash:string,warnings:list<string>}|null
     */
    public function build(array $product, array $config = []): ?array
    {
        if (!self::isIndexable($product)) {
            return null;
        }
        $mapped = $this->adapter->mapped($product, $config);
        $brand = $this->adapter->resolveBrand($product, $mapped);
        $analysis = $this->adapter->analyze($product);
        [$storageMb, $ramMb] = $this->capacities($product, $mapped);
        $title = (string) ($product['title'] ?? '');
        $skuNorm = IndexTokenizer::skuNorm((string) ($product['sku'] ?? ''));
        $image = is_array($product['image'] ?? null) ? $product['image'] : [];
        $hasImage = '' !== trim((string) ($image['src'] ?? '')) ? 1 : 0;

        $tokens = $this->tokens($product, $mapped, $brand, $skuNorm);
        $facets = $this->facets($product, $mapped, $brand, $storageMb,
            $ramMb, $analysis['price']->isInquiry);
        // Facet labels + tokens are part of the hash: a term
        // rename (same id/slug, new name) must change the hash
        // or dedupe would keep stale labels/search tokens
        // forever (live term-rename-500 evidence, fix round 2).
        $hash = IndexHash::of([
            'title' => $title, 'sku' => $skuNorm, 'type' => (string) ($product['type'] ?? 'simple'),
            'price_min' => $analysis['price_min'], 'price_max' => $analysis['price_max'],
            'inquiry' => $analysis['price']->isInquiry,
            'stock_status' => $analysis['stock_status'],
            'can_order' => $analysis['purchasable'],
            'visibility' => (string) ($product['visibility'] ?? 'visible'),
            'brand_key' => $brand['key'], 'brand_source' => $brand['source'],
            'storage_mb' => $storageMb, 'ram_mb' => $ramMb,
            'categories' => $this->categoryIds($product),
            'attributes' => $this->attributeSignature($mapped),
            'colors' => $mapped['colors'],
            'image' => (string) ($image['src'] ?? ''),
            'total_sales' => (int) ($product['total_sales'] ?? 0),
            'average_rating' => isset($product['rating_avg']) ? round((float) $product['rating_avg'], 2) : 0.0,
            'date_created_gmt' => (string) ($product['date_created_gmt'] ?? ''),
            'date_modified_gmt' => (string) ($product['date_modified_gmt'] ?? ''),
            'index_version' => IndexSchema::INDEX_VERSION,
            'tokenizer_version' => $this->tokenizerVersion,
            'facets' => $facets, 'tokens' => $tokens,
        ]);

        $row = [
            'product_id' => (int) ($product['id'] ?? 0),
            'product_type' => in_array((string) ($product['type'] ?? ''),
                ['simple', 'variable', 'grouped', 'external'], true)
                ? (string) $product['type'] : 'simple',
            'sku_norm' => $skuNorm,
            'title_norm' => mb_substr(implode(' ', ($this->tokenize)($title)), 0, 255, 'UTF-8'),
            'brand_key' => $brand['key'],
            'brand_source' => $brand['source'],
            'storage_mb_min' => [] !== $storageMb ? min($storageMb) : null,
            'storage_mb_max' => [] !== $storageMb ? max($storageMb) : null,
            'ram_mb_min' => [] !== $ramMb ? min($ramMb) : null,
            'ram_mb_max' => [] !== $ramMb ? max($ramMb) : null,
            'price_min' => $analysis['price_min'],
            'price_max' => $analysis['price_max'],
            'can_order' => $analysis['purchasable'] ? 1 : 0,
            'stock_status' => $analysis['stock_status'],
            'visibility' => (string) ($product['visibility'] ?? 'visible'),
            'has_image' => $hasImage,
            'total_sales' => max(0, (int) ($product['total_sales'] ?? 0)),
            'average_rating' => isset($product['rating_avg'])
                ? round((float) $product['rating_avg'], 2) : 0.0,
            'date_created_gmt' => $this->date((string) ($product['date_created_gmt'] ?? '')),
            'date_modified_gmt' => $this->date((string) ($product['date_modified_gmt'] ?? '')),
            'source_hash' => $hash,
            'index_version' => IndexSchema::INDEX_VERSION,
            'indexed_at' => ($this->clock)(),
        ];

        return ['row' => $row, 'tokens' => $tokens,
            'facets' => $facets,
            'hash' => $hash, 'warnings' => $brand['warnings']];
    }

    /**
     * Storage/RAM values: mapped attributes + variation values
     * (union at parent level, accepted v1 rule §3.5).
     *
     * @return array{0:list<int>,1:list<int>}
     */
    private function capacities(array $product, array $mapped): array
    {
        $storage = $mapped['storage_mb'];
        $ram = $mapped['ram_mb'];
        $roleSlugs = [];
        foreach (['storage', 'ram'] as $role) {
            $attr = $mapped['roles'][$role] ?? null;
            if (is_array($attr)) {
                $roleSlugs[$role] = $this->slugKey((string) ($attr['slug'] ?? ''));
            }
        }
        foreach ($this->adapter->variations($product) as $variation) {
            foreach ($variation['attributes'] as $attr) {
                $key = $this->slugKey($attr['key']);
                $pair = AttributeCapacity::parsePair($attr['value']);
                if (null !== $pair['storage'] || null !== $pair['ram']) {
                    if (null !== $pair['storage']) {
                        $storage[] = $pair['storage'];
                    }
                    if (null !== $pair['ram']) {
                        $ram[] = $pair['ram'];
                    }
                    continue;
                }
                $mb = AttributeCapacity::parse($attr['value']);
                if (null === $mb) {
                    continue;
                }
                if (($roleSlugs['storage'] ?? '') === $key && '' !== $key) {
                    $storage[] = $mb;
                } elseif (($roleSlugs['ram'] ?? '') === $key && '' !== $key) {
                    $ram[] = $mb;
                }
            }
        }
        $unique = static function (array $values): array {
            $values = array_values(array_unique(array_filter($values,
                static fn (int $v): bool => $v > 0)));
            sort($values);
            return $values;
        };
        return [$unique($storage), $unique($ram)];
    }

    /** @return list<array{token:string,token_type:string,weight:int}> */
    private function tokens(array $product, array $mapped, array $brand, ?string $skuNorm): array
    {
        $out = []; // "type|token" => row, insertion order = priority
        $add = function (string $text, string $type) use (&$out): void {
            foreach (($this->tokenize)($text) as $token) {
                $token = mb_substr($token, 0, 64, 'UTF-8');
                $out[$type . '|' . $token] ??= ['token' => $token, 'token_type' => $type,
                    'weight' => self::WEIGHTS[$type]];
            }
        };
        $add((string) ($product['title'] ?? ''), 'title');
        if (null !== $brand['key']) {
            $add($brand['key'], 'brand');
            $add((string) $brand['label'], 'brand');
            // Alias forms present in the title stay searchable
            // (poco/redmi/galaxy/macbook), plus the canonical key.
            $table = BrandAliases::table();
            foreach (BrandAliases::tokens((string) ($product['title'] ?? '')) as $token) {
                if (isset($table[$token]) && $table[$token][0] === $brand['key']) {
                    $add($token, 'alias');
                }
            }
            $add($brand['key'], 'alias');
        }
        if (null !== $skuNorm) {
            $out['sku|' . $skuNorm] ??= ['token' => mb_substr($skuNorm, 0, 64, 'UTF-8'),
                'token_type' => 'sku', 'weight' => self::WEIGHTS['sku']];
            $add((string) ($product['sku'] ?? ''), 'sku');
        }
        foreach ($mapped['attributes'] as $attr) {
            foreach ((array) ($attr['terms'] ?? []) as $term) {
                if (is_array($term)) {
                    $add((string) ($term['name'] ?? ''), 'attribute');
                }
            }
        }
        foreach ($this->categories($product) as $category) {
            $add((string) ($category['name'] ?? ''), 'category');
        }
        return array_slice(array_values($out), 0, self::MAX_TOKENS);
    }

    /** @return list<array{facet_key:string,facet_value:string,facet_label:string,numeric_value:?int}> */
    private function facets(array $product, array $mapped, array $brand,
        array $storageMb, array $ramMb, bool $inquiry): array
    {
        $out = [];
        $add = static function (string $key, string $value, string $label,
            ?int $numeric = null) use (&$out): void {
            if ('' === $value) {
                return;
            }
            $out[$key . '|' . $value] = ['facet_key' => $key,
                'facet_value' => mb_substr($value, 0, 64, 'UTF-8'),
                'facet_label' => mb_substr($label, 0, 120, 'UTF-8'),
                'numeric_value' => $numeric];
        };
        if (null !== $brand['key']) {
            $add('brand', $brand['key'], (string) $brand['label']);
        }
        foreach ($storageMb as $mb) {
            $add('storage', (string) $mb, AttributeCapacity::label($mb), $mb);
        }
        foreach ($ramMb as $mb) {
            $add('ram', (string) $mb, AttributeCapacity::label($mb), $mb);
        }
        foreach ($mapped['colors'] as $color) {
            $add('color', $color['key'], $color['label']);
        }
        foreach ($this->categories($product) as $category) {
            $add('category', (string) (int) ($category['id'] ?? 0),
                (string) ($category['name'] ?? ''));
        }
        if ($inquiry) {
            $add('inquiry', '1', 'استعلام قیمت', 1);
        }
        foreach ($mapped['extra'] as $extra) {
            foreach ($extra['terms'] as $term) {
                $add('attr:' . $extra['slug'], (string) ($term['slug'] ?? ''),
                    (string) ($term['name'] ?? ''));
            }
        }
        return array_values($out);
    }

    /** Categories with all ancestors, deduped by id. @return list<array<string,mixed>> */
    private function categories(array $product): array
    {
        $out = [];
        foreach ((array) ($product['categories'] ?? []) as $category) {
            if (!is_array($category)) {
                continue;
            }
            $out[(int) ($category['id'] ?? 0)] = $category;
            foreach ((array) ($category['ancestors'] ?? []) as $ancestor) {
                if (is_array($ancestor)) {
                    $out[(int) ($ancestor['id'] ?? 0)] = $ancestor;
                }
            }
        }
        unset($out[0]);
        return array_values($out);
    }

    /** @return list<int> */
    private function categoryIds(array $product): array
    {
        $ids = array_map(static fn (array $c): int => (int) $c['id'], $this->categories($product));
        sort($ids);
        return $ids;
    }

    /** @return list<array{slug:string,terms:list<string>}> */
    private function attributeSignature(array $mapped): array
    {
        $out = [];
        foreach ($mapped['attributes'] as $attr) {
            $terms = [];
            foreach ((array) ($attr['terms'] ?? []) as $term) {
                if (is_array($term)) {
                    $terms[] = (string) ($term['slug'] ?? $term['name'] ?? '');
                }
            }
            sort($terms);
            $out[] = ['slug' => (string) $attr['slug'], 'terms' => $terms];
        }
        usort($out, static fn (array $a, array $b): int => $a['slug'] <=> $b['slug']);
        return $out;
    }

    private function slugKey(string $slug): string
    {
        $slug = mb_strtolower(trim($slug), 'UTF-8');
        $slug = str_starts_with($slug, 'attribute_') ? substr($slug, 10) : $slug;
        return str_starts_with($slug, 'pa_') ? substr($slug, 3) : $slug;
    }

    private function date(string $value): string
    {
        return 1 === preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)
            ? $value : '1970-01-01 00:00:00';
    }
}
