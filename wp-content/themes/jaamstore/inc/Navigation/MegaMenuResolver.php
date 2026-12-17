<?php
declare(strict_types=1);
namespace JaamStore\Navigation;

/** Resolve cached menu groups and public link targets. */
final class MegaMenuResolver {

    /** Resolve a storefront destination URL. */
    public static function route( string $key ): string {
        static $urls           = array();
        return $urls[ $key ] ??= jaam_page_url( $key ) ?: home_url( '/' . $key . '/' );
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function termLink( \WP_Term $term, bool $mark ): ?array {
        $url = get_term_link( $term );
        return is_wp_error( $url )
            ? null
            : array(
                'title' => $term->name,
                'url'   => $url,
                'empty' => $mark && ! $term->count,
            );
        }

    /**
     * Find public product category links matching a search term.
     *
     * @return list<array<string,mixed>>
     */
    public static function matches( string $query ): array {
        if ( $query === '' || ! taxonomy_exists( 'product_cat' ) ) {
            return array();
        }
        $terms = get_terms(
            array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'name__like' => $query,
                'number'     => 3,
            )
        );
        return is_array( $terms )
            ? array_values( array_filter( array_map( fn( $t ) => self::termLink( $t, false ), $terms ) ) )
            : array();
        }

    /**
     * Resolve an editor link to a public destination.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>|null
     */
    public static function link( array $row, bool $mark = false ): ?array {
        $title = $row['title'];
        $url   = $row['url'];
        if ( ! $url && $row['category'] ) {
            $term = get_term( $row['category'], 'product_cat' );
            $link = $term instanceof \WP_Term ? self::termLink( $term, $mark ) : null;
            if ( $link && $title ) {
                $link['title'] = $title;
            }
            return $link;
        }
        $id = $row['page'] ?: $row['post'];
        if ( ! $url && $id && get_post_status( $id ) === 'publish' ) {
            $url   = get_permalink( $id );
            $title = $title ?: get_the_title( $id );
        }
        return $title && $url ? compact( 'title', 'url' ) : null;
    }

    /** Register the hooks and filters for this service. */
    public static function register(): void {
        foreach ( array( 'save_post_product', 'save_post_product_variation', 'save_post_post', 'save_post_page', 'deleted_post', 'clean_term_cache', 'set_object_terms', 'update_option_jaamstore_options', 'update_option_permalink_structure', 'update_option_page_for_posts', 'woocommerce_update_product', 'woocommerce_product_set_stock_status' ) as $hook ) {
            add_action( $hook, array( self::class, 'invalidate' ), 100, 0 );
        }
    }
    /** Invalidate cached results after their source data changes. */
    public static function invalidate(): void {
        delete_transient( 'jaam_mega' );
        delete_transient( 'jaam_category_counts' );
    }
    /**
     * Retrieve cached product categories for navigation.
     *
     * @return array<int,\WP_Term>
     */
    public static function categories(): array {
        $cached = get_transient( 'jaam_category_counts' );
        if ( is_array( $cached ) && $cached['locale'] === get_locale() ) {
            return $cached['terms'];
        }
        $terms = get_terms(
            array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'pad_counts' => true,
            )
        );
        if ( ! is_array( $terms ) ) {
            return array();
        }
        set_transient(
            'jaam_category_counts',
            array(
                'locale' => get_locale(),
                'terms'  => $terms,
            ),
            900
        );
        return $terms;
    }
    /**
     * Build or reuse the menu groups for the current settings.
     *
     * @param array<string,mixed> $settings
     * @return array<int,array<string,mixed>>
     */
    public static function groups( array $settings ): array {
        $hash   = md5( serialize( array( $settings, get_locale(), home_url( '/' ) ) ) );
        $cached = get_transient( 'jaam_mega' );
        if ( is_array( $cached ) && $cached['hash'] === $hash ) {
            return $cached['groups'];
        }
        $groups = self::resolve( $settings );
        set_transient( 'jaam_mega', compact( 'hash', 'groups' ), 900 );
        return $groups;
    }
    /**
     * @param array<string,mixed> $settings
     * @return array<int,array<string,mixed>>
     */
    private static function resolve( array $settings ): array {
        $groups = array();
        $mark   = $settings['show_empty'];
        foreach ( $settings['mega'] as $group ) {
            $columns = array();
            $url     = $group['url'];
            if ( $group['mode'] === 'manual' ) {
                foreach ( array_slice( $group['columns'], 0, 3 ) as $column ) {
                    $links = array_filter( array_map( fn( $row ) => self::link( $row, $mark ), $column['links'] ) );
                    if ( $links ) {
                        $columns[] = array(
                            'title' => $column['title'],
                            'links' => $links,
                        );
                    }
                }
            } elseif ( $group['mode'] === 'journal' ) {
                $url       = $url ?: self::route( 'blog' );
                $posts     = get_posts(
                    array(
                        'cat'          => $group['topic'],
                        'numberposts'  => 6,
                        'post_status'  => 'publish',
                        'has_password' => false,
                    )
                );
                $columns[] = array(
                    'title' => __( 'تازه‌های مجله', 'jaamstore' ),
                    'links' => array_map(
                        fn( $p ) => array(
                            'title' => \JaamStore\Meta::text( get_post_meta( $p->ID, '_jaam_menu_short_title', true ) ) ?: $p->post_title,
                            'url'   => get_permalink( $p ),
                        ),
                        $posts,
                    ),
                );
            } elseif ( $group['parent'] || $group['mode'] === 'roots' ) {
                $parent = 0;
                if ( $group['mode'] === 'roots' ) {
                    $url = $url ?: self::route( 'categories' );
                } else {
                    $term = get_term( $group['parent'], 'product_cat' );
                    if ( ! ( $term instanceof \WP_Term ) ) {
                        continue;
                    }
                    $url    = $url ?: self::termLink( $term, false )['url'] ?? '';
                    $parent = $term->term_id;
                }
                $terms = get_terms(
                    array(
                        'taxonomy'   => 'product_cat',
                        'parent'     => $parent,
                        'hide_empty' => false,
                    )
                );
                if ( is_array( $terms ) && $terms ) {
                    $links = array_filter( array_map( fn( $t ) => self::termLink( $t, $mark ), $terms ) );
                    foreach ( array_chunk( $links, (int) ceil( count( $terms ) / 3 ) ) as $chunk ) {
                        $columns[] = array(
                            'title' => '',
                            'links' => $chunk,
                        );
                    }
                }
            }
            if ( ! $group['title'] || ( ! $columns && ! $url ) ) {
                continue;
            }
            $group['columns'] = $columns;
            $group['url']     = $url ?: self::route( 'shop' );
            $groups[]         = $group;
        }
        return $groups;
    }
}
