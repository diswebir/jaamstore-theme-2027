<?php
declare(strict_types=1);
namespace JaamStore\Sms;

use JaamStore\Commerce\Orders;
use JaamStore\Wallet\TopUp;

/** Connect SMS notifications to WooCommerce orders, Wallet events, and auth guards. */
final class Integrations {

	/** Register WordPress and WooCommerce integration hooks. */
	public static function register(): void {
		add_filter( 'jaam_lost_password_email_guard', array( self::class, 'filter_lost_password_guard' ) );
		add_action( 'wp_loaded', array( self::class, 'block_lost_password_post' ), 10 );
		add_action( 'template_redirect', array( self::class, 'guard_lost_password_endpoint' ), 5 );
		add_action( 'woocommerce_after_save_address_validation', array( self::class, 'guard_billing_phone_save' ), 10, 4 );
		add_action( 'woocommerce_checkout_process', array( self::class, 'guard_checkout_billing_phone' ), 10 );
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'on_checkout_order_processed' ), 20, 3 );
		add_action( 'woocommerce_order_status_changed', array( self::class, 'on_order_status_changed' ), 20, 4 );
		add_action( 'jaam_order_postal_saved', array( self::class, 'on_postal_saved' ), 10, 4 );
		add_action( 'woocommerce_new_customer_note', array( self::class, 'on_customer_note' ), 10, 1 );
		add_action( 'woocommerce_low_stock', array( self::class, 'on_low_stock' ), 10, 1 );
		add_action( 'jaam_wallet_notify', array( self::class, 'on_wallet_notify' ), 10, 2 );
	}

	/** Block direct POST submissions to WooCommerce lost-password before WC_Form_Handler runs at priority 20. */
	public static function block_lost_password_post(): void {
		if ( ! Settings::sms_login_active() || empty( Settings::section( 'auth' )['hide_lost_password'] ) ) {
			return;
		}
		if ( is_user_logged_in() || ! isset( $_POST['wc_reset_password'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Early abort before WC nonce handler executes.
			return;
		}
		if ( function_exists( 'wc_get_page_permalink' ) && ! headers_sent() ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
	}

	/** Check whether a mobile number is already verified or used as user_login by another account. */
	public static function is_phone_claimed_by_other( int $user_id, string $raw_phone ): bool {
		if ( '' === trim( $raw_phone ) ) {
			return false;
		}
		$regex = (string) ( Settings::section( 'otp' )['phone_regex'] ?? '^09[0-9]{9}$' );
		$local = Phone::to_local( $raw_phone, $regex );
		if ( '' === $local ) {
			return false;
		}
		$variants = array_unique( array( $local, Phone::to_e164( $local ), '98' . ltrim( $local, '0' ), ltrim( $local, '0' ) ) );
		$others   = get_users(
			array(
				'exclude'    => $user_id > 0 ? array( $user_id ) : array(),
				'number'     => 1,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Prevent duplicate verified billing_phone takeover.
					'relation' => 'AND',
					array(
						'key'     => 'billing_phone',
						'value'   => $variants,
						'compare' => 'IN',
					),
					array(
						'key'   => '_jaam_phone_verified',
						'value' => '1',
					),
				),
			)
		);
		$by_login = get_user_by( 'login', $local );
		return array() !== $others || ( $by_login instanceof \WP_User && $by_login->ID !== $user_id );
	}

	/**
	 * Prevent customers from hijacking another account's verified mobile number or login phone.
	 *
	 * @param mixed $address Validated address array.
	 */
	public static function guard_billing_phone_save( int $user_id, string $load_address, mixed $address, mixed $customer = null ): void {
		if ( 'billing' !== $load_address || user_can( $user_id, 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated by WooCommerce save_address() before this hook fires.
		$raw_phone = isset( $_POST['billing_phone'] ) && is_string( $_POST['billing_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) ) : '';
		if ( self::is_phone_claimed_by_other( $user_id, $raw_phone ) && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( __( 'این شماره موبایل قبلاً به حساب کاربری دیگری متصل و تأیید شده است.', 'jaamstore' ), 'error' );
		}
	}

	/** Prevent logged-in checkout submissions from claiming another user's verified/login phone. */
	public static function guard_checkout_billing_phone(): void {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 || user_can( $user_id, 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated by WooCommerce checkout handler before this hook fires.
		$raw_phone = isset( $_POST['billing_phone'] ) && is_string( $_POST['billing_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) ) : '';
		if ( self::is_phone_claimed_by_other( $user_id, $raw_phone ) && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( __( 'این شماره موبایل قبلاً به حساب کاربری دیگری متصل و تأیید شده است.', 'jaamstore' ), 'error' );
		}
	}

	/** Fire pending SMS when checkout creates an order directly in pending state without a status transition. */
	public static function on_checkout_order_processed( int $order_id, mixed $posted_data = null, mixed $order_obj = null ): void {
		$order = $order_obj instanceof \WC_Order ? $order_obj : wc_get_order( $order_id );
		if ( $order instanceof \WC_Order && 'pending' === $order->get_status() ) {
			self::on_order_status_changed( $order_id, '', 'pending', $order );
		}
	}

	/** Keep LostPasswordGuard active even when SMS login hides the WC lost-password endpoint (wp-login.php stays reachable). */
	public static function filter_lost_password_guard( bool $enabled ): bool {
		return $enabled;
	}

	/** Redirect WooCommerce lost-password endpoint back to my-account when SMS-only login is active. */
	public static function guard_lost_password_endpoint(): void {
		if ( ! Settings::sms_login_active() || empty( Settings::section( 'auth' )['hide_lost_password'] ) ) {
			return;
		}
		if ( is_user_logged_in() || ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'lost-password' ) ) {
			return;
		}
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
	}

	/** Dispatch customer and admin SMS notifications on WooCommerce order status transitions. */
	public static function on_order_status_changed( int $order_id, string $from_status, string $to_status, mixed $order_obj = null ): void {
		if ( ! Settings::gateway_ready() ) {
			return;
		}
		$order = $order_obj instanceof \WC_Order ? $order_obj : wc_get_order( $order_id );
		if ( ! ( $order instanceof \WC_Order ) || TopUp::is_topup_order( $order ) ) {
			return;
		}
		$event = match ( $to_status ) {
			'pending', 'on-hold', 'jaam-call' => 'order_pending',
			'processing'                      => 'order_processing',
			'completed'                       => 'order_completed',
			'cancelled', 'refunded', 'failed' => 'order_cancelled',
			default                           => '',
		};
		if ( '' === $event ) {
			return;
		}
		$dedupe_key = '_jaam_sms_sent_' . $event;
		if ( '1' === (string) $order->get_meta( $dedupe_key ) ) {
			return;
		}

		$patterns = Settings::section( 'patterns' );
		$pat      = is_array( $patterns[ $event ] ?? null ) ? $patterns[ $event ] : array();
		$ctx      = self::order_context( $order );
		$sent_any = false;

		if ( ! empty( $pat['customer_enabled'] ) && '' !== $order->get_billing_phone() ) {
			Dispatcher::send_event(
				$event,
				$order->get_billing_phone(),
				$ctx,
				array(
					'ref_type' => 'order',
					'ref_id'   => $order->get_id(),
				)
			);
			$sent_any = true;
		}
		if ( ! empty( $pat['admin_enabled'] ) ) {
			$sent_any = self::send_to_admins( $event, $ctx, 'order', $order->get_id() ) || $sent_any;
		}

		// High-value order special alert for admins.
		if ( in_array( $event, array( 'order_pending', 'order_processing' ), true ) ) {
			$threshold = (int) ( Settings::section( 'events' )['high_value_threshold'] ?? 0 );
			$total     = \JaamStore\Wallet\Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
			$hv_pat    = is_array( $patterns['admin_high_value'] ?? null ) ? $patterns['admin_high_value'] : array();
			if ( $threshold > 0 && $total >= $threshold && ! empty( $hv_pat['admin_enabled'] ) && '1' !== (string) $order->get_meta( '_jaam_sms_hv_sent' ) ) {
				if ( self::send_to_admins( 'admin_high_value', $ctx, 'order', $order->get_id() ) ) {
					$order->update_meta_data( '_jaam_sms_hv_sent', '1' );
					$sent_any = true;
				}
			}
		}

		if ( $sent_any ) {
			$order->update_meta_data( $dedupe_key, '1' );
			$order->save_meta_data();
		}
	}

	/** Send postal tracking SMS to customer when admin saves a new tracking code. */
	public static function on_postal_saved( \WC_Order $order, string $code, string $carrier, bool $visible ): void {
		if ( ! $visible || '' === $code || ! Settings::gateway_ready() ) {
			return;
		}
		$pat = Settings::section( 'patterns' )['order_shipped'] ?? array();
		if ( empty( $pat['customer_enabled'] ) || '' === $order->get_billing_phone() ) {
			return;
		}
		$ctx                   = self::order_context( $order );
		$carriers              = Orders::postal_carriers();
		$ctx['postal_code']    = $code;
		$ctx['postal_carrier'] = (string) ( $carriers[ $carrier ] ?? $carrier );
		Dispatcher::send_event(
			'order_shipped',
			$order->get_billing_phone(),
			$ctx,
			array(
				'ref_type' => 'order',
				'ref_id'   => $order->get_id(),
			)
		);
	}

	/**
	 * Send SMS when a customer-visible note is added to an order.
	 *
	 * @param array<string,mixed> $payload WooCommerce customer note hook payload.
	 */
	public static function on_customer_note( array $payload ): void {
		if ( ! Settings::gateway_ready() ) {
			return;
		}
		$pat = Settings::section( 'patterns' )['order_note'] ?? array();
		if ( empty( $pat['customer_enabled'] ) ) {
			return;
		}
		$order_id = absint( $payload['order_id'] ?? 0 );
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : null;
		if ( ! ( $order instanceof \WC_Order ) || TopUp::is_topup_order( $order ) || '' === $order->get_billing_phone() ) {
			return;
		}
		$ctx         = self::order_context( $order );
		$ctx['note'] = mb_substr( wp_strip_all_tags( (string) ( $payload['customer_note'] ?? '' ) ), 0, 180 );
		Dispatcher::send_event(
			'order_note',
			$order->get_billing_phone(),
			$ctx,
			array(
				'ref_type' => 'order',
				'ref_id'   => $order->get_id(),
			)
		);
	}

	/** Alert configured store admins when a product drops to low stock. */
	public static function on_low_stock( mixed $product ): void {
		if ( ! Settings::gateway_ready() || ! ( $product instanceof \WC_Product ) ) {
			return;
		}
		$pat = Settings::section( 'patterns' )['admin_low_stock'] ?? array();
		if ( empty( $pat['admin_enabled'] ) ) {
			return;
		}
		self::send_to_admins(
			'admin_low_stock',
			array(
				'product_title' => $product->get_name(),
				'stock_qty'     => (string) ( $product->get_stock_quantity() ?? 0 ),
			),
			'product',
			$product->get_id()
		);
	}

	/**
	 * Send customer/admin SMS for JaamStore Wallet events.
	 *
	 * @param array<string,mixed> $ctx Event context emitted by Wallet\Notifications.
	 */
	public static function on_wallet_notify( string $event, array $ctx ): void {
		if ( ! Settings::gateway_ready() ) {
			return;
		}
		$map = array(
			'topup_completed'   => 'wallet_topup',
			'transfer_approved' => 'wallet_transfer_approved',
			'transfer_rejected' => 'wallet_transfer_rejected',
			'admin_adjust'      => 'wallet_adjust',
		);
		if ( ! isset( $map[ $event ] ) ) {
			return;
		}
		$sms_event = $map[ $event ];
		$pat       = Settings::section( 'patterns' )[ $sms_event ] ?? array();
		if ( empty( $pat['customer_enabled'] ) && empty( $pat['admin_enabled'] ) ) {
			return;
		}
		$transfer = is_array( $ctx['transfer'] ?? null ) ? $ctx['transfer'] : array();
		$user_id  = absint( $ctx['user_id'] ?? ( $transfer['user_id'] ?? 0 ) );
		$amount   = absint( $ctx['amount'] ?? ( $transfer['approved_amount'] ?? ( $transfer['amount'] ?? 0 ) ) );
		$balance  = absint( $ctx['balance_after'] ?? 0 );
		$note     = isset( $transfer['review_note'] ) ? (string) $transfer['review_note'] : ( isset( $ctx['note'] ) ? (string) $ctx['note'] : '' );
		$payload  = array(
			'amount'        => number_format( $amount, 0, '', ',' ),
			'balance_after' => number_format( $balance, 0, '', ',' ),
			'note'          => mb_substr( $note, 0, 120 ),
		);
		if ( ! empty( $pat['customer_enabled'] ) && $user_id > 0 ) {
			$phone = (string) get_user_meta( $user_id, 'billing_phone', true );
			if ( '' !== $phone ) {
				Dispatcher::send_event(
					$sms_event,
					$phone,
					$payload,
					array(
						'ref_type' => 'wallet',
						'ref_id'   => $user_id,
					)
				);
			}
		}
		if ( ! empty( $pat['admin_enabled'] ) ) {
			self::send_to_admins( $sms_event, $payload, 'wallet', $user_id );
		}
	}

	/**
	 * Build standard template variable context for a WooCommerce order.
	 *
	 * @return array<string,scalar>
	 */
	private static function order_context( \WC_Order $order ): array {
		$code  = (string) $order->get_meta( Orders::META );
		$first = trim( $order->get_billing_first_name() );
		$full  = trim( $first . ' ' . $order->get_billing_last_name() );
		return array(
			'first_name'   => '' !== $first ? $first : __( 'مشتری', 'jaamstore' ),
			'full_name'    => '' !== $full ? $full : __( 'مشتری', 'jaamstore' ),
			'order_code'   => '' !== $code ? $code : (string) $order->get_order_number(),
			'order_id'     => (string) $order->get_id(),
			'order_total'  => number_format( \JaamStore\Wallet\Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() ), 0, '', ',' ),
			'order_status' => wc_get_order_status_name( $order->get_status() ),
		);
	}

	/**
	 * Loop over each admin mobile number (IPPanel Edge pattern sends strictly 1 recipient per call).
	 *
	 * @param array<string,scalar> $ctx Context variables.
	 */
	private static function send_to_admins( string $event, array $ctx, string $ref_type, int $ref_id ): bool {
		$raw  = (string) ( Settings::section( 'events' )['admin_mobiles'] ?? '' );
		$sent = false;
		foreach ( Phone::parse_mobiles( $raw ) as $admin_phone ) {
			Dispatcher::send_event(
				$event,
				$admin_phone,
				$ctx,
				array(
					'ref_type' => $ref_type . '_admin',
					'ref_id'   => $ref_id,
				)
			);
			$sent = true;
		}
		return $sent;
	}
}
