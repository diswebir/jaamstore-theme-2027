<?php
/**
 * تست یکپارچه MegaMenuResolver روی هارنس وردپرس جعلی (فاز ۴ گام‌های ۲ و ۳):
 * حالت auto متصل به دسته مادر، پرچم داینامیک «بدون محصول»، حالت manual،
 * گروه غیرفعال، فال‌بک دسته‌های سطح‌یک و ساخت نوار دسکتاپ.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Navigation\MegaMenuResolver;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class MegaMenuTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		$GLOBALS['jaam_fake_terms'] = [
			1 => [ 'term_id' => 1, 'slug' => 'mobile', 'name' => 'موبایل', 'parent' => 0, 'count' => 9 ],
			2 => [ 'term_id' => 2, 'slug' => 'apple-phones', 'name' => 'گوشی اپل', 'parent' => 1, 'count' => 4 ],
			3 => [ 'term_id' => 3, 'slug' => 'ramm', 'name' => 'رم و حافظه', 'parent' => 1, 'count' => 0 ],
			4 => [ 'term_id' => 4, 'slug' => 'accessories', 'name' => 'لوازم جانبی', 'parent' => 0, 'count' => 7 ],
			5 => [ 'term_id' => 5, 'slug' => 'guard', 'name' => 'گارد و قاب', 'parent' => 4, 'count' => 0 ],
		];
	}

	/** تنظیمات هدر نمونه: یک گروه auto، یک مجله manual و یک گروه غیرفعال. */
	private function header_settings(): array {
		return [
			'search_placeholder'   => 'جستجو…',
			'search_suggestions'   => [],
			'desktop_bar_items'    => [
				[ 'label' => 'فروشگاه', 'url' => '/shop', 'enabled' => 1 ],
				[ 'label' => 'لیست قیمت', 'url' => '/daily-price', 'enabled' => 1 ],
				[ 'label' => 'مقایسه محصولات', 'url' => '/compare', 'enabled' => 1 ],
				[ 'label' => 'مجله جم', 'url' => '/blog', 'enabled' => 1 ],
			],
			'megamenu'             => [
				[
					'enabled'          => 1,
					'title'            => 'گوشی موبایل',
					'icon'             => 'smartphone',
					'href'             => '',
					'mode'             => 'auto',
					'auto_category_id' => 1,
					'columns'          => [
						[
							'title' => 'بر اساس قیمت',
							'links' => [
								[ 'label' => 'تا ۵۰ میلیون تومان', 'url' => '/shop?max=50000000' ],
							],
						],
					],
					'promo'            => [
						'label' => 'خانواده اپل',
						'title' => 'سری آیفون ۱۷',
						'image' => 'store:orange',
						'style' => 'promo-phones',
						'href'  => '/shop?q=آیفون+۱۷',
					],
				],
				[
					'enabled'          => 1,
					'title'            => 'مجله جم',
					'icon'             => 'book-open',
					'href'             => '/blog',
					'mode'             => 'manual',
					'auto_category_id' => 0,
					'columns'          => [
						[
							'title' => 'موضوعات',
							'links' => [
								[ 'label' => 'گارد و قاب', 'url' => '/product-category/guard/' ],
								[ 'label' => 'وبلاگ', 'url' => '/blog' ],
							],
						],
					],
					'promo'            => [
						'label' => 'از مجله جم',
						'title' => 'مجله جم را بخوانید',
						'image' => 'store:buds',
						'style' => 'promo-journal',
						'href'  => '/blog',
					],
				],
				[
					'enabled'          => 0,
					'title'            => 'گروه خاموش',
					'icon'             => 'smartphone',
					'href'             => '',
					'mode'             => 'manual',
					'auto_category_id' => 0,
					'columns'          => [],
					'promo'            => [],
				],
			],
		];
	}

	public function test_auto_group_builds_children_column_from_parent_category(): void {
		$resolved = MegaMenuResolver::resolve( $this->header_settings() );
		$groups   = $resolved['groups'];

		self::assertCount( 2, $groups, 'گروه غیرفعال باید حذف شود.' );
		$auto = $groups[0];

		// ستون اول داینامیک از زیردسته‌های دسته مادر (موبایل).
		self::assertSame( 'موبایل', $auto['columns'][0]['title'] );
		$labels = array_column( $auto['columns'][0]['links'], 'label' );
		self::assertSame( [ 'گوشی اپل', 'رم و حافظه' ], $labels );

		// پرچم «بدون محصول» از شمارنده واقعی دسته.
		self::assertFalse( $auto['columns'][0]['links'][0]['empty'] );
		self::assertTrue( $auto['columns'][0]['links'][1]['empty'] );

		// ستون دستی تنظیمات بعد از ستون خودکار می‌آید.
		self::assertSame( 'بر اساس قیمت', $auto['columns'][1]['title'] );

		// href گروه از دسته خودکار می‌آید.
		self::assertStringContainsString( 'mobile', $auto['href'] );

		// پرومو: تصویر استودیویی و CTA غیرمجله.
		self::assertNotNull( $auto['promo'] );
		self::assertStringContainsString( 'orange.webp', $auto['promo']['image'] );
		self::assertSame( 'سری آیفون ۱۷', $auto['promo']['title'] );
		self::assertSame( 'مشاهده مدل‌ها', $auto['promo']['cta'] );

		self::assertSame( 'همهٔ گوشی موبایل', $auto['heading'] );
		self::assertSame( 'همه محصولات این دسته', $auto['drawer_first'] );
		self::assertFalse( $auto['is_journal'] );
	}

	public function test_manual_journal_group_marks_empty_from_real_category_counts(): void {
		$resolved = MegaMenuResolver::resolve( $this->header_settings() );
		$journal  = $resolved['groups'][1];

		self::assertTrue( $journal['is_journal'] );
		self::assertSame( 'همه مقاله‌ها', $journal['heading'] );
		self::assertSame( 'تمام مقالات', $journal['drawer_first'] );
		self::assertSame( 'مشاهده مقاله', $journal['promo']['cta'] );
		self::assertSame( '/blog', $journal['href'] );

		// لینک دستی به دسته خالی ووکامرس (guard با count صفر) پرچم می‌گیرد.
		self::assertTrue( $journal['columns'][0]['links'][0]['empty'] );
		self::assertFalse( $journal['columns'][0]['links'][1]['empty'] );
	}

	public function test_desktop_bar_uses_groups_and_links(): void {
		$resolved = MegaMenuResolver::resolve( $this->header_settings() );
		$bar      = $resolved['bar'];

		$labels = array_map( static fn( $row ) => $row['label'], $bar );
		self::assertSame(
			[ 'فروشگاه', 'گوشی موبایل', 'لیست قیمت', 'مقایسه محصولات', 'مجله جم' ],
			$labels
		);
		self::assertSame( 'group', $bar[1]['type'] );
		self::assertSame( 'group', $bar[4]['type'], 'مجله باید دکمه گروه باشد، نه لینک ساده.' );
		self::assertSame( 'compare-nav', $bar[3]['class'] );
	}

	public function test_invalid_auto_category_falls_back_to_manual_columns(): void {
		$settings                        = $this->header_settings();
		$settings['megamenu'][0]['auto_category_id'] = 999;

		$resolved = MegaMenuResolver::resolve( $settings );
		$auto     = $resolved['groups'][0];

		// دسته نامعتبر: ستون خودکار ساخته نمی‌شود و فقط ستون دستی می‌ماند.
		self::assertCount( 1, $auto['columns'] );
		self::assertSame( 'بر اساس قیمت', $auto['columns'][0]['title'] );
	}

	public function test_group_without_columns_falls_back_to_top_level_categories(): void {
		$settings = $this->header_settings();
		$settings['megamenu'][0]['auto_category_id'] = 0;
		$settings['megamenu'][0]['columns']          = [];

		$resolved = MegaMenuResolver::resolve( $settings );
		$auto     = $resolved['groups'][0];

		self::assertSame( 'دسته‌بندی‌ها', $auto['columns'][0]['title'] );
		$labels = array_column( $auto['columns'][0]['links'], 'label' );
		self::assertSame( [ 'موبایل', 'لوازم جانبی' ], $labels );
	}

	public function test_resolve_without_argument_reads_saved_options(): void {
		// بدون تنظیمات ذخیره‌شده، پیش‌فرض‌های تب «هدر» (۵ گروه فعال) برمی‌گردند.
		$GLOBALS['jaam_test_options'] = [];

		$resolved = MegaMenuResolver::resolve();

		self::assertGreaterThanOrEqual( 1, count( $resolved['groups'] ) );
		self::assertSame( 'گوشی موبایل', $resolved['groups'][0]['title'] );
	}
}
