<?php
/**
 * JS-P5-T04 — one homepage product rail (plan 05/01 §2). Card +
 * rail mechanics are doc 02 (builder B): this part only forwards
 * ProductCardDTO items to template-parts/catalog/product-rail;
 * there is no second/fallback card (05/02 §4). Empty = no markup.
 *
 * @param array{title?:string,items?:list<array<string,mixed>>,all_url?:string} $args
 */
declare(strict_types=1);
if (!defined('ABSPATH')) {
    exit;
}
$jaam_items = is_array($args['items'] ?? null)
    ? array_slice(array_values($args['items']), 0, 12) : [];
$jaam_items = array_values(array_filter($jaam_items,
    static fn ($i): bool => is_array($i) && (int) ($i['id'] ?? 0) > 0));
if ($jaam_items === []) {
    return;
}
get_template_part('template-parts/catalog/product-rail', null, [
    'title' => trim((string) ($args['title'] ?? '')),
    'cards' => $jaam_items,
    'url' => (string) ($args['all_url'] ?? ''),
    'cart_url' => function_exists('wc_get_cart_url')
        ? (string) wc_get_cart_url() : '',
]);
