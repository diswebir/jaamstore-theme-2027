<?php
/**
 * jaamstore — مسیر REST سفارش (`/wp-json/jaamstore/v1/orders`)
 *
 * ثبت درخواست سفارش به‌صورت سفارش واقعی ووکامرس با کد پیگیری `JM...`
 * و استعلام امن با تطبیق هم‌زمان کد و شماره موبایل (فاز ۶).
 *
 * @package JaamStore
 */

namespace JaamStore\REST;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Catalog\Normalizer;
use JaamStore\Setup\OrderStatus;
use JaamStore\Storefront\HomeBuilder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrdersEndpoint {

	/**
	 * ثبت هوک REST.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * تعریف مسیرهای `POST` و `GET /jaamstore/v1/orders`.
	 */
	public static function routes(): void {
		register_rest_route(
			'jaamstore/v1',
			'/orders',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'handle_post' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'handle_get' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * POST — ثبت سفارش (اعتبارسنجی کامل + موجودی لحظه‌ای).
	 *
	 * @param \WP_REST_Request $request درخواست خام.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_post( $request ) {
		$body = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : null;
		if ( ! is_array( $body ) ) {
			$body = method_exists( $request, 'get_params' ) ? (array) $request->get_params() : array();
		}

		$name    = trim( (string) ( $body['name'] ?? '' ) );
		$phone   = self::normalize_phone( (string) ( $body['phone'] ?? '' ) );
		$address = trim( (string) ( $body['address'] ?? '' ) );
		$gateway = sanitize_key( (string) ( $body['gateway'] ?? '' ) );

		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $name ) < 3 : strlen( $name ) < 3 ) {
			return self::error( 'نام و نام خانوادگی را کامل وارد کنید.' );
		}
		if ( strlen( $name ) > 100 ) {
			$name = substr( $name, 0, 100 );
		}
		if ( ! preg_match( '/^09\d{9}$/', $phone ) ) {
			return self::error( 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ آغاز شود.' );
		}
		if ( strlen( $address ) < 10 ) {
			return self::error( 'نشانی تحویل را به صورت کامل بنویسید.' );
		}
		if ( strlen( $address ) > 500 ) {
			$address = substr( $address, 0, 500 );
		}

		$lines = is_array( $body['items'] ?? null ) ? array_values( (array) $body['items'] ) : array();
		if ( ! $lines || count( $lines ) > 50 ) {
			return self::error( 'سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.' );
		}

		$mode    = (string) OptionsSchema::get( 'orders.mode', 'request' );
		$online  = 'online' === $mode;
		$order   = function_exists( 'wc_create_order' ) ? wc_create_order() : false;
		if ( ! $order ) {
			return self::error( 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.', 500 );
		}

		foreach ( $lines as $line ) {
			$id   = (int) ( is_array( $line ) ? ( $line['id'] ?? 0 ) : 0 );
			$qty  = (int) ( is_array( $line ) ? ( $line['quantity'] ?? 0 ) : 0 );
			$product = $id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : false;

			if ( ! $product || $qty < 1 || $qty > 20 || ! $product->is_in_stock() || ! $product->is_purchasable() ) {
				$order->delete( true );

				return self::error( 'سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.' );
			}

			$order->add_product( $product, $qty );
		}

		$order->set_address(
			array(
				'first_name' => $name,
				'phone'      => $phone,
				'address_1'  => $address,
			),
			'billing'
		);

		$customer_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $customer_id > 0 ) {
			$order->set_customer_id( $customer_id );
		}

		if ( $online ) {
			$gateways = self::available_gateways();
			if ( ! $gateways ) {
				$order->delete( true );

				return self::error( 'درگاه پرداخت آنلاین فعال نیست؛ لطفاً حالت ثبت درخواست را انتخاب کنید یا با پشتیبانی تماس بگیرید.' );
			}
			$chosen = isset( $gateways[ $gateway ] ) ? $gateway : (string) array_key_first( $gateways );
			$order->set_payment_method( $chosen );
			$order->update_status( 'pending', '' );
		} else {
			$order->update_status( OrderStatus::SLUG, '' );
		}

		$code = self::tracking_code();
		$order->update_meta_data( OrderStatus::META_TRACKING, $code );
		$order->save();

		$response = array( 'code' => $code );
		if ( $online ) {
			$response['payment_url'] = $order->get_checkout_payment_url();
		}

		return new \WP_REST_Response( $response, 200 );
	}

	/**
	 * GET — استعلام وضعیت با تطبیق هم‌زمان کد و موبایل.
	 *
	 * @param \WP_REST_Request $request درخواست خام.
	 * @return \WP_REST_Response
	 */
	public static function handle_get( $request ) {
		$code  = strtoupper( trim( (string) $request->get_param( 'code' ) ) );
		$phone = self::normalize_phone( (string) $request->get_param( 'phone' ) );

		if ( '' === $code || ! preg_match( '/^09\d{9}$/', $phone ) ) {
			return new \WP_REST_Response(
				array( 'error' => 'کد پیگیری و شماره موبایل را وارد کنید.' ),
				400
			);
		}

		$order = self::find_by_tracking( $code );
		if ( ! $order ) {
			return new \WP_REST_Response(
				array( 'error' => 'درخواستی با این مشخصات پیدا نشد.' ),
				404
			);
		}

		$order_phone = self::normalize_phone( (string) $order->get_billing_phone() );
		if ( $order_phone !== $phone ) {
			return new \WP_REST_Response(
				array( 'error' => 'درخواستی با این مشخصات پیدا نشد.' ),
				404
			);
		}

		$total = (float) $order->get_total();
		if ( in_array( strtoupper( (string) ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRR' ) ), array( 'IRR', 'RIAL' ), true ) ) {
			$total = $total / 10;
		}

		return new \WP_REST_Response(
			array(
				'order' => array(
					'code'    => $code,
					'status'  => OrderStatus::label_for( 'wc-' . $order->get_status() ),
					'total'   => $total,
					'date_fa' => HomeBuilder::jalali_date( (string) ( $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : '' ) ),
				),
			),
			200
		);
	}

	/**
	 * نرمال‌سازی موبایل: لاتین + حذف فاصله/خط تیره.
	 *
	 * @param string $raw مقدار خام.
	 * @return string
	 */
	public static function normalize_phone( string $raw ): string {
		return preg_replace( '/[\s\-]/', '', Normalizer::latin( $raw ) ) ?? '';
	}

	/**
	 * ساخت کد پیگیری یکتا (`JM` + ۷ رقم زمان + ۴ هگز).
	 *
	 * @return string
	 */
	public static function tracking_code(): string {
		$prefix = (string) OptionsSchema::get( 'orders.order_prefix', 'JM' );
		$prefix = preg_replace( '/[^A-Za-z0-9]/', '', $prefix ) ?: 'JM';

		for ( $try = 0; $try < 5; $try++ ) {
			$code = $prefix . substr( (string) time(), -7 ) . strtoupper( bin2hex( random_bytes( 2 ) ) );
			if ( ! self::find_by_tracking( $code ) ) {
				return $code;
			}
		}

		return $prefix . substr( (string) time(), -7 ) . strtoupper( bin2hex( random_bytes( 3 ) ) );
	}

	/**
	 * پیدا کردن سفارش با کد پیگیری.
	 *
	 * @param string $code کد.
	 * @return \WC_Order|false
	 */
	public static function find_by_tracking( string $code ) {
		if ( '' === $code || ! function_exists( 'wc_get_orders' ) ) {
			return false;
		}

		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => OrderStatus::META_TRACKING, // phpcs:ignore
				'meta_value' => $code, // phpcs:ignore
				'return'     => 'objects',
			)
		);

		return $orders ? $orders[0] : false;
	}

	/**
	 * درگاه‌های پرداخت فعال ووکامرس.
	 *
	 * @return array<string, mixed>
	 */
	public static function available_gateways(): array {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! method_exists( $wc, 'payment_gateways' ) ) {
			return array();
		}
		$gateways = $wc->payment_gateways()->get_available_payment_gateways();

		return is_array( $gateways ) ? $gateways : array();
	}

	/**
	 * پاسخ خطا (فارسی).
	 *
	 * @param string $message پیام.
	 * @param int    $status  کد HTTP.
	 * @return \WP_REST_Response
	 */
	private static function error( string $message, int $status = 400 ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'error' => $message ), $status );
	}
}
