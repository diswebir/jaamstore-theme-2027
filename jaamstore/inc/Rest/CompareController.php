<?php
/**
 * اندپوینت داده جدول مقایسه (فاز ۶ گام ۲).
 *
 * `GET /wp-json/jaamstore/v1/compare?ids=1,2,3,4`
 * DTO زنده محصولات + برد آماده رندر (گروه‌ها/سطرها/تفاوت‌ها/کمترین قیمت)
 * از `CompareData` برمی‌گردد تا صفحه مقایسه بدون رفرش به‌روز شود.
 *
 * @package JaamStore
 * @subpackage Rest
 */

declare( strict_types=1 );

namespace JaamStore\Rest;

use JaamStore\Admin\ThemeOptions\OptionsStorage;
use JaamStore\Catalog\AttributeMapper;
use JaamStore\Compare\CompareData;

/**
 * Compare controller.
 */
class CompareController {

	/** سقف محصولات جدول مقایسه. */
	private const MAX_PRODUCTS = 4;

	/** ثبت هوک rest_api_init. */
	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/** ثبت روت مقایسه. */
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
			'/compare',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_compare' ),
				'permission_callback' => static function (): bool {
					return true;
				},
				'args'                => array(
					'ids' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * هندلر برد مقایسه.
	 *
	 * @param \WP_REST_Request $request
	 * @return array{products:array<mixed>,groups:array<mixed>,min_price_id:int}
	 */
	/**
	 * Handle compare.
	 *
	 * @param mixed $request Request.
	 * @return array<mixed>
	 */
	public static function handle_compare( $request ): array {
		$raw = is_object( $request ) ? (string) $request->get_param( 'ids' ) : '';
		$ids = array();
		foreach ( explode( ',', $raw ) as $part ) {
			$id = (int) trim( $part );
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
			if ( count( $ids ) >= self::MAX_PRODUCTS ) {
				break;
			}
		}

		$dtos = array();
		foreach ( $ids as $id ) {
			$dto = StateController::dto_for_id( $id );
			if ( null !== $dto ) {
				$dtos[] = $dto;
			}
		}

		$shop        = OptionsStorage::get_section( 'shop' );
		$spec_groups = isset( $shop['spec_groups'] ) && is_array( $shop['spec_groups'] ) && $shop['spec_groups']
			? $shop['spec_groups']
			: AttributeMapper::default_spec_groups();

		return CompareData::build( $dtos, $spec_groups );
	}
}
