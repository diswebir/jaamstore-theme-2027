<?php
/**
 * اندپوینت‌های سفارش (فاز ۶ گام ۳ — معادل api/orders رفرنس).
 *
 * - `POST /wp-json/jaamstore/v1/orders` — ثبت درخواست سفارش (بدون پرداخت آنلاین)
 *   با اعتبارسنجی کامل؛ پاسخ `{code}` کد پیگیری JM.
 * - `GET /wp-json/jaamstore/v1/orders?code=&phone=` — استعلام وضعیت با تطبیق
 *   هم‌زمان کد و موبایل.
 *
 * @package JaamStore
 * @subpackage Rest
 */

declare( strict_types=1 );

namespace JaamStore\Rest;

use JaamStore\Orders\OrderService;

/**
 * Orders controller.
 */
class OrdersController {

	/** ثبت هوک rest_api_init. */
	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/** ثبت روت سفارش‌ها. */
	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}
		$permission = static function (): bool {
			return true;
		};

		register_rest_route(
			'jaamstore/v1',
			'/orders',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'handle_create' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'handle_tracking' ),
					'permission_callback' => $permission,
					'args'                => array(
						'code'  => array(
							'type'    => 'string',
							'default' => '',
						),
						'phone' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);
	}

	/**
	 * POST orders: ثبت درخواست.
	 * ترتیب بررسی عین رفرنس: اول اقلام (موجودی/قابل‌سفارش)، بعد فیلدهای مشتری.
	 *
	 * @param \WP_REST_Request $request
	 * @return array<mixed>|\WP_Error
	 */
	/**
	 * Handle create.
	 *
	 * @param mixed $request Request.
	 * @return array<mixed>|\WP_Error
	 */
	public static function handle_create( $request ) {
		// محدودیت نرخ ضد اسپم (فاز ۸): حداکثر ۵ ثبت در دقیقه برای هر IP.
		if ( ! \JaamStore\Orders\RateLimiter::hit( 'orders_create', \JaamStore\Orders\RateLimiter::client_ip(), 5, 60 ) ) {
			return self::error( 'jaam_rate_limited', __( 'تعداد درخواست‌ها بیش از حد مجاز است؛ لطفاً کمی بعد دوباره تلاش کنید.', 'jaamstore' ), 429 );
		}

		$body = array();
		if ( is_object( $request ) && method_exists( $request, 'get_json_params' ) ) {
			$json = $request->get_json_params();
			$body = is_array( $json ) ? $json : array();
		}

		$name    = self::str_slice( trim( (string) ( $body['name'] ?? '' ) ), 100 );
		$phone   = OrderService::normalize_phone( $body['phone'] ?? '' );
		$address = self::str_slice( trim( (string) ( $body['address'] ?? '' ) ), 500 );

		$resolved = OrderService::resolve_items( $body['items'] ?? null );
		if ( ! $resolved['ok'] ) {
			return self::error( 'jaam_order_items', (string) $resolved['error'], 400 );
		}
		if ( ! $resolved['items'] ) {
			return self::error( 'jaam_order_fields', __( 'لطفاً نام، شماره موبایل، نشانی و سبد خرید را بررسی کنید.', 'jaamstore' ), 400 );
		}

		$field_error = OrderService::validate_fields( $name, $phone, $address );
		if ( null !== $field_error ) {
			return self::error( 'jaam_order_fields', $field_error, 400 );
		}

		$code        = OrderService::generate_code();
		$customer_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$order_id    = OrderService::create_order( $name, $phone, $address, $resolved['items'], (float) $resolved['total'], $code, $customer_id );
		if ( is_wp_error( $order_id ) ) {
			return $order_id;
		}

		return array( 'code' => $code );
	}

	/**
	 * GET orders: پیگیری با کد + موبایل.
	 *
	 * @param \WP_REST_Request $request
	 * @return array<mixed>|\WP_Error
	 */
	/**
	 * Handle tracking.
	 *
	 * @param mixed $request Request.
	 * @return array<mixed>|\WP_Error
	 */
	public static function handle_tracking( $request ) {
		// محدودیت نرخ ضد حدس‌زدن کد پیگیری (فاز ۸): حداکثر ۲۰ تلاش در دقیقه برای هر IP.
		if ( ! \JaamStore\Orders\RateLimiter::hit( 'orders_track', \JaamStore\Orders\RateLimiter::client_ip(), 20, 60 ) ) {
			return self::error( 'jaam_rate_limited', __( 'تعداد تلاش‌ها بیش از حد مجاز است؛ لطفاً کمی بعد دوباره تلاش کنید.', 'jaamstore' ), 429 );
		}

		$code  = trim( (string) $request->get_param( 'code' ) );
		$phone = OrderService::normalize_phone( (string) $request->get_param( 'phone' ) );

		if ( '' === $code || ! OrderService::is_valid_phone( $phone ) ) {
			return self::error( 'jaam_tracking_fields', __( 'کد پیگیری و شماره موبایل را وارد کنید.', 'jaamstore' ), 400 );
		}

		$order = OrderService::find_by_code_phone( $code, $phone );
		if ( null === $order ) {
			return self::error( 'jaam_tracking_not_found', __( 'درخواستی با این مشخصات پیدا نشد.', 'jaamstore' ), 404 );
		}

		return array( 'order' => $order );
	}

	/**
	 * Error.
	 *
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param int    $status Status.
	 * @return array<mixed>|\WP_Error
	 */
	private static function error( string $code, string $message, int $status ) {
		if ( class_exists( 'WP_Error' ) ) {
			return new \WP_Error( $code, $message, array( 'status' => $status ) );
		}
		return array(
			'code'    => $code,
			'message' => $message,
			'data'    => array( 'status' => $status ),
		);
	}

	/** برش متن با سقف نویسه (mb-aware وقتی در دسترس است). */
	/**
	 * Str slice.
	 *
	 * @param string $value Value.
	 * @param int    $limit Limit.
	 * @return string
	 */
	private static function str_slice( string $value, int $limit ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $limit, 'UTF-8' );
		}
		return substr( $value, 0, $limit );
	}
}
