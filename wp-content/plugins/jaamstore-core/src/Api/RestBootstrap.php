<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

use JaamStoreCore\Catalog\RestCatalogEndpoint;

/**
 * Single REST route registration point (00/02 §4, ADR-031),
 * enforced by scripts/check-architecture.mjs. Args carry
 * type + maxLength cap + sanitize_callback (00/04 §5, fix
 * round 2); caps sit above every legitimate QueryParams
 * value, exact rules stay handler-owned so the governing
 * 400 fields shape is unchanged. Dynamic attr_{slug} args
 * come from the live tab-5 registry via CatalogWiring.
 * `s`/`view` are page-URL params, not declared here.
 */
final class RestBootstrap
{
    /** Reserved slugs never declared as dynamic attr args. */
    private const RESERVED_ATTR_SLUGS = [
        'storage', 'ram', 'color', 'brand', 'category', 'price',
        'min_price', 'max_price', 'in_stock', 'inquiry', 'orderby',
        'per_page', 'view', 'page', 's', 'q', 'ids',
    ];

    /**
     * Register GET /wp-json/jaamstore/v1/catalog (00/04 §5.0).
     *
     * @param list<string> $extraAttrSlugs registered tab-5 slugs
     */
    public static function registerCatalog(
        RestCatalogEndpoint $endpoint,
        array $extraAttrSlugs = []
    ): void {
        register_rest_route('jaamstore/v1', '/catalog', [
            'methods' => 'GET',
            'callback' => [$endpoint, 'handleWp'],
            'permission_callback' => [
                RestCatalogEndpoint::class, 'canReadCatalog',
            ],
            'args' => self::catalogArgs($extraAttrSlugs),
        ]);
    }

    /** Trim + strip null bytes; non-scalar becomes ''. No truncation. */
    public static function sanitizeArg(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        return trim(str_replace("\0", '', (string) $value));
    }

    /**
     * Typed args with caps + sanitize (00/04 §5). Numerics
     * stay string (WP coercion would mask the governing 400
     * fields shape); `context` stays handler-required.
     *
     * @param list<string> $extraAttrSlugs registered tab-5 slugs
     * @return array<string, array<string, mixed>>
     */
    public static function catalogArgs(array $extraAttrSlugs = []): array
    {
        // name => maxLength cap (chars), above legitimate max.
        $caps = ['context' => 16, 'q' => 1024, 'brand' => 1024,
            'category' => 256, 'attr_storage' => 1024,
            'attr_ram' => 1024, 'attr_color' => 1024,
            'min_price' => 32, 'max_price' => 32, 'in_stock' => 8,
            'inquiry' => 8, 'orderby' => 32, 'per_page' => 8,
            'page' => 16, 'limit' => 8, 'ids' => 256];
        $args = [];
        foreach ($caps as $name => $maxLength) {
            $args[$name] = self::arg($maxLength);
        }
        foreach ($extraAttrSlugs as $slug) {
            $slug = trim((string) $slug);
            // Tab-5 slug grammar (00/04 §2): [a-z][a-z0-9_]{1,31}.
            if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/', $slug)
                || in_array($slug, self::RESERVED_ATTR_SLUGS, true)) {
                continue;
            }
            $args['attr_' . $slug] = self::arg(1024);
        }
        return $args;
    }

    /** @return array<string, mixed> one declared arg */
    private static function arg(int $maxLength): array
    {
        return [
            'type' => 'string',
            'required' => false,
            'maxLength' => $maxLength,
            'sanitize_callback' => [self::class, 'sanitizeArg'],
        ];
    }
}
