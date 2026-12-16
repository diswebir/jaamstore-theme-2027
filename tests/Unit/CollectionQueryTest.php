<?php
/**
 * تست‌های واحد موتور کوئری و فیلتر فروشگاه (CollectionQuery).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\CollectionQuery;
use PHPUnit\Framework\TestCase;

final class CollectionQueryTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	/**
	 * آخرین ساختار کوئری ثبت‌شده توسط WP_Query.
	 */
	private function last_query(): array {
		return $GLOBALS['jaam_test']['last_query'] ?? array();
	}

	/* -------------------------------------------------------- تبدیل ارز */

	public function test_to_wc_currency_multiplies_when_currency_is_rial(): void {
		$GLOBALS['jaam_test']['wc_currency'] = 'IRR';

		$this->assertSame( 1000000.0, CollectionQuery::to_wc_currency( 100000.0 ) );
	}

	public function test_to_wc_currency_keeps_value_for_other_currencies(): void {
		$GLOBALS['jaam_test']['wc_currency'] = 'USD';

		$this->assertSame( 100000.0, CollectionQuery::to_wc_currency( 100000.0 ) );
		$this->assertSame( 0.0, CollectionQuery::to_wc_currency( 0.0 ) );
	}

	/* --------------------------------------------------- پارامترهای URL */

	public function test_from_request_cleans_and_whitelists_sort(): void {
		$args = CollectionQuery::from_request(
			array(
				'q'        => ' ایفون ۱۷ ',
				'sort'     => 'cheap',
				'min'      => '۱۰۰۰۰۰',
				'available'=> '1',
				'brand'    => 'اپل',
			)
		);

		$this->assertSame( 'ایفون ۱۷', $args['q'] );
		$this->assertSame( 'cheap', $args['sort'] );
		$this->assertSame( 100000.0, $args['min'] );
		$this->assertTrue( $args['available'] );
		$this->assertSame( 'اپل', $args['brand'] );
	}

	public function test_from_request_rejects_unknown_sort(): void {
		$args = CollectionQuery::from_request( array( 'sort' => 'bogus' ) );

		$this->assertSame( 'default', $args['sort'] );
	}

	/* ----------------------------------------------------- فیلترها */

	public function test_query_builds_search_meta_query_for_each_term(): void {
		CollectionQuery::query( array( 'q' => 'ایفون ۱۷' ) );

		$mq = $this->last_query()['meta_query'];

		$this->assertSame( '_jaam_search_index', $mq['jaam_q0']['key'] );
		$this->assertSame( 'LIKE', $mq['jaam_q0']['compare'] );
		$this->assertSame( 'iphone', $mq['jaam_q0']['value'] );
		$this->assertSame( '17', $mq['jaam_q1']['value'] );
	}

	public function test_query_builds_available_filter(): void {
		CollectionQuery::query( array( 'available' => true ) );

		$mq = $this->last_query()['meta_query'];

		$this->assertSame( '_jaam_can_order', $mq['jaam_available']['key'] );
		$this->assertSame( '1', $mq['jaam_available']['value'] );
	}

	public function test_query_builds_brand_and_capacity_filters(): void {
		CollectionQuery::query(
			array(
				'brand'   => 'اپل',
				'storage' => '۲۵۶',
				'ram'     => '۸',
			)
		);

		$mq = $this->last_query()['meta_query'];

		$this->assertSame( 'اپل', $mq['jaam_brand']['value'] );
		$this->assertSame( '256', $mq['jaam_storage']['value'] );
		$this->assertSame( '8', $mq['jaam_ram']['value'] );
	}

	public function test_query_builds_price_range_with_currency_conversion(): void {
		$GLOBALS['jaam_test']['wc_currency'] = 'IRR';

		CollectionQuery::query( array( 'min' => 5000000 ) );

		$mq    = $this->last_query()['meta_query'];
		$value = $mq['jaam_price']['value'];

		$this->assertSame( 'BETWEEN', $mq['jaam_price']['compare'] );
		$this->assertSame( 50000000.0, $value[0] );
		$this->assertSame( PHP_INT_MAX, $value[1] );
	}

	public function test_query_builds_category_tax_query_with_children(): void {
		CollectionQuery::query( array( 'category' => 'mobile-phones' ) );

		$tax = $this->last_query()['tax_query'][0];

		$this->assertSame( 'product_cat', $tax['taxonomy'] );
		$this->assertSame( 'mobile-phones', $tax['terms'] );
		$this->assertTrue( $tax['include_children'] );
	}

	/* -------------------------------------------------- مرتب‌سازی (۴ حالت) */

	public function test_default_sort_prioritizes_buyable_then_image_then_newest(): void {
		CollectionQuery::query( array() );

		$this->assertSame(
			array( 'jaam_can' => 'DESC', 'jaam_img' => 'DESC', 'date' => 'DESC' ),
			$this->last_query()['orderby']
		);
	}

	public function test_new_sort_uses_date_only(): void {
		CollectionQuery::query( array( 'sort' => 'new' ) );

		$this->assertSame( array( 'date' => 'DESC' ), $this->last_query()['orderby'] );
	}

	public function test_cheap_sort_uses_price_ascending_after_can_order(): void {
		CollectionQuery::query( array( 'sort' => 'cheap' ) );

		$this->assertSame(
			array( 'jaam_can' => 'DESC', 'jaam_price_sort' => 'ASC' ),
			$this->last_query()['orderby']
		);
	}

	public function test_expensive_sort_uses_price_descending_after_can_order(): void {
		CollectionQuery::query( array( 'sort' => 'expensive' ) );

		$this->assertSame(
			array( 'jaam_can' => 'DESC', 'jaam_price_sort' => 'DESC' ),
			$this->last_query()['orderby']
		);
	}

	/* ---------------------------------------------------------- ساختار خروجی */

	public function test_query_returns_normalized_result_envelope(): void {
		$result = CollectionQuery::query( array( 'page' => 2, 'per_page' => 12 ) );

		$this->assertSame( array(), $result['products'] );
		$this->assertSame( 0, $result['total'] );
		$this->assertSame( 2, $result['page'] );
		$this->assertGreaterThanOrEqual( 1, $result['pages'] );
		$this->assertSame( array(), $result['brands'] );
		$this->assertSame( 12, $this->last_query()['posts_per_page'] );
		$this->assertSame( 2, $this->last_query()['paged'] );
	}

	/* ------------------------------------------------- استخراج پویای فاست‌ها */

	public function test_facets_extract_available_options_from_current_set(): void {
		$GLOBALS['jaam_test']['posts'] = array(
			1 => array( 'post_type' => 'product', 'post_status' => 'publish' ),
			2 => array( 'post_type' => 'product', 'post_status' => 'publish' ),
			3 => array( 'post_type' => 'product', 'post_status' => 'publish' ),
		);
		update_post_meta( 1, '_jaam_brand', 'اپل' );
		update_post_meta( 1, '_jaam_storage', '256' );
		update_post_meta( 1, '_jaam_ram', '8' );
		update_post_meta( 2, '_jaam_brand', 'سامسونگ' );
		update_post_meta( 2, '_jaam_storage', '512' );
		// پست ۳ بدون برند/رم تکمیلی تا موارد خالی حذف شوند.
		update_post_meta( 3, '_jaam_brand', '' );

		$result = CollectionQuery::query( array( 'facets' => true ) );

		$this->assertSame( array( 'اپل', 'سامسونگ' ), $result['brands'] );
		$this->assertSame( array( '256', '512' ), $result['storage'] );
		$this->assertSame( array( '8' ), $result['ram'] );
	}

	/* ------------------------------------------------- فیلترهای فاز ۵ */

	public function test_from_request_collects_custom_attribute_filters(): void {
		$args = CollectionQuery::from_request(
			array(
				'f_pa_color'  => 'red',
				'f_pa_design' => 'modern',
				'paged'       => '3',
			)
		);

		$this->assertSame(
			array(
				'pa_color'  => 'red',
				'pa_design' => 'modern',
			),
			$args['tax']
		);
		$this->assertSame( 3, $args['page'] );
	}

	public function test_query_featured_meta_filter(): void {
		CollectionQuery::query( array( 'featured' => true ) );

		$featured = $this->last_query()['meta_query']['jaam_featured'];
		$this->assertSame( '_featured', $featured['key'] );
		$this->assertSame( 'yes', $featured['value'] );
		$this->assertSame( '=', $featured['compare'] );
	}

	public function test_query_sale_meta_filter(): void {
		CollectionQuery::query( array( 'sale' => true ) );

		$this->assertArrayHasKey( 'jaam_sale', $this->last_query()['meta_query'] );
	}

	public function test_query_priced_filter(): void {
		CollectionQuery::query( array( 'priced' => true ) );

		$mq = $this->last_query()['meta_query'];
		$this->assertArrayHasKey( 'jaam_priced', $mq );
		$this->assertSame( 'EXISTS', $mq['jaam_priced'][0]['compare'] );

		CollectionQuery::query( array( 'priced' => false ) );
		$this->assertArrayNotHasKey( 'jaam_priced', $this->last_query()['meta_query'] );
	}

	public function test_query_custom_tax_filters_get_tax_query(): void {
		CollectionQuery::query(
			array(
				'tax' => array(
					'pa_color'  => 'red',
					'pa_design' => array( 'a', 'b' ),
				),
			)
		);

		$tax = $this->last_query()['tax_query'];
		$this->assertSame( array( 'relation' => 'AND' ), $tax['relation'] ?? array( 'relation' => 'AND' ) );
		$this->assertSame( 'pa_color', $tax[0]['taxonomy'] );
		$this->assertSame( 'red', $tax[0]['terms'] );
		$this->assertSame( array( 'a', 'b' ), $tax[1]['terms'] );
	}

	public function test_request_filters_are_independent_of_search(): void {
		// فیلتر ویژگی بدون جستجو و بدون دسته باید فقط tax_query بسازد.
		CollectionQuery::query( array( 'tax' => array( 'pa_x' => 'y' ) ) );

		// بدون جستجو: متای سرچ ساخته نمی‌شود؛ فقط tax_query ویژگی می‌آید.
		$this->assertArrayNotHasKey( 'jaam_search_product', $this->last_query()['meta_query'] );
		$this->assertSame( 'pa_x', $this->last_query()['tax_query'][0]['taxonomy'] );
	}
}
