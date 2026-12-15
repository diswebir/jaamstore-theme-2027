<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\AttributeMapper;
use PHPUnit\Framework\TestCase;

final class AttributeMapperTest extends TestCase {

	public function test_label_translation(): void {
		self::assertSame( 'حافظه رم', AttributeMapper::translate_label( 'RAM' ) );
		self::assertSame( 'تراشه', AttributeMapper::translate_label( 'Chipset' ) );
		self::assertSame( 'نوع نمایشگر', AttributeMapper::translate_label( 'نوع صفحه نمایش' ) );
		self::assertSame( 'دوربین اصلی', AttributeMapper::translate_label( 'دوربین پشت' ) );
		self::assertSame( 'نام دلخواه', AttributeMapper::translate_label( 'نام دلخواه' ) );
	}

	public function test_storage_normalization_variants(): void {
		self::assertSame( '256', AttributeMapper::normalize_storage_value( '256GB' ) );
		self::assertSame( '256', AttributeMapper::normalize_storage_value( '256 گیگ' ) );
		self::assertSame( '256', AttributeMapper::normalize_storage_value( '۲۵۶ گیگابایت' ) );
		self::assertSame( '256', AttributeMapper::normalize_storage_value( '256' ) );
		self::assertSame( '1024', AttributeMapper::normalize_storage_value( '1TB' ) );
		self::assertSame( '1024', AttributeMapper::normalize_storage_value( '۱ ترابایت' ) );
		self::assertSame( '512', AttributeMapper::normalize_storage_value( '512GB' ) );
		self::assertSame( '', AttributeMapper::normalize_storage_value( 'نامعتبر' ) );
		self::assertSame( '', AttributeMapper::normalize_storage_value( '' ) );
	}

	public function test_ram_normalization_variants(): void {
		self::assertSame( '8', AttributeMapper::normalize_ram_value( '8GB' ) );
		self::assertSame( '8', AttributeMapper::normalize_ram_value( 'رم 8 گیگابایت' ) );
		self::assertSame( '12', AttributeMapper::normalize_ram_value( '12' ) );
		self::assertSame( '', AttributeMapper::normalize_ram_value( '—' ) );
	}

	public function test_extract_storage_priority(): void {
		// نگاشت دستی پنل اولویت اول دارد.
		self::assertSame( '512', AttributeMapper::extract_storage( [ 'حافظه داخلی' => '256 گیگابایت' ], 'عنوان', '512GB' ) );
		// سپس مشخصه «حافظه داخلی» محصول.
		self::assertSame( '256', AttributeMapper::extract_storage( [ 'حافظه داخلی' => '256 گیگابایت' ], '' ) );
		// سپس عنوان فارسی (ظرفیت … گیگ / حافظه داخلی …) با پشتیبانی ترابایت.
		self::assertSame( '128', AttributeMapper::extract_storage( [], 'گوشی ظرفیت 128 گیگ' ) );
		self::assertSame( '1024', AttributeMapper::extract_storage( [], 'گوشی با حافظه داخلی 1 ترابایت' ) );
		self::assertSame( '', AttributeMapper::extract_storage( [], 'محصول بدون ظرفیت' ) );
		// عنوان لاتین «256GB» به‌تنهایی ظرفیت فارسی استخراج نمی‌کند (عین رفرنس).
		self::assertSame( '', AttributeMapper::extract_storage( [], 'iPhone 15 256GB' ) );
	}

	public function test_extract_ram_priority(): void {
		self::assertSame( '16', AttributeMapper::extract_ram( [ 'حافظه رم' => '8 گیگابایت' ], 'عنوان', '16GB' ) );
		self::assertSame( '8', AttributeMapper::extract_ram( [ 'حافظه رم' => '8 گیگابایت' ], '' ) );
		self::assertSame( '12', AttributeMapper::extract_ram( [], 'گوشی رم 12 گیگابایت' ) );
		self::assertSame( '', AttributeMapper::extract_ram( [], 'بدون رم' ) );
	}

	public function test_brand_detection_from_title(): void {
		self::assertSame( 'اپل', AttributeMapper::detect_brand_from_title( 'iPhone 15' ) );
		self::assertSame( 'اپل', AttributeMapper::detect_brand_from_title( 'ایرپاد پرو اپل' ) );
		self::assertSame( 'سامسونگ', AttributeMapper::detect_brand_from_title( 'Galaxy S24 سامسونگ' ) );
		self::assertSame( 'شیائومی', AttributeMapper::detect_brand_from_title( 'Redmi Note 13 شیائومی' ) );
		self::assertSame( 'هواوی', AttributeMapper::detect_brand_from_title( 'Huawei P60 هوآوی' ) );
		self::assertSame( 'آنر', AttributeMapper::detect_brand_from_title( 'Honor Magic آنر' ) );
		self::assertSame( '', AttributeMapper::detect_brand_from_title( 'محصول ناشناس' ) );
	}

	public function test_detect_brand_galaxy_latin_and_persian(): void {
		// Galaxy لاتین و گلکسی فارسی هر دو برند سامسونگ‌اند (باگ شناخته‌شده: «Galaxy S24» می‌شد سایر برندها).
		self::assertSame( 'سامسونگ', AttributeMapper::detect_brand_from_title( 'Galaxy S24 Ultra' ) );
		self::assertSame( 'سامسونگ', AttributeMapper::detect_brand_from_title( 'گوشی گلکسی اس ۲۴' ) );
		self::assertSame( 'سامسونگ', AttributeMapper::resolve_brand( [], [], 'Galaxy S24', [] ) );
	}

	public function test_resolve_brand_canonicalizes_apple_synonyms(): void {
		// مک‌بوک با ویژگی برند «آیفون، Apple» نباید فیلتر «آیفون، Apple» بسازد؛ نام یکدست «اپل» است.
		$macbook = [ [ 'taxonomy' => 'pa_brand', 'name' => 'برند', 'terms' => [ 'آیفون', 'Apple' ] ] ];
		self::assertSame( 'اپل', AttributeMapper::resolve_brand( $macbook, [], 'مک‌بوک پرو', [] ) );
		$latin = [ [ 'taxonomy' => 'pa_brand', 'name' => 'برند', 'terms' => [ 'Apple' ] ] ];
		self::assertSame( 'اپل', AttributeMapper::resolve_brand( $latin, [], 'MacBook Air', [] ) );
		$samsung = [ [ 'taxonomy' => 'pa_brand', 'name' => 'برند', 'terms' => [ 'Samsung' ] ] ];
		self::assertSame( 'سامسونگ', AttributeMapper::resolve_brand( $samsung, [], 'Galaxy S24', [] ) );
		// برند ناشناخته دست‌نخورده می‌ماند.
		$unknown = [ [ 'taxonomy' => 'pa_brand', 'name' => 'برند', 'terms' => [ 'آی‌موبایل' ] ] ];
		self::assertSame( 'آی‌موبایل', AttributeMapper::resolve_brand( $unknown, [], 'گوشی اقتصادی', [] ) );
	}

	public function test_resolve_brand_fallback_chain(): void {
		$attrs = [ [ 'taxonomy' => 'pa_brand', 'name' => 'برند', 'terms' => [ 'اپل' ] ] ];
		self::assertSame( 'اپل', AttributeMapper::resolve_brand( $attrs, [], 'عنوان عمومی', [] ) );
		// نگاشت دستی پنل روی تشخیص خودکار می‌نشیند.
		self::assertSame( 'اپل', AttributeMapper::resolve_brand( $attrs, [], 'Galaxy S24', [ 'brand' => 'pa_brand' ] ) );
		// بدون ویژگی: عنوان، سپس دسته (بدون پیشوند «گوشی »)، در پایان «سایر برندها».
		self::assertSame( 'سامسونگ', AttributeMapper::resolve_brand( [], [], 'Galaxy S24', [] ) );
		self::assertSame( 'هواوی', AttributeMapper::resolve_brand( [], [ 'گوشی هواوی' ], 'عنوان عمومی', [] ) );
		self::assertSame( 'سایر برندها', AttributeMapper::resolve_brand( [], [], 'عنوان عمومی', [] ) );
	}

	public function test_find_attribute_manual_map_then_smart_aliases(): void {
		$attrs = [
			[ 'taxonomy' => 'pa_color', 'name' => 'رنگ', 'terms' => [ 'مشکی' ] ],
			[ 'taxonomy' => '', 'name' => 'حافظه داخلی', 'terms' => [ '256 گیگابایت' ] ],
		];
		$found = AttributeMapper::find_attribute( $attrs, '', [ 'حافظه داخلی', 'ظرفیت' ] );
		self::assertNotNull( $found );
		self::assertSame( '256 گیگابایت', AttributeMapper::attribute_value( $found ) );
		// نگاشت دستی ناموجود به تشخیص هوشمند برمی‌گردد و گم نمی‌شود.
		$fallback = AttributeMapper::find_attribute( $attrs, 'pa_missing', [ 'رنگ' ] );
		self::assertNotNull( $fallback );
		self::assertSame( 'pa_color', $fallback['taxonomy'] );
		self::assertNull( AttributeMapper::find_attribute( $attrs, '', [ 'برند' ] ) );
	}

	public function test_color_palette_and_hex_lookup(): void {
		$palette = AttributeMapper::color_palette();
		self::assertCount( 20, $palette );
		self::assertSame( [ 'مشکی', '#242630' ], $palette[0] );
		self::assertSame( '#242630', AttributeMapper::color_to_hex( 'مشکی' ) );
		self::assertSame( '#253c60', AttributeMapper::color_to_hex( 'سرمه‌ای' ) );
		self::assertSame( '', AttributeMapper::color_to_hex( 'رنگ عجیب xyz' ) );
	}

	public function test_merge_colors_meta_first_and_dedupes_by_hex(): void {
		$merged = AttributeMapper::merge_colors(
			[ 'مشکی (Black)', 'سفید' ],
			[
				[ 'name' => 'مشکی', 'hex' => '#242630' ],
				[ 'name' => 'آبی آسمان', 'hex' => '#89bde5' ],
			]
		);
		self::assertCount( 3, $merged );
		self::assertSame( '#242630', $merged[0][0] );
		self::assertSame( '#89bde5', $merged[1][0] );
		self::assertSame( '#f6f6f6', $merged[2][0] );
	}

	public function test_detect_brand_oneplus_and_realme(): void {
		self::assertSame( 'وان پلاس', AttributeMapper::detect_brand_from_title( 'OnePlus 12 وان پلاس' ) );
		self::assertSame( 'ریلمی', AttributeMapper::detect_brand_from_title( 'Realme GT ریلمی' ) );
	}

	public function test_group_specs_dedupes_keys_across_groups(): void {
		$groups = AttributeMapper::group_specs(
			[ 'وزن' => '180 گرم', 'تراشه' => 'A17' ],
			[
				[ 'name' => 'گروه اول', 'keys' => [ 'وزن', 'تراشه', 'وزن' ] ],
				[ 'name' => 'گروه دوم', 'keys' => [ 'تراشه' ] ],
			]
		);
		// کلید تکراری فقط در اولین گروه می‌ماند و گروه دومِ خالی حذف می‌شود.
		self::assertCount( 1, $groups );
		self::assertSame( [ 'وزن', 'تراشه' ], $groups[0]['keys'] );
	}

	public function test_resolve_brand_skips_generic_category_names(): void {
		// دسته عمومی نباید برند شود؛ برند از نام دسته اختصاصی (گوشی هواوی) همچنان حدس زده می‌شود.
		self::assertSame( 'سایر برندها', AttributeMapper::resolve_brand( [], [ 'گوشی موبایل' ], 'عنوان عمومی', [] ) );
		self::assertSame( 'هواوی', AttributeMapper::resolve_brand( [], [ 'گوشی هواوی' ], 'عنوان عمومی', [] ) );
	}

	public function test_detect_brand_honor_bounded_word(): void {
		self::assertSame( 'آنر', AttributeMapper::detect_brand_from_title( 'گوشی انر مدل جدید' ) );
		// «انر» داخل «انرژی» نباید برند آنر بسازد.
		self::assertSame( '', AttributeMapper::detect_brand_from_title( 'مکمل انرژی‌زا' ) );
	}

	public function test_find_attribute_configured_with_zwnj(): void {
		$attrs = [ [ 'taxonomy' => '', 'name' => 'رنگ بندی', 'terms' => [ 'مشکی' ] ] ];
		$found = AttributeMapper::find_attribute( $attrs, 'رنگ‌بندی', [] );
		self::assertNotNull( $found );
		self::assertSame( 'مشکی', AttributeMapper::attribute_value( $found ) );
	}

	public function test_group_specs_buckets_and_unknown_keys(): void {
		$groups = AttributeMapper::group_specs( [
			'وزن' => '180 گرم',
			'دوربین اصلی' => '48MP',
			'رنگ' => 'مشکی',
		] );
		$names = array_column( $groups, 'name' );
		self::assertSame( [ 'صفحه‌نمایش و طراحی', 'دوربین', 'سایر مشخصات' ], $names );
		self::assertSame( [ 'وزن' ], $groups[0]['keys'] );
		self::assertSame( [ 'رنگ' ], $groups[2]['keys'] );
	}
}
