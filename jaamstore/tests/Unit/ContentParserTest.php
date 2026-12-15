<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Magazine\ContentParser;
use PHPUnit\Framework\TestCase;

/**
 * تست‌های ContentParser — همگام‌سازی id تیترها با TOC و زمان مطالعه.
 * (باگ اصلاح‌شده در آدیت فاز ۰–۳: تیتر دارای id آماده، در TOC همان id را می‌گرفت.)
 */
final class ContentParserTest extends TestCase {

	public function test_toc_preserves_existing_heading_id(): void {
		$content = '<h2 id="custom-anchor">عنوان اول</h2><h2>عنوان دوم فارسی</h2><h3>Heading Three</h3>';
		$toc = ContentParser::toc_from_content( $content );

		self::assertCount( 3, $toc );
		self::assertSame( 'custom-anchor', $toc[0]['id'] );
		self::assertSame( 'heading-2', $toc[1]['id'] );
		self::assertSame( 'heading-three', $toc[2]['id'] );
		self::assertSame( 3, $toc[2]['level'] );
	}

	public function test_add_heading_ids_aligns_with_toc(): void {
		$content = '<h2 id="custom-anchor">عنوان اول</h2><h2>عنوان دوم فارسی</h2>';
		$toc = ContentParser::toc_from_content( $content );
		$with_ids = ContentParser::add_heading_ids( $content, $toc );

		// id موجود دست نخورده می‌ماند و id ساخته‌شده روی تیتر دوم می‌نشیند (هم‌تراز با TOC).
		self::assertStringContainsString( 'id="custom-anchor"', $with_ids );
		self::assertSame( 1, substr_count( $with_ids, 'id="custom-anchor"' ) );
		self::assertStringContainsString( 'id="heading-2"', $with_ids );
	}

	public function test_reading_time_from_content(): void {
		self::assertSame( 1, ContentParser::reading_time_from_content( '' ) );
		self::assertSame( 1, ContentParser::reading_time_from_content( '<p>' . str_repeat( 'کلمه ', 200 ) . '</p>' ) );
		self::assertSame( 2, ContentParser::reading_time_from_content( '<p>' . str_repeat( 'کلمه ', 201 ) . '</p>' ) );
	}
}
