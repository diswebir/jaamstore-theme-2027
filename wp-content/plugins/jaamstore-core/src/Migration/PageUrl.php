<?php
declare(strict_types=1);

namespace JaamStoreCore\Migration;

/**
 * Canonical internal URL for a shell destination key (phase-4
 * integration E; governing 00/03 §2). Exposed to the theme as the
 * global jaam_page_url() in the plugin bootstrap; the theme keeps
 * ShellNav::pageUrl() as its degrade fallback when core is absent
 * or degraded (this returns '' then, never a guessed alias).
 *
 * Resolution order: WooCommerce-assigned page, page_for_posts
 * (blog), the live page with the canonical slug, the live page
 * with the alias slug (00/03: the real page the seller created is
 * canonical), finally home + canonical slug. Unknown keys return
 * '' so callers fall back instead of linking nowhere.
 */
final class PageUrl
{
    /** WooCommerce page keys: shell key => wc_get_page_permalink() key. */
    private const WOO = [
        'shop' => 'shop',
        'cart' => 'cart',
        'checkout' => 'checkout',
        'my_account' => 'myaccount',
    ];

    /** Reserved system slugs (00/03 §1) linkable by their own key. */
    private const RESERVED = [
        'daily-price', 'tracing', 'landing', 'orders', 'view-order',
        'downloads', 'edit-account', 'edit-address', 'lost-password',
        'customer-logout', 'payment-methods', 'add-payment-method',
        'delete-payment-method', 'set-default-payment-method',
        'order-pay', 'order-received',
    ];

    public static function url(string $key): string
    {
        $key = trim($key);
        if ('home' === $key) {
            return function_exists('home_url') ? home_url('/') : '/';
        }
        if (isset(self::WOO[$key]) && function_exists('wc_get_page_permalink')) {
            $url = wc_get_page_permalink(self::WOO[$key]);
            if (is_string($url) && '' !== $url) {
                return $url;
            }
        }
        if ('blog' === $key && function_exists('get_option')
            && function_exists('get_permalink')) {
            $postsId = (int) get_option('page_for_posts');
            if ($postsId > 0) {
                $url = get_permalink($postsId);
                if (is_string($url) && '' !== $url) {
                    return $url;
                }
            }
        }
        $pair = AliasRedirects::PAIRS[$key] ?? null;
        $slug = null !== $pair ? (string) $pair[1]
            : (in_array($key, self::RESERVED, true) ? $key : null);
        if (null === $slug) {
            return '';
        }
        if (function_exists('get_page_by_path') && function_exists('get_permalink')) {
            foreach (array_unique([$slug, null !== $pair ? (string) $pair[0] : $slug]) as $path) {
                $page = get_page_by_path($path);
                if (is_object($page)) {
                    $url = get_permalink($page);
                    if (is_string($url) && '' !== $url) {
                        return $url;
                    }
                }
            }
        }
        // Woo absent: my_account's canonical slug in PAIRS is the
        // endpoint key, the public slug is my-account.
        if ('my_account' === $slug) {
            $slug = 'my-account';
        }
        return function_exists('home_url')
            ? home_url('/' . $slug . '/') : '/' . $slug . '/';
    }
}
