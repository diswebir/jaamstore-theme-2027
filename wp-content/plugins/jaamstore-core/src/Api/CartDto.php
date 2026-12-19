<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

use JaamStoreCore\Catalog\InquiryWall;

/**
 * CartDTO / CartItemDTO builder (00/04 §4). Every number is
 * read from WC()->cart — the single cart truth; the client
 * Store is only a mirror of this response. Inquiry wall
 * (phase 5 + phase6 fix1 #12): an inquiry item (parent OR
 * variation OR grouped descendant) exposes unit/line price
 * null, and cart totals are recomputed over purchasable
 * lines only, so the raw Woo subtotal/total can never leak
 * an inquiry line's stored price by subtraction.
 */
final class CartDto
{
    /** Governing empty cart (session-less GET /state, §3.3). */
    public static function empty(): array
    {
        return ['items' => [], 'count' => 0, 'subtotal_toman' => 0,
                'discount_toman' => 0, 'total_toman' => 0,
                'coupon' => null];
    }

    /** Build from the live Woo cart (after WooSessionInitializer). */
    public static function fromWooCart(): array
    {
        $cart = WC()->cart;
        $cart->calculate_totals();
        $items = [];
        foreach ((array) $cart->get_cart() as $key => $line) {
            $items[] = self::item((string) $key, (array) $line);
        }
        $coupon = null;
        foreach ((array) $cart->get_applied_coupons() as $code) {
            $coupon = [
                'code' => (string) $code,
                'discount_toman' => (int) round(
                    (float) $cart->get_coupon_discount_amount((string) $code)),
            ];
            break; // DTO mirrors the applied coupon; core never applies via REST
        }
        $hasInquiry = false;
        foreach ($items as $item) {
            if (null === $item['unit_price_toman']) {
                $hasInquiry = true;
                break;
            }
        }
        if (!$hasInquiry) {
            return [
                'items' => $items,
                'count' => (int) $cart->get_cart_contents_count(),
                'subtotal_toman' => (int) round((float) $cart->get_subtotal()),
                'discount_toman' => (int) round(
                    (float) $cart->get_discount_total()),
                'total_toman' => (int) round((float) $cart->get_total('edit')),
                'coupon' => $coupon,
            ];
        }
        // Masked totals: purchasable lines only. Coupon
        // discount is capped at the purchasable subtotal so
        // it cannot encode the inquiry line either.
        $subtotal = 0;
        $lineTotal = 0;
        foreach ($items as $item) {
            if (null !== $item['line_total_toman']) {
                $subtotal += $item['unit_price_toman']
                    * $item['quantity'];
                $lineTotal += $item['line_total_toman'];
            }
        }
        $discount = max(0, $subtotal - $lineTotal);
        if (null !== $coupon) {
            $coupon['discount_toman'] = min(
                $coupon['discount_toman'], $discount);
        }
        return [
            'items' => $items,
            'count' => (int) $cart->get_cart_contents_count(),
            'subtotal_toman' => $subtotal,
            'discount_toman' => $discount,
            'total_toman' => $lineTotal,
            'coupon' => $coupon,
        ];
    }

    /** @param array<string,mixed> $line one WC cart line */
    public static function item(string $key, array $line): array
    {
        $productId = (int) ($line['product_id'] ?? 0);
        $variationId = (int) ($line['variation_id'] ?? 0);
        $product = $line['data'] ?? null;
        $parent = $variationId > 0 && function_exists('wc_get_product')
            ? wc_get_product($productId) : $product;
        $inquiry = (is_object($parent)
            && InquiryWall::isInquiryProduct(
                $parent, $productId,
                method_exists($parent, 'get_type')
                    ? (string) $parent->get_type() : ''))
            || ($variationId > 0
                && InquiryWall::priceModeInquiry($variationId))
            || (is_object($product) && $product !== $parent
                && InquiryWall::isInquiryProduct(
                    $product,
                    $variationId > 0 ? $variationId : $productId,
                    method_exists($product, 'get_type')
                        ? (string) $product->get_type() : ''));
        $unit = null;
        if (!$inquiry && is_object($product)
            && method_exists($product, 'get_price')) {
            $price = $product->get_price();
            $unit = '' === $price || null === $price || !is_numeric($price)
                ? null : (int) round((float) $price);
            if (null !== $unit && $unit <= 0) {
                $unit = null;
            }
        }
        $qty = max(0, (int) ($line['quantity'] ?? 0));
        $label = null;
        if ($variationId > 0 && !empty($line['variation'])
            && is_array($line['variation'])) {
            $parts = [];
            foreach ($line['variation'] as $value) {
                if (is_string($value) && '' !== $value) {
                    $parts[] = $value;
                }
            }
            $label = [] !== $parts ? implode('، ', $parts) : null;
        }
        return [
            'key' => $key,
            'product_id' => $productId,
            'variation_id' => $variationId > 0 ? $variationId : null,
            'title' => is_object($parent) && method_exists($parent, 'get_name')
                ? (string) $parent->get_name() : '',
            'variation_label' => $label,
            'quantity' => $qty,
            'unit_price_toman' => $unit,
            'line_total_toman' => null === $unit ? null : $unit * $qty,
            'image' => self::image($parent),
            'purchasable' => !$inquiry && is_object($product)
                && method_exists($product, 'is_purchasable')
                && (bool) $product->is_purchasable(),
            'in_stock' => is_object($product)
                && method_exists($product, 'is_in_stock')
                && (bool) $product->is_in_stock(),
        ];
    }

    /** ImageDTO with honest fallback flag. */
    private static function image(?object $product): array
    {
        $src = '';
        $alt = '';
        if (is_object($product) && method_exists($product, 'get_image_id')) {
            $imageId = (int) $product->get_image_id();
            if ($imageId > 0 && function_exists('wp_get_attachment_image_url')) {
                $src = (string) wp_get_attachment_image_url($imageId, 'medium');
                $alt = function_exists('get_post_meta')
                    ? (string) get_post_meta(
                        $imageId, '_wp_attachment_image_alt', true) : '';
            }
        }
        return ['src' => $src, 'srcset' => '', 'alt' => $alt,
                'is_fallback' => '' === $src];
    }
}
