<?php
/**
 * تست عنوان سند (ThemeSetup::title_parts) — ممیزی BUG-6/BUG-10:
 * نام کوتاه محصول عین رفرنس، عبارت ۴۰۴ عین رفرنس، و عدم تکرار
 * «جم استور | جم استور» در صفحه اصلی.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Setup\ThemeSetup;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class ThemeTitleTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		$GLOBALS['jaam_fake_bloginfo'] = [
			'name'        => 'جم استور',
			'description' => 'Just another WordPress site',
		];
	}

	public function test_product_title_uses_short_name(): void {
		$full_name = 'گوشی موبایل آیفون ۱۷ پرو مکس | حافظه ۲۵۶ گیگابایت نسخه گلوبال';
		$GLOBALS['jaam_test_products'][77] = new \JaamFakeWCProduct( [
			'id'   => 77,
			'name' => $full_name,
			'slug' => 'iphone17-pro-max',
		] );
		$GLOBALS['jaam_fake_current_id'] = 77;
		$GLOBALS['jaam_fake_is_product'] = true;

		$parts = ThemeSetup::title_parts( [ 'title' => $full_name ] );

		self::assertNotSame( $full_name, $parts['title'] );
		self::assertStringContainsString( 'آیفون', $parts['title'] );
		self::assertSame( 'جم استور', $parts['site'] );
	}

	public function test_404_title_matches_reference(): void {
		$GLOBALS['jaam_fake_is_404'] = true;

		$parts = ThemeSetup::title_parts( [ 'title' => 'Page not found' ] );

		self::assertSame( 'صفحه پیدا نشد', $parts['title'] );
	}

	public function test_front_page_title_not_duplicated(): void {
		$GLOBALS['jaam_fake_is_front_page'] = true;

		$parts = ThemeSetup::title_parts( [ 'title' => 'جم استور' ] );

		self::assertSame( 'جم استور', $parts['title'] );
		self::assertSame( 'فروشگاه موبایل و لوازم جانبی', $parts['tagline'] );
		self::assertArrayNotHasKey( 'site', $parts );
	}

	public function test_regular_page_title_untouched(): void {
		$parts = ThemeSetup::title_parts( [ 'title' => 'مجله جم' ] );

		self::assertSame( 'مجله جم', $parts['title'] );
		self::assertSame( 'جم استور', $parts['site'] );
	}
}
