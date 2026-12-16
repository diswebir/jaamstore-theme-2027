<?php
/**
 * jaamstore — مسیر REST وضعیت (`/wp-json/jaamstore/v1/state`)
 *
 * بازیابی زنده (قیمت/موجودی لحظه‌ای از ووکامرس) و ذخیرهٔ امن
 * شناسه‌های علاقه‌مندی/مقایسه/سبد در نشست کاربر (فاز ۶).
 *
 * @package JaamStore
 */

namespace JaamStore\REST;

use JaamStore\Catalog\ProductAdapter;
use JaamStore\State\SessionStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StateEndpoint {

	/**
	 * ثبت هوک REST.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * تعریف مسیرهای `GET` و `POST /jaamstore/v1/state`.
	 */
	public static function routes(): void {
		register_rest_route(
			'jaamstore/v1',
			'/state',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'handle_get' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'handle_post' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * GET — بازیابی نشست با هیدریت زندهٔ محصولات.
	 *
	 * @return array{data: array{favorites: array<int, array<string, mixed>>, compare: array<int, array<string, mixed>>, cart: array<int, array<string, mixed>>}}
	 */
	public static function handle_get(): array {
		return array( 'data' => self::hydrate( SessionStore::get() ) );
	}

	/**
	 * POST — ذخیرهٔ شناسه‌ها (با اعمال سقف‌ها).
	 *
	 * @param \WP_REST_Request $request درخواست خام.
	 * @return array{ok: bool, data: array<string, mixed>}
	 */
	public static function handle_post( $request ): array {
		$body = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : null;
		if ( ! is_array( $body ) ) {
			$body = method_exists( $request, 'get_params' ) ? (array) $request->get_params() : array();
		}

		$saved = SessionStore::save(
			array(
				'favorites' => $body['favorites'] ?? array(),
				'compare'   => $body['compare'] ?? array(),
				'cart'      => $body['cart'] ?? array(),
			)
		);

		return array(
			'ok'   => true,
			'data' => self::hydrate( $saved ),
		);
	}

	/**
	 * هیدریت شناسه‌ها → DTO زنده (قیمت/موجودی از دیتابیس لحظه‌ای).
	 *
	 * @param array{favorites: int[], compare: int[], cart: array<int, array{id: int, quantity: int}>} $state وضعیت نشست.
	 * @return array{favorites: array<int, array<string, mixed>>, compare: array<int, array<string, mixed>>, cart: array<int, array<string, mixed>>}
	 */
	public static function hydrate( array $state ): array {
		$to_toman = self::currency_is_rial();

		$dto = static function ( int $id ) use ( $to_toman ): ?array {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : false;
			if ( ! $product ) {
				return null;
			}
			$dto = ProductAdapter::adapt( $product );
			if ( ! is_array( $dto ) || empty( $dto['id'] ) ) {
				return null;
			}
			if ( $to_toman ) {
				$dto['price']   = (float) $dto['price'] / 10;
				$dto['regular'] = (float) $dto['regular'] / 10;
			}

			return $dto;
		};

		$favorites = array();
		foreach ( (array) ( $state['favorites'] ?? array() ) as $id ) {
			$item = $dto( (int) $id );
			if ( null !== $item ) {
				$favorites[] = $item;
			}
		}

		$compare = array();
		foreach ( (array) ( $state['compare'] ?? array() ) as $id ) {
			$item = $dto( (int) $id );
			if ( null !== $item ) {
				$compare[] = $item;
			}
		}

		$cart = array();
		foreach ( (array) ( $state['cart'] ?? array() ) as $line ) {
			$id   = (int) ( $line['id'] ?? 0 );
			$item = $dto( $id );
			if ( null === $item ) {
				continue;
			}
			$cart[] = array(
				'id'       => $id,
				'quantity' => max( 1, min( SessionStore::MAX_QTY, (int) ( $line['quantity'] ?? 1 ) ) ),
				'product'  => $item,
			);
		}

		return array(
			'favorites' => $favorites,
			'compare'   => $compare,
			'cart'      => $cart,
		);
	}

	/**
	 * آیا واحد ووکامرس ریال است؟ (قیمت‌ها برای کلاینت به تومان).
	 *
	 * @return bool
	 */
	private static function currency_is_rial(): bool {
		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'IRR';

		return in_array( strtoupper( $currency ), array( 'IRR', 'RIAL' ), true );
	}
}
