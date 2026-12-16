<?php
/**
 * تست‌های واحد منبع ناوبری (مگامنو، نگاشت URL، فهرست‌ها).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Navigation\MegaMenuResolver;
use PHPUnit\Framework\TestCase;

final class MegaMenuResolverTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
		MegaMenuResolver::reset();
	}

	protected function tearDown(): void {
		MegaMenuResolver::reset();
	}

	/* ------------------------------------------------------------- url() */

	public function test_url_maps_compare_page_from_page_map(): void {
		$GLOBALS['jaam_test']['pages'][] = array(
			'ID'         => 21,
			'post_name'  => 'مقایسه-محصولات',
			'post_type'  => 'page',
			'post_title' => 'مقایسه محصولات',
		);
		$GLOBALS['jaam_test']['permalink'][21] = 'https://example.test/compare/';

		$this->assertSame( 'https://example.test/compare/', MegaMenuResolver::url( '/compare' ) );
	}

	public function test_url_appends_query_string(): void {
		$GLOBALS['jaam_test']['pages'][] = array(
			'ID'        => 22,
			'post_name' => 'همه-دسته-بندی-ها',
			'post_type' => 'page',
		);
		$GLOBALS['jaam_test']['permalink'][22] = 'https://example.test/categories/';

		$this->assertSame(
			'https://example.test/categories/?mode=grid',
			MegaMenuResolver::url( '/categories?mode=grid' )
		);
	}

	public function test_url_resolves_product_category_term(): void {
		$GLOBALS['jaam_test']['term_list']['product_cat'][] = (object) array(
			'term_id' => 7,
			'slug'    => 'mobile-phone',
			'name'    => 'گوشی موبایل',
			'count'   => 3,
			'parent'  => 0,
		);

		$this->assertSame(
			home_url( '/product-category/mobile-phone' ),
			MegaMenuResolver::url( '/product-category/mobile-phone' )
		);
	}

	public function test_url_uses_wc_shop_page(): void {
		$GLOBALS['jaam_test']['wc_pages']['shop'] = 30;
		$GLOBALS['jaam_test']['permalink'][30]   = 'https://example.test/shop/';

		$this->assertSame( 'https://example.test/shop/', MegaMenuResolver::url( '/shop' ) );
	}

	public function test_url_falls_back_to_home_for_unknown_paths(): void {
		$this->assertSame( home_url( '/totally-unknown' ), MegaMenuResolver::url( '/totally-unknown' ) );
	}

	/* ------------------------------------------------------- nav_items() */

	public function test_nav_items_skips_disabled_and_marks_trigger(): void {
		OptionsSchema::update(
			array(
				'header' => array(
					'nav_items' => array(
						array( 'title' => 'دسته‌بندی کالاها', 'url' => '/categories', 'on' => 1 ),
						array( 'title' => 'فروشگاه', 'url' => '/shop', 'on' => 1 ),
						array( 'title' => 'پنهان', 'url' => '/faq', 'on' => 0 ),
					),
				),
			)
		);

		$items = MegaMenuResolver::nav_items();

		$this->assertCount( 2, $items );
		$this->assertTrue( $items[0]['trigger'] );
		$this->assertSame( '/categories', $items[0]['path'] );
		$this->assertFalse( $items[1]['trigger'] );
		$this->assertSame( 'فروشگاه', $items[1]['title'] );
	}

	/* ------------------------------------------------------------ menus() */

	public function test_shortcuts_fall_back_to_defaults_without_menu(): void {
		$shortcuts = MegaMenuResolver::shortcuts();

		$this->assertCount( 4, $shortcuts );
		$this->assertSame( 'فروشگاه', $shortcuts[0]['title'] );
		$this->assertSame( 'مقایسه محصولات', $shortcuts[3]['title'] );
		$this->assertStringStartsWith( 'http', $shortcuts[0]['url'] );
	}

	public function test_shortcuts_prefer_classic_menu_location(): void {
		$GLOBALS['jaam_test']['menu_locations']['mobile_shortcuts'] = 4;
		$GLOBALS['jaam_test']['menus'][4]                          = (object) array(
			'term_id' => 4,
			'name'    => 'میانبرها',
		);
		$GLOBALS['jaam_test']['menu_items'][4] = array(
			(object) array(
				'menu_item_parent' => 0,
				'title'            => 'آرشیو',
				'url'              => 'https://example.test/archive/',
			),
			(object) array(
				'menu_item_parent' => 4,
				'title'            => 'زیرمجموعه',
				'url'              => 'https://example.test/child/',
			),
		);

		$shortcuts = MegaMenuResolver::shortcuts();

		$this->assertCount( 1, $shortcuts );
		$this->assertSame( 'آرشیو', $shortcuts[0]['title'] );
		$this->assertSame( 'https://example.test/archive/', $shortcuts[0]['url'] );
	}

	public function test_help_links_defaults_order(): void {
		$help = MegaMenuResolver::help_links();

		$this->assertSame(
			array( 'پیگیری سفارش', 'سوالات متداول', 'قوانین و مقررات', 'مجوزهای فروشگاه', 'ارتباط با ما' ),
			array_column( $help, 'title' )
		);
	}

	public function test_quick_links_defaults_include_magazine_and_account(): void {
		$quick = MegaMenuResolver::quick_links();
		$titles = array_column( $quick, 'title' );

		$this->assertContains( 'مجله جم', $titles );
		$this->assertContains( 'حساب کاربری', $titles );
	}

	/* ----------------------------------------------------------- groups() */

	public function test_manual_columns_resolve_urls_and_mark_empty_badges(): void {
		OptionsSchema::update(
			array(
				'header' => array(
					'megamenu' => array(
						array(
							'id'      => 'phones',
							'title'   => 'گوشی موبایل',
							'icon'    => 'Smartphone',
							'url'     => '/product-category/mobile-phone',
							'all'     => 'مشاهده همه',
							'mode'    => 'manual',
							'columns' => array(
								array(
									'title' => 'دسته‌ها',
									'links' => array(
										array( 'title' => 'خالی', 'url' => '/product-category/empty-cat' ),
										array( 'title' => 'پر', 'url' => '/product-category/full-cat' ),
										array( 'title' => 'برگه', 'url' => '/faq' ),
									),
								),
							),
						),
					),
				),
			)
		);

		$GLOBALS['jaam_test']['term_list']['product_cat'][] = (object) array(
			'term_id' => 1, 'slug' => 'empty-cat', 'name' => 'خالی', 'count' => 0, 'parent' => 0,
		);
		$GLOBALS['jaam_test']['term_list']['product_cat'][] = (object) array(
			'term_id' => 2, 'slug' => 'full-cat', 'name' => 'پر', 'count' => 5, 'parent' => 0,
		);

		$groups = MegaMenuResolver::groups();
		$links  = $groups[0]['columns'][0]['links'];

		$this->assertCount( 1, $groups );
		$this->assertTrue( $links[0]['badge'], 'دستهٔ خالی باید برچسب بگیرد' );
		$this->assertFalse( $links[1]['badge'] );
		$this->assertFalse( $links[2]['badge'] );
		$this->assertStringStartsWith( 'http', $links[2]['url'] );
	}

	public function test_auto_mode_builds_live_children_columns(): void {
		OptionsSchema::update(
			array(
				'header' => array(
					'megamenu' => array(
						array(
							'id'          => 'phones',
							'title'       => 'گوشی موبایل',
							'mode'        => 'auto',
							'auto_parent' => 'mobile-phone',
							'url'         => '/product-category/mobile-phone',
							'all'         => 'مشاهده همه',
							'columns'     => array(
								array(
									'title' => 'دستی',
									'links' => array( array( 'title' => 'باید نادیده گرفته شود', 'url' => '/x' ) ),
								),
							),
						),
					),
				),
			)
		);

		$GLOBALS['jaam_test']['term_list']['product_cat'][] = (object) array(
			'term_id' => 10, 'slug' => 'mobile-phone', 'name' => 'گوشی موبایل', 'count' => 1, 'parent' => 0,
		);
		$GLOBALS['jaam_test']['term_list']['product_cat'][] = (object) array(
			'term_id' => 11, 'slug' => 'samsung-phone', 'name' => 'سامسونگ', 'count' => 3, 'parent' => 10,
		);
		$GLOBALS['jaam_test']['term_list']['product_cat'][] = (object) array(
			'term_id' => 12, 'slug' => 'audio', 'name' => 'لوازم صوتی', 'count' => 0, 'parent' => 10,
		);

		$groups = MegaMenuResolver::groups();
		$links  = $groups[0]['columns'][0]['links'];

		$this->assertSame( 'گوشی موبایل', $groups[0]['columns'][0]['title'] );
		$this->assertCount( 2, $links );
		$this->assertSame( 'سامسونگ', $links[0]['title'] );
		$this->assertFalse( $links[0]['badge'] );
		$this->assertTrue( $links[1]['badge'], 'زیردستهٔ خالی در حالت auto برچسب می‌گیرد' );
	}

	public function test_badge_option_disables_empty_labels(): void {
		OptionsSchema::update(
			array(
				'header' => array(
					'megamenu_badge' => false,
					'megamenu'       => array(
						array(
							'id'      => 'x',
							'title'   => 'X',
							'mode'    => 'manual',
							'columns' => array(
								array(
									'title' => '',
									'links' => array( array( 'title' => 'خالی', 'url' => '/product-category/empty-cat' ) ),
								),
							),
						),
					),
				),
			)
		);

		$GLOBALS['jaam_test']['term_list']['product_cat'][] = (object) array(
			'term_id' => 1, 'slug' => 'empty-cat', 'name' => 'خالی', 'count' => 0, 'parent' => 0,
		);

		$groups = MegaMenuResolver::groups();

		$this->assertFalse( $groups[0]['columns'][0]['links'][0]['badge'] );
		$this->assertFalse( MegaMenuResolver::badge_enabled() );
	}

	public function test_journal_group_uses_dynamic_posts_when_available(): void {
		OptionsSchema::update(
			array(
				'header' => array(
					'megamenu' => array(
						array(
							'id'      => 'journal',
							'title'   => 'مجله جم',
							'icon'    => 'BookOpen',
							'url'     => '/blog',
							'all'     => 'همه مقاله‌ها',
							'mode'    => 'manual',
							'columns' => array(
								array(
									'title' => 'دستی',
									'links' => array( array( 'title' => 'قدیمی', 'url' => '/blog/old' ) ),
								),
							),
						),
					),
				),
			)
		);

		$GLOBALS['jaam_test']['posts'][5] = array(
			'post_title'   => 'بررسی گلکسی S26',
			'post_name'    => 'galaxy-s26',
			'post_category' => array( 2 ),
		);
		$GLOBALS['jaam_test']['permalink'][5] = 'https://example.test/blog/galaxy-s26/';

		$GLOBALS['jaam_test']['term_list']['category'][] = (object) array(
			'term_id' => 2, 'slug' => 'review', 'name' => 'نقد و بررسی', 'count' => 1, 'parent' => 0,
		);
		$GLOBALS['jaam_test']['term_list']['category'][] = (object) array(
			'term_id' => 1, 'slug' => 'uncategorized', 'name' => 'دسته‌بندی نشده', 'count' => 1, 'parent' => 0,
		);

		$groups  = MegaMenuResolver::groups();
		$titles  = array_column( $groups[0]['columns'], 'title' );

		$this->assertContains( 'موضوعات', $titles );
		$this->assertContains( 'نقد و بررسی', $titles );
		$this->assertNotContains( 'دستی', $titles, 'ستون دستی با مقالات جایگزین می‌شود' );
	}

	public function test_journal_falls_back_to_manual_without_posts(): void {
		OptionsSchema::update(
			array(
				'header' => array(
					'megamenu' => array(
						array(
							'id'      => 'journal',
							'title'   => 'مجله جم',
							'url'     => '/blog',
							'all'     => 'همه مقاله‌ها',
							'mode'    => 'manual',
							'columns' => array(
								array(
									'title' => 'دستی',
									'links' => array( array( 'title' => 'مقالهٔ قدیمی', 'url' => '/blog/old' ) ),
								),
							),
						),
					),
				),
			)
		);

		$groups = MegaMenuResolver::groups();

		$this->assertSame( 'دستی', $groups[0]['columns'][0]['title'] );
	}

	/* --------------------------------------------------- support/social() */

	public function test_support_reads_contact_tab(): void {
		OptionsSchema::update(
			array(
				'contact' => array(
					'support_mobile' => '09120000000',
					'support_label'  => '۰۹۱۲ ۰۰۰ ۰۰۰۰',
				),
			)
		);

		$support = MegaMenuResolver::support();

		$this->assertSame( '09120000000', $support['mobile'] );
		$this->assertSame( '۰۹۱۲ ۰۰۰ ۰۰۰۰', $support['label'] );
	}

	public function test_social_skips_empty_and_labels_include_brand(): void {
		$social = MegaMenuResolver::social();

		$this->assertNotEmpty( $social );
		$this->assertSame( 'instagram', $social[0]['key'] );
		$this->assertStringContainsString( 'جم استور', $social[0]['label'] );
		foreach ( $social as $item ) {
			$this->assertNotSame( '', $item['url'] );
		}
	}

	/* -------------------------------------------------------- suggested() */

	public function test_suggested_builds_shop_query_urls(): void {
		$suggested = MegaMenuResolver::suggested();

		$this->assertNotEmpty( $suggested );
		$this->assertStringContainsString( 'q=', $suggested[0]['url'] );
		$this->assertStringContainsString( 'آیفون', rawurldecode( $suggested[0]['url'] ) );
	}
}
