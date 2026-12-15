<?php
/**
 * تست‌های واحد نرمال‌ساز فارسی/لاتین (موتور جستجو).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\Normalizer;
use PHPUnit\Framework\TestCase;

final class NormalizerTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	/* -------------------------------------------------------------------- fa */

	public function test_fa_converts_latin_digits_to_persian(): void {
		$this->assertSame( 'آیفون ۱۷ پرو', Normalizer::fa( 'آیفون 17 پرو' ) );
	}

	/* ----------------------------------------------------------------- latin */

	public function test_latin_converts_persian_digits(): void {
		$this->assertSame( '256GB', Normalizer::latin( '۲۵۶GB' ) );
	}

	public function test_latin_converts_arabic_indic_digits(): void {
		$this->assertSame( '1234', Normalizer::latin( '١٢٣٤' ) );
	}

	/* ------------------------------------------------------- normalize_search */

	public function test_normalize_search_splits_model_from_digits(): void {
		$this->assertStringContainsString( 'iphone 17', Normalizer::normalize_search( 'iPhone17' ) );
	}

	public function test_normalize_search_maps_persian_brand_words(): void {
		$this->assertStringContainsString( 'iphone', Normalizer::normalize_search( 'ایفون' ) );
		$this->assertStringContainsString( 'galaxy', Normalizer::normalize_search( 'گلکسی' ) );
		$this->assertStringContainsString( 'samsung', Normalizer::normalize_search( 'سامسونگ' ) );
		$this->assertStringContainsString( 'xiaomi', Normalizer::normalize_search( 'شیایومی' ) );
		$this->assertStringContainsString( 'macbook', Normalizer::normalize_search( 'مک‌بوک' ) );
	}

	public function test_normalize_search_handles_arabic_characters(): void {
		// ي عربی → ی فارسی، ك عربی → ک فارسی.
		$this->assertStringContainsString( 'کیفیت', Normalizer::normalize_search( 'كيفيت' ) );
	}

	public function test_normalize_search_strips_punctuation(): void {
		$result = Normalizer::normalize_search( 'قیمت-۱۲۳،تومان_ویژه' );

		$this->assertStringNotContainsString( '-', $result );
		$this->assertStringNotContainsString( '،', $result );
		$this->assertStringNotContainsString( '_', $result );
		$this->assertStringContainsString( '123', $result );
	}

	public function test_normalize_search_maps_plus_and_lite(): void {
		// معادل‌های دیکشنری رفرنس که قبلاً جا افتاده بود.
		$this->assertSame( 'plus', Normalizer::normalize_search( 'پلاس' ) );
		$this->assertSame( 'lite', Normalizer::normalize_search( 'لایت' ) );
	}

	public function test_normalize_search_separates_letter_digit_models(): void {
		// a56 ↔ ای ۵۶ باید پس از نرمال‌سازی یکسان شوند (جداسازی عمومی حرف از عدد).
		$this->assertSame( 'a 56', Normalizer::normalize_search( 'a56' ) );
		$this->assertSame(
			Normalizer::normalize_search( 'a56' ),
			Normalizer::normalize_search( 'ای ۵۶' )
		);
	}

	/* -------------------------------------------------------- matches_search */

	public function test_matches_search_persian_query_against_latin_title(): void {
		$title = 'گوشی موبایل اپل مدل iPhone 17 Pro';

		$this->assertTrue( Normalizer::matches_search( $title, 'ایفون ۱۷ پرو' ) );
		$this->assertTrue( Normalizer::matches_search( $title, 'iphone 17' ) );
		$this->assertFalse( Normalizer::matches_search( $title, 'samsung' ) );
	}

	public function test_matches_search_persian_brand_alias_in_title(): void {
		$title = 'گوشی موبایل سامسونگ مدل Galaxy S24 Ultra';

		$this->assertTrue( Normalizer::matches_search( $title, 'galaxy s24' ) );
		$this->assertFalse( Normalizer::matches_search( $title, 'سال ساخت 2024' ) );
		$this->assertTrue( Normalizer::matches_search( $title, 'گلکسی اولترا' ) );
	}

	/* -------------------------------------------------------------- capacity */

	public function test_capacity_detects_storage_in_name(): void {
		$this->assertSame( '256', Normalizer::capacity( 'گوشی با حافظه داخلی: 256', array(), 'storage' ) );
		$this->assertSame( '256', Normalizer::capacity( 'گوشی حافظه 256 گیگابایت', array(), 'storage' ) );
	}

	public function test_capacity_detects_ram_in_name(): void {
		$this->assertSame( '8', Normalizer::capacity( 'گوشی رم 8 گیگابایت', array(), 'ram' ) );
	}

	public function test_capacity_detects_storage_in_specs(): void {
		$specs = array(
			'حافظه داخلی' => '512 گیگابایت',
			'حافظه رم'    => '12 گیگابایت',
		);

		$this->assertSame( '512', Normalizer::capacity( '', $specs, 'storage' ) );
		$this->assertSame( '12', Normalizer::capacity( '', $specs, 'ram' ) );
	}

	public function test_capacity_returns_empty_when_absent(): void {
		$this->assertSame( '', Normalizer::capacity( 'گوشی معمولی', array(), 'storage' ) );
	}

	/* ------------------------------------------------------------ short_name */

	public function test_short_name_cleans_iphone_title(): void {
		$this->assertSame(
			'آیفون ۱۷ پرو',
			Normalizer::short_name( 'گوشی موبایل اپل مدل iPhone 17 Pro | حافظه 256 گیگابایت', 'mobile-phones' )
		);
	}

	public function test_short_name_cleans_galaxy_title(): void {
		$this->assertSame(
			'سامسونگ گلکسی S۲۴ اولترا',
			Normalizer::short_name( 'گوشی موبایل سامسونگ مدل Galaxy S24 Ultra | رم 8 گیگابایت', 'mobile-phones' )
		);
	}

	public function test_short_name_marks_used_category(): void {
		$result = Normalizer::short_name( 'گوشی موبایل اپل مدل iPhone 15', 'used-phones' );

		$this->assertStringContainsString( 'آیفون ۱۵', $result );
		$this->assertStringContainsString( 'کارکرده', $result );
	}

	public function test_short_name_maps_xiaomi_redmi(): void {
		$result = Normalizer::short_name( 'گوشی شیائومی Redmi Note 13', 'mobile-phones' );

		$this->assertStringContainsString( 'ردمی', $result );
	}

	/* -------------------------------------------------------- details_summary */

	public function test_details_summary_builds_six_priority_rows(): void {
		$specs = array(
			'اندازه نمایشگر' => '6.7 اینچ OLED',
			'تراشه'          => 'A17 Pro',
			'باتری'          => '4500 میلی‌آمپر',
			'دوربین اصلی'    => '48 مگاپیکسل',
			'وزن'            => '200 گرم',
		);

		$rows = Normalizer::details_summary( $specs, array( 'storage' => '256', 'ram' => '8' ) );

		$this->assertCount( 6, $rows );
		$this->assertSame(
			array( 'حافظه داخلی', 'حافظه رم', 'اندازه نمایشگر', 'دوربین اصلی', 'باتری', 'تراشه' ),
			array_column( $rows, 0 )
		);
		$this->assertSame( '۲۵۶ گیگابایت', $rows[0][1] );
		$this->assertSame( '۸ گیگابایت', $rows[1][1] );
		$this->assertSame( '۴۸ مگاپیکسل', $rows[3][1] );
	}

	public function test_details_summary_appends_extra_rows(): void {
		$rows = Normalizer::details_summary( array( 'رنگ' => 'مشکی', 'جنس' => 'فلز' ) );

		$keys = array_column( $rows, 0 );
		$this->assertContains( 'رنگ', $keys );
		$this->assertContains( 'جنس', $keys );
		// گارانتی جزو کلیدهای حذف‌شده است.
		$rows_with_warranty = Normalizer::details_summary( array( 'گارانتی' => '۱۲ ماه' ) );
		$this->assertSame( array(), $rows_with_warranty );
	}

	/* ---------------------------------------------------------- color helpers */

	public function test_color_hex_maps_persian_names(): void {
		$this->assertSame( '#242630', Normalizer::color_hex( 'مشکی' ) );
		$this->assertSame( '#f6f6f6', Normalizer::color_hex( 'سفید' ) );
		$this->assertSame( '#c13645', Normalizer::color_hex( 'قرمز' ) );
		$this->assertSame( '#b6a4e1', Normalizer::color_hex( 'بنفش' ) );
		$this->assertSame( '#123abc', Normalizer::color_hex( '#123ABC' ) );
		$this->assertSame( '', Normalizer::color_hex( 'زغالی' ) );
	}

	public function test_color_list_splits_comma_separated_names(): void {
		$colors = Normalizer::color_list( 'مشکی، سفید' );

		$this->assertCount( 2, $colors );
		$this->assertSame( '#242630', $colors[0][0] );
		$this->assertSame( '#f6f6f6', $colors[1][0] );
	}

	public function test_color_list_accepts_latin_comma_separator(): void {
		// برخی ویژگی‌های رنگ با ویرگول لاتین ثبت می‌شوند.
		$colors = Normalizer::color_list( 'مشکی,سرمه‌ای' );

		$this->assertCount( 2, $colors );
		$this->assertSame( '#242630', $colors[0][0] );
		$this->assertSame( '#253c60', $colors[1][0] );
	}
}
