<?php
/**
 * اندپوینت جستجوی کاتالوگ برای باکس جستجوی زنده هدر (فاز ۴ گام ۱).
 *
 * `GET /wp-json/jaamstore/v1/catalog?q={query}&limit={n}`
 *
 * - محصولات از موتور فاز ۳ (`CollectionQuery` روی ایندکس متای فارسی) می‌آیند و
 *   با `shape_product` به فیلدهای سبک برش می‌خورند.
 * - دسته‌های منطبق با کوئری نرمال‌شده، حداکثر ۳ تا، کنار محصولات برمی‌گردند.
 * - کوئری خالی پاسخ کوتاه می‌دهد و هیچ کوئری دیتابیسی نمی‌زند (پنل در حالت
 *   خالی پیشنهادهای تنظیمات را نشان می‌دهد).
 *
 * @package JaamStore
 * @subpackage Rest
 */

declare( strict_types=1 );

namespace JaamStore\Rest;

use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\Navigation\MegaMenuResolver;

/**
 * Catalog controller.
 */
class CatalogController {

	/**
	 * سقف محصولات در پاسخ.
	 *
	 * جستجوی هدر حداکثر ۱۰ می‌فرستد؛ پیکر مقایسه (فاز ۶) تا ۲۰ در صفحه می‌خواهد.
	 */
	private const MAX_LIMIT = 20;

	/** پیش‌فرض تعداد محصولات وقتی limit نامعتبر است. */
	private const DEFAULT_LIMIT = 5;

	/** حداکثر کپسول دسته در پنل جستجو. */
	private const MAX_CATEGORIES = 3;

	/** ثبت هوک rest_api_init. */
	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/** ثبت روت کاتالوگ. */
	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}
		register_rest_route(
			'jaamstore/v1',
			'/catalog',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_catalog' ),
				'permission_callback' => static function (): bool {
					return true;
				},
				'args'                => array(
					'q'        => array(
						'type'    => 'string',
						'default' => '',
					),
					'limit'    => array(
						'type'    => 'integer',
						'default' => self::DEFAULT_LIMIT,
					),
					// پیکر مقایسه (فاز ۶): فیلتر دسته (slug/id) و صفحه‌بندی.
					'category' => array(
						'type'    => 'string',
						'default' => '',
					),
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
					),
				),
			)
		);
	}

	/**
	 * هندلر جستجوی کاتالوگ.
	 *
	 * @param \WP_REST_Request $request درخواست REST.
	 * @return array{q:string,total:int,products:array<int,array<string,mixed>>,categories:array<int,array<string,mixed>>}
	 */
	/**
	 * Handle catalog.
	 *
	 * @param mixed $request Request.
	 * @return array
	 */
	public static function handle_catalog( $request ): array {
		$q        = trim( (string) $request->get_param( 'q' ) );
		$limit    = self::clamp_limit( $request->get_param( 'limit' ) );
		$category = trim( (string) $request->get_param( 'category' ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) );

		// کوئری کاملاً خالی پاسخ کوتاه می‌دهد و دیتابیس را درگیر نمی‌کند؛
		// ولی پیکر مقایسه با دسته خالی هم مرور می‌کند (فاز ۶).
		if ( '' === $q && '' === $category ) {
			return array(
				'q'          => '',
				'total'      => 0,
				'products'   => array(),
				'categories' => array(),
			);
		}

		$result   = CollectionQuery::query(
			array(
				'q'        => $q,
				'limit'    => $limit,
				'page'     => $page,
				'category' => $category,
			)
		);
		$products = array();
		foreach ( (array) ( $result['products'] ?? array() ) as $dto ) {
			if ( is_array( $dto ) ) {
				$products[] = self::shape_product( $dto );
			}
		}

		return array(
			'q'          => $q,
			'total'      => (int) ( $result['total'] ?? 0 ),
			'products'   => $products,
			'categories' => self::match_categories( $q, self::MAX_CATEGORIES ),
		);
	}

	/** Clamp مقدار limit بین ۱ و سقف مجاز؛ نامعتبر یعنی پیش‌فرض. */
	/**
	 * Clamp limit.
	 *
	 * @param mixed $raw Raw.
	 * @return int
	 */
	private static function clamp_limit( $raw ): int {
		$limit = (int) $raw;
		if ( $limit < 1 ) {
			return self::DEFAULT_LIMIT;
		}
		return min( $limit, self::MAX_LIMIT );
	}

	/**
	 * برش DTO محصول به فیلدهای نمایش در نتایج جستجوی زنده (خالص).
	 *
	 * @param array<string,mixed> $dto
	 * @return array<string,mixed>
	 */
	/**
	 * Shape product.
	 *
	 * @param array $dto Dto.
	 * @return array
	 */
	public static function shape_product( array $dto ): array {
		return array(
			'id'          => (int) ( $dto['id'] ?? 0 ),
			'short_name'  => (string) ( $dto['short_name'] ?? ( $dto['name'] ?? '' ) ),
			'caption'     => (string) ( $dto['caption'] ?? '' ),
			'price_label' => (string) ( $dto['price_label'] ?? '' ),
			'image'       => (string) ( $dto['image'] ?? '' ),
			'url'         => (string) ( $dto['url'] ?? '' ),
			'can_order'   => ! empty( $dto['can_order'] ),
			'in_stock'    => ! empty( $dto['in_stock'] ),
		);
	}

	/**
	 * شکل یک دسته منطبق برای کپسول‌های پنل جستجو (خالص).
	 *
	 * @param array<string,mixed> $term شامل name/slug/count/url.
	 * @return array<string,mixed>
	 */
	/**
	 * Shape category.
	 *
	 * @param array $term Term.
	 * @return array
	 */
	public static function shape_category( array $term ): array {
		return array(
			'name'  => (string) ( $term['name'] ?? '' ),
			'slug'  => (string) ( $term['slug'] ?? '' ),
			'url'   => (string) ( $term['url'] ?? '' ),
			'count' => (int) ( $term['count'] ?? 0 ),
		);
	}

	/**
	 * دسته‌های محصولی که نامشان با کوئری نرمال‌شده جور است (حداکثر $limit).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	/**
	 * Match categories.
	 *
	 * @param string $q Value.
	 * @param int    $limit Limit.
	 * @return array
	 */
	public static function match_categories( string $q, int $limit = self::MAX_CATEGORIES ): array {
		$needle = Normalizer::normalize_search( trim( $q ) );
		if ( '' === $needle || ! function_exists( 'get_terms' ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $terms ) ) {
			return array();
		}

		$out = array();
		foreach ( $terms as $term ) {
			if ( ! is_object( $term ) || ! isset( $term->name ) || '' === (string) $term->name ) {
				continue;
			}
			if ( isset( $term->taxonomy ) && 'product_cat' !== (string) $term->taxonomy ) {
				continue;
			}
			$name_normalized = Normalizer::normalize_search( (string) $term->name );
			if ( ! self::contains( $name_normalized, $needle ) ) {
				continue;
			}
			$out[] = self::shape_category(
				array(
					'name'  => (string) $term->name,
					'slug'  => (string) ( $term->slug ?? '' ),
					'count' => (int) ( $term->count ?? 0 ),
					'url'   => MegaMenuResolver::term_url( $term ),
				)
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/** جستجوی زیررشته با strpos آگاه از UTF-8. */
	/**
	 * Contains.
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle Needle.
	 * @return bool
	 */
	private static function contains( string $haystack, string $needle ): bool {
		if ( function_exists( 'mb_strpos' ) ) {
			return false !== mb_strpos( $haystack, $needle, 0, 'UTF-8' );
		}
		return false !== strpos( $haystack, $needle );
	}
}
