<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

/** Handle online wallet top-up via fee-only WooCommerce orders compatible with all bank gateways. */
final class TopUp {

	public const META_FLAG     = '_jaam_wallet_topup';
	public const META_TOMAN    = '_jaam_wallet_topup_toman';
	public const META_CREDITED = '_jaam_wallet_topup_credited';
	public const META_TX_ID    = '_jaam_wallet_tx_id';

	/** @var list<string> */
	private const BLOCKED_GATEWAYS = array( 'jaam_wallet', 'cod', 'bacs', 'cheque' );

	/** Register WooCommerce hooks for top-up orders. */
	public static function register(): void {
		foreach ( array( 'woocommerce_payment_complete', 'woocommerce_order_status_processing', 'woocommerce_order_status_completed' ) as $hook ) {
			add_action( $hook, array( self::class, 'credit_from_order' ), 15 );
		}
		add_filter( 'woocommerce_available_payment_gateways', array( self::class, 'filter_gateways' ), 20 );
		add_filter( 'woocommerce_my_account_my_orders_query', array( self::class, 'exclude_from_account_orders' ), 20 );
		foreach (
			array(
				'new_order',
				'customer_on_hold_order',
				'customer_processing_order',
				'customer_completed_order',
			) as $email_id
		) {
			add_filter( "woocommerce_email_enabled_{$email_id}", array( self::class, 'suppress_standard_emails' ), 20, 2 );
		}
		add_action( 'woocommerce_thankyou', array( self::class, 'render_topup_thankyou' ), 5 );
		add_action( 'woocommerce_create_refund', array( self::class, 'guard_topup_refund' ), 10, 2 );
		add_action( 'woocommerce_order_refunded', array( self::class, 'handle_topup_refund' ), 10, 2 );
	}

	/**
	 * Determine whether a WooCommerce order is a wallet top-up order.
	 *
	 * @phpstan-assert-if-true \WC_Order $order
	 */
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
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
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
		$daily = Wallet::daily_limit();
		$open  = self::open_orders( $user_id );
		foreach ( $open as $existing ) {
			if (
				(int) $existing->get_meta( self::META_TOMAN ) === $toman &&
				Wallet::toman_from_wc( (float) $existing->get_total(), $existing->get_currency() ) === $toman &&
				'' === (string) $existing->get_payment_method() &&
				'' === (string) $existing->get_transaction_id()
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
			if ( ( Ledger::daily_topup_total( $user_id ) + $open_today + $toman ) > $daily ) {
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
		$order->update_meta_data( self::META_TOMAN, $toman );
		$order->set_payment_method( '' );
		$order->set_payment_method_title( '' );
		$order->calculate_totals( false );
		$order->save();
		return array(
			'order_id' => $order->get_id(),
			'pay_url'  => (string) $order->get_checkout_payment_url(),
			'amount'   => $toman,
		);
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
				if ( $order instanceof \WC_Order && self::is_topup_order( $order ) ) {
					$out[] = $order;
				}
			}
		}
		return $out;
	}

	/**
	 * Credit the user's wallet once when a top-up order is paid (idempotent via topup:<order_id>).
	 */
	public static function credit_from_order( mixed $order_id ): void {
		$oid   = absint( $order_id );
		$order = $oid > 0 ? wc_get_order( $oid ) : false;
		if ( ! ( $order instanceof \WC_Order ) || ! self::is_topup_order( $order ) ) {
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
				sprintf( __( 'هشدار امنیتی: مغایرت مبلغ متای شارژ (%1$s) با مبلغ واقعی سفارش (%2$s). کمترین مقدار اعمال شد.', 'jaamstore' ), Wallet::format_toman( $meta_toman ), Wallet::format_toman( $wc_toman ) )
			);
		}
		$tx = Ledger::post(
			$user_id,
			'credit',
			$toman,
			'topup_gateway',
			'order',
			$oid,
			'topup:' . $oid,
			/* translators: %d: WooCommerce order ID */
			sprintf( __( 'شارژ آنلاین کیف پول (سفارش #%d)', 'jaamstore' ), $oid ),
			$user_id,
			true
		);
		if ( is_wp_error( $tx ) || ! empty( $tx['duplicate'] ) ) {
			return;
		}
		$order->update_meta_data( self::META_CREDITED, '1' );
		$order->update_meta_data( self::META_TX_ID, (int) $tx['id'] );
		$order->save_meta_data();
		$order->add_order_note(
			/* translators: 1: amount, 2: ledger tx ID */
			sprintf( __( 'کیف پول مشتری به مبلغ %1$s شارژ شد (شناسه تراکنش #%2$d).', 'jaamstore' ), Wallet::format_toman( $toman ), (int) $tx['id'] )
		);
		if ( ! $order->has_status( 'completed' ) ) {
			$order->update_status( 'completed', __( 'شارژ کیف پول با موفقیت تکمیل شد.', 'jaamstore' ) );
		}
		Notifications::topup_completed( $user_id, $toman, (int) $tx['balance_after'], $oid );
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
		if ( ! $order->is_paid() ) {
			return;
		}
		$wc_toman   = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
		$meta_toman = (int) $order->get_meta( self::META_TOMAN );
		$toman      = $meta_toman > 0 ? min( $meta_toman, $wc_toman ) : $wc_toman;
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
			\JaamStore\Staff\Audit::log(
				'خطای فوری در برگشت شارژ کیف پول',
				'wallet',
				$order->get_id(),
				$toman . ' تومان | بازپرداخت #' . $refund->get_id() . ' | ' . $tx->get_error_message()
			);
			$order->add_order_note(
				/* translators: 1: amount, 2: error message */
				sprintf( __( 'خطای فوری: کسر مبلغ %1$s بابت برگشت شارژ از کیف پول ناموفق بود (%2$s). لطفاً به‌صورت دستی بررسی کنید.', 'jaamstore' ), Wallet::format_toman( $toman ), $tx->get_error_message() )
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
			if ( $order instanceof \WC_Order && self::is_topup_order( $order ) ) {
				$order->update_status( 'cancelled', __( 'سفارش شارژ کیف پول به دلیل عدم پرداخت در ۲۴ ساعت لغو شد.', 'jaamstore' ) );
			}
		}
	}
}
