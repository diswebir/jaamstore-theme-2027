<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

use JaamStore\Commerce\PersianDate;
use JaamStore\Commerce\Sessions;

/** Authenticated REST endpoints for wallet reads, online top-up, and card-to-card transfers. */
final class Rest {

	/** Register jaamstore/v1/wallet routes. */
	public static function register(): void {
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'jaamstore/v1',
					'/wallet',
					array(
						'methods'             => 'GET',
						'permission_callback' => array( self::class, 'permit' ),
						'callback'            => array( self::class, 'get_state' ),
					)
				);
				register_rest_route(
					'jaamstore/v1',
					'/wallet/topup',
					array(
						'methods'             => 'POST',
						'permission_callback' => array( self::class, 'permit' ),
						'callback'            => array( self::class, 'post_topup' ),
					)
				);
				register_rest_route(
					'jaamstore/v1',
					'/wallet/transfer',
					array(
						'methods'             => 'POST',
						'permission_callback' => array( self::class, 'permit' ),
						'callback'            => array( self::class, 'post_transfer' ),
					)
				);
				register_rest_route(
					'jaamstore/v1',
					'/wallet/transfer/cancel',
					array(
						'methods'             => 'POST',
						'permission_callback' => array( self::class, 'permit' ),
						'callback'            => array( self::class, 'post_cancel_transfer' ),
					)
				);
			}
		);
	}

	/** Require valid same-origin nonce (403 on bad nonce/origin) and logged-in user (401 on guest). */
	public static function permit( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! Sessions::permit( $request ) ) {
			return new \WP_Error( 'jaam_wallet_nonce', __( 'نشست شما منقضی شده است. صفحه را تازه کنید.', 'jaamstore' ), array( 'status' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'jaam_wallet_auth', __( 'برای دسترسی به کیف پول ابتدا وارد حساب کاربری شوید.', 'jaamstore' ), array( 'status' => 401 ) );
		}
		return true;
	}

	/** Simple per-user + IP fixed-window transient rate limit. */
	private static function check_rate( int $user_id, string $bucket, int $max, int $window = 60 ): bool {
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$slot = (int) floor( time() / max( 1, $window ) );
		$key  = 'jaam_wr_' . md5( $bucket . ':' . $user_id . ':' . $ip . ':' . $slot );
		$hits = (int) get_transient( $key );
		if ( $hits >= $max ) {
			return false;
		}
		set_transient( $key, $hits + 1, $window );
		return true;
	}

	/** Convert a WP_Error into a REST response with its HTTP status code. */
	private static function error_response( \WP_Error $error ): \WP_REST_Response {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
		return new \WP_REST_Response(
			array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
			),
			$status
		);
	}

	/**
	 * Format a ledger row for the frontend transaction list.
	 *
	 * @param array<string,mixed> $tx
	 * @return array<string,mixed>
	 */
	public static function present_tx( array $tx ): array {
		$order_url = '';
		$ref_id    = (int) ( $tx['ref_id'] ?? 0 );
		if ( 'order' === ( $tx['ref_type'] ?? '' ) && $ref_id > 0 && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $ref_id );
			if ( $order instanceof \WC_Order && ! TopUp::is_topup_order( $order ) && (int) $order->get_customer_id() === (int) ( $tx['user_id'] ?? 0 ) ) {
				$order_url = (string) $order->get_view_order_url();
			}
		}
		return array(
			'id'             => (int) ( $tx['id'] ?? 0 ),
			'direction'      => (string) ( $tx['direction'] ?? '' ),
			'amount'         => (int) ( $tx['amount'] ?? 0 ),
			'balance_after'  => (int) ( $tx['balance_after'] ?? 0 ),
			'kind'           => (string) ( $tx['kind'] ?? '' ),
			'kind_label'     => Ledger::kind_label( (string) ( $tx['kind'] ?? '' ) ),
			'note'           => (string) ( $tx['note'] ?? '' ),
			'ref_type'       => (string) ( $tx['ref_type'] ?? '' ),
			'ref_id'         => $ref_id,
			'order_url'      => $order_url,
			'created_jalali' => PersianDate::format_timestamp( 'Y/m/d — H:i', (int) ( $tx['created_at'] ?? 0 ) ),
		);
	}

	/** GET /jaamstore/v1/wallet */
	public static function get_state( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id = get_current_user_id();
		$wallet  = Ledger::wallet( $user_id );
		$stats   = Ledger::stats( $user_id );
		$filter  = sanitize_key( (string) ( $request->get_param( 'filter' ) ?? 'all' ) );
		if ( ! in_array( $filter, array( 'all', 'topup', 'order', 'refund', 'admin' ), true ) ) {
			$filter = 'all';
		}
		$page           = max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) );
		$history        = Ledger::history( $user_id, $filter, $page, 10 );
		$pending        = Transfers::pending_for_user( $user_id );
		$pending_topups = array_map( array( TopUp::class, 'present' ), TopUp::pending_for_user( $user_id ) );
		return new \WP_REST_Response(
			array(
				'enabled'               => Wallet::enabled(),
				'online_topup_enabled'  => Wallet::online_topup_enabled(),
				'transfer_enabled'      => Wallet::transfer_enabled(),
				'balance'               => $wallet['balance'],
				'balance_formatted'     => Wallet::format_toman( $wallet['balance'] ),
				'status'                => $wallet['status'],
				'stats'                 => $stats,
				'min_topup'             => Wallet::min_topup(),
				'max_topup'             => Wallet::max_topup(),
				'daily_limit'           => Wallet::daily_limit(),
				'presets'               => Wallet::presets(),
				'cards'                 => ( Wallet::transfer_enabled() && 'frozen' !== $wallet['status'] ) ? Wallet::destination_cards( true ) : array(),
				'pending_transfer'      => null !== $pending ? Transfers::present( $pending ) : null,
				'pending_online_topups' => $pending_topups,
				'history'               => array(
					'items' => array_map( array( self::class, 'present_tx' ), $history['items'] ),
					'total' => $history['total'],
					'page'  => $history['page'],
					'pages' => $history['pages'],
				),
			),
			200
		);
	}

	/** POST /jaamstore/v1/wallet/topup */
	public static function post_topup( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id = get_current_user_id();
		if ( ! self::check_rate( $user_id, 'topup', 12, 60 ) ) {
			return new \WP_REST_Response( array( 'message' => __( 'تعداد درخواست‌ها زیاد است. کمی صبر کنید.', 'jaamstore' ) ), 429 );
		}
		$body  = $request->get_json_params();
		$toman = Ledger::parse_amount( $body['amount'] ?? '' );
		$res   = TopUp::create_or_reuse( $user_id, $toman );
		if ( is_wp_error( $res ) ) {
			return self::error_response( $res );
		}
		return new \WP_REST_Response( $res, 200 );
	}

	/** POST /jaamstore/v1/wallet/transfer */
	public static function post_transfer( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id = get_current_user_id();
		if ( ! self::check_rate( $user_id, 'transfer', 6, 300 ) ) {
			return new \WP_REST_Response( array( 'message' => __( 'تعداد درخواست‌های حواله زیاد است. چند دقیقه دیگر تلاش کنید.', 'jaamstore' ) ), 429 );
		}
		$params = $request->get_body_params();
		$files  = $request->get_file_params();
		$file   = $files['receipt'] ?? array();
		$res    = Transfers::create( $user_id, $params, $file );
		if ( is_wp_error( $res ) ) {
			return self::error_response( $res );
		}
		return new \WP_REST_Response(
			array(
				'transfer' => Transfers::present( $res ),
			),
			201
		);
	}

	/** POST /jaamstore/v1/wallet/transfer/cancel */
	public static function post_cancel_transfer( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id = get_current_user_id();
		if ( ! self::check_rate( $user_id, 'cancel', 10, 60 ) ) {
			return new \WP_REST_Response( array( 'message' => __( 'تعداد درخواست‌ها زیاد است. کمی صبر کنید.', 'jaamstore' ) ), 429 );
		}
		$body = $request->get_json_params();
		$id   = absint( $body['id'] ?? 0 );
		$res  = Transfers::cancel( $id, $user_id );
		if ( is_wp_error( $res ) ) {
			return self::error_response( $res );
		}
		return new \WP_REST_Response(
			array(
				'transfer' => Transfers::present( $res ),
			),
			200
		);
	}
}
