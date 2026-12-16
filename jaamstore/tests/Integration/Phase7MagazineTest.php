<?php
/**
 * تست یکپارچه فاز ۷ روی هارنس وردپرس جعلی:
 * مقاله ویژه از میان نامزدها، تاریخ شمسی انتشار و دسته اصلی مقاله.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Magazine\ArticlePresenter;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class Phase7MagazineTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();

		$GLOBALS['jaam_fake_terms'] = [
			11 => [ 'term_id' => 11, 'slug' => 'guides', 'name' => 'راهنمای خرید', 'parent' => 0, 'count' => 3 ],
			12 => [ 'term_id' => 12, 'slug' => 'reviews', 'name' => 'نقد و بررسی', 'parent' => 0, 'count' => 2 ],
		];

		// 20 مارس 2024 = ۱ فروردین ۱۴۰۳.
		$ts = gmmktime( 10, 0, 0, 3, 20, 2024 );
		jaam_fake_add_post( 401, 'post', 'publish', 'mag-guide', $ts, [ 11 ] );
		jaam_fake_add_post( 402, 'post', 'publish', 'mag-review', $ts, [ 12 ] );
		jaam_fake_add_post( 403, 'post', 'publish', 'mag-third', $ts, [ 11 ] );

		$GLOBALS['jaam_test_meta'][402]['_jaam_is_featured_post'] = '1';
	}

	public function test_featured_post_id_picks_marked_candidate(): void {
		self::assertSame( 402, ArticlePresenter::featured_post_id( [ 401, 402, 403 ] ) );
		self::assertSame( 0, ArticlePresenter::featured_post_id( [ 401, 403 ] ) );
		self::assertSame( 0, ArticlePresenter::featured_post_id( [] ) );
		self::assertSame( 0, ArticlePresenter::featured_post_id( [ 0, -5 ] ) );
	}

	public function test_primary_category_from_post_terms(): void {
		$cat = ArticlePresenter::primary_category( 401 );
		self::assertSame( 11, $cat['term_id'] );
		self::assertSame( 'راهنمای خرید', $cat['name'] );

		self::assertSame( [ 'term_id' => 0, 'name' => '', 'url' => '' ], ArticlePresenter::primary_category( 999 ) );
		self::assertSame( [ 'term_id' => 0, 'name' => '', 'url' => '' ], ArticlePresenter::primary_category( 0 ) );
	}

	public function test_date_label_is_jalali(): void {
		self::assertSame( '۱ فروردین ۱۴۰۳', ArticlePresenter::date_label( 401 ) );
		self::assertSame( '', ArticlePresenter::date_label( 999 ) );
	}

	public function test_related_excludes_self(): void {
		// WP_Query جعلی هارنس category__in را اعمال نمی‌کند؛ فقط قرارداد «حذف خودش» اینجا قابل اثبات است.
		// مسیر دسته در کد با category__in به WP واقعی داده می‌شود (تست WP_Query واقعی در فاز ۸).
		$related = ArticlePresenter::related_post_ids( 401, 3 );
		self::assertNotContains( 401, $related );
		self::assertNotContains( 403, ArticlePresenter::related_post_ids( 403, 3 ) );
	}
}
