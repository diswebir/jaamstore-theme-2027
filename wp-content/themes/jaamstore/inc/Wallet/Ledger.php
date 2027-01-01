<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

use JaamStore\Catalog\Normalizer;
use JaamStore\Staff\Audit;
use JaamStore\Staff\Bale;

/** Immutable, idempotent, hash-chained wallet ledger backed by InnoDB row locks. */
final class Ledger {

	/** @var list<string> */
	public const KINDS = array(
		'topup_gateway',
		'topup_transfer',
		'order_payment',
		'order_refund',
		'refund_reversal',
		'admin_credit',
		'admin_debit',
	);

	/**
	 * Parse a positive whole-number Toman amount from Persian, Arabic, or Latin digits.
	 * Rejects decimals, negative numbers, garbage strings, and integer overflow.
	 */
	public static function parse_amount( mixed $raw ): int {
		if ( is_int( $raw ) ) {
			return $raw > 0 ? $raw : 0;
		}
		if ( ! is_string( $raw ) && ! is_float( $raw ) ) {
			return 0;
		}
		if ( is_float( $raw ) ) {
			if ( ! is_finite( $raw ) || floor( $raw ) !== $raw || $raw <= 0.0 || $raw >= 9223372036854775808.0 ) {
				return 0;
			}
			return (int) $raw;
		}
		$clean = trim( Normalizer::latin( $raw ) );
		// Strip thousands separators and whitespace (Persian/Arabic/ASCII commas & spaces).
		$clean = (string) str_replace( array( ',', '٬', ' ', "\t", "\u{00A0}", "\u{200C}" ), '', $clean );
		if ( '' === $clean || 1 !== preg_match( '/^[0-9]+$/D', $clean ) ) {
			return 0;
		}
		$trimmed = ltrim( $clean, '0' );
		if ( '' === $trimmed ) {
			return 0;
		}
		$int_val = (int) $trimmed;
		if ( (string) $int_val !== $trimmed || $int_val <= 0 ) {
			return 0;
		}
		return $int_val;
	}

	/** Validate a 16-digit Iranian bank card number using the Luhn checksum. */
	public static function valid_card( string $raw ): bool {
		$digits = (string) preg_replace( '/[^0-9]/', '', Normalizer::latin( $raw ) );
		if ( 16 !== strlen( $digits ) ) {
			return false;
		}
		$sum = 0;
		for ( $i = 0; $i < 16; $i++ ) {
			$d = (int) $digits[ $i ];
			if ( 0 === ( $i % 2 ) ) {
				$d *= 2;
				if ( $d > 9 ) {
					$d -= 9;
				}
			}
			$sum += $d;
		}
		return 0 === ( $sum % 10 );
	}

	/** Format a 16-digit card number into 4-digit LTR groups. */
	public static function format_card( string $raw ): string {
		$digits = (string) preg_replace( '/[^0-9]/', '', Normalizer::latin( $raw ) );
		if ( 16 !== strlen( $digits ) ) {
			return trim( $raw );
		}
		return implode( ' ', str_split( $digits, 4 ) );
	}

	/** Mask a 16-digit bank card number keeping the first 4 and last 4 digits. */
	public static function mask_card( string $raw ): string {
		$digits = (string) preg_replace( '/[^0-9]/', '', Normalizer::latin( $raw ) );
		if ( 16 !== strlen( $digits ) ) {
			return '';
		}
		return substr( $digits, 0, 4 ) . ' •••• •••• ' . substr( $digits, 12, 4 );
	}

	/** Validate an Iranian Sheba (IBAN) using ISO 7064 mod-97 without bcmath. */
	public static function valid_iban( string $raw ): bool {
		$iban = strtoupper( (string) preg_replace( '/\s+/', '', Normalizer::latin( $raw ) ) );
		if ( 1 !== preg_match( '/^IR[0-9]{24}$/D', $iban ) ) {
			return false;
		}
		$rearranged = substr( $iban, 4 ) . '1827' . substr( $iban, 2, 2 );
		$rem        = 0;
		$len        = strlen( $rearranged );
		for ( $i = 0; $i < $len; $i++ ) {
			$rem = ( $rem * 10 + (int) $rearranged[ $i ] ) % 97;
		}
		return 1 === $rem;
	}

	/** Format an Iranian IBAN into readable 4-character groups. */
	public static function format_iban( string $raw ): string {
		$iban = strtoupper( (string) preg_replace( '/\s+/', '', Normalizer::latin( $raw ) ) );
		if ( 26 !== strlen( $iban ) ) {
			return trim( $raw );
		}
		return trim( chunk_split( $iban, 4, ' ' ) );
	}

	/** Compute the chained HMAC-SHA256 digest for a single ledger entry. */
	public static function compute_hash(
		string $prev_hash,
		int $user_id,
		string $direction,
		int $amount,
		int $balance_after,
		string $idem_key,
		int $created_at,
		string $secret
	): string {
		$payload = implode(
			'|',
			array(
				$prev_hash,
				(string) $user_id,
				$direction,
				(string) $amount,
				(string) $balance_after,
				$idem_key,
				(string) $created_at,
			)
		);
		return hash_hmac( 'sha256', $payload, $secret );
	}

	/** Return the HMAC secret from wp-config.php constant or persistent non-autoloaded option. */
	public static function secret(): string {
		if ( defined( 'JAAM_WALLET_SECRET' ) ) {
			$const = constant( 'JAAM_WALLET_SECRET' );
			if ( is_string( $const ) && strlen( $const ) >= 16 ) {
				return $const;
			}
		}
		$stored = get_option( Schema::SECRET_OPTION, '' );
		if ( is_string( $stored ) && strlen( $stored ) >= 32 ) {
			return $stored;
		}
		$generated = bin2hex( random_bytes( 32 ) );
		if ( ! add_option( Schema::SECRET_OPTION, $generated, '', false ) ) {
			$reloaded = get_option( Schema::SECRET_OPTION, '' );
			if ( is_string( $reloaded ) && strlen( $reloaded ) >= 32 ) {
				return $reloaded;
			}
			update_option( Schema::SECRET_OPTION, $generated, false );
		}
		return $generated;
	}

	/** Persian display label for a transaction kind. */
	public static function kind_label( string $kind ): string {
		return match ( $kind ) {
			'topup_gateway'   => __( 'شارژ آنلاین', 'jaamstore' ),
			'topup_transfer'  => __( 'حواله بانکی', 'jaamstore' ),
			'order_payment'   => __( 'پرداخت سفارش', 'jaamstore' ),
			'order_refund'    => __( 'بازگشت وجه', 'jaamstore' ),
			'refund_reversal' => __( 'برگشت شارژ', 'jaamstore' ),
			'admin_credit'    => __( 'شارژ ادمین', 'jaamstore' ),
			'admin_debit'     => __( 'کسر ادمین', 'jaamstore' ),
			default           => __( 'تراکنش', 'jaamstore' ),
		};
	}

	/**
	 * Fetch a user's wallet state row, returning an active zero-balance default if none exists yet.
	 *
	 * @return array{user_id:int,balance:int,status:string,last_hash:string,updated_at:int}
	 */
	public static function wallet( int $user_id ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return array(
				'user_id'    => 0,
				'balance'    => 0,
				'status'     => 'active',
				'last_hash'  => '',
				'updated_at' => 0,
			);
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT user_id, balance, status, last_hash, updated_at FROM {$wpdb->prefix}jaam_wallets WHERE user_id = %d",
				$user_id
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return array(
				'user_id'    => $user_id,
				'balance'    => 0,
				'status'     => 'active',
				'last_hash'  => '',
				'updated_at' => 0,
			);
		}
		return array(
			'user_id'    => (int) $row['user_id'],
			'balance'    => (int) $row['balance'],
			'status'     => (string) $row['status'],
			'last_hash'  => (string) $row['last_hash'],
			'updated_at' => (int) $row['updated_at'],
		);
	}

	/** Return a user's current integer Toman balance. */
	public static function balance( int $user_id ): int {
		return self::wallet( $user_id )['balance'];
	}

	/**
	 * Return aggregate credit/debit totals for a user.
	 *
	 * @return array{total_credit:int,total_debit:int,tx_count:int}
	 */
	public static function stats( int $user_id ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return array(
				'total_credit' => 0,
				'total_debit'  => 0,
				'tx_count'     => 0,
			);
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(CASE WHEN direction='credit' THEN amount ELSE 0 END), 0) AS total_credit, COALESCE(SUM(CASE WHEN direction='debit' THEN amount ELSE 0 END), 0) AS total_debit, COUNT(*) AS tx_count FROM {$wpdb->prefix}jaam_wallet_tx WHERE user_id = %d",
				$user_id
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return array(
				'total_credit' => 0,
				'total_debit'  => 0,
				'tx_count'     => 0,
			);
		}
		return array(
			'total_credit' => (int) $row['total_credit'],
			'total_debit'  => (int) $row['total_debit'],
			'tx_count'     => (int) $row['tx_count'],
		);
	}

	/**
	 * Return a user's total top-up amount (gateway + approved transfer) for the current site day.
	 */
	public static function daily_topup_total( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$tz          = wp_timezone();
		$day_start   = ( new \DateTimeImmutable( 'today', $tz ) )->getTimestamp();
		$tx_sum      = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}jaam_wallet_tx WHERE user_id = %d AND kind IN ('topup_gateway','topup_transfer') AND created_at >= %d",
				$user_id,
				$day_start
			)
		);
		$trf_pending = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}jaam_wallet_transfers WHERE user_id = %d AND status = 'pending' AND created_at >= %d",
				$user_id,
				$day_start
			)
		);
		return $tx_sum + $trf_pending;
	}

	/**
	 * Atomically post an immutable ledger entry and update the wallet balance under row lock.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function post(
		int $user_id,
		string $direction,
		int $amount,
		string $kind,
		string $ref_type,
		int $ref_id,
		string $idem_key,
		string $note = '',
		int $actor_id = 0,
		bool $allow_frozen = false,
		bool $in_transaction = false
	): array|\WP_Error {
		global $wpdb;
		$idem_key = substr( trim( $idem_key ), 0, 100 );
		if ( $user_id <= 0 || ! in_array( $direction, array( 'credit', 'debit' ), true ) || $amount <= 0 || ! in_array( $kind, self::KINDS, true ) || '' === $idem_key ) {
			return new \WP_Error( 'jaam_wallet_invalid_tx', __( 'اطلاعات تراکنش کیف پول معتبر نیست.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		if (
			in_array( $kind, array( 'topup_gateway', 'topup_transfer' ), true ) &&
			( $actor_id <= 0 || ! function_exists( 'user_can' ) || ! user_can( $actor_id, Schema::CAP_REVIEW ) )
		) {
			return new \WP_Error( 'jaam_wallet_approval_required', __( 'شارژ کیف پول فقط پس از تأیید مدیر مجاز است.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		$wallets = $wpdb->prefix . 'jaam_wallets';
		$table   = $wpdb->prefix . 'jaam_wallet_tx';
		$now     = time();
		$note    = wp_html_excerpt( sanitize_text_field( $note ), 490, '' );
		$ip      = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = substr( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), 0, 45 );
		}
		if ( ! $in_transaction && false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new \WP_Error( 'jaam_wallet_db_error', __( 'خطا در شروع تراکنش کیف پول.', 'jaamstore' ), array( 'status' => 500 ) );
		}
		$rollback = static function () use ( $wpdb, $in_transaction ): void {
			if ( ! $in_transaction ) {
				$wpdb->query( 'ROLLBACK' );
			}
		};
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->prefix}jaam_wallets (user_id, balance, status, last_hash, updated_at) VALUES (%d, 0, 'active', '', %d)",
				$user_id,
				$now
			)
		);
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT balance, status, last_hash FROM {$wpdb->prefix}jaam_wallets WHERE user_id = %d FOR UPDATE",
				$user_id
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			$rollback();
			return new \WP_Error( 'jaam_wallet_db_error', __( 'خطا در قفل کردن حساب کیف پول.', 'jaamstore' ), array( 'status' => 500 ) );
		}
		$existing = self::find_by_idem( $idem_key );
		if ( null !== $existing ) {
			$rollback();
			$existing['duplicate'] = true;
			return $existing;
		}
		if ( 'frozen' === (string) $row['status'] && ! $allow_frozen ) {
			$rollback();
			return new \WP_Error( 'jaam_wallet_frozen', __( 'کیف پول شما در حال حاضر مسدود است. لطفاً با پشتیبانی تماس بگیرید.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		$before = (int) $row['balance'];
		if ( 'debit' === $direction && $before < $amount ) {
			$rollback();
			return new \WP_Error( 'jaam_wallet_insufficient', __( 'موجودی کیف پول برای انجام این تراکنش کافی نیست.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		if ( 'credit' === $direction && $amount > PHP_INT_MAX - $before ) {
			$rollback();
			return new \WP_Error( 'jaam_wallet_overflow', __( 'مبلغ تراکنش از سقف مجاز سیستمی بیشتر است.', 'jaamstore' ), array( 'status' => 422 ) );
		}
		$after = 'credit' === $direction ? $before + $amount : $before - $amount;
		if ( $after < 0 ) {
			$rollback();
			return new \WP_Error( 'jaam_wallet_insufficient', __( 'موجودی کیف پول کافی نیست.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		$hash     = self::compute_hash( (string) $row['last_hash'], $user_id, $direction, $amount, $after, $idem_key, $now, self::secret() );
		$prev_sup = $wpdb->suppress_errors( true );
		$inserted = $wpdb->insert(
			$table,
			array(
				'user_id'       => $user_id,
				'direction'     => $direction,
				'amount'        => $amount,
				'balance_after' => $after,
				'kind'          => $kind,
				'ref_type'      => substr( sanitize_key( $ref_type ), 0, 16 ),
				'ref_id'        => max( 0, $ref_id ),
				'idem_key'      => $idem_key,
				'note'          => $note,
				'actor_id'      => max( 0, $actor_id ),
				'ip'            => $ip,
				'created_at'    => $now,
				'hash'          => $hash,
			),
			array( '%d', '%s', '%d', '%d', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%d', '%s' )
		);
		$wpdb->suppress_errors( $prev_sup );
		if ( false === $inserted ) {
			$duplicate = self::find_by_idem( $idem_key );
			$rollback();
			if ( null !== $duplicate ) {
				$duplicate['duplicate'] = true;
				return $duplicate;
			}
			return new \WP_Error( 'jaam_wallet_db_error', __( 'خطا در ثبت تراکنش کیف پول.', 'jaamstore' ), array( 'status' => 500 ) );
		}
		$tx_id   = (int) $wpdb->insert_id;
		$updated = $wpdb->update(
			$wallets,
			array(
				'balance'    => $after,
				'last_hash'  => $hash,
				'updated_at' => $now,
			),
			array( 'user_id' => $user_id ),
			array( '%d', '%s', '%d' ),
			array( '%d' )
		);
		if ( false === $updated ) {
			$rollback();
			return new \WP_Error( 'jaam_wallet_db_error', __( 'خطا در به‌روزرسانی موجودی کیف پول.', 'jaamstore' ), array( 'status' => 500 ) );
		}
		if ( ! $in_transaction && false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'jaam_wallet_db_error', __( 'خطا در نهایی‌سازی تراکنش کیف پول.', 'jaamstore' ), array( 'status' => 500 ) );
		}
		return array(
			'id'            => $tx_id,
			'user_id'       => $user_id,
			'direction'     => $direction,
			'amount'        => $amount,
			'balance_after' => $after,
			'kind'          => $kind,
			'ref_type'      => substr( sanitize_key( $ref_type ), 0, 16 ),
			'ref_id'        => max( 0, $ref_id ),
			'idem_key'      => $idem_key,
			'note'          => $note,
			'actor_id'      => max( 0, $actor_id ),
			'ip'            => $ip,
			'created_at'    => $now,
			'hash'          => $hash,
			'duplicate'     => false,
		);
	}

	/**
	 * Look up an existing transaction row by its idempotency key.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function find_by_idem( string $idem_key ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, user_id, direction, amount, balance_after, kind, ref_type, ref_id, idem_key, note, actor_id, ip, created_at, hash FROM {$wpdb->prefix}jaam_wallet_tx WHERE idem_key = %s LIMIT 1",
				$idem_key
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		return self::cast_tx( $row );
	}

	/** Freeze or unfreeze a user's wallet and record an audit entry. */
	public static function freeze( int $user_id, bool $frozen, string $reason = '', int $actor_id = 0 ): bool {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return false;
		}
		$now     = time();
		$status  = $frozen ? 'frozen' : 'active';
		$wallets = $wpdb->prefix . 'jaam_wallets';
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->prefix}jaam_wallets (user_id, balance, status, last_hash, updated_at) VALUES (%d, 0, %s, '', %d)",
				$user_id,
				$status,
				$now
			)
		);
		$ok = false !== $wpdb->update(
			$wallets,
			array(
				'status'     => $status,
				'updated_at' => $now,
			),
			array( 'user_id' => $user_id ),
			array( '%s', '%d' ),
			array( '%d' )
		);
		if ( $ok ) {
			$actor = $actor_id > 0 ? get_userdata( $actor_id ) : null;
			Audit::log(
				$frozen ? 'مسدودسازی کیف پول' : 'رفع مسدودی کیف پول',
				'wallet',
				$user_id,
				$reason,
				$actor instanceof \WP_User ? $actor : null
			);
		}
		return $ok;
	}

	/**
	 * Fetch paginated transaction history for a user.
	 *
	 * @return array{items:list<array<string,mixed>>,total:int,page:int,pages:int}
	 */
	public static function history( int $user_id, string $filter = 'all', int $page = 1, int $per_page = 15 ): array {
		global $wpdb;
		$page     = max( 1, $page );
		$per_page = max( 1, min( 100, $per_page ) );
		if ( $user_id <= 0 ) {
			return array(
				'items' => array(),
				'total' => 0,
				'page'  => 1,
				'pages' => 1,
			);
		}
		$where = match ( $filter ) {
			'topup'  => "AND kind IN ('topup_gateway','topup_transfer')",
			'order'  => "AND kind = 'order_payment'",
			'refund' => "AND kind IN ('order_refund','refund_reversal')",
			'admin'  => "AND kind IN ('admin_credit','admin_debit')",
			default  => '',
		};
		$table  = $wpdb->prefix . 'jaam_wallet_tx';
		$total  = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d {$where}", $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is an allow-listed literal.
		);
		$pages  = max( 1, (int) ceil( $total / $per_page ) );
		$page   = min( $page, $pages );
		$offset = ( $page - 1 ) * $per_page;
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, direction, amount, balance_after, kind, ref_type, ref_id, idem_key, note, actor_id, ip, created_at, hash FROM {$table} WHERE user_id = %d {$where} ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is an allow-listed literal.
				$user_id,
				$per_page,
				$offset
			),
			ARRAY_A
		);
		$items  = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$items[] = self::cast_tx( $row );
			}
		}
		return array(
			'items' => $items,
			'total' => $total,
			'page'  => $page,
			'pages' => $pages,
		);
	}

	/** Return the cumulative Toman amount already refunded to the wallet ledger for an order. */
	public static function order_refunded_toman( int $order_id ): int {
		global $wpdb;
		if ( $order_id <= 0 ) {
			return 0;
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}jaam_wallet_tx WHERE kind = 'order_refund' AND ref_type = 'order' AND ref_id = %d",
				$order_id
			)
		);
	}

	/**
	 * Fetch all ledger entries linked to a specific WooCommerce order.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function for_order( int $order_id ): array {
		global $wpdb;
		if ( $order_id <= 0 ) {
			return array();
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, direction, amount, balance_after, kind, ref_type, ref_id, idem_key, note, actor_id, ip, created_at, hash FROM {$wpdb->prefix}jaam_wallet_tx WHERE ref_type = 'order' AND ref_id = %d ORDER BY id DESC",
				$order_id
			),
			ARRAY_A
		);
		$out  = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$out[] = self::cast_tx( $row );
			}
		}
		return $out;
	}

	/**
	 * Replay a user's entire ledger and verify both running balance and HMAC hash chain.
	 *
	 * @return array{ok:bool,expected_balance:int,stored_balance:int,broken_tx_id:int}
	 */
	public static function verify_user( int $user_id ): array {
		global $wpdb;
		$wallet  = self::wallet( $user_id );
		$secret  = self::secret();
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, direction, amount, balance_after, idem_key, created_at, hash FROM {$wpdb->prefix}jaam_wallet_tx WHERE user_id = %d ORDER BY id ASC",
				$user_id
			),
			ARRAY_A
		);
		$running = 0;
		$prev    = '';
		$broken  = 0;
		$ok      = true;
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$dir   = (string) $row['direction'];
				$amt   = (int) $row['amount'];
				$after = (int) $row['balance_after'];
				$exp   = 'credit' === $dir ? $running + $amt : $running - $amt;
				$hash  = self::compute_hash( $prev, (int) $row['user_id'], $dir, $amt, $after, (string) $row['idem_key'], (int) $row['created_at'], $secret );
				if ( $exp !== $after || ! hash_equals( $hash, (string) $row['hash'] ) ) {
					$ok     = false;
					$broken = (int) $row['id'];
					break;
				}
				$running = $after;
				$prev    = $hash;
			}
		}
		if ( $ok && ( $running !== $wallet['balance'] || ! hash_equals( $prev, $wallet['last_hash'] ) ) ) {
			$ok = false;
		}
		return array(
			'ok'               => $ok,
			'expected_balance' => $running,
			'stored_balance'   => $wallet['balance'],
			'broken_tx_id'     => $broken,
		);
	}

	/**
	 * Reconcile all wallets, auto-freezing and alerting on any balance or HMAC mismatch.
	 *
	 * @return array{checked:int,anomalies:list<int>}
	 */
	public static function reconcile_all(): array {
		global $wpdb;
		$user_ids  = $wpdb->get_col( "SELECT user_id FROM {$wpdb->prefix}jaam_wallets ORDER BY user_id ASC" );
		$checked   = 0;
		$anomalies = array();
		$alerts    = array();
		if ( is_array( $user_ids ) ) {
			foreach ( $user_ids as $raw_id ) {
				$uid = (int) $raw_id;
				if ( $uid <= 0 ) {
					continue;
				}
				++$checked;
				$check = self::verify_user( $uid );
				if ( ! $check['ok'] ) {
					$anomalies[]    = $uid;
					$alerts[ $uid ] = array(
						'user_id'          => $uid,
						'expected_balance' => $check['expected_balance'],
						'stored_balance'   => $check['stored_balance'],
						'broken_tx_id'     => $check['broken_tx_id'],
						'detected_at'      => time(),
					);
					self::freeze( $uid, true, 'مغایرت خودکار در تطبیق شبانه دفتر کل' );
					if ( class_exists( Bale::class ) ) {
						Bale::queue( 'wallet:anomaly:' . $uid );
					}
				}
			}
		}
		update_option( Schema::ALERTS_OPTION, $alerts, false );
		return array(
			'checked'   => $checked,
			'anomalies' => $anomalies,
		);
	}

	/**
	 * Cast a database row into typed transaction fields.
	 *
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function cast_tx( array $row ): array {
		return array(
			'id'            => (int) ( $row['id'] ?? 0 ),
			'user_id'       => (int) ( $row['user_id'] ?? 0 ),
			'direction'     => (string) ( $row['direction'] ?? '' ),
			'amount'        => (int) ( $row['amount'] ?? 0 ),
			'balance_after' => (int) ( $row['balance_after'] ?? 0 ),
			'kind'          => (string) ( $row['kind'] ?? '' ),
			'ref_type'      => (string) ( $row['ref_type'] ?? '' ),
			'ref_id'        => (int) ( $row['ref_id'] ?? 0 ),
			'idem_key'      => (string) ( $row['idem_key'] ?? '' ),
			'note'          => (string) ( $row['note'] ?? '' ),
			'actor_id'      => (int) ( $row['actor_id'] ?? 0 ),
			'ip'            => (string) ( $row['ip'] ?? '' ),
			'created_at'    => (int) ( $row['created_at'] ?? 0 ),
			'hash'          => (string) ( $row['hash'] ?? '' ),
		);
	}
}
