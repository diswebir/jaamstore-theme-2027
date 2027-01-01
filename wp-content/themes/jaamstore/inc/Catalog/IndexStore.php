<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

/** V1 stored only compatibility metadata. V2 adds a typed projection and two inverted indexes. */
/** Store searchable catalog projections and invalidate their caches. */
final class IndexStore {

	public const VERSION     = '3';
	public const VERSION_KEY = 'jaam_catalog_index_version';
	private const STAMP      = 'jaam_catalog_stamp';

	/** Create or migrate the required database tables. */
	public static function install( bool $repair = false, bool $reproject = false ): void {
		global $wpdb;
		if ( ! function_exists( 'wc_get_product' ) || ( ! $repair && get_option( self::VERSION_KEY ) === self::VERSION ) ) {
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
			if ( $repair && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				continue;
			}
			dbDelta( "CREATE TABLE $table (\n$definition) $collate;" );
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return;
			}
		}
		// Warm the first page immediately; never rotate generation during a repair.
		update_option( self::VERSION_KEY, self::VERSION );
		if ( ! $repair ) {
			update_option( 'jaam_projection_generation', wp_generate_uuid4() );
		}
		delete_transient( 'jaam_idx_ready' );
		self::invalidate();
		ProductIndex::schedule();
		if ( ! $repair ) {
			ProductIndex::batch( 1 );
		} elseif ( $reproject ) {
			ProductIndex::batch( 1, true );
		}
	}

	/** Check physical tables before reading cached totals, even when the schema version matches. */
	public static function ready(): bool {
		$is_cli = defined( 'WP_CLI' ) && WP_CLI;
		if ( ! $is_cli && '1' === (string) get_transient( 'jaam_idx_ready' ) && self::VERSION === get_option( self::VERSION_KEY ) ) {
			return true;
		}
		global $wpdb;
		$prefix = $wpdb->prefix . 'jaam_';
		$count  = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (%s,%s,%s)',
				$prefix . 'catalog',
				$prefix . 'tokens',
				$prefix . 'capacities'
			)
		);
		if ( '3' !== (string) $count ) {
			delete_option( self::VERSION_KEY );
			$locked = '1' === (string) $wpdb->get_var( "SELECT GET_LOCK('jaam_idx_repair', 0)" );
			if ( $locked ) {
				try {
					self::install( true, true );
				} finally {
					$wpdb->get_var( "SELECT RELEASE_LOCK('jaam_idx_repair')" );
				}
			} else {
				ProductIndex::schedule();
			}
			$ok = self::VERSION === get_option( self::VERSION_KEY );
			if ( $ok && ! $is_cli ) {
				set_transient( 'jaam_idx_ready', '1', 5 * MINUTE_IN_SECONDS );
			}
			return $ok;
		}
		$empty = $wpdb->get_var(
			"SELECT (NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}jaam_catalog)
			OR NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}jaam_tokens)
			OR (NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}jaam_capacities)
			AND (EXISTS (SELECT 1 FROM {$wpdb->prefix}jaam_catalog WHERE storage > 0)
			OR EXISTS (SELECT 1 FROM {$wpdb->prefix}jaam_catalog WHERE ram > 0))))
			AND EXISTS (SELECT 1 FROM {$wpdb->posts} WHERE post_type='product' AND post_status='publish')"
		);
		if ( $empty ) {
			$locked = '1' === (string) $wpdb->get_var( "SELECT GET_LOCK('jaam_idx_repair', 0)" );
			if ( $locked ) {
				try {
					self::install( true, true );
				} finally {
					$wpdb->get_var( "SELECT RELEASE_LOCK('jaam_idx_repair')" );
				}
			} else {
				ProductIndex::schedule();
			}
			return $locked;
		}
		if ( ! $is_cli ) {
			set_transient( 'jaam_idx_ready', '1', 5 * MINUTE_IN_SECONDS );
		}
		return null !== $empty;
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
	public static function brand_key( string $brand ): string {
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
			if ( '' === $word ) {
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
	public static function project( int $id, array $index, bool $stock, string $hash, bool $force = false ): bool {
		global $wpdb;
		$prefix = $wpdb->prefix . 'jaam_';
		if ( ! $force ) {
			$old = $wpdb->get_var(
				$wpdb->prepare( 'SELECT fingerprint FROM %i WHERE post_id=%d', $prefix . 'catalog', $id ),
			);
			if ( $old === $hash ) {
				return false;
			}
		}
		$row           = array(
			'post_id'     => $id,
			'brand'       => $index['brand'],
			'brand_key'   => self::brand_key( $index['brand'] ),
			'price'       => $index['price'],
			'available'   => (int) $stock,
			'can_order'   => $index['can_order'],
			'rank_score'  => $index['rank'],
			'fingerprint' => $hash,
		);
		$capacity_rows = array();
		foreach ( array( 'storage', 'ram' ) as $kind ) {
			$values       = array_filter( array_map( 'intval', explode( ',', $index[ $kind ] ) ) );
			$row[ $kind ] = (int) reset( $values );
			foreach ( $values as $value ) {
				$capacity_rows[] = array( $id, $kind, $value );
			}
		}
		$token_rows = array();
		foreach ( self::tokens( $index['search_index'] ) as $word ) {
			$token_rows[] = array( $id, $word );
		}
		foreach (
			array(
				'tokens'     => $token_rows,
				'capacities' => $capacity_rows,
			)
			as $table => $rows
		) {
			if ( $wpdb->delete( $prefix . $table, array( 'post_id' => $id ) ) === false ) {
				return false;
			}
			foreach ( array_chunk( $rows, 200 ) as $chunk ) {
				$values = array_merge( array( $prefix . $table ), ...$chunk );

				if ( 'tokens' === $table ) {
					$written = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ' . sprintf( '(post_id,token) VALUES %s', implode( ',', array_fill( 0, count( $chunk ), '(%d,%s)' ) ) ), $values ) );
				} else {
					$written = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ' . sprintf( '(post_id,kind,gb) VALUES %s', implode( ',', array_fill( 0, count( $chunk ), '(%d,%s,%d)' ) ) ), $values ) );
				}
				if ( false === $written ) {
					return false;
				}
			}
		}
		return $wpdb->replace( $prefix . 'catalog', $row ) !== false;
	}
}
