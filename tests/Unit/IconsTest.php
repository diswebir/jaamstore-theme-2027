<?php
/**
 * تست‌های واحد موتور آیکون‌های Lucide قالب.
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\UI\Icons;
use PHPUnit\Framework\TestCase;

final class IconsTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	public function test_has_recognizes_core_and_special_icons(): void {
		$this->assertTrue( Icons::has( 'Smartphone' ) );
		$this->assertTrue( Icons::has( 'Trash2' ) );
		$this->assertTrue( Icons::has( 'Grid2X2' ) );
		$this->assertTrue( Icons::has( 'Brand' ) );
		$this->assertTrue( Icons::has( 'AppleMark' ) );
		$this->assertFalse( Icons::has( 'NoSuchIcon' ) );
	}

	public function test_get_renders_svg_with_requested_size(): void {
		$svg = Icons::get( 'Smartphone', 32 );

		$this->assertStringContainsString( '<svg', $svg );
		$this->assertStringContainsString( 'viewBox="0 0 24 24"', $svg );
		$this->assertStringContainsString( 'width="32"', $svg );
		$this->assertStringContainsString( 'height="32"', $svg );
		$this->assertStringContainsString( 'stroke-width="1.85"', $svg );
		$this->assertStringContainsString( 'stroke="currentColor"', $svg );
		$this->assertStringContainsString( 'aria-hidden="true"', $svg );
	}

	public function test_get_returns_empty_string_for_unknown_icon(): void {
		$this->assertSame( '', Icons::get( 'NoSuchIcon' ) );
	}

	public function test_get_escapes_attribute_values(): void {
		$svg = Icons::get( 'Smartphone', 20, array( 'class' => '" onmouseover="alert(1)' ) );

		$this->assertStringNotContainsString( 'onmouseover="alert', $svg );
		$this->assertStringContainsString( '&quot;', $svg );
	}

	public function test_label_returns_persian_titles(): void {
		$this->assertSame( 'گوشی موبایل', Icons::label( 'Smartphone' ) );
		$this->assertSame( 'رعد', Icons::label( 'Zap' ) );
		$this->assertSame( 'لوگوی جم استور', Icons::label( 'Brand' ) );
		$this->assertSame( 'نشان اپل', Icons::label( 'AppleMark' ) );
		// برای نام ناشناخته، خود نام بازمی‌گردد.
		$this->assertSame( 'NoSuchIcon', Icons::label( 'NoSuchIcon' ) );
	}

	public function test_brand_logo_is_svg_with_canonical_viewbox(): void {
		$brand = Icons::get( 'Brand', 54 );

		$this->assertStringContainsString( '<svg', $brand );
		$this->assertStringContainsString( 'viewBox="0 0 54 48"', $brand );
		$this->assertStringContainsString( 'width="54"', $brand );
		$this->assertStringContainsString( 'height="48"', $brand );
		$this->assertStringContainsString( '#FFD510', $brand );
	}

	public function test_brand_logo_escapes_class_attribute(): void {
		$brand = Icons::get( 'Brand', 64, array( 'class' => '" onclick="bad()' ) );

		$this->assertStringNotContainsString( 'onclick="bad', $brand );
		$this->assertStringContainsString( 'width="64"', $brand );
	}

	public function test_apple_mark_is_renderable_svg(): void {
		$mark = Icons::get( 'AppleMark', 12 );

		$this->assertStringContainsString( '<svg', $mark );
		$this->assertStringContainsString( 'width="12"', $mark );
		$this->assertStringContainsString( 'height="12"', $mark );
		$this->assertStringContainsString( 'viewBox="0 0 24 24"', $mark );
		$this->assertStringContainsString( 'fill="currentColor"', $mark );
	}

	public function test_all_choices_produces_full_catalog_for_studio(): void {
		$rows = Icons::all_choices();

		// Brand + AppleMark + ۶۹ آیکون Lucide = ۷۱
		$this->assertCount( 71, $rows );

		foreach ( $rows as $row ) {
			$this->assertArrayHasKey( 'name', $row );
			$this->assertArrayHasKey( 'label', $row );
			$this->assertArrayHasKey( 'preview', $row );
			$this->assertNotSame( '', $row['label'] );
			$this->assertStringStartsWith( '<svg', $row['preview'] );
		}

		$names = array_column( $rows, 'name' );
		$this->assertSame( 'Brand', $names[0] );
		$this->assertSame( 'AppleMark', $names[1] );
		$this->assertContains( 'Smartphone', $names );
		$this->assertContains( 'ArrowLeft', $names );
	}
}
