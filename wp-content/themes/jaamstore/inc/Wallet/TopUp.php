<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

/** Handle online wallet top-up via fee-only WooCommerce orders compatible with all bank gateways. */
final class TopUp {

	public const META_FLAG        = '_jaam_wallet_topup';
	public const META_TOMAN       = '_jaam_wallet_topup_toman';
	public const META_CREDITED    = '_jaam_wallet_topup_credited';
	public const META_TX_ID       = '_jaam_wallet_tx_id';
	public const META_APPROVAL    = '_jaam_wallet_topup_approval';
	public const META_REVIEWER    = '_jaam_wallet_topup_reviewer';
	public const META_REVIEW_NOTE = '_jaam_wallet_topup_review_note';
	public const META_REVIEWED_AT = '_jaam_wallet_topup_reviewed_at';
	public const META_PAID_AT     = '_jaam_wallet_topup_paid_at';

	/** @var list<string> */
	private const BLOCKED_GATEWAYS = array( 'jaam_wallet', 'cod', 'bacs', 'cheque' );

	/** Register WooCommerce hooks for top-up orders. */
	public static function register(): void {
		foreach ( array( 'woocommerce_payment_complete', 'woocommerce_order_status_processing', 'woocommerce_order_status_completed' ) as $hook ) {
			add_action( $hook, array( self::class, 'queue_for_approval' ), 15 );
		}
		add_filter( 'woocommerce_available_payment_gateways', array( self::class, 'filter_gateways' ), 20 );
		add_filter( 'woocommerce_my_account_my_orders_query', array( self::class, 'exclude_from_account_orders' ), 20 );
		foreach (
			array(
				'new_order',
				'cancelled_order',
				'failed_order',
				'customer_on_hold_order',
				'customer_processing_order',
				'customer_completed_order',
				'customer_refunded_order',
				'customer_note',
				'customer_invoice',
			) as $email_id
		) {
			add_filter( "woocommerce_email_enabled_{$email_id}", array( self::class, 'suppress_standard_emails' ), 20, 2 );
		}
		add_action( 'woocommerce_thankyou', array( self::class, 'render_topup_thankyou' ), 5 );
		add_action( 'woocommerce_create_refund', array( self::class, 'guard_topup_refund' ), 10, 2 );
		add_action( 'woocommerce_order_refunded', array( self::class, 'handle_topup_refund' ), 10, 2 );
	}

	/** Determine whether a WooCommerce order is a wallet top-up order. */
	public static function is_topup_order( mixed $order ): bool {
		return $order instanceof \WC_Order && '1' === (string) $order->get_meta( self::META_FLAG );
	}

	/**
	 * Exclude internal wallet top-up orders from the customer's My Account orders list.
	 *
	 * @param array<string,mixed>|mixed $args
	 * @return array<string,mixed>
	 */
	public static function exclude_from_account_orders( mixed $args ): array {
		$query               = is_array( $args ) ? $args : array();
		$meta_q              = isset( $query['meta_query'] ) && is_array( $query['meta_query'] ) ? $query['meta_query'] : array();
		$meta_q[]            = array(
			'key'     => self::META_FLAG,
			'compare' => 'NOT EXISTS',
		);
		$query['meta_query'] = $meta_q;
		return $query;
	}

	/**
	 * Return eligible online gateways for top-up (excluding wallet and offline methods).
	 * Inspects enabled gateways directly so REST requests with empty carts still discover them.
	 *
	 * @return array<string,\WC_Payment_Gateway>
	 */
	public static function eligible_gateways(): array {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		$out      = array();
		foreach ( $gateways as $id => $gateway ) {
			if ( ! ( $gateway instanceof \WC_Payment_Gateway ) ) {
				continue;
			}
			$gid = '' !== (string) $gateway->id ? (string) $gateway->id : (string) $id;
			if ( 'yes' === (string) $gateway->enabled && ! in_array( $gid, self::BLOCKED_GATEWAYS, true ) ) {
				$out[ $gid ] = $gateway;
			}
		}
		$filtered = apply_filters( 'jaam_wallet_eligible_topup_gateways', $out );
		return is_array( $filtered ) ? $filtered : $out;
	}

	/**
	 * Create or reuse the customer's open pending wallet top-up order.
	 *
	 * @return array{order_id:int,pay_url:string,amount:int}|\WP_Error
	 */
	public static function create_or_reuse( int $user_id, int $toman ): array|\WP_Error {
		if ( $user_id <= 0 ) {
			return new \WP_Error( 'jaam_wallet_auth', __( 'برای شارژ کیف پول ابتدا وارد حساب کاربری شوید.', 'jaamstore' ), array( 'status' => 401 ) );
		}
		if ( ! Wallet::online_topup_enabled() ) {
			return new \WP_Error( 'jaam_wallet_topup_disabled', __( 'شارژ آنلاین کیف پول در حال حاضر غیرفعال است.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		$wallet = Ledger::wallet( $user_id );
		if ( 'frozen' === $wallet['status'] ) {
			return new \WP_Error( 'jaam_wallet_frozen', __( 'کیف پول شما مسدود است و امکان شارژ وجود ندارد.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		$min = Wallet::min_topup();
		$max = Wallet::max_topup();
		if ( $toman < $min || $toman > $max ) {
			return new \WP_Error(
				'jaam_wallet_amount_range',
				/* translators: 1: min amount, 2: max amount */
				sprintf( __( 'مبلغ شارژ باید بین %1$s و %2$s باشد.', 'jaamstore' ), Wallet::format_toman( $min ), Wallet::format_toman( $max ) ),
				array( 'status' => 400 )
			);
		}
		if ( ! self::eligible_gateways() ) {
			return new \WP_Error( 'jaam_wallet_no_gateway', __( 'در حال حاضر هیچ درگاه پرداخت آنلاینی برای شارژ فعال نیست.', 'jaamstore' ), array( 'status' => 503 ) );
		}
		global $wpdb;
		$lock_name = 'jaam_topup_user_' . $user_id;
		$acquired  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) );
		if ( '1' !== (string) $acquired ) {
			return new \WP_Error( 'jaam_wallet_lock_busy', __( 'درخواست شارژ قبلی شما در حال ثبت است؛ لطفاً چند لحظه دیگر تلاش کنید.', 'jaamstore' ), array( 'status' => 429 ) );
		}
		try {
			$daily = Wallet::daily_limit();
			$open  = self::open_orders( $user_id );
			foreach ( $open as $existing ) {
				if (
					(int) $existing->get_meta( self::META_TOMAN ) === $toman &&
					Wallet::toman_from_wc( (float) $existing->get_total(), $existing->get_currency() ) === $toman &&
					'' === (string) $existing->get_payment_method() &&
					'' === (string) $existing->get_transaction_id() &&
					'' === (string) $existing->get_meta( self::META_APPROVAL )
				) {
					return array(
						'order_id' => $existing->get_id(),
						'pay_url'  => (string) $existing->get_checkout_payment_url(),
						'amount'   => $toman,
					);
				}
			}
			if ( $daily > 0 ) {
				$day_start  = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp();
				$open_today = 0;
				foreach ( $open as $existing ) {
					$created_dt = $existing->get_date_created();
					if ( $created_dt instanceof \WC_DateTime && $created_dt->getTimestamp() >= $day_start ) {
						$open_today += Wallet::toman_from_wc( (float) $existing->get_total(), $existing->get_currency() );
					}
				}
				$queued_today = self::pending_today_total( $user_id );
				if ( ( Ledger::daily_topup_total( $user_id ) + $open_today + $queued_today + $toman ) > $daily ) {
					return new \WP_Error(
						'jaam_wallet_daily_limit',
						/* translators: %s: daily limit */
						sprintf( __( 'این مبلغ از سقف شارژ روزانه (%s) بیشتر است.', 'jaamstore' ), Wallet::format_toman( $daily ) ),
						array( 'status' => 400 )
					);
				}
			}
			if ( count( $open ) >= 5 ) {
				return new \WP_Error(
					'jaam_wallet_too_many_pending',
					__( 'تعداد سفارش‌های شارژ در انتظار پرداخت شما به حد مجاز رسیده است. لطفاً یکی از آن‌ها را تکمیل کنید یا بعداً تلاش کنید.', 'jaamstore' ),
					array( 'status' => 429 )
				);
			}
			$created = wc_create_order(
				array(
					'customer_id' => $user_id,
					'created_via' => 'jaam_wallet',
					'status'      => 'pending',
				)
			);
			if ( ! ( $created instanceof \WC_Order ) ) {
				return new \WP_Error( 'jaam_wallet_order_failed', __( 'خطا در ایجاد سفارش شارژ کیف پول.', 'jaamstore' ), array( 'status' => 500 ) );
			}
			$order     = $created;
			$wc_amount = Wallet::wc_from_toman( $toman, $order->get_currency() );
			$fee       = new \WC_Order_Item_Fee();
			$fee->set_name( __( 'شارژ کیف پول جم استور', 'jaamstore' ) );
			$fee->set_tax_status( 'none' );
			$fee->set_amount( (string) $wc_amount );
			$fee->set_total( (string) $wc_amount );
			$order->add_item( $fee );
			$user = get_userdata( $user_id );
			if ( $user instanceof \WP_User ) {
				$order->set_billing_first_name( (string) get_user_meta( $user_id, 'first_name', true ) );
				$order->set_billing_last_name( (string) get_user_meta( $user_id, 'last_name', true ) );
				$order->set_billing_email( $user->user_email );
				$phone = (string) get_user_meta( $user_id, 'billing_phone', true );
				if ( '' !== $phone ) {
					$order->set_billing_phone( $phone );
				}
				$codemeli = (string) get_user_meta( $user_id, \JaamStore\Commerce\Orders::CODEMELI_USER_META, true );
				if ( '' !== $codemeli ) {
					$order->update_meta_data( \JaamStore\Commerce\Orders::CODEMELI_META, $codemeli );
				}
			}
			$order->update_meta_data( self::META_FLAG, '1' );
			$order->update_meta_data( self::META_TOMAN, (string) $toman );
			$order->set_payment_method( '' );
			$order->set_payment_method_title( '' );
			$order->calculate_totals( false );
			$order->save();
			return array(
				'order_id' => $order->get_id(),
				'pay_url'  => (string) $order->get_checkout_payment_url(),
				'amount'   => $toman,
			);
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	/**
	 * Find open unpaid pending top-up orders belonging to the user.
	 *
	 * @return list<\WC_Order>
	 */
	private static function open_orders( int $user_id ): array {
		$orders = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => array( 'pending' ),
				'created_via' => 'jaam_wallet',
				'limit'       => 10,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		$out    = array();
		if ( is_array( $orders ) ) {
			foreach ( $orders as $order ) {
				if ( self::is_topup_order( $order ) ) {
					$out[] = $order;
				}
			}
		}
		return $out;
	}

	/**
	 * Queue a paid online top-up order for mandatory admin approval without crediting the wallet.
	 */
	public static function queue_for_approval( mixed $order_id ): void {
		$oid   = absint( $order_id );
		$order = $oid > 0 ? wc_get_order( $oid ) : false;
		if ( ! ( $order instanceof \WC_Order ) || ! self::is_topup_order( $order ) ) {
			return;
		}
		if ( '1' === (string) $order->get_meta( self::META_CREDITED ) ) {
			return;
		}
		$approval = (string) $order->get_meta( self::META_APPROVAL );
		if ( in_array( $approval, array( 'pending', 'approved', 'rejected' ), true ) ) {
			return;
		}
		if ( ! $order->is_paid() && ! $order->has_status( array( 'processing', 'completed' ) ) ) {
			return;
		}
		$user_id = $order->get_customer_id();
		if ( $user_id <= 0 ) {
			return;
		}
		if ( ! ( get_userdata( $user_id ) instanceof \WP_User ) ) {
			\JaamStore\Staff\Audit::log(
				'خطای فوری: سفارش شارژ پرداخت‌شده برای کاربر حذف‌شده',
				'wallet',
				$oid,
				'user_id=' . $user_id
			);
			$order->add_order_note( __( 'خطای فوری: حساب کاربری مالک این سفارش شارژ یافت نشد. لطفاً مبلغ پرداختی را به‌صورت دستی بررسی یا استرداد کنید.', 'jaamstore' ) );
			return;
		}
		$wc_toman = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
		if ( $wc_toman <= 0 ) {
			return;
		}
		$meta_toman = (int) $order->get_meta( self::META_TOMAN );
		$toman      = $meta_toman > 0 ? min( $meta_toman, $wc_toman ) : $wc_toman;
		if ( $meta_toman > 0 && $meta_toman !== $wc_toman ) {
			\JaamStore\Staff\Audit::log(
				'مغایرت مبلغ سفارش شارژ کیف پول',
				'wallet',
				$oid,
				'meta=' . $meta_toman . ' | wc=' . $wc_toman
			);
			$order->add_order_note(
				/* translators: 1: meta amount, 2: order total */
				sprintf( __( 'هشدار امنیتی: مغایرت مبلغ متای شارژ (%1$s) با مبلغ واقعی سفارش (%2$s). کمترین مقدار برای بررسی مدیر ثبت شد.', 'jaamstore' ), Wallet::format_toman( $meta_toman ), Wallet::format_toman( $wc_toman ) )
			);
		}
		$order->update_meta_data( self::META_APPROVAL, 'pending' );
		$order->update_meta_data( self::META_PAID_AT, (string) time() );
		$order->save_meta_data();
		if ( ! $order->has_status( 'on-hold' ) ) {
			$order->update_status( 'on-hold', __( 'پرداخت آنلاین شارژ کیف پول دریافت شد و در انتظار تأیید مدیر است. موجودی کیف پول هنوز افزایش نیافته است.', 'jaamstore' ) );
		} else {
			$order->add_order_note( __( 'پرداخت آنلاین شارژ کیف پول دریافت شد و در انتظار تأیید مدیر است. موجودی کیف پول هنوز افزایش نیافته است.', 'jaamstore' ) );
		}
		if ( class_exists( \JaamStore\Staff\Bale::class ) && ! empty( Wallet::settings()['bale_notify'] ) ) {
			\JaamStore\Staff\Bale::queue( 'wallet:topup:' . $oid );
		}
		Notifications::topup_pending( $user_id, $toman, $oid );
	}

	/**
	 * Approve a paid pending online top-up order and credit the wallet once as a CAP_REVIEW actor.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function approve( int $order_id, int $reviewer_id, string $note = '' ): array|\WP_Error {
		if ( $reviewer_id <= 0 || ! user_can( $reviewer_id, Schema::CAP_REVIEW ) ) {
			return new \WP_Error( 'jaam_wallet_forbidden', __( 'اجازه تأیید شارژ آنلاین ندارید.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		if ( $order_id <= 0 ) {
			return new \WP_Error( 'jaam_wallet_not_found', __( 'سفارش شارژ آنلاین یافت نشد.', 'jaamstore' ), array( 'status' => 404 ) );
		}
		return Refunds::with_order_lock(
			$order_id,
			static function () use ( $order_id, $reviewer_id, $note ): array|\WP_Error {
				$order = wc_get_order( $order_id );
				if ( ! ( $order instanceof \WC_Order ) || ! self::is_topup_order( $order ) ) {
					return new \WP_Error( 'jaam_wallet_not_found', __( 'سفارش شارژ آنلاین یافت نشد.', 'jaamstore' ), array( 'status' => 404 ) );
				}
				if ( '1' === (string) $order->get_meta( self::META_CREDITED ) || 'pending' !== (string) $order->get_meta( self::META_APPROVAL ) ) {
					return new \WP_Error( 'jaam_wallet_already_reviewed', __( 'این سفارش شارژ در وضعیت انتظار تأیید نیست یا قبلاً بررسی شده است.', 'jaamstore' ), array( 'status' => 409 ) );
				}
				$has_payment = '' !== (string) $order->get_meta( self::META_PAID_AT ) || $order->get_date_paid() instanceof \WC_DateTime || $order->is_paid();
				if ( ! $has_payment ) {
					return new \WP_Error( 'jaam_wallet_unpaid', __( 'اطلاعات پرداخت بانکی این سفارش ثبت نشده است.', 'jaamstore' ), array( 'status' => 409 ) );
				}
				$user_id = $order->get_customer_id();
				if ( $user_id <= 0 || ! ( get_userdata( $user_id ) instanceof \WP_User ) ) {
					return new \WP_Error( 'jaam_wallet_no_user', __( 'حساب کاربری مالک این سفارش شارژ یافت نشد.', 'jaamstore' ), array( 'status' => 404 ) );
				}
				$wc_toman = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
				if ( $wc_toman <= 0 ) {
					return new \WP_Error( 'jaam_wallet_invalid_amount', __( 'مبلغ سفارش شارژ معتبر نیست.', 'jaamstore' ), array( 'status' => 400 ) );
				}
				$meta_toman = (int) $order->get_meta( self::META_TOMAN );
				$toman      = $meta_toman > 0 ? min( $meta_toman, $wc_toman ) : $wc_toman;
				$clean_note = wp_html_excerpt( sanitize_textarea_field( $note ), 490, '' );
				$tx_note    = '' !== $clean_note
					/* translators: 1: WooCommerce order ID, 2: reviewer note */
					? sprintf( __( 'شارژ آنلاین کیف پول (سفارش #%1$d) — %2$s', 'jaamstore' ), $order_id, $clean_note )
					/* translators: %d: WooCommerce order ID */
					: sprintf( __( 'شارژ آنلاین کیف پول (سفارش #%d)', 'jaamstore' ), $order_id );
				$tx = Ledger::post(
					$user_id,
					'credit',
					$toman,
					'topup_gateway',
					'order',
					$order_id,
					'topup:' . $order_id,
					$tx_note,
					$reviewer_id,
					true
				);
				if ( is_wp_error( $tx ) ) {
					return $tx;
				}
				if ( ! empty( $tx['duplicate'] ) ) {
					return new \WP_Error( 'jaam_wallet_already_reviewed', __( 'این سفارش شارژ قبلاً به کیف پول واریز شده است.', 'jaamstore' ), array( 'status' => 409 ) );
				}
				$order->update_meta_data( self::META_APPROVAL, 'approved' );
				$order->update_meta_data( self::META_CREDITED, '1' );
				$order->update_meta_data( self::META_TX_ID, (string) (int) $tx['id'] );
				$order->update_meta_data( self::META_REVIEWER, (string) $reviewer_id );
				$order->update_meta_data( self::META_REVIEW_NOTE, $clean_note );
				$order->update_meta_data( self::META_REVIEWED_AT, (string) time() );
				$order->save_meta_data();
				$order->add_order_note(
					/* translators: 1: amount, 2: ledger tx ID */
					sprintf( __( 'شارژ آنلاین توسط مدیر تأیید شد و مبلغ %1$s به کیف پول مشتری واریز گردید (شناسه تراکنش #%2$d).', 'jaamstore' ), Wallet::format_toman( $toman ), (int) $tx['id'] )
				);
				if ( ! $order->has_status( 'completed' ) ) {
					$order->update_status( 'completed', __( 'شارژ آنلاین کیف پول تأیید و تکمیل شد.', 'jaamstore' ) );
				}
				$reviewer = get_userdata( $reviewer_id );
				\JaamStore\Staff\Audit::log(
					'تأیید شارژ آنلاین کیف پول',
					'wallet',
					$order_id,
					'کاربر #' . $user_id . ' | ' . $toman . ' تومان' . ( '' !== $clean_note ? ' | ' . $clean_note : '' ),
					$reviewer instanceof \WP_User ? $reviewer : null
				);
				Notifications::topup_completed( $user_id, $toman, (int) $tx['balance_after'], $order_id );
				return array(
					'order_id'      => $order_id,
					'tx_id'         => (int) $tx['id'],
					'amount'        => $toman,
					'balance_after' => (int) $tx['balance_after'],
				);
			}
		);
	}

	/**
	 * Reject a pending online top-up order without crediting the customer's wallet.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function reject( int $order_id, int $reviewer_id, string $reason ): array|\WP_Error {
		if ( $reviewer_id <= 0 || ! user_can( $reviewer_id, Schema::CAP_REVIEW ) ) {
			return new \WP_Error( 'jaam_wallet_forbidden', __( 'اجازه رد شارژ آنلاین ندارید.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		$clean_reason = trim( wp_html_excerpt( sanitize_textarea_field( $reason ), 490, '' ) );
		if ( '' === $clean_reason ) {
			return new \WP_Error( 'jaam_wallet_reason_required', __( 'ثبت دلیل رد درخواست شارژ الزامی است.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		if ( $order_id <= 0 ) {
			return new \WP_Error( 'jaam_wallet_not_found', __( 'سفارش شارژ آنلاین یافت نشد.', 'jaamstore' ), array( 'status' => 404 ) );
		}
		return Refunds::with_order_lock(
			$order_id,
			static function () use ( $order_id, $reviewer_id, $clean_reason ): array|\WP_Error {
				$order = wc_get_order( $order_id );
				if ( ! ( $order instanceof \WC_Order ) || ! self::is_topup_order( $order ) ) {
					return new \WP_Error( 'jaam_wallet_not_found', __( 'سفارش شارژ آنلاین یافت نشد.', 'jaamstore' ), array( 'status' => 404 ) );
				}
				if (
					'1' === (string) $order->get_meta( self::META_CREDITED ) ||
					'pending' !== (string) $order->get_meta( self::META_APPROVAL ) ||
					null !== Ledger::find_by_idem( 'topup:' . $order_id )
				) {
					return new \WP_Error( 'jaam_wallet_already_reviewed', __( 'این سفارش شارژ قابل رد نیست یا قبلاً بررسی شده است.', 'jaamstore' ), array( 'status' => 409 ) );
				}
				$wc_toman   = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
				$meta_toman = (int) $order->get_meta( self::META_TOMAN );
				$toman      = $meta_toman > 0 ? min( $meta_toman, $wc_toman ) : $wc_toman;
				$user_id    = $order->get_customer_id();
				$order->update_meta_data( self::META_APPROVAL, 'rejected' );
				$order->update_meta_data( self::META_REVIEWER, (string) $reviewer_id );
				$order->update_meta_data( self::META_REVIEW_NOTE, $clean_reason );
				$order->update_meta_data( self::META_REVIEWED_AT, (string) time() );
				$order->save_meta_data();
				$order->add_order_note(
					/* translators: %s: rejection reason */
					sprintf( __( 'شارژ آنلاین توسط مدیر رد شد و به کیف پول واریز نگردید. دلیل: %s (در صورت کسر وجه از حساب بانکی مشتری، استرداد بانکی باید دستی انجام شود.)', 'jaamstore' ), $clean_reason )
				);
				if ( ! $order->has_status( 'cancelled' ) ) {
					$order->update_status( 'cancelled', __( 'شارژ آنلاین کیف پول توسط مدیر رد شد.', 'jaamstore' ) );
				}
				$reviewer = get_userdata( $reviewer_id );
				\JaamStore\Staff\Audit::log(
					'رد شارژ آنلاین کیف پول',
					'wallet',
					$order_id,
					'کاربر #' . $user_id . ' | ' . $toman . ' تومان | دلیل: ' . $clean_reason,
					$reviewer instanceof \WP_User ? $reviewer : null
				);
				Notifications::topup_rejected( $user_id, $toman, $clean_reason, $order_id );
				return array(
					'order_id' => $order_id,
					'status'   => 'rejected',
					'reason'   => $clean_reason,
				);
			}
		);
	}

	/** Count paid online top-up orders waiting for admin approval. */
	public static function pending_count(): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$res = wc_get_orders(
			array(
				'created_via' => 'jaam_wallet',
				'status'      => array( 'on-hold' ),
				'return'      => 'ids',
				'limit'       => -1,
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrow admin pending queue.
					'relation' => 'AND',
					array(
						'key'   => self::META_FLAG,
						'value' => '1',
					),
					array(
						'key'   => self::META_APPROVAL,
						'value' => 'pending',
					),
				),
			)
		);
		return is_array( $res ) ? count( $res ) : 0;
	}

	/**
	 * Return online top-up orders for a user that are currently awaiting admin approval.
	 *
	 * @return list<\WC_Order>
	 */
	public static function pending_for_user( int $user_id ): array {
		if ( $user_id <= 0 || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'created_via' => 'jaam_wallet',
				'status'      => array( 'on-hold' ),
				'limit'       => 20,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- User-scoped pending queue.
					'relation' => 'AND',
					array(
						'key'   => self::META_FLAG,
						'value' => '1',
					),
					array(
						'key'   => self::META_APPROVAL,
						'value' => 'pending',
					),
				),
			)
		);
		$out    = array();
		if ( is_array( $orders ) ) {
			foreach ( $orders as $order ) {
				if ( self::is_topup_order( $order ) && 'pending' === (string) $order->get_meta( self::META_APPROVAL ) ) {
					$out[] = $order;
				}
			}
		}
		return $out;
	}

	/** Return total Toman of today's paid online top-ups still waiting for admin approval. */
	public static function pending_today_total( int $user_id ): int {
		$day_start = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp();
		$total     = 0;
		foreach ( self::pending_for_user( $user_id ) as $order ) {
			$paid_ts = (int) $order->get_meta( self::META_PAID_AT );
			if ( $paid_ts <= 0 ) {
				$dt      = $order->get_date_paid() ?? $order->get_date_created();
				$paid_ts = $dt instanceof \WC_DateTime ? $dt->getTimestamp() : 0;
			}
			if ( $paid_ts >= $day_start ) {
				$wc_toman   = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
				$meta_toman = (int) $order->get_meta( self::META_TOMAN );
				$total     += $meta_toman > 0 ? min( $meta_toman, $wc_toman ) : $wc_toman;
			}
		}
		return $total;
	}

	/** Translate an online top-up approval status into Persian. */
	public static function status_label( string $status ): string {
		$map = array(
			'pending'  => __( 'در انتظار تأیید مدیر', 'jaamstore' ),
			'approved' => __( 'تأیید و شارژشده', 'jaamstore' ),
			'rejected' => __( 'ردشده', 'jaamstore' ),
		);
		return $map[ $status ] ?? __( 'در انتظار پرداخت', 'jaamstore' );
	}

	/**
	 * Build a safe frontend payload for an online top-up order.
	 *
	 * @return array<string,mixed>
	 */
	public static function present( \WC_Order $order ): array {
		$wc_toman   = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
		$meta_toman = (int) $order->get_meta( self::META_TOMAN );
		$toman      = $meta_toman > 0 ? min( $meta_toman, $wc_toman ) : $wc_toman;
		$approval   = (string) $order->get_meta( self::META_APPROVAL );
		$paid_ts    = (int) $order->get_meta( self::META_PAID_AT );
		if ( $paid_ts <= 0 ) {
			$dt      = $order->get_date_paid() ?? $order->get_date_created();
			$paid_ts = $dt instanceof \WC_DateTime ? $dt->getTimestamp() : 0;
		}
		return array(
			'id'               => $order->get_id(),
			'code'             => 'TOP-' . $order->get_id(),
			'amount'           => $toman,
			'amount_formatted' => Wallet::format_toman( $toman ),
			'gateway_title'    => (string) $order->get_payment_method_title(),
			'transaction_id'   => (string) $order->get_transaction_id(),
			'paid_at_jalali'   => $paid_ts > 0 ? \JaamStore\Commerce\PersianDate::format_timestamp( 'Y/m/d H:i', $paid_ts ) : '',
			'status'           => '' !== $approval ? $approval : 'unpaid',
			'status_label'     => self::status_label( $approval ),
			'review_note'      => (string) $order->get_meta( self::META_REVIEW_NOTE ),
		);
	}

	/**
	 * Hide wallet and offline gateways when paying a wallet top-up order.
	 *
	 * @param array<string,\WC_Payment_Gateway>|mixed $gateways
	 * @return array<string,\WC_Payment_Gateway>
	 */
	public static function filter_gateways( mixed $gateways ): array {
		$list = is_array( $gateways ) ? $gateways : array();
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-pay' ) ) {
			return $list;
		}
		$order_id = absint( get_query_var( 'order-pay' ) );
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : false;
		if ( ! self::is_topup_order( $order ) ) {
			return $list;
		}
		foreach ( self::BLOCKED_GATEWAYS as $blocked ) {
			unset( $list[ $blocked ] );
		}
		return $list;
	}

	/** Suppress standard WooCommerce order emails for internal wallet top-up orders. */
	public static function suppress_standard_emails( mixed $enabled, mixed $order ): bool {
		if ( self::is_topup_order( $order ) ) {
			return false;
		}
		return (bool) $enabled;
	}

	/** Render a confirmation or retry panel on the thank-you screen for wallet top-up orders. */
	public static function render_topup_thankyou( mixed $order_id ): void {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! ( $order instanceof \WC_Order ) || ! self::is_topup_order( $order ) ) {
			return;
		}
		$key      = \JaamStore\PublicQuery::values()['key'] ?? '';
		$is_owner = is_user_logged_in() && get_current_user_id() === $order->get_customer_id();
		if ( ( '' === $key || ! $order->key_is_valid( $key ) ) && ! $is_owner ) {
			return;
		}
		$approval   = (string) $order->get_meta( self::META_APPROVAL );
		$credited   = '1' === (string) $order->get_meta( self::META_CREDITED );
		$wc_toman   = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
		$meta_toman = (int) $order->get_meta( self::META_TOMAN );
		$toman      = $meta_toman > 0 ? min( $meta_toman, $wc_toman ) : $wc_toman;
		if ( $credited ) {
			?>
			<div class="jaam-wallet-topup-ok" role="status">
				<strong><?php esc_html_e( 'کیف پول شما با موفقیت شارژ شد.', 'jaamstore' ); ?></strong>
				<div class="jaam-wallet-topup-ok-meta">
					<span><?php esc_html_e( 'مبلغ شارژ:', 'jaamstore' ); ?> <b><?php echo esc_html( Wallet::format_toman( $toman ) ); ?></b></span>
					<?php if ( $is_owner ) : ?>
						<span><?php esc_html_e( 'موجودی فعلی:', 'jaamstore' ); ?> <b><?php echo esc_html( Wallet::format_toman( Ledger::balance( $order->get_customer_id() ) ) ); ?></b></span>
					<?php endif; ?>
				</div>
				<a class="button yellow" href="<?php echo esc_url( Wallet::endpoint_url() ); ?>"><?php esc_html_e( 'بازگشت به کیف پول', 'jaamstore' ); ?></a>
			</div>
			<?php
			return;
		}
		if ( 'pending' === $approval ) {
			?>
			<div class="jaam-wallet-topup-pending" role="status">
				<strong><?php esc_html_e( 'پرداخت آنلاین دریافت شد و در انتظار تأیید مدیر است.', 'jaamstore' ); ?></strong>
				<p><?php esc_html_e( 'برای امنیت بیشتر، تمامی شارژهای کیف پول پس از بررسی و تأیید مدیر به موجودی افزوده می‌شوند.', 'jaamstore' ); ?></p>
				<div class="jaam-wallet-topup-ok-meta">
					<span><?php esc_html_e( 'مبلغ پرداخت‌شده:', 'jaamstore' ); ?> <b><?php echo esc_html( Wallet::format_toman( $toman ) ); ?></b></span>
					<span><?php esc_html_e( 'شماره سفارش:', 'jaamstore' ); ?> <b>#<?php echo esc_html( (string) $order->get_id() ); ?></b></span>
				</div>
				<a class="button yellow" href="<?php echo esc_url( Wallet::endpoint_url() ); ?>"><?php esc_html_e( 'بازگشت به کیف پول', 'jaamstore' ); ?></a>
			</div>
			<?php
			return;
		}
		if ( 'rejected' === $approval ) {
			$reason = (string) $order->get_meta( self::META_REVIEW_NOTE );
			?>
			<div class="jaam-unpaid-banner" role="alert">
				<p><strong><?php esc_html_e( 'درخواست شارژ آنلاین توسط مدیر تأیید نشد.', 'jaamstore' ); ?></strong></p>
				<?php if ( $is_owner && '' !== $reason ) : ?>
					<p><?php echo esc_html( __( 'دلیل:', 'jaamstore' ) . ' ' . $reason ); ?></p>
				<?php endif; ?>
				<p><?php esc_html_e( 'مبلغی به کیف پول افزوده نشده است. در صورت کسر وجه از حساب بانکی با پشتیبانی تماس بگیرید.', 'jaamstore' ); ?></p>
				<a class="button ghost-btn" href="<?php echo esc_url( Wallet::endpoint_url() ); ?>"><?php esc_html_e( 'بازگشت به کیف پول', 'jaamstore' ); ?></a>
			</div>
			<?php
			return;
		}
		if ( $order->has_status( 'pending' ) && $order->needs_payment() ) {
			?>
			<div class="jaam-unpaid-banner" role="alert">
				<p><?php esc_html_e( 'سفارش شارژ کیف پول هنوز پرداخت نشده است. تا زمان تکمیل پرداخت در درگاه، موجودی افزایش نمی‌یابد.', 'jaamstore' ); ?></p>
				<a class="button yellow" href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>"><?php esc_html_e( 'تکمیل پرداخت شارژ', 'jaamstore' ); ?></a>
				<a class="button ghost-btn" href="<?php echo esc_url( Wallet::endpoint_url() ); ?>"><?php esc_html_e( 'بازگشت به کیف پول', 'jaamstore' ); ?></a>
			</div>
			<?php
			return;
		}
	}

	/**
	 * Block refunding a top-up order if the customer no longer has enough balance to reverse it.
	 *
	 * @param \WC_Order_Refund|mixed $refund
	 * @param array<string,mixed>|mixed $args
	 * @throws \Exception When balance is insufficient to reverse the top-up credit.
	 */
	public static function guard_topup_refund( mixed $refund, mixed $args ): void {
		unset( $args );
		if ( ! ( $refund instanceof \WC_Order_Refund ) ) {
			return;
		}
		$order = wc_get_order( $refund->get_parent_id() );
		if ( ! ( $order instanceof \WC_Order ) || ! self::is_topup_order( $order ) || '1' !== (string) $order->get_meta( self::META_CREDITED ) ) {
			return;
		}
		$toman = Wallet::toman_from_wc( abs( (float) $refund->get_amount() ), $order->get_currency() );
		if ( $toman <= 0 ) {
			return;
		}
		$balance = Ledger::balance( $order->get_customer_id() );
		if ( $balance < $toman ) {
			throw new \Exception(
				esc_html__( 'موجودی فعلی کیف پول مشتری برای برگشت این شارژ کافی نیست.', 'jaamstore' )
			);
		}
	}

	/** Debit the user's wallet when a credited top-up order is refunded. */
	public static function handle_topup_refund( mixed $order_id, mixed $refund_id ): void {
		$order  = wc_get_order( absint( $order_id ) );
		$refund = wc_get_order( absint( $refund_id ) );
		if ( ! ( $order instanceof \WC_Order ) || ! self::is_topup_order( $order ) || ! ( $refund instanceof \WC_Order_Refund ) ) {
			return;
		}
		if ( '1' !== (string) $order->get_meta( self::META_CREDITED ) ) {
			return;
		}
		$toman = Wallet::toman_from_wc( abs( (float) $refund->get_amount() ), $order->get_currency() );
		if ( $toman <= 0 ) {
			return;
		}
		if ( Ledger::balance( $order->get_customer_id() ) < $toman ) {
			$refund->delete( true );
			\JaamStore\Staff\Audit::log(
				'رد بازپرداخت شارژ کیف پول به‌دلیل کسری موجودی',
				'wallet',
				$order->get_id(),
				$toman . ' تومان | بازپرداخت #' . $refund->get_id()
			);
			$order->add_order_note(
				/* translators: %s: amount */
				sprintf( __( 'بازپرداخت شارژ لغو شد: موجودی فعلی کیف پول مشتری برای برگشت مبلغ %s کافی نبود.', 'jaamstore' ), Wallet::format_toman( $toman ) )
			);
			return;
		}
		$tx = Ledger::post(
			$order->get_customer_id(),
			'debit',
			$toman,
			'refund_reversal',
			'refund',
			$refund->get_id(),
			'topup_refund:' . $refund->get_id(),
			/* translators: 1: order ID, 2: refund ID */
			sprintf( __( 'برگشت شارژ کیف پول (سفارش #%1$d، بازپرداخت #%2$d)', 'jaamstore' ), $order->get_id(), $refund->get_id() ),
			get_current_user_id(),
			true
		);
		if ( is_wp_error( $tx ) ) {
			$refund->delete( true );
			\JaamStore\Staff\Audit::log(
				'خطای فوری در برگشت شارژ کیف پول (بازپرداخت حذف شد)',
				'wallet',
				$order->get_id(),
				$toman . ' تومان | بازپرداخت #' . $refund->get_id() . ' | ' . $tx->get_error_message()
			);
			$order->add_order_note(
				/* translators: 1: amount, 2: error message */
				sprintf( __( 'بازپرداخت شارژ برگشت داده شد: کسر مبلغ %1$s از کیف پول ناموفق بود (%2$s).', 'jaamstore' ), Wallet::format_toman( $toman ), $tx->get_error_message() )
			);
		} elseif ( empty( $tx['duplicate'] ) ) {
			$order->add_order_note(
				/* translators: 1: amount, 2: ledger tx ID */
				sprintf( __( 'مبلغ %1$s بابت بازپرداخت شارژ از کیف پول مشتری کسر شد (تراکنش #%2$d).', 'jaamstore' ), Wallet::format_toman( $toman ), (int) $tx['id'] )
			);
		}
	}

	/** Cancel abandoned unpaid top-up orders older than 24 hours. */
	public static function cleanup_abandoned(): void {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		$orders = wc_get_orders(
			array(
				'status'       => array( 'pending' ),
				'created_via'  => 'jaam_wallet',
				'date_created' => '<' . ( time() - DAY_IN_SECONDS ),
				'limit'        => 50,
			)
		);
		if ( ! is_array( $orders ) ) {
			return;
		}
		foreach ( $orders as $order ) {
			if ( self::is_topup_order( $order ) && '' === (string) $order->get_meta( self::META_APPROVAL ) ) {
				$order->update_status( 'cancelled', __( 'سفارش شارژ کیف پول به دلیل عدم پرداخت در ۲۴ ساعت لغو شد.', 'jaamstore' ) );
			}
		}
	}
}
