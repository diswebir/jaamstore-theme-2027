<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Product source seam: everything the index/DTO layer reads,
 * normalized once. The Woo implementation is IndexWooSource;
 * tests use plain arrays through a fake.
 *
 * Product array shape:
 * {id,slug,url,title,short_name,type:simple|variable|grouped|external,
 *  status,visibility:visible|catalog|search|hidden,sku,
 *  price:?int,regular_price:?int,stock_status,inquiry:bool,
 *  purchasable?:bool,image:?{src,srcset,alt,is_fallback},
 *  gallery:list<image>,rating_avg:?float,rating_count:int,total_sales:int,
 *  date_created_gmt,date_modified_gmt (Y-m-d H:i:s),
 *  categories:list<{id,slug,name,ancestors:list<{id,slug,name}>}>,
 *  attributes:list<{slug,name,taxonomy,terms:list<{slug,name,term_id,term_order}>}>,
 *  brand_terms:list<term>,manual_brand:?{term_id,slug,name,valid},
 *  colors_meta:mixed (raw _jaam_colors),specs_meta:mixed (raw _jaam_custom_specs),
 *  warranty:string,included_items:list<string>,
 *  key_features:list<{label,value}>,is_new?:bool,is_bestseller?:bool,
 *  variations:list<{id,price,regular_price,stock_status,purchasable,
 *    attributes:list<{key,label,value}>,image:?image}>}
 * Prices are integer Toman or null; never 0-as-unknown.
 */
interface IndexSource
{
    /** @return array<string,mixed>|null null when the product does not exist */
    public function product(int $productId): ?array;

    /**
     * Published product ids after $cursor, ascending (backfill).
     *
     * @return list<int>
     */
    public function publishedIdsAfter(int $cursor, int $limit): array;

    public function publishedCount(): int;

    /** Parent product id for a variation id, or the id itself. */
    public function parentId(int $productId): int;

    /**
     * Product ids carrying a term (term-change hooks); empty when
     * unknown, which makes the caller schedule a backfill.
     * $limit > 0 caps at exactly $limit ids (probe limit+1 to
     * detect overflow); $limit <= 0 returns all ids.
     *
     * @return list<int>
     */
    public function productIdsForTerm(string $taxonomy, int $termId, int $limit = 500): array;
}
