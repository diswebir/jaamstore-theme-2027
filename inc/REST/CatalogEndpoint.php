<?php
/**
 * jaamstore — مسیر REST کاتالوگ (`/wp-json/jaamstore/v1/catalog`)
 *
 * جستجوی زندهٔ هدر و انتخابگر مقایسه (فاز ۶) روی محصولات واقعی ووکامرس،
 * با نرمال‌ساز فارسی/لاتین و خروجی DTO استاندارد قالب.
 *
 * @package JaamStore
 */

namespace JaamStore\REST;

use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CatalogEndpoint {

	/**
	 * ثبت هوک REST.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * تعریف مسیر `GET /jaamstore/v1/catalog`.
	 */
	public static function routes(): void {
		register_rest_route(
			'jaamstore/v1',
			'/catalog',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'     => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'limit' => array(
						'type'              => 'integer',
						'default'           => 5,
						'minimum'           => 1,
						'maximum'           => 20,
						'sanitize_callback' => 'absint',
					),
					'full'  => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}

	/**
	 * callback استاندارد REST.
	 *
	 * @param \WP_REST_Request $request درخواست.
	 * @return array<string, mixed>
	 */
	public static function handle( $request ): array {
		$q     = sanitize_text_field( (string) $request->get_param( 'q' ) );
		$limit = (int) $request->get_param( 'limit' );
		$full  = (bool) $request->get_param( 'full' );

		if ( $limit < 1 ) {
			$limit = 5;
		}
		if ( $limit > 20 ) {
			$limit = 20;
		}

		return self::search( $q, $limit, $full );
	}

	/**
	 * هستهٔ جستجو (قابل تست بدون WP_REST_Request).
	 *
	 * @param string $q     عبارت جستجو.
	 * @param int    $limit حداکثر نتیجهٔ محصول (۱..۲۰).
	 * @param bool   $full  در صورت true مشخصات کامل `specs`/`spec_groups` هم برمی‌گردد.
	 * @return array{q: string, total: int, products: array<int, array<string, mixed>>, categories: array<int, array<string, string|int>>}
	 */
	public static function search( string $q, int $limit = 5, bool $full = false ): array {
		$limit = max( 1, min( 20, $limit ) );
		$norm  = Normalizer::normalize_search( $q );

		$empty = array(
			'q'          => $q,
			'total'      => 0,
			'products'   => array(),
			'categories' => array(),
		);

		if ( '' === $norm ) {
			return $empty;
		}

		// ————— محصولات واقعی ووکامرس (ایندکس نرمال‌شده) —————
		$result = CollectionQuery::query(
			array(
				'q'        => $q,
				'per_page' => $limit,
				'page'     => 1,
				'facets'   => false,
			)
		);

		// قیمت‌ها برای نمایش، همیشه به «تومان» (ریال ×۱۰ ÷۱۰).
		$currency  = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRR';
		$to_toman  = in_array( strtoupper( (string) $currency ), array( 'IRR', 'RIAL' ), true );

		$products = array();
		foreach ( (array) $result['products'] as $product ) {
			if ( ! $full ) {
				unset( $product['spec_groups'] );
			}
			if ( $to_toman ) {
				$product['price']    = (float) $product['price'] / 10;
				$product['regular']  = (float) $product['regular'] / 10;
			}
			$products[] = $product;
		}

		// ————— دسته‌های هم‌نام (حداکثر ۳) —————
		$categories = array();
		$terms      = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
			)
		);

		if ( is_array( $terms ) && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( ! Normalizer::matches_search( (string) $term->name, $q ) ) {
					continue;
				}

				$link = function_exists( 'get_term_link' ) ? get_term_link( $term ) : '';
				$categories[] = array(
					'name'  => (string) $term->name,
					'slug'  => (string) $term->slug,
					'url'   => is_string( $link ) ? $link : '',
					'count' => (int) $term->count,
				);

				if ( count( $categories ) >= 3 ) {
					break;
				}
			}
		}

		return array(
			'q'          => $q,
			'total'      => (int) $result['total'],
			'products'   => $products,
			'categories' => $categories,
		);
	}
}
