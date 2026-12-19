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
        $package = [
            'contents' => $cart->get_cart(),
            'contents_cost' => $cart->get_subtotal(),
            'applied_coupons' => $cart->get_applied_coupons(),
            'user' => ['ID' => function_exists('get_current_user_id')
                ? (int) get_current_user_id() : 0],
            'destination' => [
                'country' => 'IR',
                'state' => $province,
                'postcode' => $postcode,
                'city' => $city,
                'address' => '',
                'address_2' => '',
            ],
            'cart_subtotal' => $cart->get_subtotal(),
        ];
        $packages = WC()->shipping()->calculate_shipping([$package]);
        if ($session) {
            $session->set('chosen_shipping_methods', $chosenBefore);
        }
        $rates = [];
        foreach ((array) ($packages[0]['rates'] ?? []) as $rate) {
            $rates[] = [
                'id' => (string) $rate->get_id(),
                'label' => (string) $rate->get_label(),
                'cost' => (float) $rate->get_cost(),
                'taxes' => (array) $rate->get_taxes(),
                'method_id' => (string) $rate->get_method_id(),
                'instance_id' => (int) $rate->get_instance_id(),
            ];
        }
        return $rates;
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
