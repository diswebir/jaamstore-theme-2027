<?php
/**
 * تست ایندکس تایپ‌دار کاتالوگ (دور ۶، بند B ممیزی سخت‌گیرانه):
 * جدول wp_jaam_catalog_index با ستون‌های تایپ‌دار و FULLTEXT،
 * کوئری جستجو/فست از جدول (نه postmeta)، بک‌فیل خودکار هنگام ایندکس،
 * خودترمیم پس از حذف دستی جدول، dedupe درون‌درخواستی.
 *
 * wpdb جعلی اینجا یک ارزیابی‌گر حداقلی برای SQL تولیدشده توسط
 * CatalogIndex است تا معنای فیلترها (نه فقط شکل SQL) آزموده شود.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Catalog\CatalogIndex;
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\Catalog\ProductAdapter;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

if ( ! class_exists( __NAMESPACE__ . '\\JaamFakeWpdb', false ) ) {
	/** wpdb جعلی با ردیف‌های درون‌حافظه و ارزیابی SQL تایپ‌دار. */
	class JaamFakeWpdb {
		public string $prefix  = 'wp_';
		public string $charset = 'utf8mb4';
		/** @var array<int,array> */
		public array $rows = [];
		/** @var string[] */
		public array $queries = [];
		public int $replace_calls = 0;
		public bool $installed = false;

		public function prepare( $sql, ...$args ) {
			if ( 1 === count( $args ) && is_array( $args[0] ) ) {
				$args = $args[0];
			}
			$i = 0;
			return preg_replace_callback(
				'/%[sdfi]/',
				static function ( $m ) use ( &$i, $args ) {
					$v = $args[ $i ] ?? '';
					$i++;
					if ( '%i' === $m[0] ) {
						return '`' . str_replace( '`', '``', (string) $v ) . '`';
					}
					if ( '%d' === $m[0] ) {
						return (string) (int) $v;
					}
					if ( '%f' === $m[0] ) {
						return (string) (float) $v;
					}
					return "'" . addslashes( (string) $v ) . "'";
				},
				(string) $sql
			);
		}

		private function table_exists(): bool {
			return $this->installed || ! empty( $GLOBALS['jaam_fake_table_exists'] );
		}

		public function get_var( $sql ) {
			$this->queries[] = (string) $sql;
			if ( false !== strpos( (string) $sql, 'SHOW TABLES LIKE' ) ) {
				return $this->table_exists() ? 'wp_jaam_catalog_index' : null;
			}
			if ( false !== strpos( (string) $sql, 'COUNT(*)' ) ) {
				return $this->table_exists() ? (string) count( $this->rows ) : null;
			}
			return null;
		}

		public function query( $sql ) {
			$this->queries[] = (string) $sql;
			if ( false !== strpos( (string) $sql, 'DROP TABLE' ) ) {
				$this->installed = false;
				$this->rows      = [];
				$GLOBALS['jaam_fake_table_exists'] = false;
			}
			return 0;
		}

		public function replace( $table, $data, $format = null ) {
			++$this->replace_calls;
			$this->installed                         = true;
			$GLOBALS['jaam_fake_table_exists'] = true;
			$this->rows[ (int) $data['product_id'] ] = $data;
			return 1;
		}

		public function delete( $table, $where, $where_format = null ) {
			unset( $this->rows[ (int) ( $where['product_id'] ?? 0 ) ] );
			return 1;
		}

		public function esc_like( $text ) {
			return addcslashes( (string) $text, '%_\\' );
		}

		private function contains_ci( string $haystack, string $needle ): bool {
			if ( function_exists( 'mb_strtolower' ) ) {
				$haystack = mb_strtolower( $haystack, 'UTF-8' );
				$needle   = mb_strtolower( $needle, 'UTF-8' );
			} else {
				$haystack = strtolower( $haystack );
				$needle   = strtolower( $needle );
			}
			return false !== strpos( $haystack, $needle );
		}

		private function unquote( string $raw ): string {
			$raw = trim( $raw );
			if ( strlen( $raw ) >= 2 && "'" === $raw[0] ) {
				return stripslashes( substr( $raw, 1, -1 ) );
			}
			return $raw;
		}

		/** ارزیابی حداقلی WHERE تولیدشده CatalogIndex روی ردیف‌ها. */
		public function get_col( $sql ) {
			$this->queries[] = (string) $sql;
			$sql_str         = (string) $sql;
			$limit_pos       = strpos( $sql_str, ' LIMIT ' );
			if ( false !== $limit_pos ) {
				$sql_str = substr( $sql_str, 0, $limit_pos );
			}
			$matched = [];
			foreach ( $this->rows as $id => $row ) {
				$ok = true;
				foreach ( explode( ' AND ', $sql_str ) as $cond ) {
					$cond = trim( $cond );
					if ( '' === $cond || false !== strpos( $cond, 'SELECT product_id FROM' ) || '1=1' === $cond ) {
						continue;
					}
					if ( false !== strpos( $cond, 'MATCH (search_text) AGAINST' ) ) {
						if ( 1 === preg_match( "/AGAINST \\('((?:\\\\.|[^'])*)'/", $sql_str, $mm ) ) {
							foreach ( explode( ' ', stripslashes( $mm[1] ) ) as $term ) {
								$term = ltrim( $term, '+' );
								if ( '' !== $term && ! $this->contains_ci( (string) $row['search_text'], $term ) ) {
									$ok = false;
								}
							}
						}
						continue;
					}
					if ( 1 === preg_match( "/^search_text LIKE ('(?:\\\\.|[^'])*')$/", $cond, $lm ) ) {
						$pattern = $this->unquote( $lm[1] );
						$needle  = str_replace( [ '\\%', '\\_', '\\\\' ], [ '%', '_', '\\' ], trim( $pattern, '%' ) );
						if ( ! $this->contains_ci( (string) $row['search_text'], $needle ) ) {
							$ok = false;
						}
						continue;
					}
					if ( 1 === preg_match( "/^(\w+) = ('(?:\\\\.|[^'])*'|\d+)$/", $cond, $em ) ) {
						$expected = $this->unquote( $em[2] );
						$actual   = (string) ( $row[ $em[1] ] ?? '' );
						if ( is_numeric( $expected ) && is_numeric( $actual ) ) {
							if ( (float) $actual !== (float) $expected ) {
								$ok = false;
							}
						} elseif ( $actual !== $expected ) {
							$ok = false;
						}
						continue;
					}
					if ( 1 === preg_match( '/^price (>=|<=) ([\d.]+)$/', $cond, $pm ) ) {
						$price = (float) ( $row['price'] ?? 0 );
						if ( '>=' === $pm[1] && $price < (float) $pm[2] ) {
							$ok = false;
						}
						if ( '<=' === $pm[1] && $price > (float) $pm[2] ) {
							$ok = false;
						}
					}
				}
				if ( $ok ) {
					$matched[] = $id;
				}
			}
			return $matched;
		}
	}
}

final class CatalogIndexTest extends TestCase {

	private JaamFakeWpdb $wpdb;

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		ProductAdapter::clear_request_memo();
		CatalogIndex::reset_request_cache_for_tests();
		$this->wpdb             = new JaamFakeWpdb();
		$GLOBALS['wpdb']        = $this->wpdb;
		$GLOBALS['jaam_fake_table_exists'] = false;
		$this->seed_store();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		CatalogIndex::reset_request_cache_for_tests();
		parent::tearDown();
	}

	private function attr( string $name, string $taxonomy, array $terms ): array {
		return [ 'name' => $name, 'taxonomy' => $taxonomy, 'terms' => $terms ];
	}

	private function seed_store(): void {
		$products = [
			101 => new \JaamFakeWCProduct( [ 'id' => 101, 'name' => 'iPhone 17 Pro آیفون ۱۷ پرو', 'slug' => 'iphone-17-pro', 'price' => '90000000', 'regular_price' => '95000000', 'category_ids' => [ 11 ], 'attributes' => [ $this->attr( 'برند', 'pa_brand', [ 'اپل' ] ) ] ] ),
			102 => new \JaamFakeWCProduct( [ 'id' => 102, 'name' => 'گوشی موبایل سامسونگ Galaxy S26 Ultra', 'slug' => 'galaxy-s26-ultra', 'price' => '80000000', 'regular_price' => '80000000', 'category_ids' => [ 12 ], 'attributes' => [ $this->attr( 'برند', 'pa_brand', [ 'سامسونگ' ] ) ] ] ),
			103 => new \JaamFakeWCProduct( [ 'id' => 103, 'name' => 'گوشی پوکو Poco X8 Pro', 'slug' => 'poco-x8-pro', 'price' => '30000000', 'regular_price' => '30000000', 'category_ids' => [ 16 ], 'attributes' => [ $this->attr( 'برند', 'pa_brand', [ 'پوکو' ] ) ] ] ),
			104 => new \JaamFakeWCProduct( [ 'id' => 104, 'name' => 'مک‌بوک ایر MacBook Air', 'slug' => 'macbook-air', 'price' => '', 'regular_price' => '', 'category_ids' => [ 17 ], 'attributes' => [ $this->attr( 'برند', 'pa_brand', [ 'اپل' ] ) ] ] ),
			105 => new \JaamFakeWCProduct( [ 'id' => 105, 'name' => 'ایرپاد پرو Apple AirPod Pro', 'slug' => 'airpod-pro', 'price' => '12000000', 'regular_price' => '12000000', 'category_ids' => [ 14 ], 'attributes' => [ $this->attr( 'برند', 'pa_brand', [ 'اپل' ] ) ] ] ),
			106 => new \JaamFakeWCProduct( [ 'id' => 106, 'name' => 'ساعت هوشمند MOBO H1', 'slug' => 'mobo-h1', 'price' => '5000000', 'regular_price' => '5000000', 'category_ids' => [ 18 ], 'attributes' => [ $this->attr( 'برند', 'pa_brand', [ 'موبو' ] ) ] ] ),
			107 => new \JaamFakeWCProduct( [ 'id' => 107, 'name' => 'اسپیکر بلوتوث SIERRA', 'slug' => 'sierra-speaker', 'price' => '7000000', 'regular_price' => '7000000', 'category_ids' => [ 19 ], 'attributes' => [ $this->attr( 'برند', 'pa_brand', [ 'سیرا' ] ) ] ] ),
			108 => new \JaamFakeWCProduct( [ 'id' => 108, 'name' => 'ایرپاد اقتصادی Generic AirPod', 'slug' => 'airpod-generic', 'price' => '1000000', 'regular_price' => '1000000', 'category_ids' => [ 14 ], 'attributes' => [ $this->attr( 'برند', 'pa_brand', [ 'متفرقه' ] ) ] ] ),
		];
		$GLOBALS['jaam_test_products'] = $products;
		$base_ts = 1700000000;
		foreach ( $products as $id => $product ) {
			jaam_fake_add_post( $id, 'product', 'publish', (string) $product->get_slug(), $base_ts + $id * 100, (array) $product->get_category_ids() );
		}
		CatalogIndex::install();
		foreach ( array_keys( $products ) as $id ) {
			ProductAdapter::index_product_by_id( $id );
		}
		CatalogIndex::reset_request_cache_for_tests();
	}

	private function result_ids( array $result ): array {
		return array_map( static fn( $dto ) => (int) $dto['id'], (array) $result['products'] );
	}

	public function test_install_sql_is_typed_with_fulltext(): void {
		$sql = implode( "\n", (array) ( $GLOBALS['jaam_fake_dbdelta'] ?? [] ) );
		self::assertStringContainsString( 'CREATE TABLE wp_jaam_catalog_index', $sql );
		self::assertStringContainsString( 'product_id bigint(20) unsigned NOT NULL', $sql );
		self::assertStringContainsString( 'price decimal(20,2)', $sql );
		self::assertStringContainsString( 'brand_key varchar(191)', $sql );
		self::assertStringContainsString( 'can_order tinyint(1)', $sql );
		self::assertStringContainsString( 'FULLTEXT KEY search_text (search_text)', $sql );
		self::assertStringContainsString( 'PRIMARY KEY (product_id)', $sql );
		self::assertSame( 1, (int) get_option( 'jaamstore_catalog_table_version', 0 ) );
	}

	public function test_indexing_fills_typed_rows_and_brand_keys(): void {
		self::assertCount( 8, $this->wpdb->rows );
		self::assertSame( 'اپل', $this->wpdb->rows[104]['brand'] );
		self::assertSame( 'apple', $this->wpdb->rows[104]['brand_key'] );
		self::assertSame( 'موبو', $this->wpdb->rows[106]['brand'] );
		self::assertSame( 'موبو', $this->wpdb->rows[106]['brand_key'] );
		self::assertSame( 'apple', CatalogIndex::brand_key( 'اپل' ) );
	}

	public function test_six_live_probes_exactly_one_result_via_typed_table(): void {
		$probes = [
			'iphone17' => 101,
			'ایفون ۱۷' => 101,
			'گلکسی' => 102,
			'samsung' => 102,
			'پوکو' => 103,
			'مک بوک' => 104,
		];
		foreach ( $probes as $query => $expected ) {
			$result = CollectionQuery::query( [ 'q' => $query ] );
			self::assertSame( 1, (int) $result['total'], 'پروب دقیقاً یک نتیجه: ' . $query );
			self::assertSame( [ $expected ], $this->result_ids( $result ), 'پروب: ' . $query );
		}
	}

	public function test_search_queries_do_not_use_postmeta_like(): void {
		$GLOBALS['jaam_fake_queries'] = [];
		CollectionQuery::query( [ 'q' => 'گلکسی' ] );
		$found_search_like = false;
		foreach ( (array) $GLOBALS['jaam_fake_queries'] as $args ) {
			foreach ( (array) ( $args['meta_query'] ?? [] ) as $clause ) {
				if ( is_array( $clause ) && '_jaam_search_index' === ( $clause['key'] ?? '' ) ) {
					$found_search_like = true;
				}
			}
		}
		self::assertFalse( $found_search_like, 'جستجو نباید از LIKE روی postmeta استفاده کند' );

		$typed_sql = implode( "\n", $this->wpdb->queries );
		self::assertStringContainsString( 'wp_jaam_catalog_index', $typed_sql );
		self::assertStringContainsString( 'MATCH (search_text) AGAINST', $typed_sql );
		self::assertStringNotContainsString( 'postmeta', $typed_sql );
	}

	public function test_facets_via_typed_table(): void {
		$apple = CollectionQuery::query( [ 'brand' => 'اپل' ] );
		foreach ( [ 101, 104, 105 ] as $id ) {
			self::assertContains( $id, $this->result_ids( $apple ) );
		}
		self::assertNotContains( 108, $this->result_ids( $apple ) );

		// بازه قیمت: فقط قابل‌خریدها و بالای حداقل.
		$pricey = CollectionQuery::query( [ 'min' => '85000000' ] );
		self::assertSame( [ 101 ], $this->result_ids( $pricey ) );

		// قانون airpod: فقط برند اپل از جدول تایپ‌دار. مشتق‌سازی برند در DTO
		// عنوان «airpod» را اپل می‌کند؛ برای آزمودن خود قانون، ردیفی با برند
		// غیراپل و متن airpod مستقیم در جدول تایپ‌دار می‌گذاریم.
		CatalogIndex::upsert_product( 108, [ 'brand' => 'متفرقه', 'storage' => '', 'ram' => '', 'price' => 1000000, 'can_order' => true, 'in_stock' => true, 'featured' => false, 'on_sale' => false, 'search_index' => 'generic airpod هدفون بی‌سیم' ] );
		$airpod = CollectionQuery::query( [ 'q' => 'airpod' ] );
		self::assertContains( 105, $this->result_ids( $airpod ) );
		self::assertNotContains( 108, $this->result_ids( $airpod ) );
	}

	public function test_self_heal_after_manual_table_drop(): void {
		$before = CollectionQuery::query( [ 'q' => 'گلکسی' ] );
		self::assertSame( 1, (int) $before['total'] );

		// حذف دستی جدول‌ها (سناریوی پذیرش بند B): بدون اقدام ادمین.
		$this->wpdb->query( 'DROP TABLE IF EXISTS wp_jaam_catalog_index' );
		self::assertCount( 0, $this->wpdb->rows );
		CatalogIndex::reset_request_cache_for_tests();

		$after = CollectionQuery::query( [ 'q' => 'گلکسی' ] );
		self::assertSame( 1, (int) $after['total'], 'پس از حذف جدول، جستجو خودترمیم می‌شود' );
		self::assertSame( [ 102 ], $this->result_ids( $after ) );
		self::assertCount( 8, $this->wpdb->rows, 'بک‌فیل خودکار همه ردیف‌ها را برگرداند' );
	}

	public function test_empty_table_self_heals_on_search(): void {
		$this->wpdb->rows = [];
		$GLOBALS['jaam_fake_table_exists'] = true;
		CatalogIndex::reset_request_cache_for_tests();

		$result = CollectionQuery::query( [ 'q' => 'پوکو' ] );
		self::assertSame( 1, (int) $result['total'] );
		self::assertCount( 8, $this->wpdb->rows );
	}

	public function test_dedupe_multiple_events_one_request(): void {
		ProductAdapter::clear_request_memo();
		$calls_before = $this->wpdb->replace_calls;
		ProductAdapter::index_product_by_id( 101 );
		ProductAdapter::index_product_by_id( 101 );
		ProductAdapter::handle_save_post( 101 );
		self::assertSame( 1, $this->wpdb->replace_calls - $calls_before, 'رویدادهای تکراری یک درخواست یک upsert دارند' );
	}

	public function test_query_ids_facets_and_terms_directly(): void {
		$terms = array_values( array_filter( explode( ' ', Normalizer::normalize_search( 'ایفون ۱۷' ) ) ) );
		self::assertSame( [ 101 ], CatalogIndex::query_ids( [ 'terms' => $terms ] ) );
		self::assertSame( [ 104 ], CatalogIndex::query_ids( [ 'terms' => [ 'macbook' ] ] ) );
		// can_order در DTO از موجودی می‌آید (مک‌بوک بدون قیمت هم در هارنس قابل‌خرید
		// است)؛ قانون تایپ‌دار با ردیف مصنوعی can_order=0 آزموده می‌شود.
		CatalogIndex::upsert_product( 200, [ 'brand' => 'اپل', 'storage' => '', 'ram' => '', 'price' => 0, 'can_order' => false, 'in_stock' => false, 'featured' => false, 'on_sale' => false, 'search_index' => 'apple استعلامی' ] );
		$apple_orderable = CatalogIndex::query_ids( [ 'brand' => 'اپل', 'available' => true ] );
		sort( $apple_orderable );
		self::assertContains( 101, $apple_orderable );
		self::assertContains( 105, $apple_orderable );
		self::assertNotContains( 200, $apple_orderable );
	}

	/**
	 * ترم کوتاه (<۴ نویسه) زیر ft_min_word_len است: در MATCH می‌ماند و تنها ترم
	 * باشد، MATCH هیچ ردیفی نمی‌دهد (جستجوی «JM» در CI یکپارچه خالی برمی‌گشت).
	 * ترم کوتاه باید فقط با LIKE پوشش داده شود.
	 */
	public function test_build_query_short_term_uses_like_without_match(): void {
		list( $sql, $args ) = CatalogIndex::build_query( [ 'terms' => [ 'jm' ] ] );
		self::assertStringNotContainsString( 'MATCH', $sql );
		self::assertStringContainsString( 'search_text LIKE', $sql );
		self::assertContains( '%jm%', $args );
	}

	public function test_build_query_long_term_uses_match_without_like(): void {
		list( $sql, $args ) = CatalogIndex::build_query( [ 'terms' => [ 'product' ] ] );
		self::assertStringContainsString( 'MATCH (search_text) AGAINST', $sql );
		self::assertStringNotContainsString( 'search_text LIKE', $sql );
		self::assertContains( '+product', $args );
	}

	public function test_build_query_mixed_terms_split_match_and_like(): void {
		list( $sql, $args ) = CatalogIndex::build_query( [ 'terms' => [ 'jm', 'product' ] ] );
		self::assertStringContainsString( 'MATCH (search_text) AGAINST', $sql );
		self::assertStringContainsString( 'search_text LIKE', $sql );
		self::assertContains( '+product', $args );
		self::assertNotContains( '+jm', $args );
		self::assertContains( '%jm%', $args );
	}
}
