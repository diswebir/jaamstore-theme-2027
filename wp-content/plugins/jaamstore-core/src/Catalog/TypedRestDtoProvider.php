<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/RestDtoProvider.php';
require_once __DIR__ . '/DtoBrand.php';
require_once __DIR__ . '/DtoCategory.php';
require_once __DIR__ . '/DtoProductCard.php';
require_once __DIR__ . '/DtoProductSummary.php';

/**
 * Typed DTO supply seam (fix round 2, architect A5): DTO
 * objects cross the provider boundary; serialization to the
 * governing array shape happens only at the endpoint egress
 * (where the inquiry-price guard re-asserts on the array as
 * defense in depth). The legacy RestDtoProvider array
 * methods remain as adapters over these.
 */
interface TypedRestDtoProvider extends RestDtoProvider
{
    /**
     * @param list<int> $ids
     * @return array<int, DtoProductSummary> id => DTO
     */
    public function summariesTyped(array $ids): array;

    /**
     * @param list<int> $ids
     * @return array<int, DtoProductCard> id => DTO
     */
    public function cardsTyped(array $ids): array;

    /**
     * @param list<array{id:int,label:string,count:int}> $matched
     * @return list<DtoCategory>
     */
    public function categorySuggestionsTyped(array $matched): array;

    /**
     * @param list<array{key:string,label:string,count:int,source:?string}> $matched
     * @return list<DtoBrand>
     */
    public function brandSuggestionsTyped(array $matched): array;
}
