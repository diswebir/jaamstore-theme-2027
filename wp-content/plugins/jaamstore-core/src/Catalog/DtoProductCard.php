<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * ProductCardDTO — governing shape 00/04 §4, no local fields.
 * colors: list<{key,label,hex}>; rating: {avg:?float,count:int}.
 */
final class DtoProductCard
{
    /**
     * @param 'simple'|'variable'|'grouped'|'external' $type
     * @param list<array{key:string,label:string,hex:string}> $colors
     * @param list<DtoBadge> $badges
     */
    public function __construct(
        public readonly int $id,
        public readonly string $slug,
        public readonly string $url,
        public readonly string $title,
        public readonly ?string $shortName,
        public readonly string $type,
        public readonly ?DtoBrand $brand,
        public readonly DtoPrice $price,
        public readonly bool $inStock,
        public readonly bool $purchasable,
        public readonly DtoImage $image,
        public readonly array $colors,
        public readonly ?float $ratingAvg,
        public readonly int $ratingCount,
        public readonly array $badges,
    ) {
    }

    /** @return array<string,mixed> exact §4 card shape */
    public function toArray(): array
    {
        return [
            'id' => $this->id, 'slug' => $this->slug, 'url' => $this->url,
            'title' => $this->title, 'short_name' => $this->shortName,
            'type' => $this->type,
            'brand' => $this->brand?->toArray(),
            'price' => $this->price->toArray(),
            'in_stock' => $this->inStock, 'purchasable' => $this->purchasable,
            'image' => $this->image->toArray(),
            'colors' => array_values($this->colors),
            'rating' => ['avg' => $this->ratingAvg, 'count' => max(0, $this->ratingCount)],
            'badges' => array_map(static fn (DtoBadge $b): array => $b->toArray(), $this->badges),
        ];
    }
}
