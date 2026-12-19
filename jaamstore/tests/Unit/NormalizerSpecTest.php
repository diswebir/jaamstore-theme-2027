<?php
/**
 * تست‌های مشخصات‌محور نرمال‌ساز (دور ۵ — نوشته‌شده از سند فاز ۳ گام ۲،
 * بدون نگاه به پیاده‌سازی): کل دیکشنری هم‌ارزی بند ۱.۳ سند، چندرفتاری
 * `matches_search`، و قواعد `details_summary` بند ۲.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\Normalizer;
use PHPUnit\Framework\TestCase;

final class NormalizerSpecTest extends TestCase {

	/** دیکشنری هم‌ارزی سند فاز ۳ بند ۱.۳: ورودی فارسی/ترکیبی ← توکن لاتین. */
	public static function dictionary_provider(): array {
		return [
			'xiaomi fa 1' => [ 'شیائومی', 'xiaomi' ],
			'xiaomi fa 2' => [ 'شیایومی', 'xiaomi' ],
			'xiaomi fa 3' => [ 'شیاومی', 'xiaomi' ],
			'redmi'       => [ 'ردمی', 'redmi' ],
			'poco'        => [ 'پوکو', 'poco' ],
			'honor 1'     => [ 'آنر', 'honor' ],
			'honor 2'     => [ 'هانر', 'honor' ],
			'honor 3'     => [ 'انر', 'honor' ],
			'huawei 1'    => [ 'هواوی', 'huawei' ],
			'huawei 2'    => [ 'هواووی', 'huawei' ],
			'motorola'    => [ 'موتورولا', 'motorola' ],
			'macbook sp'  => [ 'مک بوک', 'macbook' ],
			'watch 1'     => [ 'واچ', 'watch' ],
			'watch 2'     => [ 'واتچ', 'watch' ],
			'buds'        => [ 'بادز', 'buds' ],
			'powerbank 1' => [ 'پاوربانک', 'powerbank' ],
			'powerbank 2' => [ 'پاور بانک', 'powerbank' ],
			'powerbank 3' => [ 'power bank', 'powerbank' ],
			'samsung'     => [ 'سامسونگ', 'samsung' ],
			'galaxy'      => [ 'گلکسی', 'galaxy' ],
			'apple'       => [ 'اپل', 'apple' ],
			'pro fa'      => [ 'پرو', 'pro' ],
			'max fa'      => [ 'مکس', 'max' ],
			'ultra fa'    => [ 'اولترا', 'ultra' ],
			'mini fa'     => [ 'مینی', 'mini' ],
			'note fa'     => [ 'نوت', 'note' ],
			'air fa'      => [ 'ایر', 'air' ],
			'plus fa'     => [ 'پلاس', 'plus' ],
			'lite fa'     => [ 'لایت', 'lite' ],
			'series s'    => [ 'اس ۲۶', 's 26' ],
			'series x'    => [ 'ایکس ۶', 'x 6' ],
		];
	}

	/** @dataProvider dictionary_provider */
	public function test_dictionary_equivalences_from_spec(string $input, string $expected): void {
		self::assertSame( $expected, Normalizer::normalize_search( $input ), $input );
	}

	public function test_zwnj_and_tatweel_are_removed(): void {
		// سند: «حذف نیم‌فاصله‌ها» و «حذف اعراب، تتویل» (As-built بند ۲).
		self::assertSame( 'macbook', Normalizer::normalize_search( "مک\u{200c}بوک" ) );
		self::assertSame( 'iphone', Normalizer::normalize_search( 'ایـفون' ) );
	}

	public function test_short_terms_do_not_corrupt_persian_words(): void {
		// بند E ممیزی سخت‌گیرانه: جایگزینی لاتین نباید وسط واژه فارسی بیفتد.
		self::assertSame( 'وایرلس', Normalizer::normalize_search( 'وایرلس' ) );
		self::assertSame( 'الومینیوم', Normalizer::normalize_search( 'آلومینیوم' ) );
		self::assertSame( 'اولتراسونیک', Normalizer::normalize_search( 'اولتراسونیک' ) );
		self::assertStringNotContainsString( 'وairلس', Normalizer::normalize_search( 'وایرلس' ) );
		// اما اصطلاح مستقل همچنان جایگزین می‌شود.
		self::assertSame( 'air', Normalizer::normalize_search( 'ایر' ) );
		self::assertSame( 'mini', Normalizer::normalize_search( 'مینی' ) );
	}

	public function test_percent_encoded_text_is_decoded_before_indexing(): void {
		// تکه‌های percent-encoded نباید وارد ایندکس شوند (بند E).
		self::assertSame( 'iphone 15', Normalizer::normalize_search( '%D8%A7%DB%8C%D9%81%D9%88%D9%86%20%DB%B1%DB%B5' ) );
		self::assertSame( 'iphone 17', Normalizer::normalize_search( 'iphone%2017' ) );
		self::assertStringNotContainsString( '%', Normalizer::normalize_search( 'گوشی %D8%A7%DB%8C%D9%81%D9%88%D9%86' ) );
	}

	public function test_handsfree_maps_to_headphones_term(): void {
		// سند: هندزفری ↔ هدفون (جایگزینی با هدفون انجام می‌شود).
		self::assertStringContainsString( 'هدفون', Normalizer::normalize_search( 'هندزفری' ) );
	}

	public function test_matches_search_all_terms_must_match_spaceless_index(): void {
		$index = Normalizer::normalize_search( 'گوشی موبایل سامسونگ گلکسی S24 اولترا' );

		self::assertTrue( Normalizer::matches_search( $index, 'گلکسی اس ۲۴' ) );
		self::assertTrue( Normalizer::matches_search( $index, 'اولترا گلکسی' ), 'ترتیب ترم‌ها نباید مهم باشد' );
		self::assertTrue( Normalizer::matches_search( $index, 'galaxy ultra' ) );
		self::assertFalse( Normalizer::matches_search( $index, 'آیفون' ) );
		self::assertFalse( Normalizer::matches_search( $index, 'گلکسی پلاس' ), 'یک ترم ناموجود = عدم تطابق' );
		self::assertTrue( Normalizer::matches_search( $index, '' ), 'کوئری خالی همه‌چیز را می‌گیرد' );
	}

	public function test_short_name_strips_long_prefixes_and_fa_models(): void {
		// سند بند ۲: پیرایش «گوشی موبایل» و نگاشت مدل لاتین به فارسی روان.
		$short = Normalizer::short_name( 'گوشی موبایل سامسونگ مدل Galaxy S24 Ultra' );
		self::assertStringContainsString( 'گلکسی', $short );
		self::assertStringNotContainsString( 'گوشی موبایل', $short );
		self::assertStringNotContainsString( 'مدل', $short );

		$apple = Normalizer::short_name( 'گوشی موبایل اپل iPhone 16 Pro Max' );
		self::assertStringContainsString( 'آیفون', $apple );
		self::assertStringNotContainsString( 'گوشی موبایل', $apple );
	}

	public function test_details_summary_priority_cap_and_filtering(): void {
		// سند بند ۲/As-built: اولویت حافظه/رم، سقف ۶ ردیف، حذف مقادیر بلندِ «سایر».
		$specs = [
			'رنگ بندی'      => 'مشکی مات',
			'تراشه'         => 'Snapdragon 8 Gen 3',
			'باتری'         => '5000',
			'دوربین اصلی'   => '50 مگاپیکسل',
			'اندازه نمایشگر' => '6.1 اینچ',
			'وزن'           => '187 گرم',
			'ابعاد'         => '147.5 × 71.5 × 7.8 میلی‌متر',
		];
		$rows = Normalizer::details_summary( $specs, '512', '12' );

		self::assertLessThanOrEqual( 6, count( $rows ), 'حداکثر ۶ ردیف' );
		self::assertSame( [ 'حافظه داخلی', '۵۱۲ گیگابایت' ], $rows[0], 'حافظه داخلی param جدا و اول است' );
		self::assertSame( [ 'حافظه رم', '۱۲ گیگابایت' ], $rows[1] );

		$labels = array_column( $rows, 0 );
		self::assertContains( 'تراشه', $labels );
		self::assertNotContains( 'رنگ بندی', $labels, 'رنگ بندی در خلاصه بالا نمی‌آید (استثنای سند)' );

		$long = Normalizer::details_summary( [ 'توضیحات سازنده' => str_repeat( 'توضیح بلند ', 12 ) ], '', '' );
		self::assertSame( [], $long, 'مقدار بلندِ سایر مشخصات حذف می‌شود' );
	}
}
