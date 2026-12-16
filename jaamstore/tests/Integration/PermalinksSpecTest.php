<?php
/**
 * تست‌های مشخصات‌محور پرمالینک و برگه‌های سیستمی (دور ۵ — سند فاز ۰
 * بخش ۲ و ۳): دقیقاً ۱۴ برگه با نامک/عنوان/قالب سند، ۸ نامک مستعار،
 * وجود فایل قالب روی دیسک، و idempotent بودن create_system_pages.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Setup\Permalinks;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class PermalinksSpecTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
	}

	/** کلید => [نامک پیش‌فرض، عنوان، قالب] — عین جدول سند فاز ۰ بخش ۳. */
	public function system_pages_provider(): array {
		return [
			'shop'        => [ 'shop', 'shop', 'فروشگاه', null ],
			'categories'  => [ 'categories', 'categories', 'همه دسته‌بندی‌ها', 'page-templates/template-categories.php' ],
			'daily-price' => [ 'daily-price', 'daily-price', 'لیست قیمت روز', 'page-templates/template-daily-price.php' ],
			'compare'     => [ 'compare', 'compare', 'مقایسه محصولات', 'page-templates/template-compare.php' ],
			'wishlist'    => [ 'wishlist', 'wishlist', 'علاقه‌مندی‌ها', 'page-templates/template-wishlist.php' ],
			'cart'        => [ 'cart', 'cart', 'سبد خرید جم استور', 'page-templates/template-cart.php' ],
			'checkout'    => [ 'checkout', 'checkout', 'ثبت سفارش جم استور', 'page-templates/template-checkout.php' ],
			'tracing'     => [ 'tracing', 'tracing', 'پیگیری سفارش', 'page-templates/template-tracing.php' ],
			'account'     => [ 'account', 'my_account', 'حساب کاربری', 'page-templates/template-account.php' ],
			'blog'        => [ 'blog', 'blog', 'مجله جم', null ],
			'faq'         => [ 'faq', 'faq', 'سوالات متداول', 'page-templates/template-faq.php' ],
			'terms'       => [ 'terms', 'terms', 'قوانین و مقررات', 'page-templates/template-terms.php' ],
			'licenses'    => [ 'licenses', 'licenses', 'مجوزهای فروشگاه', 'page-templates/template-licenses.php' ],
			'contact'     => [ 'contact', 'contact', 'ارتباط با ما', 'page-templates/template-contact.php' ],
		];
	}

	public function test_registry_has_exactly_the_14_spec_pages(): void {
		self::assertSame( array_keys( $this->system_pages_provider() ), array_keys( Permalinks::system_pages() ) );
	}

	/** @dataProvider system_pages_provider */
	public function test_each_page_matches_spec_slug_title_template(string $key, string $slug, string $title, ?string $template): void {
		$pages = Permalinks::system_pages();
		self::assertArrayHasKey( $key, $pages );
		self::assertSame( [ $slug, $title, $template ], $pages[ $key ], $key );
	}

	public function test_every_assigned_template_file_exists(): void {
		$dir = get_template_directory();
		foreach ( Permalinks::system_pages() as $key => $definition ) {
			$template = $definition[2];
			if ( null === $template ) {
				continue;
			}
			self::assertFileExists( $dir . '/' . $template, $key . ' → ' . $template );
		}
	}

	public function test_aliases_are_exactly_the_8_spec_entries(): void {
		$expected = [
			'وبلاگ'            => 'blog',
			'مقایسه'          => 'compare',
			'لیست-علاقه-مندی'  => 'wishlist',
			'سوالات-متداول'    => 'faq',
			'قوانین-و-مقررات'  => 'terms',
			'مجوز-ها'         => 'licenses',
			'ارتباط-با-ما'     => 'contact',
			'my-account'      => 'my_account',
		];
		self::assertSame( $expected, Permalinks::aliases() );
	}

	public function test_create_system_pages_is_idempotent_and_empty(): void {
		$first = Permalinks::create_system_pages();

		self::assertCount( 14, $first['created'], 'هر ۱۴ برگه در اجرا اول ساخته می‌شود' );
		self::assertSame( [], $first['skipped'] );
		self::assertCount( 14, $GLOBALS['jaam_fake_pages'] ?? [] );

		// برگه‌ها خالی‌اند (بدون محصول/مقاله نمونه) — محتوای نمونه هرگز ساخته نمی‌شود.
		foreach ( $GLOBALS['jaam_fake_pages'] as $slug => $page ) {
			self::assertSame( '', $page['post_content'] ?? '', $slug );
		}

		$second = Permalinks::create_system_pages();

		self::assertSame( [], $second['created'], 'اجرا دوم هیچ برگه تکراری نمی‌سازد' );
		self::assertCount( 14, $second['skipped'] );
		self::assertCount( 14, $GLOBALS['jaam_fake_pages'] ?? [] );
	}
}
