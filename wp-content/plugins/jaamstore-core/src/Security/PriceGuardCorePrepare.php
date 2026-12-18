<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

/**
 * StoreApiPriceGuard seam: Core wp/v2 prepare/search + Abilities scrub.
 * Methods moved verbatim from StoreApiPriceGuard at fix
 * round 2 integration (ADR-027 capped seams); behaviour
 * is locked by Phase3Fix2ATest/Phase3CTest. Private
 * state/constants stay on the using class.
 */
trait PriceGuardCorePrepare
{
    /**
     * `rest_prepare_product` / `_variation`: core wp/v2
     * product responses carry title/content/excerpt text
     * and registered meta, no standard price field. An
     * inquiry product loses every textual price shape and
     * synonym/numeric meta for every role; a non-public
     * (hidden/draft/private) product is a blank shell for
     * users without `edit_products` (the list/search query
     * filters exclude it outright); editors keep hidden
     * products, classic-admin parity.
     */
    public static function guardCorePrepare(
        mixed $response, mixed $post = null,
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
        if ($id <= 0 && is_object($post)) {
            $id = (int) ($post->ID ?? 0);
        }
        $state = self::resolveStates([$id])[$id]
            ?? ['public' => false, 'inquiry' => true];
        $canEdit = function_exists('current_user_can')
            && current_user_can('edit_products');
        if ($state['public'] && !$state['inquiry']) {
            return $response;
        }
        if (!$state['public'] && $canEdit
            && !$state['inquiry']) {
            return $response;
        }
        $ctx = ['unknown' => [], 'list_removed' => 0];
        $values = array_merge(
            $id > 0 ? self::collectPriceValues($id) : [],
            self::collectKeyedValues($data),
            self::collectExtensionValues($data));
        if (!$state['public'] && !$canEdit) {
            foreach (['title', 'content', 'excerpt'] as $key) {
                if (isset($data[$key])
                    && (is_array($data[$key])
                        || is_object($data[$key]))) {
                    $data[$key] = self::set(
                        $data[$key], 'rendered', '');
                    if (self::has($data[$key], 'protected')) {
                        $data[$key] = self::set(
                            $data[$key], 'protected', true);
                    }
                } elseif (isset($data[$key])) {
                    $data[$key] = '';
                }
            }
            foreach (['slug', 'link', 'guid'] as $key) {
                if (isset($data[$key])
                    && (is_array($data[$key])
                        || is_object($data[$key]))) {
                    $data[$key] = self::set(
                        $data[$key], 'rendered', '');
                } elseif (isset($data[$key])) {
                    $data[$key] = '';
                }
            }
            $data['meta'] = [];
            if (isset($data['_links'])) {
                $data['_links'] = [];
            }
            if (isset($data['featured_media'])) {
                $data['featured_media'] = 0;
            }
        }
        if (isset($data['meta'])
            && (is_array($data['meta'])
                || is_object($data['meta']))) {
            $data['meta'] = self::scrubMetaAssoc(
                $data['meta'], $values, $ctx);
        }
        if (isset($data['meta_data'])
            && is_array($data['meta_data'])) {
            $data['meta_data'] = self::scrubMetaData(
                $data['meta_data'], $values, $ctx);
        }
        foreach ($data as $key => $value) {
            $name = (string) $key;
            if (in_array($name, ['title', 'content',
                    'excerpt', 'guid', 'meta', 'meta_data'],
                    true)) {
                continue;
            }
            if ((is_array($value) || is_object($value))
                && !in_array($name,
                    self::STRUCTURAL_KEYS, true)) {
                $data[$key] = self::nullPriceKeys($value, $ctx);
                continue;
            }
            if (self::isPriceKey($name, $value, true)
                && !in_array($name,
                    self::SAFE_PRICE_KEYS, true)) {
                $ctx['unknown'][] = $name;
                $data[$key] = null;
            }
        }
        if (isset($data['extensions'])) {
            $data['extensions'] = self::nullUnknownNumeric(
                $data['extensions'], $ctx);
        }
        if (array_key_exists('price_range', $data)) {
            $data['price_range'] = null;
        }
        $data = self::nullTopUnknownNumeric($data, $ctx);
        $values = array_values(array_unique($values));
        if ([] !== $values) {
            $data = self::stripNodeStrings($data, $values);
        }
        if ([] !== $ctx['unknown']) {
            error_log('[jaamstore] price guard neutralised '
                . 'unknown wp/v2 price key(s): '
                . implode(',', array_unique($ctx['unknown'])));
        }
        if ($isResponse) {
            $response->set_data($data);
            return $response;
        }
        return $data;
    }

    /**
     * `rest_prepare_search_result`: inquiry product titles
     * lose the price text; non-public products are blanked
     * for non-editors (the search query filter also
     * excludes hidden products). Blog results untouched.
     */
    public static function guardSearchPrepare(
        mixed $response, mixed $post = null,
        mixed $request = null
    ): mixed {
        $isResponse = is_object($response)
            && method_exists($response, 'get_data')
            && method_exists($response, 'set_data');
        $data = $isResponse ? $response->get_data() : $response;
        if (!is_array($data)) {
            return $response;
        }
        $subtype = (string) ($data['subtype'] ?? '');
        $postType = is_object($post)
            ? (string) ($post->post_type ?? '') : '';
        if (!in_array($subtype,
                ['product', 'product_variation'], true)
            && !in_array($postType,
                ['product', 'product_variation'], true)) {
            return $response;
        }
        $id = self::nodeId($data);
        if ($id <= 0 && is_object($post)) {
            $id = (int) ($post->ID ?? 0);
        }
        $state = self::resolveStates([$id])[$id]
            ?? ['public' => false, 'inquiry' => true];
        $canEdit = function_exists('current_user_can')
            && current_user_can('edit_products');
        if ($state['public'] && !$state['inquiry']) {
            return $response;
        }
        if (!$state['public'] && !$canEdit) {
            if (isset($data['title'])) {
                $data['title'] = '';
            }
            if (isset($data['url'])) {
                $data['url'] = '';
            }
        } elseif ($state['inquiry']
            && isset($data['title'])
            && is_string($data['title'])) {
            $data['title'] = self::stripPriceText(
                $data['title'],
                $id > 0 ? self::collectPriceValues($id) : []);
        }
        if ($isResponse) {
            $response->set_data($data);
            return $response;
        }
        return $data;
    }

    /**
     * R9 abilities output (products-query): candidate
     * product nodes keep their shape; inquiry and
     * non-public-without-edit prices are scrubbed, synonym
     * keys are nulled even on public products (seller
     * surface, no public-price loss).
     */
    public static function scrubAbilityData(mixed $data): mixed
    {
        $ids = [];
        $seen = [];
        self::collectCandidateIds($data, 0, $seen, $ids);
        $states = [] === $ids ? []
            : self::resolveStates(array_values($ids));
        $ctx = ['unknown' => [], 'list_removed' => 0];
        $seen = [];
        $out = self::transformAbility(
            $data, 0, $seen, $states, $ctx);
        if ([] !== $ctx['unknown']) {
            error_log('[jaamstore] price guard neutralised '
                . 'unknown ability price key(s): '
                . implode(',', array_unique($ctx['unknown'])));
        }
        return $out;
    }

    /** @param array<int,int> $ids */
    private static function collectCandidateIds(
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
        if (self::isCandidateNode($node)) {
            $id = self::nodeId($node);
            $ids[$id] = $id;
        }
        foreach (self::entries($node) as $value) {
            self::collectCandidateIds(
                $value, $depth + 1, $seen, $ids);
        }
    }

    private static function isCandidateNode(mixed $node): bool
    {
        if (self::nodeId($node) <= 0) {
            return false;
        }
        foreach (self::entries($node) as $name => $value) {
            if (in_array((string) $name,
                    ['prices', 'price_html', 'price_range',
                        'title', 'content', 'excerpt'],
                    true)
                || (is_scalar($value)
                    && self::isPriceKey(
                        (string) $name, $value, true)
                    && !in_array((string) $name,
                        self::SAFE_PRICE_KEYS, true))) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int,array{public:bool,inquiry:bool}> $states
     * @param array{unknown:string[],list_removed:int} $ctx
     */
    private static function transformAbility(
        mixed $node, int $depth, array &$seen,
        array $states, array &$ctx
    ): mixed {
        if (!is_array($node) && !is_object($node)) {
            return $node;
        }
        if ($depth > self::MAX_DEPTH) {
            return null;
        }
        if (is_object($node)) {
            $oid = spl_object_id($node);
            if (isset($seen[$oid])) {
                return $node;
            }
            $seen[$oid] = true;
        }
        foreach (self::entries($node) as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $node = self::set($node, $key,
                    self::transformAbility(
                        $value, $depth + 1, $seen, $states,
                        $ctx));
            }
        }
        if (!self::isCandidateNode($node)) {
            if (self::has($node, 'price_range')) {
                $node = self::set($node, 'price_range', null);
            }
            return $node;
        }
        $id = self::nodeId($node);
        $state = $states[$id]
            ?? ['public' => false, 'inquiry' => true];
        $canEdit = function_exists('current_user_can')
            && current_user_can('edit_products');
        $full = $state['inquiry']
            || (!$state['public'] && !$canEdit);
        $values = array_merge(
            $id > 0 ? self::collectPriceValues($id) : [],
            self::collectKeyedValues($node),
            self::collectExtensionValues($node));
        $metaValues = [];
        if (is_array(self::get($node, 'meta_data'))) {
            $node = self::set($node, 'meta_data',
                self::scrubMetaData(
                    self::get($node, 'meta_data'),
                    $metaValues, $ctx));
            $values = array_merge($values, $metaValues);
        }
        if (is_array(self::get($node, 'meta'))
            || is_object(self::get($node, 'meta'))) {
            $node = self::set($node, 'meta',
                self::scrubMetaAssoc(
                    self::get($node, 'meta'),
                    $metaValues, $ctx));
            $values = array_merge($values, $metaValues);
        }
        foreach (self::entries($node) as $key => $value) {
            $name = (string) $key;
            if ($full && in_array($name,
                    ['price', 'regular_price', 'sale_price',
                        'price_html'], true)
                && is_scalar($value)) {
                $node = self::set($node, $key, '');
                continue;
            }
            if (in_array($name,
                    ['price', 'regular_price', 'sale_price',
                        'price_html', 'prices'], true)
                && !$full) {
                continue; // public standard price stays
            }
            if ((is_array($value) || is_object($value))
                && !in_array($name,
                    self::STRUCTURAL_KEYS, true)
                && 'meta' !== $name) {
                $node = self::set($node, $key,
                    self::nullPriceKeys($value, $ctx));
                continue;
            }
            if (self::isPriceKey($name, $value, true)
                && !in_array($name,
                    self::SAFE_PRICE_KEYS, true)) {
                if (self::isUnknownPriceKey(
                    $name, $value, true)) {
                    $ctx['unknown'][] = $name;
                }
                $node = self::set($node, $key, null);
            }
        }
        if (self::has($node, 'extensions')) {
            $node = self::set($node, 'extensions',
                self::nullUnknownNumeric(
                    self::get($node, 'extensions'), $ctx));
        }
        $node = self::nullTopUnknownNumeric($node, $ctx);
        if ($full && [] !== $values) {
            $node = self::stripNodeStrings(
                $node, array_values(array_unique($values)));
        }
        return $node;
    }

    /* ---------------- oEmbed / RSS -------------------------- */
}
