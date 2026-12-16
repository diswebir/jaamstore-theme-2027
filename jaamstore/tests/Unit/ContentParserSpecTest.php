<?php
/**
 * تست‌های مشخصات‌محور ContentParser (دور ۵ — سند فاز ۷ گام ۱ و TASKS):
 * زمان مطالعه = کلمات ÷ ۲۰۰ (سقف به بالا، حداقل ۱)، TOC از H2/H3 با
 * شناسه یکتا و حفظ id آماده، مخفی وقتی تیتر نیست، آکاردئون قوانین.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Magazine\ContentParser;
use PHPUnit\Framework\TestCase;

final class ContentParserSpecTest extends TestCase {

	private function words( int $n ): string {
		return '<p>' . str_repeat( 'کلمه ', $n ) . '</p>';
	}

	public function test_reading_time_boundaries(): void {
		self::assertSame( 1, ContentParser::reading_time_from_content( $this->words( 1 ) ) );
		self::assertSame( 1, ContentParser::reading_time_from_content( $this->words( 199 ) ) );
		self::assertSame( 1, ContentParser::reading_time_from_content( $this->words( 200 ) ) );
		self::assertSame( 2, ContentParser::reading_time_from_content( $this->words( 201 ) ) );
		self::assertSame( 2, ContentParser::reading_time_from_content( $this->words( 400 ) ) );
		self::assertSame( 3, ContentParser::reading_time_from_content( $this->words( 401 ) ) );
		self::assertSame( 5, ContentParser::reading_time_from_content( $this->words( 1000 ) ) );
	}

	public function test_reading_time_ignores_tags_and_attributes(): void {
		// تگ‌ها و متن داخل attribute نباید کلمه شمرده شوند.
		$html = '<p class="a b">' . str_repeat( 'واژه ', 200 ) . '</p><img alt="متن جایگزین طولانی" src="x.webp">';
		self::assertSame( 1, ContentParser::reading_time_from_content( $html ) );
		self::assertSame( 1, ContentParser::reading_time_from_content( '<p></p><div>  </div>' ) );
	}

	public function test_toc_extracts_h2_h3_in_order_with_levels(): void {
		$toc = ContentParser::toc_from_content( '<h2>معرفی</h2><p>متن</p><h3>جزئیات فنی</h3><h2>قیمت نهایی</h2>' );

		self::assertCount( 3, $toc );
		self::assertSame( [ 2, 3, 2 ], array_column( $toc, 'level' ) );
		self::assertSame( [ 'معرفی', 'جزئیات فنی', 'قیمت نهایی' ], array_column( $toc, 'text' ) );
		$ids = array_column( $toc, 'id' );
		self::assertSame( $ids, array_values( array_unique( $ids ) ), 'شناسه‌ها یکتا' );
		foreach ( $ids as $id ) {
			self::assertNotSame( '', $id );
		}
	}

	public function test_toc_slugifies_latin_headings(): void {
		$toc = ContentParser::toc_from_content( '<h2>Price List &amp; Deals!</h2>' );
		self::assertSame( 'price-list-deals', $toc[0]['id'] );
	}

	public function test_toc_preserves_existing_id_and_deduplicates(): void {
		$toc = ContentParser::toc_from_content( '<h2 id="custom">عنوان اول</h2><h2 id="custom">عنوان دوم</h2><h2>عنوان سوم</h2>' );

		self::assertSame( 'custom', $toc[0]['id'], 'id آماده حفظ می‌شود' );
		self::assertSame( 'custom-2', $toc[1]['id'], 'تکراری پسوند می‌گیرد' );
		self::assertNotSame( '', $toc[2]['id'] );
		self::assertNotSame( $toc[2]['id'], $toc[0]['id'] );
	}

	public function test_toc_skips_empty_headings_and_handles_no_headings(): void {
		self::assertSame( [], ContentParser::toc_from_content( '<p>بدون تیتر</p>' ) );
		self::assertSame( [], ContentParser::toc_from_content( '' ) );

		$toc = ContentParser::toc_from_content( '<h2></h2><h3>   </h3><h2>واقعی</h2>' );
		self::assertCount( 1, $toc );
		self::assertSame( 'واقعی', $toc[0]['text'] );
	}

	public function test_toc_strips_inner_markup_from_text(): void {
		$toc = ContentParser::toc_from_content( '<h2>قیمت <strong>نهایی</strong> امروز</h2>' );
		self::assertSame( 'قیمت نهایی امروز', $toc[0]['text'] );
	}

	public function test_add_heading_ids_injects_toc_ids(): void {
		$content = '<h2>بخش اول</h2><p>متن</p><h2>بخش دوم</h2>';
		$toc     = ContentParser::toc_from_content( $content );
		$withIds = ContentParser::add_heading_ids( $content, $toc );

		foreach ( $toc as $entry ) {
			self::assertStringContainsString( 'id="' . $entry['id'] . '"', $withIds );
		}
		self::assertSame( 2, substr_count( $withIds, 'id="' ), 'دقیقاً دو شناسه تزریق شده' );
	}

	public function test_add_heading_ids_never_duplicates_existing_id(): void {
		$content = '<h2 id="mine">مقدمه</h2><h2>ادامه</h2>';
		$toc     = ContentParser::toc_from_content( $content );
		$withIds = ContentParser::add_heading_ids( $content, $toc );

		self::assertSame( 1, substr_count( $withIds, 'id="mine"' ) );
	}

	public function test_accordion_groups_no_heading_and_empty(): void {
		self::assertSame( [], ContentParser::accordion_groups_from_content( '' ) );
		self::assertSame( [], ContentParser::accordion_groups_from_content( '   ' ) );

		$groups = ContentParser::accordion_groups_from_content( '<p>بدنه آزاد</p>' );
		self::assertCount( 1, $groups );
		self::assertSame( '', $groups[0]['title'] );
		self::assertStringContainsString( 'بدنه آزاد', $groups[0]['body'] );
	}

	public function test_accordion_groups_split_on_heading_levels(): void {
		$groups = ContentParser::accordion_groups_from_content(
			'<p>مقدمه</p><h2>قسمت اول</h2><p>متن اول</p><h3>زیرقسمت</h3><p>متن دوم</p>'
		);

		self::assertCount( 3, $groups );
		self::assertSame( 'قسمت اول', $groups[1]['title'] );
		self::assertStringContainsString( 'متن اول', $groups[1]['body'] );
		self::assertStringNotContainsString( 'متن دوم', $groups[1]['body'], 'بدنه گروه تا تیتر بعدی است' );
		self::assertSame( 'زیرقسمت', $groups[2]['title'] );
	}
}
