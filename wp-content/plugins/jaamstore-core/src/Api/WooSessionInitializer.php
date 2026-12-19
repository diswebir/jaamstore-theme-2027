<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

/**
 * WooCommerce session/cart bootstrap inside REST (JS-P6-T06;
 * 06/01 §5.2). REST does not start the Woo session or emit its
 * cookie automatically, so every cart/order/state-with-session
 * handler runs this exact order first. Pinned Woo API
 * (probe JS-P6-T33, verified against the pinned source):
 * WC()->initialize_session(), WC()->initialize_cart() (which
 * also builds WC()->customer), then totals from Woo itself.
 *
 * Cookie emission: Woo's own wc_setcookie is intercepted via
 * its woocommerce_set_cookie_enabled filter — name/value/
 * expiry come from WC_Session_Handler itself, never guessed —
 * and re-emitted by RestBootstrap on rest_pre_serve_request
 * with SameSite=Lax (+Secure on HTTPS) beside jaam_session.
 */
final class WooSessionInitializer
{
    /** @var list<string> captured Woo Set-Cookie values */
    private static array $capturedCookies = [];
    private static bool $captureRegistered = false;
    private static bool $ready = false;

    /** True when Woo is loaded and not degraded. */
    public static function available(): bool
    {
        return function_exists('WC') && null !== WC()
            && !\JaamStoreCore\Migration\Registry::isDegraded();
    }

    /**
     * Steps 1–3 of §5.2. False = caller answers
     * 503 core_unavailable, never a fake empty cart.
     */
    public static function init(): bool
    {
        if (!self::available()) {
            return false;
        }
        self::registerCapture();
        $woo = WC();
        if (null === ($woo->session ?? null)) {
            $woo->initialize_session();
        }
        if (null === ($woo->cart ?? null)
            || null === ($woo->customer ?? null)) {
            $woo->initialize_cart();
        }
        if (null === $woo->session || null === $woo->cart) {
            return false;
        }
        // Force the session cookie decision now (guest first
        // mutation must receive it on THIS response, §5.2.4);
        // capture filter queues it for rest_pre_serve_request.
        if (method_exists($woo->session, 'set_customer_session_cookie')) {
            $woo->session->set_customer_session_cookie(true);
        }
        $woo->cart->calculate_totals();
        self::$ready = true;
        return true;
    }

    public static function ready(): bool
    {
        return self::$ready;
    }

    /** Does the request carry a Woo session cookie already? */
    public static function requestHasWooSession(): bool
    {
        $name = self::wooCookieName();
        return null !== $name && isset($_COOKIE[$name])
            && '' !== (string) $_COOKIE[$name];
    }

    /**
     * Exact cookie name from the pinned handler definition:
     * apply_filters('woocommerce_cookie',
     * 'wp_woocommerce_session_' . COOKIEHASH).
     */
    public static function wooCookieName(): ?string
    {
        if (!defined('COOKIEHASH')) {
            return null;
        }
        $name = 'wp_woocommerce_session_' . COOKIEHASH;
        if (function_exists('apply_filters')) {
            $name = (string) apply_filters('woocommerce_cookie', $name);
        }
        return '' !== $name ? $name : null;
    }

    private static function registerCapture(): void
    {
        if (self::$captureRegistered || !function_exists('add_filter')) {
            return;
        }
        self::$captureRegistered = true;
        add_filter(
            'woocommerce_set_cookie_enabled',
            static function ($enabled, $name, $value, $expire, $secure) {
                if (self::wooCookieName() === (string) $name) {
                    // Mirror Woo's own cookie options (phase6
                    // fix1 #16): COOKIEPATH/COOKIE_DOMAIN +
                    // woocommerce_set_cookie_options filter,
                    // never a hardcoded Path=/ (subdir and
                    // cookie-domain installs broke).
                    $options = [
                        'path' => defined('COOKIEPATH') && COOKIEPATH
                            ? (string) COOKIEPATH : '/',
                        'domain' => defined('COOKIE_DOMAIN')
                            ? (string) COOKIE_DOMAIN : '',
                        'secure' => (bool) $secure,
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ];
                    if (function_exists('apply_filters')) {
                        $filtered = apply_filters(
                            'woocommerce_set_cookie_options',
                            $options, $name, $value, $expire, $secure);
                        if (is_array($filtered)) {
                            $options = array_merge($options, $filtered);
                        }
                    }
                    $cookie = $name . '=' . rawurlencode((string) $value)
                        . '; Path=' . (string) $options['path']
                        . ('' !== (string) $options['domain']
                            ? '; Domain=' . (string) $options['domain']
                            : '')
                        . '; Expires='
                        . gmdate('D, d M Y H:i:s', (int) $expire) . ' GMT'
                        . '; Max-Age=' . max(0, (int) $expire - time())
                        . (!empty($options['httponly'])
                            ? '; HttpOnly' : '')
                        . '; SameSite='
                        . (string) ($options['samesite'] ?? 'Lax')
                        . (!empty($options['secure'])
                            ? '; Secure' : '');
                    self::$capturedCookies[] = $cookie;
                    return false; // we emit it on the REST response
                }
                return $enabled;
            },
            10,
            5
        );
    }

    /** @return list<string> drain captured Woo cookies */
    public static function drainCookies(): array
    {
        $cookies = self::$capturedCookies;
        self::$capturedCookies = [];
        return $cookies;
    }

    /**
     * Drain Woo notices into machine codes (§5.2.5): notices
     * are captured in-request, mapped, and cleared so they
     * never leak into the next page. Raw Woo text never
     * reaches the client.
     *
     * @return list<string> notice types seen (success|error|notice)
     */
    public static function drainNotices(): array
    {
        if (!function_exists('wc_get_notices')
            || !function_exists('wc_clear_notices')) {
            return [];
        }
        $types = [];
        foreach ((array) wc_get_notices() as $type => $notices) {
            if (!empty($notices)) {
                $types[] = (string) $type;
            }
        }
        wc_clear_notices();
        return $types;
    }
}
