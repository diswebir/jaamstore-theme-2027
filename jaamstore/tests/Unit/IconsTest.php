<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\UI\Icons;
use PHPUnit\Framework\TestCase;

final class IconsTest extends TestCase {

	public function test_get_renders_svg_with_reference_stroke_width(): void {
		$svg = Icons::get( 'smartphone', 20 );
		self::assertStringContainsString( '<svg', $svg );
		self::assertStringContainsString( 'stroke-width="1.85"', $svg );
		self::assertStringContainsString( 'width="20"', $svg );
	}

	public function test_get_accepts_pascal_case_names(): void {
		self::assertSame( 'arrow-right-left', Icons::normalize_name( 'ArrowRightLeft' ) );
		self::assertNotSame( '', Icons::get( 'ArrowRightLeft' ) );
		self::assertSame( 'clock-3', Icons::normalize_name( 'clock3' ) );
	}

	public function test_unknown_icon_renders_empty_string(): void {
		self::assertSame( '', Icons::get( 'bogus-icon-xyz' ) );
		self::assertFalse( Icons::has( 'bogus-icon-xyz' ) );
	}

	public function test_brand_and_apple_mark_are_registered(): void {
		self::assertTrue( Icons::has( 'brand' ) );
		self::assertTrue( Icons::has( 'apple-mark' ) );
		self::assertStringContainsString( '#FFD510', Icons::brand_svg( 52 ) );
		self::assertStringContainsString( 'viewBox="0 0 36 42"', Icons::apple_mark_svg( 20 ) );
		self::assertSame( Icons::brand_svg( 20 ), Icons::get( 'brand', 20 ) );
	}

	public function test_label_for_returns_persian_labels(): void {
		self::assertSame( 'لوگوی جم استور', Icons::label_for( 'brand' ) );
		self::assertSame( 'نشان اپل', Icons::label_for( 'apple-mark' ) );
		self::assertNotSame( 'smartphone', Icons::label_for( 'smartphone' ) );
		self::assertNotSame( '', Icons::label_for( 'smartphone' ) );
	}

	public function test_get_with_title_renders_accessible_image(): void {
		$svg = Icons::get( 'search', 18, [ 'title' => 'جستجو' ] );
		self::assertStringContainsString( 'role="img"', $svg );
		self::assertStringContainsString( 'aria-label="جستجو"', $svg );
	}

	public function test_all_choices_cover_registry_for_admin_picker(): void {
		$choices = Icons::all_choices();
		self::assertArrayHasKey( 'smartphone', $choices );
		self::assertArrayHasKey( 'brand', $choices );
		self::assertArrayHasKey( 'apple-mark', $choices );
		self::assertNotSame( '', $choices['smartphone']['svg'] );
		self::assertNotSame( '', $choices['smartphone']['label'] );
		self::assertGreaterThan( 50, count( $choices ) );
	}
}
