<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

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
    ];

    /** Price-adjacent keys carrying no amount. */
    private const SAFE_PRICE_KEYS = [
        'total_sales', 'discount_type',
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
            ['rest_post_dispatch', 'filter', PHP_INT_MAX, 3,
                'guardRestPostDispatch'],
            ['woocommerce_add_to_cart_validation', 'filter',
                PHP_INT_MAX, 6, 'guardAddToCart'],
            ['woocommerce_store_api_validate_add_to_cart',
                'action', PHP_INT_MAX, 2,
                'guardStoreValidateAddToCart'],
            ['woocommerce_cart_loaded_from_session', 'action',
                PHP_INT_MAX, 1, 'guardCartLoaded'],
            ['woocommerce_store_api_cart_errors', 'action',
                PHP_INT_MAX, 2, 'guardCartErrors'],
            ['woocommerce_rest_prepare_product_object',
                'filter', PHP_INT_MAX, 3, 'guardWcPrepare'],
            ['woocommerce_rest_prepare_product_variation_object',
                'filter', PHP_INT_MAX, 3, 'guardWcPrepare'],
            ['woocommerce_rest_product_object_query', 'filter',
                PHP_INT_MAX, 2, 'guardWcQuery'],
            ['woocommerce_rest_product_variation_object_query',
                'filter', PHP_INT_MAX, 2, 'guardWcQuery'],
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
            ? (int) $object->get_id() : 0;
        if (!method_exists($object, 'get_status')) {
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

    /**
     * `rest_post_dispatch` handler, scoped to wc/store plus
     * our catalog route (inquiry-DTO egress, S2); every
     * other namespace passes through untouched. The Store
     * API route itself is never closed.
     */
    public static function guardRestPostDispatch(
        mixed $response, mixed $server = null,
        mixed $request = null
    ): mixed {
        $route = is_object($request)
            && method_exists($request, 'get_route')
            ? (string) $request->get_route() : '';
        $isStore = (bool) preg_match(
            '#^/wc/store/v\d+/#', $route);
        $isCatalog = (bool) preg_match(
            '#^/jaamstore/v\d+/catalog$#', $route);
        if ((!$isStore && !$isCatalog)
            || !is_object($response)
            || !method_exists($response, 'get_data')
            || !method_exists($response, 'set_data')) {
            return $response;
        }
        if ($isCatalog) {
            [$data, $changed] = self::scrubCatalogData(
                $response->get_data());
            if ($changed) {
                $response->set_data($data);
                // ETag was computed over the pre-scrub body.
                if (method_exists($response, 'get_headers')
                    && method_exists($response, 'set_headers')) {
                    $headers = (array) $response->get_headers();
                    foreach (array_keys($headers) as $name) {
                        if ('etag' === strtolower(
                            (string) $name)) {
                            unset($headers[$name]);
                        }
                    }
                    $response->set_headers($headers);
                }
            }
            return $response;
        }
        $result = self::scrubStoreData($response->get_data());
        if ($result['root_removed']) {
            $response->set_data([
                'code' => 'rest_no_route',
                'message' => self::t('محصول پیدا نشد.'),
                'data' => ['status' => 404],
            ]);
            if (method_exists($response, 'set_status')) {
                $response->set_status(404);
            }
            return $response;
        }
        $response->set_data($result['data']);
        if ($result['list_removed'] > 0) {
            // No fabricated pagination counts.
            if (method_exists($response, 'get_headers')
                && method_exists($response, 'set_headers')) {
                $headers = (array) $response->get_headers();
                foreach (array_keys($headers) as $name) {
                    if (in_array(strtolower((string) $name),
                        ['x-wp-total', 'x-wp-totalpages'],
                        true)) {
                        unset($headers[$name]);
                    }
                }
                $response->set_headers($headers);
            }
            error_log('[jaamstore] price guard removed '
                . $result['list_removed']
                . ' non-public product node(s) from a '
                . 'Store API list');
        }
        if ([] !== $result['unknown_price_keys']) {
            error_log('[jaamstore] price guard neutralised '
                . 'unknown price key(s): '
                . implode(',', $result['unknown_price_keys']));
        }
        return $response;
    }


    /**
     * Own catalog REST egress (S2): inquiry DTO must not
     * carry any extra price-like field (discount_percent,
     * price_range, min_price_toman, cost, msrp, value,
     * charge, ...), however a future DTO names it. Public
     * items pass byte-identical. Defence behind
     * RestCatalogEndpoint::guardPrice().
     *
     * @return array{0:mixed,1:bool} [data, changed]
     */
    public static function scrubCatalogData(mixed $data): array
    {
        $changed = false;
        $seen = [];
        $out = self::scrubCatalogNode(
            $data, 0, $seen, $changed);
        return [$out, $changed];
    }

    /** @param array<int,bool> $seen */
    private static function scrubCatalogNode(
        mixed $node, int $depth, array &$seen, bool &$changed
    ): mixed {
        if ($depth > self::MAX_DEPTH
            || (!is_array($node) && !is_object($node))) {
            return $node;
        }
        if (is_object($node)) {
            $oid = spl_object_id($node);
            if (isset($seen[$oid])) {
                return $node;
            }
            $seen[$oid] = true;
        }
        if (self::isInquiryDto($node)) {
            return self::neutraliseDto($node, $changed);
        }
        foreach (self::entries($node) as $key => $value) {
            $node = self::set($node, $key,
                self::scrubCatalogNode(
                    $value, $depth + 1, $seen, $changed));
        }
        return $node;
    }

    private static function isInquiryDto(mixed $node): bool
    {
        if (!empty(self::get($node, 'is_inquiry'))) {
            return true;
        }
        $price = self::get($node, 'price');
        if (!is_array($price) && !is_object($price)) {
            return false;
        }
        if (!self::has($price, 'is_inquiry')
            && !self::has($price, 'price_toman')) {
            return false;
        }
        return !empty(self::get($price, 'is_inquiry'))
            || null === self::get($price, 'price_toman');
    }

    private static function neutraliseDto(
        mixed $node, bool &$changed
    ): mixed {
        $id = self::nodeId($node);
        $values = array_merge(
            $id > 0 ? self::collectPriceValues($id) : [],
            self::collectKeyedValues($node));
        $before = $node;
        $node = self::nullDtoPriceKeys($node, 0);
        $price = self::get($node, 'price');
        if (is_array($price) || is_object($price)) {
            foreach (['price_toman' => null,
                      'regular_price_toman' => null,
                      'on_sale' => false,
                      'is_inquiry' => true] as $k => $v) {
                if (self::has($price, $k)) {
                    $price = self::set($price, $k, $v);
                }
            }
            $node = self::set($node, 'price', $price);
        }
        if ([] !== $values) {
            $node = self::stripNodeStrings($node, $values);
        }
        if ($node !== $before) {
            $changed = true;
        }
        return $node;
    }

    private static function nullDtoPriceKeys(
        mixed $node, int $depth
    ): mixed {
        if ($depth > self::MAX_DEPTH
            || (!is_array($node) && !is_object($node))) {
            return $node;
        }
        foreach (self::entries($node) as $key => $value) {
            $name = (string) $key;
            if (in_array($name, ['is_inquiry', 'price_toman',
                    'regular_price_toman', 'on_sale'], true)) {
                continue;
            }
            if ('price' === $name
                && (is_array($value) || is_object($value))) {
                $node = self::set($node, $key,
                    self::nullDtoPriceKeys($value, $depth + 1));
                continue;
            }
            if (self::isPriceKey($name)
                && !in_array($name,
                    self::SAFE_PRICE_KEYS, true)) {
                $node = self::set($node, $key, null);
                continue;
            }
            if (is_array($value) || is_object($value)) {
                $node = self::set($node, $key,
                    self::nullDtoPriceKeys($value, $depth + 1));
            }
        }
        return $node;
    }

    /**
     * Scrub one Store API payload (product/list/variation/
     * cart/checkout/error/batch/collection-data, nested).
     * Idempotent; depth-capped; cycle-safe.
     *
     * @param null|callable(int[]):array $resolver Batch state
     *        resolver; defaults to resolveStates().
     * @return array{data:mixed,root_removed:bool,
     *     list_removed:int,unknown_price_keys:string[]}
     */
    public static function scrubStoreData(
        mixed $data, ?callable $resolver = null
    ): array {
        $ids = [];
        $seen = [];
        self::collectIds($data, 0, $seen, $ids);
        $states = [] === $ids ? []
            : ($resolver ?? [self::class, 'resolveStates'])(
                array_values($ids));
        $ctx = ['unknown' => [], 'list_removed' => 0];
        $seen = [];
        [$out, $drop] = self::transform(
            $data, 0, $seen, $states, $ctx);
        $unknown = array_values(array_unique($ctx['unknown']));
        sort($unknown);
        return [
            'data' => $drop ? null : $out,
            'root_removed' => $drop,
            'list_removed' => $ctx['list_removed'],
            'unknown_price_keys' => $unknown,
        ];
    }

    /** @param array<int,int> $ids */
    private static function collectIds(
        mixed $node, int $depth, array &$seen, array &$ids
    ): void {
        if ($depth > self::MAX_DEPTH
            || (!is_array($node) && !is_object($node))) {
            return;
        }
        if (is_object($node)) {
            $oid = spl_object_id($node);
            if (isset($seen[$oid])) {
                return;
            }
            $seen[$oid] = true;
        }
        $kind = self::nodeKind($node);
        if ('product' === $kind || 'cart_item' === $kind) {
            $id = self::nodeId($node);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ('cart' === $kind) {
            // Items may lack the cart_item signature; their
            // ids still need states for the drop pass.
            $items = self::get($node, 'items');
            if (is_array($items)) {
                foreach ($items as $item) {
                    $itemId = self::nodeId($item);
                    if ($itemId > 0) {
                        $ids[$itemId] = $itemId;
                    }
                }
            }
        }
        foreach (self::entries($node) as $value) {
            self::collectIds($value, $depth + 1, $seen, $ids);
        }
    }

    /**
     * @param array<int,array{public:bool,inquiry:bool}> $states
     * @param array{unknown:string[],list_removed:int} $ctx
     * @return array{0:mixed,1:bool} [value, drop-from-list]
     */
    private static function transform(
        mixed $node, int $depth, array &$seen,
        array $states, array &$ctx
    ): array {
        if (!is_array($node) && !is_object($node)) {
            return [$node, false];
        }
        if ($depth > self::MAX_DEPTH) {
            // Fail closed past the cap: no price sign survives.
            return [self::nullPriceKeys($node, $ctx), false];
        }
        if (is_object($node)) {
            $oid = spl_object_id($node);
            if (isset($seen[$oid])) {
                return [$node, false]; // cycle: already handled
            }
            $seen[$oid] = true;
        }
        $kind = self::nodeKind($node);
        if ('collection' === $kind) {
            $node = self::set($node, 'price_range', null);
            return [self::transformChildren(
                $node, $depth, $seen, $states, $ctx,
                ['price_range']), false];
        }
        if ('cart' === $kind) {
            return [self::transformCart(
                $node, $depth, $seen, $states, $ctx), false];
        }
        if ('product' === $kind || 'cart_item' === $kind) {
            $state = self::nodeState($node, $states);
            if (!$state['public']) {
                return [null, true];
            }
            if ('cart_item' === $kind && $state['inquiry']) {
                return [null, true];
            }
            $node = self::transformChildren(
                $node, $depth, $seen, $states, $ctx, []);
            if ('product' === $kind && $state['inquiry']) {
                $node = self::neutraliseProduct($node, $ctx);
            }
            return [$node, false];
        }
        return [self::transformChildren(
            $node, $depth, $seen, $states, $ctx, []), false];
    }

    /**
     * Recurse into children; list elements flagged drop are
     * removed (and counted for product lists), assoc values
     * flagged drop become null.
     *
     * @param string[] $skipKeys
     */
    private static function transformChildren(
        mixed $node, int $depth, array &$seen,
        array $states, array &$ctx, array $skipKeys
    ): mixed {
        $isList = is_array($node) && array_is_list($node);
        foreach (self::entries($node) as $key => $value) {
            if (in_array((string) $key, $skipKeys, true)) {
                continue;
            }
            [$new, $drop] = self::transform(
                $value, $depth + 1, $seen, $states, $ctx);
            if ($drop) {
                if ($isList) {
                    if ('product' === self::nodeKind($value)) {
                        $ctx['list_removed']++;
                    }
                    unset($node[$key]);
                    continue;
                }
                $new = null;
            }
            $node = self::set($node, $key, $new);
        }
        return $isList ? array_values($node) : $node;
    }

    /**
     * Cart/checkout/error cart node: drop bad items; if any
     * dropped, neutralise every total of this node (closed
     * list, plan §3.11) so nothing can be derived.
     */
    private static function transformCart(
        mixed $node, int $depth, array &$seen,
        array $states, array &$ctx
    ): mixed {
        $removedQty = 0;
        $items = self::get($node, 'items');
        if (is_array($items)) {
            $kept = [];
            foreach ($items as $item) {
                // Cart items list semantics are known: any
                // id-bearing bad entry drops, signature or
                // not (S3).
                if (self::nodeId($item) > 0
                    && self::isBad(
                        self::nodeState($item, $states))) {
                    $qty = self::get($item, 'quantity');
                    $removedQty += is_numeric($qty)
                        ? (int) $qty : 1;
                    continue;
                }
                [$new, $drop] = self::transform(
                    $item, $depth + 1, $seen, $states, $ctx);
                if (!$drop) {
                    $kept[] = $new;
                }
            }
            $node = self::set($node, 'items', $kept);
        }
        $node = self::transformChildren(
            $node, $depth, $seen, $states, $ctx, ['items']);
        if ($removedQty > 0) {
            $node = self::neutraliseCartTotals($node, $ctx);
            $count = self::get($node, 'items_count');
            if (is_numeric($count)) {
                $node = self::set($node, 'items_count',
                    max(0, (int) $count - $removedQty));
            }
            foreach (['needs_payment',
                      'has_calculated_shipping'] as $flag) {
                if (self::has($node, $flag)) {
                    $node = self::set($node, $flag, false);
                }
            }
            if (self::has($node, 'items_weight')) {
                $node = self::set($node, 'items_weight', null);
            }
        }
        return $node;
    }

    private static function neutraliseCartTotals(
        mixed $node, array &$ctx
    ): mixed {
        $totals = self::get($node, 'totals');
        if (is_array($totals) || is_object($totals)) {
            foreach (self::CART_TOTAL_KEYS as $key) {
                if (self::has($totals, $key)) {
                    $totals = self::set($totals, $key, null);
                }
            }
            $taxLines = self::get($totals, 'tax_lines');
            if (is_array($taxLines)) {
                foreach ($taxLines as $i => $line) {
                    if ((is_array($line) || is_object($line))
                        && self::has($line, 'price')) {
                        $taxLines[$i] =
                            self::set($line, 'price', null);
                    }
                }
                $totals = self::set(
                    $totals, 'tax_lines', $taxLines);
            }
            $totals = self::nullPriceKeys($totals, $ctx);
            $node = self::set($node, 'totals', $totals);
        }
        foreach (['coupons' => ['total_discount',
                                 'total_discount_tax'],
                  'fees' => ['total', 'total_tax']] as
                 $listKey => $totalKeys) {
            $list = self::get($node, $listKey);
            if (!is_array($list)) {
                continue;
            }
            foreach ($list as $i => $entry) {
                $entryTotals = (is_array($entry)
                    || is_object($entry))
                    ? self::get($entry, 'totals') : null;
                if (is_array($entryTotals)
                    || is_object($entryTotals)) {
                    foreach ($totalKeys as $key) {
                        if (self::has($entryTotals, $key)) {
                            $entryTotals = self::set(
                                $entryTotals, $key, null);
                        }
                    }
                    $entryTotals = self::nullPriceKeys(
                        $entryTotals, $ctx);
                    $list[$i] = self::set(
                        $entry, 'totals', $entryTotals);
                }
            }
            $node = self::set($node, $listKey, $list);
        }
        $packages = self::get($node, 'shipping_rates');
        if (is_array($packages)) {
            foreach ($packages as $i => $package) {
                $rates = (is_array($package)
                    || is_object($package))
                    ? self::get($package, 'shipping_rates')
                    : null;
                if (!is_array($rates)) {
                    continue;
                }
                foreach ($rates as $j => $rate) {
                    if (is_array($rate) || is_object($rate)) {
                        foreach (['price', 'taxes'] as $key) {
                            if (self::has($rate, $key)) {
                                $rate = self::set(
                                    $rate, $key, null);
                            }
                        }
                        $rates[$j] = $rate;
                    }
                }
                $packages[$i] = self::set(
                    $package, 'shipping_rates', $rates);
            }
            $node = self::set(
                $node, 'shipping_rates', $packages);
        }
        return $node;
    }

    /** Inquiry product node: closed field list -> null/''. */
    private static function neutraliseProduct(
        mixed $node, array &$ctx
    ): mixed {
        $prices = self::get($node, 'prices');
        if (is_array($prices) || is_object($prices)) {
            foreach (['price', 'regular_price', 'sale_price']
                     as $key) {
                if (self::has($prices, $key)) {
                    $prices = self::set($prices, $key, null);
                }
            }
            $range = self::get($prices, 'price_range');
            if (is_array($range) || is_object($range)) {
                foreach (['min_amount', 'max_amount'] as $key) {
                    if (self::has($range, $key)) {
                        $range = self::set($range, $key, null);
                    }
                }
                $prices = self::set(
                    $prices, 'price_range', $range);
            }
            $prices = self::nullPriceKeys($prices, $ctx);
            $node = self::set($node, 'prices', $prices);
        }
        if (self::has($node, 'price_html')) {
            $node = self::set($node, 'price_html', '');
        }
        foreach (['on_sale', 'is_purchasable'] as $flag) {
            if (self::has($node, $flag)) {
                $node = self::set($node, $flag, false);
            }
        }
        if (self::has($node, 'price_range')) {
            $node = self::set($node, 'price_range', null);
        }
        // Values before nulling (stored + keyed synonyms,
        // extensions included) so textual copies in
        // description/name/innocent strings strip too (S2).
        $id = self::nodeId($node);
        $values = array_merge(
            $id > 0 ? self::collectPriceValues($id) : [],
            self::collectKeyedValues($node));
        if (self::has($node, 'extensions')) {
            $node = self::set($node, 'extensions',
                self::nullPriceKeys(
                    self::get($node, 'extensions'), $ctx));
        }
        // Unknown price-like keys on the node itself.
        foreach (array_keys(self::entries($node)) as $key) {
            if (self::isUnknownPriceKey((string) $key)) {
                $ctx['unknown'][] = (string) $key;
                $node = self::set($node, $key, null);
            }
        }
        if ([] !== $values) {
            $node = self::stripNodeStrings($node, $values);
        }
        return $node;
    }

    /**
     * Numeric scalars under price-like keys anywhere in a
     * node, collected before nulling for text stripping.
     *
     * @return string[]
     */
    private static function collectKeyedValues(
        mixed $node, int $depth = 0
    ): array {
        if ($depth > self::MAX_DEPTH
            || (!is_array($node) && !is_object($node))) {
            return [];
        }
        $values = [];
        foreach (self::entries($node) as $key => $value) {
            if (self::isPriceKey((string) $key)
                && is_numeric($value)
                && (float) $value > 0) {
                $values[] = (string) $value;
            }
            if (is_array($value) || is_object($value)) {
                $values = array_merge($values,
                    self::collectKeyedValues(
                        $value, $depth + 1));
            }
        }
        return array_values(array_unique($values));
    }

    /**
     * Strip price shapes from every string except identity
     * fields (slug/permalink/sku/guid).
     *
     * @param string[] $values
     */
    private static function stripNodeStrings(
        mixed $node, array $values, int $depth = 0
    ): mixed {
        if ($depth > self::MAX_DEPTH
            || (!is_array($node) && !is_object($node))) {
            return $node;
        }
        $numeric = [];
        foreach ($values as $value) {
            if (is_numeric($value)) {
                foreach ([1, 10, 100, 1000] as $mult) {
                    $numeric[] = (string) (int) round(
                        (float) $value * $mult);
                }
            }
        }
        foreach (self::entries($node) as $key => $value) {
            if (in_array((string) $key,
                ['slug', 'permalink', 'sku', 'guid',
                 'id', 'parent', 'total_sales'], true)) {
                continue;
            }
            if ((is_int($value) || is_float($value))
                && in_array((string) (int) $value,
                    $numeric, true)
                && (float) $value === (float) (int) $value) {
                // Innocent key, price itself as a number.
                $node = self::set($node, $key, null);
            } elseif (is_string($value)) {
                $node = self::set($node, $key,
                    self::stripPriceText($value, $values));
            } elseif (is_array($value) || is_object($value)) {
                $node = self::set($node, $key,
                    self::stripNodeStrings(
                        $value, $values, $depth + 1));
            }
        }
        return $node;
    }

    /**
     * Recursively null every price-pattern value (extensions
     * of a neutralised node, totals, past-depth payloads);
     * named safe keys keep their value.
     */
    private static function nullPriceKeys(
        mixed $node, array &$ctx, int $depth = 0
    ): mixed {
        if ($depth > self::MAX_DEPTH
            || (!is_array($node) && !is_object($node))) {
            return $node;
        }
        foreach (self::entries($node) as $key => $value) {
            $name = (string) $key;
            if ('price_range' === $name
                && (is_array($value) || is_object($value))) {
                // Structural: keep the node, null its amounts
                // (min_amount/max_amount/min_price/max_price).
                $node = self::set($node, $key,
                    self::nullPriceKeys(
                        $value, $ctx, $depth + 1));
                continue;
            }
            if (self::isPriceKey($name)
                && !in_array($name,
                    self::SAFE_PRICE_KEYS, true)) {
                if (self::isUnknownPriceKey($name)) {
                    $ctx['unknown'][] = $name;
                }
                $node = self::set($node, $key, null);
                continue;
            }
            if (is_array($value) || is_object($value)) {
                $node = self::set($node, $key,
                    self::nullPriceKeys(
                        $value, $ctx, $depth + 1));
            }
        }
        return $node;
    }

    /* ---------------- node signature helpers ---------------- */

    /** Numeric id, int or numeric string (S3 bypass). */
    private static function nodeId(mixed $node): int
    {
        $id = self::get($node, 'id');
        if (is_int($id)) {
            return $id > 0 ? $id : 0;
        }
        if (is_string($id)
            && preg_match('/^[0-9]+$/', trim($id))) {
            return (int) trim($id);
        }
        if (is_float($id) && $id > 0
            && floor($id) === $id) {
            return (int) $id;
        }
        return 0;
    }

    private static function nodeKind(mixed $node): string
    {
        if (!is_array($node) && !is_object($node)) {
            return 'other';
        }
        $hasId = self::nodeId($node) > 0;
        // Collection-data: id-less price_range without the
        // price siblings a product `prices` node carries.
        // Counts/min_price not required (S3 min_amount).
        if (!$hasId && self::has($node, 'price_range')
            && !self::has($node, 'price')
            && !self::has($node, 'regular_price')
            && !self::has($node, 'sale_price')) {
            return 'collection';
        }
        $totals = self::get($node, 'totals');
        $hasTotals = is_array($totals) || is_object($totals);
        // Cart: items + totals of any shape, or items +
        // cart furniture; total_price not required (S3).
        if (is_array(self::get($node, 'items'))
            && ($hasTotals
                || self::has($node, 'coupons')
                || self::has($node, 'fees')
                || self::has($node, 'shipping_rates')
                || self::has($node, 'items_count')
                || self::has($node, 'needs_payment'))) {
            return 'cart';
        }
        $key = self::get($node, 'key');
        if (is_string($key) && '' !== $key && $hasId
            && self::has($node, 'quantity')
            && (self::has($node, 'prices') || $hasTotals
                || self::has($node, 'name')
                || self::has($node, 'sku'))) {
            return 'cart_item';
        }
        // Product/variation: id-bearing node with a price
        // surface. Term nodes never carry prices/price_html,
        // so no sku/permalink signature is needed (S3).
        if ($hasId
            && (self::has($node, 'prices')
                || self::has($node, 'price_html')
                || self::has($node, 'regular_price')
                || self::has($node, 'sale_price'))) {
            return 'product';
        }
        return 'other';
    }

    /**
     * @param array<int,array{public:bool,inquiry:bool}> $states
     * @return array{public:bool,inquiry:bool}
     */
    private static function nodeState(
        mixed $node, array $states
    ): array {
        $id = self::nodeId($node);
        $state = $states[$id]
            ?? ['public' => false, 'inquiry' => true];
        if ('hidden' === (string) self::get(
            $node, 'catalog_visibility')) {
            $state['public'] = false;
        }
        return $state;
    }

    private static function has(mixed $node, string $key): bool
    {
        return is_array($node)
            ? array_key_exists($key, $node)
            : is_object($node) && property_exists($node, $key);
    }

    private static function get(
        mixed $node, string $key
    ): mixed {
        if (is_array($node)) {
            return $node[$key] ?? null;
        }
        return is_object($node) ? ($node->$key ?? null) : null;
    }

    private static function set(
        mixed $node, string|int $key, mixed $value
    ): mixed {
        if (is_array($node)) {
            $node[$key] = $value;
        } elseif (is_object($node)) {
            $node->$key = $value;
        }
        return $node;
    }

    /** @return array<string|int,mixed> */
    private static function entries(mixed $node): array
    {
        if (is_array($node)) {
            return $node;
        }
        return is_object($node) ? get_object_vars($node) : [];
    }

    /**
     * Price-like key, case-insensitive, synonym family
     * (S1/S2): price/amount/total/cost/msrp/rrp/mrp/
     * charge/discount/value/fee/tariff/subtotal. Distinctive
     * stems match as substrings (supplierprice,
     * _SUPPLIER_PRICE); generic stems as whole tokens so
     * `costume`/`values` do not false-positive.
     */
    private static function isPriceKey(string $key): bool
    {
        if (preg_match(
            '/price|amount|total|msrp|rrp|discount|subtotal/i',
            $key)) {
            return true;
        }
        $spaced = (string) preg_replace(
            '/(?<=[a-z0-9])(?=[A-Z])/', '_', $key);
        $tokens = preg_split(
            '/[^A-Za-z0-9]+/', strtolower($spaced)) ?: [];
        foreach ($tokens as $token) {
            if (in_array($token, ['cost', 'value', 'charge',
                    'charges', 'fee', 'fees', 'tariff',
                    'mrp'], true)) {
                return true;
            }
        }
        return false;
    }

    /** Meta variant: `_jaam_price_mode` is the one keeper. */
    private static function isPriceMetaKey(string $key): bool
    {
        return '_jaam_price_mode' !== strtolower($key)
            && self::isPriceKey($key);
    }

    private static function isUnknownPriceKey(
        string $key
    ): bool {
        return self::isPriceKey($key)
            && !in_array($key, self::KNOWN_PRICE_KEYS, true);
    }

    /* ---------------- cart lifecycle ------------------------ */

    /**
     * `woocommerce_add_to_cart_validation`: inquiry and
     * non-public products can never enter the cart.
     */
    public static function guardAddToCart(
        mixed $passed, mixed $productId = 0,
        mixed $quantity = 0, mixed $variationId = 0,
        mixed $variations = null, mixed $cartItemData = null
    ): bool {
        if (!$passed) {
            return false;
        }
        $id = (int) $variationId > 0
            ? (int) $variationId : (int) $productId;
        if ($id <= 0) {
            return true;
        }
        $state = self::resolveStates([$id])[$id]
            ?? ['public' => false, 'inquiry' => true];
        if (!self::isBad($state)) {
            return true;
        }
        if (function_exists('wc_add_notice')) {
            wc_add_notice(self::t(
                'این محصول قیمت استعلامی دارد یا قابل خرید '
                . 'نیست و به سبد افزوده نشد.'), 'error');
        }
        return false;
    }

    /**
     * `woocommerce_store_api_validate_add_to_cart` (pinned
     * source: callbacks throw to prevent the add). Defence
     * behind the validation filter above.
     */
    public static function guardStoreValidateAddToCart(
        mixed $product, mixed $request = null
    ): void {
        if (!is_object($product)) {
            return;
        }
        if (self::isBad(self::stateFromObject($product))) {
            throw new \Exception(self::t(
                'این محصول قیمت استعلامی دارد یا قابل خرید '
                . 'نیست و به سبد افزوده نشد.'));
        }
    }

    /**
     * `woocommerce_cart_loaded_from_session`: remove items
     * that became inquiry/non-public after being added, in
     * every cart read, before totals are built; recalculate
     * so totals and the session never include them.
     */
    public static function guardCartLoaded(mixed $cart): void
    {
        if (!is_object($cart)
            || !method_exists($cart, 'get_cart')
            || !method_exists($cart, 'remove_cart_item')) {
            return;
        }
        $items = $cart->get_cart();
        if (!is_array($items) || [] === $items) {
            return;
        }
        $ids = [];
        foreach ($items as $item) {
            $id = self::cartItemProductId($item);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $states = self::resolveStates(array_values($ids));
        $removed = false;
        foreach ($items as $key => $item) {
            $id = self::cartItemProductId($item);
            $state = $states[$id]
                ?? ['public' => false, 'inquiry' => true];
            if (!self::isBad($state)) {
                continue;
            }
            $title = '';
            $data = is_array($item) ? ($item['data'] ?? null)
                : null;
            if (is_object($data)
                && method_exists($data, 'get_name')) {
                $title = (string) $data->get_name();
            }
            self::$removedTitles[] = '' !== $title
                ? $title : self::t('محصول');
            $cart->remove_cart_item($key);
            $removed = true;
        }
        if ($removed && method_exists(
            $cart, 'calculate_totals')) {
            $cart->calculate_totals();
        }
    }

    private static function cartItemProductId(
        mixed $item
    ): int {
        if (!is_array($item)) {
            return 0;
        }
        $variation = (int) ($item['variation_id'] ?? 0);
        return $variation > 0
            ? $variation : (int) ($item['product_id'] ?? 0);
    }

    /**
     * `woocommerce_store_api_cart_errors`: announce this
     * request's removals. GET cart/checkout show the error
     * in `errors[]` (200, corrected cart); POST checkout
     * turns it into 409 with the corrected cart, so an order
     * is never placed at a silently changed total. The next
     * attempt (item already gone) proceeds normally.
     */
    public static function guardCartErrors(
        mixed $errors, mixed $cart = null
    ): mixed {
        if ([] === self::$removedTitles) {
            return $errors;
        }
        $titles = array_values(
            array_unique(self::$removedTitles));
        $message = sprintf(
            self::t('«%s» از سبد حذف شد چون قیمت آن '
                . 'استعلامی است یا دیگر قابل خرید نیست.'),
            implode('»، «', $titles));
        if (is_object($errors)
            && method_exists($errors, 'add')) {
            $codes = method_exists($errors, 'get_error_codes')
                ? (array) $errors->get_error_codes() : [];
            if (!in_array(self::REMOVED_CODE, $codes, true)) {
                $errors->add(self::REMOVED_CODE, $message);
            }
            return $errors;
        }
        if (is_array($errors)) {
            $errors[] = ['code' => self::REMOVED_CODE,
                'message' => $message];
        }
        return $errors;
    }

    /* ---------------- wc/v3 --------------------------------- */

    /**
     * wc/v3 product/variation prepare filters: inquiry price
     * is scrubbed for every role, including editors; price
     * editing stays in the classic admin. A non-public
     * (hidden/draft/private) product's price is also
     * scrubbed for users without `edit_products` (S5), so
     * a guest single-read cannot price a hidden product.
     */
    public static function guardWcPrepare(
        mixed $response, mixed $object = null,
        mixed $request = null
    ): mixed {
        $isResponse = is_object($response)
            && method_exists($response, 'get_data')
            && method_exists($response, 'set_data');
        $data = $isResponse ? $response->get_data() : $response;
        if (!is_array($data)) {
            return $response;
        }
        $id = self::nodeId($data);
        $state = is_object($object)
            ? self::stateFromObject($object)
            : (self::resolveStates([$id])[$id]
                ?? ['public' => false, 'inquiry' => true]);
        $canEdit = function_exists('current_user_can')
            && current_user_can('edit_products');
        if (!$state['inquiry']
            && ($state['public'] || $canEdit)) {
            return $response;
        }
        // Text-strip values: stored price + keyed synonyms
        // + removed meta values (collected below).
        $values = array_merge(
            $id > 0 ? self::collectPriceValues($id) : [],
            self::collectKeyedValues($data));
        foreach (['price', 'regular_price', 'sale_price',
                  'price_html'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '';
            }
        }
        foreach (['on_sale', 'purchasable'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = false;
            }
        }
        if (isset($data['meta_data'])
            && is_array($data['meta_data'])) {
            $unknown = [];
            $data['meta_data'] = array_values(array_filter(
                $data['meta_data'],
                static function ($row)
                    use (&$unknown, &$values): bool {
                    $key = self::metaRowKey($row);
                    if (null === $key) {
                        return true;
                    }
                    if (in_array(strtolower($key),
                        self::META_PRICE_KEYS, true)
                        || self::isPriceMetaKey($key)) {
                        // S1: supplier_price, _SUPPLIER_PRICE,
                        // _supplier_cost, cost, ... all go.
                        // Fail closed + probe-red (T34).
                        if (!in_array(strtolower($key),
                            self::META_PRICE_KEYS, true)) {
                            $unknown[] = $key;
                        }
                        $rowValue = is_array($row)
                            ? ($row['value'] ?? null)
                            : (is_object($row)
                                ? ($row->value ?? null) : null);
                        if (is_numeric($rowValue)
                            && (float) $rowValue > 0) {
                            $values[] = (string) $rowValue;
                        }
                        return false;
                    }
                    return true;
                }));
            if ([] !== $unknown) {
                error_log('[jaamstore] price guard removed '
                    . 'unknown price meta key(s): '
                    . implode(',', array_unique($unknown)));
            }
        }
        $ctx = ['unknown' => [], 'list_removed' => 0];
        foreach (array_keys($data) as $key) {
            if (self::isUnknownPriceKey((string) $key)) {
                $ctx['unknown'][] = (string) $key;
                $data[$key] = null;
            }
        }
        if ([] !== $ctx['unknown']) {
            error_log('[jaamstore] price guard neutralised '
                . 'unknown wc/v3 price key(s): '
                . implode(',', array_unique($ctx['unknown'])));
        }
        if (isset($data['extensions'])) {
            $data['extensions'] = self::nullPriceKeys(
                $data['extensions'], $ctx);
        }
        if (array_key_exists('price_range', $data)) {
            $data['price_range'] = null;
        }
        // S2: description/short_description/name (and any
        // other string, meta values included) lose every
        // textual shape of the price.
        $values = array_values(array_unique($values));
        if ([] !== $values) {
            $data = self::stripNodeStrings($data, $values);
        }
        if ($isResponse) {
            $response->set_data($data);
            return $response;
        }
        return $data;
    }

    private static function metaRowKey(mixed $row): ?string
    {
        if (is_array($row) && isset($row['key'])) {
            return (string) $row['key'];
        }
        if (is_object($row)) {
            if (method_exists($row, 'get_data')) {
                $data = $row->get_data();
                return is_array($data) && isset($data['key'])
                    ? (string) $data['key'] : null;
            }
            if (isset($row->key)) {
                return (string) $row->key;
            }
        }
        return null;
    }

    /**
     * wc/v3 list query: without `edit_products` the list is
     * limited to published, non-hidden products (S5:
     * guest/customer never see private/draft/pending/trash
     * NOR hidden published products with prices, matching
     * the Store API). Hidden = exclude-from-catalog +
     * exclude-from-search terms, or legacy `_visibility`
     * meta = hidden; both are excluded fail-closed.
     */
    public static function guardWcQuery(
        mixed $args, mixed $request = null
    ): mixed {
        if (!is_array($args)) {
            return $args;
        }
        $canEdit = function_exists('current_user_can')
            && current_user_can('edit_products');
        if ($canEdit) {
            return $args;
        }
        $args['post_status'] = ['publish'];
        $taxClause = [
            'taxonomy' => 'product_visibility',
            'field' => 'slug',
            'terms' => ['exclude-from-catalog',
                'exclude-from-search'],
            'operator' => 'NOT IN',
        ];
        $tax = $args['tax_query'] ?? null;
        $args['tax_query'] = is_array($tax) && [] !== $tax
            ? ['relation' => 'AND', $tax, $taxClause]
            : [$taxClause];
        $metaClause = [
            'relation' => 'OR',
            ['key' => '_visibility',
                'compare' => 'NOT EXISTS'],
            ['key' => '_visibility', 'value' => 'hidden',
                'compare' => '!='],
        ];
        $meta = $args['meta_query'] ?? null;
        $args['meta_query'] = is_array($meta) && [] !== $meta
            ? ['relation' => 'AND', $meta, $metaClause]
            : [$metaClause];
        return $args;
    }

    /* ---------------- oEmbed / RSS -------------------------- */

    /**
     * `oembed_response_data`: non-public product gets no
     * public embed data; inquiry product keeps its embed
     * with every price sign stripped.
     */
    public static function guardOembed(
        mixed $data, mixed $post = null,
        mixed $width = null, mixed $height = null
    ): mixed {
        if (!is_array($data) || !is_object($post)) {
            return $data;
        }
        $type = (string) ($post->post_type ?? '');
        if (!in_array($type,
            ['product', 'product_variation'], true)) {
            return $data;
        }
        $id = (int) ($post->ID ?? 0);
        $state = self::resolveStates([$id])[$id]
            ?? ['public' => false, 'inquiry' => true];
        if (!$state['public']) {
            return [];
        }
        if (!$state['inquiry']) {
            return $data;
        }
        $values = self::collectPriceValues($id);
        $ctx = ['unknown' => [], 'list_removed' => 0];
        $data = self::nullPriceKeys($data, $ctx);
        return self::stripStrings($data, $values);
    }

    /**
     * RSS query: product feeds take only published,
     * publicly-visible products.
     */
    public static function guardFeedQuery(mixed $query): void
    {
        if (!is_object($query)
            || !method_exists($query, 'get')
            || !method_exists($query, 'set')) {
            return;
        }
        $isFeed = method_exists($query, 'is_feed')
            ? (bool) $query->is_feed()
            : !empty($query->is_feed);
        if (!$isFeed) {
            return;
        }
        $types = $query->get('post_type');
        $types = is_array($types) ? $types
            : ('' === (string) $types ? [] : [(string) $types]);
        if (!in_array('product', $types, true)
            && !in_array('any', $types, true)) {
            return;
        }
        $query->set('post_status', ['publish']);
        $clause = [
            'taxonomy' => 'product_visibility',
            'field' => 'slug',
            'terms' => ['exclude-from-catalog',
                'exclude-from-search'],
            'operator' => 'NOT IN',
        ];
        $tax = $query->get('tax_query');
        if (is_array($tax) && [] !== $tax) {
            $tax = 'OR' === strtoupper(
                (string) ($tax['relation'] ?? ''))
                ? ['relation' => 'AND', $tax, $clause]
                : array_merge($tax, [$clause]);
        } else {
            $tax = [$clause];
        }
        $query->set('tax_query', $tax);
    }

    /**
     * `the_content_feed` / `the_excerpt_rss`: inquiry price
     * signs stripped; non-public product text never feeds.
     */
    public static function guardFeedContent(
        mixed $content, mixed $feedType = null
    ): mixed {
        if (!is_string($content)) {
            return $content;
        }
        $post = $GLOBALS['post'] ?? null;
        $id = is_object($post) ? (int) ($post->ID ?? 0) : 0;
        if ($id <= 0 && function_exists('get_the_ID')) {
            $id = (int) get_the_ID();
        }
        if ($id <= 0) {
            return $content;
        }
        $type = is_object($post)
            ? (string) ($post->post_type ?? '') : '';
        if ('' !== $type && !in_array($type,
            ['product', 'product_variation'], true)) {
            return $content;
        }
        $state = self::resolveStates([$id])[$id]
            ?? ['public' => false, 'inquiry' => true];
        if (!$state['public']) {
            return '';
        }
        if (!$state['inquiry']) {
            return $content;
        }
        return self::stripPriceText(
            $content, self::collectPriceValues($id));
    }

    /**
     * `comment_text_rss` (S4): an approved comment quoting
     * the inquiry price must not carry it into the comments
     * feed; a comment on a non-public product feeds no text.
     * The commented post comes from the comment object when
     * WordPress passes it, else the global comment/post.
     */
    public static function guardCommentFeedContent(
        mixed $content, mixed $comment = null
    ): mixed {
        if (!is_string($content)) {
            return $content;
        }
        $commentObj = is_object($comment) ? $comment
            : ($GLOBALS['comment'] ?? null);
        $postId = is_object($commentObj)
            ? (int) ($commentObj->comment_post_ID ?? 0) : 0;
        $post = $GLOBALS['post'] ?? null;
        if ($postId <= 0 && is_object($post)) {
            $postId = (int) ($post->ID ?? 0);
        }
        if ($postId <= 0) {
            return $content;
        }
        $target = function_exists('get_post')
            ? get_post($postId) : null;
        $type = is_object($target)
            ? (string) ($target->post_type ?? '')
            : (is_object($post)
                && $postId === (int) ($post->ID ?? 0)
                ? (string) ($post->post_type ?? '') : '');
        if ('' !== $type && !in_array($type,
            ['product', 'product_variation'], true)) {
            return $content;
        }
        $state = self::resolveStates([$postId])[$postId]
            ?? ['public' => false, 'inquiry' => true];
        if (!$state['public']) {
            return '';
        }
        if (!$state['inquiry']) {
            return $content;
        }
        return self::stripPriceText(
            $content, self::collectPriceValues($postId));
    }

    /**
     * Stored price values for a product (all `_price` rows
     * of a variable parent included), for textual stripping.
     *
     * @return string[]
     */
    public static function collectPriceValues(int $id): array
    {
        $values = [];
        if (!function_exists('get_post_meta')) {
            return $values;
        }
        foreach (['_price', '_regular_price', '_sale_price',
                  '_min_variation_price',
                  '_max_variation_price',
                  '_min_variation_regular_price',
                  '_max_variation_regular_price',
                  '_min_variation_sale_price',
                  '_max_variation_sale_price'] as $key) {
            $rows = get_post_meta($id, $key, false);
            foreach (is_array($rows) ? $rows : [$rows]
                     as $row) {
                if (is_numeric($row) && (float) $row > 0) {
                    $values[] = (string) $row;
                }
            }
        }
        return array_values(array_unique($values));
    }

    /**
     * Strip every textual shape of the given prices: raw,
     * minor-unit multiples, thousand-separated (Latin and
     * Persian separators), Persian/Arabic digits, decimal
     * shapes, and Woo price-amount markup.
     *
     * @param string[] $priceValues
     */
    public static function stripPriceText(
        string $text, array $priceValues
    ): string {
        $variants = [];
        foreach ($priceValues as $value) {
            if (!is_numeric($value) || (float) $value <= 0) {
                continue;
            }
            $number = (float) $value;
            foreach ([$number, $number * 10, $number * 100,
                      $number * 1000] as $n) {
                $int = (string) (int) round($n);
                $variants[] = $int;
                $variants[] = number_format(
                    $n, 0, '.', ',');
                $variants[] = str_replace(
                    ',', '٬', number_format($n, 0, '.', ','));
                $variants[] = number_format(
                    $n, 2, '.', ',');
                $variants[] = $int . '.00';
                $variants[] = $int . '٫۰۰';
            }
        }
        $all = [];
        foreach (array_unique($variants) as $variant) {
            $all[] = $variant;
            $all[] = self::toDigits($variant,
                ['۰', '۱', '۲', '۳', '۴',
                 '۵', '۶', '۷', '۸', '۹']);
            $all[] = self::toDigits($variant,
                ['٠', '١', '٢', '٣', '٤',
                 '٥', '٦', '٧', '٨', '٩']);
        }
        // Longest first so separated forms go before raw.
        usort($all, static fn (string $a, string $b): int
            => strlen($b) <=> strlen($a));
        $text = str_replace($all, '', $text);
        // Leftover Woo price markup (amount already gone).
        $text = (string) preg_replace(
            '#<span[^>]*class="[^"]*'
            . '(?:woocommerce-Price-amount|price)'
            . '[^"]*"[^>]*>(?:(?!</span>).)*</span>#is',
            '', $text);
        return $text;
    }

    /** @param string[] $digits */
    private static function toDigits(
        string $text, array $digits
    ): string {
        return strtr($text, array_combine(
            ['0', '1', '2', '3', '4',
             '5', '6', '7', '8', '9'], $digits));
    }

    /** @param string[] $values */
    private static function stripStrings(
        mixed $node, array $values
    ): mixed {
        if (is_string($node)) {
            return self::stripPriceText($node, $values);
        }
        if (is_array($node) || is_object($node)) {
            foreach (self::entries($node) as $key => $value) {
                $node = self::set($node, $key,
                    self::stripStrings($value, $values));
            }
        }
        return $node;
    }

    /* ---------------- T34 probe ----------------------------- */

    /**
     * Probe: price-like keys (synonym family included, S2)
     * in a sampled response that are not on the §3.11
     * allowlist. Non-empty = red gate.
     *
     * @return string[]
     */
    public static function probeUnknownPriceKeys(
        mixed $data
    ): array {
        $found = [];
        $seen = [];
        $walk = static function (
            mixed $node, int $depth
        ) use (&$walk, &$found, &$seen): void {
            if ($depth > self::MAX_DEPTH
                || (!is_array($node) && !is_object($node))) {
                return;
            }
            if (is_object($node)) {
                $oid = spl_object_id($node);
                if (isset($seen[$oid])) {
                    return;
                }
                $seen[$oid] = true;
            }
            foreach (self::entries($node) as $key => $value) {
                if (self::isUnknownPriceKey((string) $key)) {
                    $found[] = (string) $key;
                }
                $walk($value, $depth + 1);
            }
        };
        $walk($data, 0);
        $found = array_values(array_unique($found));
        sort($found);
        return $found;
    }

    /**
     * Probe: price-like meta keys (case-insensitive, no
     * leading underscore required, synonym family, S1)
     * outside the closed 11-key list (sole exception
     * `_jaam_price_mode`). Non-empty = red gate.
     *
     * @param string[] $metaKeys
     * @return string[]
     */
    public static function probeUnknownMetaKeys(
        array $metaKeys
    ): array {
        $found = [];
        foreach ($metaKeys as $key) {
            $key = (string) $key;
            if (self::isPriceMetaKey($key)
                && !in_array(strtolower($key),
                    self::META_PRICE_KEYS, true)) {
                $found[] = $key;
            }
        }
        $found = array_values(array_unique($found));
        sort($found);
        return $found;
    }

    private static function t(string $text): string
    {
        return function_exists('__')
            ? __($text, 'jaamstore-core') : $text;
    }
}
