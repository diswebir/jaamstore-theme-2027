<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

use JaamStoreCore\Session\SessionLifecycle;
use JaamStoreCore\Session\SessionStore;

/**
 * /state + wishlist/compare toggle/clear (JS-P6-T07;
 * 00/04 §5 table, 06/01 §3.3/§4.3). GET /state for a
 * session-less guest creates NOTHING (no jaam row, no Woo
 * session, no Set-Cookie) and returns the governing empty
 * StateDTO + fresh nonce. Mutations create the session on
 * first POST (rate-capped), CAS the lists, caps 100/4 are
 * explicit 422s, invalid ids are pruned from stored lists.
 */
final class StateEndpoint
{
    public function __construct(
        private SessionLifecycle $lifecycle,
        private SessionStore $store,
        private RestGuard $guard,
    ) {
    }

    public static function fromGlobals(): self
    {
        global $wpdb;
        return new self(
            SessionLifecycle::fromGlobals(),
            new SessionStore($wpdb),
            RestGuard::fromGlobals()
        );
    }

    // ---- permission callbacks (names locked by 00/04 §5) ----

    public static function canReadState(object $request): mixed
    {
        $allowed = RestGuard::allowedOrigin(RestGuard::liveConfig());
        if (!RestGuard::originOk($_SERVER, $allowed, false)) {
            return self::wpError('forbidden');
        }
        // Nonce-less recovery read (§3.3): restore the user
        // from the auth cookie for this read-only GET only.
        if (0 === (function_exists('get_current_user_id')
                ? (int) get_current_user_id() : 0)
            && function_exists('wp_validate_auth_cookie')
            && function_exists('wp_set_current_user')) {
            $userId = wp_validate_auth_cookie('', 'logged_in');
            if (is_int($userId) && $userId > 0) {
                wp_set_current_user($userId);
            }
        }
        return true;
    }

    public static function canMutateState(object $request): mixed
    {
        return self::mutationGate($request);
    }

    /** Origin + nonce gate shared by state/cart mutations. */
    public static function mutationGate(object $request): mixed
    {
        $allowed = RestGuard::allowedOrigin(RestGuard::liveConfig());
        if (!RestGuard::originOk($_SERVER, $allowed, true)) {
            return self::wpError('forbidden');
        }
        if (!RestGuard::nonceValid($request)) {
            // Missing/invalid nonce in every identity state is
            // nonce_expired so the client runs one recovery
            // (§3.3/§5.1); a present-but-stale nonce with an
            // auth cookie is mapped in rest_post_dispatch.
            return self::wpError('nonce_expired');
        }
        return true;
    }

    public static function wpError(string $code): mixed
    {
        if (class_exists('WP_Error')) {
            return new \WP_Error($code, $code, [
                'status' => RestGuard::statusFor($code),
                'jaam_governing' => true,
            ]);
        }
        return false;
    }

    // ---- handlers ----

    public function getState(object $request): mixed
    {
        $identity = $this->lifecycle->resolve();
        $scope = 'user' === $identity['kind']
            ? 'user:' . $identity['user_id']
            : (null !== $identity['row']
                ? 'guest:' . $identity['row']['session_hash'] : null);
        // §3.3 rate; counter failure keeps serving state (§6.3).
        $retry = $this->guard->rateCheck('state', $_SERVER, $scope, true);
        if (null !== $retry) {
            return RestGuard::error('rate_limited', [], [], $retry);
        }
        $nonce = function_exists('wp_create_nonce')
            ? (string) wp_create_nonce('wp_rest') : '';
        $hasSession = null !== $identity['row']
            || 'user' === $identity['kind']
            || WooSessionInitializer::requestHasWooSession();
        if (!$hasSession) {
            // Session-less guest: empty governing shape, fresh
            // nonce in body + header, zero cookies/rows (§3.3).
            return RestGuard::respond(
                ['data' => ['wishlist_ids' => [], 'compare_ids' => [],
                            'cart' => CartDto::empty(),
                            'nonce' => $nonce]],
                200,
                ['X-WP-Nonce' => $nonce]
            );
        }
        if (!WooSessionInitializer::init()) {
            return RestGuard::error('core_unavailable');
        }
        $row = $identity['row'];
        $wishlist = $this->prune($row['wishlist'] ?? []);
        $compare = $this->prune($row['compare'] ?? []);
        return RestGuard::respond(
            ['data' => ['wishlist_ids' => $wishlist,
                        'compare_ids' => $compare,
                        'cart' => CartDto::fromWooCart(),
                        'nonce' => $nonce]],
            200,
            ['X-WP-Nonce' => $nonce]
        );
    }

    public function toggleWishlist(object $request): mixed
    {
        return $this->toggle($request, 'wishlist');
    }

    public function toggleCompare(object $request): mixed
    {
        return $this->toggle($request, 'compare');
    }

    public function clearWishlist(object $request): mixed
    {
        return $this->clear($request, 'wishlist');
    }

    public function clearCompare(object $request): mixed
    {
        return $this->clear($request, 'compare');
    }

    private function toggle(object $request, string $list): mixed
    {
        $body = RestGuard::jsonBody($request);
        if (null === $body) {
            return RestGuard::error('validation_failed',
                ['body' => 'بدنه درخواست معتبر نیست.']);
        }
        $fields = RestGuard::bodyErrors($body, ['product_id' => 'int']);
        if (!isset($body['product_id'])) {
            $fields['product_id'] = 'شناسه محصول لازم است.';
        }
        if ([] !== $fields) {
            return RestGuard::error('validation_failed', $fields);
        }
        $productId = (int) $body['product_id'];
        if (null === self::listableProduct($productId)) {
            return RestGuard::error('not_found');
        }
        $cap = 'wishlist' === $list
            ? SessionStore::WISHLIST_CAP : SessionStore::COMPARE_CAP;
        $active = false;
        $result = $this->mutateLists($request, 'toggle',
            static function (array $wish, array $compare)
            use ($list, $productId, $cap, &$active): array {
                $ids = 'wishlist' === $list ? $wish : $compare;
                $toggled = SessionStore::toggleList($ids, $productId, $cap);
                if (isset($toggled['error'])) {
                    return $toggled;
                }
                $active = $toggled['active'];
                return 'wishlist' === $list
                    ? [$toggled['ids'], $compare]
                    : [$wish, $toggled['ids']];
            });
        if (isset($result['response'])) {
            return $result['response'];
        }
        return RestGuard::respond(['data' => [
            'product_id' => $productId,
            'ids' => $result['row'][$list],
            'active' => $active,
        ]]);
    }

    private function clear(object $request, string $list): mixed
    {
        $body = RestGuard::jsonBody($request);
        if (null === $body || [] !== RestGuard::bodyErrors($body, [])) {
            return RestGuard::error('validation_failed',
                ['body' => 'این درخواست بدنه نمی‌پذیرد.']);
        }
        $result = $this->mutateLists($request, 'clear',
            static fn (array $wish, array $compare): array =>
                'wishlist' === $list ? [[], $compare] : [$wish, []]);
        if (isset($result['response'])) {
            return $result['response'];
        }
        return RestGuard::respond(['data' => [
            'product_id' => null, 'ids' => [], 'active' => false,
        ]]);
    }

    /**
     * Rate + session-ensure + CAS for a list mutation.
     * Counter failure is fail-closed (§6.3): no change applied.
     *
     * @return array{row?:array,response?:mixed}
     */
    private function mutateLists(
        object $request, string $surface, callable $mutator
    ): array {
        $identity = $this->lifecycle->resolve();
        $scope = 'user' === $identity['kind']
            ? 'user:' . $identity['user_id']
            : (null !== $identity['row']
                ? 'guest:' . $identity['row']['session_hash'] : null);
        $retry = $this->guard->rateCheck($surface, $_SERVER, $scope);
        if (null !== $retry) {
            return ['response' => RestGuard::error(
                'rate_limited', [], [], $retry)];
        }
        $mayCreate = true;
        if (null === $identity['row'] && 'user' !== $identity['kind']) {
            // Session creation caps (§5.4): existing session is
            // untouched when the cap is hit.
            foreach (['session_create_hour', 'session_create_day'] as $capSurface) {
                $capRetry = $this->guard->rateCheck(
                    $capSurface, $_SERVER, null);
                if (null !== $capRetry) {
                    return ['response' => RestGuard::error(
                        'rate_limited', [], [], $capRetry)];
                }
            }
        }
        $ensured = $this->lifecycle->ensureForMutation($mayCreate);
        if (null === $ensured) {
            return ['response' => RestGuard::error('core_unavailable')];
        }
        $prune = fn (array $ids): array => $this->prune($ids);
        $result = $this->store->mutate(
            $ensured['row']['session_hash'],
            static function (array $wish, array $compare)
            use ($mutator, $prune): array {
                $next = $mutator($prune($wish), $prune($compare));
                return $next;
            }
        );
        if (!$result['ok']) {
            $code = $result['error'] ?? 'internal';
            return ['response' => RestGuard::error(
                $code, [],
                null !== $result['cap'] ? ['cap' => $result['cap']] : []
            )];
        }
        return ['row' => $result['row']];
    }

    /** Drop deleted/unpublished/hidden ids (§4.3). */
    private function prune(array $ids): array
    {
        return array_values(array_filter(
            $ids,
            static fn (int $id): bool => null !== self::listableProduct($id)
        ));
    }

    /** Published + observable product, or null (§4.3/§6.1.1). */
    public static function listableProduct(int $productId): ?object
    {
        if ($productId <= 0 || !function_exists('wc_get_product')) {
            return null;
        }
        $product = wc_get_product($productId);
        if (!is_object($product)
            || (method_exists($product, 'get_status')
                && 'publish' !== (string) $product->get_status())
            || (method_exists($product, 'get_catalog_visibility')
                && 'hidden' === (string) $product->get_catalog_visibility())) {
            return null;
        }
        return $product;
    }
}
