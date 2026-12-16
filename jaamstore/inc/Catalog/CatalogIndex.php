<?php
/**
 * ایندکس تایپ‌دار کاتالوگ (دور ۶، بند B ممیزی سخت‌گیرانه).
 *
 * پیش از این جستجو و فست‌ها با meta_query و LIKE روی postmeta
 * (_jaam_search_index و…) انجام می‌شد — کند و بدون ساختار تایپ‌دار.
 * این کلاس جدول اختصاصی wp_jaam_catalog_index را نگه می‌دارد:
 *   - product_id          کلید اصلی (شناسه محصول)
 *   - brand / brand_key   برند نمایشی فارسی + کلید نرمال‌شده لاتین/فارسی
 *   - storage / ram       فست‌های تایپ‌دار متنی
 *   - price               DECIMAL(20,2) برای بازه قیمت و مرتب‌سازی
 *   - can_order/in_stock/featured/on_sale   پرچم‌های TINYINT
 *   - search_text         متن نرمال‌شده جستجو + ایندکس FULLTEXT
 *
 * کوئری جستجو/فست از این جدول انجام می‌شود (CollectionQuery آن را به
 * post__in تبدیل می‌کند)؛ متاهای _jaam_* همچنان برای سازگاری به‌روزرسانی
 * می‌شوند ولی دیگر مسیر جستجو نیستند.
 *
 * خودترمیم: اگر جدول حذف شود یا خالی شود یا نسخه‌اش عقب باشد، اولین
 * درخواست جستجو آن را بازسازی می‌کند — بدون اقدام ادمین. همچنین هنگام
 * فعال‌سازی قالب و ارتقای نسخه، نصب+بک‌فیل خودکار انجام می‌شود.
 *
 * @package JaamStore\Catalog
 */

declare( strict_types=1 );

namespace JaamStore\Catalog;

final class CatalogIndex {

	public const TABLE_VERSION = 1;

	private const OPTION_VERSION = 'jaamstore_catalog_table_version';
	private const MAX_BACKFILL = 5000;
	private const MAX_QUERY_IDS = 5000;

	private static bool $ready_checked = false;
	private static bool $ready = false;
	private static bool $backfill_running = false;

	/** ثبت هوک‌ها: نصب هنگام فعال‌سازی + بررسی نسخه در هر init. */
	public static function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'after_switch_theme', [ self::class, 'on_activation' ] );
		add_action( 'init', [ self::class, 'maybe_install' ] );
	}

	public static function table_name(): string {
		global $wpdb;
		$prefix = isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->prefix ) ? (string) $wpdb->prefix : 'wp_';
		return $prefix . 'jaam_catalog_index';
	}

	private static function wpdb() {
		global $wpdb;
		return isset( $wpdb ) && is_object( $wpdb ) ? $wpdb : null;
	}

	/**
	 * ساخت/به‌روزرسانی جدول با dbDelta (همان الگوی SessionStore).
	 * اگر dbDelta در دسترس نباشد (مثلاً محیط تست بدون WP) بی‌صدا رد می‌شود.
	 */
	public static function install(): bool {
		$wpdb = self::wpdb();
		if ( ! $wpdb ) {
			return false;
		}
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) ) {
			$upgrade = ABSPATH . 'wp-admin/includes/upgrade.php';
			if ( is_file( $upgrade ) ) {
				require_once $upgrade;
			}
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			return false;
		}
		$table   = self::table_name();
		$charset = isset( $wpdb->charset ) && '' !== (string) $wpdb->charset ? (string) $wpdb->charset : 'utf8mb4';
		$sql     = "CREATE TABLE {$table} (
			product_id bigint(20) unsigned NOT NULL,
			brand varchar(191) NOT NULL DEFAULT '',
			brand_key varchar(191) NOT NULL DEFAULT '',
			storage varchar(191) NOT NULL DEFAULT '',
			ram varchar(191) NOT NULL DEFAULT '',
			price decimal(20,2) NOT NULL DEFAULT 0,
			can_order tinyint(1) NOT NULL DEFAULT 0,
			in_stock tinyint(1) NOT NULL DEFAULT 0,
			featured tinyint(1) NOT NULL DEFAULT 0,
			on_sale tinyint(1) NOT NULL DEFAULT 0,
			search_text text NOT NULL,
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY (product_id),
			KEY brand_key (brand_key),
			KEY can_order_price (can_order, price),
			KEY featured (featured),
			KEY on_sale (on_sale),
			FULLTEXT KEY search_text (search_text)
		) DEFAULT CHARSET={$charset};";
		dbDelta( $sql );
		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION_VERSION, self::TABLE_VERSION, false );
		}
		return true;
	}

	/** فعال‌سازی قالب: نصب جدول + بک‌فیل کامل (بدون اقدام دستی ادمین). */
	public static function on_activation(): void {
		if ( self::install() ) {
			self::backfill_all();
		}
	}

	/** بررسی نسخه در init: پس از ارتقای نسخه قالب، جدول تازه و بک‌فیل می‌شود. */
	public static function maybe_install(): void {
		if ( self::$backfill_running || ! self::wpdb() || ! function_exists( 'get_option' ) ) {
			return;
		}
		if ( (int) get_option( self::OPTION_VERSION, 0 ) >= self::TABLE_VERSION && self::table_exists() ) {
			return;
		}
		self::on_activation();
	}

	private static function table_exists(): bool {
		$wpdb = self::wpdb();
		if ( ! $wpdb || ! method_exists( $wpdb, 'get_var' ) ) {
			return false;
		}
		$table = self::table_name();
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		return null !== $found;
	}

	private static function row_count(): int {
		$wpdb = self::wpdb();
		if ( ! $wpdb || ! method_exists( $wpdb, 'get_var' ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table_name() );
	}

	private static function catalog_has_products(): bool {
		if ( function_exists( 'wp_count_posts' ) ) {
			$counts = wp_count_posts( 'product' );
			if ( is_object( $counts ) ) {
				$total = 0;
				foreach ( get_object_vars( $counts ) as $count ) {
					$total += (int) $count;
				}
				return $total > 0;
			}
		}
		// ندانستن بهتر از حدس منفی است: بک‌فیل روی کاتالوگ خالی بی‌اثر است.
		return true;
	}

	/**
	 * اطمینان از آماده‌بودن جدول برای کوئری — خودترمیم در هر درخواست:
	 * جدول حذف/خالی/قدیمی باشد، همان درخواست آن را می‌سازد و پر می‌کند.
	 * نتیجه در سطح درخواست کش می‌شود (یک بار بررسی).
	 */
	public static function ensure_ready(): bool {
		if ( self::$ready_checked ) {
			return self::$ready;
		}
		self::$ready_checked = true;

		if ( ! self::wpdb() ) {
			self::$ready = false;
			return false;
		}

		if ( ! self::table_exists() || ( function_exists( 'get_option' ) && (int) get_option( self::OPTION_VERSION, 0 ) < self::TABLE_VERSION ) ) {
			self::install();
		}

		if ( self::table_exists() && 0 === self::row_count() && self::catalog_has_products() ) {
			self::backfill_all();
		}

		self::$ready = self::table_exists()
			&& ( self::row_count() > 0 || ! self::catalog_has_products() );

		return self::$ready;
	}

	/**
	 * بک‌فیل کامل جدول از روی DTO محصولات (همان مسیر rebuild_all_index
	 * که متاها را هم می‌نویسد و از آن طریق upsert می‌شود).
	 */
	public static function backfill_all( int $max = self::MAX_BACKFILL ): int {
		if ( self::$backfill_running ) {
			return 0;
		}
		self::$backfill_running = true;
		try {
			// memo درون‌درخواستی ممکن است محصولات را «قبلاً ایندکس‌شده» بداند و
			// نوشتن ردیف تایپ‌دار را رد کند؛ بک‌فیل باید همه را دوباره بنویسد.
			ProductAdapter::clear_request_memo();
			$count = ProductAdapter::rebuild_all_index( $max );
			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPTION_VERSION, self::TABLE_VERSION, false );
			}
			return $count;
		} finally {
			self::$backfill_running = false;
		}
	}

	/** کلید نرمال‌شده برند برای مقایسه تایپ‌دار (اپل ← apple، موبو ← موبو). */
	public static function brand_key( string $brand ): string {
		return Normalizer::normalize_search( $brand );
	}

	/**
	 * درج/به‌روزرسانی یک ردیف محصول از روی DTO (همان DTOای که متاها را پر می‌کند).
	 * dedupe رویدادهای ووکامرس در ProductAdapter انجام می‌شود؛ اینجا هر فراخوانی
	 * یک replace است.
	 */
	public static function upsert_product( int $id, array $dto ): bool {
		$wpdb = self::wpdb();
		if ( ! $wpdb || $id <= 0 || ! method_exists( $wpdb, 'replace' ) ) {
			return false;
		}
		$now = function_exists( 'current_time' ) ? (string) current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
		$row = [
			'product_id'  => $id,
			'brand'       => (string) ( $dto['brand'] ?? '' ),
			'brand_key'   => self::brand_key( (string) ( $dto['brand'] ?? '' ) ),
			'storage'     => (string) ( $dto['storage'] ?? '' ),
			'ram'         => (string) ( $dto['ram'] ?? '' ),
			'price'       => (float) ( $dto['price'] ?? 0 ),
			'can_order'   => ! empty( $dto['can_order'] ) ? 1 : 0,
			'in_stock'    => ! empty( $dto['in_stock'] ) ? 1 : 0,
			'featured'    => ! empty( $dto['featured'] ) ? 1 : 0,
			'on_sale'     => ! empty( $dto['on_sale'] ) ? 1 : 0,
			'search_text' => (string) ( $dto['search_index'] ?? '' ),
			'updated_at'  => $now,
		];
		$result = $wpdb->replace(
			self::table_name(),
			$row,
			[ '%d', '%s', '%s', '%s', '%s', '%f', '%d', '%d', '%d', '%d', '%s', '%s' ]
		);
		return false !== $result;
	}

	/** حذف ردیف محصول (زباله/حذف) — هوک در ProductAdapter ثبت می‌شود. */
	public static function delete_product_by_id( $id ): void {
		$wpdb = self::wpdb();
		$id   = (int) $id;
		if ( ! $wpdb || $id <= 0 || ! method_exists( $wpdb, 'delete' ) ) {
			return;
		}
		$wpdb->delete( self::table_name(), [ 'product_id' => $id ], [ '%d' ] );
	}

	/**
	 * ساخت SQL کوئری شناسه‌ها از روی فیلترها.
	 *
	 * @param array{terms?:string[],brand?:string,storage?:string,ram?:string,min?:float,max?:float,available?:bool,require_orderable?:bool,source?:string,force_brand_apple?:bool} $filters
	 * @return array{0:string,1:array} [meta-sql با placeholder، آرگومان‌ها]
	 */
	public static function build_query( array $filters ): array {
		$where = [ '1=1' ];
		$args  = [];

		$terms = [];
		foreach ( (array) ( $filters['terms'] ?? [] ) as $term ) {
			$term = trim( (string) $term );
			if ( '' !== $term ) {
				$terms[] = $term;
			}
		}
		if ( $terms ) {
			// FULLTEXT برای مقیاس: همه ترم‌ها + اجباری؛ ترم‌های کوتاه (<۴ نویسه
			// که ft_min_word_len حذفشان می‌کند) با LIKE روی ستون تایپ‌دار پوشش داده می‌شوند.
			$bool_terms = [];
			foreach ( $terms as $term ) {
				$bool_terms[] = '+' . str_replace( [ '+', '-', '*', '"', '(', ')', '~' ], '', $term );
			}
			$where[] = 'MATCH (search_text) AGAINST (%s IN BOOLEAN MODE)';
			$args[]  = implode( ' ', $bool_terms );
			foreach ( $terms as $term ) {
				if ( function_exists( 'mb_strlen' ) ? mb_strlen( $term, 'UTF-8' ) < 4 : strlen( $term ) < 4 ) {
					$where[] = 'search_text LIKE %s';
					$args[]  = '%' . self::esc_like( $term ) . '%';
				}
			}
		}

		$brand = (string) ( $filters['brand'] ?? '' );
		if ( '' !== $brand ) {
			$where[] = 'brand = %s';
			$args[]  = $brand;
		} elseif ( ! empty( $filters['force_brand_apple'] ) ) {
			// قانون airpod رفرنس: فقط برند اپل (brand_key تایپ‌دار).
			$where[] = 'brand_key = %s';
			$args[]  = self::brand_key( 'اپل' );
		}

		if ( '' !== (string) ( $filters['storage'] ?? '' ) ) {
			$where[] = 'storage = %s';
			$args[]  = (string) $filters['storage'];
		}
		if ( '' !== (string) ( $filters['ram'] ?? '' ) ) {
			$where[] = 'ram = %s';
			$args[]  = (string) $filters['ram'];
		}

		$min = (float) ( $filters['min'] ?? 0 );
		$max = (float) ( $filters['max'] ?? 0 );
		if ( $min > 0 ) {
			$where[] = 'price >= %f';
			$args[]  = $min;
		}
		if ( $max > 0 ) {
			$where[] = 'price <= %f';
			$args[]  = $max;
		}

		// عین رفتار قبلی: available یا حضور بازه قیمت فقط قابل‌خریدها را نگه می‌دارد.
		if ( ! empty( $filters['available'] ) || ! empty( $filters['require_orderable'] ) || $min > 0 || $max > 0 ) {
			$where[] = 'can_order = 1';
		}

		if ( 'featured' === ( $filters['source'] ?? '' ) ) {
			$where[] = 'featured = 1';
		} elseif ( 'sale' === ( $filters['source'] ?? '' ) ) {
			$where[] = 'on_sale = 1';
		}

		$sql = 'SELECT product_id FROM ' . self::table_name()
			. ' WHERE ' . implode( ' AND ', $where )
			. ' LIMIT ' . self::MAX_QUERY_IDS;

		return [ $sql, $args ];
	}

	private static function esc_like( string $term ): string {
		$wpdb = self::wpdb();
		if ( $wpdb && method_exists( $wpdb, 'esc_like' ) ) {
			return (string) $wpdb->esc_like( $term );
		}
		return addcslashes( $term, '%_\\' );
	}

	/**
	 * شناسه‌های منطبق با فیلترها از جدول تایپ‌دار.
	 *
	 * @return int[]|null null یعنی جدول در دسترس نیست (فراخواننده به مسیر قدیمی برمی‌گردد)
	 */
	public static function query_ids( array $filters ): ?array {
		$wpdb = self::wpdb();
		if ( ! $wpdb || ! method_exists( $wpdb, 'get_col' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return null;
		}
		list( $sql, $args ) = self::build_query( $filters );
		$prepared = $args ? $wpdb->prepare( $sql, $args ) : $sql;
		$ids      = $wpdb->get_col( $prepared );
		if ( ! is_array( $ids ) ) {
			return null;
		}
		return array_map( 'intval', $ids );
	}

	/** حذف کامل جدول (uninstall opt-in، بند G). */
	public static function drop_table(): void {
		$wpdb = self::wpdb();
		if ( $wpdb && method_exists( $wpdb, 'query' ) ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table_name() );
		}
	}

	/** فقط برای تست: بازنشانی پرچم‌های سطح درخواست. */
	public static function reset_request_cache_for_tests(): void {
		self::$ready_checked    = false;
		self::$ready            = false;
		self::$backfill_running = false;
	}
}
