<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\Normalizer;
use PHPUnit\Framework\TestCase;

/**
 * تست‌های Normalizer — خروجی‌ها عین پورت normalizeSearch رفرنس + توسعه‌های
 * پلن فاز ۳ گام ۲ (جداسازی حرف/عدد، پلاس↔plus، لایت↔lite، هواوی↔huawei)
 * محاسبه شده‌اند.
 */
final class NormalizerTest extends TestCase {

	public function test_normalize_search_core_examples(): void {
		$cases = [
			[ 'آیفون ۱۳', 'iphone 13' ],
			[ 'iPhone 15 Pro', 'iphone 15 pro' ],
			[ '  مک‌بوک   پرو  ', 'macbook pro' ],
			[ 'ایفون‌۱۳', 'iphone 13' ],
			[ 'Galaxy S24', 'galaxy s 24' ],
			[ 'سامسونگ S۲۴ اولترا', 'samsung s 24 ultra' ],
			[ 'APPLE iPhone', 'apple iphone' ],
			[ 'ایرپاد پرو', 'airpod pro' ],
			[ '', '' ],
		];
		foreach ( $cases as [ $in, $expected ] ) {
			self::assertSame( $expected, Normalizer::normalize_search( $in ), $in );
		}
	}

	public function test_normalize_search_glued_letters_and_digits(): void {
		self::assertSame( 'iphone 13', Normalizer::normalize_search( 'آیفون۱۳' ) );
		self::assertSame( 'iphone 17', Normalizer::normalize_search( 'iphone17' ) );
		self::assertSame( 'iphone x', Normalizer::normalize_search( 'ایفونX' ) );
		self::assertSame( 'a 56', Normalizer::normalize_search( 'ای ۵۶' ) );
		self::assertSame( 's 26 ultra', Normalizer::normalize_search( 'S26Ultra' ) );
		self::assertSame( 'galaxy s 24', Normalizer::normalize_search( 'galaxy-s24' ) );
	}

	public function test_normalize_search_aliases_and_arabic_variants(): void {
		self::assertSame( 'iphone 13', Normalizer::normalize_search( 'ايفون13' ) );
		self::assertSame( 'airpod pro', Normalizer::normalize_search( 'ایرپادپرو' ) );
		self::assertSame( 'موبایل', Normalizer::normalize_search( 'موبايل' ) );
		self::assertSame( 'گوشی', Normalizer::normalize_search( 'گوشي' ) );
		self::assertSame( 'iphone', Normalizer::normalize_search( 'ای فون' ) );
		self::assertSame( 'airpod', Normalizer::normalize_search( 'ایر پاد' ) );
		self::assertSame( 'apple', Normalizer::normalize_search( 'اپل' ) );
	}

	public function test_normalize_search_plus_lite_and_brand_spellings(): void {
		self::assertSame( 'iphone 15 plus', Normalizer::normalize_search( 'ایفون ۱۵ پلاس' ) );
		self::assertSame( 'iphone 15', Normalizer::normalize_search( 'ایفون 15 +' ) );
		self::assertSame( 'iphone 15 plus', Normalizer::normalize_search( 'ایفون 15Plus' ) );
		self::assertSame( 'iphone 15 lite', Normalizer::normalize_search( 'ایفون 15 لایت' ) );
		self::assertSame( 'huawei nova 13', Normalizer::normalize_search( 'هواوی nova 13' ) );
	}

	public function test_matches_search_uses_same_normalization(): void {
		self::assertTrue( Normalizer::matches_search( 'ایفون ۱۳', 'آیفون 13' ) );
		// معنای رفرنس: همه ترم‌های کوئری باید در متن باشند (matchesSearch در catalog.ts).
		self::assertTrue( Normalizer::matches_search( 'iphone 15 pro', 'iPhone 15' ) );
		self::assertFalse( Normalizer::matches_search( 'iPhone 15', 'iphone 15 pro' ) );
		self::assertTrue( Normalizer::matches_search( 'iphone17', 'ایفون ۱۷' ) );
		self::assertTrue( Normalizer::matches_search( 'گوشی سامسونگ گلکسی', 'گلکسی' ) );
		self::assertFalse( Normalizer::matches_search( 'galaxy', 'iphone 15' ) );
		self::assertTrue( Normalizer::matches_search( 'هر متنی', '' ) );
	}

	public function test_fa_and_latin_digits(): void {
		self::assertSame( '۱۲۳', Normalizer::fa( 123 ) );
		self::assertSame( '123', Normalizer::latin_digits( '۱۲۳' ) );
		self::assertSame( '456', Normalizer::latin_digits( '٤٥٦' ) );
	}

	public function test_format_price_uses_persian_digits(): void {
		self::assertSame( '۱۲٬۳۴۵٬۰۰۰', Normalizer::format_price( 12345000 ) );
		self::assertSame( '۰', Normalizer::format_price( 0 ) );
		self::assertSame( '۹۹۹', Normalizer::format_price( 999.4 ) );
		self::assertSame( '۱٬۰۰۰', Normalizer::format_price( '1000' ) );
	}

	public function test_money_html(): void {
		$html = Normalizer::money_html( 1000 );
		self::assertStringContainsString( '۱٬۰۰۰', $html );
		self::assertStringContainsString( 'تومان', $html );
		self::assertStringContainsString( 'class="money"', $html );
	}

	public function test_price_label_states(): void {
		self::assertSame( '۱٬۰۰۰ تومان', Normalizer::price_label( true, true, 1000 ) );
		self::assertSame( '۱٬۰۰۰ تومان', Normalizer::price_label( true, false, 1000 ) );
		self::assertSame( 'استعلام قیمت', Normalizer::price_label( false, true, 0 ) );
		self::assertSame( 'ناموجود', Normalizer::price_label( false, false, 5000 ) );
	}

	public function test_capacity_from_persian_title_and_specs(): void {
		self::assertSame( '256', Normalizer::capacity( 'گوشی با حافظه داخلی 256 گیگابایت' ) );
		self::assertSame( '128', Normalizer::capacity( 'گوشی ظرفیت 128 گیگ' ) );
		self::assertSame( '', Normalizer::capacity( 'بدون ظرفیت' ) );
		self::assertSame( '512', Normalizer::capacity( 'عنوان ساده', [ 'حافظه داخلی' => '512 گیگابایت' ] ) );
		self::assertSame( '8', Normalizer::capacity( 'گوشی رم 8 گیگابایت', [], 'ram' ) );
		self::assertSame( '12', Normalizer::capacity( 'عنوان ساده', [ 'حافظه رم' => '12 گیگابایت' ], 'ram' ) );
	}

	public function test_short_name(): void {
		self::assertSame( 'آیفون ۱۵ پرو', Normalizer::short_name( 'گوشی موبایل اپل مدل iPhone 15 Pro' ) );
		self::assertSame( 'گوشی', Normalizer::short_name( 'گوشی' ) );
		$with_capacity = Normalizer::short_name( 'گوشی موبایل اپل iPhone 15 Pro • ظرفیت 256 گیگابایت' );
		self::assertStringContainsString( 'آیفون ۱۵ پرو', $with_capacity );
		self::assertStringNotContainsString( 'ظرفیت', $with_capacity );
	}

	public function test_normalize_label_zwnj_equivalence(): void {
		// نیم‌فاصله در نام ویژگی (رنگ‌بندی) باید با فاصله معمولی (رنگ بندی) یکسان تطبیق یابد.
		self::assertSame( 'رنگ بندی', Normalizer::normalize_label( 'رنگ‌بندی' ) );
		self::assertSame( Normalizer::normalize_label( 'رنگ بندی' ), Normalizer::normalize_label( 'رنگ‌بندی' ) );
		self::assertSame( 'حافظه داخلی', Normalizer::normalize_label( 'حافظه‌داخلی' ) );
	}

	public function test_short_name_trims_trailing_separator(): void {
		// جداکننده «•» باقی‌مانده از پیرایش ظرفیت نباید در انتهای نام کوتاه بماند.
		self::assertSame(
			'آیفون ۱۵ پرو',
			Normalizer::short_name( 'گوشی موبایل اپل iPhone 15 Pro • ظرفیت 256 گیگابایت' )
		);
	}

	public function test_details_summary_builds_rows_from_specs(): void {
		$specs = [
			'حافظه داخلی' => '256 گیگابایت',
			'حافظه رم' => '8 گیگابایت',
			'دوربین اصلی' => '48 مگاپیکسل',
			'باتری' => '5000 میلی‌آمپرساعت',
			'تراشه' => 'A17 Pro',
		];
		$rows = Normalizer::details_summary( $specs, '256', '8' );
		self::assertGreaterThanOrEqual( 4, count( $rows ) );
		self::assertSame( [ 'حافظه داخلی', '۲۵۶ گیگابایت' ], $rows[0] );
		self::assertSame( [ 'حافظه رم', '۸ گیگابایت' ], $rows[1] );
		self::assertLessThanOrEqual( 6, count( $rows ) );
	}

	public function test_details_summary_one_tb_label(): void {
		$rows = Normalizer::details_summary( [], '1024', '' );
		self::assertSame( [ 'حافظه داخلی', '۱ ترابایت' ], $rows[0] );
		$rows_one = Normalizer::details_summary( [], '1', '' );
		self::assertSame( [ 'حافظه داخلی', '۱ ترابایت' ], $rows_one[0] );
	}
}
