<?php
/**
 * تست‌های واحد منطق نمایشی آرشیو فروشگاه (فاز ۵).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Storefront\ArchiveView;
use PHPUnit\Framework\TestCase;

final class ArchiveViewTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	/** ساخت ترم تستی. */
	private function term( int $id, string $slug, string $name, int $parent = 0 ): object {
		return (object) array(
			'term_id'  => $id,
			'slug'     => $slug,
			'name'     => $name,
			'count'    => 0,
			'parent'   => $parent,
			'taxonomy' => 'product_cat',
		);
	}

	/* ---------------------------------------------------------- request() */

	public function test_request_applies_panel_per_page_and_view(): void {
		OptionsSchema::update( array( 'shop' => array( 'per_page' => 12 ) ) );

		$args = ArchiveView::request(
			array(
				'q'    => 'ایفون',
				'view' => 'list',
				'sort' => 'cheap',
			)
		);

		$this->assertSame( 'ایفون', $args['q'] );
		$this->assertSame( 12, $args['per_page'] );
		$this->assertSame( 'list', $args['view'] );
		$this->assertSame( 'cheap', $args['sort'] );
		$this->assertTrue( $args['facets'] );
	}

	public function test_request_collects_custom_attribute_filters(): void {
		$args = ArchiveView::request( array( 'f_pa_color' => 'red' ) );

		$this->assertSame( 'red', $args['tax']['pa_color'] );
	}

	/* ----------------------------------------------------------- title() */

	public function test_title_priority_search_then_term_then_default(): void {
		$this->assertSame( 'نتایج جستجو برای «ایفون»', ArchiveView::title( 'ایفون' ) );
		$this->assertSame( 'گوشی موبایل', ArchiveView::title( '', $this->term( 1, 'mobile-phone', 'گوشی موبایل' ) ) );
		$this->assertSame( 'همه محصولات', ArchiveView::title( '' ) );
	}

	/* ------------------------------------------------------------ strip() */

	public function test_strip_shows_children_of_current_category(): void {
		$current = $this->term( 10, 'mobile-phone', 'گوشی موبایل' );
		$GLOBALS['jaam_test']['term_list']['product_cat'] = array(
			$current,
			$this->term( 11, 'samsung', 'سامسونگ', 10 ),
			$this->term( 12, 'apple', 'اپل', 10 ),
			$this->term( 20, 'watch', 'ساعت', 0 ),
		);

		$strip = ArchiveView::strip( $current );

		$this->assertCount( 2, $strip );
		$names = array_column( $strip, 'name' );
		sort( $names );
		$this->assertSame( array( 'اپل', 'سامسونگ' ), $names );
		$this->assertFalse( $strip[0]['active'] );
	}

	public function test_strip_leaf_category_shows_siblings_with_active(): void {
		$leaf = $this->term( 12, 'apple', 'اپل', 10 );
		$GLOBALS['jaam_test']['term_list']['product_cat'] = array(
			$this->term( 10, 'mobile-phone', 'گوشی موبایل' ),
			$this->term( 11, 'samsung', 'سامسونگ', 10 ),
			$leaf,
		);

		$strip = ArchiveView::strip( $leaf );

		$this->assertCount( 2, $strip );
		$active = array_filter( $strip, static fn( $i ) => $i['active'] );
		$this->assertCount( 1, $active );
		$this->assertSame( 'اپل', array_values( $active )[0]['name'] );
	}

	public function test_strip_root_shows_top_level_terms(): void {
		$GLOBALS['jaam_test']['term_list']['product_cat'] = array(
			$this->term( 10, 'mobile-phone', 'گوشی موبایل' ),
			$this->term( 20, 'watch', 'ساعت هوشمند' ),
			$this->term( 11, 'samsung', 'سامسونگ', 10 ),
		);

		$strip = ArchiveView::strip( null );

		$this->assertCount( 2, $strip );
		$names = array_column( $strip, 'name' );
		sort( $names );
		$this->assertSame( array( 'ساعت هوشمند', 'گوشی موبایل' ), $names );
	}

	/* ------------------------------------------------------------ chips() */

	public function test_chips_label_every_active_filter(): void {
		$args = array(
			'brand'     => 'سامسونگ',
			'available' => 1,
			'storage'   => '1',
			'ram'       => '8',
			'min'       => 1000000,
			'max'       => 5000000,
			'tax'       => array( 'pa_color' => 'red' ),
		);
		$GLOBALS['jaam_test']['term_list']['pa_color'] = array(
			(object) array( 'term_id' => 1, 'slug' => 'red', 'name' => 'قرمز', 'count' => 1, 'parent' => 0 ),
		);

		$chips  = ArchiveView::chips( $args );
		$labels = array_column( $chips, 'label' );

		$this->assertContains( 'سامسونگ', $labels );
		$this->assertContains( 'فقط موجود', $labels );
		$this->assertContains( 'حافظه ۱ ترابایت', $labels );
		$this->assertContains( 'رم ۸ گیگابایت', $labels );
		$this->assertContains( 'از ۱٬۰۰۰٬۰۰۰ تومان', $labels );
		$this->assertContains( 'تا ۵٬۰۰۰٬۰۰۰ تومان', $labels );
		$this->assertContains( 'قرمز', $labels );
		$this->assertSame( 'f_pa_color', $chips[6]['key'] );
	}

	public function test_has_active_detects_filters_and_query(): void {
		$this->assertFalse( ArchiveView::has_active( array() ) );
		$this->assertTrue( ArchiveView::has_active( array(), 'جستجو' ) );
		$this->assertTrue( ArchiveView::has_active( array( 'brand' => 'x' ) ) );
		$this->assertTrue( ArchiveView::has_active( array( 'tax' => array( 'pa_x' => 'y' ) ) ) );
	}

	/* ----------------------------------------------------------- pager() */

	public function test_pager_empty_for_single_page(): void {
		$this->assertSame( array(), ArchiveView::pager( 1, 1 ) );
		$this->assertSame( array(), ArchiveView::pager( 3, 0 ) );
	}

	public function test_pager_edges_and_gaps(): void {
		// صفحه ۵ از ۱۰: ۱، …، ۴،۵،۶، …، ۱۰
		$mid = ArchiveView::pager( 5, 10 );
		$this->assertSame(
			array(
				array( 'type' => 'n', 'n' => 1 ),
				array( 'type' => 'gap' ),
				array( 'type' => 'n', 'n' => 4 ),
				array( 'type' => 'n', 'n' => 5 ),
				array( 'type' => 'n', 'n' => 6 ),
				array( 'type' => 'gap' ),
				array( 'type' => 'n', 'n' => 10 ),
			),
			$mid
		);

		// نزدیک ابتدا: ۱،۲، …، ۱۰
		$start = ArchiveView::pager( 1, 10 );
		$this->assertSame(
			array(
				array( 'type' => 'n', 'n' => 1 ),
				array( 'type' => 'n', 'n' => 2 ),
				array( 'type' => 'gap' ),
				array( 'type' => 'n', 'n' => 10 ),
			),
			$start
		);
	}

	/* ---------------------------------------------- sort / preserved / extra */

	public function test_sort_options_reference_keys(): void {
		$this->assertSame(
			array( 'default', 'new', 'cheap', 'expensive' ),
			array_column( ArchiveView::sort_options(), 'key' )
		);
	}

	public function test_preserved_params_keeps_query_and_filters(): void {
		$preserved = ArchiveView::preserved_params(
			array(
				'q'       => 'ایفون',
				'brand'   => 'اپل',
				'min'     => 100,
				'view'    => 'list',
				'storage' => '',
				'tax'     => array( 'pa_x' => 'y' ),
				'sort'    => 'cheap',
			)
		);

		$this->assertSame(
			array(
				'q'       => 'ایفون',
				'brand'   => 'اپل',
				'min'     => 100,
				'view'    => 'list',
				'f_pa_x'  => 'y',
			),
			$preserved
		);
		$this->assertArrayNotHasKey( 'sort', $preserved );
		$this->assertArrayNotHasKey( 'storage', $preserved );
	}

	public function test_extra_filters_normalizes_and_dedupes(): void {
		OptionsSchema::update( array( 'shop' => array( 'filter_attrs' => 'pa_connection, connection ,pa_color' ) ) );
		$GLOBALS['jaam_test']['taxonomies'] = array( 'pa_connection', 'pa_color' );

		$this->assertSame( array( 'pa_connection', 'pa_color' ), ArchiveView::extra_filters() );
	}
}
