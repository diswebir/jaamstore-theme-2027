<?php
/**
 * تست‌های واحد لیست قیمت روز (فاز ۵).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Storefront\DailyPrice;
use PHPUnit\Framework\TestCase;

final class DailyPriceTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	public function test_request_defaults_to_priced_products(): void {
		$args = DailyPrice::request( array() );

		$this->assertTrue( $args['priced'] );
		$this->assertArrayNotHasKey( 'category', $args );
		$this->assertSame( 100, $args['per_page'] );
	}

	public function test_request_resolves_panel_term_to_category(): void {
		OptionsSchema::update( array( 'shop' => array( 'daily_price_category' => 5 ) ) );
		$GLOBALS['jaam_test']['terms'][5] = (object) array(
			'term_id' => 5,
			'slug'    => 'daily-list',
			'name'    => 'لیست روز',
			'parent'  => 0,
		);

		$args = DailyPrice::request( array() );

		$this->assertSame( 'daily-list', $args['category'] );
		$this->assertFalse( $args['priced'], 'ترمِ تنظیم‌شده جایگزین فیلتر قیمت می‌شود.' );
	}

	public function test_request_falls_back_when_term_missing(): void {
		OptionsSchema::update( array( 'shop' => array( 'daily_price_category' => 99 ) ) );

		$args = DailyPrice::request( array() );

		$this->assertTrue( $args['priced'] );
		$this->assertArrayNotHasKey( 'category', $args );
	}

	public function test_request_per_page_from_panel_with_bounds(): void {
		OptionsSchema::update( array( 'shop' => array( 'daily_price_per_page' => 50 ) ) );
		$this->assertSame( 50, DailyPrice::request( array() )['per_page'] );

		// کف و سقف: کمتر از ۱ → ۱؛ بیشتر از ۵۰۰ → ۵۰۰.
		OptionsSchema::update( array( 'shop' => array( 'daily_price_per_page' => 0 ) ) );
		$this->assertSame( 1, DailyPrice::request( array() )['per_page'] );

		OptionsSchema::update( array( 'shop' => array( 'daily_price_per_page' => 9999 ) ) );
		$this->assertSame( 500, DailyPrice::request( array() )['per_page'] );
	}

	public function test_banner_respects_toggle_and_text(): void {
		$banner = DailyPrice::banner();
		$this->assertTrue( $banner['on'] );
		$this->assertStringContainsString( 'قیمت‌ها', $banner['text'] );

		OptionsSchema::update( array( 'shop' => array( 'daily_price_banner_on' => false ) ) );
		$this->assertFalse( DailyPrice::banner()['on'] );

		OptionsSchema::update(
			array(
				'shop' => array(
					'daily_price_banner_on' => true,
					'daily_price_banner'    => 'متن سفارشی',
				),
			)
		);
		$banner = DailyPrice::banner();
		$this->assertTrue( $banner['on'] );
		$this->assertSame( 'متن سفارشی', $banner['text'] );
	}

	public function test_banner_empty_text_disables_it(): void {
		OptionsSchema::update( array( 'shop' => array( 'daily_price_banner' => '' ) ) );

		$this->assertFalse( DailyPrice::banner()['on'] );
	}

	public function test_phone_from_support_mobile(): void {
		$phone = DailyPrice::phone();

		$this->assertSame( '۰۹۱۳ ۸۰۰ ۸۷۶۳', $phone['label'] );
		$this->assertSame( 'tel:09138008763', $phone['url'] );

		OptionsSchema::update( array( 'contact' => array( 'support_mobile' => '0912-000 1122' ) ) );
		$phone = DailyPrice::phone();
		$this->assertSame( 'tel:09120001122', $phone['url'] );
		$this->assertSame( '۰۹۱۳ ۸۰۰ ۸۷۶۳', $phone['label'] );
	}
}
