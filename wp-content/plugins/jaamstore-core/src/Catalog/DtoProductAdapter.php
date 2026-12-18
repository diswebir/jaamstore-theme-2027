<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * ProductAdapter (JS-P3-T05): raw product source array ->
 * governing DTOs 00/04 §4 only, no local shape. Inquiry or
 * price-less products get price.is_inquiry=true and
 * price_toman=null everywhere (card, summary, detail,
 * variations); the stored Woo price never leaves this class.
 * Variable card price/stock come from in-stock priced
 * variations first; parent colors aggregate variations+metabox.
 *
 * Product source shape: see IndexSource docblock.
 */
final class DtoProductAdapter
{
    public function __construct(
        private AttributeMapper $mapper = new AttributeMapper(),
        private BrandResolver $brands = new BrandResolver(),
        private DtoMetaDecoder $decoder = new DtoMetaDecoder(),
    ) {
    }

    /**
     * Shared price/stock analysis (DTO + index row use the same
     * numbers, so can_order === purchasable by construction).
     *
     * @param array<string,mixed> $product
     * @return array{price:DtoPrice,price_min:?int,price_max:?int,in_stock:bool,purchasable:bool,stock_status:string}
     */
    public function analyze(array $product): array
    {
        $type = $this->type($product);
        $inquiry = !empty($product['inquiry']);
        $variations = $this->variations($product);
        $stockStatus = $this->stockStatus((string) ($product['stock_status'] ?? ''));
        $inStock = 'outofstock' !== $stockStatus;
        $priceMin = null;
        $priceMax = null;
        $cardPrice = null;
        $cardRegular = null;

        if ('variable' === $type && [] !== $variations) {
            $priced = array_values(array_filter($variations,
                static fn (array $v): bool => null !== $v['price'] && $v['price'] > 0));
            $available = array_values(array_filter($priced,
                static fn (array $v): bool => $v['in_stock']));
            $pool = [] !== $available ? $available : $priced;
            $inStock = [] !== array_filter($variations, static fn (array $v): bool => $v['in_stock']);
            $stockStatus = $inStock ? $stockStatus : 'outofstock';
            if ([] !== $pool) {
                $prices = array_column($pool, 'price');
                $priceMin = min($prices);
                $priceMax = max($prices);
                foreach ($pool as $v) {
                    if ($v['price'] === $priceMin) {
                        $cardPrice = $v['price'];
                        $cardRegular = $v['regular_price'];
                        break;
                    }
                }
            }
        } else {
            $cardPrice = $this->intOrNull($product['price'] ?? null);
            $cardRegular = $this->intOrNull($product['regular_price'] ?? null);
            if (null !== $cardPrice && $cardPrice > 0) {
                $priceMin = $cardPrice;
                $priceMax = $cardPrice;
            }
        }
        if ($inquiry || null === $cardPrice || $cardPrice <= 0) {
            return ['price' => DtoPrice::inquiry(), 'price_min' => null, 'price_max' => null,
                'in_stock' => $inStock, 'purchasable' => false, 'stock_status' => $stockStatus];
        }
        $purchasable = match ($type) {
            'grouped' => false,
            'external' => true,
            default => $inStock,
        };
        if (isset($product['purchasable']) && 'variable' !== $type && 'simple' !== $type) {
            $purchasable = (bool) $product['purchasable'] && $inStock;
        }
        return ['price' => new DtoPrice($cardPrice, $cardRegular),
            'price_min' => $priceMin, 'price_max' => $priceMax,
            'in_stock' => $inStock, 'purchasable' => $purchasable,
            'stock_status' => $stockStatus];
    }

    /** @param array<string,mixed> $product @param array<string,mixed> $config */
    public function card(array $product, array $config = []): DtoProductCard
    {
        $mapped = $this->mapped($product, $config);
        $analysis = $this->analyze($product);
        $brand = $this->brandDto($product, $mapped);
        // Decision (fix round 2, UX audit r2 #2): badges are
        // ADDITIVE, never mutually exclusive — an inquiry product
        // that is also out of stock carries both badges, and an
        // out-of-stock sale product carries out_of_stock + sale.
        // Fixed order inquiry, out_of_stock, sale, then new,
        // bestseller; the consumer may cap how many it renders,
        // the DTO never hides a true state behind another one.
        $badges = [];
        if ($analysis['price']->isInquiry) {
            $badges[] = new DtoBadge('inquiry');
        }
        if (!$analysis['in_stock']) {
            $badges[] = new DtoBadge('out_of_stock');
        }
        if ($analysis['price']->onSale) {
            $badges[] = new DtoBadge('sale');
        }
        if (!empty($product['is_new'])) {
            $badges[] = new DtoBadge('new');
        }
        if (!empty($product['is_bestseller'])) {
            $badges[] = new DtoBadge('bestseller');
        }
        $shortName = trim((string) ($product['short_name'] ?? ''));
        $ratingCount = max(0, (int) ($product['rating_count'] ?? 0));
        $ratingAvg = $ratingCount > 0 && isset($product['rating_avg'])
            ? round((float) $product['rating_avg'], 2) : null;
        return new DtoProductCard(
            (int) ($product['id'] ?? 0),
            (string) ($product['slug'] ?? ''),
            (string) ($product['url'] ?? ''),
            (string) ($product['title'] ?? ''),
            '' !== $shortName ? $shortName : null,
            $this->type($product),
            $brand,
            $analysis['price'],
            $analysis['in_stock'],
            $analysis['purchasable'],
            DtoImage::fromRow(is_array($product['image'] ?? null) ? $product['image'] : null,
                (string) ($product['title'] ?? '')),
            $mapped['colors'],
            $ratingAvg,
            $ratingCount,
            $badges
        );
    }

    /** @param array<string,mixed> $product @param array<string,mixed> $config */
    public function summary(array $product, array $config = []): DtoProductSummary
    {
        return DtoProductSummary::fromCard($this->card($product, $config));
    }

    /**
     * @param array<string,mixed> $product
     * @param array<string,mixed> $config
     * @param list<DtoProductCard> $related
     */
    public function detail(array $product, array $config = [], array $related = []): DtoProductDetail
    {
        $mapped = $this->mapped($product, $config);
        $inquiry = $this->analyze($product)['price']->isInquiry;
        $variations = [];
        foreach ($this->variations($product) as $v) {
            $price = $inquiry ? DtoPrice::inquiry()
                : new DtoPrice($v['price'], $v['regular_price']);
            $variations[] = [
                'id' => $v['id'], 'attributes' => $v['attributes'],
                'price' => $price, 'in_stock' => $v['in_stock'],
                'purchasable' => !$price->isInquiry && $v['in_stock'] && $v['purchasable'],
                'image' => null !== $v['image'] ? DtoImage::fromRow($v['image']) : null,
            ];
        }
        $gallery = [];
        foreach ((array) ($product['gallery'] ?? []) as $row) {
            if (is_array($row) && '' !== trim((string) ($row['src'] ?? ''))) {
                $gallery[] = DtoImage::fromRow($row, (string) ($product['title'] ?? ''));
            }
        }
        if ([] === $gallery && is_array($product['image'] ?? null)
            && '' !== trim((string) ($product['image']['src'] ?? ''))) {
            $gallery[] = DtoImage::fromRow($product['image'], (string) ($product['title'] ?? ''));
        }
        $warranty = trim((string) ($product['warranty'] ?? ''));
        $included = array_values(array_filter(array_map(
            static fn ($i): string => trim((string) $i),
            (array) ($product['included_items'] ?? []))));
        $keyFeatures = [];
        foreach ((array) ($product['key_features'] ?? []) as $row) {
            if (is_array($row) && '' !== trim((string) ($row['label'] ?? ''))
                && '' !== trim((string) ($row['value'] ?? ''))) {
                $keyFeatures[] = ['label' => trim((string) $row['label']),
                    'value' => trim((string) $row['value'])];
            }
        }
        return new DtoProductDetail(
            $this->card($product, $config), $gallery, $variations, $keyFeatures,
            $mapped['spec_groups'], '' !== $warranty ? $warranty : null, $included, $related
        );
    }

    /**
     * Brand resolution shared with the index builder.
     *
     * @param array<string,mixed> $product
     * @param array<string,mixed> $mapped
     * @return array{key:?string,label:?string,source:?string,warnings:list<string>}
     */
    public function resolveBrand(array $product, array $mapped): array
    {
        $manual = is_array($product['manual_brand'] ?? null) ? $product['manual_brand'] : null;
        $brandAttr = $mapped['roles']['brand'] ?? null;
        return $this->brands->resolve(
            $manual,
            is_array($product['brand_terms'] ?? null) ? $product['brand_terms'] : [],
            is_array($brandAttr) && is_array($brandAttr['terms'] ?? null) ? $brandAttr['terms'] : [],
            (string) ($product['title'] ?? '')
        );
    }

    /** @param array<string,mixed> $product @param array<string,mixed> $config @return array<string,mixed> */
    public function mapped(array $product, array $config): array
    {
        $id = (int) ($product['id'] ?? 0);
        return $this->mapper->map(
            is_array($product['attributes'] ?? null) ? $product['attributes'] : [],
            $config,
            $this->decoder->decodeColors($product['colors_meta'] ?? null, $id),
            $this->decoder->decodeSpecs($product['specs_meta'] ?? null, $id)
        );
    }

    /** @param array<string,mixed> $product @param array<string,mixed> $mapped */
    private function brandDto(array $product, array $mapped): ?DtoBrand
    {
        $resolved = $this->resolveBrand($product, $mapped);
        if (null === $resolved['key'] || null === $resolved['source']
            || 'ambiguous' === $resolved['source']) {
            return null; // ambiguous is index-only (00/04 §7)
        }
        return new DtoBrand($resolved['key'], (string) $resolved['label'], $resolved['source']);
    }

    /**
     * Normalized variations with typed prices/stock.
     *
     * @param array<string,mixed> $product
     * @return list<array{id:int,price:?int,regular_price:?int,in_stock:bool,purchasable:bool,attributes:list<array{key:string,label:string,value:string}>,image:?array}>
     */
    public function variations(array $product): array
    {
        $out = [];
        foreach ((array) ($product['variations'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $attrs = [];
            foreach ((array) ($row['attributes'] ?? []) as $attr) {
                if (is_array($attr)) {
                    $attrs[] = ['key' => (string) ($attr['key'] ?? ''),
                        'label' => (string) ($attr['label'] ?? $attr['key'] ?? ''),
                        'value' => (string) ($attr['value'] ?? '')];
                }
            }
            $status = $this->stockStatus((string) ($row['stock_status'] ?? 'instock'));
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'price' => $this->intOrNull($row['price'] ?? null),
                'regular_price' => $this->intOrNull($row['regular_price'] ?? null),
                'in_stock' => 'outofstock' !== $status,
                'purchasable' => (bool) ($row['purchasable'] ?? true),
                'attributes' => $attrs,
                'image' => is_array($row['image'] ?? null) ? $row['image'] : null,
            ];
        }
        return $out;
    }

    /** @param array<string,mixed> $product @return 'simple'|'variable'|'grouped'|'external' */
    private function type(array $product): string
    {
        $type = (string) ($product['type'] ?? 'simple');
        return in_array($type, ['simple', 'variable', 'grouped', 'external'], true) ? $type : 'simple';
    }

    private function stockStatus(string $status): string
    {
        return in_array($status, ['instock', 'outofstock', 'onbackorder'], true) ? $status : 'instock';
    }

    private function intOrNull(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            return (int) round((float) $value);
        }
        return null;
    }
}
