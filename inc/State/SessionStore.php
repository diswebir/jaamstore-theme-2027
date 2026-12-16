<?php
/**
 * jaamstore — جدول و کوکی نشست سبک (فاز ۶).
 *
 * انتخاب‌های کاربر (علاقه‌مندی/مقایسه/سبد) در جدول `jaam_sessions`
 * با کلید کوکی ۹۰ روزهٔ `jaam_session` نگه داشته می‌شوند؛ هنگام لاگین
 * کاربر، نشست به `user_id` وردپرس هم گره می‌خورد.
 *
 * @package JaamStore
 */

namespace JaamStore\State;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SessionStore {

	/** نام کوکی. */
	public const COOKIE = 'jaam_session';

	/** نام جدول (بدون پیشوند). */
	public const TABLE = 'jaam_sessions';

	/** اعتبار کوکی: ۹۰ روز. */
	public const LIFETIME = 90 * 86400; // DAY_IN_SECONDS وردپرس همیشه ۸۶۴۰۰ است.

	/** نسخهٔ اسکیما (برای گارد dbDelta). */
	public const SCHEMA_VERSION = '1.0.0';

	/** سقف علاقه‌مندی‌ها. */
	public const MAX_FAVORITES = 100;

	/** سقف مقایسه. */
	public const MAX_COMPARE = 4;

	/** سقف ردیف‌های سبد. */
	public const MAX_CART_LINES = 50;

	/** سقف تعداد هر ردیف سبد. */
	public const MAX_QTY = 20;

	/** @var string|null شناسهٔ نشست جاری (کش سراسری). */
	private static ?string $session_id = null;

	/** @var array<string, mixed>|null دادهٔ خوانده‌شده. */
	private static ?array $data = null;

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'after_switch_theme', array( __CLASS__, 'install' ) );
	}

	/**
	 * ساخت/به‌روزرسانی جدول هنگام فعال‌سازی قالب.
	 */
	public static function install(): void {
		self::ensure_table();
	}

	/**
	 * گارد idempotent ساخت جدول (بساز اگر نسخه عوض شده).
	 */
	public static function ensure_table(): void {
		global $wpdb;

		if ( get_option( 'jaam_sessions_db_version' ) === self::SCHEMA_VERSION ) {
			return;
		}

		$table   = $wpdb->prefix . self::TABLE;
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			session_id varchar(64) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			data longtext NOT NULL,
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (session_id),
			KEY user_id (user_id)
		) {$charset};";

		if ( function_exists( 'dbDelta' ) ) {
			if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
			dbDelta( $sql );
		}

		update_option( 'jaam_sessions_db_version', self::SCHEMA_VERSION );
	}

	/**
	 * شناسهٔ نشست جاری (از کوکی یا ساخت تازه + ست کردن کوکی).
	 */
	public static function session_id(): string {
		if ( null !== self::$session_id ) {
			return self::$session_id;
		}

		$raw   = isset( $_COOKIE[ self::COOKIE ] ) ? (string) $_COOKIE[ self::COOKIE ] : '';
		$valid = preg_match( '/^[a-f0-9]{32}$/', $raw ) ? $raw : '';

		if ( '' === $valid ) {
			$valid = bin2hex( random_bytes( 16 ) );
			self::set_session_cookie( $valid );
		}

		self::$session_id = $valid;

		return $valid;
	}

	/**
	 * پارامترهای کوکی (برای تست و شفافیت).
	 *
	 * @return array{name: string, value: string, expires: int, path: string, httponly: bool, samesite: string, secure: bool}
	 */
	public static function cookie_params( string $value = '' ): array {
		return array(
			'name'     => self::COOKIE,
			'value'    => '' !== $value ? $value : self::session_id(),
			'expires'  => time() + self::LIFETIME,
			'path'     => '/',
			'httponly' => true,
			'samesite' => 'Lax',
			'secure'   => function_exists( 'is_ssl' ) ? (bool) is_ssl() : false,
		);
	}

	/**
	 * ست کردن کوکی نشست (بی‌صدا اگر هدرها بسته شده‌اند).
	 */
	private static function set_session_cookie( string $value ): void {
		if ( headers_sent() ) {
			return;
		}

		$p = self::cookie_params( $value );
		setcookie( $p['name'], $p['value'], array(
			'expires'  => $p['expires'],
			'path'     => $p['path'],
			'secure'   => $p['secure'],
			'httponly' => $p['httponly'],
			'samesite' => $p['samesite'],
		) );
	}

	/**
	 * خواندن دادهٔ نشست (با نرمال‌سازی و سقف‌ها).
	 *
	 * @return array{favorites: int[], compare: int[], cart: array<int, array{id: int, quantity: int}>}
	 */
	public static function get(): array {
		if ( null !== self::$data ) {
			return self::$data;
		}

		self::ensure_table();
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE;
		$id    = self::session_id();
		$raw   = $wpdb->get_var( $wpdb->prepare( "SELECT data FROM {$table} WHERE session_id = %s", $id ) );

		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		self::$data = self::normalize( is_array( $decoded ) ? $decoded : array() );

		return self::$data;
	}

	/**
	 * ذخیرهٔ دادهٔ نشست (اعمال سقف‌ها + اتصال کاربر لاگین‌شده).
	 *
	 * @param array<string, mixed> $data دادهٔ خام.
	 * @return array{favorites: int[], compare: int[], cart: array<int, array{id: int, quantity: int}>}
	 */
	public static function save( array $data ): array {
		$clean = self::normalize( $data );
		self::ensure_table();
		global $wpdb;

		$table    = $wpdb->prefix . self::TABLE;
		$id       = self::session_id();
		$user_id  = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$encoded  = wp_json_encode( $clean );

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (session_id, user_id, data, updated_at) VALUES (%s, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), data = VALUES(data), updated_at = VALUES(updated_at)",
				$id,
				(string) $user_id,
				(string) $encoded,
				current_time( 'mysql' )
			)
		);

		self::$data = $clean;

		return $clean;
	}

	/**
	 * ریست کش سراسری (برای تست).
	 */
	public static function reset(): void {
		self::$session_id = null;
		self::$data       = null;
	}

	/**
	 * نرمال‌سازی: اعداد صحیح، یکتا بودن، سقف‌های ۱۰۰/۴/۵۰×۲۰.
	 *
	 * @param array<string, mixed> $data دادهٔ خام.
	 * @return array{favorites: int[], compare: int[], cart: array<int, array{id: int, quantity: int}>}
	 */
	private static function normalize( array $data ): array {
		$ids = static function ( $list ): array {
			$out = array();
			foreach ( (array) $list as $id ) {
				$id = (int) $id;
				if ( $id > 0 && ! in_array( $id, $out, true ) ) {
					$out[] = $id;
				}
			}

			return $out;
		};

		$cart = array();
		$seen = array();
		foreach ( (array) ( $data['cart'] ?? array() ) as $line ) {
			$id = is_array( $line ) ? (int) ( $line['id'] ?? 0 ) : 0;
			if ( $id <= 0 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$qty = is_array( $line ) ? (int) ( $line['quantity'] ?? 1 ) : 1;
			$qty = max( 1, min( self::MAX_QTY, $qty ) );
			$seen[ $id ] = true;
			$cart[]      = array(
				'id'       => $id,
				'quantity' => $qty,
			);
			if ( count( $cart ) >= self::MAX_CART_LINES ) {
				break;
			}
		}

		return array(
			'favorites' => array_slice( $ids( $data['favorites'] ?? array() ), 0, self::MAX_FAVORITES ),
			'compare'   => array_slice( $ids( $data['compare'] ?? array() ), 0, self::MAX_COMPARE ),
			'cart'      => $cart,
		);
	}
}
