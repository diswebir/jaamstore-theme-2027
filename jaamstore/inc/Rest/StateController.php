<?php
declare( strict_types=1 );
/**
 * اندپوینت‌های نشست کلاینت (فاز ۶ گام ۱ — معادل api/state رفرنس).
 *
 * - `GET /wp-json/jaamstore/v1/state` — بازیابی انتخاب‌ها با قیمت/موجودی زنده.
 * - `POST /wp-json/jaamstore/v1/state` — ذخیره شناسه‌ها (نرمال‌شده با سقف‌های رفرنس).
 * - `GET /wp-json/jaamstore/v1/products?ids=1,2,3` — DTO کامل محصولات برای هیدریشن تنبل کلاینت (کارت‌ها).
 *
 * نشست با کوکی `jaam_session` و جدول `jaam_sessions` (SessionStore) مدیریت می‌شود.
 * پاسخ‌ها `private, no-store` هستند و کوکی نشست در هر پاسخ تازه می‌شود.
 *
 * @package JaamStore
 * @subpackage Rest
 */

namespace JaamStore\Rest;

use JaamStore\Catalog\ProductAdapter;
use JaamStore\Store\SessionStore;

class StateController {

	/** سقف شناسه در اندپوینت محصولات. */
	private const MAX_PRODUCTS = 100;

	/** کش DTO درون‌درخواستی (شناسه ← DTO|null). */
	private static array $dto_cache = [];

	/** ثبت هوک rest_api_init. */
	public static function register(): void {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
	}

	/** ثبت روت‌های state و products. */
	public static function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}
		$permission = static function (): bool {
			return true;
		};

		register_rest_route(
			'jaamstore/v1',
			'/state',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ __CLASS__, 'handle_get_state' ],
					'permission_callback' => $permission,
				],
				[
					'methods'             => 'POST',
					'callback'            => [ __CLASS__, 'handle_post_state' ],
					'permission_callback' => $permission,
				],
			]
		);

		register_rest_route(
			'jaamstore/v1',
			'/products',
			[
				'methods'             => 'GET',
				'callback'            => [ __CLASS__, 'handle_products' ],
				'permission_callback' => $permission,
				'args'                => [
					'ids' => [
						'type'    => 'string',
						'default' => '',
					],
				],
			]
		);
	}

	/**
	 * GET state: نشست جاری با DTO زنده (یا data=null وقتی ردیفی نیست — عین رفرنس).
	 *
	 * @param \WP_REST_Request $request
	 * @return array|\WP_Error
	 */
	public static function handle_get_state( $request ) {
		$session = SessionStore::load_for_request();
		self::respond_headers( (string) $session['id'] );

		if ( null === $session['data'] ) {
			return [ 'data' => null ];
		}

		$normalized = SessionStore::normalize_refs(
			(array) $session['data'],
			[ self::class, 'product_exists' ],
			[ self::class, 'product_can_order' ]
		);

		return [ 'data' => self::hydrate( $normalized ) ];
	}

	/**
	 * POST state: نرمال‌سازی و ذخیره شناسه‌ها.
	 *
	 * @param \WP_REST_Request $request
	 * @return array|\WP_Error
	 */
	public static function handle_post_state( $request ) {
		$session = SessionStore::load_for_request();
		self::respond_headers( (string) $session['id'] );

		$body = [];
		if ( is_object( $request ) && method_exists( $request, 'get_json_params' ) ) {
			$json = $request->get_json_params();
			$body = is_array( $json ) ? $json : [];
		}

		$normalized = SessionStore::normalize_refs(
			$body,
			[ self::class, 'product_exists' ],
			[ self::class, 'product_can_order' ]
		);

		$saved = SessionStore::save( (string) $session['id'], $normalized, (int) $session['user_id'] );
		if ( ! $saved ) {
			if ( function_exists( 'WP_Error' ) || class_exists( 'WP_Error' ) ) {
				return new \WP_Error( 'jaam_state_save', __( 'ذخیره اطلاعات ممکن نشد.', 'jaamstore' ), [ 'status' => 500 ] );
			}
			return [ 'error' => __( 'ذخیره اطلاعات ممکن نشد.', 'jaamstore' ) ];
		}

		return [ 'ok' => true ];
	}

	/**
	 * GET products: DTO کامل یک فهرست شناسه (برای هیدریشن تنبل کارت‌ها در کلاینت).
	 *
	 * @param \WP_REST_Request $request
	 * @return array{products:array<int,array<string,mixed>>}
	 */
	public static function handle_products( $request ): array {
		$raw = is_object( $request ) ? (string) $request->get_param( 'ids' ) : '';
		$ids = [];
		foreach ( explode( ',', $raw ) as $part ) {
			$id = (int) trim( $part );
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
			if ( count( $ids ) >= self::MAX_PRODUCTS ) {
				break;
			}
		}

		$products = [];
		foreach ( $ids as $id ) {
			$dto = self::dto_for_id( $id );
			if ( null !== $dto ) {
				$products[] = $dto;
			}
		}
		return [ 'products' => $products ];
	}

	/** تبدیل رفرنس‌های نرمال‌شده به DTOهای زنده (خروجی GET شبیه رفرنس). */
	public static function hydrate( array $normalized ): array {
		$map = static function ( array $ids ): array {
			$out = [];
			foreach ( $ids as $id ) {
				$dto = self::dto_for_id( (int) $id );
				if ( null !== $dto ) {
					$out[] = $dto;
				}
			}
			return $out;
		};

		$cart = [];
		foreach ( (array) ( $normalized['cart'] ?? [] ) as $item ) {
			$dto = self::dto_for_id( (int) ( $item['id'] ?? 0 ) );
			if ( null !== $dto ) {
				$cart[] = [
					'product'  => $dto,
					'quantity' => (int) ( $item['quantity'] ?? 1 ),
				];
			}
		}

		return [
			'favorites' => $map( (array) ( $normalized['favorites'] ?? [] ) ),
			'compare'   => $map( (array) ( $normalized['compare'] ?? [] ) ),
			'cart'      => $cart,
		];
	}

	/** وجود محصول منتشرشده (برای normalize). */
	public static function product_exists( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}
		if ( function_exists( 'get_post' ) ) {
			$post = get_post( $id );
			if ( $post && isset( $post->post_status ) ) {
				return 'publish' === $post->post_status && 'product' === (string) $post->post_type;
			}
		}
		return function_exists( 'wc_get_product' ) && (bool) wc_get_product( $id );
	}

	/** قابل سفارش بودن محصول (همان منطق DTO/اینکود فاز ۳). */
	public static function product_can_order( int $id ): bool {
		$dto = self::dto_for_id( $id );
		return null !== $dto && ! empty( $dto['can_order'] );
	}

	/** DTO محصول با کش درون‌درخواستی؛ null اگر محصول نباشد. */
	public static function dto_for_id( int $id ): ?array {
		if ( array_key_exists( $id, self::$dto_cache ) ) {
			return self::$dto_cache[ $id ];
		}
		$dto = null;
		if ( $id > 0 && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$dto = ProductAdapter::to_dto( $product );
			}
		}
		self::$dto_cache[ $id ] = $dto;
		return $dto;
	}

	/** هدرهای پاسخ نشست: Cache-Control خصوصی + کوکی تازه. */
	private static function respond_headers( string $session_id ): void {
		if ( ! headers_sent() ) {
			header( 'Cache-Control: private, no-store' );
		}
		SessionStore::send_cookie( $session_id );
	}
}
