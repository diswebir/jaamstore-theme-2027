<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

use JaamStore\Catalog\Normalizer;
use JaamStore\Commerce\PersianDate;
use JaamStore\Staff\Audit;
use JaamStore\Staff\Bale;

/** Manage card-to-card transfer requests with DB-enforced single-pending lock per user. */
final class Transfers {

	/** Register any transfer lifecycle hooks (reserved for future extensions). */
	public static function register(): void {
		// Transfer routes are exposed through Rest and Admin\Menu.
	}

	/** Return Persian status label for a transfer status. */
	public static function status_label( string $status ): string {
		return match ( $status ) {
			'pending'   => __( 'در حال بررسی', 'jaamstore' ),
			'approved'  => __( 'تأییدشده', 'jaamstore' ),
			'rejected'  => __( 'ردشده', 'jaamstore' ),
			'cancelled' => __( 'لغوشده', 'jaamstore' ),
			default     => __( 'نامشخص', 'jaamstore' ),
		};
	}

	/** Count transfers currently awaiting admin review. */
	public static function pending_count(): int {
		global $wpdb;
		if ( get_option( Schema::SCHEMA_OPTION ) !== Schema::SCHEMA_VERSION ) {
			return 0;
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallet_transfers WHERE status = 'pending'" );
	}

	/**
	 * Find a transfer row by ID.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}jaam_wallet_transfers WHERE id = %d LIMIT 1",
				$id
			),
			ARRAY_A
		);
		return is_array( $row ) ? self::cast_row( $row ) : null;
	}

	/**
	 * Return a user's active pending transfer, or null if none exists.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function pending_for_user( int $user_id ): ?array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return null;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}jaam_wallet_transfers WHERE pending_lock = %d LIMIT 1",
				$user_id
			),
			ARRAY_A
		);
		return is_array( $row ) ? self::cast_row( $row ) : null;
	}

	/**
	 * Check whether another transfer shares the same bank reference number or receipt SHA-256.
	 *
	 * @return array{ref_dup:bool,receipt_dup:bool}
	 */
	public static function duplicate_flags( int $transfer_id, string $reference_no, string $receipt_sha256 ): array {
		global $wpdb;
		$ref_dup     = '' !== $reference_no && (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallet_transfers WHERE id <> %d AND reference_no = %s AND status <> 'cancelled'",
				$transfer_id,
				$reference_no
			)
		) > 0;
		$receipt_dup = '' !== $receipt_sha256 && (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallet_transfers WHERE id <> %d AND receipt_sha256 = %s AND status <> 'cancelled'",
				$transfer_id,
				$receipt_sha256
			)
		) > 0;
		return array(
			'ref_dup'     => $ref_dup,
			'receipt_dup' => $receipt_dup,
		);
	}

	/**
	 * Parse a Jalali date/time string or Unix timestamp into a validated transfer paid_at timestamp.
	 */
	private static function parse_paid_at( mixed $raw ): int {
		if ( is_int( $raw ) ) {
			return $raw > 0 ? $raw : 0;
		}
		if ( ! is_string( $raw ) ) {
			return 0;
		}
		$text = trim( Normalizer::latin( $raw ) );
		if ( '' === $text ) {
			return 0;
		}
		// Match "1405/10/09 — 18:30", "1405/10/09 18:30", or "1405-10-09" (reject raw digit strings & trailing :seconds).
		if ( 1 === preg_match( '/^(1[34][0-9]{2})[\/\-]([0-9]{1,2})[\/\-]([0-9]{1,2})(?:\s*(?:—|-|,)?\s*([0-9]{1,2})\s*:\s*([0-9]{2}))?$/uD', $text, $dm ) ) {
			$hour = 12;
			$min  = 0;
			if ( isset( $dm[4] ) && '' !== $dm[4] ) {
				$parsed_h = (int) $dm[4];
				$parsed_m = (int) $dm[5];
				if ( $parsed_h < 0 || $parsed_h > 23 || $parsed_m < 0 || $parsed_m > 59 ) {
					return 0;
				}
				$hour = $parsed_h;
				$min  = $parsed_m;
			}
			$greg = PersianDate::parse_jalali_to_gregorian( $dm[1] . '/' . $dm[2] . '/' . $dm[3] );
			if ( '' !== $greg ) {
				$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', sprintf( '%s %02d:%02d', $greg, $hour, $min ), wp_timezone() );
				if ( $dt instanceof \DateTimeImmutable ) {
					return $dt->getTimestamp();
				}
			}
		}
		return 0;
	}

	/**
	 * Submit a new card-to-card transfer request protected by the UNIQUE pending_lock index.
	 *
	 * @param array<string,mixed> $payload      Request fields.
	 * @param array<string,mixed> $receipt_file Uploaded file entry from $_FILES.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create( int $user_id, array $payload, array $receipt_file, bool $allow_local_file = false ): array|\WP_Error {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return new \WP_Error( 'jaam_wallet_auth', __( 'ابتدا وارد حساب کاربری شوید.', 'jaamstore' ), array( 'status' => 401 ) );
		}
		if ( ! Wallet::transfer_enabled() ) {
			return new \WP_Error( 'jaam_wallet_transfer_disabled', __( 'شارژ با حواله کارت‌به‌کارت در حال حاضر غیرفعال است.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		$wallet = Ledger::wallet( $user_id );
		if ( 'frozen' === $wallet['status'] ) {
			return new \WP_Error( 'jaam_wallet_frozen', __( 'کیف پول شما مسدود است و امکان ثبت حواله وجود ندارد.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		if ( null !== self::pending_for_user( $user_id ) ) {
			return new \WP_Error(
				'jaam_wallet_pending_exists',
				__( 'شما یک درخواست حواله در حال بررسی دارید. تا پایان بررسی امکان ثبت حواله جدید وجود ندارد.', 'jaamstore' ),
				array( 'status' => 409 )
			);
		}
		$toman = Ledger::parse_amount( $payload['amount'] ?? '' );
		$min   = Wallet::min_topup();
		$max   = Wallet::max_topup();
		if ( $toman < $min || $toman > $max ) {
			return new \WP_Error(
				'jaam_wallet_amount_range',
				/* translators: 1: min amount, 2: max amount */
				sprintf( __( 'مبلغ حواله باید بین %1$s و %2$s باشد.', 'jaamstore' ), Wallet::format_toman( $min ), Wallet::format_toman( $max ) ),
				array( 'status' => 400 )
			);
		}
		$daily = Wallet::daily_limit();
		if ( $daily > 0 && ( Ledger::daily_topup_total( $user_id ) + $toman ) > $daily ) {
			return new \WP_Error(
				'jaam_wallet_daily_limit',
				/* translators: %s: daily limit */
				sprintf( __( 'این مبلغ از سقف شارژ روزانه (%s) بیشتر است.', 'jaamstore' ), Wallet::format_toman( $daily ) ),
				array( 'status' => 400 )
			);
		}
		$cards    = Wallet::destination_cards( true );
		$raw_dest = $payload['dest_index'] ?? null;
		if ( is_int( $raw_dest ) ) {
			$dest_index = $raw_dest >= 0 ? $raw_dest : -1;
		} elseif ( is_string( $raw_dest ) && 1 === preg_match( '/^[0-9]+$/D', trim( $raw_dest ) ) ) {
			$dest_index = (int) trim( $raw_dest );
		} else {
			$dest_index = -1;
		}
		$dest_card = null;
		foreach ( $cards as $card ) {
			if ( $card['index'] === $dest_index ) {
				$dest_card = $card;
				break;
			}
		}
		if ( null === $dest_card ) {
			return new \WP_Error( 'jaam_wallet_dest_card', __( 'لطفاً یک کارت مقصد معتبر انتخاب کنید.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$ref_raw = is_scalar( $payload['reference_no'] ?? null ) ? (string) $payload['reference_no'] : '';
		$ref_no  = strtoupper( (string) preg_replace( '/[^A-Za-z0-9\-]/', '', Normalizer::latin( trim( $ref_raw ) ) ) );
		if ( strlen( $ref_no ) < 4 || strlen( $ref_no ) > 40 ) {
			return new \WP_Error( 'jaam_wallet_ref_no', __( 'شماره پیگیری بانکی معتبر (حداقل ۴ کاراکتر) وارد کنید.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$last4_raw = is_scalar( $payload['sender_card_last4'] ?? null ) ? (string) $payload['sender_card_last4'] : '';
		$last4     = (string) preg_replace( '/[^0-9]/', '', Normalizer::latin( trim( $last4_raw ) ) );
		if ( '' !== $last4 && 4 !== strlen( $last4 ) ) {
			return new \WP_Error( 'jaam_wallet_last4', __( '۴ رقم آخر کارت مبدأ باید دقیقاً ۴ رقم باشد.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$paid_at = self::parse_paid_at( $payload['paid_at'] ?? '' );
		$now     = time();
		if ( $paid_at <= 0 || $paid_at < ( $now - 31 * DAY_IN_SECONDS ) || $paid_at > ( $now + DAY_IN_SECONDS ) ) {
			return new \WP_Error( 'jaam_wallet_paid_at', __( 'تاریخ و ساعت واریز معتبر نیست (حداکثر مربوط به ۳۰ روز گذشته).', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$stored = Receipts::store( $receipt_file, $allow_local_file );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$snapshot = (string) wp_json_encode(
			array(
				'bank'   => $dest_card['bank'],
				'holder' => $dest_card['holder'],
				'last4'  => substr( $dest_card['card'], -4 ),
			),
			JSON_UNESCAPED_UNICODE
		);
		$prev_sup = $wpdb->suppress_errors( true );
		$inserted = $wpdb->insert(
			$wpdb->prefix . 'jaam_wallet_transfers',
			array(
				'user_id'           => $user_id,
				'amount'            => $toman,
				'approved_amount'   => 0,
				'dest_snapshot'     => substr( $snapshot, 0, 490 ),
				'sender_card_last4' => $last4,
				'reference_no'      => $ref_no,
				'paid_at'           => $paid_at,
				'receipt_file'      => $stored['file'],
				'receipt_sha256'    => $stored['sha256'],
				'status'            => 'pending',
				'pending_lock'      => $user_id,
				'created_at'        => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d' )
		);
		$wpdb->suppress_errors( $prev_sup );
		if ( false === $inserted ) {
			Receipts::delete( $stored['file'] );
			return new \WP_Error(
				'jaam_wallet_pending_exists',
				__( 'شما یک درخواست حواله در حال بررسی دارید. تا پایان بررسی امکان ثبت حواله جدید وجود ندارد.', 'jaamstore' ),
				array( 'status' => 409 )
			);
		}
		$transfer_id = (int) $wpdb->insert_id;
		$transfer    = self::find( $transfer_id );
		if ( class_exists( Bale::class ) && ! empty( Wallet::settings()['bale_notify'] ) ) {
			Bale::queue( 'wallet:transfer:' . $transfer_id );
		}
		do_action( 'jaam_wallet_notify', 'transfer_submitted', $transfer ?? array( 'id' => $transfer_id ) );
		return $transfer ?? array( 'id' => $transfer_id );
	}

	/**
	 * Cancel a user's own pending transfer and release the DB pending_lock.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function cancel( int $transfer_id, int $user_id ): array|\WP_Error {
		global $wpdb;
		if ( $transfer_id <= 0 || $user_id <= 0 ) {
			return new \WP_Error( 'jaam_wallet_invalid', __( 'درخواست حواله نامعتبر است.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}jaam_wallet_transfers SET status = 'cancelled', pending_lock = NULL, reviewed_at = %d WHERE id = %d AND user_id = %d AND status = 'pending'",
				time(),
				$transfer_id,
				$user_id
			)
		);
		if ( 1 !== $updated ) {
			return new \WP_Error( 'jaam_wallet_cancel_failed', __( 'این حواله قابل لغو نیست یا قبلاً بررسی شده است.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		$transfer = self::find( $transfer_id );
		do_action( 'jaam_wallet_notify', 'transfer_cancelled', $transfer ?? array( 'id' => $transfer_id ) );
		return $transfer ?? array( 'id' => $transfer_id );
	}

	/**
	 * Approve a pending transfer and credit the user's wallet inside one atomic DB transaction.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function approve( int $transfer_id, int $reviewer_id, ?int $approved_toman = null, string $note = '' ): array|\WP_Error {
		global $wpdb;
		if ( ! user_can( $reviewer_id, Schema::CAP_REVIEW ) ) {
			return new \WP_Error( 'jaam_wallet_forbidden', __( 'اجازه تأیید حواله ندارید.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new \WP_Error( 'jaam_wallet_db_error', __( 'خطا در شروع تراکنش دیتابیس.', 'jaamstore' ), array( 'status' => 500 ) );
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}jaam_wallet_transfers WHERE id = %d FOR UPDATE",
				$transfer_id
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) || 'pending' !== (string) ( $row['status'] ?? '' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'jaam_wallet_already_reviewed', __( 'این حواله قبلاً بررسی شده یا یافت نشد.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		if ( ! ( get_userdata( (int) $row['user_id'] ) instanceof \WP_User ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'jaam_wallet_no_user', __( 'حساب کاربری مالک این حواله یافت نشد.', 'jaamstore' ), array( 'status' => 404 ) );
		}
		$credit_amount = null !== $approved_toman ? $approved_toman : (int) $row['amount'];
		$max           = max( Wallet::max_topup(), (int) $row['amount'] );
		if ( $credit_amount <= 0 || $credit_amount > $max ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'jaam_wallet_amount_range', __( 'مبلغ تأییدشده معتبر نیست.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		if ( $credit_amount > (int) $row['amount'] && \JaamStore\Staff\Approval::owner() > 0 && ! \JaamStore\Staff\Approval::allowed() ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'jaam_wallet_owner_approval', __( 'افزایش مبلغ تأییدشده بیشتر از مبلغ اعلام‌شده مشتری فقط توسط مالک سایت مجاز است.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		$note   = wp_html_excerpt( sanitize_textarea_field( $note ), 490, '' );
		$now    = time();
		$table  = $wpdb->prefix . 'jaam_wallet_transfers';
		$tx_msg = '' !== $note
			/* translators: 1: transfer ID, 2: ref number, 3: reviewer note */
			? sprintf( __( 'شارژ حواله کارت‌به‌کارت #%1$d (پیگیری %2$s) — %3$s', 'jaamstore' ), $transfer_id, (string) $row['reference_no'], $note )
			/* translators: 1: transfer ID, 2: ref number */
			: sprintf( __( 'شارژ حواله کارت‌به‌کارت #%1$d (پیگیری %2$s)', 'jaamstore' ), $transfer_id, (string) $row['reference_no'] );

		$locked = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}jaam_wallet_transfers SET status = 'approved', pending_lock = NULL, approved_amount = %d, reviewer_id = %d, review_note = %s, reviewed_at = %d WHERE id = %d AND status = 'pending'",
				$credit_amount,
				$reviewer_id,
				$note,
				$now,
				$transfer_id
			)
		);
		if ( 1 !== $locked ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'jaam_wallet_already_reviewed', __( 'این حواله هم‌زمان توسط مدیر دیگری بررسی شده است.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		$tx = Ledger::post(
			(int) $row['user_id'],
			'credit',
			$credit_amount,
			'topup_transfer',
			'transfer',
			$transfer_id,
			'transfer:' . $transfer_id,
			$tx_msg,
			$reviewer_id,
			true,
			true
		);
		if ( is_wp_error( $tx ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $tx;
		}
		if ( ! empty( $tx['duplicate'] ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'jaam_wallet_already_reviewed', __( 'تراکنش مالی این حواله قبلاً ثبت شده است.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		$tx_update = $wpdb->update(
			$table,
			array( 'tx_id' => (int) $tx['id'] ),
			array( 'id' => $transfer_id ),
			array( '%d' ),
			array( '%d' )
		);
		if ( false === $tx_update ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'jaam_wallet_db_error', __( 'خطا در ثبت شناسه تراکنش روی حواله.', 'jaamstore' ), array( 'status' => 500 ) );
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'jaam_wallet_db_error', __( 'خطا در نهایی‌سازی تراکنش دیتابیس.', 'jaamstore' ), array( 'status' => 500 ) );
		}

		$updated  = self::find( $transfer_id ) ?? $row;
		$reviewer = get_userdata( $reviewer_id );
		Audit::log(
			'تأیید حواله کیف پول',
			'wallet',
			$transfer_id,
			'کاربر #' . (int) $row['user_id'] . ' | ' . $credit_amount . ' تومان | پیگیری: ' . (string) $row['reference_no'],
			$reviewer instanceof \WP_User ? $reviewer : null
		);
		Notifications::transfer_approved( $updated, (int) $tx['balance_after'] );
		return $updated;
	}

	/**
	 * Reject a pending transfer with a mandatory reason and release pending_lock.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function reject( int $transfer_id, int $reviewer_id, string $reason ): array|\WP_Error {
		global $wpdb;
		if ( ! user_can( $reviewer_id, Schema::CAP_REVIEW ) ) {
			return new \WP_Error( 'jaam_wallet_forbidden', __( 'اجازه رد حواله ندارید.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		$reason = wp_html_excerpt( trim( sanitize_textarea_field( $reason ) ), 490, '' );
		if ( '' === $reason ) {
			return new \WP_Error( 'jaam_wallet_reason_required', __( 'ثبت دلیل رد حواله الزامی است.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}jaam_wallet_transfers SET status = 'rejected', pending_lock = NULL, reviewer_id = %d, review_note = %s, reviewed_at = %d WHERE id = %d AND status = 'pending'",
				$reviewer_id,
				$reason,
				time(),
				$transfer_id
			)
		);
		if ( 1 !== $updated ) {
			return new \WP_Error( 'jaam_wallet_already_reviewed', __( 'این حواله قبلاً بررسی شده یا یافت نشد.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		$transfer = self::find( $transfer_id );
		if ( null !== $transfer ) {
			$reviewer = get_userdata( $reviewer_id );
			Audit::log(
				'رد حواله کیف پول',
				'wallet',
				$transfer_id,
				'کاربر #' . (int) $transfer['user_id'] . ' | دلیل: ' . $reason,
				$reviewer instanceof \WP_User ? $reviewer : null
			);
			Notifications::transfer_rejected( $transfer );
		}
		return $transfer ?? array( 'id' => $transfer_id );
	}

	/**
	 * Build a safe front-end payload describing a transfer (including authenticated receipt URL).
	 *
	 * @param array<string,mixed> $transfer
	 * @return array<string,mixed>
	 */
	public static function present( array $transfer ): array {
		$dest = json_decode( (string) ( $transfer['dest_snapshot'] ?? '{}' ), true );
		if ( ! is_array( $dest ) ) {
			$dest = array();
		}
		$bank_label = trim( (string) ( $dest['bank'] ?? '' ) );
		$last4      = (string) ( $dest['last4'] ?? '' );
		$dest_label = $bank_label . ( '' !== $last4 ? ' (••••' . Normalizer::fa( $last4 ) . ')' : '' );
		$id         = (int) ( $transfer['id'] ?? 0 );
		return array(
			'id'                => $id,
			'code'              => 'TRF-' . $id,
			'amount'            => (int) ( $transfer['amount'] ?? 0 ),
			'amount_formatted'  => Wallet::format_toman( (int) ( $transfer['amount'] ?? 0 ) ),
			'approved_amount'   => (int) ( $transfer['approved_amount'] ?? 0 ),
			'dest_label'        => $dest_label,
			'reference_no'      => (string) ( $transfer['reference_no'] ?? '' ),
			'sender_card_last4' => (string) ( $transfer['sender_card_last4'] ?? '' ),
			'paid_at'           => (int) ( $transfer['paid_at'] ?? 0 ),
			'paid_at_jalali'    => PersianDate::format_timestamp( 'Y/m/d — H:i', (int) ( $transfer['paid_at'] ?? 0 ) ),
			'created_at_jalali' => PersianDate::format_timestamp( 'Y/m/d — H:i', (int) ( $transfer['created_at'] ?? 0 ) ),
			'status'            => (string) ( $transfer['status'] ?? '' ),
			'status_label'      => self::status_label( (string) ( $transfer['status'] ?? '' ) ),
			'review_note'       => (string) ( $transfer['review_note'] ?? '' ),
			'receipt_url'       => $id > 0 ? Receipts::url( $id ) : '',
		);
	}

	/**
	 * Cast raw database row into typed fields.
	 *
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function cast_row( array $row ): array {
		return array(
			'id'                => (int) ( $row['id'] ?? 0 ),
			'user_id'           => (int) ( $row['user_id'] ?? 0 ),
			'amount'            => (int) ( $row['amount'] ?? 0 ),
			'approved_amount'   => (int) ( $row['approved_amount'] ?? 0 ),
			'dest_snapshot'     => (string) ( $row['dest_snapshot'] ?? '{}' ),
			'sender_card_last4' => (string) ( $row['sender_card_last4'] ?? '' ),
			'reference_no'      => (string) ( $row['reference_no'] ?? '' ),
			'paid_at'           => (int) ( $row['paid_at'] ?? 0 ),
			'receipt_file'      => (string) ( $row['receipt_file'] ?? '' ),
			'receipt_sha256'    => (string) ( $row['receipt_sha256'] ?? '' ),
			'status'            => (string) ( $row['status'] ?? '' ),
			'pending_lock'      => null === ( $row['pending_lock'] ?? null ) ? null : (int) $row['pending_lock'],
			'reviewer_id'       => (int) ( $row['reviewer_id'] ?? 0 ),
			'review_note'       => (string) ( $row['review_note'] ?? '' ),
			'reviewed_at'       => (int) ( $row['reviewed_at'] ?? 0 ),
			'tx_id'             => (int) ( $row['tx_id'] ?? 0 ),
			'created_at'        => (int) ( $row['created_at'] ?? 0 ),
		);
	}
}
