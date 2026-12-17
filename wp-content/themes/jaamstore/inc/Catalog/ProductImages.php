<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

use JaamStore\Meta;

use JaamStore\Admin\ThemeOptions\StudioPresets;

/** Prime image caches and choose category fallbacks. */
final class ProductImages {

    /**
     * Prime term caches for product image resolution.
     *
     * @param array<int,\WP_Post|int> $posts
     */
    public static function prime( array $posts ): void {
        $ids = array();
        foreach ( $posts as $post ) {
            if ( ( $post->post_type ?? '' ) === 'product' ) {
                $ids[] = $post->ID;
            }
        }
        if ( ! $ids ) {
            return;
        }
        update_object_term_cache( $ids, 'product' );
        $terms = array();
        foreach ( $ids as $id ) {
            $categories = get_the_terms( $id, 'product_cat' );
            foreach ( is_array( $categories ) ? $categories : array() as $category ) {
                $terms[ $category->term_id ] = true;
                if ( $category->parent ) {
                    $terms[ $category->parent ] = true;
                }
            }
        }
        // Fetch one generation at a time, not one ancestor query per product.
        $generation = array_keys( $terms );
        while ( $generation ) {
            _prime_term_caches( $generation, false );
            $next = array();
            foreach ( $generation as $termId ) {
                $term = get_term( $termId, 'product_cat' );
                if ( ! empty( $term->parent ) && ! isset( $terms[ $term->parent ] ) ) {
                    $next[]                 = $term->parent;
                    $terms[ $term->parent ] = true;
                }
            }
            $generation = $next;
        }
        if ( $terms ) {
            update_termmeta_cache( array_keys( $terms ) );
            $attachments = array();
            foreach ( array_keys( $terms ) as $id ) {
                $image = Meta::text( get_term_meta( $id, '_jaam_fallback_img', true ) );
                if ( ctype_digit( $image ) && (int) $image > 0 ) {
                    $attachments[] = (int) $image;
                }
            }
            if ( $attachments ) {
                _prime_post_caches( array_unique( $attachments ), false, true );
            }
        }
    }

    /** Register the hooks and filters for this service. */
    public static function register(): void {
        add_action(
            'loop_start',
            static function ( $query ) {
                self::prime( $query->posts );
            }
        );
        add_filter(
            'woocommerce_product_get_image',
            static function ( $html, $product, $size, $attrs, $placeholder ) {
                if ( ! $placeholder || is_admin() || $product->is_type( 'variation' ) ) {
                    return $html;
                }
                return self::decorate( $html, $product, false );
            },
            20,
            5,
        );
        add_filter(
            'woocommerce_single_product_image_thumbnail_html',
            static function ( $html, $id ) {
                global $product;
                if ( ! ( $product instanceof \WC_Product ) || (int) $id !== (int) $product->get_image_id() ) {
                    return $html;
                }
                return self::decorate( $html, $product, true );
            },
            20,
            2,
        );
    }

    /** Resolve a product image from category or theme defaults. */
    public static function fallback( int $id ): string {
        $terms      = get_the_terms( $id, 'product_cat' );
        $priorities = array();
        foreach ( is_array( $terms ) ? $terms : array() as $term ) {
            $chain = array_merge( array( $term->term_id ), get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
            foreach ( $chain as $depth => $termId ) {
                $priorities[ $termId ] = count( $chain ) - $depth;
            }
        }
        arsort( $priorities );
        foreach ( array_keys( $priorities ) as $termId ) {
            $url = StudioPresets::url( Meta::text( get_term_meta( $termId, '_jaam_fallback_img', true ) ) );
            if ( $url ) {
                return $url;
            }
        }
        return get_theme_file_uri( 'assets/images/fallbacks/category-tech.png' );
    }

    private static function decorate( string $html, \WC_Product $product, bool $single ): string {
        $tags = new \WP_HTML_Tag_Processor( $html );
        if ( ! $tags->next_tag( 'img' ) ) {
            return $html;
        }
        $fallback = self::fallback( $product->get_id() );
        $tags->set_attribute( 'data-jaam-fallback', $fallback );
        $missing = ! $product->get_image_id();
        if ( $missing ) {
            $tags->remove_attribute( 'srcset' );
            $tags->set_attribute( 'src', $fallback );
            $tags->set_attribute( 'alt', $product->get_name() );
        }
        $notice = $single
            ? '<small class="jaam-image-note"' . ( $missing ? '' : ' hidden' ) . '>' . esc_html__( 'تصویر نمایشی است', 'jaamstore' ) . '</small>'
            : '';
        return $tags->get_updated_html() . $notice;
    }
}
