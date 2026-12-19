<?php
declare(strict_types=1);

namespace JaamStore\Setup;

use JaamStore\Bootstrap;

/**
 * Classic cart + two-mode checkout enforcement (step 1 §5.3,
 * JS-P1-T10).
 *
 * Enforcement mechanism (fix round 1, wp-woo #1): a stock WooCommerce
 * install creates cart/checkout pages whose content is the Cart /
 * Checkout BLOCK. Rendering that content through index.php produced
 * dead block markup whose assets the theme dequeues. So this class
 * intercepts template_include for the dynamic is_cart()/is_checkout()
 * routes (which include order-pay / order-received endpoints) and
 * serves the theme's classic template (woo-classic.php), which calls
 * render_cart()/render_checkout() explicitly. Page content — block or
 * shortcode — is never rendered on those routes, no page ID is
 * hard-coded, and the phase-2 system-page rebuild / phase-6 page
 * templates later replace the interim template, not this contract.
 *
 * - Cart is always the classic [woocommerce_cart] shortcode handler.
 * - Checkout mode 1 (default, inquiry): the JaamStore custom form,
 *   rendered by phase 6 through the jaamstore_render_inquiry_checkout
 *   action; it never passes through [woocommerce_checkout]. It is a
 *   core-dependent feature and stays gated in degrade mode.
 * - Checkout mode 2 (online gateway): the classic
 *   [woocommerce_checkout] shortcode handler.
 * - order-pay / order-received endpoints outrank the panel mode in
 *   both modes, so form-pay.php / thankyou.php and WooCommerce order
 *   key rules always run (00/03 §4).
 *
 * Exactly one checkout form renders. Order access, order creation and
 * the HPOS/block compatibility declaration are jaamstore-core domain
 * work and deliberately absent here.
 */
final class WooCompat
{
    public const MODE_INQUIRY = 'inquiry';
    public const MODE_GATEWAY = 'gateway';

    /** @var string[] */
    public const MODES = [self::MODE_INQUIRY, self::MODE_GATEWAY];

    /** Interim classic template for cart/checkout routes (phase 6 replaces it). */
    public const CLASSIC_TEMPLATE = 'woo-classic.php';

    public static function register(): void
    {
        // Late priority so the classic enforcement wins over generic
        // page-template resolution on cart/checkout routes.
        add_filter('template_include', [self::class, 'template_include'], 99);
        // The theme shells print their own <main id="main"
        // tabindex="-1"> (skip-link contract), so WooCommerce's
        // default content wrappers — which print a second
        // main#main — are removed, and the standard
        // woocommerce_before/after_main_content hooks fire without
        // duplicating the landmark (fix round 4, WP-woo #2).
        // Breadcrumb (20) and structured data (30) on
        // before_main_content stay. init/20 runs after WooCommerce
        // registered its template hooks.
        add_action('init', [self::class, 'remove_default_wrappers'], 20);
        // Cart collaterals (phase6 fix2 #17): the custom cart
        // summary replaces Woo totals; the default callbacks
        // rendered a second totals table + shipping calculator
        // + second checkout button under it, plus cross-sell.
        // The woocommerce_cart_collaterals HOOK stays for
        // plugins; only Woo's two default callbacks go.
        add_action('init', [self::class, 'remove_default_collaterals'], 20);
    }

    /** Remove Woo default cart totals + cross-sell (fix2 #17). */
    public static function remove_default_collaterals(): void
    {
        remove_action('woocommerce_cart_collaterals',
            'woocommerce_cart_totals', 10);
        remove_action('woocommerce_cart_collaterals',
            'woocommerce_cross_sell_display', 10);
    }

    /** Remove Woo's duplicate-main content wrappers (see register). */
    public static function remove_default_wrappers(): void
    {
        remove_action('woocommerce_before_main_content',
            'woocommerce_output_content_wrapper', 10);
        remove_action('woocommerce_after_main_content',
            'woocommerce_output_content_wrapper_end', 10);
    }

    public static function woo_active(): bool
    {
        return class_exists('WooCommerce');
    }

    /** Woo page ID recorded in options (survives Woo deactivation). */
    private static function woo_page_id(string $option): int
    {
        return function_exists('get_option')
            ? (int) get_option($option, 0) : 0;
    }

    /**
     * True on the cart route. With WooCommerce off, is_cart() does
     * not exist, so the recorded cart page ID identifies the route
     * (integration fix round 4: the woo-off contact state in
     * render_cart() was unreachable live because template_include
     * never served woo-classic.php without Woo).
     */
    public static function is_cart_route(): bool
    {
        if (self::woo_active()) {
            return function_exists('is_cart') && is_cart();
        }
        $cartId = self::woo_page_id('woocommerce_cart_page_id');
        return $cartId > 0 && function_exists('get_queried_object_id')
            && get_queried_object_id() === $cartId;
    }

    /** True on the dynamic cart/checkout routes (endpoints included). */
    public static function is_classic_route(): bool
    {
        if (self::woo_active()) {
            return function_exists('is_cart')
                && function_exists('is_checkout')
                && (is_cart() || is_checkout());
        }
        // Woo off: the cart/checkout pages still exist and must get
        // the honest contact state, not a bare page title through
        // index.php. Their IDs come from the Woo options recorded
        // while Woo was active; no page ID is hard-coded.
        if (!function_exists('get_queried_object_id')) {
            return false;
        }
        $queried = get_queried_object_id();
        return $queried > 0 && in_array($queried, [
            self::woo_page_id('woocommerce_cart_page_id'),
            self::woo_page_id('woocommerce_checkout_page_id'),
        ], true);
    }

    /**
     * Serve the classic template on cart/checkout routes regardless of
     * what the page content contains (stock block pages included).
     */
    public static function template_include(string $template): string
    {
        if (!self::is_classic_route()) {
            return $template;
        }
        // locate_template() searches the child theme first, so a
        // child can override woo-classic.php like the standard
        // woocommerce/ overrides (fix round 4, WP-woo #11: the
        // parent path was hard-coded and the child override was
        // never served, proven live).
        $classic = function_exists('locate_template')
            ? locate_template(self::CLASSIC_TEMPLATE)
            : get_template_directory() . '/' . self::CLASSIC_TEMPLATE;
        return is_string($classic) && '' !== $classic && is_readable($classic)
            ? $classic : $template;
    }

    /**
     * Panel mode (phase 2, tab 6) reaches the theme through this filter;
     * anything outside the whitelist falls back to the inquiry default.
     */
    public static function checkout_mode(): string
    {
        $mode = apply_filters('jaamstore_checkout_mode', self::MODE_INQUIRY);
        return in_array($mode, self::MODES, true) ? $mode : self::MODE_INQUIRY;
    }

    /** True on order-pay / order-received, which outrank panel mode. */
    public static function is_checkout_endpoint(): bool
    {
        return self::woo_active()
            && function_exists('is_wc_endpoint_url')
            && (is_wc_endpoint_url('order-pay') || is_wc_endpoint_url('order-received'));
    }

    public static function render_cart(): void
    {
        if (!self::woo_active()) {
            // Woo-off gets the same honest contact path as the
            // core-degrade checkout (fix round 4, merchant M2):
            // temporary wording plus the panel contact text, and
            // the empty-state button goes home, not back into the
            // unavailable shop.
            self::empty_state(self::unavailable_message(
                __('سبد خرید موقتاً در دسترس نیست.', 'jaamstore')
            ));
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce shortcode output.
        echo do_shortcode('[woocommerce_cart]');
    }

    public static function render_checkout(): void
    {
        if (!self::woo_active()) {
            self::empty_state(self::inquiry_unavailable_message());
            return;
        }

        if (self::is_checkout_endpoint() || self::MODE_GATEWAY === self::checkout_mode()) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce shortcode output.
            echo do_shortcode('[woocommerce_checkout]');
            return;
        }

        // Mode 1 is core-dependent (order creation lives in core): in
        // degrade mode it stays gated behind an honest empty state
        // instead of rendering a form that cannot submit. The text
        // must not promise «به‌زودی» for what may be a temporary
        // failure, and must give the customer another way to order
        // (fix round 3, merchant N2): the shop phone/contact comes
        // from the phase-2 panel through the filter; until then the
        // alternative path is returning to the shop / contacting the
        // store, stated plainly with no invented number.
        if (Bootstrap::core_available() && has_action('jaamstore_render_inquiry_checkout')) {
            do_action('jaamstore_render_inquiry_checkout');
            return;
        }
        self::empty_state(self::inquiry_unavailable_message());
    }

    /** Honest inquiry-checkout degrade text with an alternative path. */
    private static function inquiry_unavailable_message(): string
    {
        return self::unavailable_message(
            __('ثبت سفارش موقتاً در دسترس نیست.', 'jaamstore')
        );
    }

    /**
     * Temporary-unavailable text with the alternative order path:
     * the phase-2 panel contact text when provided, plain
     * contact-the-store wording otherwise, no invented number
     * (merchant N2/M2).
     */
    private static function unavailable_message(string $headline): string
    {
        $contact = apply_filters('jaamstore_order_contact_text', '');
        return $headline
            . ' ' . (is_string($contact) && '' !== trim($contact)
                ? trim($contact)
                : __('برای ثبت سفارش با فروشگاه تماس بگیرید یا کمی بعد دوباره تلاش کنید.', 'jaamstore'));
    }

    /**
     * Honest empty state with a way back (merchant D2: never a dead
     * end). Shop permalink when WooCommerce provides it, home else.
     */
    private static function empty_state(string $message): void
    {
        $url = '';
        if (self::woo_active() && function_exists('wc_get_page_permalink')) {
            $url = (string) wc_get_page_permalink('shop');
        }
        // The label names the actual destination (merchant N2): when
        // there is no shop page and the button goes home, it must not
        // promise «بازگشت به فروشگاه».
        $label = __('بازگشت به فروشگاه', 'jaamstore');
        if ('' === $url && function_exists('home_url')) {
            $url = (string) home_url('/');
            $label = __('بازگشت به صفحه اصلی', 'jaamstore');
        }
        // Shared empty-state component (fix round 1, merchant D2):
        // one markup contract, never a dead-end sentence.
        get_template_part('template-parts/ui/empty-state', null, [
            'icon' => 'shopping-cart',
            'title' => $message,
            'action_label' => $label,
            'action_url' => $url,
        ]);
    }
}
