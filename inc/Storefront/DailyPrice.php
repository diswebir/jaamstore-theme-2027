<?php
/**
 * jaamstore — منطق صفحهٔ لیست قیمت روز (`/daily-price`).
 *
 * @package JaamStore
 */

namespace JaamStore\Storefront;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Catalog\CollectionQuery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DailyPrice {

	/**
	 * آرگومان‌های کوئری جدول لیست قیمت از URL + گزینه‌های تب ۵ پنل.
	 *
	 * @param array<string, mixed> $get پارامترهای خام درخواست.
	 * @return array<string, mixed>
	 */
	public static function request( array $get ): array {
		$args          = CollectionQuery::from_request( $get );
		$args['facets']   = true;
		$args['per_page'] = max( 1, min( 500, (int) OptionsSchema::get( 'shop.daily_price_per_page', 100 ) ) );

		// دستهٔ انتخابی پنل (term_id از term_search)؛ خالی → همهٔ محصولات قیمت‌دار.
		$term_id = (int) OptionsSchema::get( 'shop.daily_price_category', 0 );
		if ( $term_id ) {
			$term = get_term( $term_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) && ! empty( $term->slug ) ) {
				$args['category'] = (string) $term->slug;
				$args['priced']   = false;
			} else {
				$args['priced'] = true;
			}
		} else {
			$args['priced'] = true;
		}

		return $args;
	}

	/**
	 * بنر بالای جدول (خاموش یا متن خالی → خروجی خاموش).
	 *
	 * @return array{on: bool, text: string}
	 */
	public static function banner(): array {
		$on   = (bool) OptionsSchema::get( 'shop.daily_price_banner_on', true );
		$text = trim( (string) OptionsSchema::get( 'shop.daily_price_banner', '' ) );

		return array(
			'on'   => $on && '' !== $text,
			'text' => $text,
		);
	}

	/**
	 * لینک «استعلام تلفنی» از تب «ارتباط با ما».
	 *
	 * @return array{label: string, url: string}
	 */
	public static function phone(): array {
		$mobile = preg_replace( '/[^0-9+]/', '', (string) OptionsSchema::get( 'contact.support_mobile', '' ) ) ?? '';

		return array(
			'label' => (string) OptionsSchema::get( 'contact.support_label', '' ),
			'url'   => '' !== $mobile ? 'tel:' . $mobile : '',
		);
	}
}
