<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * ProductDetailDTO = card + governing extras (00/04 §4).
 * variations: list<{id,attributes:list<{key,label,value}>,price,
 * in_stock,purchasable,image:?ImageDTO}> — an inquiry product's
 * variations carry is_inquiry=true and purchasable=false.
 * spec_groups: list<{title,rows:list<{label,value}>}>.
 */
final class DtoProductDetail
{
    /**
     * @param list<DtoImage> $gallery
     * @param list<array{id:int,attributes:list<array{key:string,label:string,value:string}>,price:DtoPrice,in_stock:bool,purchasable:bool,image:?DtoImage}> $variations
     * @param list<array{label:string,value:string}> $keyFeatures
     * @param list<array{title:string,rows:list<array{label:string,value:string}>}> $specGroups
     * @param list<string> $includedItems
     * @param list<DtoProductCard> $related
     */
    public function __construct(
        public readonly DtoProductCard $card,
        public readonly array $gallery,
        public readonly array $variations,
        public readonly array $keyFeatures,
        public readonly array $specGroups,
        public readonly ?string $warranty,
        public readonly array $includedItems,
        public readonly array $related,
    ) {
    }

    /** @return array<string,mixed> exact §4 detail shape */
    public function toArray(): array
    {
        return array_merge($this->card->toArray(), [
            'gallery' => array_map(static fn (DtoImage $i): array => $i->toArray(), $this->gallery),
            'variations' => array_map(static fn (array $v): array => [
                'id' => $v['id'], 'attributes' => array_values($v['attributes']),
                'price' => $v['price']->toArray(),
                'in_stock' => $v['in_stock'], 'purchasable' => $v['purchasable'],
                'image' => $v['image']?->toArray(),
            ], $this->variations),
            'key_features' => array_values($this->keyFeatures),
            'spec_groups' => array_values($this->specGroups),
            'warranty' => $this->warranty,
            'included_items' => array_values($this->includedItems),
            'related' => array_map(static fn (DtoProductCard $c): array => $c->toArray(), $this->related),
        ]);
    }
}
