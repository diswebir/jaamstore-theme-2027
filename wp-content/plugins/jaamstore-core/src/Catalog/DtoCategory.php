<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/** CategoryDTO — governing shape 00/04 §4. */
final class DtoCategory
{
    /** @param list<DtoCategory> $children */
    public function __construct(
        public readonly int $id,
        public readonly string $slug,
        public readonly string $url,
        public readonly string $name,
        public readonly int $count = 0,
        public readonly ?string $imageKey = null,
        public readonly array $children = [],
    ) {
    }

    /** @return array<string,mixed> exact §4 category shape */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'url' => $this->url,
            'name' => $this->name,
            'count' => max(0, $this->count),
            'image_key' => $this->imageKey,
            'children' => array_map(
                static fn (DtoCategory $c): array => $c->toArray(),
                $this->children),
        ];
    }
}
