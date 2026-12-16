<?php
/**
 * تست‌های رگرسیون دور هشتم ممیزی پنل: فاز رندر روی هر برگ فیلد، castهای
 * باقی‌مانده در مصرف‌کننده‌ها، مقدار ناشناخته در select (جایگزینی بی‌صدا)،
 * نمایش ارقام فارسی در ورودی number، حداقل طول جستجو بر حسب حرف (نه بایت)،
 * و ستون‌های سفارش با متای خراب.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Admin\MetaBoxes\ArticleMetaBox;
use JaamStore\Admin\MetaBoxes\ServicePagesMetaBox;
use JaamStore\Admin\Orders\OrderAdminColumns;
use JaamStore\Admin\ThemeOptions\AjaxHandlers;
use JaamStore\Admin\ThemeOptions\OptionsDefaults;
use JaamStore\Admin\ThemeOptions\OptionsPage;
use JaamStore\Homepage\HomepageResolver;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class PanelAuditRound8Test extends TestCase {

	/** @var string[] */
	private array $warnings = [];

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		$GLOBALS['jaam_test_meta'] = [];
		$GLOBALS['jaam_test_options']['jaamstore_options'] = OptionsDefaults::defaults();
		$GLOBALS['jaam_fake_current_user_can'] = true;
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

	private function deep_copy( array $arr ): array {
		return unserialize( serialize( $arr ) );
	}

	private function leaves( array $arr, array $path = [] ): array {
		$out = [];
		$is_list = [] !== $arr && array_keys( $arr ) === range( 0, count( $arr ) - 1 );
		if ( $is_list ) {
			$first = $arr[0];
			if ( is_array( $first ) ) {
				$out = array_merge( $out, $this->leaves( $first, array_merge( $path, [ 0 ] ) ) );
			} else {
				$out[] = array_merge( $path, [ 0 ] );
			}
			return $out;
		}
		foreach ( $arr as $k => $v ) {
			$p = array_merge( $path, [ $k ] );
			if ( is_array( $v ) ) {
				$out = array_merge( $out, $this->leaves( $v, $p ) );
			} else {
				$out[] = $p;
			}
		}
		return $out;
	}

	private function set_path( array &$arr, array $path, $value ): void {
		$ref = &$arr;
		foreach ( $path as $seg ) {
			if ( ! isset( $ref[ $seg ] ) || ! is_array( $ref[ $seg ] ) ) {
				$ref[ $seg ] = [];
			}
			$ref = &$ref[ $seg ];
		}
		$ref = $value;
	}

	private function render_tab( string $sec, array $data ): string {
		$method = new \ReflectionMethod( OptionsPage::class, 'render_' . $sec . '_tab' );
		$method->setAccessible( true );
		ob_start();
		try {
			$method->invoke( null, $data );
			return (string) ob_get_clean();
		} catch ( \Throwable $e ) {
			ob_end_clean();
			self::fail( 'رندر تب ' . $sec . ' exception داد: ' . $e->getMessage() );
		}
	}

	/* ---------------- فاز رندر روی هر برگ ---------------- */

	public function test_every_leaf_array_value_renders_without_warnings(): void {
		$defaults = OptionsDefaults::defaults();
		foreach ( [ 'general', 'contact', 'header', 'homepage', 'shop', 'orders' ] as $sec ) {
			foreach ( $this->leaves( $defaults[ $sec ] ) as $path ) {
				$data = $this->deep_copy( $defaults[ $sec ] );
				$this->set_path( $data, $path, [ 'evil' => 'array' ] );
				$this->warnings = [];
				$html = $this->render_tab( $sec, $data );
				$this->assertNoWarnings( $sec . '.' . implode( '.', $path ) );
				self::assertStringNotContainsString( 'value="Array"', $html, $sec . '.' . implode( '.', $path ) );
			}
		}
	}

	/* ---------------- مصرف‌کننده: ریل با icon/source آرایه‌ای ---------------- */

	public function test_homepage_resolver_tolerates_array_rail_fields(): void {
		$home = $this->deep_copy( OptionsDefaults::defaults()['homepage'] );
		$home['rail1'] = [ 'icon' => [ 'x' ], 'source' => [ 'y' ], 'title' => 'ریل تست', 'enabled' => 1, 'count' => 3 ];
		$home['rail2'] = [ 'icon' => [ 'x' ], 'source' => [ 'y' ], 'title' => 'ریل دوم', 'enabled' => 1, 'count' => 3 ];
		$result = HomepageResolver::resolve( $home );
		self::assertIsArray( $result );
		$this->assertNoWarnings( 'HomepageResolver با فیلد آرایه‌ای' );
	}

	/* ---------------- قالب برگه آرایه‌ای در ذخیره خدماتی ---------------- */

	public function test_service_save_with_array_template_no_warning_no_save(): void {
		$_POST = [
			'jaam_service_nonce' => 'fake-nonce',
			'page_template'      => [ 'page-templates/template-faq.php' ],
			'_jaam_faq_sections' => [ [ 'title' => 'نباید ذخیره شود', 'questions' => [] ] ],
		];
		ServicePagesMetaBox::save( 701 );
		$meta = $GLOBALS['jaam_test_meta'][701] ?? [];
		self::assertArrayNotHasKey( '_jaam_faq_sections', $meta );
		$this->assertNoWarnings( 'قالب برگه آرایه‌ای' );
	}

	/* ---------------- مقدار ناشناخته select گم نمی‌شود ---------------- */

	public function test_select_preserves_unknown_stored_value(): void {
		$defaults = OptionsDefaults::defaults();

		$orders = $this->deep_copy( $defaults['orders'] );
		$orders['mode'] = 'legacy_mode';
		$html = $this->render_tab( 'orders', $orders );
		self::assertStringContainsString( 'value="legacy_mode" selected="selected"', $html, 'حالت سفارش قدیمی در select می‌ماند و بی‌صدا عوض نمی‌شود' );

		$shop_home = $this->deep_copy( $defaults['homepage'] );
		$shop_home['rail1']['source'] = 'custom_source';
		$html2 = $this->render_tab( 'homepage', $shop_home );
		self::assertStringContainsString( 'value="custom_source" selected="selected"', $html2 );
		$this->assertNoWarnings( 'select با مقدار ناشناخته' );
	}

	/* ---------------- ارقام فارسی در ورودی number هنگام رندر ---------------- */

	public function test_number_fields_render_persian_digits_as_latin(): void {
		$defaults = OptionsDefaults::defaults();
		$shop = $this->deep_copy( $defaults['shop'] );
		$shop['daily_price']['per_page'] = '۵۰';
		$html = $this->render_tab( 'shop', $shop );
		self::assertMatchesRegularExpression( '/daily_price\]\[per_page\]"[^>]*value="50"/', $html );

		$GLOBALS['jaam_test_meta'][900] = [ '_jaam_reading_time' => '۱۲' ];
		$post = (object) [ 'ID' => 900 ];
		ob_start();
		ArticleMetaBox::render( $post );
		$article_html = (string) ob_get_clean();
		self::assertMatchesRegularExpression( '/_jaam_reading_time"[^>]*value="12"/', $article_html );
		$this->assertNoWarnings( 'رندر اعداد فارسی' );
	}

	/* ---------------- حداقل طول جستجو بر حسب حرف ---------------- */

	public function test_search_min_length_counts_characters_not_bytes(): void {
		// «ی» یک حرف است ولی ۲ بایت UTF-8؛ قبلاً از سد strlen>=2 رد می‌شد.
		$_POST = [ '_ajax_nonce' => 'fake-nonce', 'q' => 'ی' ];
		try {
			AjaxHandlers::search_products();
			self::fail( 'باید پاسخ JSON می‌داد' );
		} catch ( \JaamFakeJsonResponse $r ) {
			self::assertTrue( $r->success );
			self::assertSame( [], $r->data['items'] ?? null );
		}
		self::assertSame( [], $GLOBALS['jaam_fake_queries'], 'جستجوی یک‌حرفی کوئری نمی‌زند' );

		$_POST = [ '_ajax_nonce' => 'fake-nonce', 'q' => 'ای' ];
		try {
			AjaxHandlers::search_products();
			self::fail( 'باید پاسخ JSON می‌داد' );
		} catch ( \JaamFakeJsonResponse $r ) {
			self::assertTrue( $r->success );
		}
		self::assertNotSame( [], $GLOBALS['jaam_fake_queries'], 'جستجوی دوحرفی کوئری می‌زند' );
		$this->assertNoWarnings( 'حداقل طول جستجو' );
	}

	/* ---------------- ستون سفارش با متای خراب ---------------- */

	public function test_order_columns_tolerate_corrupt_meta(): void {
		$order = new class {
			public function get_meta( $key ) {
				return [ 'corrupt' => 'array' ];
			}
			public function get_billing_phone() {
				return [ 'corrupt' => 'array' ];
			}
		};
		ob_start();
		OrderAdminColumns::render_hpos_column( OrderAdminColumns::CODE_COLUMN, $order );
		$code_html = (string) ob_get_clean();
		ob_start();
		OrderAdminColumns::render_hpos_column( OrderAdminColumns::MOBILE_COLUMN, $order );
		$mobile_html = (string) ob_get_clean();
		self::assertSame( '', $code_html );
		self::assertSame( '', $mobile_html );
		$this->assertNoWarnings( 'ستون سفارش با متای آرایه‌ای' );

		$good = new class {
			public function get_meta( $key ) {
				return '_jaam_tracking_code' === $key ? 'JM-123' : '09120000000';
			}
			public function get_billing_phone() {
				return '09120000000';
			}
		};
		ob_start();
		OrderAdminColumns::render_hpos_column( OrderAdminColumns::CODE_COLUMN, $good );
		self::assertSame( 'JM-123', (string) ob_get_clean() );
	}
}
