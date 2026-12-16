<?php
/**
 * تست‌های واحد سازندهٔ بخش‌های صفحهٔ اصلی (فاز ۵).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\Storefront\HomeBuilder;
use PHPUnit\Framework\TestCase;

final class HomeBuilderTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
		MegaMenuResolver::reset();
	}

	protected function tearDown(): void {
		MegaMenuResolver::reset();
	}

	/* ---------------------------------------------------------- sections() */

	public function test_sections_follow_panel_order_and_flags(): void {
		OptionsSchema::update(
			array(
				'home' => array(
					'sections' => array(
						array( 'id' => 'rail_2', 'on' => true ),
						array( 'id' => 'hero', 'on' => false ),
						array( 'id' => 'benefits', 'on' => true ),
					),
				),
			)
		);

		$sections = HomeBuilder::sections();

		$this->assertSame( array( 'rail_2', 'hero', 'benefits' ), array_column( $sections, 'id' ) );
		$this->assertTrue( $sections[0]['on'] );
		$this->assertFalse( HomeBuilder::section_on( 'hero' ) );
		$this->assertTrue( HomeBuilder::section_on( 'benefits' ) );
	}

	/* ------------------------------------------------------------ hero() */

	public function test_hero_defaults_render_four_slides_with_resolved_assets(): void {
		$slides = HomeBuilder::hero();

		$this->assertCount( 4, $slides );
		$this->assertSame( 'studio', $slides[0]['art'] );
		$this->assertStringContainsString( 'store/studio.webp', $slides[0]['image'] );
		$this->assertStringStartsWith( 'http', $slides[0]['url'] );
		$this->assertSame( 'آیفون ۱۷ پرو مکس', $slides[0]['title'] );
	}

	public function test_hero_keeps_absolute_urls_and_skips_empty_titles(): void {
		OptionsSchema::update(
			array(
				'home' => array(
					'hero' => array(
						array(
							'title' => '',
							'url'   => '/skip',
						),
						array(
							'title' => 'کمپین',
							'url'   => 'https://external.test/x',
							'image' => 'https://external.test/a.webp',
						),
					),
				),
			)
		);

		$slides = HomeBuilder::hero();

		$this->assertCount( 1, $slides );
		$this->assertSame( 'https://external.test/x', $slides[0]['url'] );
		$this->assertSame( 'https://external.test/a.webp', $slides[0]['image'] );
	}

	/* ---------------------------------------------------------- banners() */

	public function test_banners_default_pair_and_blank_config_hides_them(): void {
		$banners = HomeBuilder::banners();

		$this->assertArrayHasKey( 'a', $banners );
		$this->assertArrayHasKey( 'b', $banners );
		$this->assertStringContainsString( 'store/max.webp', $banners['a']['image'] );

		// پاک‌سازی کامل متن و تصویر هر دو بنر → بدون خروجی.
		OptionsSchema::update(
			array(
				'home' => array(
					'banners' => array(
						'a' => array(
							'image'  => '',
							'title'  => '',
							'url'    => '',
						),
						'b' => array(
							'image'  => '',
							'title'  => '',
							'url'    => '',
						),
					),
				),
			)
		);
		$this->assertSame( array(), HomeBuilder::banners() );
	}

	/* ------------------------------------------------------------- orbs() */

	public function test_orbs_auto_uses_flagged_terms_sorted_by_order(): void {
		OptionsSchema::update( array( 'home' => array( 'category_row' => array( 'mode' => 'auto' ) ) ) );

		$make = static function ( int $id, string $slug, string $name, int $order, bool $show ): object {
			$term       = (object) array(
				'term_id' => $id,
				'slug'    => $slug,
				'name'    => $name,
				'count'   => 1,
				'parent'  => 0,
			);
			update_term_meta( $id, '_jaam_show_home', $show );
			update_term_meta( $id, '_jaam_home_order', $order );
			update_term_meta( $id, '_jaam_orb_style', 'orange' );

			return $term;
		};

		$GLOBALS['jaam_test']['term_list']['product_cat'] = array(
			$make( 1, 'phones', 'گوشی موبایل', 2, true ),
			$make( 2, 'watch', 'ساعت هوشمند', 1, true ),
			$make( 3, 'hidden', 'پنهان', 0, false ),
		);
		update_term_meta( 1, '_jaam_short_label', 'موبایل' );

		$orbs = HomeBuilder::orbs();

		$this->assertCount( 2, $orbs );
		$this->assertSame( 'ساعت هوشمند', $orbs[0]['title'] );
		$this->assertSame( 'موبایل', $orbs[1]['title'] );
		$this->assertSame( 'orange', $orbs[1]['style'] );
		$this->assertStringContainsString( 'product-category', $orbs[0]['url'] );
	}

	public function test_orbs_fall_back_to_panel_items_when_no_flagged_terms(): void {
		OptionsSchema::update( array( 'home' => array( 'category_row' => array( 'mode' => 'auto' ) ) ) );
		$GLOBALS['jaam_test']['term_list']['product_cat'] = array(
			(object) array( 'term_id' => 1, 'slug' => 'x', 'name' => 'X', 'count' => 0, 'parent' => 0 ),
		);

		$orbs = HomeBuilder::orbs();

		$this->assertNotEmpty( $orbs );
		$this->assertSame( 'گوشی موبایل', $orbs[0]['title'] );
		$this->assertSame( 'orange', $orbs[0]['style'] );
	}

	/* ------------------------------------------------------------- rail() */

	public function test_rail_manual_uses_registered_products_in_order(): void {
		$p1 = new \WC_Product( 51 );
		$p1->set_name( 'محصول اول' );
		$p1->set_price( '1000' );
		$p2 = new \WC_Product( 52 );
		$p2->set_name( 'محصول دوم' );
		$p2->set_price( '2000' );
		$GLOBALS['jaam_test']['wc_products'][51] = $p1;
		$GLOBALS['jaam_test']['wc_products'][52] = $p2;

		OptionsSchema::update(
			array(
				'home' => array(
					'rail_1' => array(
						'source' => 'manual',
						'ids'    => array( 52, 51 ),
						'count'  => 10,
					),
				),
			)
		);

		$rail = HomeBuilder::rail( 'rail_1' );

		$this->assertSame( array( 'محصول دوم', 'محصول اول' ), array_column( $rail['products'], 'name' ) );
		$this->assertNull( $GLOBALS['jaam_test']['last_query'], 'حالت manual نباید WP_Query بزند.' );
	}

	public function test_rail_featured_wires_featured_meta_query(): void {
		$GLOBALS['jaam_test']['query_posts'] = array( (object) array( 'ID' => 61 ) );
		$GLOBALS['jaam_test']['query_found']  = 1;
		$product                             = new \WC_Product( 61 );
		$product->set_name( 'ویژه' );
		$product->set_price( '500' );
		$GLOBALS['jaam_test']['wc_products'][61] = $product;

		OptionsSchema::update(
			array(
				'home' => array(
					'rail_1' => array(
						'source' => 'featured',
						'count'  => 5,
					),
				),
			)
		);

		$rail = HomeBuilder::rail( 'rail_1' );

		$this->assertCount( 1, $rail['products'] );
		$this->assertArrayHasKey(
			'jaam_featured',
			$GLOBALS['jaam_test']['last_query']['meta_query'],
			'منبع featured باید فیلتر _featured را اعمال کند.'
		);
	}

	public function test_rail_sale_and_new_sources(): void {
		OptionsSchema::update(
			array(
				'home' => array(
					'rail_2' => array(
						'source' => 'sale',
						'count'  => 4,
					),
				),
			)
		);
		HomeBuilder::rail( 'rail_2' );
		$this->assertArrayHasKey( 'jaam_sale', $GLOBALS['jaam_test']['last_query']['meta_query'] );

		OptionsSchema::update(
			array(
				'home' => array(
					'rail_2' => array(
						'source' => 'new',
						'count'  => 4,
					),
				),
			)
		);
		HomeBuilder::rail( 'rail_2' );
		$this->assertSame( array( 'date' => 'DESC' ), $GLOBALS['jaam_test']['last_query']['orderby'] );
	}

	public function test_rail_category_source_sets_tax_query_and_empty_returns_products(): void {
		OptionsSchema::update(
			array(
				'home' => array(
					'rail_2' => array(
						'source'   => 'category',
						'category' => 'janebi',
						'count'    => 8,
					),
				),
			)
		);
		HomeBuilder::rail( 'rail_2' );

		$tax = $GLOBALS['jaam_test']['last_query']['tax_query'];
		$this->assertSame( 'janebi', $tax[0]['terms'] );

		// بدون هیچ محصولی → خروجی خالی بدون خطا.
		$GLOBALS['jaam_test']['query_posts'] = array();
		$GLOBALS['jaam_test']['query_found']  = 0;
		$empty                               = HomeBuilder::rail( 'rail_2' );
		$this->assertSame( array(), $empty['products'] );
	}

	/* ----------------------------------------------------------- brands() */

	public function test_brands_auto_returns_children_of_preferred_parent(): void {
		$all = array(
			(object) array( 'term_id' => 10, 'slug' => 'mobile-phone', 'name' => 'گوشی موبایل', 'count' => 1, 'parent' => 0 ),
			(object) array( 'term_id' => 11, 'slug' => 'samsung', 'name' => 'گوشی سامسونگ', 'count' => 1, 'parent' => 10 ),
			(object) array( 'term_id' => 12, 'slug' => 'apple', 'name' => 'گوشی اپل', 'count' => 1, 'parent' => 10 ),
			(object) array( 'term_id' => 20, 'slug' => 'other', 'name' => 'دیگر', 'count' => 1, 'parent' => 0 ),
			(object) array( 'term_id' => 21, 'slug' => 'other-kid', 'name' => 'زیرمجموعه', 'count' => 1, 'parent' => 20 ),
		);
		$GLOBALS['jaam_test']['term_list']['product_cat'] = $all;

		$brands = HomeBuilder::brands();

		$this->assertCount( 2, $brands['items'] );
		// ترتیب الفبایی طبیعی: «اپل» قبل از «سامسونگ»؛ پیشوند «گوشی » حذف شده است.
		$this->assertSame( array( 'اپل', 'سامسونگ' ), array_column( $brands['items'], 'name' ) );
		$this->assertStringContainsString( 'product-category/apple', $brands['items'][0]['url'] );
	}

	public function test_brands_manual_items(): void {
		OptionsSchema::update(
			array(
				'home' => array(
					'brands' => array(
						'mode'  => 'manual',
						'items' => array(
							array( 'title' => 'شیائومی', 'url' => '/product-category/xiaomi' ),
						),
					),
				),
			)
		);

		$brands = HomeBuilder::brands();

		$this->assertCount( 1, $brands['items'] );
		$this->assertSame( 'شیائومی', $brands['items'][0]['name'] );
		$this->assertStringContainsString( 'xiaomi', $brands['items'][0]['url'] );
	}

	/* --------------------------------------------------------- magazine() */

	public function test_magazine_empty_and_with_posts(): void {
		$GLOBALS['jaam_test']['query_posts'] = array();
		$GLOBALS['jaam_test']['query_found']  = 0;
		$this->assertSame( array(), HomeBuilder::magazine() );

		$GLOBALS['jaam_test']['query_posts'] = array(
			(object) array(
				'ID'            => 7,
				'post_title'    => 'بررسی گلکسی',
				'post_excerpt'  => 'خلاصه مقاله',
				'post_content'  => '',
				'post_date'     => '2026-12-15 10:00:00',
				'post_category' => array( 3 ),
			),
		);
		$GLOBALS['jaam_test']['query_found'] = 1;
		update_post_meta(
			7,
			'_terms_category',
			array(
				(object) array(
					'term_id' => 3,
					'slug'    => 'review',
					'name'    => 'نقد و بررسی',
					'count'   => 1,
					'parent'  => 0,
				),
			)
		);

		$posts = HomeBuilder::magazine();

		$this->assertCount( 1, $posts );
		$this->assertSame( 'بررسی گلکسی', $posts[0]['title'] );
		$this->assertSame( 'نقد و بررسی', $posts[0]['tag'] );
		$this->assertStringContainsString( '۱۴۰۵', $posts[0]['date'] );
		$this->assertStringContainsString( 'آذر', $posts[0]['date'] );
	}

	public function test_jalali_date_known_values(): void {
		$this->assertSame( '۲۴ آذر ۱۴۰۵', HomeBuilder::jalali_date( '2026-12-15' ) );
		$this->assertSame( '۲۳ فروردین ۱۳۹۵', HomeBuilder::jalali_date( '2016-04-11' ) );
		$this->assertSame( '', HomeBuilder::jalali_date( 'not-a-date' ) );
	}

	/* ------------------------------------------- note / decision / benefits */

	public function test_note_respects_panel_toggle(): void {
		$on = HomeBuilder::note();
		$this->assertTrue( $on['on'] );

		OptionsSchema::update( array( 'general' => array( 'catalog_note_on' => false ) ) );
		$this->assertFalse( HomeBuilder::note()['on'] );
	}

	public function test_decision_links_resolve_system_urls(): void {
		$decision = HomeBuilder::decision();

		$this->assertStringContainsString( '/compare', $decision['compare']['url'] );
		$this->assertStringContainsString( 'daily-price', $decision['price']['url'] );
		$this->assertStringContainsString( 'store/lilac.webp', $decision['compare']['image_a'] );
	}

	public function test_benefits_defaults_have_icons_and_urls(): void {
		$benefits = HomeBuilder::benefits();

		$this->assertCount( 4, $benefits );
		$this->assertSame( 'Truck', $benefits[0]['icon'] );
		$this->assertStringStartsWith( 'http', $benefits[0]['url'] );
	}
}
