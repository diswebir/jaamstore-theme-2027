<?php
/**
 * تست‌های واحد اسکیمای تنظیمات قالب (۷ تب داشبورد جم استور).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use PHPUnit\Framework\TestCase;

final class OptionsSchemaTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	public function test_option_key_is_single_option(): void {
		$this->assertSame( 'jaamstore_options', OptionsSchema::OPTION_KEY );
	}

	public function test_has_seven_tabs_in_reference_order(): void {
		$this->assertSame(
			array( 'general', 'contact', 'header', 'home', 'shop', 'orders', 'tools' ),
			array_keys( OptionsSchema::TABS )
		);
		$this->assertCount( 7, OptionsSchema::TABS );
	}

	public function test_defaults_cover_all_tabs_with_expected_counts(): void {
		$defaults = OptionsSchema::defaults();

		$this->assertSame( array_keys( OptionsSchema::TABS ), array_keys( $defaults ) );
		$this->assertCount( 9, $defaults['general'] );
		$this->assertCount( 9, $defaults['contact'] );
		$this->assertCount( 4, $defaults['header'] );
		$this->assertCount( 10, $defaults['home'] );
		$this->assertCount( 8, $defaults['shop'] );
		$this->assertCount( 5, $defaults['orders'] );
		$this->assertSame( array(), $defaults['tools'] );
	}

	public function test_reference_default_values(): void {
		$this->assertSame( 'جم استور', OptionsSchema::get( 'general.brand_name' ) );
		$this->assertSame( '09138008763', OptionsSchema::get( 'contact.support_mobile' ) );
		$this->assertSame( 'hamrahjaam@gmail.com', OptionsSchema::get( 'contact.email' ) );
		$this->assertSame( 'request', OptionsSchema::get( 'orders.mode' ) );
		$this->assertSame( 'JM', OptionsSchema::get( 'orders.order_prefix' ) );
		$this->assertSame( 100, OptionsSchema::get( 'shop.daily_price_per_page' ) );
		$this->assertSame(
			'جستجو در محصولات، برندها و دسته‌بندی‌ها…',
			OptionsSchema::get( 'header.search_placeholder' )
		);
	}

	public function test_get_returns_default_for_missing_key(): void {
		$this->assertSame( 'fallback', OptionsSchema::get( 'does.not.exist', 'fallback' ) );
		$this->assertNull( OptionsSchema::get( 'does.not.exist' ) );
	}

	public function test_ensure_option_seeds_defaults_once(): void {
		OptionsSchema::ensure_option();

		$stored = get_option( OptionsSchema::OPTION_KEY );
		$this->assertIsArray( $stored );
		$this->assertSame( 'جم استور', $stored['general']['brand_name'] );
	}

	public function test_update_roundtrip_with_dot_notation(): void {
		OptionsSchema::update( array( 'general' => array( 'brand_name' => 'فروشگاه تست' ) ) );

		$this->assertSame( 'فروشگاه تست', OptionsSchema::get( 'general.brand_name' ) );
		// بقیه کلیدها به پیش‌فرض برمی‌گردند.
		$this->assertSame( 46, OptionsSchema::get( 'general.logo_height' ) );
	}

	public function test_update_sanitizes_plain_text(): void {
		OptionsSchema::update( array( 'general' => array( 'brand_name' => '<b>قیمت خراب</b>' ) ) );

		$this->assertSame( 'قیمت خراب', OptionsSchema::get( 'general.brand_name' ) );
	}

	public function test_update_sanitizes_rich_fields_with_kses(): void {
		OptionsSchema::update(
			array(
				'general' => array(
					'footer_about' => 'متن <b>غنی</b><script>alert(1)</script>',
				),
			)
		);

		$value = (string) OptionsSchema::get( 'general.footer_about' );

		$this->assertStringContainsString( '<b>غنی</b>', $value );
		$this->assertStringNotContainsString( '<script>', $value );
	}

	public function test_update_casts_bool_and_int_by_default_type(): void {
		OptionsSchema::update(
			array(
				'general' => array(
					'back_to_top'  => false,
					'logo_height'  => '72',
				),
			)
		);

		$this->assertFalse( OptionsSchema::get( 'general.back_to_top' ) );
		$this->assertSame( 72, OptionsSchema::get( 'general.logo_height' ) );
	}

	public function test_update_keeps_nested_contact_social(): void {
		OptionsSchema::update(
			array(
				'contact' => array(
					'social' => array( 'instagram' => 'https://instagram.com/new-account' ),
				),
			)
		);

		$this->assertSame(
			'https://instagram.com/new-account',
			OptionsSchema::get( 'contact.social.instagram' )
		);
	}

	public function test_free_template_allows_arbitrary_tools_keys(): void {
		OptionsSchema::update( array( 'tools' => array( 'backup_note' => 'یادداشت پشتیبان' ) ) );

		$this->assertSame( 'یادداشت پشتیبان', OptionsSchema::get( 'tools.backup_note' ) );
	}

	public function test_reset_tab_restores_defaults_without_touching_other_tabs(): void {
		OptionsSchema::update(
			array(
				'general' => array( 'brand_name' => 'تغییر یافته' ),
				'contact' => array( 'email' => 'new@example.test' ),
			)
		);

		OptionsSchema::reset_tab( 'general' );

		$this->assertSame( 'جم استور', OptionsSchema::get( 'general.brand_name' ) );
		$this->assertSame( 'new@example.test', OptionsSchema::get( 'contact.email' ) );
	}

	public function test_spec_groups_defaults_have_five_reference_groups(): void {
		$groups = OptionsSchema::get( 'shop.spec_groups' );

		$this->assertCount( 5, $groups );
		$this->assertSame( 'صفحه‌نمایش و طراحی', $groups[0]['name'] );
		$this->assertSame( 'سخت‌افزار و حافظه', $groups[1]['name'] );
		$this->assertStringContainsString( 'حافظه داخلی', $groups[1]['keys'] );
	}

	public function test_home_sections_default_order(): void {
		$sections = OptionsSchema::get( 'home.sections' );

		$this->assertSame(
			array( 'hero', 'banners', 'category_row', 'rail_1', 'decision', 'brands', 'rail_2', 'magazine', 'benefits' ),
			array_column( $sections, 'id' )
		);
	}

	/**
	 * محصولات دستی ریل (rail_1.ids) باید به صورت آرایه ذخیره شوند
	 * (قرارداد سریال‌ساز جاوااسکریپت: split رشته «۱,۲» ← آرایه).
	 */
	public function test_rail_manual_ids_persist_as_array(): void {
		OptionsSchema::update(
			array(
				'home' => array(
					'rail_1' => array(
						'source' => 'manual',
						'ids'    => array( '11', '22', '33' ),
					),
				),
			)
		);

		$ids = OptionsSchema::get( 'home.rail_1.ids' );

		$this->assertSame( array( '11', '22', '33' ), $ids );
		$this->assertSame( 'manual', OptionsSchema::get( 'home.rail_1.source' ) );
	}

	/**
	 * شناسهٔ (id) گروه‌های مگامنو هنگام ذخیره نباید گم شود.
	 */
	public function test_megamenu_group_ids_preserved_on_save(): void {
		$group = OptionsSchema::defaults()['header']['megamenu'][0];
		$group['title'] = 'گروه ویرایش‌شده';

		OptionsSchema::update( array( 'header' => array( 'megamenu' => array( $group ) ) ) );

		$saved = OptionsSchema::get( 'header.megamenu' );

		$this->assertCount( 1, $saved );
		$this->assertSame( 'phones', $saved[0]['id'] );
		$this->assertSame( 'گروه ویرایش‌شده', $saved[0]['title'] );
		// ساختار داخلی دست‌نخورده می‌ماند.
		$this->assertNotEmpty( $saved[0]['columns'] );
		$this->assertSame( 'promo-phones', $saved[0]['promo']['style'] );
	}

	/**
	 * جابه‌جایی ترتیب بخش‌های صفحه اصلی (درگ از پنل) باید دقیقاً همان ترتیب را ذخیره کند.
	 */
	public function test_home_sections_reorder_is_persisted(): void {
		$order = array(
			array( 'id' => 'benefits', 'on' => true ),
			array( 'id' => 'hero', 'on' => false ),
		);

		OptionsSchema::update( array( 'home' => array( 'sections' => $order ) ) );

		$sections = OptionsSchema::get( 'home.sections' );

		$this->assertSame( array( 'benefits', 'hero' ), array_column( $sections, 'id' ) );
		$this->assertFalse( $sections[1]['on'] );
	}

	/**
	 * چک‌باکس‌های خاموش (false) از سریال‌ساز باید بی‌اثر ذخیره شوند.
	 */
	public function test_unchecked_nav_item_roundtrips_as_empty(): void {
		OptionsSchema::update(
			array(
				'header' => array(
					'nav_items' => array(
						array( 'title' => 'منو', 'url' => '/x', 'on' => false ),
					),
				),
			)
		);

		$items = OptionsSchema::get( 'header.nav_items' );

		$this->assertCount( 1, $items );
		$this->assertEmpty( $items[0]['on'] );
	}
}
