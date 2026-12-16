<?php
/**
 * تست جریان revision پنل تنظیمات (دور ۶، بند D ممیزی سخت‌گیرانه):
 * ذخیره پشت‌سرهم تب‌های مختلف با revision برگشتی از پاسخ، بدون ۴۰۹؛
 * revision کهنه پیام فارسی واضح با وضعیت ۴۰۹ می‌دهد؛ reset هم revision
 * تازه در پاسخ دارد.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Admin\ThemeOptions\AjaxHandlers;
use JaamStore\Admin\ThemeOptions\OptionsSchema;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class AjaxRevisionFlowTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		unset( $GLOBALS['jaam_test_options']['jaamstore_options'], $GLOBALS['jaam_test_options']['jaamstore_options_revision'] );
		$_POST = [ '_ajax_nonce' => 'fake-nonce' ];
	}

	protected function tearDown(): void {
		$_POST = [];
		parent::tearDown();
	}

	private function save_section(string $section, string $revision, array $fields): \JaamFakeJsonResponse {
		$_POST['section']      = $section;
		$_POST['revision']     = $revision;
		$_POST['jaam_options'] = [ $section => $fields ];
		try {
			AjaxHandlers::save_options();
		} catch ( \JaamFakeJsonResponse $r ) {
			return $r;
		}
		self::fail( 'save_options باید پاسخ JSON می‌داد' );
	}

	public function test_sequential_saves_across_tabs_with_returned_revision(): void {
		$rev = (string) OptionsSchema::revision();

		$r1 = $this->save_section( 'general', $rev, [ 'brand_name' => 'جم استور یک' ] );
		self::assertTrue( $r1->success );
		self::assertSame( 200, $r1->status );
		self::assertArrayHasKey( 'revision', $r1->data );
		$rev = (string) $r1->data['revision'];

		// ذخیره تب دوم با revision برگشتی — همان کاری که JS ثابت‌شده می‌کند.
		$r2 = $this->save_section( 'contact', $rev, [ 'mobile' => '09120000000' ] );
		self::assertTrue( $r2->success, 'ذخیره تب دوم نباید ۴۰۹ بدهد' );
		$rev = (string) $r2->data['revision'];

		$r3 = $this->save_section( 'orders', $rev, [ 'shipping_note' => 'ارسال رایگان' ] );
		self::assertTrue( $r3->success, 'ذخیره تب سوم هم موفق است' );
		$rev = (string) $r3->data['revision'];

		self::assertSame( $rev, (string) OptionsSchema::revision() );
		self::assertSame( 'ارسال رایگان', OptionsSchema::get_section( 'orders' )['shipping_note'] ?? null );
	}

	public function test_stale_revision_rejected_with_clear_persian_message(): void {
		$rev = (string) OptionsSchema::revision();
		$this->save_section( 'general', $rev, [ 'brand_name' => 'نام تازه' ] );

		// revision قدیمی (مثل JS قبل از اصلاح که فقط فرم فعلی را به‌روز می‌کرد).
		$stale = $this->save_section( 'contact', $rev, [ 'mobile' => '09120000000' ] );

		self::assertFalse( $stale->success );
		self::assertSame( 409, $stale->status );
		self::assertIsArray( $stale->data );
		self::assertArrayHasKey( 'message', $stale->data );
		self::assertStringContainsString( 'تازه کنید', (string) $stale->data['message'] );
	}

	public function test_reset_returns_fresh_revision(): void {
		$rev = (string) OptionsSchema::revision();
		$save = $this->save_section( 'general', $rev, [ 'brand_name' => 'برای بازنشانی' ] );
		$rev  = (string) $save->data['revision'];

		$_POST['section']  = 'general';
		$_POST['revision'] = $rev;
		try {
			AjaxHandlers::reset_section();
			self::fail( 'reset_section باید پاسخ JSON می‌داد' );
		} catch ( \JaamFakeJsonResponse $r ) {
			self::assertTrue( $r->success );
			self::assertArrayHasKey( 'revision', $r->data, 'پاسخ reset باید revision تازه داشته باشد' );
			self::assertSame( OptionsSchema::revision(), (int) $r->data['revision'] );
		}
	}

	public function test_save_without_valid_nonce_rejected(): void {
		$_POST['_ajax_nonce'] = 'forged';
		$_POST['section']     = 'general';
		$_POST['revision']    = '0';
		$_POST['jaam_options'] = [ 'general' => [ 'brand_name' => 'x' ] ];

		try {
			AjaxHandlers::save_options();
			self::fail( 'باید رد می‌شد' );
		} catch ( \JaamFakeJsonResponse $r ) {
			self::assertFalse( $r->success );
		}
	}
}
