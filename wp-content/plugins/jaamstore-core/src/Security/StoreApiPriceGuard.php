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
 * closed 11-key `meta_data` list, fail-closed for any other
 * `^_.*price.*$` meta key except `_jaam_price_mode`); wc/v3
 * list queries are forced to public status for users without
 * `edit_products`; oEmbed (`oembed_response_data`) and RSS
 * (feed query + `the_content_feed`/`the_excerpt_rss`) strip
 * every textual price sign. Hidden/private/draft/pending/
 * trash products never appear in a Store API list; a
 * non-public root product becomes a standard REST 404.
 *
 * Node identification is by key signature only (plan §3.11):
 * product/variation, cart item, cart, collection-data; term
 * nodes (category/brand/tag/attribute) are never products.
 * State reads are batched: one resolver call per response,
 * cache priming in chunks of at most 100, per-request memo.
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
     * Late priority 9999 on response rewrites so extension
     * data added by ordinary filters is scrubbed too.
     *
     * @return array<int,array{hook:string,type:string,
     *     priority:int,args:int,callback:string}>
     */
    public static function hookManifest(): array
    {
        $rows = [
            ['rest_post_dispatch', 'filter', 9999, 3,
                'guardRestPostDispatch'],
            ['woocommerce_add_to_cart_validation', 'filter',
                10, 6, 'guardAddToCart'],
            ['woocommerce_store_api_validate_add_to_cart',
                'action', 10, 2, 'guardStoreValidateAddToCart'],
            ['woocommerce_cart_loaded_from_session', 'action',
                10, 1, 'guardCartLoaded'],
            ['woocommerce_store_api_cart_errors', 'action',
                10, 2, 'guardCartErrors'],
            ['woocommerce_rest_prepare_product_object',
                'filter', 9999, 3, 'guardWcPrepare'],
            ['woocommerce_rest_prepare_product_variation_object',
                'filter', 9999, 3, 'guardWcPrepare'],
            ['woocommerce_rest_product_object_query', 'filter',
                9999, 2, 'guardWcQuery'],
            ['woocommerce_rest_product_variation_object_query',
                'filter', 9999, 2, 'guardWcQuery'],
            ['oembed_response_data', 'filter', 9999, 4,
                'guardOembed'],
            ['pre_get_posts', 'action', 10, 1, 'guardFeedQuery'],
            ['the_content_feed', 'filter', 9999, 2,
                'guardFeedContent'],
            ['the_excerpt_rss', 'filter', 9999, 1,
                'guardFeedContent'],
        ];
        return array_map(static fn (array $r): array => [
            'hook' => $r[0], 'type' => $r[1],
            'priority' => $r[2], 'args' => $r[3],
            'callback' => $r[4],
        ], $rows);
    }

    public static function register(): void
    {
        if (!function_exists('add_filter')) {
            return;
        }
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
        if (!is_object($post)) {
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
     * `rest_post_dispatch` handler, scoped to wc/store only;
     * every other namespace passes through untouched. The
     * Store API route itself is never closed.
     */
    public static function guardRestPostDispatch(
        mixed $response, mixed $server = null,
        mixed $request = null
    ): mixed {
        $route = is_object($request)
            && method_exists($request, 'get_route')
            ? (string) $request->get_route() : '';
        if (!preg_match('#^/wc/store/v\d+/#', $route)
            || !is_object($response)
            || !method_exists($response, 'get_data')
            || !method_exists($response, 'set_data')) {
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
            $id = (int) self::get($node, 'id');
            if ($id > 0) {
                $ids[$id] = $id;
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
                if ('cart_item' === self::nodeKind($item)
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
                && 'total_sales' !== $name) {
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

    private static function nodeKind(mixed $node): string
    {
        if (!is_array($node) && !is_object($node)) {
            return 'other';
        }
        $id = self::get($node, 'id');
        $hasId = is_int($id) && $id > 0;
        if (self::has($node, 'price_range') && !$hasId
            && (self::has($node, 'attribute_counts')
                || self::has($node, 'rating_counts')
                || self::has($node, 'stock_status_counts')
                || self::has($node, 'taxonomy_counts')
                || self::rangeHasMinPrice(
                    self::get($node, 'price_range')))) {
            return 'collection';
        }
        $totals = self::get($node, 'totals');
        if (is_array(self::get($node, 'items'))
            && (is_array($totals) || is_object($totals))
            && self::has($totals, 'total_price')) {
            return 'cart';
        }
        $key = self::get($node, 'key');
        if (is_string($key) && '' !== $key && $hasId
            && self::has($node, 'quantity')
            && self::has($node, 'prices')
            && (is_array($totals) || is_object($totals))
            && (self::has($totals, 'line_total')
                || self::has($totals, 'line_subtotal'))) {
            return 'cart_item';
        }
        if ($hasId
            && (self::has($node, 'prices')
                || self::has($node, 'price_html'))
            && (self::has($node, 'sku')
                || self::has($node, 'catalog_visibility')
                || self::has($node, 'permalink'))) {
            return 'product';
        }
        return 'other';
    }

    private static function rangeHasMinPrice(
        mixed $range
    ): bool {
        return (is_array($range) || is_object($range))
            && self::has($range, 'min_price');
    }

    /**
     * @param array<int,array{public:bool,inquiry:bool}> $states
     * @return array{public:bool,inquiry:bool}
     */
    private static function nodeState(
        mixed $node, array $states
    ): array {
        $id = (int) self::get($node, 'id');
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

    private static function isPriceKey(string $key): bool
    {
        return (bool) preg_match(
            '/price|amount|total/i', $key);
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
     * editing stays in the classic admin. Non-public nodes
     * keep native wc/v3 permission behaviour.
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
        $state = is_object($object)
            ? self::stateFromObject($object)
            : (self::resolveStates([(int) ($data['id'] ?? 0)])
                [(int) ($data['id'] ?? 0)]
                ?? ['public' => false, 'inquiry' => true]);
        if (!$state['inquiry']) {
            return $response;
        }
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
                static function ($row) use (&$unknown): bool {
                    $key = self::metaRowKey($row);
                    if (null === $key) {
                        return true;
                    }
                    if (in_array(
                        $key, self::META_PRICE_KEYS, true)) {
                        return false;
                    }
                    if ('_jaam_price_mode' !== $key
                        && preg_match('/^_.*price.*$/', $key)) {
                        // Fail closed + probe-red (T34).
                        $unknown[] = $key;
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
     * explicitly limited to public status (guest/customer
     * never see private/draft/pending/trash).
     */
    public static function guardWcQuery(
        mixed $args, mixed $request = null
    ): mixed {
        if (!is_array($args)) {
            return $args;
        }
        $canEdit = function_exists('current_user_can')
            && current_user_can('edit_products');
        if (!$canEdit) {
            $args['post_status'] = ['publish'];
        }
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
        if (!in_array('product', $types, true)) {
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
                  '_max_variation_price'] as $key) {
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
     * Probe: price-pattern keys in a sampled response that
     * are not on the §3.11 allowlist. Non-empty = red gate.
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
     * Probe: meta keys matching `^_.*price.*$` outside the
     * closed 11-key list (sole exception `_jaam_price_mode`).
     * Non-empty = red gate until listed in plan §3.11.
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
            if ('_jaam_price_mode' !== $key
                && preg_match('/^_.*price.*$/', $key)
                && !in_array(
                    $key, self::META_PRICE_KEYS, true)) {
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
