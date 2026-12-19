<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: named hook manifest + registration
 * + request-state invalidation. Extracted verbatim at phase-4
 * fix round 1 (ADR-027 growth cap: the guard was 582 lines =
 * baseline 530 +52, over the +50 cap; baseline NOT raised).
 * Private state ($registered, caches) stays on the using class.
 */
trait PriceGuardHookManifest
{
    /**
     * Named hook manifest (T34 probe + integrator wiring).
     * Response rewrites at PHP_INT_MAX (S3): no ordinary
     * extension priority can re-add a scrubbed price.
     *
     * @return array<int,array{hook:string,type:string,
     *     priority:int,args:int,callback:string}>
     */
    public static function hookManifest(): array
    {
        $rows = [
            // Fix round 3 (audit T1): pre-query price-oracle
            // interceptor for Store product lists (below).
            ['rest_pre_dispatch', 'filter', PHP_INT_MAX, 3,
                'guardRestPreDispatch'],
            ['posts_clauses', 'filter', PHP_INT_MAX, 2,
                'guardStorePriceOracleClauses'],
            // Fix round 4 (U2): classic archive price oracle.
            ['pre_get_posts', 'action', PHP_INT_MAX, 1,
                'guardClassicPriceOracle'],
            // Fix round 5 (V1/V2): classic HTML/JSON-LD/
            // variation price + widget/shortcode oracles.
            ['woocommerce_get_price_html', 'filter',
                PHP_INT_MAX, 2, 'guardClassicPriceHtml'],
            ['woocommerce_structured_data_product', 'filter',
                PHP_INT_MAX, 2, 'guardStructuredDataProduct'],
            ['woocommerce_available_variation', 'filter',
                PHP_INT_MAX, 3, 'guardAvailableVariation'],
            ['woocommerce_is_purchasable', 'filter',
                PHP_INT_MAX, 2, 'guardClassicPurchasable'],
            ['woocommerce_variation_is_purchasable', 'filter',
                PHP_INT_MAX, 2, 'guardClassicPurchasable'],
            ['woocommerce_product_is_on_sale', 'filter',
                PHP_INT_MAX, 2, 'guardClassicOnSale'],
            ['woocommerce_price_filter_sql', 'filter',
                PHP_INT_MAX, 3, 'guardPriceFilterSql'],
            ['woocommerce_shortcode_products_query', 'filter',
                PHP_INT_MAX, 3, 'guardShortcodeProductsQuery'],
            ['woocommerce_products_widget_query_args', 'filter',
                PHP_INT_MAX, 1, 'guardProductsWidgetQuery'],
            // Fix round 10 (audit10): core fields filter
            // (`rest_filter_response_fields`, priority 10)
            // strips `id` under `_fields=prices`, leaving an
            // id-less price node the PHP_INT_MAX pass cannot
            // attribute. Scrub once before it on the full
            // id-bearing node; `_fields` only removes keys,
            // so the subset stays safe, scrub is idempotent,
            // and the PHP_INT_MAX pass still catches anything
            // a later filter re-adds.
            ['rest_post_dispatch', 'filter', 9, 3,
                'guardRestPostDispatch'],
            ['rest_post_dispatch', 'filter', PHP_INT_MAX, 3,
                'guardRestPostDispatch'],
            ['woocommerce_add_to_cart_validation', 'filter',
                PHP_INT_MAX, 6, 'guardAddToCart'],
            ['woocommerce_store_api_validate_add_to_cart',
                'action', PHP_INT_MAX, 2,
                'guardStoreValidateAddToCart'],
            ['woocommerce_cart_item_is_purchasable', 'filter',
                PHP_INT_MAX, 4, 'guardCartItemIsPurchasable'],
            ['woocommerce_cart_loaded_from_session', 'action',
                PHP_INT_MAX, 1, 'guardCartLoaded'],
            ['woocommerce_store_api_cart_errors', 'action',
                PHP_INT_MAX, 2, 'guardCartErrors'],
            ['woocommerce_rest_prepare_product_object',
                'filter', PHP_INT_MAX, 3, 'guardWcPrepare'],
            ['woocommerce_rest_prepare_product_variation_object',
                'filter', PHP_INT_MAX, 3, 'guardWcPrepare'],
            // R9: wc/v1 (and v2) prepare, same scrub.
            ['woocommerce_rest_prepare_product',
                'filter', PHP_INT_MAX, 3, 'guardWcPrepare'],
            ['woocommerce_rest_product_object_query', 'filter',
                PHP_INT_MAX, 2, 'guardWcQuery'],
            ['woocommerce_rest_product_variation_object_query',
                'filter', PHP_INT_MAX, 2, 'guardWcQuery'],
            // R2: core wp/v2 product/variation/search.
            ['rest_prepare_product', 'filter', PHP_INT_MAX, 3,
                'guardCorePrepare'],
            ['rest_prepare_product_variation', 'filter',
                PHP_INT_MAX, 3, 'guardCorePrepare'],
            ['rest_prepare_search_result', 'filter',
                PHP_INT_MAX, 3, 'guardSearchPrepare'],
            ['rest_product_query', 'filter', PHP_INT_MAX, 2,
                'guardWcQuery'],
            ['rest_product_variation_query', 'filter',
                PHP_INT_MAX, 2, 'guardWcQuery'],
            ['rest_post_search_query', 'filter', PHP_INT_MAX,
                2, 'guardWcQuery'],
            ['oembed_response_data', 'filter', PHP_INT_MAX, 4,
                'guardOembed'],
            ['pre_get_posts', 'action', PHP_INT_MAX, 1,
                'guardFeedQuery'],
            ['the_content_feed', 'filter', PHP_INT_MAX, 2,
                'guardFeedContent'],
            ['the_excerpt_rss', 'filter', PHP_INT_MAX, 1,
                'guardFeedContent'],
            ['the_title_rss', 'filter', PHP_INT_MAX, 1,
                'guardFeedContent'],
            ['comment_text_rss', 'filter', PHP_INT_MAX, 2,
                'guardCommentFeedContent'],
            // R3: content:encoded (RSS2/Atom) prints
            // comment_text(), REST comments render through
            // get_comment_text(); both carry the same guard.
            ['comment_text', 'filter', PHP_INT_MAX, 2,
                'guardCommentFeedContent'],
            ['get_comment_text', 'filter', PHP_INT_MAX, 2,
                'guardCommentFeedContent'],
            ['transition_post_status', 'action', 10, 3,
                'invalidateStateCache'],
            ['added_post_meta', 'action', 10, 4,
                'invalidateStateCacheOnMeta'],
            ['updated_post_meta', 'action', 10, 4,
                'invalidateStateCacheOnMeta'],
            ['deleted_post_meta', 'action', 10, 4,
                'invalidateStateCacheOnMeta'],
            ['set_object_terms', 'action', 10, 6,
                'invalidateStateCacheOnTerms'],
        ];
        return array_map(static fn (array $r): array => [
            'hook' => $r[0], 'type' => $r[1],
            'priority' => $r[2], 'args' => $r[3],
            'callback' => $r[4],
        ], $rows);
    }

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered
            || !function_exists('add_filter')) {
            return;
        }
        self::$registered = true;
        foreach (self::hookManifest() as $row) {
            $fn = 'action' === $row['type']
                ? 'add_action' : 'add_filter';
            $fn($row['hook'], [self::class, $row['callback']],
                $row['priority'], $row['args']);
        }
    }

    /** Test/probe isolation; production never calls this. */
    public static function resetRequestState(): void
    {
        self::$stateCache = [];
        self::$resolving = [];
        self::$removedTitles = [];
        self::$priceOracleArmed = [];
        self::$classicOracleArmed = [];
    }

    /** Status change (incl. batch sub-request): drop memo. */
    public static function invalidateStateCache(
        mixed $newStatus = null, mixed $oldStatus = null,
        mixed $post = null
    ): void {
        self::$stateCache = [];
    }

    public static function invalidateStateCacheOnMeta(
        mixed $metaId = null, mixed $objectId = null,
        mixed $metaKey = null, mixed $metaValue = null
    ): void {
        if (in_array((string) $metaKey,
            ['_jaam_price_mode', '_visibility', '_children'], true)) {
            self::$stateCache = [];
        }
    }

    public static function invalidateStateCacheOnTerms(
        mixed $objectId = null, mixed $terms = null,
        mixed $ttIds = null, mixed $taxonomy = null,
        mixed $append = null, mixed $oldTtIds = null
    ): void {
        if (in_array((string) $taxonomy,
            ['product_visibility', 'product_type'], true)) {
            self::$stateCache = [];
        }
    }
}
