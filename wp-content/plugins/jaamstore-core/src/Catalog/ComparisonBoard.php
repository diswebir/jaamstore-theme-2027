<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Comparison board model (JS-P6-T12; plan 06/02 §2.2–§2.3, §2.6).
 * Core builds the model; the theme only renders it. Input is the
 * IndexSource product shape (same arrays single-product uses), so
 * price/stock pass through DtoProductAdapter::analyze() and an
 * inquiry price can never leak into the board: inquiry/out-of-
 * stock stay as explicit labels, lowest-price only among in-stock
 * priced products with at least two valid prices (ties all win).
 *
 * Spec identity is spec_key from the phase-3 mapping: WooCommerce
 * attribute slug, panel spec_aliases when configured, otherwise a
 * folded custom-spec label landing in «سایر مشخصات». Rows are
 * capped at 150 by trimming unmapped «سایر» rows from the end;
 * mapped rows are never trimmed.
 */
final class ComparisonBoard
{
    public const MAX_PRODUCTS = 4;
    public const MAX_ROWS = 150;
    public const GENERAL_GROUP = 'اطلاعات کلی';
    public const OTHER_GROUP = 'سایر مشخصات';

    public function __construct(
        private SpecCanonicalizer $canonicalizer = new SpecCanonicalizer(),
        private DtoProductAdapter $adapter = new DtoProductAdapter(),
        private DtoMetaDecoder $decoder = new DtoMetaDecoder(),
    ) {
    }

    /**
     * @param list<array<string,mixed>> $products IndexSource shapes, selection order
     * @param array<string,mixed> $config panel config (spec_groups, attr_*, spec_aliases?)
     * @return array{products:list<array<string,mixed>>,groups:list<array{title:string,rows:list<array<string,mixed>>}>,
     *               truncated:int,other_frequent:list<array{label:string,count:int}>}
     */
    public function build(array $products, array $config = []): array
    {
        $products = array_slice(array_values(array_filter($products, 'is_array')),
            0, self::MAX_PRODUCTS);
        $headers = [];
        $perProduct = [];
        foreach ($products as $product) {
            $headers[] = $this->header($product, $config);
            $perProduct[] = $this->canonicalizer->canonicalize(
                $this->entries($product, $config),
                self::priorityMap($config['spec_priority'] ?? []));
        }
        $this->markLowestPrice($headers);

        // Row registry: first-seen label/group/order per spec_key;
        // mapped metadata beats unmapped for the same key.
        $registry = [];
        foreach ($perProduct as $specs) {
            foreach ($specs as $key => $spec) {
                if (!isset($registry[$key])
                    || ($spec['mapped'] && !$registry[$key]['mapped'])) {
                    $registry[$key] = $spec;
                }
            }
        }
        $groupOrder = $this->groupOrder($config, $registry);
        $rowsByGroup = [];
        foreach ($registry as $key => $meta) {
            $values = [];
            $normalized = [];
            foreach ($perProduct as $specs) {
                $value = $specs[$key]['value'] ?? '';
                $values[] = '' !== $value ? $value : '—';
                $normalized[] = '' !== $value
                    ? SpecCanonicalizer::normalizeValue($value) : '';
            }
            if ([] === array_filter($normalized, static fn (string $v): bool => '' !== $v)) {
                continue; // all-empty row is never built (§2.2)
            }
            $group = '' !== $meta['group'] ? $meta['group'] : self::OTHER_GROUP;
            $rowsByGroup[$group][] = [
                'spec_key' => $key,
                'label' => $meta['label'],
                'values' => $values,
                'diff' => count(array_unique($normalized)) > 1,
                'mapped' => $meta['mapped'],
                'order' => $meta['order'],
            ];
        }

        $groups = [];
        $total = 0;
        foreach ($groupOrder as $title) {
            $rows = $rowsByGroup[$title] ?? [];
            if ([] === $rows) {
                continue;
            }
            usort($rows, self::OTHER_GROUP === $title
                ? static fn (array $a, array $b): int =>
                    self::faCompare($a['label'], $b['label'])
                : static fn (array $a, array $b): int =>
                    ($a['order'] <=> $b['order'])
                        ?: self::faCompare($a['label'], $b['label']));
            $groups[] = ['title' => $title, 'rows' => $rows];
            $total += count($rows);
        }

        // 150-row cap: trim unmapped «سایر» from the end only (§2.6).
        $truncated = 0;
        if ($total > self::MAX_ROWS) {
            foreach ($groups as $i => $group) {
                if (self::OTHER_GROUP !== $group['title']) {
                    continue;
                }
                $keep = max(0, count($group['rows']) - ($total - self::MAX_ROWS));
                $truncated = count($group['rows']) - $keep;
                $groups[$i]['rows'] = array_slice($group['rows'], 0, $keep);
                if ([] === $groups[$i]['rows']) {
                    unset($groups[$i]);
                }
                break;
            }
            $groups = array_values($groups);
        }

        return [
            'products' => $headers,
            'groups' => $groups,
            'truncated' => $truncated,
            'other_frequent' => $this->otherFrequent($perProduct),
        ];
    }

    /** @param array<string,mixed> $product @param array<string,mixed> $config @return array<string,mixed> */
    private function header(array $product, array $config): array
    {
        $card = $this->adapter->card($product, $config);
        return [
            'id' => $card->id,
            'title' => $card->title,
            'short_name' => $card->shortName ?? $card->title,
            'url' => $card->url,
            'type' => $card->type,
            'image' => $card->image->toArray(),
            // DtoPrice::toArray is inquiry-safe by construction.
            'price' => $card->price->toArray(),
            'in_stock' => $card->inStock,
            'purchasable' => $card->purchasable,
            'lowest_price' => false,
            // Same-category picker suggestions (phase6 fix1
            // #18): first category slug; client queries the
            // catalog endpoint with category=<slug>.
            'category_slug' => self::categorySlug($product),
        ];
    }

    /** @param array<string,mixed> $product */
    private static function categorySlug(array $product): ?string
    {
        foreach ((array) ($product['categories'] ?? []) as $category) {
            if (is_array($category) && !empty($category['slug'])) {
                return (string) $category['slug'];
            }
            if (is_string($category) && '' !== $category) {
                return $category;
            }
        }
        return null;
    }

    /** @param list<array<string,mixed>> $headers */
    private function markLowestPrice(array &$headers): void
    {
        $valid = [];
        foreach ($headers as $i => $h) {
            $price = $h['price']['price_toman'] ?? null;
            if (!empty($h['in_stock']) && empty($h['price']['is_inquiry'])
                && is_int($price) && $price > 0) {
                $valid[$i] = $price;
            }
        }
        if (count($valid) < 2) {
            return;
        }
        $min = min($valid);
        foreach ($valid as $i => $price) {
            $headers[$i]['lowest_price'] = $price === $min;
        }
    }

    /**
     * Raw spec entries of one product from every source (§2.2):
     * general group, WooCommerce attributes, metabox custom specs.
     *
     * @param array<string,mixed> $product @param array<string,mixed> $config
     * @return list<array<string,mixed>>
     */
    private function entries(array $product, array $config): array
    {
        $entries = [];
        $mapped = $this->adapter->mapped($product, $config);
        $analysis = $this->adapter->analyze($product);
        $brand = $this->adapter->resolveBrand($product, $mapped);
        $storage = $mapped['roles']['storage'] ?? null;
        $capacity = is_array($storage)
            ? implode('، ', $this->termNames($storage)) : '';
        $price = $analysis['price'];
        $general = [
            ['general.brand', 'برند', (string) ($brand['label'] ?? ''), 0],
            ['general.price', 'قیمت', $price->isInquiry
                ? 'استعلامی'
                : Normalizer::fa(number_format((int) $price->priceToman)) . ' تومان', 1],
            ['general.model', 'مدل', trim((string) ($product['sku'] ?? '')), 2],
            ['general.capacity', 'ظرفیت', $capacity, 3],
        ];
        foreach ($general as [$key, $label, $value, $order]) {
            $entries[] = ['spec_key' => $key, 'label' => $label,
                'value' => $value, 'source' => 'general',
                'group' => self::GENERAL_GROUP, 'mapped' => true,
                'order' => $order];
        }

        [$groupOf, $orderOf] = $this->mapping($config);
        $aliases = $this->aliases($config);
        $attrLabelKeys = [];
        foreach ((array) ($product['attributes'] ?? []) as $attr) {
            if (!is_array($attr)) {
                continue;
            }
            $slug = $this->slugKey((string) ($attr['slug'] ?? ''));
            $values = $this->termNames($attr);
            if ('' === $slug || [] === $values) {
                continue;
            }
            $label = trim((string) ($attr['name'] ?? $slug));
            $alias = $aliases['slug'][$slug] ?? null;
            $key = $alias['spec_key'] ?? 'attr:' . $slug;
            $attrLabelKeys[BrandAliases::fold($label)] = $key;
            $entries[] = [
                'spec_key' => $key, 'label' => $alias['label'] ?? $label,
                'value' => implode('، ', $values), 'source' => 'woo',
                'group' => $alias['group'] ?? ($groupOf[$slug] ?? self::OTHER_GROUP),
                'mapped' => null !== $alias || isset($groupOf[$slug]),
                'order' => $alias['order'] ?? ($orderOf[$slug] ?? 0),
            ];
        }

        $id = (int) ($product['id'] ?? 0);
        $custom = $this->decoder->decodeSpecs($product['specs_meta'] ?? null, $id);
        foreach ($custom as $spec) {
            $label = trim((string) $spec['key']);
            if ('' === $label) {
                continue;
            }
            $folded = BrandAliases::fold($label);
            $alias = $aliases['label'][$folded] ?? null;
            // Same folded label as a Woo attribute = same spec_key,
            // so source priority dedupes instead of double rows.
            $key = $alias['spec_key'] ?? ($attrLabelKeys[$folded]
                ?? 'custom:' . str_replace(' ', '-', $folded));
            $group = trim((string) $spec['group']);
            $entries[] = [
                'spec_key' => $key, 'label' => $alias['label'] ?? $label,
                'value' => (string) $spec['value'], 'source' => 'metabox',
                'group' => $alias['group'] ?? ('' !== $group ? $group : self::OTHER_GROUP),
                'mapped' => null !== $alias,
                'order' => $alias['order'] ?? 0,
            ];
        }
        return $entries;
    }

    /**
     * Panel spec_groups mapping: slug => group title + row order.
     *
     * @param array<string,mixed> $config
     * @return array{0:array<string,string>,1:array<string,int>}
     */
    private function mapping(array $config): array
    {
        $groupOf = [];
        $orderOf = [];
        $order = 0;
        foreach ((array) ($config['spec_groups'] ?? []) as $group) {
            if (!is_array($group)) {
                continue;
            }
            $title = trim((string) ($group['title'] ?? ''));
            if ('' === $title) {
                continue;
            }
            foreach ((array) ($group['attributes'] ?? []) as $row) {
                $slug = $this->slugKey(is_array($row)
                    ? (string) ($row['slug'] ?? '') : (string) $row);
                if ('' !== $slug && !isset($groupOf[$slug])) {
                    $groupOf[$slug] = $title;
                    $orderOf[$slug] = $order++;
                }
            }
        }
        return [$groupOf, $orderOf];
    }

    /**
     * Panel spec_priority rows ({spec_key, source} in order)
     * or a ready map spec_key => sources best-first.
     *
     * @param mixed $raw
     * @return array<string,list<string>>
     */
    private static function priorityMap($raw): array
    {
        $out = [];
        foreach ((array) $raw as $key => $row) {
            if (is_string($key) && is_array($row)) {
                $out[$key] = array_values(array_filter(
                    array_map('strval', $row)));
            } elseif (is_array($row)
                && '' !== trim((string) ($row['spec_key'] ?? ''))
                && in_array((string) ($row['source'] ?? ''),
                    ['woo', 'panel', 'metabox', 'general'], true)) {
                $out[trim((string) $row['spec_key'])][] =
                    (string) $row['source'];
            }
        }
        return $out;
    }

    /**
     * Optional panel spec_aliases: one spec_key for several slugs /
     * labels (synonymous specs from different sources, §2.2).
     *
     * @param array<string,mixed> $config
     * @return array{slug:array<string,array<string,mixed>>,label:array<string,array<string,mixed>>}
     */
    private function aliases(array $config): array
    {
        $out = ['slug' => [], 'label' => []];
        foreach ((array) ($config['spec_aliases'] ?? []) as $i => $row) {
            if (!is_array($row) || '' === trim((string) ($row['spec_key'] ?? ''))) {
                continue;
            }
            $alias = [
                'spec_key' => trim((string) $row['spec_key']),
                'label' => trim((string) ($row['label'] ?? '')) ?: null,
                'group' => trim((string) ($row['group'] ?? '')) ?: self::OTHER_GROUP,
                'order' => (int) ($row['order'] ?? $i),
            ];
            foreach ((array) ($row['slugs'] ?? []) as $slug) {
                $slug = is_array($slug) ? (string) ($slug['slug'] ?? '')
                    : (string) $slug;
                if ('' !== trim($slug)) {
                    $out['slug'][$this->slugKey($slug)] = $alias;
                }
            }
            foreach ((array) ($row['labels'] ?? []) as $label) {
                $label = is_array($label)
                    ? (string) ($label['label'] ?? '') : (string) $label;
                if ('' !== trim($label)) {
                    $out['label'][BrandAliases::fold($label)] = $alias;
                }
            }
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $config
     * @param array<string,array<string,mixed>> $registry
     * @return list<string>
     */
    private function groupOrder(array $config, array $registry): array
    {
        $order = [self::GENERAL_GROUP];
        foreach ((array) ($config['spec_groups'] ?? []) as $group) {
            $title = is_array($group) ? trim((string) ($group['title'] ?? '')) : '';
            if ('' !== $title && !in_array($title, $order, true)) {
                $order[] = $title;
            }
        }
        $extra = [];
        foreach ($registry as $spec) {
            $group = '' !== $spec['group'] ? $spec['group'] : self::OTHER_GROUP;
            if (!in_array($group, $order, true)
                && self::OTHER_GROUP !== $group) {
                $extra[] = $group;
            }
        }
        $extra = array_values(array_unique($extra));
        usort($extra, static fn (string $a, string $b): int =>
            self::faCompare($a, $b));
        return [...$order, ...$extra, self::OTHER_GROUP];
    }

    /**
     * Frequent unmapped «سایر» specs for the admin mapping report.
     *
     * @param list<array<string,array<string,mixed>>> $perProduct
     * @return list<array{label:string,count:int}>
     */
    private function otherFrequent(array $perProduct): array
    {
        $counts = [];
        foreach ($perProduct as $specs) {
            foreach ($specs as $spec) {
                if (!$spec['mapped']
                    && ('' === $spec['group']
                        || self::OTHER_GROUP === $spec['group'])) {
                    $counts[$spec['label']] = ($counts[$spec['label']] ?? 0) + 1;
                }
            }
        }
        $out = [];
        foreach ($counts as $label => $count) {
            $out[] = ['label' => $label, 'count' => $count];
        }
        usort($out, static fn (array $a, array $b): int =>
            ($b['count'] <=> $a['count'])
                ?: self::faCompare($a['label'], $b['label']));
        return $out;
    }

    /** @param array<string,mixed> $attr @return list<string> */
    private function termNames(array $attr): array
    {
        $names = [];
        foreach ((array) ($attr['terms'] ?? []) as $term) {
            $name = is_array($term) ? trim((string) ($term['name'] ?? '')) : '';
            if ('' !== $name) {
                $names[] = $name;
            }
        }
        return $names;
    }

    private function slugKey(string $slug): string
    {
        $slug = mb_strtolower(trim($slug), 'UTF-8');
        return str_starts_with($slug, 'pa_') ? substr($slug, 3) : $slug;
    }

    private static function faCompare(string $a, string $b): int
    {
        if (class_exists(\Collator::class)) {
            $collator = new \Collator('fa_IR');
            $result = $collator->compare($a, $b);
            if (false !== $result) {
                return $result <=> 0;
            }
        }
        return strcmp(BrandAliases::fold($a), BrandAliases::fold($b)) <=> 0;
    }
}
