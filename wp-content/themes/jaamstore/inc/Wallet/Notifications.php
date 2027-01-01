<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

use JaamStore\Commerce\PersianDate;

/** Wallet customer emails, Bale alert messages, action hooks, and WP privacy exporter. */
final class Notifications {

	/** Register WordPress privacy exporter for wallet records. */
	public static function register(): void {
		add_filter(
			'wp_privacy_personal_data_exporters',
			static function ( mixed $exporters ): array {
				$list                     = is_array( $exporters ) ? $exporters : array();
				$list['jaamstore-wallet'] = array(
					'exporter_friendly_name' => __( 'کیف پول جم استور', 'jaamstore' ),
					'callback'               => array( self::class, 'export_personal_data' ),
				);
				return $list;
			}
		);
	}

	/** Send an RTL HTML notification email when wallet email notifications are enabled. */
	private static function send_email( int $user_id, string $subject, string $heading, string $body_html ): void {
		if ( empty( Wallet::settings()['email_notify'] ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( ! ( $user instanceof \WP_User ) || '' === $user->user_email ) {
			return;
		}
		$wallet_url = Wallet::endpoint_url();
		$site       = get_bloginfo( 'name' );
		$html       = '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;background:#f5f6f8;padding:24px;color:#18191d">'
			. '<div style="max-width:540px;margin:0 auto;background:#ffffff;border:1px solid #e6e7eb;border-radius:16px;overflow:hidden">'
			. '<div style="background:#18191d;color:#ffffff;padding:18px 22px;font-weight:bold;font-size:15px">'
			. esc_html( $site ) . ' — ' . esc_html( $heading )
			. '</div>'
			. '<div style="padding:22px;line-height:1.9;font-size:14px;color:#303239">'
			. $body_html
			. '<p style="margin-top:20px"><a href="' . esc_url( $wallet_url ) . '" style="display:inline-block;background:#ffda20;color:#18191d;text-decoration:none;font-weight:bold;padding:10px 18px;border-radius:10px">'
			. esc_html__( 'مشاهده کیف پول', 'jaamstore' )
			. '</a></p></div></div></div>';
		wp_mail(
			$user->user_email,
			$site . ' | ' . $subject,
			$html,
			array( 'Content-Type: text/html; charset=UTF-8' )
		);
	}

	/** Notify customer that an online top-up payment was received and awaits admin approval. */
	public static function topup_pending( int $user_id, int $amount, int $order_id ): void {
		$ctx = array(
			'user_id'  => $user_id,
			'amount'   => $amount,
			'order_id' => $order_id,
		);
		do_action( 'jaam_wallet_notify', 'topup_pending', $ctx );
		self::send_email(
			$user_id,
			__( 'دریافت پرداخت شارژ کیف پول (در انتظار تأیید)', 'jaamstore' ),
			__( 'شارژ آنلاین در انتظار تأیید مدیر', 'jaamstore' ),
			'<p>' . sprintf(
				/* translators: 1: amount, 2: order ID */
				esc_html__( 'پرداخت آنلاین شارژ کیف پول به مبلغ %1$s (سفارش #%2$d) دریافت شد و در انتظار تأیید مدیر است.', 'jaamstore' ),
				'<strong>' . esc_html( Wallet::format_toman( $amount ) ) . '</strong>',
				$order_id
			) . '</p><p>' . esc_html__( 'پس از تأیید مدیر، مبلغ به‌صورت خودکار به موجودی کیف پول شما افزوده خواهد شد.', 'jaamstore' ) . '</p>'
		);
	}

	/** Notify customer after an online top-up request is rejected by an admin. */
	public static function topup_rejected( int $user_id, int $amount, string $reason, int $order_id ): void {
		$ctx = array(
			'user_id'  => $user_id,
			'amount'   => $amount,
			'reason'   => $reason,
			'order_id' => $order_id,
		);
		do_action( 'jaam_wallet_notify', 'topup_rejected', $ctx );
		self::send_email(
			$user_id,
			__( 'رد درخواست شارژ آنلاین کیف پول', 'jaamstore' ),
			__( 'شارژ آنلاین تأیید نشد', 'jaamstore' ),
			'<p>' . sprintf(
				/* translators: 1: amount, 2: order ID */
				esc_html__( 'متأسفانه درخواست شارژ آنلاین کیف پول به مبلغ %1$s (سفارش #%2$d) توسط مدیر تأیید نشد و مبلغی به موجودی افزوده نگردید.', 'jaamstore' ),
				'<strong>' . esc_html( Wallet::format_toman( $amount ) ) . '</strong>',
				$order_id
			) . '</p>' . ( '' !== $reason ? '<p><strong>' . esc_html__( 'دلیل:', 'jaamstore' ) . '</strong> ' . esc_html( $reason ) . '</p>' : '' )
			. '<p>' . esc_html__( 'در صورت کسر وجه از حساب بانکی، لطفاً با پشتیبانی فروشگاه تماس بگیرید.', 'jaamstore' ) . '</p>'
		);
	}

	/** Notify customer after successful online top-up. */
	public static function topup_completed( int $user_id, int $amount, int $balance_after, int $order_id ): void {
		$ctx = array(
			'user_id'       => $user_id,
			'amount'        => $amount,
			'balance_after' => $balance_after,
			'order_id'      => $order_id,
		);
		do_action( 'jaam_wallet_notify', 'topup_completed', $ctx );
		self::send_email(
			$user_id,
			__( 'شارژ موفق کیف پول', 'jaamstore' ),
			__( 'کیف پول شما شارژ شد', 'jaamstore' ),
			'<p>' . sprintf(
				/* translators: 1: amount, 2: order ID */
				esc_html__( 'شارژ آنلاین کیف پول به مبلغ %1$s (سفارش #%2$d) با موفقیت انجام شد.', 'jaamstore' ),
				'<strong>' . esc_html( Wallet::format_toman( $amount ) ) . '</strong>',
				$order_id
			) . '</p><p>' . sprintf(
				/* translators: %s: new balance */
				esc_html__( 'موجودی فعلی کیف پول: %s', 'jaamstore' ),
				'<strong>' . esc_html( Wallet::format_toman( $balance_after ) ) . '</strong>'
			) . '</p>'
		);
	}

	/**
	 * Notify customer after a card-to-card transfer is approved.
	 *
	 * @param array<string,mixed> $transfer
	 */
	public static function transfer_approved( array $transfer, int $balance_after ): void {
		$user_id  = (int) ( $transfer['user_id'] ?? 0 );
		$approved = (int) ( $transfer['approved_amount'] ?? 0 );
		$amount   = $approved > 0 ? $approved : (int) ( $transfer['amount'] ?? 0 );
		do_action(
			'jaam_wallet_notify',
			'transfer_approved',
			array(
				'transfer'      => $transfer,
				'balance_after' => $balance_after,
			)
		);
		self::send_email(
			$user_id,
			__( 'تأیید حواله کیف پول', 'jaamstore' ),
			__( 'حواله شما تأیید شد', 'jaamstore' ),
			'<p>' . sprintf(
				/* translators: 1: transfer ID, 2: amount */
				esc_html__( 'درخواست حواله شماره #%1$d به مبلغ %2$s تأیید و به کیف پول شما واریز شد.', 'jaamstore' ),
				(int) ( $transfer['id'] ?? 0 ),
				'<strong>' . esc_html( Wallet::format_toman( $amount ) ) . '</strong>'
			) . '</p><p>' . sprintf(
				/* translators: %s: new balance */
				esc_html__( 'موجودی فعلی کیف پول: %s', 'jaamstore' ),
				'<strong>' . esc_html( Wallet::format_toman( $balance_after ) ) . '</strong>'
			) . '</p>'
		);
	}

	/**
	 * Notify customer after a card-to-card transfer is rejected.
	 *
	 * @param array<string,mixed> $transfer
	 */
	public static function transfer_rejected( array $transfer ): void {
		$user_id = (int) ( $transfer['user_id'] ?? 0 );
		$reason  = (string) ( $transfer['review_note'] ?? '' );
		do_action( 'jaam_wallet_notify', 'transfer_rejected', array( 'transfer' => $transfer ) );
		self::send_email(
			$user_id,
			__( 'رد درخواست حواله کیف پول', 'jaamstore' ),
			__( 'حواله شما تأیید نشد', 'jaamstore' ),
			'<p>' . sprintf(
				/* translators: %d: transfer ID */
				esc_html__( 'متأسفانه درخواست حواله شماره #%d توسط تیم مالی رد شد.', 'jaamstore' ),
				(int) ( $transfer['id'] ?? 0 )
			) . '</p>' . ( '' !== $reason ? '<p><strong>' . esc_html__( 'دلیل:', 'jaamstore' ) . '</strong> ' . esc_html( $reason ) . '</p>' : '' )
			. '<p>' . esc_html__( 'اکنون می‌توانید در صورت نیاز درخواست جدیدی ثبت کنید.', 'jaamstore' ) . '</p>'
		);
	}

	/** Notify customer when a refund is credited to their wallet. */
	public static function refund_credited( int $user_id, int $amount, int $balance_after, int $order_id ): void {
		do_action(
			'jaam_wallet_notify',
			'refund_credited',
			array(
				'user_id'       => $user_id,
				'amount'        => $amount,
				'balance_after' => $balance_after,
				'order_id'      => $order_id,
			)
		);
		self::send_email(
			$user_id,
			__( 'بازگشت وجه به کیف پول', 'jaamstore' ),
			__( 'مبلغی به کیف پول شما بازگردانده شد', 'jaamstore' ),
			'<p>' . sprintf(
				/* translators: 1: amount, 2: order ID */
				esc_html__( 'مبلغ %1$s بابت بازگشت وجه سفارش #%2$d به کیف پول شما واریز شد.', 'jaamstore' ),
				'<strong>' . esc_html( Wallet::format_toman( $amount ) ) . '</strong>',
				$order_id
			) . '</p><p>' . sprintf(
				/* translators: %s: new balance */
				esc_html__( 'موجودی فعلی کیف پول: %s', 'jaamstore' ),
				'<strong>' . esc_html( Wallet::format_toman( $balance_after ) ) . '</strong>'
			) . '</p>'
		);
	}

	/** Build Bale admin alert text for queued wallet:<subtype>:<id> references. */
	public static function bale_message( string $value ): string {
		$parts   = explode( ':', $value, 2 );
		$subtype = $parts[0];
		$id      = absint( $parts[1] ?? 0 );
		if ( 'topup' === $subtype && $id > 0 && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $id );
			if ( ! ( $order instanceof \WC_Order ) || ! TopUp::is_topup_order( $order ) || 'pending' !== (string) $order->get_meta( TopUp::META_APPROVAL ) ) {
				return '';
			}
			$user_id    = $order->get_customer_id();
			$user       = get_userdata( $user_id );
			$name       = $user instanceof \WP_User ? $user->display_name : '#' . $user_id;
			$wc_toman   = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
			$meta_toman = (int) $order->get_meta( TopUp::META_TOMAN );
			$toman      = $meta_toman > 0 ? min( $meta_toman, $wc_toman ) : $wc_toman;
			$paid_ts    = (int) $order->get_meta( TopUp::META_PAID_AT );
			if ( $paid_ts <= 0 ) {
				$dt      = $order->get_date_paid() ?? $order->get_date_created();
				$paid_ts = $dt instanceof \WC_DateTime ? $dt->getTimestamp() : time();
			}
			$tx_id = (string) $order->get_transaction_id();
			$gw    = (string) $order->get_payment_method_title();
			return 'درخواست شارژ آنلاین کیف پول #' . $id . "\n"
				. 'کاربر: ' . $name . "\n"
				. 'مبلغ: ' . Wallet::format_toman( $toman ) . "\n"
				. ( '' !== $gw ? 'درگاه: ' . $gw . "\n" : '' )
				. ( '' !== $tx_id ? 'کد تراکنش بانک: ' . $tx_id . "\n" : '' )
				. 'زمان پرداخت: ' . PersianDate::format_timestamp( 'Y/m/d H:i', $paid_ts ) . "\n"
				. 'بررسی در پیشخوان وردپرس ← کیف پول ← شارژهای آنلاین';
		}
		if ( 'transfer' === $subtype && $id > 0 ) {
			$trf = Transfers::find( $id );
			if ( null === $trf || 'pending' !== $trf['status'] ) {
				return '';
			}
			$user = get_userdata( (int) $trf['user_id'] );
			$name = $user instanceof \WP_User ? $user->display_name : '#' . (int) $trf['user_id'];
			return 'درخواست حواله جدید کیف پول #' . $id . "\n"
				. 'کاربر: ' . $name . "\n"
				. 'مبلغ: ' . Wallet::format_toman( (int) $trf['amount'] ) . "\n"
				. 'شماره پیگیری: ' . (string) $trf['reference_no'] . "\n"
				. 'زمان ثبت: ' . PersianDate::format_timestamp( 'Y/m/d H:i', (int) $trf['created_at'] ) . "\n"
				. 'بررسی در پیشخوان وردپرس ← کیف پول ← درخواست‌های حواله';
		}
		if ( 'anomaly' === $subtype && $id > 0 ) {
			return "هشدار امنیتی کیف پول\n"
				. 'مغایرت در تطبیق شبانه دفتر کل برای کاربر #' . $id . "\n"
				. 'کیف پول این کاربر به‌صورت خودکار مسدود شد. لطفاً در پیشخوان کیف پول بررسی کنید.';
		}
		return '';
	}

	/**
	 * WordPress personal data exporter (immutable financial ledger has no destructive eraser).
	 *
	 * @return array{data:list<array<string,mixed>>,done:bool}
	 */
	public static function export_personal_data( string $email, int $page = 1 ): array {
		global $wpdb;
		$user = get_user_by( 'email', $email );
		if ( ! ( $user instanceof \WP_User ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$page    = max( 1, $page );
		$wallet  = Ledger::wallet( $user->ID );
		$history = Ledger::history( $user->ID, 'all', $page, 100 );
		$items   = array();
		if ( 1 === $page ) {
			$items[]   = array(
				'group_id'    => 'jaamstore-wallet',
				'group_label' => __( 'کیف پول جم استور', 'jaamstore' ),
				'item_id'     => 'wallet-' . $user->ID,
				'data'        => array(
					array(
						'name'  => __( 'موجودی (تومان)', 'jaamstore' ),
						'value' => (string) $wallet['balance'],
					),
					array(
						'name'  => __( 'وضعیت', 'jaamstore' ),
						'value' => $wallet['status'],
					),
				),
			);
			$transfers = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, amount, approved_amount, reference_no, status, review_note, paid_at, created_at FROM {$wpdb->prefix}jaam_wallet_transfers WHERE user_id = %d ORDER BY id DESC LIMIT 200",
					$user->ID
				),
				ARRAY_A
			);
			if ( is_array( $transfers ) ) {
				foreach ( $transfers as $trf ) {
					$items[] = array(
						'group_id'    => 'jaamstore-wallet-transfers',
						'group_label' => __( 'حواله‌های کیف پول', 'jaamstore' ),
						'item_id'     => 'wallet-transfer-' . (int) $trf['id'],
						'data'        => array(
							array(
								'name'  => __( 'شماره پیگیری', 'jaamstore' ),
								'value' => (string) $trf['reference_no'],
							),
							array(
								'name'  => __( 'مبلغ اعلام‌شده (تومان)', 'jaamstore' ),
								'value' => (string) (int) $trf['amount'],
							),
							array(
								'name'  => __( 'مبلغ تأییدشده (تومان)', 'jaamstore' ),
								'value' => (string) (int) $trf['approved_amount'],
							),
							array(
								'name'  => __( 'وضعیت', 'jaamstore' ),
								'value' => Transfers::status_label( (string) $trf['status'] ),
							),
							array(
								'name'  => __( 'تاریخ واریز (شمسی)', 'jaamstore' ),
								'value' => PersianDate::format_timestamp( 'Y/m/d H:i', (int) $trf['paid_at'] ),
							),
							array(
								'name'  => __( 'توضیح بررسی', 'jaamstore' ),
								'value' => (string) $trf['review_note'],
							),
						),
					);
				}
			}
		}
		foreach ( $history['items'] as $tx ) {
			$items[] = array(
				'group_id'    => 'jaamstore-wallet-tx',
				'group_label' => __( 'تراکنش‌های کیف پول', 'jaamstore' ),
				'item_id'     => 'wallet-tx-' . (int) $tx['id'],
				'data'        => array(
					array(
						'name'  => __( 'تاریخ', 'jaamstore' ),
						'value' => PersianDate::format_timestamp( 'Y/m/d H:i', (int) $tx['created_at'] ),
					),
					array(
						'name'  => __( 'نوع', 'jaamstore' ),
						'value' => Ledger::kind_label( (string) $tx['kind'] ),
					),
					array(
						'name'  => __( 'مبلغ (تومان)', 'jaamstore' ),
						'value' => ( 'credit' === $tx['direction'] ? '+' : '-' ) . (int) $tx['amount'],
					),
					array(
						'name'  => __( 'توضیح', 'jaamstore' ),
						'value' => (string) $tx['note'],
					),
				),
			);
		}
		return array(
			'data' => $items,
			'done' => $page >= $history['pages'],
		);
	}
}
