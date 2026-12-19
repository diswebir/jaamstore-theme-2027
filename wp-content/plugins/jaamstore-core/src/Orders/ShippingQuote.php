<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

/**
 * Shipping quote (governing POST /shipping/quote, doc 03 §4.1):
 * package built from the LIVE Woo cart + destination (country IR,
 * Woo state code, postcode, free-text city); rates from the
 * matching Woo shipping zone without mutating cart or the
 * customer's chosen-method session. rate_id is
 * method_id:instance_id; order creation re-quotes server-side
 * and accepts only the id, never an amount. No method for the
 * address = explicit «پس از تماس», never silent zero.
 */
final class ShippingQuote
{
    /**
     * Pure DTO shaping from rate rows.
     *
     * @param list<array{id:string,label:string,cost:?float}> $rates
     * @return array{methods:list<array{id:string,label:string,cost_toman:?int,is_free:bool,eta_label:?string}>,selected_method_id:?string}
     */
    public static function dto(array $rates, ?string $selected = null): array
    {
        $methods = [];
        foreach ($rates as $rate) {
            $cost = $rate['cost'] ?? null;
            $methods[] = [
                'id' => (string) $rate['id'],
                'label' => (string) $rate['label'],
                'cost_toman' => null === $cost
                    ? null : OrderDto::toman((float) $cost),
                'is_free' => null !== $cost && 0.0 === (float) $cost,
                'eta_label' => null,
            ];
        }
        $ids = array_column($methods, 'id');
        return [
            'methods' => $methods,
            'selected_method_id' => null !== $selected
                && in_array($selected, $ids, true)
                ? $selected
                : ($ids[0] ?? null),
        ];
    }

    /**
     * Live quote from WC()->cart. Returns rate rows or null when
     * Woo/cart is unavailable; [] = no method for this address.
     *
     * @return list<array{id:string,label:string,cost:float,taxes:array}>|null
     */
    public static function quote(
        string $province,
        string $city,
        string $postcode
    ): ?array {
        if (!function_exists('WC') || !WC() || !WC()->cart
            || !WC()->shipping || !WC()->customer) {
            return null;
        }
        $cart = WC()->cart;
        if ($cart->is_empty()) {
            return [];
        }
        // Preserve the customer's session choices: quoting must
        // not change cart/session state (§4.1 closed contract).
        $session = WC()->session;
        $chosenBefore = $session
            ? $session->get('chosen_shipping_methods') : null;
        $packageRatesBefore = $session
            ? $session->get('shipping_for_package_0') : null;
        $contents = [];
        foreach ((array) $cart->get_cart() as $key => $item) {
            $product = $item['data'] ?? null;
            if (is_object($product)
                && method_exists($product, 'needs_shipping')
                && !$product->needs_shipping()) {
                continue; // virtual/downloadable: not in package
            }
            $contents[$key] = $item;
        }
        $package = [
            'contents' => $contents,
            // Woo semantics (phase6 fix1 #16): sum of
            // line_total over shippable items (post-discount),
            // not cart subtotal (pre-discount, incl. virtual).
            'contents_cost' => self::contentsCost($contents),
            'applied_coupons' => $cart->get_applied_coupons(),
            'user' => ['ID' => function_exists('get_current_user_id')
                ? (int) get_current_user_id() : 0],
            'destination' => [
                'country' => 'IR',
                'state' => $province,
                'postcode' => $postcode,
                'city' => $city,
                'address' => '',
                // Woo package contract (phase6 fix2 #18):
                // address_1 alongside the address alias.
                'address_1' => '',
                'address_2' => '',
            ],
            // Woo semantics (fix2 #18): displayed subtotal of
            // the WHOLE cart (all items, pre-discount, display
            // tax), not shippable contents_cost — shipping
            // plugins key free-shipping thresholds on it.
            'cart_subtotal' => method_exists($cart, 'get_displayed_subtotal')
                ? (float) $cart->get_displayed_subtotal()
                : (float) $cart->get_subtotal(),
        ];
        $packages = WC()->shipping()->calculate_shipping([$package]);
        if ($session) {
            $session->set('chosen_shipping_methods', $chosenBefore);
            // calculate_shipping also writes shipping_for_package_*
            // (phase6 fix2 #18): restore it so a quote really
            // leaves the session as it found it.
            $session->set('shipping_for_package_0', $packageRatesBefore);
        }
        // Merge rates across ALL packages (split shipments):
        // same method id sums its per-package costs.
        $byId = [];
        foreach ((array) $packages as $pkg) {
            foreach ((array) ($pkg['rates'] ?? []) as $rate) {
                $id = (string) $rate->get_id();
                if (!isset($byId[$id])) {
                    $byId[$id] = [
                        'id' => $id,
                        'label' => (string) $rate->get_label(),
                        'cost' => 0.0,
                        'taxes' => [],
                        'method_id' => (string) $rate->get_method_id(),
                        'instance_id' => (int) $rate->get_instance_id(),
                    ];
                }
                $byId[$id]['cost'] += (float) $rate->get_cost();
                foreach ((array) $rate->get_taxes() as $taxId => $tax) {
                    $byId[$id]['taxes'][$taxId] =
                        ($byId[$id]['taxes'][$taxId] ?? 0.0)
                        + (float) $tax;
                }
            }
        }
        return array_values($byId);
    }

    /**
     * Package contents cost, Woo semantics: sum of line_total
     * (post-discount) over the given (shippable) contents.
     *
     * @param array<string,array<string,mixed>> $contents
     */
    public static function contentsCost(array $contents): float
    {
        $cost = 0.0;
        foreach ($contents as $item) {
            $cost += (float) ($item['line_total'] ?? 0);
        }
        return $cost;
    }

    /** Find the chosen rate in a fresh quote; null = re-choose. */
    public static function findRate(array $rates, string $rateId): ?array
    {
        foreach ($rates as $rate) {
            if ((string) $rate['id'] === $rateId) {
                return $rate;
            }
        }
        return null;
    }
}
