<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/** ProductSummaryDTO (context=search only) — governing shape 00/04 §4. */
final class DtoProductSummary
{
    public function __construct(
        public readonly int $id,
        public readonly string $slug,
        public readonly string $url,
        public readonly string $title,
        public readonly ?string $shortName,
        public readonly ?DtoBrand $brand,
        public readonly DtoPrice $price,
        public readonly bool $inStock,
        public readonly DtoImage $image,
    ) {
    }

    public static function fromCard(DtoProductCard $card): self
    {
        return new self($card->id, $card->slug, $card->url, $card->title,
            $card->shortName, $card->brand, $card->price, $card->inStock, $card->image);
    }

    /** @return array<string,mixed> exact §4 summary shape */
    public function toArray(): array
    {
        return [
            'id' => $this->id, 'slug' => $this->slug, 'url' => $this->url,
            'title' => $this->title, 'short_name' => $this->shortName,
            'brand' => $this->brand?->toArray(),
            'price' => $this->price->toArray(),
            'in_stock' => $this->inStock,
            'image' => $this->image->toArray(),
        ];
    }
}
