<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

/** WooCommerce payment gateway for paying orders in full from JaamStore Wallet. */
final class Gateway extends \WC_Payment_Gateway {

	public const ID              = 'jaam_wallet';
	public const META_PAID_TX    = '_jaam_wallet_paid_tx';
	public const META_PAID_TOMAN = '_jaam_wallet_paid_toman';

	/** Initialize gateway metadata, supports, and saved WooCommerce settings. */
	public function __construct() {
		$this->id                 = self::ID;
		$this->method_title       = __( 'کیف پول جم استور', 'jaamstore' );
		$this->method_description = __( 'پرداخت کامل مبلغ سفارش از موجودی کیف پول کاربر (بدون پرداخت ترکیبی).', 'jaamstore' );
		$this->has_fields         = true;
		$this->supports           = array( 'products', 'refunds' );
		$this->init_form_fields();
		$this->init_settings();
		$this->enabled     = (string) $this->get_option( 'enabled', 'yes' );
		$this->title       = (string) $this->get_option( 'title', __( 'پرداخت با کیف پول جم', 'jaamstore' ) );
		$this->description = (string) $this->get_option( 'description', __( 'مبلغ سفارش به‌صورت آنی از موجودی کیف پول شما کسر می‌شود.', 'jaamstore' ) );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/** Define standard WooCommerce gateway settings fields. */
	public function init_form_fields(): void {
		$this->form_fields = array(
			'enabled'     => array(
				'title'   => __( 'فعال / غیرفعال', 'jaamstore' ),
				'type'    => 'checkbox',
				'label'   => __( 'فعال‌سازی درگاه پرداخت کیف پول جم', 'jaamstore' ),
				'default' => 'yes',
			),
			'title'       => array(
				'title'   => __( 'عنوان درگاه', 'jaamstore' ),
				'type'    => 'text',
				'default' => __( 'پرداخت با کیف پول جم', 'jaamstore' ),
			),
			'description' => array(
				'title'   => __( 'توضیحات', 'jaamstore' ),
				'type'    => 'textarea',
				'default' => __( 'مبلغ سفارش به‌صورت آنی از موجودی کیف پول شما کسر می‌شود.', 'jaamstore' ),
			),
		);
	}

	/** Resolve required Toman total for the current checkout cart or order-pay request. */
	private function required_toman(): int {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
			$order_id = absint( get_query_var( 'order-pay' ) );
			$order    = $order_id > 0 ? wc_get_order( $order_id ) : false;
			if ( $order instanceof \WC_Order ) {
				if ( TopUp::is_topup_order( $order ) || $order->get_customer_id() !== get_current_user_id() ) {
					return 0;
				}
				return Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
			}
		}
		$cart = \JaamStore\Commerce\Sessions::cart();
		if ( null !== $cart ) {
			return Wallet::toman_from_wc( (float) $cart->get_total( 'edit' ) );
		}
		return 0;
	}

	/**
	 * Only show the wallet gateway when enabled, user is logged in, wallet is active,
	 * the order is not a top-up, and the balance covers the FULL order total.
	 */
	public function is_available(): bool {
		if ( ! parent::is_available() || ! Wallet::enabled() || empty( Wallet::settings()['gateway_enabled'] ) ) {
			return false;
		}
		$orders_mode = (string) ( jaam_settings( 'orders' )['mode'] ?? 'online' );
		if ( 'online' !== $orders_mode || ! is_user_logged_in() ) {
			return false;
		}
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
			$order_id = absint( get_query_var( 'order-pay' ) );
			$order    = $order_id > 0 ? wc_get_order( $order_id ) : false;
			if ( ! ( $order instanceof \WC_Order ) || TopUp::is_topup_order( $order ) || $order->get_customer_id() !== get_current_user_id() ) {
				return false;
			}
		}
		$wallet = Ledger::wallet( get_current_user_id() );
		if ( 'frozen' === $wallet['status'] ) {
			return false;
		}
		$required = $this->required_toman();
		return $required > 0 && $wallet['balance'] >= $required;
	}

	/** Render Design A sufficient-balance breakdown inside the payment method box. */
	public function payment_fields(): void {
		$required  = $this->required_toman();
		$balance   = is_user_logged_in() ? Ledger::balance( get_current_user_id() ) : 0;
		$remaining = max( 0, $balance - $required );
		?>
		<div class="jaam-wallet-gw is-ok">
			<div class="jaam-wallet-gw-head">
				<span class="jaam-wallet-gw-title"><?php echo esc_html( $this->description ); ?></span>
				<span class="jaam-wallet-gw-badge is-ok"><?php esc_html_e( 'موجودی کافی', 'jaamstore' ); ?></span>
			</div>
			<div class="jaam-wallet-gw-lines">
				<div><span><?php esc_html_e( 'مبلغ قابل پرداخت:', 'jaamstore' ); ?></span><b><?php echo esc_html( Wallet::format_toman( $required ) ); ?></b></div>
				<div><span><?php esc_html_e( 'موجودی فعلی:', 'jaamstore' ); ?></span><b><?php echo esc_html( Wallet::format_toman( $balance ) ); ?></b></div>
				<div><span><?php esc_html_e( 'باقیمانده پس از خرید:', 'jaamstore' ); ?></span><b class="is-rem"><?php echo esc_html( Wallet::format_toman( $remaining ) ); ?></b></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Atomically debit the customer's wallet and complete the WooCommerce order.
	 *
	 * @param int $order_id Order ID to pay.
	 * @return array{result:string,redirect:string}
	 */
	public function process_payment( $order_id ): array {
		$orders_mode = (string) ( jaam_settings( 'orders' )['mode'] ?? 'online' );
		if ( ! Wallet::enabled() || empty( Wallet::settings()['gateway_enabled'] ) || 'online' !== $orders_mode ) {
			wc_add_notice( __( 'پرداخت با کیف پول در حال حاضر در دسترس نیست.', 'jaamstore' ), 'error' );
			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}
		$order = wc_get_order( absint( $order_id ) );
		if ( ! ( $order instanceof \WC_Order ) ) {
			wc_add_notice( __( 'سفارش یافت نشد.', 'jaamstore' ), 'error' );
			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}
		if ( TopUp::is_topup_order( $order ) ) {
			wc_add_notice( __( 'شارژ کیف پول با موجودی کیف پول مجاز نیست.', 'jaamstore' ), 'error' );
			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}
		if ( $order->has_status( array( 'cancelled', 'refunded', 'trash' ) ) ) {
			wc_add_notice( __( 'این سفارش لغو یا مسترد شده و قابل پرداخت نیست.', 'jaamstore' ), 'error' );
			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}
		$user_id = get_current_user_id();
		if ( ! is_user_logged_in() || $user_id <= 0 || $order->get_customer_id() !== $user_id ) {
			wc_add_notice( __( 'اجازه پرداخت این سفارش با کیف پول را ندارید.', 'jaamstore' ), 'error' );
			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}
		$toman = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
		if ( $toman <= 0 || ! $order->needs_payment() ) {
			wc_add_notice( __( 'مبلغ سفارش قابل پرداخت نیست.', 'jaamstore' ), 'error' );
			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}
		$tx = Ledger::post(
			$user_id,
			'debit',
			$toman,
			'order_payment',
			'order',
			$order->get_id(),
			'pay:' . $order->get_id(),
			/* translators: %d: WooCommerce order ID */
			sprintf( __( 'پرداخت سفارش #%d', 'jaamstore' ), $order->get_id() ),
			$user_id
		);
		if ( is_wp_error( $tx ) ) {
			wc_add_notice( $tx->get_error_message(), 'error' );
			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}
		$debited_toman = (int) $tx['amount'];
		if ( ! empty( $tx['duplicate'] ) && ( $debited_toman !== $toman || (int) $tx['user_id'] !== $user_id ) ) {
			wc_add_notice( __( 'مبلغ تراکنش قبلی کیف پول با مبلغ فعلی سفارش مطابقت ندارد؛ لطفاً با پشتیبانی تماس بگیرید.', 'jaamstore' ), 'error' );
			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}
		$order->update_meta_data( self::META_PAID_TX, (string) (int) $tx['id'] );
		$order->update_meta_data( self::META_PAID_TOMAN, (string) $debited_toman );
		$order->save_meta_data();
		$order->payment_complete( 'wallet-tx-' . (int) $tx['id'] );
		$order->add_order_note(
			/* translators: 1: amount, 2: ledger tx ID */
			sprintf( __( 'سفارش به مبلغ %1$s از کیف پول جم پرداخت شد (شناسه تراکنش #%2$d).', 'jaamstore' ), Wallet::format_toman( $debited_toman ), (int) $tx['id'] )
		);
		$cart = \JaamStore\Commerce\Sessions::cart();
		if ( null !== $cart ) {
			$cart->empty_cart();
		}
		return array(
			'result'   => 'success',
			'redirect' => (string) $this->get_return_url( $order ),
		);
	}

	/**
	 * Refund a wallet-paid order directly back to the customer's wallet.
	 *
	 * @param int        $order_id Order ID.
	 * @param float|null $amount   Refund amount in store currency.
	 * @param string     $reason   Optional reason.
	 * @return bool|\WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! ( $order instanceof \WC_Order ) ) {
			return new \WP_Error( 'jaam_wallet_refund_order', __( 'سفارش یافت نشد.', 'jaamstore' ) );
		}
		$oid        = $order->get_id();
		$raw_amount = null !== $amount ? (float) $amount : (float) $order->get_remaining_refund_amount();
		$note       = trim( (string) $reason );
		$res        = Refunds::with_order_lock(
			$oid,
			static function () use ( $oid, $raw_amount, $note ): true|\WP_Error {
				$fresh = wc_get_order( $oid );
				if ( ! ( $fresh instanceof \WC_Order ) ) {
					return new \WP_Error( 'jaam_wallet_refund_order', __( 'سفارش یافت نشد.', 'jaamstore' ) );
				}
				$user_id = $fresh->get_customer_id();
				if ( $user_id <= 0 ) {
					return new \WP_Error( 'jaam_wallet_refund_user', __( 'کاربر مالک سفارش یافت نشد.', 'jaamstore' ) );
				}
				$toman = Wallet::toman_from_wc( $raw_amount, $fresh->get_currency() );
				if ( $toman <= 0 ) {
					return new \WP_Error( 'jaam_wallet_refund_amount', __( 'مبلغ بازگشت وجه باید بزرگ‌تر از صفر باشد.', 'jaamstore' ) );
				}
				$paid_toman = (int) $fresh->get_meta( self::META_PAID_TOMAN );
				if ( $paid_toman <= 0 ) {
					$paid_toman = Wallet::toman_from_wc( (float) $fresh->get_total(), $fresh->get_currency() );
				}
				$ledger_remaining = max( 0, $paid_toman - Ledger::order_refunded_toman( $oid ) );
				if ( $toman > $ledger_remaining ) {
					return new \WP_Error( 'jaam_wallet_refund_exceeded', __( 'مبلغ درخواستی از مانده قابل بازگشت این سفارش در کیف پول بیشتر است.', 'jaamstore' ) );
				}
				$refunds   = $fresh->get_refunds();
				$refund_id = 0;
				foreach ( $refunds as $ref_obj ) {
					if ( $ref_obj->get_id() > $refund_id ) {
						$refund_id = $ref_obj->get_id();
					}
				}
				$idem_key = $refund_id > 0
					? 'refund:' . $refund_id
					: 'refund:' . $oid . ':' . md5( $toman . '|' . $note . '|' . $fresh->get_total_refunded() );
				$tx_note  = '' !== $note
					/* translators: 1: order ID, 2: refund reason */
					? sprintf( __( 'بازگشت وجه سفارش #%1$d: %2$s', 'jaamstore' ), $oid, $note )
					/* translators: %d: order ID */
					: sprintf( __( 'بازگشت وجه سفارش #%d به کیف پول', 'jaamstore' ), $oid );
				$tx = Ledger::post(
					$user_id,
					'credit',
					$toman,
					'order_refund',
					'order',
					$oid,
					$idem_key,
					$tx_note,
					get_current_user_id(),
					true
				);
				if ( is_wp_error( $tx ) ) {
					return $tx;
				}
				if ( empty( $tx['duplicate'] ) ) {
					$fresh->add_order_note(
						/* translators: 1: amount, 2: ledger tx ID */
						sprintf( __( 'مبلغ %1$s به کیف پول مشتری بازگردانده شد (شناسه تراکنش #%2$d).', 'jaamstore' ), Wallet::format_toman( $toman ), (int) $tx['id'] )
					);
					Notifications::refund_credited( $user_id, $toman, (int) $tx['balance_after'], $oid );
				}
				return true;
			}
		);
		return $res;
	}
}
