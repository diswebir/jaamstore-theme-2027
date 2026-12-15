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

	public function test_sanitize_icon_uses_lucide_registry(): void {
		self::assertSame( 'smartphone', OptionsSchema::sanitize_icon( 'smartphone' ) );
		self::assertSame( 'arrow-right-left', OptionsSchema::sanitize_icon( 'ArrowRightLeft' ) );
		self::assertSame( '', OptionsSchema::sanitize_icon( 'bogus-icon-xyz' ) );
		self::assertSame( '', OptionsSchema::sanitize_icon( '' ) );
	}
}
