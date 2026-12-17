<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

use JaamStore\Meta;

/** Refresh product search projections after WooCommerce changes. */
final class ProductIndex {

    /** @var array<int,true> */
    private static array $pending = array();

    /** Register the hooks and filters for this service. */
    public static function register(): void {
        foreach (
            array(
                'woocommerce_new_product',
                'woocommerce_update_product',
                'woocommerce_new_product_variation',
                'woocommerce_update_product_variation',
                'woocommerce_product_set_stock_status',
                'woocommerce_variation_set_stock_status',
                'save_post_product',
                'save_post_product_variation',
                'before_delete_post',
                'wp_trash_post',
                'untrashed_post',
            )
            as $hook
        ) {
            add_action( $hook, array( self::class, 'queue' ) );
        }
        foreach ( array( 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock' ) as $hook ) {
            add_action( $hook, static fn( $product ) => self::queue( $product->get_id() ) );
        }
        add_action(
            'set_object_terms',
            static function ( $id, $terms, $ttIds, $taxonomy ) {
                if (
                    in_array( $taxonomy, array( 'product_cat', 'product_brand' ), true ) ||
                    str_starts_with( $taxonomy, 'pa_' )
                ) {
                    self::queue( $id );
                }
            },
            20,
            4,
        );
        // One final read after WooCommerce, stock sync and the classic metaboxes have all saved.
        add_action(
            'shutdown',
            static function () {
                foreach ( array_keys( self::$pending ) as $id ) {
                    self::sync( $id );
                }
            },
            20,
        );
        add_action( 'init', array( IndexStore::class, 'install' ), 30 );
        add_action( 'after_switch_theme', array( self::class, 'schedule' ) );
        add_action( 'update_option_woocommerce_currency', array( self::class, 'schedule' ) );
        add_action(
            'update_option_jaamstore_options',
            static function ( $old, $new ) {
                if ( ( $old['shop'] ?? null ) !== ( $new['shop'] ?? null ) ) {
                    self::schedule();
                }
            },
            10,
            2,
        );
        add_action(
            'add_option_jaamstore_options',
            static function ( $key, $options ) {
                if ( isset( $options['shop'] ) ) {
                    self::schedule();
                }
            },
            10,
            2,
        );
        add_action(
            'edited_term',
            static function ( $id, $tt, $taxonomy ) {
                if ( ! self::tracked( $taxonomy ) ) {
                    return;
                }
                $ids = get_objects_in_term( $id, $taxonomy );
                if ( is_array( $ids ) ) {
                    self::affected( array_map( 'intval', $ids ) );
                }
            },
            10,
            3,
        );
        add_action(
            'delete_term',
            static function ( $id, $tt, $taxonomy, $term, $ids ) {
                if ( self::tracked( $taxonomy ) ) {
                    self::affected( array_map( 'intval', $ids ) );
                }
            },
            10,
            5,
        );
        add_action(
            'jaam_index_ids',
            static function ( array $ids ) {
                foreach ( $ids as $id ) {
                    self::sync( (int) $id );
                }
            }
        );
        add_action(
            'jaam_index_batch',
            static function ( $page ) {
                if ( self::batch( $page ) === 50 ) {
                    wp_schedule_single_event( time() + 5, 'jaam_index_batch', array( $page + 1 ) );
                }
            }
        );
    }

    private static function tracked( string $taxonomy ): bool {
        return in_array( $taxonomy, array( 'product_cat', 'product_brand' ), true ) ||
            str_starts_with( $taxonomy, 'pa_' );
        }

    /**
     * @param array<int,int> $ids
     */
    private static function affected( array $ids ): void {
        IndexStore::invalidate();
        foreach ( array_chunk( $ids, 50 ) as $n => $chunk ) {
            if ( $n === 0 ) {
                foreach ( $chunk as $id ) {
                    self::queue( (int) $id );
                }
            } else {
                wp_schedule_single_event( time() + $n, 'jaam_index_ids', array( $chunk ) );
            }
        }
    }

    /** Queue an index rebuild unless one is already scheduled. */
    public static function schedule(): void {
        if ( ! wp_next_scheduled( 'jaam_index_batch', array( 1 ) ) ) {
            wp_schedule_single_event( time() + 5, 'jaam_index_batch', array( 1 ) );
        }
    }

    /** Index a page of published products and return its size. */
    public static function batch( int $page ): int {
        if ( ! function_exists( 'wc_get_product' ) ) {
            return 0;
        }
        $posts = get_posts(
            array(
                'post_type'   => 'product',
                'post_status' => 'publish',
                'orderby'     => 'ID',
                'order'       => 'ASC',
                'numberposts' => 50,
                'paged'       => $page,
            )
        );
        ProductImages::prime( $posts );
        foreach ( $posts as $post ) {
            self::sync( $post->ID );
        }
        return count( $posts );
    }

    /** Defer projection until product and variation writes finish. */
    public static function queue( int $id ): void {
        if ( get_post_type( $id ) === 'product_variation' ) {
            $id = wp_get_post_parent_id( $id );
        }
        if ( $id && get_post_type( $id ) === 'product' ) {
            self::$pending[ $id ] = true;
        }
    }

    /** Refresh or remove a single product projection. */
    public static function sync( int $id ): void {
        if ( ! function_exists( 'wc_get_product' ) ) {
            return;
        }
        if ( get_post_status( $id ) !== 'publish' ) {
            IndexStore::remove( $id );
            return;
        }
        $product = wc_get_product( $id );
        if ( ! $product ) {
            return;
        }
        $data  = ProductAdapter::card( $product );
        $parts = array(
            $data['name'],
            $data['title'],
            $data['caption'],
            $data['brand'],
            $data['color'],
            Meta::text( $product->get_sku() ),
        );
        foreach ( $data['groups'] as $specs ) {
            $parts[] = implode( ' ', $specs );
        }
        $terms = get_the_terms( $id, 'product_cat' );
        if ( is_array( $terms ) ) {
            $parts[] = implode( ' ', wp_list_pluck( $terms, 'name' ) );
        }
        if ( preg_match( '/^.{191}/us', $data['brand'], $match ) ) {
            $data['brand'] = $match[0];
        }
        $index = array(
            'brand'        => $data['brand'],
            'storage'      => implode( ',', $data['storage_gb'] ),
            'ram'          => implode( ',', $data['ram_gb'] ),
            'can_order'    => (int) $data['canOrder'],
            'price'        => $data['price'],
            'rank'         =>
                (int) $data['canOrder'] * 4 + (int) $data['inStock'] * 2 + (int) $data['imageIsOriginal'],
            'search_index' => Normalizer::search( wp_strip_all_tags( implode( ' ', $parts ) ) ),
        );
        $hash  = hash(
            'sha256',
            serialize(
                array(
                    IndexStore::VERSION,
                    $index,
                    $data['inStock'],
                    $product->get_status(),
                    $product->get_catalog_visibility(),
                    $product->get_category_ids(),
                    get_post_field( 'post_password', $id ) !== '',
                )
            ),
        );
        if ( ! IndexStore::project( $id, $index, $data['inStock'], $hash ) ) {
            return;
        }
        foreach ( $index as $key => $value ) {
            if ( get_post_meta( $id, '_jaam_' . $key, true ) !== (string) $value ) {
                update_post_meta( $id, '_jaam_' . $key, wp_slash( (string) $value ) );
            }
        }
        IndexStore::invalidate();
        clean_post_cache( $id );
    }
}
