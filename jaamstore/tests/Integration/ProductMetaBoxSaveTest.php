<?php
/**
 * تست امنیتی ذخیره متاباکس محصول (ProductMetaBox::save): نانس، قابلیت
 * ویرایش، و پاک‌سازی مقادیر (حالت قیمت، رنگ‌ها با اعتبارسنجی hex).
 *
 * بازبینی دور ۴: مسیر ذخیره متاباکس‌ها قبلاً تست نداشت.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Admin\MetaBoxes\ProductMetaBox;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class ProductMetaBoxSaveTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		$GLOBALS['jaam_test_meta'] = [];
		$GLOBALS['jaam_fake_current_user_can'] = true;
		$_POST = [];
	}

	protected function tearDown(): void {
		unset( $GLOBALS['jaam_fake_current_user_can'] );
		$_POST = [];
		parent::tearDown();
	}

	private function valid_post( array $overrides = [] ): array {
		return array_merge( [
			'jaam_product_nonce' => 'fake-nonce', // همان wp_create_nonce جعلی هارنس.
			'_jaam_short_name'   => 'آیفون ۱۷',
			'_jaam_caption'      => 'ظرفیت ۲۵۶ گیگابایت',
			'_jaam_price_mode'   => 'auto',
			'_jaam_warranty'     => 'گارانتی ۱۸ ماهه',
			'_jaam_in_box'       => 'کابل شارژ',
		], $overrides );
	}

	public function test_valid_save_stores_delimitation_fields(): void {
		$_POST = $this->valid_post( [
			'_jaam_short_name' => 'آیفون <b>۱۷</b>',
			'_jaam_price_mode' => 'force_inquiry',
		] );

		ProductMetaBox::save( 501 );

		$meta = $GLOBALS['jaam_test_meta'][501] ?? [];
		self::assertArrayHasKey( '_jaam_short_name', $meta );
		self::assertStringNotContainsString( '<b>', (string) $meta['_jaam_short_name'], 'تگ HTML پاک‌سازی می‌شود' );
		self::assertStringContainsString( 'آیفون', (string) $meta['_jaam_short_name'] );
		self::assertSame( 'force_inquiry', $meta['_jaam_price_mode'] );
		self::assertSame( 'گارانتی ۱۸ ماهه', $meta['_jaam_warranty'] );
	}

	public function test_invalid_price_mode_falls_back_to_auto(): void {
		$_POST = $this->valid_post( [ '_jaam_price_mode' => 'evil-mode' ] );

		ProductMetaBox::save( 502 );

		self::assertSame( 'auto', $GLOBALS['jaam_test_meta'][502]['_jaam_price_mode'] ?? null );
	}

	public function test_bad_nonce_writes_nothing(): void {
		$_POST = $this->valid_post( [ 'jaam_product_nonce' => 'forged' ] );

		ProductMetaBox::save( 503 );

		self::assertEmpty( $GLOBALS['jaam_test_meta'][503] ?? [] );
	}

	public function test_missing_nonce_writes_nothing(): void {
		$_POST = $this->valid_post();
		unset( $_POST['jaam_product_nonce'] );

		ProductMetaBox::save( 504 );

		self::assertEmpty( $GLOBALS['jaam_test_meta'][504] ?? [] );
	}

	public function test_without_edit_capability_writes_nothing(): void {
		$GLOBALS['jaam_fake_current_user_can'] = false;
		$_POST = $this->valid_post();

		ProductMetaBox::save( 505 );

		self::assertEmpty( $GLOBALS['jaam_test_meta'][505] ?? [] );
	}

	public function test_colors_are_validated_and_normalized(): void {
		$_POST = $this->valid_post( [
			'_jaam_colors' => [
				[ 'name' => 'قرمز', 'hex' => '#FF0000' ],
				[ 'name' => 'رنگ-ناموجود-xyz', 'hex' => 'not-a-hex' ],
				[ 'name' => '', 'hex' => '#00FF00' ],
			],
		] );

		ProductMetaBox::save( 506 );

		$colors = $GLOBALS['jaam_test_meta'][506]['_jaam_colors'] ?? null;
		self::assertIsArray( $colors );
		self::assertCount( 2, $colors, 'ردیف با hex نامعتبر و نام ناشناخته حذف می‌شود' );
		self::assertSame( [ 'name' => 'قرمز', 'hex' => '#ff0000' ], $colors[0] );
		self::assertSame( '#00ff00', $colors[1]['hex'] );
		self::assertSame( '#00ff00', $colors[1]['name'], 'نام خالی با خود hex پر می‌شود' );
	}
}
