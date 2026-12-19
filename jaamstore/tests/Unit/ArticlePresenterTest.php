<?php
/**
 * تست واحد پاک‌سازی چکیده مقاله (فاز ۷ گام ۱ — ArticlePresenter).
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Magazine\ArticlePresenter;
use PHPUnit\Framework\TestCase;

final class ArticlePresenterTest extends TestCase {

	public function test_clean_excerpt_strips_showcase_emojis_and_normalizes(): void {
		self::assertSame(
			'بررسی آیفون ۱۷ پرو؛ قیمت در بازار ایران',
			ArticlePresenter::clean_excerpt('🔥 بررسی آیفون 17 پرو؛ ✨ قیمت در بازار ایران')
		);
	}

	public function test_clean_excerpt_collapses_whitespace(): void {
		self::assertSame(
			'متن با فاصله‌های اضافه',
			ArticlePresenter::clean_excerpt("  متن   با\n\nفاصله‌های   اضافه  ")
		);
		self::assertSame( '', ArticlePresenter::clean_excerpt('   ') );
		self::assertSame( '', ArticlePresenter::clean_excerpt('🔥✨') );
	}
}
