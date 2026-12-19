<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Variation state machine (JS-P5-T20, plan 05/04 §2.2 + §2.7).
 *
 * One truth for price/stock/buy-button on the single-product page:
 * the server builds it, the client (variation-picker.js) mirrors the
 * same pure rules over the bounded JSON payload. Inquiry is a hard
 * wall here, not a rendering choice: an inquiry product's variation
 * prices are nulled in the constructor, so no state, payload or
 * offers sample can ever leak a stored Woo price or enable buying.
 *
 * Groups:     list<{key,label,options:list<{value,label}>}>
 * Variations: list<{id,attributes:array<string,string> ('' = any),
 *   price:?int,regular_price:?int,in_stock:bool,purchasable:bool,
 *   enabled:bool,sku:string,image:?array{src,alt}}>
 * Money is integer Toman (00/04). Caps §2.6: 4 groups, 24 options
 * per group, 200 variations in the client payload.
 */
final class VariationStateService
{
    public const MAX_GROUPS = 4;
    public const MAX_OPTIONS = 24;
    public const MAX_PAYLOAD_VARIATIONS = 200;
    public const MAX_OFFERS_SAMPLE = 50;

    /** @var list<array{key:string,label:string,options:list<array{value:string,label:string}>}> */
    private array $groups = [];
    /** @var list<array<string,mixed>> */
    private array $variations = [];

    /**
     * @param list<array<string,mixed>> $groups
     * @param list<array<string,mixed>> $variations
     */
    public function __construct(array $groups, array $variations, private bool $inquiry = false)
    {
        foreach (array_slice($groups, 0, self::MAX_GROUPS) as $group) {
            $key = trim((string) ($group['key'] ?? ''));
            if ('' === $key) {
                continue;
            }
            $options = [];
            foreach ((array) ($group['options'] ?? []) as $option) {
                $value = is_array($option) ? (string) ($option['value'] ?? '') : (string) $option;
                if ('' === $value || isset($options[$value])) {
                    continue;
                }
                $options[$value] = ['value' => $value,
                    'label' => is_array($option) && '' !== trim((string) ($option['label'] ?? ''))
                        ? trim((string) $option['label']) : $value];
                if (count($options) >= self::MAX_OPTIONS) {
                    break;
                }
            }
            if ([] !== $options) {
                $this->groups[] = ['key' => $key,
                    'label' => trim((string) ($group['label'] ?? '')) ?: $key,
                    'options' => array_values($options)];
            }
        }
        foreach ($variations as $v) {
            if (!is_array($v) || (int) ($v['id'] ?? 0) <= 0) {
                continue;
            }
            $price = $this->money($v['price'] ?? null);
            $regular = $this->money($v['regular_price'] ?? null);
            $this->variations[] = [
                'id' => (int) $v['id'],
                'attributes' => $this->attributes((array) ($v['attributes'] ?? [])),
                // Inquiry wall: stored prices die here.
                'price' => $this->inquiry ? null : $price,
                'regular_price' => $this->inquiry ? null : $regular,
                'in_stock' => (bool) ($v['in_stock'] ?? false),
                'purchasable' => !$this->inquiry && (bool) ($v['purchasable'] ?? false),
                'enabled' => (bool) ($v['enabled'] ?? true),
                'sku' => trim((string) ($v['sku'] ?? '')),
                'qty_min' => max(1, (int) ($v['qty_min'] ?? 1)),
                'qty_max' => isset($v['qty_max']) && (int) $v['qty_max'] > 0
                    ? (int) $v['qty_max'] : null,
                'image' => is_array($v['image'] ?? null)
                    && '' !== trim((string) ($v['image']['src'] ?? ''))
                    ? ['src' => (string) $v['image']['src'],
                        'alt' => (string) ($v['image']['alt'] ?? '')] : null,
            ];
        }
    }

    public function isInquiry(): bool
    {
        return $this->inquiry;
    }

    /** @return list<array{key:string,label:string,options:list<array{value:string,label:string}>}> */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * Validate a raw selection (URL or client) against the groups.
     * Unknown group/value pairs are dropped and reported, never
     * silently honoured.
     *
     * @param array<string,mixed> $raw
     * @return array{selection:array<string,string>,invalid:bool}
     */
    public function validateSelection(array $raw): array
    {
        $selection = [];
        $invalid = false;
        foreach ($raw as $key => $value) {
            $key = (string) $key;
            $value = is_scalar($value) ? (string) $value : '';
            $group = $this->group($key);
            if (null === $group || '' === $value) {
                $invalid = true;
                continue;
            }
            if (!in_array($value, array_column($group['options'], 'value'), true)) {
                $invalid = true;
                continue;
            }
            $selection[$key] = $value;
        }
        return ['selection' => $selection, 'invalid' => $invalid];
    }

    /**
     * Initial selection §2.2: a validated URL selection wins; else
     * only Woo's explicit default attributes, and only when that
     * exact combination is matched (in stock + priced). No guessing.
     *
     * @param array<string,mixed> $urlSelection
     * @param array<string,mixed> $defaultAttributes
     * @return array{selection:array<string,string>,invalid_url:bool,source:string}
     */
    public function initialSelection(array $urlSelection, array $defaultAttributes): array
    {
        $url = $this->validateSelection($urlSelection);
        if ([] !== $url['selection']) {
            if ('invalid' === $this->state($url['selection'])['status']) {
                return ['selection' => [], 'invalid_url' => true, 'source' => 'none'];
            }
            return ['selection' => $url['selection'],
                'invalid_url' => $url['invalid'], 'source' => 'url'];
        }
        $default = $this->validateSelection($defaultAttributes)['selection'];
        if ([] !== $default && count($default) === count($this->groups)
            && 'matched' === $this->state($default)['status']) {
            return ['selection' => $default, 'invalid_url' => $url['invalid'],
                'source' => 'default'];
        }
        return ['selection' => [], 'invalid_url' => $url['invalid'], 'source' => 'none'];
    }

    /**
     * The state machine §2.2.
     *
     * @param array<string,string> $selection validated selection
     * @return array{status:string,selection:array<string,string>,
     *   variation_id:?int,price_toman:?int,regular_price_toman:?int,
     *   price_min:?int,price_max:?int,in_stock:bool,can_buy:bool,
     *   reason:?string,sku:?string,image:?array,first_incomplete:?string}
     */
    public function state(array $selection): array
    {
        $selection = $this->validateSelection($selection)['selection'];
        $base = ['selection' => $selection, 'variation_id' => null,
            'price_toman' => null, 'regular_price_toman' => null,
            'price_min' => null, 'price_max' => null, 'in_stock' => false,
            'can_buy' => false, 'reason' => null, 'sku' => null,
            'qty_min' => 1, 'qty_max' => null,
            'image' => null, 'first_incomplete' => $this->firstIncomplete($selection)];
        if ($this->inquiry) {
            return ['status' => 'inquiry'] + $base;
        }
        $compatible = $this->compatible($selection);
        if ([] === $compatible) {
            return ['status' => 'invalid', 'reason' => 'no_variation'] + $base;
        }
        if (count($selection) < count($this->groups)) {
            [$min, $max] = $this->priceRange($compatible);
            return ['status' => [] === $selection ? 'none' : 'partial',
                'price_min' => $min, 'price_max' => $max,
                'in_stock' => [] !== array_filter($compatible,
                    static fn (array $v): bool => $v['enabled'] && $v['in_stock']),
            ] + $base;
        }
        $chosen = $this->choose($compatible);
        $buyable = $chosen['enabled'] && $chosen['purchasable']
            && $chosen['in_stock'] && null !== $chosen['price'];
        $reason = null;
        if (!$buyable) {
            $reason = !$chosen['enabled'] ? 'disabled'
                : (null === $chosen['price'] ? 'no_price'
                : (!$chosen['in_stock'] ? 'out_of_stock' : 'not_purchasable'));
        }
        return ['status' => $buyable ? 'matched' : 'unavailable',
            'variation_id' => $chosen['id'],
            'price_toman' => $chosen['price'],
            'regular_price_toman' => $chosen['regular_price'],
            'price_min' => $chosen['price'], 'price_max' => $chosen['price'],
            'in_stock' => $chosen['in_stock'], 'can_buy' => $buyable,
            'reason' => $reason, 'sku' => '' !== $chosen['sku'] ? $chosen['sku'] : null,
            'qty_min' => $chosen['qty_min'], 'qty_max' => $chosen['qty_max'],
            'image' => $chosen['image']] + $base;
    }

    /**
     * Per-option state against the other groups' selection §2.2:
     * selected | available | unavailable (clickable, labelled) |
     * incompatible (not clickable).
     *
     * @param array<string,string> $selection
     * @return array<string,array<string,string>> group => value => state
     */
    public function optionStates(array $selection): array
    {
        $selection = $this->validateSelection($selection)['selection'];
        $out = [];
        foreach ($this->groups as $group) {
            foreach ($group['options'] as $option) {
                if (($selection[$group['key']] ?? null) === $option['value']) {
                    $out[$group['key']][$option['value']] = 'selected';
                    continue;
                }
                $trial = $selection;
                $trial[$group['key']] = $option['value'];
                $compatible = $this->compatible($trial);
                if ([] === $compatible) {
                    $out[$group['key']][$option['value']] = 'incompatible';
                    continue;
                }
                $buyable = array_filter($compatible, static fn (array $v): bool =>
                    $v['enabled'] && $v['purchasable'] && $v['in_stock']
                    && null !== $v['price']);
                $out[$group['key']][$option['value']] =
                    [] !== $buyable && !$this->inquiry ? 'available' : 'unavailable';
            }
        }
        return $out;
    }

    /**
     * Bounded client payload §2.2/§2.6. Over the cap the payload is
     * empty and truncated=true: the client falls back to server
     * resolution (option links), never a heavy JSON island.
     *
     * @return array<string,mixed>
     */
    public function payload(): array
    {
        $truncated = count($this->variations) > self::MAX_PAYLOAD_VARIATIONS;
        return [
            'inquiry' => $this->inquiry,
            'truncated' => $truncated,
            'groups' => $this->groups,
            'variations' => $truncated ? [] : array_map(
                static fn (array $v): array => [
                    'id' => $v['id'], 'attributes' => $v['attributes'],
                    'price_toman' => $v['price'],
                    'regular_price_toman' => $v['regular_price'],
                    'in_stock' => $v['in_stock'],
                    'purchasable' => $v['purchasable'],
                    'enabled' => $v['enabled'], 'sku' => $v['sku'],
                    'qty_min' => $v['qty_min'], 'qty_max' => $v['qty_max'],
                    'image' => $v['image'],
                ], $this->variations),
        ];
    }

    /**
     * Offers data §2.7 (printed by phase 8, owned here): priced
     * variations only, inquiry never; offerCount is the real
     * eligible count, the sample (max 50) always contains both
     * bounds and is price-ascending.
     *
     * @return array{offers:list<array{price_toman:int,availability:string,url:string,variation_id:int}>,
     *   offer_count:int,low_price:?int,high_price:?int,availability:?string}
     */
    public function offers(string $parentUrl): array
    {
        $empty = ['offers' => [], 'offer_count' => 0, 'low_price' => null,
            'high_price' => null, 'availability' => null];
        if ($this->inquiry) {
            return $empty;
        }
        $eligible = array_values(array_filter($this->variations,
            static fn (array $v): bool => $v['enabled'] && null !== $v['price']));
        if ([] === $eligible) {
            return $empty;
        }
        $buyable = array_values(array_filter($eligible, static fn (array $v): bool =>
            $v['purchasable'] && $v['in_stock']));
        $unavailable = array_values(array_filter($eligible,
            static fn (array $v): bool => !($v['purchasable'] && $v['in_stock'])));
        $sort = static function (array $rows): array {
            usort($rows, static fn (array $a, array $b): int =>
                [$a['price'], $a['id']] <=> [$b['price'], $b['id']]);
            return $rows;
        };
        $buyable = $sort($buyable);
        $unavailable = $sort($unavailable);
        $boundsPool = [] !== $buyable ? $buyable : $unavailable;
        $sample = [];
        $add = static function (array $v) use (&$sample): void {
            $sample[$v['id']] = $v;
        };
        $add($boundsPool[0]);
        $add($boundsPool[count($boundsPool) - 1]);
        foreach ([...$buyable, ...$unavailable] as $v) {
            if (count($sample) >= self::MAX_OFFERS_SAMPLE) {
                break;
            }
            $add($v);
        }
        $sample = $sort(array_values($sample));
        return [
            'offers' => array_map(static fn (array $v): array => [
                'price_toman' => $v['price'],
                'availability' => $v['purchasable'] && $v['in_stock']
                    ? 'InStock' : 'OutOfStock',
                'url' => $parentUrl, 'variation_id' => $v['id'],
            ], $sample),
            'offer_count' => count($eligible),
            'low_price' => $boundsPool[0]['price'],
            'high_price' => $boundsPool[count($boundsPool) - 1]['price'],
            'availability' => [] !== $buyable ? 'InStock' : 'OutOfStock',
        ];
    }

    /**
     * Offers for simple/grouped products §2.7: each priced child is
     * its own Offer with the child's URL; inquiry/priceless children
     * are excluded. Same sample rule as variations.
     *
     * @param list<array{id:int,price:?int,in_stock:bool,purchasable:bool,url:string,inquiry?:bool}> $children
     * @return array<string,mixed>
     */
    public static function offersForChildren(array $children): array
    {
        $rows = [];
        foreach ($children as $child) {
            $price = !empty($child['inquiry']) ? null
                : (isset($child['price']) && is_numeric($child['price'])
                    && (int) $child['price'] > 0 ? (int) $child['price'] : null);
            if (null === $price) {
                continue;
            }
            $rows[] = ['id' => (int) $child['id'], 'price' => $price,
                'regular_price' => null, 'attributes' => [],
                'in_stock' => (bool) ($child['in_stock'] ?? false),
                'purchasable' => (bool) ($child['purchasable'] ?? false),
                'enabled' => true, 'sku' => '', 'image' => null,
                'url' => (string) ($child['url'] ?? '')];
        }
        $service = new self([], $rows, false);
        $offers = $service->offers('');
        $urls = array_column($rows, 'url', 'id');
        foreach ($offers['offers'] as &$offer) {
            $offer['url'] = $urls[$offer['variation_id']] ?? '';
        }
        return $offers;
    }

    /**
     * Build from a live WC_Product (variable). Inquiry = parent
     * _jaam_price_mode=inquiry (same source as IndexWooSource).
     * Returns null for non-variable / missing Woo.
     */
    public static function fromProduct(object $product): ?self
    {
        if (!method_exists($product, 'get_type')
            || 'variable' !== (string) $product->get_type()
            || !function_exists('wc_get_product')) {
            return null;
        }
        $id = (int) $product->get_id();
        $inquiry = function_exists('get_post_meta')
            && 'inquiry' === (string) get_post_meta($id, '_jaam_price_mode', true);
        $groups = [];
        if (method_exists($product, 'get_variation_attributes')) {
            foreach ((array) $product->get_variation_attributes() as $taxonomy => $values) {
                $options = [];
                foreach ((array) $values as $value) {
                    $label = (string) $value;
                    if (function_exists('get_term_by')) {
                        $term = get_term_by('slug', (string) $value, (string) $taxonomy);
                        if (is_object($term) && isset($term->name)) {
                            $label = (string) $term->name;
                        }
                    }
                    $options[] = ['value' => (string) $value, 'label' => $label];
                }
                $groups[] = ['key' => (string) $taxonomy,
                    'label' => function_exists('wc_attribute_label')
                        ? (string) wc_attribute_label((string) $taxonomy)
                        : (string) $taxonomy,
                    'options' => $options];
            }
        }
        $variations = [];
        $children = method_exists($product, 'get_children')
            ? (array) $product->get_children() : [];
        foreach ($children as $childId) {
            $variation = wc_get_product((int) $childId);
            if (!is_object($variation)) {
                continue;
            }
            $attrs = [];
            $raw = method_exists($variation, 'get_variation_attributes')
                ? (array) $variation->get_variation_attributes() : [];
            foreach ($raw as $key => $value) {
                $taxonomy = str_starts_with((string) $key, 'attribute_')
                    ? substr((string) $key, 10) : (string) $key;
                $attrs[$taxonomy] = (string) $value; // '' = any
            }
            $imageId = method_exists($variation, 'get_image_id')
                ? (int) $variation->get_image_id() : 0;
            $image = null;
            if ($imageId > 0 && function_exists('wp_get_attachment_image_src')) {
                $src = wp_get_attachment_image_src($imageId, 'large');
                if (is_array($src) && '' !== (string) ($src[0] ?? '')) {
                    $image = ['src' => (string) $src[0], 'alt' => function_exists('get_post_meta')
                        ? (string) get_post_meta($imageId, '_wp_attachment_image_alt', true) : ''];
                }
            }
            $variations[] = [
                'id' => (int) $childId, 'attributes' => $attrs,
                'price' => method_exists($variation, 'get_price')
                    ? $variation->get_price() : null,
                'regular_price' => method_exists($variation, 'get_regular_price')
                    ? $variation->get_regular_price() : null,
                'in_stock' => method_exists($variation, 'is_in_stock')
                    && (bool) $variation->is_in_stock(),
                'purchasable' => method_exists($variation, 'is_purchasable')
                    && (bool) $variation->is_purchasable(),
                'enabled' => !method_exists($variation, 'get_status')
                    || 'publish' === (string) $variation->get_status(),
                'sku' => method_exists($variation, 'get_sku')
                    ? (string) $variation->get_sku() : '',
                ...self::qtyLimits($variation),
                'image' => $image,
            ];
        }
        return new self($groups, $variations, $inquiry);
    }

    /**
     * Woo purchase-quantity truth (phase5 fix1 #8): min/max
     * purchase quantity, sold-individually (=1) and managed
     * stock without backorders cap the max. No hardcoded cap.
     *
     * @return array{qty_min:int,qty_max:?int}
     */
    public static function qtyLimits(object $product): array
    {
        if (method_exists($product, 'is_sold_individually')
            && $product->is_sold_individually()) {
            return ['qty_min' => 1, 'qty_max' => 1];
        }
        $min = method_exists($product, 'get_min_purchase_quantity')
            ? max(1, (int) $product->get_min_purchase_quantity()) : 1;
        $max = method_exists($product, 'get_max_purchase_quantity')
            ? (int) $product->get_max_purchase_quantity() : -1;
        $max = $max > 0 ? $max : null;
        if (method_exists($product, 'managing_stock')
            && $product->managing_stock()
            && method_exists($product, 'get_stock_quantity')
            && !(method_exists($product, 'backorders_allowed')
                && $product->backorders_allowed())) {
            $stock = $product->get_stock_quantity();
            if (is_numeric($stock) && (int) $stock > 0) {
                $max = null === $max ? (int) $stock
                    : min($max, (int) $stock);
            }
        }
        if (null !== $max && $max < $min) {
            $min = $max;
        }
        return ['qty_min' => $min, 'qty_max' => $max];
    }

    /** @param array<string,mixed> $raw @return array<string,string> */
    private function attributes(array $raw): array
    {
        $out = [];
        foreach ($this->groups as $group) {
            $out[$group['key']] = isset($raw[$group['key']]) && is_scalar($raw[$group['key']])
                ? (string) $raw[$group['key']] : '';
        }
        return $out;
    }

    /** @return ?array{key:string,label:string,options:list<array{value:string,label:string}>} */
    private function group(string $key): ?array
    {
        foreach ($this->groups as $group) {
            if ($group['key'] === $key) {
                return $group;
            }
        }
        return null;
    }

    /** @param array<string,string> $selection */
    private function firstIncomplete(array $selection): ?string
    {
        foreach ($this->groups as $group) {
            if (!isset($selection[$group['key']])) {
                return $group['key'];
            }
        }
        return null;
    }

    /**
     * Variations compatible with a (partial) selection; '' attribute
     * is Woo's "any" wildcard.
     *
     * @param array<string,string> $selection
     * @return list<array<string,mixed>>
     */
    private function compatible(array $selection): array
    {
        return array_values(array_filter($this->variations,
            static function (array $v) use ($selection): bool {
                foreach ($selection as $key => $value) {
                    $attr = $v['attributes'][$key] ?? '';
                    if ('' !== $attr && $attr !== $value) {
                        return false;
                    }
                }
                return true;
            }));
    }

    /**
     * Complete-selection winner: first buyable match, else first
     * enabled match, else first match (disabled is reported, §2.2).
     *
     * @param list<array<string,mixed>> $compatible
     * @return array<string,mixed>
     */
    private function choose(array $compatible): array
    {
        foreach ($compatible as $v) {
            if ($v['enabled'] && $v['purchasable'] && $v['in_stock']
                && null !== $v['price']) {
                return $v;
            }
        }
        foreach ($compatible as $v) {
            if ($v['enabled']) {
                return $v;
            }
        }
        return $compatible[0];
    }

    /**
     * Range over compatible priced variations; in-stock priced pool
     * wins when it exists (same rule as the card, 05/02).
     *
     * @param list<array<string,mixed>> $compatible
     * @return array{0:?int,1:?int}
     */
    private function priceRange(array $compatible): array
    {
        $priced = array_filter($compatible, static fn (array $v): bool =>
            $v['enabled'] && null !== $v['price']);
        $inStock = array_filter($priced, static fn (array $v): bool => $v['in_stock']);
        $pool = [] !== $inStock ? $inStock : $priced;
        if ([] === $pool) {
            return [null, null];
        }
        $prices = array_column(array_values($pool), 'price');
        return [min($prices), max($prices)];
    }

    private function money(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if ((is_float($value) || (is_string($value) && is_numeric(trim($value))))
            && (float) $value > 0) {
            return (int) round((float) $value);
        }
        return null;
    }
}
