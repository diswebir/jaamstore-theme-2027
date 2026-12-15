<?php
/**
 * تست یکپارچه پنل تنظیمات: رندر ۷ تب، revision کنترل هم‌زمانی و سقف‌های
 * درون‌ریزی JSON — روی هارنس وردپرس جعلی.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Admin\ThemeOptions\OptionsPage;
use JaamStore\Admin\ThemeOptions\OptionsSchema;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class OptionsPanelTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
	}

	public function test_panel_renders_all_seven_tabs(): void {
		self::assertCount( 7, OptionsSchema::sections() );

		ob_start();
		OptionsPage::render();
		$html = (string) ob_get_clean();

		foreach ( array_keys( OptionsSchema::sections() ) as $section ) {
			self::assertStringContainsString( 'id="jaam-tab-' . $section . '"', $html, 'تب رندر نشده: ' . $section );
		}
		// هر فرم تب revision نمایی را برای کنترل هم‌زمانی حمل می‌کند.
		self::assertStringContainsString( 'name="jaam_revision"', $html );
	}

	public function test_revision_bumps_on_real_write_only(): void {
		$before = OptionsSchema::revision();
		$section = OptionsSchema::sanitize_section( 'general', [ 'brand_name' => 'جم استور تست' ], false );
		self::assertTrue( OptionsSchema::update_section( 'general', $section ) );
		self::assertSame( $before + 1, OptionsSchema::revision() );

		// ذخیره بدون تغییر revision را بالا نمی‌برد.
		self::assertTrue( OptionsSchema::update_section( 'general', $section ) );
		self::assertSame( $before + 1, OptionsSchema::revision() );
	}

	public function test_import_rejects_oversized_and_too_deep_json(): void {
		$huge = str_repeat( ' ', 1048577 );
		self::assertNull( OptionsSchema::sanitize_import( $huge ) );

		$deep = '[]';
		for ( $i = 0; $i < 40; $i++ ) {
			$deep = '[' . $deep . ']';
		}
		self::assertNull( OptionsSchema::sanitize_import( $deep ) );

		$valid = json_encode( [ 'general' => [ 'brand_name' => 'جم استور' ] ] );
		self::assertIsArray( OptionsSchema::sanitize_import( (string) $valid ) );
	}
}
