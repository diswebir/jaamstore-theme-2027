<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

require_once __DIR__ . '/PriceGuardRestDispatch.php';
require_once __DIR__ . '/PriceGuardClassicArchive.php';
require_once __DIR__ . '/PriceGuardStoreTransform.php';
require_once __DIR__ . '/PriceGuardNeutralise.php';
require_once __DIR__ . '/PriceGuardNodeKeys.php';
require_once __DIR__ . '/PriceGuardCartWc.php';
require_once __DIR__ . '/PriceGuardCorePrepare.php';
require_once __DIR__ . '/PriceGuardFeedTextProbe.php';

/**
 * Inquiry-price leak guard for native surfaces (JS-P3-T33 +
 * hook probe JS-P3-T34, plan 03/01 §3.11, threat model 00/05).
 *
 * The Store API route is NOT closed. There is no
 * `woocommerce_store_api_product_response` filter in pinned
 * WooCommerce 11.3.2, so Store API responses are rewritten on
 * core `rest_post_dispatch`, hard-scoped to `^/wc/store/v\d+/`
 * (that filter also fires per batch sub-request). A cart item
 * that became inquiry/non-public after being added is removed
 * on `woocommerce_cart_loaded_from_session`, before any cart
 * totals are built, and announced on
 * `woocommerce_store_api_cart_errors` (WP_Error by handle:
 * GET cart/checkout surface it in `errors[]` with 200, POST
 * checkout turns it into 409 with the corrected cart). The
 * `rest_post_dispatch` pass is the second defence: a bad item
 * still present in a cart/checkout/error/batch node is dropped
 * and every total of that cart node is neutralised, so no
 * difference or percentage coupon can reveal the price.
 *
 * Other named mechanisms: `products/collection-data`
 * `price_range` is always null; wc/v3 prepare filters scrub
 * inquiry prices for every role (incl. `price_html` and the
 * closed 11-key `meta_data` list and every price-like meta
 * key — case-insensitive, no leading underscore required,
 * cost/msrp/discount family included — except
 * `_jaam_price_mode`); wc/v3 list queries are forced to
 * public, non-hidden products for users without
 * `edit_products`, and a non-public price is scrubbed for
 * them in prepare too; oEmbed and RSS (feed query +
 * content/excerpt/title/comment-text) strip
 * every textual price sign. Hidden/private/draft/pending/
 * trash products never appear in a Store API list; a
 * non-public root product becomes a standard REST 404.
 * The same egress pass re-asserts the inquiry invariant on
 * our own catalog REST (`^/jaamstore/v\d+/catalog`): an
 * inquiry DTO with an extra price-like field never leaves
 * with it. Registration happens in the core bootstrap
 * BEFORE the multisite/theme guards (like the SVG deny
 * gate), so degraded core cannot leak a stored price.
 *
 * Node identification is by key signature only (plan §3.11),
 * hardened fail-closed (fix round 1 S3): numeric-string id
 * counts, any id-bearing node with prices/price_html is a
 * product node, cart needs items + totals/furniture (not
 * total_price), collection is any id-less price_range node
 * without price siblings. Term nodes carry no price keys.
 * State reads are batched: one resolver call per response,
 * priming chunks of <=100, per-request memo invalidated on
 * status/price-mode/visibility changes.
 *
 * Fix round 2 (audit R1-R6, R9): every route scope is
 * case-insensitive (WP matches routes with `@^route$@i`, so
 * `/WC/STORE/V1/...` must not disable the guard); core
 * `wp/v2/product` (+variation, search) is scrubbed on its
 * prepare/query filters and hidden products are excluded
 * from its list/search queries for non-editors;
 * `comment_text`/`get_comment_text` join `comment_text_rss`
 * so comment-feed `content:encoded` (RSS2 + Atom) and REST
 * comments carry no inquiry price; the synonym family
 * (wholesale/quote/unit_rate/margin/cogs/purchase/net/
 * retail/...) plus unknown numeric meta/extensions values
 * are neutralised with a *different* supplier value, and
 * the T34 probe flags the same family (no false green);
 * node signatures fail closed ({id,price}, any
 * price_range, cart extensions after a removal,
 * totals-only checkout, past-depth subtrees); textual
 * shapes include spaced/dashed/dotted groups and HTML
 * numeric entities; wc/v1 prepare and the Woo
 * products-query ability output are scrubbed too.
 */
final class StoreApiPriceGuard
{
    public const REMOVED_CODE = 'jaam_inquiry_item_removed';

    /** Closed wc/v3 meta_data price-key list (plan §3.11). */
    public const META_PRICE_KEYS = [
        '_price', '_regular_price', '_sale_price',
        '_sale_price_dates_from', '_sale_price_dates_to',
        '_min_variation_price', '_max_variation_price',
        '_min_variation_regular_price',
        '_max_variation_regular_price',
        '_min_variation_sale_price',
        '_max_variation_sale_price',
    ];

    /**
     * Allowlist for the T34 probe: every price-pattern key the
     * guard knows by name, plus named safe keys. Any other
     * `price|amount|total` key in a sampled response is a red
     * gate until it gets a row in plan §3.11.
     */
    public const KNOWN_PRICE_KEYS = [
        'prices', 'price', 'regular_price', 'sale_price',
        'price_range', 'min_amount', 'max_amount',
        'min_price', 'max_price', 'price_html',
        'line_subtotal', 'line_subtotal_tax',
        'line_total', 'line_total_tax',
        'total_items', 'total_items_tax', 'total_fees',
        'total_fees_tax', 'total_discount',
        'total_discount_tax', 'total_shipping',
        'total_shipping_tax', 'total_price', 'total_tax',
        'total', 'totals', 'taxes',
        // Named safe: a sales counter, not a price.
        'total_sales',
        // Named safe: coupon kind descriptor, not an amount.
        'discount_type',
        // Structural cart list, amounts live in its totals.
        'fees',
        // Named safe (R4): tax percentage, purchase note
        // text, weights — `unit_rate` is NOT safe.
        'rate', 'tax_rate', 'purchase_note',
        'net_weight', 'gross_weight',
    ];

    /** Price-adjacent keys carrying no amount. */
    private const SAFE_PRICE_KEYS = [
        'total_sales', 'discount_type', 'rate', 'tax_rate',
        'purchase_note', 'net_weight', 'gross_weight',
    ];

    /**
     * Meta rows an inquiry product may keep in REST even
     * with a numeric value (R4 allowlist). Every other
     * numeric/monetary meta value is removed fail-closed,
     * whatever key an extension invented for it.
     */
    private const META_SAFE_KEYS = [
        '_jaam_price_mode', '_sku', '_stock', '_stock_status',
        '_weight', '_length', '_width', '_height',
        '_thumbnail_id', '_product_image_gallery',
        '_download_limit', '_download_expiry',
        '_wc_average_rating', '_wc_review_count',
        '_wc_rating_count', 'total_sales', '_visibility',
        '_tax_status', '_tax_class', '_manage_stock',
        '_backorders', '_sold_individually', '_virtual',
        '_downloadable', '_featured', '_product_version',
        '_product_attributes', '_default_attributes',
        '_upsell_ids', '_crosssell_ids',
    ];

    /** Numeric extension keys that are not amounts (R4). */
    private const NUMERIC_SAFE_KEYS = [
        'id', 'parent', 'parent_id', 'total_sales',
        'rating_count', 'average_rating', 'review_count',
        'stock_quantity', 'quantity', 'count', 'position',
        'menu_order', 'featured_media', 'term_id',
        'category_id', 'items_count', 'rating', 'brand_id',
        'image_id', 'thumbnail_id', 'variation_id',
        'product_id', 'weight', 'length', 'width', 'height',
        'stock', 'inventory', 'download_count',
    ];

    /** Structural subtrees never synonym-scrubbed whole. */
    private const STRUCTURAL_KEYS = [
        'categories', 'tags', 'attributes', 'images',
        'brands', 'dimensions', '_links', 'meta_data',
        'extensions', 'prices', 'downloads',
    ];

    private const CART_TOTAL_KEYS = [
        'total_items', 'total_items_tax', 'total_fees',
        'total_fees_tax', 'total_discount',
        'total_discount_tax', 'total_shipping',
        'total_shipping_tax', 'total_price', 'total_tax',
    ];

    private const MAX_DEPTH = 32;
    private const CHUNK = 100;

    /** @var array<int,array{public:bool,inquiry:bool}> */
    private static array $stateCache = [];

    /** @var string[] Titles removed from the cart this request. */
    private static array $removedTitles = [];

    /** Armed Store price-oracle requests (object ids, batch safe). */
    private static array $priceOracleArmed = [];

    /** Armed classic-archive main queries (object ids, U2). */
    private static array $classicOracleArmed = [];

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
            ['_jaam_price_mode', '_visibility'], true)) {
            self::$stateCache = [];
        }
    }

    public static function invalidateStateCacheOnTerms(
        mixed $objectId = null, mixed $terms = null,
        mixed $ttIds = null, mixed $taxonomy = null,
        mixed $append = null, mixed $oldTtIds = null
    ): void {
        if ('product_visibility' === (string) $taxonomy) {
            self::$stateCache = [];
        }
    }

    /* ---------------- state resolution (batched) ------------ */

    /**
     * Resolve {public, inquiry} for product/variation ids in
     * one batched pass (prime in chunks of <=100, memoised
     * per request). Unknown id fails closed: not public.
     * A variation inherits inquiry/visibility from its parent
     * and must itself be published.
     *
     * @param int[] $ids
     * @return array<int,array{public:bool,inquiry:bool}>
     */
    public static function resolveStates(array $ids): array
    {
        $want = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $want[$id] = $id;
            }
        }
        $missing = array_values(array_diff(
            $want, array_keys(self::$stateCache)));
        if ([] !== $missing) {
            $posts = self::readPosts($missing);
            $parents = [];
            foreach ($posts as $post) {
                $parent = (int) ($post->post_parent ?? 0);
                if ($parent > 0
                    && 'product_variation' === (string)
                        ($post->post_type ?? '')
                    && !isset($posts[$parent])) {
                    // Parent post is read even when its state
                    // is memoised: stateFromPost needs it.
                    $parents[$parent] = $parent;
                }
            }
            if ([] !== $parents) {
                $posts += self::readPosts(
                    array_values($parents));
            }
            foreach ($missing as $id) {
                self::$stateCache[$id] =
                    self::stateFromPost($id, $posts);
            }
        }
        $out = [];
        foreach ($want as $id) {
            $out[$id] = self::$stateCache[$id]
                ?? ['public' => false, 'inquiry' => true];
        }
        return $out;
    }

    /**
     * Prime caches chunked, then read posts.
     *
     * @param int[] $ids
     * @return array<int,object>
     */
    private static function readPosts(array $ids): array
    {
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            if (function_exists('_prime_post_caches')) {
                _prime_post_caches($chunk, false, false);
            }
            if (function_exists('update_postmeta_cache')) {
                update_postmeta_cache($chunk);
            }
            if (function_exists('update_object_term_cache')) {
                update_object_term_cache(
                    $chunk, 'product_visibility');
            }
        }
        $posts = [];
        foreach ($ids as $id) {
            $post = function_exists('get_post')
                ? get_post($id) : null;
            if (is_object($post)) {
                $posts[$id] = $post;
            }
        }
        return $posts;
    }

    /**
     * @param array<int,object> $posts
     * @return array{public:bool,inquiry:bool}
     */
    private static function stateFromPost(
        int $id, array $posts
    ): array {
        $post = $posts[$id] ?? null;
        if (!is_object($post)
            || !in_array((string) ($post->post_type ?? ''),
                ['product', 'product_variation'], true)) {
            // Unknown id AND non-product post fail closed.
            return ['public' => false, 'inquiry' => true];
        }
        $parentId = (int) ($post->post_parent ?? 0);
        $isVariation = $parentId > 0
            && 'product_variation' === (string)
                ($post->post_type ?? '');
        $effective = $isVariation ? $parentId : $id;
        $parent = $isVariation
            ? ($posts[$parentId] ?? null) : $post;
        $public = 'publish' === (string)
                ($post->post_status ?? '')
            && is_object($parent)
            && 'publish' === (string)
                ($parent->post_status ?? '')
            && !self::isHidden($effective);
        $mode = function_exists('get_post_meta')
            ? get_post_meta($effective, '_jaam_price_mode', true)
            : '';
        return [
            'public' => $public,
            'inquiry' => 'inquiry' === (string) $mode,
        ];
    }

    private static function isHidden(int $id): bool
    {
        if (function_exists('get_post_meta')
            && 'hidden' === (string) get_post_meta(
                $id, '_visibility', true)) {
            return true;
        }
        if (!function_exists('get_the_terms')) {
            return false;
        }
        $terms = get_the_terms($id, 'product_visibility');
        if (!is_array($terms)) {
            return false;
        }
        $slugs = [];
        foreach ($terms as $term) {
            if (is_object($term) && isset($term->slug)) {
                $slugs[] = (string) $term->slug;
            }
        }
        // Hidden = excluded from catalog AND search.
        return in_array('exclude-from-catalog', $slugs, true)
            && in_array('exclude-from-search', $slugs, true);
    }

    /**
     * State from a loaded WC product object (wc/v3 prepare,
     * Store API add-to-cart validation): no extra query for
     * the product itself; a variation parent is resolved
     * through the batched memo.
     *
     * @return array{public:bool,inquiry:bool}
     */
    private static function stateFromObject(object $object): array
    {
        $id = method_exists($object, 'get_id')
            ? (int) $object->get_id()
            : (int) ($object->ID ?? 0);
        if (!method_exists($object, 'get_status')) {
            // WP_Post (wc/v1 prepare, core prepare): resolve
            // by id through the batched memo.
            return self::resolveStates([$id])[$id]
                ?? ['public' => false, 'inquiry' => true];
        }
        $parentId = method_exists($object, 'get_parent_id')
            ? (int) $object->get_parent_id() : 0;
        $visibility = method_exists(
            $object, 'get_catalog_visibility')
            ? (string) $object->get_catalog_visibility() : '';
        $public = 'publish' === (string) $object->get_status()
            && 'hidden' !== $visibility;
        $inquiry = false;
        if ($parentId > 0) {
            $parent = self::resolveStates([$parentId])[$parentId]
                ?? ['public' => false, 'inquiry' => true];
            $public = $public && $parent['public'];
            $inquiry = $parent['inquiry'];
        } elseif (method_exists($object, 'get_meta')) {
            $inquiry = 'inquiry' === (string) $object->get_meta(
                '_jaam_price_mode');
        }
        return ['public' => $public, 'inquiry' => $inquiry];
    }

    private static function isBad(array $state): bool
    {
        return !$state['public'] || $state['inquiry'];
    }

    /* ---------------- Store API response scrub -------------- */

    // Seams (fix round 2 integration, ADR-027 growth cap):
    // the 2880-line guard is split into capped traits in
    // this directory, methods moved verbatim (no behaviour
    // change; A/C suites lock it). require_once below runs
    // before the class so the pre-autoloader bootstrap
    // direct-require still loads the whole guard.
    use PriceGuardRestDispatch;
    use PriceGuardClassicArchive;
    use PriceGuardStoreTransform;
    use PriceGuardNeutralise;
    use PriceGuardNodeKeys;
    use PriceGuardCartWc;
    use PriceGuardCorePrepare;
    use PriceGuardFeedTextProbe;
}
