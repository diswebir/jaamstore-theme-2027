<?php
declare(strict_types=1);
namespace JaamStore\Catalog;
use JaamStore\Meta;
use JaamStore\UI\Icons;
use JaamStore\Admin\ThemeOptions\StudioPresets;

/** Supply shared catalog template data and actions. */
final class Storefront {

    /** Read a sanitized scalar catalog query parameter. */
    public static function input( string $key ): string {
        return sanitize_text_field( wp_unslash( Meta::text( $_GET[ $key ] ?? '' ) ) );
    }
    /**
     * Read selected public attribute filters.
     *
     * @return array<string,int>
     */
    public static function attributes(): array {
        $values = array();
        foreach ( jaam_settings( 'shop' )['filters'] as $key ) {
            $id = absint( self::input( 'facet_' . $key ) );
            if ( $id && taxonomy_exists( $key ) ) {
                $values[ $key ] = $id;
            }
        }
        return $values;
    }
    /** Resolve category artwork for the storefront. */
    public static function art( int $id ): string {
        return StudioPresets::url( Meta::text( get_term_meta( $id, '_jaam_cat_art', true ) ) ) ?:
            (string) wp_get_attachment_image_url(
                absint( Meta::text( get_term_meta( $id, 'thumbnail_id', true ) ) ),
                'medium',
            );
        }
    /**
     * Resolve a configured product rail in display order.
     *
     * @param array<string,mixed> $rail
     * @return array<int,\WP_Post>
     */
    public static function products( array $rail, int $exclude = 0 ): array {
        if ( ! function_exists( 'wc_get_product' ) ) {
            return array();
        }
        $visibility = wc_get_product_visibility_term_ids();
        $tax        = array(
            array(
                'taxonomy' => 'product_visibility',
                'field'    => 'term_taxonomy_id',
                'terms'    => array( $visibility['exclude-from-catalog'], $visibility['outofstock'] ),
                'operator' => 'NOT IN',
            ),
        );
        if ( $rail['category'] ) {
            $tax[] = array(
                'taxonomy' => 'product_cat',
                'terms'    => (array) $rail['category'],
            );
        }
        $args = array(
            'post_type'    => 'product',
            'post_status'  => 'publish',
            'has_password' => false,
            'numberposts'  => $rail['count'],
            'exclude'      => array( $exclude ),
        );
        if ( $rail['source'] === 'featured' ) {
            $tax[] = array(
                'taxonomy' => 'product_visibility',
                'field'    => 'term_taxonomy_id',
                'terms'    => array( $visibility['featured'] ),
            );
        }
        if ( in_array( $rail['source'], array( 'manual', 'sale' ), true ) ) {
            $ids =
                $rail['source'] === 'sale'
                    ? wc_get_product_ids_on_sale()
                    : array_filter( array_column( $rail['products'], 'product' ) );
            if ( ! $ids ) {
                return array();
            }
            unset( $args['exclude'] );
            $args['post__in'] = $ids;
            if ( $rail['source'] === 'manual' ) {
                $args['orderby'] = 'post__in';
            }
        }
        $posts = get_posts( $args + array( 'tax_query' => $tax ) );
        ProductImages::prime( $posts );
        return $posts;
    }
    /**
     * Render wishlist and comparison controls.
     *
     * @param array<string,mixed> $data
     */
    public static function actions( array $data, bool $compareOnly = false ): void {
        $item = wp_json_encode(
            array_intersect_key( $data, array_flip( array( 'id', 'title', 'url', 'image', 'slug' ) ) ),
        );
        foreach (
            array(
                'favorites' => array( 'heart', __( 'علاقه‌مندی', 'jaamstore' ) ),
                'compare'   => array( 'arrow-right-left', __( 'مقایسه', 'jaamstore' ) ),
            )
            as $key => [$icon, $title]
        ) {
            if ( $compareOnly && $key !== 'compare' ) {
                continue;
            }
            printf(
                '<button type="button" class="icon-button %s-action" aria-label="%s" aria-pressed="false" data-list="%s" data-item="%s">%s%s</button>',
                $key === 'compare' ? 'compare' : 'favorite',
                esc_attr( $title ),
                $key,
                esc_attr( (string) $item ),
                Icons::get( $icon ),
                $compareOnly ? __( 'مقایسه', 'jaamstore' ) : '',
            );
        }
    }
    /**
     * Render a price or availability label.
     *
     * @param array<string,mixed> $data
     */
    public static function money( array $data ): void {
        if ( $data['mode'] !== 'buy' ) {
            echo '<span class="inquiry">',
                $data['mode'] === 'inquiry' ? __( 'استعلام قیمت', 'jaamstore' ) : __( 'ناموجود', 'jaamstore' ),
                '</span>';
            return;
        }
        if ( ! empty( $data['regular'] ) ) {
            echo '<del>';
            get_template_part(
                'template-parts/ui/money',
                null,
                array(
                    'amount'   => $data['regular'],
                    'currency' => 'IRT',
                )
            );
            echo '</del>';
        }
        get_template_part(
            'template-parts/ui/money',
            null,
            array(
                'amount'   => $data['price'],
                'currency' => 'IRT',
            )
        );
    }
    /** Render page links for the requested query key. */
    public static function pagination( int $page, int $pages, string $key ): void {
        if ( $pages < 2 ) {
            return;
        }
        $links = paginate_links(
            array(
                'base'      => add_query_arg( $key, '%#%', remove_query_arg( $key ) ),
                'current'   => $page,
                'total'     => $pages,
                'type'      => 'array',
                'prev_text' => '→',
                'next_text' => '←',
            )
        );
        echo '<nav class="pages-links">';
        foreach ( (array) $links as $link ) {
            echo wp_kses_post(
                preg_replace_callback( '~>([0-9]+)<~', fn( $m ) => '>' . Normalizer::fa( $m[1] ) . '<', $link ),
            );
        }
        echo '</nav>';
    }
}
