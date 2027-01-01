<?php
declare(strict_types=1);
namespace JaamStore\Commerce;
use JaamStore\Catalog\{Normalizer, ProductAdapter};

/** Create and track customer orders through WooCommerce CRUD. */
final class Orders {

	public const META                = '_jaam_tracking';
	public const CODEMELI_META       = '_billing__codemeli';
	public const CODEMELI_USER_META  = 'billing__codemeli';
	public const POSTAL_META         = '_jaam_postal_tracking';
	public const POSTAL_CARRIER_META = '_jaam_postal_carrier';
	public const POSTAL_VISIBLE_META = '_jaam_postal_visible';
	/** Register the hooks and filters for this service. */
	public static function register(): void {
		add_action( 'jaam_order_unlock', array( self::class, 'unlock' ), 10, 2 );
		add_filter( 'woocommerce_billing_fields', array( self::class, 'billing_fields' ) );
		add_filter( 'woocommerce_checkout_get_value', array( self::class, 'checkout_prefill_value' ), 10, 2 );
		add_filter( 'woocommerce_checkout_posted_data', array( self::class, 'normalize_checkout_posted_data' ) );
		add_filter( 'rest_pre_dispatch', array( self::class, 'guard_store_api_checkout' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'guard_store_api_order' ) );
		add_action( 'woocommerce_check_cart_items', array( self::class, 'validate_cart_items' ) );
		add_action( 'woocommerce_checkout_process', array( self::class, 'validate_wc_codemeli' ) );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate_wc_checkout' ), 20, 2 );
		add_action( 'woocommerce_before_pay_action', array( self::class, 'validate_order_pay' ) );
		add_action( 'woocommerce_after_save_address_validation', array( self::class, 'validate_address_codemeli' ), 10, 4 );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'attach_wc_order_codemeli' ), 10, 2 );
		add_action( 'woocommerce_checkout_update_customer', array( self::class, 'save_wc_customer_codemeli' ), 10, 2 );
		add_action( 'woocommerce_customer_save_address', array( self::class, 'save_address_codemeli' ), 10, 2 );
		add_filter( 'woocommerce_thankyou_order_received_text', array( self::class, 'thankyou_received_text' ), 10, 2 );
		add_filter( 'woocommerce_account_orders_columns', array( self::class, 'account_orders_columns' ) );
		add_action( 'woocommerce_my_account_my_orders_column_jaam-postal-tracking', array( self::class, 'render_account_orders_postal_column' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'render_order_postal_card' ), 8 );
		add_action( 'woocommerce_order_details_after_customer_details', array( self::class, 'render_order_buyer_meta' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( self::class, 'render_admin_order_buyer_meta' ) );
		add_action( 'woocommerce_email_customer_details', array( self::class, 'render_email_buyer_meta' ), 25, 4 );
		add_filter( 'woocommerce_registration_redirect', array( self::class, 'registration_redirect' ) );
		add_action(
			'init',
			static function () {
				register_post_status(
					'wc-jaam-call',
					array(
						'label'                     => __( 'در انتظار تماس و تأیید', 'jaamstore' ),
						'public'                    => true,
						'show_in_admin_all_list'    => true,
						'show_in_admin_status_list' => true,
						/* translators: %s: Number of orders awaiting contact. */
						'label_count'               => _n_noop( 'در انتظار تماس (%s)', 'در انتظار تماس (%s)', 'jaamstore' ),
					)
				);
			}
		);
		add_filter(
			'wc_order_statuses',
			static fn( $statuses ) => $statuses + array( 'wc-jaam-call' => __( 'در انتظار تماس و تأیید', 'jaamstore' ) ),
		);
		add_filter(
			'woocommerce_account_menu_items',
			static function ( array $items ): array {
				$orders = jaam_settings( 'orders' );
				if ( empty( $orders['account_downloads'] ) ) {
					unset( $items['downloads'] );
				}
				if ( isset( $items['customer-logout'] ) ) {
					$items['customer-logout'] = __( 'خروج از حساب', 'jaamstore' );
				}
				return $items;
			},
			20
		);
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'jaamstore/v1',
					'/orders',
					array(
						'methods'             => 'GET,POST',
						'callback'            => array( self::class, 'handle' ),
						'permission_callback' => array( Sessions::class, 'permit' ),
					)
				);
			}
		);
		add_action(
			'woocommerce_payment_complete',
			static function ( $id ) {
				$order = wc_get_order( $id );
				if ( $order instanceof \WC_Order && ! \JaamStore\Wallet\TopUp::is_topup_order( $order ) ) {
					self::code( $order );
				}
			}
		);
		add_action(
			'woocommerce_thankyou',
			static function ( $id ) {
				$order = wc_get_order( $id );
				$key   = \JaamStore\PublicQuery::values()['key'] ?? '';
				if ( $order instanceof \WC_Order && ! \JaamStore\Wallet\TopUp::is_topup_order( $order ) && '' !== $key && $order->is_paid() && $order->key_is_valid( $key ) ) {
					$tracking_code = self::code( $order );
					printf(
						'<div class="code-box"><span>%s</span><bdi dir="ltr">%s</bdi><button type="button" data-copy-code="%s">%s</button></div>',
						esc_html__( 'کد پیگیری:', 'jaamstore' ),
						esc_html( $tracking_code ),
						esc_attr( $tracking_code ),
						esc_html( jaam_label( 'customer', 'copy' ) )
					);
				}
			}
		);
		add_action( 'woocommerce_thankyou', array( self::class, 'render_thankyou_actions' ), 20 );
	}
	/** Issue an order tracking code or reuse the existing one. */
	public static function code( \WC_Order $order ): string {
		$code = $order->get_meta( self::META );
		if ( ! $code ) {
			$code = 'JM' . $order->get_id() . strtoupper( bin2hex( random_bytes( 6 ) ) );
			$order->update_meta_data( self::META, $code );
			$order->save_meta_data();
		}
		return (string) $code;
	}
	private static function phone( string $value ): string {
		return preg_replace(
			'/^(?:\+98|0098)/',
			'0',
			preg_replace( '/[\s()-]/', '', Normalizer::latin( $value ) ),
		);
	}
	/** Normalize an Iranian national ID string to ASCII digits only. */
	public static function normalize_national_code( string $value ): string {
		return (string) preg_replace( '/[\s-]+/', '', Normalizer::latin( trim( $value ) ) );
	}
	/** Validate an Iranian 10-digit national ID using the mod-11 check digit. */
	public static function valid_national_code( string $value ): bool {
		$code = self::normalize_national_code( $value );
		if ( ! preg_match( '/^\d{10}$/D', $code ) || preg_match( '/^(\d)\1{9}$/D', $code ) ) {
			return false;
		}
		$sum = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += ( (int) $code[ $i ] ) * ( 10 - $i );
		}
		$rem   = $sum % 11;
		$check = (int) $code[9];
		return ( $rem < 2 && $check === $rem ) || ( $rem >= 2 && 11 - $rem === $check );
	}
	/**
	 * Read pre-filled WooCommerce billing/delivery values and Iranian national ID for a user.
	 *
	 * @return array<string,string>
	 */
	public static function customer_profile( int $user_id ): array {
		$base_country = (string) WC()->countries->get_base_country();
		$base_state   = (string) WC()->countries->get_base_state();
		$profile      = array(
			'first_name'    => '',
			'last_name'     => '',
			'national_code' => '',
			'mobile'        => '',
			'email'         => '',
			'company'       => '',
			'country'       => '' !== $base_country ? $base_country : 'IR',
			'state'         => '' !== $base_state ? $base_state : 'ESF',
			'city'          => '',
			'postcode'      => '',
			'address_1'     => '',
			'address_2'     => '',
		);
		if ( $user_id <= 0 ) {
			return $profile;
		}
		$user = get_userdata( $user_id );
		if ( class_exists( '\WC_Customer' ) ) {
			$customer                 = new \WC_Customer( $user_id );
			$profile['first_name']    = trim( (string) ( $customer->get_billing_first_name() ? $customer->get_billing_first_name() : ( $user ? $user->first_name : '' ) ) );
			$profile['last_name']     = trim( (string) ( $customer->get_billing_last_name() ? $customer->get_billing_last_name() : ( $user ? $user->last_name : '' ) ) );
			$profile['company']       = trim( (string) $customer->get_billing_company() );
			$profile['country']       = trim( (string) ( $customer->get_billing_country() ? $customer->get_billing_country() : $profile['country'] ) );
			$profile['state']         = trim( (string) ( $customer->get_billing_state() ? $customer->get_billing_state() : ( 'IR' === $profile['country'] ? $profile['state'] : '' ) ) );
			$profile['city']          = trim( (string) $customer->get_billing_city() );
			$profile['postcode']      = trim( (string) $customer->get_billing_postcode() );
			$profile['address_1']     = trim( (string) $customer->get_billing_address_1() );
			$profile['address_2']     = trim( (string) $customer->get_billing_address_2() );
			$profile['mobile']        = trim( (string) $customer->get_billing_phone() );
			$profile['email']         = trim( (string) ( $customer->get_billing_email() ? $customer->get_billing_email() : ( $user ? $user->user_email : '' ) ) );
			$profile['national_code'] = self::normalize_national_code( (string) $customer->get_meta( self::CODEMELI_USER_META ) );
		}
		if ( '' === $profile['national_code'] ) {
			$profile['national_code'] = self::normalize_national_code( (string) get_user_meta( $user_id, self::CODEMELI_USER_META, true ) );
		}
		if ( '' === $profile['mobile'] ) {
			foreach ( array( 'mobits_mobile_number', 'mobits_mobile' ) as $meta_key ) {
				$fallback_mobile = self::phone( (string) get_user_meta( $user_id, $meta_key, true ) );
				if ( '' !== $fallback_mobile ) {
					$profile['mobile'] = $fallback_mobile;
					break;
				}
			}
		}
		return $profile;
	}
	/**
	 * Add Iranian national ID to WooCommerce native billing checkout and My Account address forms.
	 *
	 * @param array<string,array<string,mixed>> $fields
	 * @return array<string,array<string,mixed>>
	 */
	public static function billing_fields( array $fields ): array {
		$fields[ self::CODEMELI_USER_META ] = array(
			'label'       => __( 'کد ملی', 'jaamstore' ),
			'placeholder' => __( 'کد ملی ۱۰ رقمی', 'jaamstore' ),
			'required'    => true,
			'type'        => 'text',
			'class'       => array( 'form-row-wide' ),
			'priority'    => 25,
			'maxlength'   => 10,
			'clear'       => true,
			'input_class' => array( 'ltr-input' ),
		);
		return $fields;
	}
	/** Pre-fill national ID and fallback mobile number on native WooCommerce checkout. */
	public static function checkout_prefill_value( mixed $value, string $input ): mixed {
		if ( ! is_user_logged_in() || ( null !== $value && '' !== $value ) ) {
			return $value;
		}
		$uid = get_current_user_id();
		if ( self::CODEMELI_USER_META === $input ) {
			$code = self::normalize_national_code( (string) get_user_meta( $uid, self::CODEMELI_USER_META, true ) );
			return '' !== $code ? $code : $value;
		}
		if ( 'billing_phone' === $input ) {
			foreach ( array( 'mobits_mobile_number', 'mobits_mobile' ) as $meta_key ) {
				$mobile = self::phone( (string) get_user_meta( $uid, $meta_key, true ) );
				if ( '' !== $mobile ) {
					return $mobile;
				}
			}
		}
		return $value;
	}
	/**
	 * Normalize Persian/Arabic digits in WooCommerce checkout fields before validation.
	 *
	 * @param array<string,mixed> $data
	 * @return array<string,mixed>
	 */
	public static function normalize_checkout_posted_data( array $data ): array {
		if ( isset( $data[ self::CODEMELI_USER_META ] ) && is_scalar( $data[ self::CODEMELI_USER_META ] ) ) {
			$data[ self::CODEMELI_USER_META ] = self::normalize_national_code( (string) $data[ self::CODEMELI_USER_META ] );
		}
		if ( isset( $data['billing_phone'] ) && is_scalar( $data['billing_phone'] ) ) {
			$data['billing_phone'] = self::phone( (string) $data['billing_phone'] );
		}
		foreach ( array( 'billing_postcode', 'shipping_postcode' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
				$data[ $key ] = (string) preg_replace( '/[\s-]+/', '', Normalizer::latin( trim( (string) $data[ $key ] ) ) );
			}
		}
		return $data;
	}
	/** Check purchasable stock accounting for pending-order reservations. */
	public static function available_stock_ok( \WC_Product $product, int $needed_qty, int $exclude_order_id = 0 ): bool {
		if ( $needed_qty < 1 || ! $product->has_enough_stock( $needed_qty ) ) {
			return false;
		}
		if ( $product->managing_stock() && ! $product->backorders_allowed() ) {
			$stock = (int) $product->get_stock_quantity();
			$held  = function_exists( 'wc_get_held_stock_quantity' ) ? (int) wc_get_held_stock_quantity( $product, $exclude_order_id ) : 0;
			return ( $stock - $held ) >= $needed_qty;
		}
		return true;
	}
	/** Block direct WooCommerce Store API checkout submissions that bypass classic checkout guards. */
	public static function guard_store_api_checkout( mixed $result, \WP_REST_Server $server, \WP_REST_Request $request ): mixed {
		if ( null !== $result ) {
			return $result;
		}
		$route  = $request->get_route();
		$method = strtoupper( $request->get_method() );
		if ( ! in_array( $method, array( 'POST', 'PUT' ), true ) || 1 !== preg_match( '#^/wc/store(?:/v\d+)?/checkout(?:/\d+)?$#', $route ) ) {
			return $result;
		}
		if ( 'online' !== jaam_settings( 'orders' )['mode'] ) {
			return Sessions::error( __( 'ثبت سفارش آنلاین در حال حاضر غیرفعال است.', 'jaamstore' ), 409 );
		}
		if ( ! is_user_logged_in() ) {
			return Sessions::error( __( 'برای ثبت سفارش ابتدا وارد حساب کاربری شوید.', 'jaamstore' ), 401 );
		}
		return Sessions::error( __( 'برای تکمیل سفارش از صفحه پرداخت فروشگاه استفاده کنید.', 'jaamstore' ), 403 );
	}
	/** Defense-in-depth guard for orders processed via WooCommerce Store API. */
	public static function guard_store_api_order( \WC_Order $order ): void {
		if ( 'online' !== jaam_settings( 'orders' )['mode'] ) {
			throw new \Exception( esc_html__( 'ثبت سفارش آنلاین در حال حاضر غیرفعال است.', 'jaamstore' ) );
		}
		if ( ! is_user_logged_in() ) {
			throw new \Exception( esc_html__( 'برای ثبت سفارش ابتدا وارد حساب کاربری شوید.', 'jaamstore' ) );
		}
		if ( (float) $order->get_total() <= 0 || ! $order->needs_payment() ) {
			throw new \Exception( esc_html__( 'مبلغ سفارش باید بیشتر از صفر باشد و از طریق درگاه پرداخت تسویه شود.', 'jaamstore' ) );
		}
		if ( ! self::valid_national_code( (string) $order->get_meta( self::CODEMELI_META ) ) ) {
			throw new \Exception( esc_html__( 'کد ملی ۱۰ رقمی معتبر وارد کنید.', 'jaamstore' ) );
		}
	}
	/** Re-validate live cart item orderability, limits, and held stock on cart and checkout. */
	public static function validate_cart_items(): void {
		$cart = Sessions::cart();
		if ( ! $cart || $cart->is_empty() ) {
			return;
		}
		$totals   = array();
		$products = array();
		foreach ( $cart->get_cart() as $line ) {
			$target_id = (int) ( \JaamStore\Meta::populated( $line['variation_id'] ) ?? $line['product_id'] );
			$qty       = (int) ( $line['quantity'] ?? 0 );
			$product   = Sessions::product( $target_id );
			if ( ! $product || ! ProductAdapter::offer( $product )['canOrder'] ) {
				$fallback_name = $product ? $product->get_name() : __( 'انتخاب‌شده', 'jaamstore' );
				/* translators: %s: product name */
				wc_add_notice( sprintf( __( 'کالای «%s» در حال حاضر قابل خرید نیست. لطفاً آن را از سبد خرید حذف کنید.', 'jaamstore' ), $fallback_name ), 'error' );
				continue;
			}
			if ( $qty < 1 || $qty > 20 || ( $qty > 1 && $product->is_sold_individually() ) ) {
				/* translators: %s: product name */
				wc_add_notice( sprintf( __( 'تعداد انتخاب‌شده برای کالای «%s» مجاز نیست.', 'jaamstore' ), $product->get_name() ), 'error' );
				continue;
			}
			$stock_id            = $product->get_stock_managed_by_id();
			$totals[ $stock_id ] = ( $totals[ $stock_id ] ?? 0 ) + $qty;
			if ( ! isset( $products[ $stock_id ] ) ) {
				$products[ $stock_id ] = $product;
			}
		}
		foreach ( $totals as $stock_id => $needed ) {
			$product = $products[ $stock_id ];
			if ( ! self::available_stock_ok( $product, $needed ) ) {
				/* translators: %s: product name */
				wc_add_notice( sprintf( __( 'موجودی کالای «%s» کافی نیست.', 'jaamstore' ), $product->get_name() ), 'error' );
			}
		}
	}
	/** Validate mode lock, login requirement, and national ID submitted via classic WooCommerce checkout. */
	public static function validate_wc_codemeli(): void {
		if ( 'online' !== jaam_settings( 'orders' )['mode'] ) {
			wc_add_notice( __( 'ثبت سفارش آنلاین در حال حاضر غیرفعال است.', 'jaamstore' ), 'error' );
			return;
		}
		if ( ! is_user_logged_in() ) {
			wc_add_notice( __( 'برای ثبت سفارش ابتدا وارد حساب کاربری شوید.', 'jaamstore' ), 'error' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies checkout nonce before this hook.
		$raw = isset( $_POST[ self::CODEMELI_USER_META ] ) && is_scalar( $_POST[ self::CODEMELI_USER_META ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::CODEMELI_USER_META ] ) ) : '';
		if ( ! self::valid_national_code( $raw ) ) {
			wc_add_notice( __( 'کد ملی ۱۰ رقمی معتبر وارد کنید.', 'jaamstore' ), 'error' );
		}
	}
	/**
	 * Enforce Iranian phone/postcode, non-zero payable total, and valid enabled payment gateway.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function validate_wc_checkout( array $data, \WP_Error $errors ): void {
		if ( 'online' !== jaam_settings( 'orders' )['mode'] ) {
			return;
		}
		$country = strtoupper( trim( (string) ( $data['billing_country'] ?? '' ) ) );
		if ( '' === $country || 'IR' === $country ) {
			$mobile = self::phone( (string) ( $data['billing_phone'] ?? '' ) );
			if ( ! preg_match( '/^09[0-9]{9}$/D', $mobile ) ) {
				$errors->add( 'jaam_phone', __( 'شماره موبایل ۱۱ رقمی معتبر وارد کنید.', 'jaamstore' ) );
			}
			$postcode = (string) preg_replace( '/[\s-]+/', '', Normalizer::latin( trim( (string) ( $data['billing_postcode'] ?? '' ) ) ) );
			if ( ! preg_match( '/^\d{10}$/D', $postcode ) ) {
				$errors->add( 'jaam_postcode', __( 'کد پستی ۱۰ رقمی معتبر وارد کنید.', 'jaamstore' ) );
			}
		}
		$cart = Sessions::cart();
		if ( ! $cart || (float) $cart->get_total( 'edit' ) <= 0 || ! $cart->needs_payment() ) {
			$errors->add( 'jaam_payment_required', __( 'مبلغ سفارش باید بیشتر از صفر باشد و از طریق درگاه پرداخت تسویه شود.', 'jaamstore' ) );
			return;
		}
		$gateways = WC()->payment_gateways()->get_available_payment_gateways();
		$method   = is_scalar( $data['payment_method'] ?? null ) ? (string) $data['payment_method'] : '';
		if ( '' === $method || ! isset( $gateways[ $method ] ) ) {
			$errors->add( 'jaam_gateway', __( 'لطفاً یک روش پرداخت معتبر انتخاب کنید.', 'jaamstore' ) );
		}
	}
	/** Re-validate mode, login, payable total, and live stock before paying an existing order. */
	public static function validate_order_pay( \WC_Order $order ): void {
		$order_id = $order->get_id();
		$block    = static function ( string $message ) use ( $order_id ): void {
			wc_add_notice( $message, 'error' );
			add_filter(
				'woocommerce_order_needs_payment',
				static fn( $needs, $target ) => ( $target instanceof \WC_Order && $target->get_id() === $order_id ) ? false : $needs,
				99,
				2
			);
		};
		if ( \JaamStore\Wallet\TopUp::is_topup_order( $order ) ) {
			if ( ! \JaamStore\Wallet\Wallet::online_topup_enabled() ) {
				$block( __( 'شارژ آنلاین کیف پول در حال حاضر غیرفعال است.', 'jaamstore' ) );
				return;
			}
			if ( ! is_user_logged_in() || $order->get_customer_id() !== get_current_user_id() ) {
				$block( __( 'اجازه پرداخت این سفارش شارژ را ندارید.', 'jaamstore' ) );
				return;
			}
			$wallet = \JaamStore\Wallet\Ledger::wallet( get_current_user_id() );
			if ( 'frozen' === (string) ( $wallet['status'] ?? 'active' ) ) {
				$block( __( 'کیف پول شما مسدود است و امکان شارژ آنلاین وجود ندارد.', 'jaamstore' ) );
				return;
			}
			return;
		}
		if ( 'online' !== jaam_settings( 'orders' )['mode'] ) {
			$block( __( 'ثبت سفارش آنلاین در حال حاضر غیرفعال است.', 'jaamstore' ) );
			return;
		}
		if ( ! is_user_logged_in() ) {
			$block( __( 'برای تکمیل پرداخت ابتدا وارد حساب کاربری شوید.', 'jaamstore' ) );
			return;
		}
		if ( (float) $order->get_total() <= 0 || ! $order->needs_payment() ) {
			$block( __( 'سفارش بدون مبلغ قابل پرداخت امکان تکمیل ندارد.', 'jaamstore' ) );
			return;
		}
		if ( ! $order->get_data_store()->get_stock_reduced( $order_id ) ) {
			$totals   = array();
			$products = array();
			foreach ( $order->get_items() as $item ) {
				if ( ! ( $item instanceof \WC_Order_Item_Product ) ) {
					continue;
				}
				$target_id = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
				$product   = Sessions::product( (int) $target_id );
				$qty       = (int) $item->get_quantity();
				if ( ! $product || ! ProductAdapter::offer( $product )['canOrder'] ) {
					$name = $product ? $product->get_name() : $item->get_name();
					/* translators: %s: product name */
					$block( sprintf( __( 'کالای «%s» در حال حاضر قابل خرید نیست.', 'jaamstore' ), $name ) );
					return;
				}
				$stock_id              = $product->get_stock_managed_by_id();
				$totals[ $stock_id ]   = ( $totals[ $stock_id ] ?? 0 ) + $qty;
				$products[ $stock_id ] = $product;
			}
			foreach ( $totals as $stock_id => $needed ) {
				$product = $products[ $stock_id ];
				if ( ! self::available_stock_ok( $product, $needed, $order_id ) ) {
					/* translators: %s: product name */
					$block( sprintf( __( 'موجودی کالای «%s» کافی نیست.', 'jaamstore' ), $product->get_name() ) );
					return;
				}
			}
		}
	}
	/** Replace misleading success message on unpaid pending orders returning to order-received. */
	public static function thankyou_received_text( string $text, mixed $order ): string {
		if ( $order instanceof \WC_Order && \JaamStore\Wallet\TopUp::is_topup_order( $order ) ) {
			return $text;
		}
		if ( $order instanceof \WC_Order && $order->has_status( 'pending' ) && $order->needs_payment() ) {
			return __( 'سفارش شما ثبت شده اما هنوز پرداخت نشده است. برای نهایی شدن سفارش، پرداخت آنلاین را تکمیل کنید.', 'jaamstore' );
		}
		return $text;
	}
	/** Render convenient post-purchase navigation links (and unpaid pay CTA) on Thank-You page. */
	public static function render_thankyou_actions( mixed $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! ( $order instanceof \WC_Order ) || \JaamStore\Wallet\TopUp::is_topup_order( $order ) ) {
			return;
		}
		$key      = \JaamStore\PublicQuery::values()['key'] ?? '';
		$is_owner = is_user_logged_in() && $order->get_user_id() === get_current_user_id();
		$is_valid = ( '' !== $key && $order->key_is_valid( $key ) ) || $is_owner;
		if ( ! $is_valid ) {
			return;
		}
		$is_unpaid_pending = $order->has_status( 'pending' ) && $order->needs_payment();
		if ( $is_unpaid_pending ) :
			?>
			<div class="jaam-unpaid-banner" role="alert">
				<p><?php esc_html_e( 'سفارش شما تا زمانی که پرداخت در درگاه بانکی تکمیل نشود نهایی نخواهد شد.', 'jaamstore' ); ?></p>
				<a class="button yellow" href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>"><?php esc_html_e( 'تکمیل پرداخت آنلاین', 'jaamstore' ); ?></a>
			</div>
			<?php
		endif;
		?>
		<div class="jaam-thankyou-actions">
			<?php if ( $is_owner ) : ?>
				<a class="button <?php echo $is_unpaid_pending ? 'ghost-btn' : 'yellow'; ?>" href="<?php echo esc_url( $order->get_view_order_url() ); ?>"><?php esc_html_e( 'مشاهده جزئیات سفارش', 'jaamstore' ); ?></a>
			<?php endif; ?>
			<a class="button ghost-btn" href="<?php echo esc_url( \JaamStore\Navigation\MegaMenuResolver::route( 'tracing' ) ); ?>"><?php echo esc_html( jaam_label( 'customer', 'track' ) ); ?></a>
			<a class="button ghost-btn" href="<?php echo esc_url( \JaamStore\Navigation\MegaMenuResolver::route( 'shop' ) ); ?>"><?php esc_html_e( 'بازگشت به فروشگاه', 'jaamstore' ); ?></a>
		</div>
		<?php
	}
	/** Validate national ID, mobile, and postcode submitted via My Account → Edit billing address. */
	public static function validate_address_codemeli( int $user_id, string $load_address ): void {
		if ( 'billing' !== $load_address ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies edit-address nonce before this hook.
		$raw = isset( $_POST[ self::CODEMELI_USER_META ] ) && is_scalar( $_POST[ self::CODEMELI_USER_META ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::CODEMELI_USER_META ] ) ) : '';
		if ( ! self::valid_national_code( $raw ) ) {
			wc_add_notice( __( 'کد ملی ۱۰ رقمی معتبر وارد کنید.', 'jaamstore' ), 'error' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies edit-address nonce before this hook.
		$country = isset( $_POST['billing_country'] ) && is_scalar( $_POST['billing_country'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_POST['billing_country'] ) ) ) : '';
		if ( '' === $country || 'IR' === $country ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies edit-address nonce before this hook.
			$mobile = self::phone( isset( $_POST['billing_phone'] ) && is_scalar( $_POST['billing_phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['billing_phone'] ) ) : '' );
			if ( ! preg_match( '/^09[0-9]{9}$/D', $mobile ) ) {
				wc_add_notice( __( 'شماره موبایل ۱۱ رقمی معتبر وارد کنید.', 'jaamstore' ), 'error' );
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies edit-address nonce before this hook.
			$pc_raw   = isset( $_POST['billing_postcode'] ) && is_scalar( $_POST['billing_postcode'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['billing_postcode'] ) ) : '';
			$postcode = (string) preg_replace( '/[\s-]+/', '', Normalizer::latin( $pc_raw ) );
			if ( ! preg_match( '/^\d{10}$/D', $postcode ) ) {
				wc_add_notice( __( 'کد پستی ۱۰ رقمی معتبر وارد کنید.', 'jaamstore' ), 'error' );
			}
		}
	}
	/**
	 * Attach normalized national ID directly to the WooCommerce order object before save (HPOS & CPT safe).
	 *
	 * @param array<string,mixed> $data
	 */
	public static function attach_wc_order_codemeli( \WC_Order $order, array $data ): void {
		$raw = isset( $data[ self::CODEMELI_USER_META ] ) && is_scalar( $data[ self::CODEMELI_USER_META ] ) ? (string) $data[ self::CODEMELI_USER_META ] : '';
		if ( '' === $raw ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies checkout nonce before this hook.
			$raw = isset( $_POST[ self::CODEMELI_USER_META ] ) && is_scalar( $_POST[ self::CODEMELI_USER_META ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::CODEMELI_USER_META ] ) ) : '';
		}
		$code = self::normalize_national_code( $raw );
		if ( self::valid_national_code( $code ) ) {
			$order->update_meta_data( self::CODEMELI_META, $code );
		}
	}
	/** Persist normalized national ID on orders created via native WooCommerce checkout. */
	public static function save_wc_order_codemeli( int $order_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies checkout nonce before this hook.
		if ( ! isset( $_POST[ self::CODEMELI_USER_META ] ) || ! is_scalar( $_POST[ self::CODEMELI_USER_META ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies checkout nonce before this hook.
		$code = self::normalize_national_code( sanitize_text_field( wp_unslash( (string) $_POST[ self::CODEMELI_USER_META ] ) ) );
		if ( ! self::valid_national_code( $code ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			$order->update_meta_data( self::CODEMELI_META, $code );
			$order->save_meta_data();
		}
	}
	/**
	 * Persist normalized national ID on the customer profile during native checkout.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function save_wc_customer_codemeli( \WC_Customer $customer, array $data ): void {
		$raw = isset( $data[ self::CODEMELI_USER_META ] ) && is_scalar( $data[ self::CODEMELI_USER_META ] ) ? (string) $data[ self::CODEMELI_USER_META ] : '';
		if ( '' === $raw ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies checkout nonce before this hook.
			$raw = isset( $_POST[ self::CODEMELI_USER_META ] ) && is_scalar( $_POST[ self::CODEMELI_USER_META ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::CODEMELI_USER_META ] ) ) : '';
		}
		$code = self::normalize_national_code( $raw );
		if ( self::valid_national_code( $code ) ) {
			$customer->update_meta_data( self::CODEMELI_USER_META, $code );
		}
	}
	/** Persist normalized national ID, phone, and postcode when a user edits billing address in My Account. */
	public static function save_address_codemeli( int $user_id, string $load_address ): void {
		if ( 'billing' !== $load_address ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies edit-address nonce before this hook.
		$raw  = isset( $_POST[ self::CODEMELI_USER_META ] ) && is_scalar( $_POST[ self::CODEMELI_USER_META ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::CODEMELI_USER_META ] ) ) : '';
		$code = self::normalize_national_code( $raw );
		if ( self::valid_national_code( $code ) ) {
			update_user_meta( $user_id, self::CODEMELI_USER_META, $code );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies edit-address nonce before this hook.
		if ( isset( $_POST['billing_phone'] ) && is_scalar( $_POST['billing_phone'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies edit-address nonce before this hook.
			$mobile = self::phone( sanitize_text_field( wp_unslash( (string) $_POST['billing_phone'] ) ) );
			if ( '' !== $mobile ) {
				update_user_meta( $user_id, 'billing_phone', $mobile );
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies edit-address nonce before this hook.
		if ( isset( $_POST['billing_postcode'] ) && is_scalar( $_POST['billing_postcode'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies edit-address nonce before this hook.
			$postcode = (string) preg_replace( '/[\s-]+/', '', Normalizer::latin( sanitize_text_field( wp_unslash( (string) $_POST['billing_postcode'] ) ) ) );
			if ( '' !== $postcode ) {
				update_user_meta( $user_id, 'billing_postcode', $postcode );
			}
		}
	}
	/** Show buyer national ID and mobile on customer order details and thank-you screens. */
	public static function render_order_buyer_meta( \WC_Order $order ): void {
		if ( \JaamStore\Wallet\TopUp::is_topup_order( $order ) ) {
			return;
		}
		$code   = self::normalize_national_code( (string) $order->get_meta( self::CODEMELI_META ) );
		$mobile = self::phone( (string) $order->get_billing_phone() );
		if ( '' === $code && '' === $mobile ) {
			return;
		}
		?>
		<section class="jaam-order-buyer-meta" aria-label="<?php esc_attr_e( 'اطلاعات هویتی خریدار', 'jaamstore' ); ?>">
			<h3><?php esc_html_e( 'اطلاعات هویتی و تماس خریدار', 'jaamstore' ); ?></h3>
			<dl>
				<?php if ( '' !== $code ) : ?>
					<div><dt><?php esc_html_e( 'کد ملی خریدار', 'jaamstore' ); ?></dt><dd><bdi dir="ltr"><?php echo esc_html( Normalizer::fa( $code ) ); ?></bdi></dd></div>
				<?php endif; ?>
				<?php if ( '' !== $mobile ) : ?>
					<div><dt><?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?></dt><dd><bdi dir="ltr"><?php echo esc_html( Normalizer::fa( $mobile ) ); ?></bdi></dd></div>
				<?php endif; ?>
			</dl>
		</section>
		<?php
	}
	/** Show buyer national ID and mobile in WP-Admin order edit screen (CPT and HPOS). */
	public static function render_admin_order_buyer_meta( \WC_Order $order ): void {
		$code   = self::normalize_national_code( (string) $order->get_meta( self::CODEMELI_META ) );
		$mobile = self::phone( (string) $order->get_billing_phone() );
		if ( '' !== $code ) {
			printf(
				'<p><strong>%s:</strong> <bdi dir="ltr">%s</bdi></p>',
				esc_html__( 'کد ملی خریدار', 'jaamstore' ),
				esc_html( $code )
			);
		}
		if ( '' !== $mobile ) {
			printf(
				'<p><strong>%s:</strong> <a href="%s"><bdi dir="ltr">%s</bdi></a></p>',
				esc_html__( 'شماره موبایل', 'jaamstore' ),
				esc_url( 'tel:' . $mobile ),
				esc_html( $mobile )
			);
		}
	}
	/** Normalize a postal tracking code entered by staff (digits, whitespace, safe characters). */
	public static function normalize_postal_tracking( string $value ): string {
		$latin = trim( Normalizer::latin( $value ) );
		$clean = (string) preg_replace( '/[^A-Za-z0-9\-_]+/', '', $latin );
		return substr( $clean, 0, 64 );
	}
	/**
	 * Map supported shipping carriers to translated Persian labels.
	 *
	 * @return array<string,string>
	 */
	public static function postal_carriers(): array {
		return array(
			'post'    => __( 'پست پیشتاز', 'jaamstore' ),
			'tipax'   => __( 'تیپاکس', 'jaamstore' ),
			'mahex'   => __( 'ماهکس', 'jaamstore' ),
			'chapar'  => __( 'چاپار', 'jaamstore' ),
			'courier' => __( 'پیک اختصاصی', 'jaamstore' ),
			'other'   => __( 'سایر', 'jaamstore' ),
		);
	}
	/** Build an external shipment tracking URL from theme settings and tracking code. */
	public static function postal_tracking_link( string $code ): string {
		$base = trim( (string) ( jaam_settings( 'orders' )['postal_tracking_url'] ?? '' ) );
		if ( '' === $code || '' === $base ) {
			return '';
		}
		$suffix = ( str_contains( $base, '=' ) || str_ends_with( $base, '/' ) || str_ends_with( $base, '?' ) )
			? rawurlencode( $code )
			: '/' . rawurlencode( $code );
		return esc_url_raw( $base . $suffix, array( 'http', 'https' ) );
	}
	/**
	 * Resolve postal tracking details and effective customer visibility for an order.
	 *
	 * @return array{code:string,carrier:string,carrier_label:string,order_visible:bool,global_enabled:bool,visible:bool,url:string}
	 */
	public static function postal_tracking( \WC_Order $order ): array {
		$code           = self::normalize_postal_tracking( (string) $order->get_meta( self::POSTAL_META ) );
		$carriers       = self::postal_carriers();
		$raw_carrier    = trim( (string) $order->get_meta( self::POSTAL_CARRIER_META ) );
		$carrier        = isset( $carriers[ $raw_carrier ] ) ? $raw_carrier : 'post';
		$order_visible  = '0' !== (string) $order->get_meta( self::POSTAL_VISIBLE_META );
		$global_enabled = ! empty( jaam_settings( 'orders' )['show_postal_tracking'] );
		$visible        = '' !== $code && $global_enabled && $order_visible;
		return array(
			'code'           => $code,
			'carrier'        => $carrier,
			'carrier_label'  => $carriers[ $carrier ],
			'order_visible'  => $order_visible,
			'global_enabled' => $global_enabled,
			'visible'        => $visible,
			'url'            => self::postal_tracking_link( $code ),
		);
	}
	/**
	 * Add a postal tracking column to the My Account orders table when globally enabled.
	 *
	 * @param array<string,string> $columns
	 * @return array<string,string>
	 */
	public static function account_orders_columns( array $columns ): array {
		if ( empty( jaam_settings( 'orders' )['show_postal_tracking'] ) ) {
			return $columns;
		}
		$result = array();
		$added  = false;
		foreach ( $columns as $key => $label ) {
			if ( 'order-actions' === $key ) {
				$result['jaam-postal-tracking'] = __( 'کد پیگیری پستی', 'jaamstore' );
				$added                          = true;
			}
			$result[ $key ] = $label;
		}
		if ( ! $added ) {
			$result['jaam-postal-tracking'] = __( 'کد پیگیری پستی', 'jaamstore' );
		}
		return $result;
	}
	/** Render the postal tracking cell inside My Account → Orders. */
	public static function render_account_orders_postal_column( \WC_Order $order ): void {
		$info = self::postal_tracking( $order );
		if ( ! $info['visible'] ) {
			echo '<span class="jaam-postal-empty">—</span>';
			return;
		}
		echo '<div class="jaam-postal-cell">';
		echo '<bdi dir="ltr">' . esc_html( $info['code'] ) . '</bdi>';
		echo '<div class="jaam-postal-cell-actions">';
		printf(
			'<button type="button" class="jaam-postal-copy" data-copy-code="%s">%s</button>',
			esc_attr( $info['code'] ),
			esc_html( jaam_label( 'customer', 'copy' ) )
		);
		if ( '' !== $info['url'] ) {
			printf(
				'<a class="jaam-postal-track" href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( $info['url'] ),
				esc_html__( 'رهگیری', 'jaamstore' )
			);
		}
		echo '</div></div>';
	}
	/** Render the postal tracking card on customer order details and thank-you screens. */
	public static function render_order_postal_card( \WC_Order $order ): void {
		$info = self::postal_tracking( $order );
		if ( ! $info['visible'] ) {
			return;
		}
		?>
		<section class="jaam-postal-card" aria-label="<?php esc_attr_e( 'کد پیگیری پستی مرسوله', 'jaamstore' ); ?>">
			<div class="jaam-postal-card-head">
				<span class="jaam-postal-card-icon"><?php echo wp_kses( \JaamStore\UI\Icons::get( 'truck', 20 ), \JaamStore\UI\Icons::allowed() ); ?></span>
				<div>
					<h3><?php esc_html_e( 'کد پیگیری پستی مرسوله', 'jaamstore' ); ?></h3>
					<small><?php echo esc_html( $info['carrier_label'] ); ?></small>
				</div>
			</div>
			<div class="jaam-postal-card-body">
				<bdi class="jaam-postal-code" dir="ltr"><?php echo esc_html( $info['code'] ); ?></bdi>
				<div class="jaam-postal-card-actions">
					<button type="button" class="button ghost-btn" data-copy-code="<?php echo esc_attr( $info['code'] ); ?>"><?php echo esc_html( jaam_label( 'customer', 'copy' ) ); ?></button>
					<?php if ( '' !== $info['url'] ) : ?>
						<a class="button yellow" href="<?php echo esc_url( $info['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'رهگیری در سامانه پست', 'jaamstore' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</section>
		<?php
	}
	/** Include buyer national ID, mobile, and visible postal tracking in WooCommerce order emails. */
	public static function render_email_buyer_meta( \WC_Order $order, bool $sent_to_admin = false, bool $plain_text = false ): void {
		unset( $sent_to_admin );
		$code   = self::normalize_national_code( (string) $order->get_meta( self::CODEMELI_META ) );
		$mobile = self::phone( (string) $order->get_billing_phone() );
		$postal = self::postal_tracking( $order );
		if ( '' === $code && '' === $mobile && ! $postal['visible'] ) {
			return;
		}
		if ( $plain_text ) {
			if ( '' !== $code ) {
				echo esc_html__( 'کد ملی خریدار', 'jaamstore' ) . ': ' . esc_html( $code ) . "\n";
			}
			if ( '' !== $mobile ) {
				echo esc_html__( 'شماره موبایل', 'jaamstore' ) . ': ' . esc_html( $mobile ) . "\n";
			}
			if ( $postal['visible'] ) {
				echo esc_html__( 'کد پیگیری پستی', 'jaamstore' ) . ' (' . esc_html( $postal['carrier_label'] ) . '): ' . esc_html( $postal['code'] ) . "\n";
				if ( '' !== $postal['url'] ) {
					echo esc_url_raw( $postal['url'] ) . "\n";
				}
			}
			return;
		}
		echo '<div style="margin:12px 0;padding:10px 14px;border:1px solid #e5e8ef;border-radius:8px;background:#f8f9fb;">';
		if ( '' !== $code ) {
			printf( '<p style="margin:0 0 4px;"><strong>%s:</strong> <span dir="ltr">%s</span></p>', esc_html__( 'کد ملی خریدار', 'jaamstore' ), esc_html( $code ) );
		}
		if ( '' !== $mobile ) {
			printf( '<p style="margin:0 0 4px;"><strong>%s:</strong> <span dir="ltr">%s</span></p>', esc_html__( 'شماره موبایل', 'jaamstore' ), esc_html( $mobile ) );
		}
		if ( $postal['visible'] ) {
			printf(
				'<p style="margin:4px 0 0;"><strong>%s (%s):</strong> <span dir="ltr">%s</span>%s</p>',
				esc_html__( 'کد پیگیری پستی', 'jaamstore' ),
				esc_html( $postal['carrier_label'] ),
				esc_html( $postal['code'] ),
				'' !== $postal['url'] ? ' — <a href="' . esc_url( $postal['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'رهگیری مرسوله', 'jaamstore' ) . '</a>' : ''
			);
		}
		echo '</div>';
	}
	/** Honor safe local redirect after inline registration on the checkout login gate. */
	public static function registration_redirect( string $redirect ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies registration nonce before this filter.
		$raw_redirect = ! empty( $_POST['redirect'] ) && is_scalar( $_POST['redirect'] ) ? esc_url_raw( wp_unslash( (string) $_POST['redirect'] ) ) : '';
		if ( '' !== $raw_redirect ) {
			$target = wp_validate_redirect( $raw_redirect, '' );
			if ( '' !== $target ) {
				return $target;
			}
		}
		return $redirect;
	}
	/**
	 * Build the customer-facing order status payload.
	 *
	 * @return array<string,mixed>
	 */
	public static function summary( \WC_Order $order ): array {
		$date    = $order->get_date_created();
		$postal  = self::postal_tracking( $order );
		$payload = array(
			'code'        => \JaamStore\Meta::populated( $order->get_meta( self::META ) ) ?? (string) $order->get_id(),
			'status'      => wc_get_order_status_name( $order->get_status() ),
			'date'        => $date ? $date->getTimestamp() : 0,
			'date_jalali' => $date ? PersianDate::format_order_date( $date, 'j F Y' ) : '',
			'total'       => \JaamStore\Wallet\Wallet::toman_from_wc( (float) $order->get_total(), $order->get_currency() ),
		);
		if ( $postal['visible'] ) {
			$payload['postal_code']    = $postal['code'];
			$payload['postal_carrier'] = $postal['carrier_label'];
			$payload['postal_url']     = $postal['url'];
		}
		return $payload;
	}
	// A delayed Cron event must never release a later request's lease.
	/** Release a matching order lease without deleting its successor. */
	public static function unlock( string $key, string $owner = '' ): void {
		global $wpdb;
		if ( ! preg_match( '/^jaam_submit_[a-f0-9]{32}$/D', $key ) ) {
			return;
		}
		if ( '' === $owner ) {
			// Events scheduled before the upgrade carry only the timestamp option.
			$owner = (string) get_option( $key, '' );
			if ( ! ctype_digit( $owner ) || (int) $owner > time() - MINUTE_IN_SECONDS ) {
				return;
			}
		}
		$wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => $key,
				'option_value' => $owner,
			)
		);
		wp_cache_delete( $key, 'options' );
	}

	private static function claim( string $key, string $owner ): bool {
		global $wpdb;
		// Recover on the next request even if the site's Cron runner was disabled.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name=%s AND SUBSTR(option_value,1,10) <= %s",
				$key,
				(string) ( time() - MINUTE_IN_SECONDS ),
			)
		);
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",
				$key,
				$owner,
			)
		);
		wp_cache_delete( $key, 'options' );
		return 1 === $inserted;
	}

	/** Validate and process an order submission or tracking request. */
	public static function handle( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post     = $request->get_method() === 'POST';
		$limit    = 'jaam_rate_' . md5( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ) . ( $post ? 'write' : 'read' ) );
		$attempts = (int) get_transient( $limit );
		if ( $attempts >= ( $post ? 10 : 30 ) ) {
			return Sessions::error( __( 'کمی بعد دوباره تلاش کنید', 'jaamstore' ), 429 );
		}
		set_transient( $limit, $attempts + 1, MINUTE_IN_SECONDS );
		if ( $post && ! is_user_logged_in() ) {
			return Sessions::error( __( 'برای ثبت سفارش ابتدا وارد حساب کاربری شوید.', 'jaamstore' ), 401 );
		}
		$input  = $post ? $request->get_json_params() : $request->get_query_params();
		$mobile = self::phone(
			\JaamStore\Meta::text( $input['mobile'] ?? $request->get_header( 'X-Jaam-Mobile' ) ),
		);
		if ( ! preg_match( '/^09[0-9]{9}$/D', $mobile ) ) {
			return Sessions::error( __( 'شماره موبایل معتبر نیست', 'jaamstore' ) );
		}
		if ( ! $post ) {
			$code  = strtoupper( trim( Normalizer::latin( \JaamStore\Meta::text( $input['code'] ?? '' ) ) ) );
			$id    = preg_match( '/^JM(\d{1,18})[A-F0-9]{12}$/D', $code, $m )
				? (int) $m[1]
				: ( ctype_digit( $code )
					? (int) $code
					: 0 );
			$order = $id ? wc_get_order( $id ) : false;
			if (
				! ( $order instanceof \WC_Order ) ||
				\JaamStore\Wallet\TopUp::is_topup_order( $order ) ||
				( $code !== (string) $id && ! hash_equals( (string) $order->get_meta( self::META ), $code ) ) ||
				! hash_equals( self::phone( $order->get_billing_phone() ), $mobile )
			) {
				return Sessions::error( __( 'سفارش یافت نشد', 'jaamstore' ), 404 );
			}
			return new \WP_REST_Response(
				self::summary( $order ),
				200,
				array(
					'Cache-Control' => 'private, no-store',
				)
			);
		}
		if ( 'inquiry' !== jaam_settings( 'orders' )['mode'] ) {
			return Sessions::error( __( 'از درگاه فروشگاه استفاده کنید', 'jaamstore' ), 409 );
		}
		$first_name    = sanitize_text_field( \JaamStore\Meta::text( $input['first_name'] ?? '' ) );
		$last_name     = sanitize_text_field( \JaamStore\Meta::text( $input['last_name'] ?? '' ) );
		$national_code = self::normalize_national_code( \JaamStore\Meta::text( $input['national_code'] ?? '' ) );
		$email_raw     = trim( \JaamStore\Meta::text( $input['email'] ?? '' ) );
		$email         = '' !== $email_raw ? sanitize_email( $email_raw ) : '';
		$company       = sanitize_text_field( \JaamStore\Meta::text( $input['company'] ?? '' ) );
		$country       = strtoupper( sanitize_text_field( \JaamStore\Meta::text( $input['country'] ?? 'IR' ) ) );
		$state         = sanitize_text_field( \JaamStore\Meta::text( $input['state'] ?? '' ) );
		$city          = sanitize_text_field( \JaamStore\Meta::text( $input['city'] ?? '' ) );
		$postcode      = (string) preg_replace( '/[\s-]+/', '', Normalizer::latin( sanitize_text_field( \JaamStore\Meta::text( $input['postcode'] ?? '' ) ) ) );
		$address_1     = sanitize_textarea_field( \JaamStore\Meta::text( $input['address_1'] ?? ( $input['address'] ?? '' ) ) );
		$address_2     = sanitize_text_field( \JaamStore\Meta::text( $input['address_2'] ?? '' ) );
		$note          = sanitize_textarea_field( \JaamStore\Meta::text( $input['note'] ?? '' ) );

		$user_obj = wp_get_current_user();
		if ( '' === $email_raw && is_email( (string) $user_obj->user_email ) ) {
			$email = (string) $user_obj->user_email;
		}
		if ( '' !== $email_raw && ! is_email( $email ) ) {
			return Sessions::error( __( 'آدرس ایمیل معتبر نیست.', 'jaamstore' ) );
		}
		if (
			! preg_match( '/^\p{L}[\p{L}\p{M}\x{200c} -]{1,79}$/u', $first_name ) ||
			! preg_match( '/^\p{L}[\p{L}\p{M}\x{200c} -]{1,79}$/u', $last_name )
		) {
			return Sessions::error( __( 'نام و نام خانوادگی معتبر را وارد کنید.', 'jaamstore' ) );
		}
		if ( ! self::valid_national_code( $national_code ) ) {
			return Sessions::error( __( 'کد ملی ۱۰ رقمی معتبر وارد کنید.', 'jaamstore' ) );
		}
		$allowed_countries = (array) WC()->countries->get_allowed_countries();
		if ( '' === $country || ! array_key_exists( $country, $allowed_countries ) ) {
			return Sessions::error( __( 'کشور انتخاب‌شده معتبر نیست.', 'jaamstore' ) );
		}
		$country_states = WC()->countries->get_states( $country );
		if ( is_array( $country_states ) && $country_states ) {
			if ( ! array_key_exists( $state, $country_states ) ) {
				$matched_key = array_search( $state, $country_states, true );
				if ( false === $matched_key ) {
					return Sessions::error( __( 'استان انتخاب‌شده معتبر نیست.', 'jaamstore' ) );
				}
				$state = (string) $matched_key;
			}
		} elseif ( ! preg_match( '/^.{2,100}$/us', $state ) ) {
			return Sessions::error( __( 'نام استان را وارد کنید.', 'jaamstore' ) );
		}
		if ( ! preg_match( '/^.{2,100}$/us', $city ) ) {
			return Sessions::error( __( 'نام شهر را وارد کنید.', 'jaamstore' ) );
		}
		if ( 'IR' === $country ) {
			if ( ! preg_match( '/^\d{10}$/D', $postcode ) ) {
				return Sessions::error( __( 'کد پستی ۱۰ رقمی معتبر وارد کنید.', 'jaamstore' ) );
			}
		} elseif ( ! preg_match( '/^[A-Za-z0-9 ]{3,16}$/D', $postcode ) ) {
			return Sessions::error( __( 'کد پستی معتبر وارد کنید.', 'jaamstore' ) );
		}
		if ( ! preg_match( '/^.{8,400}$/us', $address_1 ) ) {
			return Sessions::error( __( 'نشانی کامل را وارد کنید.', 'jaamstore' ) );
		}
		if ( 1 !== preg_match( '/^.{0,120}$/us', $company ) || 1 !== preg_match( '/^.{0,200}$/us', $address_2 ) || 1 !== preg_match( '/^.{0,500}$/us', $note ) ) {
			return Sessions::error( __( 'طول یکی از فیلدهای تکمیلی بیش از حد مجاز است.', 'jaamstore' ) );
		}
		if ( ! Sessions::cart() ) {
			wc_load_cart();
		}
		$cart = WC()->cart;
		if ( $cart->is_empty() ) {
			return Sessions::error( __( 'سبد خرید خالی است', 'jaamstore' ) );
		}
		$items = array();
		$stock = array();
		foreach ( $cart->get_cart() as $line ) {
			$p   = Sessions::product( (int) ( \JaamStore\Meta::populated( $line['variation_id'] ) ?? $line['product_id'] ) );
			$qty = (int) $line['quantity'];
			if ( ! $p || $qty < 1 || $qty > 20 || ( $qty > 1 && $p->is_sold_individually() ) || ! ProductAdapter::offer( $p )['canOrder'] ) {
				return Sessions::error( __( 'کالا قابل سفارش نیست', 'jaamstore' ) );
			}
			$key           = $p->get_stock_managed_by_id();
			$stock[ $key ] = ( $stock[ $key ] ?? 0 ) + $qty;
			if ( ! self::available_stock_ok( $p, $stock[ $key ] ) ) {
				return Sessions::error( __( 'موجودی کافی نیست', 'jaamstore' ) );
			}
			$items[] = array( $p, $qty, $line['variation'] );
		}
		$lock  = 'jaam_submit_' . md5( Sessions::key() . $cart->get_cart_hash() );
		$owner = time() . ':' . wp_generate_uuid4();
		if ( ! self::claim( $lock, $owner ) ) {
			return Sessions::error( __( 'درخواست تکراری است', 'jaamstore' ), 409 );
		}
		$order = null;
		try {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'jaam_order_unlock', array( $lock, $owner ) );
			$order = wc_create_order(
				array(
					'customer_id' => get_current_user_id(),
					'created_via' => 'jaam-request',
				)
			);
			if ( is_wp_error( $order ) ) {
				throw new \RuntimeException();
			}
			foreach ( $items as [$p, $qty, $variation] ) {
				if ( ! $order->add_product( $p, $qty, array( 'variation' => $variation ) ) ) {
					throw new \RuntimeException();
				}
			}
			$user_id = get_current_user_id();
			$order->set_billing_first_name( $first_name );
			$order->set_billing_last_name( $last_name );
			$order->set_billing_company( $company );
			$order->set_billing_country( $country );
			$order->set_billing_state( $state );
			$order->set_billing_city( $city );
			$order->set_billing_postcode( $postcode );
			$order->set_billing_address_1( $address_1 );
			$order->set_billing_address_2( $address_2 );
			$order->set_billing_phone( $mobile );
			if ( '' !== $email ) {
				$order->set_billing_email( $email );
			}
			$order->set_shipping_first_name( $first_name );
			$order->set_shipping_last_name( $last_name );
			$order->set_shipping_company( $company );
			$order->set_shipping_country( $country );
			$order->set_shipping_state( $state );
			$order->set_shipping_city( $city );
			$order->set_shipping_postcode( $postcode );
			$order->set_shipping_address_1( $address_1 );
			$order->set_shipping_address_2( $address_2 );
			$order->set_shipping_phone( $mobile );
			$order->update_meta_data( self::CODEMELI_META, $national_code );
			if ( '' !== $note ) {
				$order->set_customer_note( $note );
			}
			$order->calculate_totals();
			self::code( $order );
			$order->set_status( 'jaam-call' );
			$order->save();
			if ( $user_id > 0 && class_exists( '\WC_Customer' ) ) {
				$customer = new \WC_Customer( $user_id );
				$customer->set_billing_first_name( $first_name );
				$customer->set_billing_last_name( $last_name );
				$customer->set_billing_company( $company );
				$customer->set_billing_country( $country );
				$customer->set_billing_state( $state );
				$customer->set_billing_city( $city );
				$customer->set_billing_postcode( $postcode );
				$customer->set_billing_address_1( $address_1 );
				$customer->set_billing_address_2( $address_2 );
				if ( ! \JaamStore\Sms\Integrations::is_phone_claimed_by_other( $user_id, $mobile ) ) {
					$customer->set_billing_phone( $mobile );
				}
				if ( '' !== $email ) {
					$customer->set_billing_email( $email );
				}
				$customer->set_shipping_first_name( $first_name );
				$customer->set_shipping_last_name( $last_name );
				$customer->set_shipping_company( $company );
				$customer->set_shipping_country( $country );
				$customer->set_shipping_state( $state );
				$customer->set_shipping_city( $city );
				$customer->set_shipping_postcode( $postcode );
				$customer->set_shipping_address_1( $address_1 );
				$customer->set_shipping_address_2( $address_2 );
				$customer->set_shipping_phone( $mobile );
				$customer->update_meta_data( self::CODEMELI_USER_META, $national_code );
				$customer->save();
			}
			$cart->empty_cart();
			return new \WP_REST_Response(
				self::summary( $order ) + array(
					'mobile'        => $mobile,
					'national_code' => $national_code,
				),
				201,
				array(
					'Cache-Control' => 'private, no-store',
				)
			);
		} catch ( \Throwable $e ) {
			if ( $order instanceof \WC_Order ) {
				if ( $order->has_status( 'jaam-call' ) && $order->get_meta( self::META ) ) {
					// Do not turn a committed order into a failed one on cart cleanup errors.
					$stored = wc_get_order( $order->get_id() );
					if ( $stored instanceof \WC_Order && $stored->has_status( 'jaam-call' ) ) {
						return new \WP_REST_Response( self::summary( $stored ), 201, array( 'Cache-Control' => 'private, no-store' ) );
					}
				}
				$order->update_status( 'failed' );
			}
			self::unlock( $lock, $owner );
			return Sessions::error( __( 'سفارش ثبت نشد', 'jaamstore' ), 500 );
		}
	}
}
