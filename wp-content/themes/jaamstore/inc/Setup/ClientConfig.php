<?php
declare(strict_types=1);

namespace JaamStore\Setup;

/**
 * Client-route gates + server-injected config + state-page
 * robots (phase-6 fix round 1 items 1/6/7). Split out of
 * Enqueue so the budget/enqueue seam stays under its
 * ADR-027 growth cap; Enqueue delegates here.
 */
final class ClientConfig
{
/** Contexts whose pages carry wishlist/compare/cart state. */
public const STATE_CONTEXTS = ['home', 'archive', 'single',
    'daily', 'categories', 'compare', 'orders'];

/** True when the Store chunk auto-loads on this request. */
public static function isStateRoute(
    ?string $route = null,
    ?string $context = null
): bool {
    $route ??= Enqueue::detectRoute();
    $context ??= Enqueue::detectContext($route);
    return in_array($context, self::STATE_CONTEXTS, true);
}

/**
 * Compare-tray routes (plan 06/02 §2.1): home, shop
 * archive, categories, daily-price, wishlist. Never
 * cart/checkout/account, content, single, search or the
 * compare page itself.
 */
public static function isTrayRoute(
    ?string $route = null,
    ?string $context = null
): bool {
    $route ??= Enqueue::detectRoute();
    $context ??= Enqueue::detectContext($route);
    // Search maps to archive context yet never carries the
    // tray (fix round 3 item 4): route wins over context.
    if ('search' === $route) {
        return false;
    }
    if (in_array($context, ['home', 'archive', 'categories',
        'daily'], true)) {
        return true;
    }
    return function_exists('is_page_template')
        && is_page_template(
            'page-templates/template-wishlist.php');
}

/**
 * Server-injected client config (fix round 1 item 7):
 * the ONLY source of restBase/loginUrl/stateRoute for
 * main.js — no hard-coded REST path anywhere in JS.
 *
 * @return array{restBase: string, loginUrl: string,
 *               stateRoute: bool, trayRoute: bool}
 */
public static function clientConfig(): array
{
    $route = Enqueue::detectRoute();
    $context = Enqueue::detectContext($route);
    return [
        'restBase' => function_exists('rest_url')
            ? rest_url('jaamstore/v1') : '',
        'loginUrl' => class_exists(
            'JaamStore\\Navigation\\ShellNav')
            ? \JaamStore\Navigation\ShellNav::pageUrl(
                'my_account') : '',
        'stateRoute' => self::isStateRoute($route, $context),
        'trayRoute' => self::isTrayRoute($route, $context),
    ];
}

/**
 * State pages are noindex,follow (fix round 1 item 6):
 * compare (incl. infinite ?ids= combinations), wishlist,
 * tracing, cart, checkout, account. Canonical for compare
 * is the bare permalink (template filter), so ?ids= never
 * becomes an indexable URL family.
 *
 * @param array<string,mixed> $robots
 * @return array<string,mixed>
 */
public static function robots(array $robots): array
{
    $statePage = (function_exists('is_page_template')
        && is_page_template([
            'page-templates/template-compare.php',
            'page-templates/template-wishlist.php',
            'page-templates/template-tracing.php',
        ]))
        || (function_exists('is_cart') && is_cart())
        || (function_exists('is_checkout') && is_checkout())
        || (function_exists('is_account_page')
            && is_account_page());
    if ($statePage) {
        unset($robots['index']);
        $robots['noindex'] = true;
        $robots['follow'] = true;
    }
    return $robots;
}

/**
 * Auto-loaded chunks charged to the route JS cap
 * (ADR-033): Store on state routes, compare tray on
 * tray routes. Intent-lazy chunks are not listed.
 *
 * @return string[]
 */
public static function autoChunks(
    string $route,
    string $context
): array {
    $chunks = [];
    if (self::isStateRoute($route, $context)) {
        $chunks = [...$chunks, ...Enqueue::AUTO_CHUNKS];
    }
    if (self::isTrayRoute($route, $context)) {
        $chunks[] = Enqueue::TRAY_CHUNK;
    }
    return $chunks;
}

/** Store modulepreload path on state routes, else null. */
public static function storePreloadPath(string $route): ?string
{
    return self::isStateRoute($route)
        ? 'assets/js/store.js' : null;
}
}
