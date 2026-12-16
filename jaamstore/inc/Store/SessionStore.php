<?php
/**
 * مخزن نشست سمت سرور (فاز ۶ — پلن 01).
 *
 * انتخاب‌های کاربر (علاقه‌مندی/مقایسه/سبد) در جدول سبک `jaam_sessions` با کلید
 * کوکی ۹۰روزه `jaam_session` ذخیره می‌شود (معادل store_sessions رفرنس).
 * کاربر لاگین‌شده به `user_id` وصل می‌شود تا انتخاب‌ها بین دستگاه‌ها یکی بماند.
 * داده ذخیره‌شده شناسه محصول است؛ قیمت/موجودی هنگام بازیابی زنده خوانده می‌شود.
 *
 * @package JaamStore
 */

namespace JaamStore\Store;

final class SessionStore {

	public const COOKIE_NAME = 'jaam_session';

	private const TABLE_VERSION = 1;
	private const COOKIE_TTL = 7776000; // ۹۰ روز مثل رفرنس.

	private static bool $table_checked = false;

	/** ثبت هوک نصب جدول هنگام فعال‌سازی قالب + کرون روزانه هرس نشست‌های منقضی. */
	public static function register(): void {
		add_action( 'after_switch_theme', [ self::class, 'install' ] );
		add_action( 'init', [ self::class, 'schedule_prune' ] );
		add_action( 'jaam_sessions_prune', [ self::class, 'prune_expired' ] );
	}

	/** ساخت (یا به‌روزرسانی) جدول نشست‌ها و هرس فوری نشست‌های منقضی. */
	public static function install(): void {
		self::ensure_table( true );
		self::prune_expired();
	}

	/** زمان‌بندی رویداد روزانه هرس (اگر کرون وردپرس در دسترس باشد). */
	public static function schedule_prune(): void {
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}
		if ( ! wp_next_scheduled( 'jaam_sessions_prune' ) ) {
			wp_schedule_event( time() + ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 ), 'daily', 'jaam_sessions_prune' );
		}
	}

	/**
	 * حذف نشست‌هایی که از آخرین به‌روزرسانی بیش از TTL کوکی (۹۰ روز) گذشته‌اند.
	 * هر بار حداکثر ۵ دسته ۵۰۰ ردیفی تا قفل طولانی جدول رخ ندهد. @return تعداد حذف‌شده.
	 */
	public static function prune_expired(): int {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return 0;
		}
		self::ensure_table();
		$cutoff  = date( 'Y-m-d H:i:s', time() - self::COOKIE_TTL );
		$table   = self::table_name();
		$removed = 0;
		for ( $i = 0; $i < 5; $i++ ) {
			$n = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE updated_at < %s LIMIT 500", $cutoff ) );
			$removed += max( 0, $n );
			if ( $n < 500 ) {
				break;
			}
		}
		return $removed;
	}

	public static function table_name(): string {
		global $wpdb;
		$prefix = isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->prefix ) ? (string) $wpdb->prefix : 'wp_';
		return $prefix . 'jaam_sessions';
	}

	/** اطمینان از وجود جدول (تنبل در اولین استفاده؛ جدول روی سایت‌های فعال هم ساخته می‌شود). */
	public static function ensure_table( bool $force = false ): void {
		if ( self::$table_checked && ! $force ) {
			return;
		}
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) ) {
			$upgrade = ABSPATH . 'wp-admin/includes/upgrade.php';
			if ( is_file( $upgrade ) ) {
				require_once $upgrade;
			}
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			return;
		}
		$table = self::table_name();
		$charset = isset( $wpdb->charset ) && '' !== (string) $wpdb->charset ? (string) $wpdb->charset : 'utf8mb4';
		$sql = "CREATE TABLE {$table} (
			id varchar(36) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			data longtext NOT NULL,
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY (id),
			KEY user_id (user_id)
		) DEFAULT CHARSET={$charset};";
		dbDelta( $sql );
		if ( function_exists( 'update_option' ) ) {
			update_option( 'jaamstore_sessions_version', self::TABLE_VERSION, false );
		}
		self::$table_checked = true;
	}

	/** اعتبارسنجی شناسه نشست (UUID خط‌تیره‌دار ۳۶ نویسه‌ای مثل رفرنس). */
	public static function is_valid_id( string $id ): bool {
		return 1 === preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $id );
	}

	/** ساخت UUID تازه (از وردپرس اگر بود، وگرنه تصادفی استاندارد). */
	public static function new_id(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return (string) wp_generate_uuid4();
		}
		$data = random_bytes( 16 );
		$data[6] = chr( ( ord( $data[6] ) & 0x0f ) | 0x40 );
		$data[8] = chr( ( ord( $data[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $data ), 4 ) );
	}

	/** شناسه نشست درخواست جاری: کوکی معتبر یا UUID تازه. */
	public static function current_id(): string {
		$id = '';
		if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) && is_scalar( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			$id = trim( (string) $_COOKIE[ self::COOKIE_NAME ] );
		}
		return self::is_valid_id( $id ) ? $id : self::new_id();
	}

	/** ارسال کوکی نشست (HttpOnly، SameSite=Lax، نود روز). */
	public static function send_cookie( string $id ): void {
		if ( headers_sent() ) {
			return;
		}
		$secure = false;
		if ( function_exists( 'is_ssl' ) ) {
			$secure = (bool) is_ssl();
		} elseif ( isset( $_SERVER['HTTPS'] ) && 'off' !== (string) $_SERVER['HTTPS'] ) {
			$secure = true;
		}
		setcookie(
			self::COOKIE_NAME,
			$id,
			[
				'expires'  => time() + self::COOKIE_TTL,
				'path'     => '/',
				'secure'   => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);
	}

	/**
	 * بازیابی نشست درخواست جاری.
	 *
	 * @return array{id:string,user_id:int,data:array|null} data=null یعنی ردیفی نیست.
	 */
	public static function load_for_request(): array {
		self::ensure_table();
		$id = self::current_id();
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		$row = self::fetch( $id );
		if ( null === $row && $user_id > 0 ) {
			// کاربر لاگین‌شده با کوکی تازه/ناموجود: نشست قبلی متصل به حسابش adopt می‌شود.
			$by_user = self::fetch_by_user( $user_id );
			if ( null !== $by_user ) {
				$row = $by_user;
				$id = (string) $row['id'];
			}
		}

		if ( null === $row ) {
			return [ 'id' => $id, 'user_id' => $user_id, 'data' => null ];
		}
		$data = json_decode( (string) $row['data'], true );
		return [
			'id'      => (string) $row['id'],
			'user_id' => (int) $row['user_id'],
			'data'    => is_array( $data ) ? $data : null,
		];
	}

	/** ذخیره (replace) داده نشست؛ user_id جاری هم مهر می‌شود. */
	public static function save( string $id, array $data, int $user_id = 0 ): bool {
		self::ensure_table();
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return false;
		}
		if ( 0 === $user_id && function_exists( 'get_current_user_id' ) ) {
			$user_id = (int) get_current_user_id();
		}
		$now = function_exists( 'current_time' ) ? (string) current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $data ) : json_encode( $data );
		$result = $wpdb->replace(
			self::table_name(),
			[
				'id'         => $id,
				'user_id'    => $user_id,
				'data'       => false === $json ? '[]' : $json,
				'updated_at' => $now,
			],
			[ '%s', '%d', '%s', '%s' ]
		);
		return false !== $result;
	}

	/**
	 * نرمال‌سازی داده خام نشست (خالص — عین `normalize` در api/state رفرنس).
	 *
	 * برش سقف پیش از فیلتر وجود انجام می‌شود؛ شناسه‌ها یکتا می‌مانند؛ سبد فقط
	 * کالاهای موجود و قابل سفارش را نگه می‌دارد و تعداد را در ۱..۲۰ کلمپ می‌کند.
	 *
	 * @param callable(int):bool $exists محصول منتشرشده وجود دارد؟
	 * @param callable(int):bool $can_order محصول قابل سفارش است؟
	 * @return array{favorites:int[],compare:int[],cart:array<int,array{id:int,quantity:int}>}
	 */
	public static function normalize_refs( array $data, callable $exists, callable $can_order ): array {
		$ids = static function ( $list, int $limit ) use ( $exists ): array {
			$out = [];
			$seen = [];
			$list = is_array( $list ) ? array_slice( $list, 0, $limit ) : [];
			foreach ( $list as $ref ) {
				$id = self::ref_id( $ref );
				if ( $id <= 0 || isset( $seen[ $id ] ) ) {
					continue;
				}
				$seen[ $id ] = true;
				if ( $exists( $id ) ) {
					$out[] = $id;
				}
			}
			return $out;
		};

		$cart = [];
		$seen_cart = [];
		$cart_list = isset( $data['cart'] ) && is_array( $data['cart'] ) ? array_slice( $data['cart'], 0, 50 ) : [];
		foreach ( $cart_list as $item ) {
			$id = self::ref_id( $item );
			if ( $id <= 0 || isset( $seen_cart[ $id ] ) ) {
				continue;
			}
			$seen_cart[ $id ] = true;
			if ( ! $exists( $id ) || ! $can_order( $id ) ) {
				continue;
			}
			$qty = is_array( $item ) && isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
			$cart[] = [
				'id'       => $id,
				'quantity' => max( 1, min( 20, $qty ) ),
			];
		}

		return [
			'favorites' => $ids( $data['favorites'] ?? [], 100 ),
			'compare'   => $ids( $data['compare'] ?? [], 4 ),
			'cart'      => $cart,
		];
	}

	/** استخراج شناسه محصول از هر شکل مرجع پذیرفته‌شده (عدد، رشته عددی، آرایه). */
	public static function ref_id( $ref ): int {
		if ( is_numeric( $ref ) ) {
			return (int) $ref;
		}
		if ( is_array( $ref ) ) {
			if ( isset( $ref['id'] ) && is_numeric( $ref['id'] ) ) {
				return (int) $ref['id'];
			}
			if ( isset( $ref['product_id'] ) && is_numeric( $ref['product_id'] ) ) {
				return (int) $ref['product_id'];
			}
			if ( isset( $ref['product'] ) ) {
				return self::ref_id( $ref['product'] );
			}
		}
		return 0;
	}

	private static function fetch( string $id ): ?array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return null;
		}
		$table = self::table_name();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, user_id, data FROM {$table} WHERE id = %s", $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	private static function fetch_by_user( int $user_id ): ?array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return null;
		}
		$table = self::table_name();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, user_id, data FROM {$table} WHERE user_id = %d ORDER BY updated_at DESC LIMIT 1", $user_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}
}
