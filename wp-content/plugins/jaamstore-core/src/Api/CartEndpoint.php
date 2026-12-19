<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

use JaamStoreCore\Catalog\InquiryWall;
use JaamStoreCore\Session\IdempotencyStore;
use JaamStoreCore\Session\SessionLifecycle;

/**
 * /cart/add + /cart/update (JS-P6-T08; 00/04 §5, 06/01 §6.1).
 * Woo cart is the only truth; every validation runs BEFORE
 * WC()->cart->add_to_cart() and every failure leaves the cart
 * untouched. Inquiry/grouped/external never enter the cart
 * from here; the phase-5 inquiry wall (incl. grouped-child
 * recursion) decides, so no stored price can leak or sell.
 */
final class CartEndpoint
{
    public const MAX_QTY = 20;

    public function __construct(
        private SessionLifecycle $lifecycle,
        private RestGuard $guard,
        private IdempotencyStore $idempotency,
    ) {
    }

    public static function fromGlobals(): self
    {
        global $wpdb;
        return new self(
            SessionLifecycle::fromGlobals(),
            RestGuard::fromGlobals(),
            new IdempotencyStore($wpdb)
        );
    }

    public static function canMutateCart(object $request): mixed
    {
        return StateEndpoint::mutationGate($request);
    }

    public function add(object $request): mixed
    {
        $body = RestGuard::jsonBody($request);
        if (null === $body) {
            return RestGuard::error('validation_failed',
                ['body' => 'بدنه درخواست معتبر نیست.']);
        }
        $fields = RestGuard::bodyErrors($body, [
            'product_id' => 'int', 'variation_id' => 'int',
            'attributes' => 'object', 'quantity' => 'int',
        ]);
        foreach (['product_id', 'quantity'] as $required) {
            if (!isset($body[$required])) {
                $fields[$required] = 'این فیلد لازم است.';
            }
        }
        $key = method_exists($request, 'get_header')
            ? $request->get_header('Idempotency-Key') : null;
        if (!IdempotencyStore::keyValid(is_string($key) ? $key : null)) {
            $fields['idempotency_key'] = 'کلید یکتایی درخواست معتبر نیست.';
        }
        if ([] !== $fields) {
            return RestGuard::error('validation_failed', $fields);
        }

        $session = $this->ensureSession();
        if (isset($session['response'])) {
            return $session['response'];
        }
        $scope = $session['scope'];
        $bodyHash = IdempotencyStore::bodyHash($body);
        // Replay/conflict answers are not rate-counted (§5.4).
        $peek = $this->idempotency->peek($scope, $key, $bodyHash);
        if (null !== $peek) {
            return $this->idempotencyOutcome($peek);
        }
        $retry = $this->guard->rateCheck('cart', $_SERVER, $scope);
        if (null !== $retry) {
            return RestGuard::error('rate_limited', [], [], $retry);
        }
        if (!WooSessionInitializer::init()) {
            return RestGuard::error('core_unavailable');
        }
        $claim = $this->idempotency->claim($scope, 'cart', $key, $bodyHash);
        if ('claimed' !== $claim['outcome']) {
            return $this->idempotencyOutcome($claim);
        }
        $result = $this->executeAdd($body);
        if (isset($result['error'])) {
            // No cart effect happened: free the key for a
            // corrected retry under a fresh intent.
            $this->idempotency->release($scope, $key, $claim['owner']);
            return $result['error'];
        }
        $payload = ['data' => $result['cart']];
        if (!$this->idempotency->complete(
            $scope, $key, $claim['owner'], $payload)) {
            // Cart effect already happened; a failed complete
            // is logged, never silently ignored (fix1 #10).
            error_log('jaamstore cart idempotency complete failed');
        }
        return RestGuard::respond($payload);
    }

    public function update(object $request): mixed
    {
        $body = RestGuard::jsonBody($request);
        if (null === $body) {
            return RestGuard::error('validation_failed',
                ['body' => 'بدنه درخواست معتبر نیست.']);
        }
        $fields = RestGuard::bodyErrors($body, [
            'cart_item_key' => 'string', 'quantity' => 'int',
        ]);
        foreach (['cart_item_key', 'quantity'] as $required) {
            if (!isset($body[$required])) {
                $fields[$required] = 'این فیلد لازم است.';
            }
        }
        if ([] !== $fields) {
            return RestGuard::error('validation_failed', $fields);
        }
        $session = $this->ensureSession();
        if (isset($session['response'])) {
            return $session['response'];
        }
        $retry = $this->guard->rateCheck('cart', $_SERVER, $session['scope']);
        if (null !== $retry) {
            return RestGuard::error('rate_limited', [], [], $retry);
        }
        if (!WooSessionInitializer::init()) {
            return RestGuard::error('core_unavailable');
        }
        $cart = WC()->cart;
        $lineKey = (string) $body['cart_item_key'];
        $line = $cart->get_cart_item($lineKey);
        if (!is_array($line) || [] === $line) {
            return RestGuard::error('not_found');
        }
        $quantity = (int) $body['quantity'];
        if ($quantity < 0 || $quantity > self::MAX_QTY) {
            return RestGuard::error('quantity_cap', [],
                ['cap' => self::MAX_QTY]);
        }
        if (0 === $quantity) {
            $cart->remove_cart_item($lineKey);
            WooSessionInitializer::drainNotices();
            return RestGuard::respond(['data' => CartDto::fromWooCart()]);
        }
        $product = $line['data'] ?? null;
        $stockError = self::stockError($product, $quantity);
        if (null !== $stockError) {
            return $stockError;
        }
        $cart->set_quantity($lineKey, $quantity, true);
        WooSessionInitializer::drainNotices();
        return RestGuard::respond(['data' => CartDto::fromWooCart()]);
    }

    // ---- §6.1 validation + Woo add ----

    /** @return array{cart?:array,error?:mixed} */
    private function executeAdd(array $body): array
    {
        $productId = (int) $body['product_id'];
        $variationId = isset($body['variation_id'])
            ? (int) $body['variation_id'] : 0;
        $attributes = isset($body['attributes']) && is_array($body['attributes'])
            ? $body['attributes'] : [];
        $quantity = (int) $body['quantity'];

        // 1. exists, published, observable.
        $product = StateEndpoint::listableProduct($productId);
        if (null === $product) {
            return ['error' => RestGuard::error('not_found')];
        }
        $type = method_exists($product, 'get_type')
            ? (string) $product->get_type() : '';
        // 2. inquiry (recursive wall) / grouped / external /
        //    not purchasable.
        if (in_array($type, ['grouped', 'external'], true)
            || InquiryWall::isInquiryProduct($product, $productId, $type)
            || (method_exists($product, 'is_purchasable')
                && !$product->is_purchasable())) {
            return ['error' => RestGuard::error('not_purchasable')];
        }
        // 3. variation discipline.
        $target = $product;
        if ('variable' === $type) {
            $variation = $variationId > 0
                ? wc_get_product($variationId) : null;
            if (!is_object($variation)
                || (method_exists($variation, 'get_parent_id')
                    && (int) $variation->get_parent_id() !== $productId)
                || !self::attributesMatch($variation, $attributes)) {
                return ['error' => RestGuard::error('invalid_variation')];
            }
            if (InquiryWall::priceModeInquiry($variationId)
                || (method_exists($variation, 'is_purchasable')
                    && !$variation->is_purchasable())) {
                return ['error' => RestGuard::error('not_purchasable')];
            }
            $target = $variation;
        } elseif ($variationId > 0 || [] !== $attributes) {
            return ['error' => RestGuard::error('invalid_variation')];
        }
        // 4. quantity 1..20 incl. what's already in the cart.
        if ($quantity < 1 || $quantity > self::MAX_QTY) {
            return ['error' => RestGuard::error('quantity_cap', [],
                ['cap' => self::MAX_QTY])];
        }
        $existing = 0;
        foreach ((array) WC()->cart->get_cart() as $line) {
            if ((int) ($line['product_id'] ?? 0) === $productId
                && (int) ($line['variation_id'] ?? 0) === $variationId) {
                $existing += (int) ($line['quantity'] ?? 0);
            }
        }
        if ($existing + $quantity > self::MAX_QTY) {
            return ['error' => RestGuard::error('quantity_cap', [],
                ['cap' => self::MAX_QTY])];
        }
        // 5. stock / backorder per Woo settings.
        $stockError = self::stockError($target, $existing + $quantity);
        if (null !== $stockError) {
            return ['error' => $stockError];
        }
        // 6/7. price is Woo's; add through Woo only.
        $variationData = [];
        foreach ($attributes as $name => $value) {
            $variationData[(string) $name] = (string) $value;
        }
        $added = WC()->cart->add_to_cart(
            $productId, $quantity, $variationId, $variationData);
        $notices = WooSessionInitializer::drainNotices();
        if (false === $added || '' === (string) $added) {
            $code = in_array('error', $notices, true)
                && method_exists($target, 'is_in_stock')
                && !$target->is_in_stock()
                ? 'out_of_stock' : 'internal';
            return ['error' => RestGuard::error($code)];
        }
        return ['cart' => CartDto::fromWooCart()];
    }

    /**
     * Sent attribute_* mapping must exactly match the
     * variation combination: no missing, extra or mismatched
     * keys; "any" ('') variation attributes need a sent value.
     */
    public static function attributesMatch(
        object $variation, array $sent
    ): bool {
        $expected = method_exists($variation, 'get_attributes')
            ? (array) $variation->get_attributes() : [];
        $normalised = [];
        foreach ($sent as $name => $value) {
            if (!is_string($name) || !is_string($value)
                || !str_starts_with($name, 'attribute_')) {
                return false;
            }
            $normalised[$name] = $value;
        }
        if (count($normalised) !== count($expected)) {
            return false;
        }
        foreach ($expected as $name => $value) {
            if (!array_key_exists($name, $normalised)
                || '' === $normalised[$name]
                || ('' !== (string) $value
                    && $normalised[$name] !== (string) $value)) {
                return false;
            }
        }
        return true;
    }

    /** out_of_stock / insufficient_stock error or null (§6.1.5). */
    public static function stockError(?object $product, int $wanted): mixed
    {
        if (!is_object($product)) {
            return RestGuard::error('not_found');
        }
        if (method_exists($product, 'is_in_stock')
            && !$product->is_in_stock()) {
            return RestGuard::error('out_of_stock');
        }
        if (method_exists($product, 'managing_stock')
            && $product->managing_stock()
            && method_exists($product, 'get_stock_quantity')) {
            $available = (int) $product->get_stock_quantity();
            $backorders = method_exists($product, 'backorders_allowed')
                && $product->backorders_allowed();
            if (!$backorders && $wanted > $available) {
                return $available <= 0
                    ? RestGuard::error('out_of_stock')
                    : RestGuard::error('insufficient_stock', [],
                        ['available' => $available]);
            }
        }
        return null;
    }

    /** Session for scope/creation caps; mirrors StateEndpoint. */
    private function ensureSession(): array
    {
        $identity = $this->lifecycle->resolve();
        if (null === $identity['row'] && 'user' !== $identity['kind']) {
            foreach (['session_create_hour', 'session_create_day'] as $surface) {
                $retry = $this->guard->rateCheck($surface, $_SERVER, null);
                if (null !== $retry) {
                    return ['response' => RestGuard::error(
                        'rate_limited', [], [], $retry)];
                }
            }
        }
        $ensured = $this->lifecycle->ensureForMutation(true);
        if (null === $ensured) {
            return ['response' => RestGuard::error('core_unavailable')];
        }
        return ['scope' => $ensured['scope']];
    }

    private function idempotencyOutcome(array $outcome): mixed
    {
        return match ($outcome['outcome']) {
            'replay' => RestGuard::respond(
                $outcome['response'] ?? ['data' => CartDto::empty()]),
            'conflict' => RestGuard::error('idempotency_conflict'),
            default => RestGuard::error(
                'idempotency_in_progress', [], [], 1),
        };
    }
}
