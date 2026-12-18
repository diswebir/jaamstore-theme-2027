<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * BrandDTO — governing shape 00/04 §4. `key` is the canonical
 * latin brand_key (never a term id/slug); `source` never carries
 * 'ambiguous' (that is an index-only value, DTO brand is null).
 * `count` = visible+catalog products of the brand from the index;
 * the adapter fills 0 and the query layer overwrites with the
 * real count (it owns the index read).
 */
final class DtoBrand
{
    /** @param 'manual'|'taxonomy'|'attribute'|'title' $source */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $source,
        public readonly int $count = 0,
    ) {
    }

    /** @return array{key:string,label:string,source:string,count:int} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label,
            'source' => $this->source, 'count' => max(0, $this->count)];
    }
}
