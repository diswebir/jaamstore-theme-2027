<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use PHPUnit\Framework\TestCase;

final class OptionsSchemaTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		unset( $GLOBALS['jaam_test_options']['jaamstore_options'] );
	}

	public function test_sections_are_the_seven_dashboard_tabs(): void {
		self::assertSame(
			[ 'general', 'contact', 'header', 'homepage', 'shop', 'orders', 'tools' ],
			array_keys( OptionsSchema::sections() )
		);
	}

	public function test_defaults_have_all_sections_and_reference_contact(): void {
		$defaults = OptionsSchema::defaults();
		foreach ( [ 'general', 'contact', 'header', 'homepage', 'shop', 'orders', 'tools' ] as $section ) {
			self::assertArrayHasKey( $section, $defaults, $section );
		}
		self::assertSame( 'جم استور', $defaults['general']['brand_name'] );
		self::assertSame( '09138008763', $defaults['contact']['mobile'] );
		self::assertSame( '03132245500', $defaults['contact']['phone'] );
		self::assertSame( 'hamrahjaam@gmail.com', $defaults['contact']['email'] );
		self::assertNotEmpty( $defaults['header']['search_suggestions'] );
		self::assertNotEmpty( $defaults['header']['desktop_bar_items'] );
		self::assertNotEmpty( $defaults['header']['megamenu'] );
		self::assertSame( 'گوشی موبایل', $defaults['header']['megamenu'][0]['title'] );
		self::assertNotEmpty( $defaults['homepage']['slides'] );
		self::assertNotEmpty( $defaults['homepage']['benefits'] );
		self::assertSame( [ 'brand' => '', 'storage' => '', 'ram' => '', 'color' => '' ], $defaults['shop']['attribute_map'] );
		self::assertSame( 'request', $defaults['orders']['mode'] );
	}

	public function test_sanitize_section_only_keeps_known_fields(): void {
		$clean = OptionsSchema::sanitize_section( 'general', [
			'brand_name' => '  فروشگاه <b>تست</b>  ',
			'unknown_key' => 'x',
			'back_to_top' => '1',
		], false );
		self::assertSame( 'فروشگاه تست', $clean['brand_name'] );
		self::assertArrayNotHasKey( 'unknown_key', $clean );
		self::assertSame( 1, $clean['back_to_top'] );
		// فیلدهای ارسال‌نشده در مسیر import (from_form=false) پیش‌فرض را نگه می‌دارند.
		self::assertSame( 'جم استور', OptionsSchema::sanitize_section( 'general', [], false )['brand_name'] );
		// در فرم واقعی، چک‌باکس غایب یعنی خاموش.
		self::assertSame( 0, OptionsSchema::sanitize_section( 'general', [], true )['back_to_top'] );
	}

	public function test_update_and_reset_section_round_trip(): void {
		$clean = OptionsSchema::sanitize_section( 'general', [ 'brand_name' => 'قبل از بازنشانی', 'back_to_top' => '1' ], false );
		self::assertTrue( OptionsSchema::update_section( 'general', $clean ) );
		self::assertSame( 'قبل از بازنشانی', OptionsSchema::get_section( 'general' )['brand_name'] );
		self::assertTrue( OptionsSchema::reset_section( 'general' ) );
		self::assertSame( 'جم استور', OptionsSchema::get_section( 'general' )['brand_name'] );
		self::assertFalse( OptionsSchema::update_section( 'nope', [] ) );
	}

	public function test_export_and_import_round_trip(): void {
		$clean = OptionsSchema::sanitize_section( 'contact', [ 'mobile' => '09120000000' ], false );
		OptionsSchema::update_section( 'contact', $clean );

		$json = OptionsSchema::export_json();
		$decoded = json_decode( $json, true );
		self::assertIsArray( $decoded );
		self::assertArrayHasKey( 'general', $decoded );
		self::assertSame( '09120000000', $decoded['contact']['mobile'] );

		$imported = OptionsSchema::sanitize_import( $json );
		self::assertIsArray( $imported );
		self::assertSame( '09120000000', $imported['contact']['mobile'] );
	}

	public function test_import_rejects_invalid_json(): void {
		self::assertNull( OptionsSchema::sanitize_import( '{invalid' ) );
		self::assertNull( OptionsSchema::sanitize_import( '"just a string"' ) );
	}

	public function test_sanitize_image_value_allowlist(): void {
		self::assertSame( 'store:orange', OptionsSchema::sanitize_image_value( 'store:orange' ) );
		self::assertSame( '', OptionsSchema::sanitize_image_value( 'store:not-a-preset' ) );
		self::assertSame( 'fallback:product-iphone.png', OptionsSchema::sanitize_image_value( 'fallback:product-iphone.png' ) );
		self::assertSame( '', OptionsSchema::sanitize_image_value( 'fallback:evil.png' ) );
		self::assertSame( '123', OptionsSchema::sanitize_image_value( 123 ) );
		self::assertSame( '', OptionsSchema::sanitize_image_value( 0 ) );
		self::assertSame( 'https://example.com/a.jpg', OptionsSchema::sanitize_image_value( 'https://example.com/a.jpg' ) );
		self::assertSame( '', OptionsSchema::sanitize_image_value( 'javascript:alert(1)' ) );
		self::assertSame( '', OptionsSchema::sanitize_image_value( '../../etc/passwd' ) );
	}

	public function test_update_section_unchanged_value_is_success(): void {
		// update_option استاب (مثل وردپرس واقعی) روی مقدار یکسان false می‌دهد؛
		// update_section نباید آن را خطای ذخیره نشان دهد.
		$clean = OptionsSchema::sanitize_section( 'general', [ 'brand_name' => 'ثابت', 'back_to_top' => '1' ], false );
		self::assertTrue( OptionsSchema::update_section( 'general', $clean ) );
		self::assertTrue( OptionsSchema::update_section( 'general', $clean ) );
		self::assertTrue( OptionsSchema::reset_section( 'general' ) );
		// بازنشانی دوباره (مقدار از قبل پیش‌فرض است) هم باید موفق باشد.
		self::assertTrue( OptionsSchema::reset_section( 'general' ) );
	}

	public function test_sanitize_general_logo_and_favicon_are_image_values(): void {
		$clean = OptionsSchema::sanitize_section( 'general', [
			'logo_url' => 'store:orange',
			'favicon_url' => '456',
			'logo_id' => 999,
		], false );
		// مقدار استودیویی حفظ می‌شود و چون عددی نیست، logo_id از آن مشتق نمی‌شود.
		self::assertSame( 'store:orange', $clean['logo_url'] );
		self::assertSame( 0, $clean['logo_id'] );
		// شناسه رسانه عددی در URL می‌ماند (favicon_id حذف شد؛ هرگز مصرف نمی‌شد).
		self::assertSame( '456', $clean['favicon_url'] );
		self::assertArrayNotHasKey( 'favicon_id', $clean );

		$media = OptionsSchema::sanitize_section( 'general', [ 'logo_url' => '123' ], false );
		self::assertSame( '123', $media['logo_url'] );
		self::assertSame( 123, $media['logo_id'] );

		$evil = OptionsSchema::sanitize_section( 'general', [
			'logo_url' => 'javascript:alert(1)',
			'favicon_url' => 'store:not-a-preset',
		], false );
		self::assertSame( '', $evil['logo_url'] );
		self::assertSame( '', $evil['favicon_url'] );
	}

	public function test_sanitizer_covers_every_default_key_in_both_modes(): void {
		// پوشش کامل: هر کلید defaults در خروجی sanitize (فرم و غیرفرم) هست و کلید اضافه‌ای نیست.
		$defaults = OptionsSchema::defaults();
		foreach ( $defaults as $section => $values ) {
			foreach ( [ false, true ] as $from_form ) {
				$clean = OptionsSchema::sanitize_section( $section, $values, $from_form );
				$missing = array_values( array_diff( array_keys( $values ), array_keys( $clean ) ) );
				$extra   = array_values( array_diff( array_keys( $clean ), array_keys( $values ) ) );
				self::assertSame( [], $missing, $section . ' missing: ' . implode( ',', $missing ) );
				self::assertSame( [], $extra, $section . ' extra: ' . implode( ',', $extra ) );
			}
		}
	}

	public function test_orders_main_store_url_default_and_sanitization(): void {
		self::assertSame( 'https://jaamstore.ir/my_account/', OptionsSchema::defaults()['orders']['main_store_url'] );
		$clean = OptionsSchema::sanitize_section( 'orders', [ 'main_store_url' => 'https://example.com/account' ], false );
		self::assertSame( 'https://example.com/account', $clean['main_store_url'] );
		$evil = OptionsSchema::sanitize_section( 'orders', [ 'main_store_url' => 'javascript:alert(1)' ], false );
		self::assertSame( '', $evil['main_store_url'] );
	}

	public function test_homepage_sections_order_is_normalized_to_known_keys(): void {
		$clean = OptionsSchema::sanitize_section( 'homepage', [
			'sections_order' => [
				[ 'key' => 'magazine', 'label' => 'مجله من', 'enabled' => '1' ],
				[ 'key' => 'bogus-section', 'label' => 'نامعتبر', 'enabled' => '1' ],
				[ 'key' => 'magazine', 'label' => 'تکراری', 'enabled' => '0' ],
				[ 'key' => 'hero', 'label' => '', 'enabled' => '1' ],
			],
		], false );
		$keys = array_column( $clean['sections_order'], 'key' );
		// کلید نامعتبر و تکراری حذف، بخش‌های جاافتاده به ترتیب پیش‌فرض اضافه می‌شوند.
		self::assertSame( 'magazine', $keys[0] );
		self::assertSame( 'hero', $keys[1] );
		self::assertContains( 'rail1', $keys );
		self::assertNotContains( 'bogus-section', $keys );
		self::assertCount( 8, $keys );
		self::assertCount( count( $keys ), array_unique( $keys ) );
		// برچسب خالی ← برچسب پیش‌فرض بخش.
		self::assertSame( 'اسلایدر اصلی و بنرها', $clean['sections_order'][1]['label'] );
	}

	public function test_shop_spec_groups_dedupe_keys_first_group_wins(): void {
		$clean = OptionsSchema::sanitize_section( 'shop', [
			'spec_groups' => [
				[ 'name' => 'گروه اول', 'keys_text' => "وزن\nابعاد\nوزن" ],
				[ 'name' => 'گروه دوم', 'keys_text' => "وزن، تراشه" ],
				[ 'name' => '', 'keys_text' => 'رنگ' ],
			],
		], false );
		self::assertCount( 2, $clean['spec_groups'] );
		self::assertSame( [ 'وزن', 'ابعاد' ], $clean['spec_groups'][0]['keys'] );
		self::assertSame( [ 'تراشه' ], $clean['spec_groups'][1]['keys'] );
	}

	public function test_homepage_manual_brand_items_keep_category_id(): void {
		$clean = OptionsSchema::sanitize_section( 'homepage', [
			'brands' => [
				'enabled' => '1',
				'items' => [
					[ 'label' => 'اپل', 'url' => '', 'category_id' => '42' ],
					[ 'label' => 'سامسونگ', 'url' => '/shop?brand=سامسونگ' ],
				],
			],
		], false );
		self::assertSame( 42, $clean['brands']['items'][0]['category_id'] );
		self::assertSame( 0, $clean['brands']['items'][1]['category_id'] );
	}

	public function test_sanitize_icon_uses_lucide_registry(): void {
		self::assertSame( 'smartphone', OptionsSchema::sanitize_icon( 'smartphone' ) );
		self::assertSame( 'arrow-right-left', OptionsSchema::sanitize_icon( 'ArrowRightLeft' ) );
		self::assertSame( '', OptionsSchema::sanitize_icon( 'bogus-icon-xyz' ) );
		self::assertSame( '', OptionsSchema::sanitize_icon( '' ) );
	}
}
