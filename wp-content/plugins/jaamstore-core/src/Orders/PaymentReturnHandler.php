<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

use JaamStoreCore\Notifications\MerchantNotifications;

/**
 * Mode-2 gateway connection (JS-P6-T23, doc 03 §4.2): the same
 * Woo cart/order through classic checkout; on
 * woocommerce_checkout_order_created the Jaam marker + JM code
 * stamp exactly once (pending abandoned order has a code but no
 * notification/badge; order-pay retry mints no second code).
 * Payment confirmation comes only from Woo callback/status,
 * never browser return params. Failed-order payment retry
 * re-reserves before the gateway.
 */
final class PaymentReturnHandler
{
    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('woocommerce_before_pay_action',
            [self::class, 'beforePayAction']);
        add_filter('woocommerce_thankyou_order_received_text',
            [self::class, 'receivedText'], 10, 2);
    }

    /** Stamp marker + tracking code once on mode-2 creation. */
    public static function onCheckoutOrderCreated($order = null): void
    {
        if (!is_object($order)) {
            return;
        }
        if ('' !== (string) $order->get_meta(
            MerchantNotifications::META_MODE)) {
            return; // already stamped: retry mints nothing new
        }
        if ('gateway' !== CheckoutContract::mode()) {
            return; // classic checkout is closed in inquiry mode
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $code = '';
        if (is_object($wpdb)) {
            $mobile = OrderInput::normalizeMobile(
                (string) $order->get_billing_phone());
            $code = TrackingCode::issue(
                $wpdb, (int) $order->get_id(), $mobile);
        }
        if ('' === $code) {
            // Do not stamp the marker before the code exists
            // (phase6 fix1 #16 minor): receivedText retries
            // issuance, so the customer still gets a code.
            return;
        }
        $order->update_meta_data(MerchantNotifications::META_MODE, 'online');
        $order->update_meta_data(
            MerchantNotifications::META_FIRST_EVENT_STATE, 'pending');
        $order->save_meta_data();
        // Full code reaches the customer on order-received
        // (phase6 fix1 #18) via the Woo session only — never
        // stored raw in DB/meta/log.
        if (function_exists('WC') && WC() && WC()->session) {
            WC()->session->set(
                'jaam_full_code_' . (int) $order->get_id(), $code);
        }
    }

    /**
     * order-pay retry of a failed order: re-reserve first;
     * shortage blocks payment with an explicit notice (§7.1).
     */
    public static function beforePayAction($order = null): void
    {
        if (!is_object($order)
            || 'failed' !== (string) $order->get_status()) {
            return;
        }
        try {
            StockReservation::reserve($order);
        } catch (\Throwable) {
            if (function_exists('wc_add_notice')) {
                wc_add_notice(
                    'موجودی یکی از اقلام این سفارش دیگر کافی نیست؛ '
                    . 'با فروشگاه تماس بگیرید.', 'error');
            }
            if (function_exists('wp_safe_redirect')
                && function_exists('wc_get_page_permalink')) {
                wp_safe_redirect((string) wc_get_page_permalink('myaccount'));
                exit;
            }
        }
    }

    /**
     * Thankyou text: full code once from the session (plan
     * §4.2), else last4. A missing tracking row is issued
     * here so a failed stamp never strands the customer.
     */
    public static function receivedText($text, $order = null)
    {
        if (!is_object($order)) {
            return $text;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb)) {
            return $text;
        }
        $orderId = (int) $order->get_id();
        $sessionKey = 'jaam_full_code_' . $orderId;
        $full = '';
        if (function_exists('WC') && WC() && WC()->session) {
            $full = (string) WC()->session->get($sessionKey);
            if ('' !== $full) {
                WC()->session->set($sessionKey, null);
            }
        }
        $row = TrackingCode::rowForOrder($wpdb, $orderId);
        if (null === $row && '' === $full) {
            // Stamp failed earlier (marker intentionally not
            // set): issue now and stamp, customer gets code.
            if ('' === (string) $order->get_meta(
                MerchantNotifications::META_MODE)) {
                $order->update_meta_data(
                    MerchantNotifications::META_MODE, 'online');
                $order->update_meta_data(
                    MerchantNotifications::META_FIRST_EVENT_STATE,
                    'pending');
                $order->save_meta_data();
            }
            $full = TrackingCode::issue($wpdb, $orderId,
                OrderInput::normalizeMobile(
                    (string) $order->get_billing_phone()));
            $row = TrackingCode::rowForOrder($wpdb, $orderId);
        }
        if ('' !== $full) {
            return $text . ' کد پیگیری سفارش شما: ' . $full
                . ' — آن را نگه دارید؛ برای پیگیری لازم است.';
        }
        if (null === $row) {
            return $text;
        }
        return $text . ' چهار رقم آخر کد پیگیری: '
            . (string) $row['code_last4'];
    }

    /**
     * Return-state decision (pure): paid status from Woo only.
     *
     * @return 'paid'|'retryable'|'unknown'
     */
    public static function returnState(string $status, bool $isPaid): string
    {
        if ($isPaid
            || in_array($status, ['processing', 'completed', 'on-hold'], true)) {
            return 'paid';
        }
        if (in_array($status, ['pending', 'failed'], true)) {
            return 'retryable';
        }
        return 'unknown';
    }
}
