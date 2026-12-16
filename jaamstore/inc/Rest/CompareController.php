<?php
declare( strict_types=1 );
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

namespace JaamStore\Rest;

use JaamStore\Admin\ThemeOptions\OptionsStorage;
use JaamStore\Catalog\AttributeMapper;
use JaamStore\Compare\CompareData;

class CompareController {

	/** سقف محصولات جدول مقایسه. */
	private const MAX_PRODUCTS = 4;

	/** ثبت هوک rest_api_init. */
	public static function register(): void {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
	}

	/** ثبت روت مقایسه. */
	public static function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}
		register_rest_route(
			'jaamstore/v1',
			'/compare',
			[
				'methods'             => 'GET',
				'callback'            => [ __CLASS__, 'handle_compare' ],
				'permission_callback' => static function (): bool {
					return true;
				},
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
	 * هندلر برد مقایسه.
	 *
	 * @param \WP_REST_Request $request
	 * @return array{products:array,groups:array,min_price_id:int}
	 */
	public static function handle_compare( $request ): array {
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

		$dtos = [];
		foreach ( $ids as $id ) {
			$dto = StateController::dto_for_id( $id );
			if ( null !== $dto ) {
				$dtos[] = $dto;
			}
		}

		$shop = OptionsStorage::get_section( 'shop' );
		$spec_groups = isset( $shop['spec_groups'] ) && is_array( $shop['spec_groups'] ) && $shop['spec_groups']
			? $shop['spec_groups']
			: AttributeMapper::default_spec_groups();

		return CompareData::build( $dtos, $spec_groups );
	}
}
