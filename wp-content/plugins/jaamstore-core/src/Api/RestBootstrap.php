<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

use JaamStoreCore\Catalog\RestCatalogEndpoint;

/**
 * Single REST route registration point (00/02 §4, ADR-031):
 * every register_rest_route call in jaamstore-core lives HERE,
 * enforced by scripts/check-architecture.mjs in CI. Route args
 * are typed (00/04 §5): WP validates/sanitizes declared types
 * before the handler, and the handler's own strict validation
 * (QueryParams) still rejects unknown/mode-inappropriate
 * parameters with the governing fields error — args typing is
 * the outer contract, never a replacement for it. Types are
 * deliberately permissive where QueryParams owns the exact
 * rule (per_page 24|60, page cap, filter caps): declaring a
 * stricter WP type here would change the error shape.
 */
final class RestBootstrap
{
    /** Register GET /wp-json/jaamstore/v1/catalog (00/04 §5.0). */
    public static function registerCatalog(RestCatalogEndpoint $endpoint): void
    {
        register_rest_route('jaamstore/v1', '/catalog', [
            'methods' => 'GET',
            'callback' => [$endpoint, 'handleWp'],
            'permission_callback' => [
                RestCatalogEndpoint::class, 'canReadCatalog',
            ],
            'args' => self::catalogArgs(),
        ]);
    }

    /**
     * Typed route args (00/04 §5). String-typed numerics stay
     * string here: QueryParams rejects overflow/non-numeric
     * with the governing 400 fields shape, which WP integer
     * coercion would mask.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function catalogArgs(): array
    {
        $string = ['type' => 'string', 'required' => false];
        // context stays handler-validated (search|catalog): a WP
        // required/enum rejection would replace the governing
        // 400 validation_failed fields shape (00/04 §5).
        $args = ['context' => $string];
        foreach (['q', 's', 'brand', 'category', 'attr_storage',
                  'attr_ram', 'attr_color', 'min_price', 'max_price',
                  'in_stock', 'inquiry', 'orderby', 'per_page',
                  'page', 'view', 'limit', 'ids'] as $name) {
            $args[$name] = $string;
        }
        return $args;
    }
}
