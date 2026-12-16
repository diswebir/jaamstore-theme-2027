<?php
/**
 * تست‌های رگرسیون ممیزی عمیق پنل ادمین (دور ممیزی پنل):
 * ورودی آرایه‌ای روی فیلد اسکالر (هشدار Array to string)، ردیف‌های خالی
 * تکرارگرها، dedupe/cap شناسه‌های دستی، ارقام فارسی در فیلدهای عددی،
 * شناسه منفی، HTML خام در کلیدهای مشخصات، حذف بخش در sections_order،
 * دور زدن قفل revision با آرایه، و رندر با داده ذخیره‌شده خراب/ناقص.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Admin\MetaBoxes\ArticleMetaBox;
use JaamStore\Admin\MetaBoxes\CategoryTermMeta;
use JaamStore\Admin\MetaBoxes\ProductMetaBox;
use JaamStore\Admin\ThemeOptions\AjaxHandlers;
use JaamStore\Admin\ThemeOptions\OptionsDefaults;
use JaamStore\Admin\ThemeOptions\OptionsPage;
use JaamStore\Admin\ThemeOptions\OptionsSchema;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class PanelAuditFixesTest extends TestCase {

	/** @var string[] */
	private array $warnings = [];

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		$GLOBALS['jaam_test_meta']      = [];
		$GLOBALS['jaam_test_term_meta'] = [];
		$GLOBALS['jaam_fake_current_user_can'] = true;
		unset( $GLOBALS['jaam_test_options']['jaamstore_options'], $GLOBALS['jaam_test_options']['jaamstore_options_rev'] );
		$this->warnings = [];
		set_error_handler( function ( int $no, string $msg ): bool {
			$this->warnings[] = $msg;
			return true;
		} );
	}

	protected function tearDown(): void {
		restore_error_handler();
		unset( $GLOBALS['jaam_fake_current_user_can'] );
		$_POST = [];
		parent::tearDown();
	}

	private function assertNoWarnings( string $context = '' ): void {
		self::assertSame( [], $this->warnings, 'هشدار PHP در ' . $context . ': ' . implode( ' | ', $this->warnings ) );
	}

	/* ---------------- ورودی آرایه‌ای روی فیلد اسکالر ---------------- */

	public function test_array_input_on_scalar_fields_produces_no_warnings(): void {
		$evil = [ 'x' => 'y' ];
		foreach ( [ 'general', 'contact', 'header', 'shop', 'orders' ] as $section ) {
			OptionsSchema::sanitize_section( $section, [
				'brand_name'         => $evil,
				'email'              => $evil,
				'logo_url'           => $evil,
				'search_placeholder' => $evil,
				'mode'               => $evil,
				'buy_box_note'       => $evil,
				'attribute_map'      => [ 'brand' => $evil ],
			], true );
		}
		OptionsSchema::sanitize_section( 'homepage', [
			'rail1' => [ 'title' => $evil, 'icon' => $evil, 'source' => $evil, 'count' => $evil ],
			'spec_groups' => [ [ 'name' => $evil, 'keys_text' => $evil ] ],
		], true );
		$this->assertNoWarnings( 'sanitize با ورودی آرایه‌ای' );
	}

	public function test_array_values_fall_back_safely(): void {
		$clean = OptionsSchema::sanitize_section( 'general', [ 'brand_name' => [ 'x' ], 'logo_url' => [ 'x' ] ], true );
		self::assertSame( '', $clean['brand_name'] );
		self::assertSame( '', $clean['logo_url'] );
		$this->assertNoWarnings();
	}

	/* ---------------- ردیف‌های خالی تکرارگرها ---------------- */

	public function test_empty_repeater_rows_are_dropped(): void {
		$home = OptionsSchema::sanitize_section( 'homepage', [
			'slides'       => [ [ 'title' => '', 'subtitle' => '', 'image' => '', 'button_text' => '', 'url' => '' ] ],
			'benefits'     => [ [ 'title' => '', 'text' => '', 'icon' => '', 'url' => '' ] ],
			'brands'       => [ 'items' => [ [ 'label' => '', 'url' => '', 'category_id' => 0 ] ] ],
			'category_row' => [ 'items' => [ [ 'label' => '', 'url' => '', 'image' => '' ] ] ],
		], true );
		self::assertCount( 0, $home['slides'], 'اسلاید خالی حذف می‌شود' );
		self::assertCount( 0, $home['benefits'] );
		self::assertCount( 0, $home['brands']['items'] );
		self::assertCount( 0, $home['category_row']['items'] );

		$header = OptionsSchema::sanitize_section( 'header', [
			'desktop_bar_items' => [ [ 'label' => '', 'url' => '', 'enabled' => 1 ] ],
			'megamenu'          => [
				[
					'title'   => '',
					'enabled' => 1,
					'columns' => [ [ 'title' => '', 'links' => [ [ 'label' => '', 'url' => '' ] ] ] ],
					'promo'   => [ 'title' => '', 'image' => '', 'label' => '' ],
				],
			],
		], true );
		self::assertCount( 0, $header['desktop_bar_items'], 'آیتم منوی کاملاً خالی حذف می‌شود' );
		self::assertCount( 0, $header['megamenu'], 'گروه مگامنوی کاملاً خالی حذف می‌شود' );
		$this->assertNoWarnings( 'حذف ردیف‌های خالی' );
	}

	public function test_nonempty_rows_survive_filter(): void {
		$home = OptionsSchema::sanitize_section( 'homepage', [
			'slides' => [ [ 'title' => 'اسلاید واقعی', 'subtitle' => '', 'image' => '', 'button_text' => '', 'url' => '' ] ],
		], true );
		self::assertCount( 1, $home['slides'] );
	}

	/* ---------------- manual_ids: dedupe + سقف ---------------- */

	public function test_manual_ids_deduped_and_capped(): void {
		$rows = array_fill( 0, 500, [ 'product_id' => 42 ] );
		$home = OptionsSchema::sanitize_section( 'homepage', [
			'rail1' => [ 'manual_ids' => $rows, 'source' => 'manual' ],
		], true );
		self::assertSame( [ 42 ], $home['rail1']['manual_ids'], 'شناسه تکراری فقط یک بار می‌ماند' );

		$many = [];
		for ( $i = 1; $i <= 300; $i++ ) {
			$many[] = [ 'product_id' => $i ];
		}
		$home2 = OptionsSchema::sanitize_section( 'homepage', [
			'rail1' => [ 'manual_ids' => $many, 'source' => 'manual' ],
		], true );
		self::assertCount( 200, $home2['rail1']['manual_ids'], 'سقف ۲۰۰ شناسه' );
	}

	/* ---------------- ارقام فارسی و شناسه منفی ---------------- */

	public function test_persian_digits_accepted_in_numeric_fields(): void {
		$home = OptionsSchema::sanitize_section( 'homepage', [
			'rail1'   => [ 'count' => '۱۲', 'category_id' => -3 ],
			'magazine' => [ 'count' => '۵' ],
		], true );
		self::assertSame( 12, $home['rail1']['count'], '«۱۲» عدد ۱۲ است' );
		self::assertSame( 0, $home['rail1']['category_id'], 'شناسه منفی صفر می‌شود' );
		self::assertSame( 5, $home['magazine']['count'] );

		$shop = OptionsSchema::sanitize_section( 'shop', [
			'daily_price' => [ 'per_page' => '۵۰', 'category_id' => -9 ],
		], true );
		self::assertSame( 50, $shop['daily_price']['per_page'] );
		self::assertSame( 0, $shop['daily_price']['category_id'] );

		self::assertSame( '12', ArticleMetaBox::sanitize_reading_time( '۱۲' ), 'زمان مطالعه فارسی' );
		$this->assertNoWarnings( 'ارقام فارسی' );
	}

	public function test_orb_order_persian_digits_via_term_save(): void {
		$_POST = [
			'jaam_cat_nonce'   => 'fake-nonce',
			'_jaam_orb_order'  => '۱۲',
			'_jaam_orb_style'  => 'orange',
		];
		CategoryTermMeta::save( 77 );
		$meta = $GLOBALS['jaam_test_term_meta'][77] ?? [];
		self::assertSame( '12', (string) ( $meta['_jaam_orb_order'] ?? '' ) );
		$this->assertNoWarnings( 'orb_order' );
	}

	/* ---------------- HTML خام در کلیدهای مشخصات ---------------- */

	public function test_spec_keys_strip_html(): void {
		$shop = OptionsSchema::sanitize_section( 'shop', [
			'spec_groups' => [
				[
					'name'      => 'گروه',
					'keys_text' => "<script>alert(1)</script>\n<b>رنگ</b>",
				],
			],
		], true );
		$keys = $shop['spec_groups'][0]['keys'] ?? [];
		self::assertSame( [ 'alert(1)', 'رنگ' ], $keys, 'تگ‌ها حذف، متن ساده می‌ماند' );
		foreach ( $keys as $k ) {
			self::assertStringNotContainsString( '<', $k );
		}
	}

	/* ---------------- sections_order و حذف بخش ---------------- */

	public function test_deleted_section_stays_disabled_after_form_save(): void {
		// فرم فقط یک بخش دارد (بقیه با دکمه حذف UI پاک شده‌اند).
		$home = OptionsSchema::sanitize_section( 'homepage', [
			'sections_order' => [
				[ 'key' => 'hero', 'label' => 'اسلایدر اصلی و بنرها', 'enabled' => 1 ],
			],
		], true );
		$by_key = [];
		foreach ( $home['sections_order'] as $row ) {
			$by_key[ $row['key'] ] = $row;
		}
		self::assertSame( 1, $by_key['hero']['enabled'] );
		self::assertArrayHasKey( 'benefits', $by_key, 'بخش حذف‌شده غایب نمی‌ماند (ترتیب کامل)' );
		self::assertSame( 0, $by_key['benefits']['enabled'], 'بخش حذف‌شده از فرم خاموش برمی‌گردد، نه فعال پیش‌فرض' );
	}

	public function test_import_missing_section_keeps_default_enabled(): void {
		$home = OptionsSchema::sanitize_section( 'homepage', [
			'sections_order' => [
				[ 'key' => 'hero', 'label' => 'اسلایدر اصلی و بنرها', 'enabled' => 0 ],
			],
		], false );
		$by_key = [];
		foreach ( $home['sections_order'] as $row ) {
			$by_key[ $row['key'] ] = $row;
		}
		self::assertSame( 0, $by_key['hero']['enabled'] );
		self::assertSame( 1, $by_key['benefits']['enabled'], 'در درون‌ریزی، بخش غایب پیش‌فرض فعال است' );
	}

	/* ---------------- سقف ردیف تکرارگر ---------------- */

	public function test_repeater_row_cap(): void {
		$rows = [];
		for ( $i = 0; $i < 250; $i++ ) {
			$rows[] = [ 'label' => 'آیتم ' . $i, 'query' => 'q', 'url' => '' ];
		}
		$header = OptionsSchema::sanitize_section( 'header', [ 'search_suggestions' => $rows ], true );
		self::assertCount( 200, $header['search_suggestions'], 'سقف ۲۰۰ ردیف برای هر تکرارگر' );
	}

	/* ---------------- قفل revision در برابر آرایه ---------------- */

	public function test_array_revision_cannot_bypass_lock(): void {
		// revision فعلی ۱ است؛ (int)آرایه در PHP برابر ۱ می‌شد و قفل را دور می‌زد.
		$GLOBALS['jaam_test_options']['jaamstore_options_rev'] = 1;
		self::assertSame( 1, (int) OptionsSchema::revision() );

		$_POST = [ '_ajax_nonce' => 'fake-nonce' ];
		$_POST['section']      = 'general';
		$_POST['revision']     = [ 'x' ]; // آرایه دستکاری‌شده
		$_POST['jaam_options'] = [ 'general' => [ 'brand_name' => 'هک' ] ];
		try {
			AjaxHandlers::save_options();
			self::fail( 'باید با ۴۰۹ رد می‌شد' );
		} catch ( \JaamFakeJsonResponse $r ) {
			self::assertFalse( $r->success );
			self::assertSame( 409, $r->status );
		}
		$this->assertNoWarnings( 'revision آرایه‌ای' );
	}

	/* ---------------- متاباکس‌ها با ورودی آرایه‌ای ---------------- */

	public function test_metabox_saves_tolerate_array_inputs(): void {
		$_POST = [
			'jaam_product_nonce' => 'fake-nonce',
			'_jaam_price_mode'   => [ 'force_inquiry' ],
			'_jaam_short_name'   => [ 'x' ],
			'_jaam_colors'       => [ [ 'name' => [ 'مشکی' ], 'hex' => [ '#000000' ] ], [ 'name' => 'سفید', 'hex' => '#ffffff' ] ],
			'_jaam_custom_specs' => [ [ 'group' => [ 'x' ], 'key' => 'k', 'value' => 'v' ] ],
		];
		ProductMetaBox::save( 501 );
		$meta = $GLOBALS['jaam_test_meta'][501] ?? [];
		self::assertSame( 'auto', $meta['_jaam_price_mode'] ?? null, 'حالت قیمت آرایه‌ای crash نمی‌کند و auto می‌شود' );
		self::assertSame( [ [ 'name' => 'سفید', 'hex' => '#ffffff' ] ], $meta['_jaam_colors'] ?? null );

		$_POST = [
			'jaam_article_nonce'      => 'fake-nonce',
			'_jaam_menu_short_title'  => [ 'x' ],
			'_jaam_reading_time'      => [ '12' ],
		];
		ArticleMetaBox::save( 601 );
		$meta2 = $GLOBALS['jaam_test_meta'][601] ?? [];
		self::assertSame( '', $meta2['_jaam_menu_short_title'] ?? null );
		self::assertSame( '', $meta2['_jaam_reading_time'] ?? null );
		$this->assertNoWarnings( 'ذخیره متاباکس با ورودی آرایه‌ای' );
	}

	public function test_array_nonce_rejected_without_warning(): void {
		$GLOBALS['jaam_fake_current_user_can'] = true;
		$_POST = [ 'jaam_product_nonce' => [ 'fake-nonce' ], '_jaam_short_name' => 'نباید ذخیره شود' ];
		ProductMetaBox::save( 502 );
		$meta = $GLOBALS['jaam_test_meta'][502] ?? [];
		self::assertArrayNotHasKey( '_jaam_short_name', $meta, 'نانس آرایه‌ای رد می‌شود' );
		$this->assertNoWarnings( 'نانس آرایه‌ای' );
	}

	/* ---------------- رندر با داده خراب/ناقص ---------------- */

	public function test_tabs_render_with_corrupted_stored_data(): void {
		$defaults = OptionsDefaults::defaults();
		$GLOBALS['jaam_test_options']['jaamstore_options'] = $defaults;

		$corrupt_tabs = [
			'general'  => [ 'logo_url' => [ 'nested' => 'array' ], 'brand_name' => [ 'x' ] ],
			'contact'  => [ 'email' => [ 'x' ], 'socials' => 'not-array' ],
			'header'   => [ 'megamenu' => 42, 'desktop_bar_items' => 'x', 'search_suggestions' => [ 'plain-string-row', 7 ] ],
			'homepage' => [
				'slides'         => 'broken-string',
				'sections_order' => [ 'string-row' ],
				'rail1'          => 'broken',
				'benefits'       => [ [ 'title' => [ 'array-title' ] ] ],
				'brands'         => 'broken',
				'magazine'       => 99,
				'category_row'   => 'broken',
				'decision'       => 'broken',
			],
			'shop'     => [ 'attribute_map' => 'x', 'spec_groups' => 'x', 'daily_price' => [ 'per_page' => [ 'array' ], 'category_id' => [ 'array' ] ] ],
			'orders'   => [],
		];

		foreach ( $corrupt_tabs as $sec => $data ) {
			$method = new \ReflectionMethod( OptionsPage::class, 'render_' . $sec . '_tab' );
			$method->setAccessible( true );
			ob_start();
			try {
				$method->invoke( null, $data );
				$html = (string) ob_get_clean();
			} catch ( \Throwable $e ) {
				ob_end_clean();
				self::fail( 'تب ' . $sec . ' با داده خراب exception داد: ' . $e->getMessage() );
			}
			self::assertStringNotContainsString( 'Array', $html, 'تب ' . $sec . ' هرگز «Array» چاپ نمی‌کند' );
			self::assertStringNotContainsString( 'Warning', $html );
		}
		$this->assertNoWarnings( 'رندر تب‌ها با داده خراب' );
	}

	public function test_defaults_roundtrip_through_sanitize_unchanged(): void {
		$defaults = OptionsDefaults::defaults();
		foreach ( [ 'general', 'contact', 'header', 'homepage', 'shop', 'orders' ] as $sec ) {
			$clean = OptionsSchema::sanitize_section( $sec, $defaults[ $sec ], false );
			self::assertEquals( $defaults[ $sec ], $clean, 'راندتریپ پیش‌فرض‌های ' . $sec . ' بدون تغییر' );
		}
		$this->assertNoWarnings( 'راندتریپ پیش‌فرض‌ها' );
	}
}
