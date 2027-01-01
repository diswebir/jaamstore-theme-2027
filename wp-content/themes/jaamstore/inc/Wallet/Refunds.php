<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

use JaamStore\Commerce\PersianDate;
use JaamStore\Staff\Audit;

/** Order-to-wallet refunds, cancellation auto-refunds, order metabox, and display totals. */
final class Refunds {

	/** Register refund hooks and the order-edit wallet metabox. */
	public static function register(): void {
		add_action( 'woocommerce_order_status_cancelled', array( self::class, 'auto_refund_on_cancel' ), 20 );
		add_filter( 'woocommerce_get_order_item_totals', array( self::class, 'order_item_totals' ), 20, 2 );
		add_action( 'add_meta_boxes', array( self::class, 'register_metabox' ) );
		add_action( 'admin_notices', array( self::class, 'render_notice' ) );
		add_action( 'admin_post_jaam_wallet_order_refund', array( self::class, 'handle_admin_refund' ) );
	}

	/** Display wallet refund feedback notices on legacy CPT and HPOS order edit screens. */
	public static function render_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice code.
		$code = isset( $_GET['jaam_wallet_notice'] ) && is_string( $_GET['jaam_wallet_notice'] ) ? sanitize_key( wp_unslash( $_GET['jaam_wallet_notice'] ) ) : '';
		if ( '' === $code ) {
			return;
		}
		$map = array(
			'refund_ok'      => array( 'success', __( 'مبلغ بازگشت وجه با موفقیت به کیف پول مشتری واریز شد.', 'jaamstore' ) ),
			'invalid_refund' => array( 'error', __( 'مبلغ بازگشت وجه معتبر نیست، از سقف مجاز بیشتر است یا دلیل وارد نشده است.', 'jaamstore' ) ),
			'no_customer'    => array( 'error', __( 'این سفارش به حساب کاربری مشخصی متصل نیست.', 'jaamstore' ) ),
			'refund_failed'  => array( 'error', __( 'ثبت بازگشت وجه در ووکامرس یا دفتر کل ناموفق بود.', 'jaamstore' ) ),
		);
		if ( ! isset( $map[ $code ] ) ) {
			return;
		}
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $map[ $code ][0] ),
			esc_html( $map[ $code ][1] )
		);
	}

	/**
	 * Compute the exact remaining refundable Toman balance capped by both WooCommerce and ledger history.
	 * Prevents >100% double refunds across cancel auto-refund, WC native refund, and the admin metabox.
	 */
	public static function refundable_toman( \WC_Order $order ): int {
		if ( TopUp::is_topup_order( $order ) ) {
			return 0;
		}
		if ( Gateway::ID === $order->get_payment_method() ) {
			$order_total = max( 0, (int) $order->get_meta( Gateway::META_PAID_TOMAN ) );
			if ( $order_total <= 0 && $order->is_paid() ) {
				$order_total = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
			}
		} else {
			$order_total = Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
		}
		$wc_remaining     = Wallet::toman_from_wc( (float) $order->get_remaining_refund_amount(), $order->get_currency() );
		$ledger_remaining = max( 0, $order_total - Ledger::order_refunded_toman( $order->get_id() ) );
		return min( $wc_remaining, $ledger_remaining );
	}

	/**
	 * Serialize refund checks, WooCommerce refund writes, and ledger credits per order via MySQL advisory lock.
	 *
	 * @template T
	 * @param callable():T $callback Critical section executed while holding the lock.
	 * @return T|\WP_Error
	 */
	public static function with_order_lock( int $order_id, callable $callback ): mixed {
		global $wpdb;
		$lock_name = 'jaam_order_refund_' . max( 0, $order_id );
		$acquired  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) );
		if ( '1' !== (string) $acquired ) {
			return new \WP_Error( 'jaam_wallet_lock_busy', __( 'درخواست بازگشت وجه دیگری برای این سفارش در حال انجام است؛ لطفاً چند ثانیه دیگر تلاش کنید.', 'jaamstore' ), array( 'status' => 409 ) );
		}
		try {
			return $callback();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	/** Automatically return remaining paid wallet balance when a wallet-paid order is cancelled. */
	public static function auto_refund_on_cancel( mixed $order_id ): void {
		if ( empty( Wallet::settings()['auto_refund_on_cancel'] ) ) {
			return;
		}
		$oid = absint( $order_id );
		if ( $oid <= 0 ) {
			return;
		}
		self::with_order_lock(
			$oid,
			static function () use ( $oid ): void {
				$order = wc_get_order( $oid );
				if ( ! ( $order instanceof \WC_Order ) || TopUp::is_topup_order( $order ) ) {
					return;
				}
				if ( Gateway::ID !== $order->get_payment_method() ) {
					return;
				}
				$paid_toman = (int) $order->get_meta( Gateway::META_PAID_TOMAN );
				if ( $paid_toman <= 0 || $order->get_customer_id() <= 0 ) {
					return;
				}
				$remaining = self::refundable_toman( $order );
				if ( $remaining <= 0 ) {
					return;
				}
				$tx = Ledger::post(
					$order->get_customer_id(),
					'credit',
					$remaining,
					'order_refund',
					'order',
					$order->get_id(),
					'cancel_refund:' . $order->get_id(),
					/* translators: %d: WooCommerce order ID */
					sprintf( __( 'بازگشت خودکار وجه سفارش لغوشده #%d', 'jaamstore' ), $order->get_id() ),
					get_current_user_id(),
					true
				);
				if ( ! is_wp_error( $tx ) && empty( $tx['duplicate'] ) ) {
					$order->add_order_note(
						/* translators: 1: amount, 2: ledger tx ID */
						sprintf( __( 'سفارش لغو شد و مبلغ %1$s به‌صورت خودکار به کیف پول مشتری بازگردانده شد (تراکنش #%2$d).', 'jaamstore' ), Wallet::format_toman( $remaining ), (int) $tx['id'] )
					);
					Notifications::refund_credited( $order->get_customer_id(), $remaining, (int) $tx['balance_after'], $order->get_id() );
				}
			}
		);
	}

	/**
	 * Add a clear payment note row on customer order details and emails for wallet-paid orders.
	 *
	 * @param array<string,array{label:string,value:string}>|mixed $totals
	 * @param mixed                                               $order
	 * @return array<string,array{label:string,value:string}>
	 */
	public static function order_item_totals( mixed $totals, mixed $order ): array {
		$rows = is_array( $totals ) ? $totals : array();
		if ( ! ( $order instanceof \WC_Order ) || Gateway::ID !== $order->get_payment_method() ) {
			return $rows;
		}
		$paid_toman = (int) $order->get_meta( Gateway::META_PAID_TOMAN );
		if ( $paid_toman <= 0 ) {
			return $rows;
		}
		$rows['jaam_wallet_paid'] = array(
			'label' => __( 'پرداخت از کیف پول:', 'jaamstore' ),
			'value' => esc_html( Wallet::format_toman( $paid_toman ) ),
		);
		return $rows;
	}

	/** Register the wallet summary & refund metabox on legacy CPT and HPOS order edit screens. */
	public static function register_metabox(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos = (string) wc_get_page_screen_id( 'shop-order' );
			if ( '' !== $hpos ) {
				$screens[] = $hpos;
			}
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box(
				'jaam-order-wallet',
				__( 'کیف پول جم استور', 'jaamstore' ),
				array( self::class, 'render_metabox' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/** Render order wallet transactions and manual refund-to-wallet form. */
	public static function render_metabox( mixed $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order
			? $post_or_order
			: wc_get_order( $post_or_order instanceof \WP_Post ? $post_or_order->ID : 0 );
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}
		$txs     = Ledger::for_order( $order->get_id() );
		$user_id = $order->get_customer_id();
		?>
		<div class="jaam-wallet-order-box">
			<?php if ( TopUp::is_topup_order( $order ) ) : ?>
				<?php
				$approval = (string) $order->get_meta( TopUp::META_APPROVAL );
				?>
				<p class="jaam-wallet-badge-inline">
					<?php esc_html_e( 'این سفارش مربوط به شارژ آنلاین کیف پول است.', 'jaamstore' ); ?><br>
					<strong><?php echo esc_html( __( 'وضعیت تأیید:', 'jaamstore' ) . ' ' . TopUp::status_label( $approval ) ); ?></strong>
				</p>
				<?php if ( 'pending' === $approval && current_user_can( Schema::CAP_REVIEW ) ) : ?>
					<p>
						<a class="button button-primary button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=jaam-wallet-topups&status=pending' ) ); ?>"><?php esc_html_e( 'بررسی در صف شارژهای آنلاین', 'jaamstore' ); ?></a>
					</p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $txs ) : ?>
				<ul class="jaam-wallet-mini-tx">
					<?php foreach ( $txs as $tx ) : ?>
						<li>
							<span><?php echo esc_html( Ledger::kind_label( (string) $tx['kind'] ) ); ?></span>
							<strong class="<?php echo 'credit' === $tx['direction'] ? 'is-credit' : 'is-debit'; ?>">
								<?php echo esc_html( ( 'credit' === $tx['direction'] ? '+' : '−' ) . Wallet::format_toman( (int) $tx['amount'] ) ); ?>
							</strong>
							<small><?php echo esc_html( PersianDate::format_timestamp( 'Y/m/d H:i', (int) $tx['created_at'] ) ); ?></small>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'تراکنش کیف پولی برای این سفارش ثبت نشده است.', 'jaamstore' ); ?></p>
			<?php endif; ?>

			<?php
			$remaining = self::refundable_toman( $order );
			if ( ! TopUp::is_topup_order( $order ) && $order->is_paid() && $user_id > 0 && $remaining > 0 && current_user_can( Schema::CAP_MANAGE ) ) :
				$action_url = admin_url( 'admin-post.php' );
				?>
				<hr>
				<p><strong><?php esc_html_e( 'بازگشت وجه به کیف پول مشتری', 'jaamstore' ); ?></strong></p>
				<p class="description">
					<?php
					/* translators: %s: remaining refundable amount */
					printf( esc_html__( 'حداکثر قابل بازگشت: %s', 'jaamstore' ), esc_html( Wallet::format_toman( $remaining ) ) );
					?>
				</p>
				<div class="jaam-wallet-inline-form" data-wallet-order-refund="<?php echo (int) $order->get_id(); ?>">
					<label for="jaam-wr-amount"><?php esc_html_e( 'مبلغ (تومان)', 'jaamstore' ); ?></label>
					<input type="text" id="jaam-wr-amount" inputmode="numeric" class="widefat" value="<?php echo esc_attr( (string) $remaining ); ?>">
					<label for="jaam-wr-reason"><?php esc_html_e( 'دلیل بازگشت (اجباری)', 'jaamstore' ); ?></label>
					<textarea id="jaam-wr-reason" rows="2" class="widefat" placeholder="<?php esc_attr_e( 'مثال: لغو بخشی از سفارش طبق هماهنگی مشتری', 'jaamstore' ); ?>"></textarea>
					<button
						type="button"
						class="button button-secondary widefat"
						data-wallet-refund-submit
						data-url="<?php echo esc_url( $action_url ); ?>"
						data-order="<?php echo (int) $order->get_id(); ?>"
						data-nonce="<?php echo esc_attr( wp_create_nonce( 'jaam_wallet_order_refund_' . $order->get_id() ) ); ?>"
					>
						<?php esc_html_e( 'واریز بازگشت وجه به کیف پول', 'jaamstore' ); ?>
					</button>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Handle admin-post action to refund a paid order into the customer's wallet. */
	public static function handle_admin_refund(): void {
		if ( ! current_user_can( Schema::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified immediately below with per-order nonce.
		$order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
		check_admin_referer( 'jaam_wallet_order_refund_' . $order_id );
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		if ( ! ( $order instanceof \WC_Order ) || TopUp::is_topup_order( $order ) || ! $order->is_paid() ) {
			wp_die( esc_html__( 'سفارش معتبر نیست.', 'jaamstore' ), 400 );
		}
		$redirect = $order->get_edit_order_url();
		$toman    = Ledger::parse_amount( sanitize_text_field( wp_unslash( $_POST['amount'] ?? '' ) ) );
		$reason   = sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? '' ) );
		if ( $toman <= 0 || '' === trim( $reason ) ) {
			wp_safe_redirect( add_query_arg( 'jaam_wallet_notice', 'invalid_refund', $redirect ) );
			exit;
		}
		$outcome = self::with_order_lock(
			$order_id,
			static function () use ( $order_id, $toman, $reason ): string {
				$fresh = wc_get_order( $order_id );
				if ( ! ( $fresh instanceof \WC_Order ) || TopUp::is_topup_order( $fresh ) || ! $fresh->is_paid() ) {
					return 'invalid_refund';
				}
				if ( $toman > self::refundable_toman( $fresh ) ) {
					return 'invalid_refund';
				}
				$user_id = $fresh->get_customer_id();
				if ( $user_id <= 0 ) {
					return 'no_customer';
				}
				$refund = wc_create_refund(
					array(
						'order_id'       => $order_id,
						'amount'         => Wallet::wc_from_toman( $toman, $fresh->get_currency() ),
						'reason'         => $reason,
						'refund_payment' => false,
						'restock_items'  => false,
					)
				);
				if ( ! ( $refund instanceof \WC_Order_Refund ) ) {
					return 'refund_failed';
				}
				$tx = Ledger::post(
					$user_id,
					'credit',
					$toman,
					'order_refund',
					'order',
					$order_id,
					'refund:' . $refund->get_id(),
					/* translators: 1: order ID, 2: reason */
					sprintf( __( 'بازگشت وجه سفارش #%1$d: %2$s', 'jaamstore' ), $order_id, $reason ),
					get_current_user_id(),
					true
				);
				if ( is_wp_error( $tx ) ) {
					$refund->delete( true );
					return 'refund_failed';
				}
				if ( empty( $tx['duplicate'] ) ) {
					Audit::log( 'بازگشت وجه سفارش به کیف پول', 'wallet', $order_id, $toman . ' تومان | ' . $reason );
					$fresh->add_order_note(
						/* translators: 1: amount, 2: ledger tx ID, 3: reason */
						sprintf( __( 'مبلغ %1$s به کیف پول مشتری بازگردانده شد (تراکنش #%2$d). دلیل: %3$s', 'jaamstore' ), Wallet::format_toman( $toman ), (int) $tx['id'], $reason )
					);
					Notifications::refund_credited( $user_id, $toman, (int) $tx['balance_after'], $order_id );
				}
				return 'refund_ok';
			}
		);
		$notice  = is_wp_error( $outcome ) ? 'refund_failed' : $outcome;
		wp_safe_redirect( add_query_arg( 'jaam_wallet_notice', $notice, $redirect ) );
		exit;
	}
}
