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
 *
 * "Live" means post_type=page AND post_status=publish (phase-4
 * fix round 1, security/WP audit): get_page_by_path() has no
 * status filter, so a draft/private/attachment sharing the slug
 * must never be linked to anonymous visitors — the canonical
 * home+slug fallback is used instead. Results are memoised per
 * request (the shell asks ~15-20 times per page; SEO audit 1).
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

    /** @var array<string,string> per-request memo */
    private static array $memo = [];

    /** Drop the memo (tests; long-running CLI after page edits). */
    public static function resetMemo(): void
    {
        self::$memo = [];
    }

    public static function url(string $key): string
    {
        $key = trim($key);
        if (array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }
        return self::$memo[$key] = self::resolve($key);
    }

    private static function resolve(string $key): string
    {
        if ('home' === $key) {
            return function_exists('home_url') ? home_url('/') : '/';
        }
        if (isset(self::WOO[$key]) && function_exists('wc_get_page_permalink')) {
            $wooId = function_exists('wc_get_page_id')
                ? (int) wc_get_page_id(self::WOO[$key]) : 0;
            if ($wooId <= 0 || self::isLivePage($wooId)) {
                $url = wc_get_page_permalink(self::WOO[$key]);
                if (is_string($url) && '' !== $url) {
                    return $url;
                }
            }
        }
        if ('blog' === $key && function_exists('get_option')
            && function_exists('get_permalink')) {
            $postsId = (int) get_option('page_for_posts');
            if ($postsId > 0 && self::isLivePage($postsId)) {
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
                if (is_object($page) && self::isLivePage($page)) {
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

    /** Published page only — never draft/private/attachment. */
    private static function isLivePage(object|int $page): bool
    {
        if (is_int($page)) {
            $page = function_exists('get_post') ? get_post($page) : null;
            if (!is_object($page)) {
                return false;
            }
        }
        return 'publish' === (string) ($page->post_status ?? '')
            && 'page' === (string) ($page->post_type ?? 'page');
    }
}
