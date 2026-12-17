<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

/** V1 stored only compatibility metadata. V2 adds a typed projection and two inverted indexes. */
/** Store searchable catalog projections and invalidate their caches. */
final class IndexStore {

    public const VERSION     = '2';
    public const VERSION_KEY = 'jaam_catalog_index_version';
    private const STAMP      = 'jaam_catalog_stamp';

    /** Create or migrate the required database tables. */
    public static function install(): void {
        global $wpdb;
        if ( ! function_exists( 'wc_get_product' ) || get_option( self::VERSION_KEY ) === self::VERSION ) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $prefix  = $wpdb->prefix;
        $collate = $wpdb->get_charset_collate();
        $tables  = array(
            'catalog'    => 'post_id bigint unsigned NOT NULL,
                brand varchar(191) NOT NULL,
                brand_key bigint unsigned NOT NULL,
                storage int unsigned NOT NULL,
                ram int unsigned NOT NULL,
                price bigint unsigned NOT NULL,
                can_order tinyint unsigned NOT NULL,
                available tinyint unsigned NOT NULL,
                rank_score tinyint unsigned NOT NULL,
                fingerprint char(64) NOT NULL,
                PRIMARY KEY  (post_id),
                KEY brand (brand_key,post_id),
                KEY storage (storage,post_id),
                KEY ram (ram,post_id),
                KEY price (can_order,price,post_id),
                KEY available (available,post_id),
                KEY rank_score (rank_score,post_id)',
            'tokens'     => 'post_id bigint unsigned NOT NULL,
                token varchar(120) NOT NULL,
                PRIMARY KEY  (token,post_id),
                KEY post_id (post_id)',
            'capacities' => 'post_id bigint unsigned NOT NULL,
                kind varchar(8) NOT NULL,
                gb int unsigned NOT NULL,
                PRIMARY KEY  (kind,gb,post_id),
                KEY post_id (post_id)',
        );
        foreach ( $tables as $name => $definition ) {
            $table = $prefix . 'jaam_' . $name;
            dbDelta( "CREATE TABLE $table (\n$definition\n) $collate;" );
            if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
                return;
            }
        }
        // Warm the first page immediately; no manual action even on a theme upgrade.
        update_option( self::VERSION_KEY, self::VERSION );
        self::invalidate();
        ProductIndex::schedule();
        ProductIndex::batch( 1 );
    }

    /** Invalidate cached results after their source data changes. */
    public static function invalidate(): void {
        update_option( self::STAMP, wp_generate_uuid4(), false );
    }

    /** Return the current catalog cache generation. */
    public static function stamp(): string {
        return (string) get_option( self::STAMP, '0' );
    }

    /** Compute a stable unsigned lookup key for a brand. */
    public static function brandKey( string $brand ): string {
        // Use a narrow numeric index even for free-form labels. The query also compares the label.
        return sprintf( '%u', crc32( $brand ) );
    }

    /**
     * Extract searchable words and joined model codes.
     *
     * @return list<string>
     */
    public static function tokens( string $normalized ): array {
        $words  = explode( ' ', $normalized );
        $result = array();
        for ( $i = 0; $i < count( $words ); $i++ ) {
            $word = $words[ $i ];
            if ( $word === '' ) {
                continue;
            }
            if ( in_array( $word, array( 'a', 's', 'x' ), true ) && ctype_digit( $words[ $i + 1 ] ?? '' ) ) {
                $result[] = $word . substr( $words[ $i + 1 ], 0, 119 );
            }
            $result[] = preg_match( '/^.{1,120}/us', $word, $m ) ? $m[0] : '';
        }
        return array_values( array_unique( $result ) );
    }

    /** Delete all indexed values for one product. */
    public static function remove( int $id ): void {
        global $wpdb;
        if ( get_option( self::VERSION_KEY ) !== self::VERSION ) {
            return;
        }
        foreach ( array( 'tokens', 'capacities', 'catalog' ) as $table ) {
            $wpdb->delete( $wpdb->prefix . 'jaam_' . $table, array( 'post_id' => $id ) );
        }
        self::invalidate();
    }

    /**
     * Write the fingerprint last so an interrupted projection is retried on the next sync.
     *
     * @param array<string,mixed> $index
     */
    public static function project( int $id, array $index, bool $stock, string $hash ): bool {
        global $wpdb;
        $prefix = $wpdb->prefix . 'jaam_';
        $old    = $wpdb->get_var(
            $wpdb->prepare( "SELECT fingerprint FROM {$prefix}catalog WHERE post_id=%d", $id ),
        );
        if ( $old === $hash ) {
            return false;
        }
        $row          = array(
            'post_id'     => $id,
            'brand'       => $index['brand'],
            'brand_key'   => self::brandKey( $index['brand'] ),
            'price'       => $index['price'],
            'available'   => (int) $stock,
            'can_order'   => $index['can_order'],
            'rank_score'  => $index['rank'],
            'fingerprint' => $hash,
        );
        $capacityRows = array();
        foreach ( array( 'storage', 'ram' ) as $kind ) {
            $values       = array_filter( array_map( 'intval', explode( ',', $index[ $kind ] ) ) );
            $row[ $kind ] = (int) reset( $values );
            foreach ( $values as $value ) {
                $capacityRows[] = $wpdb->prepare( '(%d,%s,%d)', $id, $kind, $value );
            }
        }
        $tokenRows = array();
        foreach ( self::tokens( $index['search_index'] ) as $word ) {
            $tokenRows[] = $wpdb->prepare( '(%d,%s)', $id, $word );
        }
        foreach (
            array(
                'tokens'     => array( 'post_id,token', $tokenRows ),
                'capacities' => array( 'post_id,kind,gb', $capacityRows ),
            )
            as $table => [$columns, $rows]
        ) {
            if ( $wpdb->delete( $prefix . $table, array( 'post_id' => $id ) ) === false ) {
                return false;
            }
            foreach ( array_chunk( $rows, 200 ) as $chunk ) {
                if (
                    $wpdb->query(
                        "INSERT IGNORE INTO $prefix$table ($columns) VALUES " . implode( ',', $chunk ),
                    ) === false
                ) {
                    return false;
                }
            }
        }
        return $wpdb->replace( $prefix . 'catalog', $row ) !== false;
    }
}
