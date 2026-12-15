<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Admin\MetaBoxes\ArticleMetaBox;
use JaamStore\Admin\MetaBoxes\CategoryTermMeta;
use JaamStore\Admin\MetaBoxes\ProductMetaBox;
use JaamStore\Admin\MetaBoxes\ServicePagesMetaBox;
use JaamStore\Magazine\ContentParser;
use PHPUnit\Framework\TestCase;

final class MetaSanitizersTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['jaam_test_meta'] = [];
		$GLOBALS['jaam_test_term_meta'] = [];
	}

	/* ---------------- محصول ---------------- */

	public function test_product_price_mode_allowlist(): void {
		self::assertSame( 'auto', ProductMetaBox::sanitize_price_mode( 'auto' ) );
		self::assertSame( 'force_inquiry', ProductMetaBox::sanitize_price_mode( 'force_inquiry' ) );
		self::assertSame( 'auto', ProductMetaBox::sanitize_price_mode( '<script>x</script>' ) );
		self::assertSame( 'auto', ProductMetaBox::sanitize_price_mode( '' ) );
	}

	public function test_product_custom_specs_sanitization(): void {
		$rows = [
			[ 'group' => 'مشخصات کلی', 'key' => 'وزن', 'value' => '186 گرم' ],
			[ 'group' => '', 'key' => '', 'value' => '' ],
			'bad-row',
			[ 'group' => '<b>گروه</b>', 'key' => '<script>k</script>', 'value' => 'v' ],
			[ 'group' => '', 'key' => 'بدون گروه', 'value' => 'x' ],
		];
		$clean = ProductMetaBox::sanitize_custom_specs( $rows );
		self::assertCount( 3, $clean );
		self::assertSame( 'مشخصات کلی', $clean[0]['group'] );
		self::assertSame( 'وزن', $clean[0]['key'] );
		self::assertStringNotContainsString( '<script>', $clean[1]['key'] );
		// گروه خالی به «سایر مشخصات» می‌رسد تا ردیف هرگز گم نشود.
		self::assertSame( 'سایر مشخصات', $clean[2]['group'] );
	}

	public function test_product_colors_sanitization(): void {
		$clean = ProductMetaBox::sanitize_colors( [
			'مشکی',
			[ 'name' => 'سفید', 'hex' => '#F6F6F6' ],
			[ 'name' => 'سرمه‌ای', 'hex' => 'invalid' ],
			[ 'name' => 'رنگ عجیب', 'hex' => '' ],
			'',
			42,
			[ 'name' => '', 'hex' => '#123456' ],
		] );
		// ردیف‌های بدون hex قابل حدس از پالت و ردیف‌های نامعتبر حذف می‌شوند.
		self::assertSame(
			[
				[ 'name' => 'مشکی', 'hex' => '#242630' ],
				[ 'name' => 'سفید', 'hex' => '#f6f6f6' ],
				[ 'name' => 'سرمه‌ای', 'hex' => '#253c60' ],
				[ 'name' => '#123456', 'hex' => '#123456' ],
			],
			$clean
		);
	}

	/* ---------------- دسته‌بندی ---------------- */

	public function test_category_orb_style_allowlist(): void {
		self::assertSame( 'orange', CategoryTermMeta::sanitize_orb_style( 'orange' ) );
		self::assertSame( 'graphite', CategoryTermMeta::sanitize_orb_style( ' graphite ' ) );
		self::assertSame( '', CategoryTermMeta::sanitize_orb_style( 'orb-orange' ) );
		self::assertSame( '', CategoryTermMeta::sanitize_orb_style( 'bad-style' ) );
		self::assertSame( '', CategoryTermMeta::sanitize_orb_style( '' ) );
	}

	public function test_category_term_meta_getters(): void {
		update_term_meta( 7, '_jaam_orb_order', '3' );
		self::assertSame( 3, CategoryTermMeta::orb_order( 7 ) );
		update_term_meta( 7, '_jaam_orb_order', '-5' );
		self::assertSame( 0, CategoryTermMeta::orb_order( 7 ) );

		update_term_meta( 7, '_jaam_show_home_orb', '1' );
		self::assertTrue( CategoryTermMeta::show_home_orb( 7 ) );
		update_term_meta( 7, '_jaam_show_home_orb', '0' );
		self::assertFalse( CategoryTermMeta::show_home_orb( 7 ) );

		// عنوان کوتاه: متای دستی ← نام دسته بدون پیشوند «گوشی ».
		self::assertSame( 'سامسونگ', CategoryTermMeta::short_label( 7, 'گوشی سامسونگ' ) );
		update_term_meta( 7, '_jaam_short_label', 'اپل' );
		self::assertSame( 'اپل', CategoryTermMeta::short_label( 7, 'گوشی سامسونگ' ) );
	}

	/* ---------------- مقاله مجله ---------------- */

	public function test_article_reading_time_clamp(): void {
		self::assertSame( '', ArticleMetaBox::sanitize_reading_time( '' ) );
		self::assertSame( '5', ArticleMetaBox::sanitize_reading_time( '5' ) );
		self::assertSame( '999', ArticleMetaBox::sanitize_reading_time( '1500' ) );
		self::assertSame( '', ArticleMetaBox::sanitize_reading_time( '-1' ) );
		self::assertSame( '', ArticleMetaBox::sanitize_reading_time( 'abc' ) );
	}

	public function test_article_meta_getters_and_toc_default(): void {
		// TOC پیش‌فرض روشن است؛ فقط مقدار صریح «0» آن را خاموش می‌کند.
		self::assertTrue( ArticleMetaBox::toc_enabled( 11 ) );
		update_post_meta( 11, '_jaam_enable_toc', '0' );
		self::assertFalse( ArticleMetaBox::toc_enabled( 11 ) );

		self::assertSame( 'جایگزین', ArticleMetaBox::menu_short_title( 11, 'جایگزین' ) );
		update_post_meta( 11, '_jaam_menu_short_title', 'عنوان کوتاه' );
		self::assertSame( 'عنوان کوتاه', ArticleMetaBox::menu_short_title( 11, 'جایگزین' ) );

		update_post_meta( 11, '_jaam_reading_time', '7' );
		self::assertSame( '7', ArticleMetaBox::reading_time_value( 11 ) );

		update_post_meta( 11, '_jaam_is_featured_post', '1' );
		self::assertTrue( ArticleMetaBox::is_featured( 11 ) );
	}

	/* ---------------- برگه‌های خدماتی ---------------- */

	public function test_service_faq_and_terms_sanitization(): void {
		$faq = ServicePagesMetaBox::sanitize_faq_sections( [
			[ 'title' => 'بخش اول', 'questions' => [ [ 'q' => 'سوال؟', 'a' => '<p>پاسخ</p>' ], [ 'q' => '', 'a' => 'خالی' ] ] ],
			[ 'title' => '', 'questions' => [] ],
			'bad',
		] );
		self::assertCount( 1, $faq );
		self::assertCount( 1, $faq[0]['questions'] );
		self::assertSame( 'سوال؟', $faq[0]['questions'][0]['q'] );

		$terms = ServicePagesMetaBox::sanitize_terms_items( [
			[ 'title' => 'شرط اول', 'body' => 'متن' ],
			[ 'title' => '', 'body' => '' ],
			'bad',
		] );
		self::assertCount( 1, $terms );
		self::assertSame( 'شرط اول', $terms[0]['title'] );

		self::assertSame( [], ServicePagesMetaBox::sanitize_faq_sections( 'not-array' ) );
	}

	public function test_service_badges_drop_empty_rows(): void {
		$badges = ServicePagesMetaBox::sanitize_badges( [
			[ 'title' => 'اینماد', 'image' => 'fallback:product-iphone.png', 'html' => '' ],
			[ 'title' => '', 'image' => '', 'html' => '' ],
			'bad',
		], false );
		self::assertCount( 1, $badges );
		self::assertSame( 'اینماد', $badges[0]['title'] );
		self::assertSame( 'fallback:product-iphone.png', $badges[0]['image'] );
	}

	public function test_service_trusted_html_requires_manage_options_for_script_iframe(): void {
		$html = '<script src="x.js"></script><iframe src="https://example.com"></iframe><p>متن</p>';
		$guest = ServicePagesMetaBox::sanitize_trusted_html( $html, false );
		self::assertStringNotContainsString( '<script', $guest );
		self::assertStringNotContainsString( '<iframe', $guest );

		$admin = ServicePagesMetaBox::sanitize_trusted_html( $html, true );
		self::assertStringContainsString( '<script', $admin );
		self::assertStringContainsString( '<iframe', $admin );
	}

	public function test_service_channel_url_sanitization(): void {
		$rows = ServicePagesMetaBox::sanitize_channels( [
			[ 'label' => 'تلفن', 'value' => '123', 'url' => 'javascript:alert(1)' ],
			[ 'label' => 'وب‌سایت', 'value' => 'سایت', 'url' => 'https://example.com' ],
			[ 'label' => '', 'value' => '', 'url' => 'https://example.com' ],
		] );
		self::assertCount( 2, $rows );
		self::assertSame( '', $rows[0]['url'] );
		self::assertSame( 'https://example.com', $rows[1]['url'] );
	}

	/* ---------------- مجله: TOC و زمان مطالعه ---------------- */

	public function test_content_parser_toc_and_reading_time(): void {
		$html = '<h2>عنوان اول</h2><p>متن</p><h3>زیرعنوان</h3><h2>عنوان اول</h2><p>' . str_repeat( 'کلمه ', 450 ) . '</p>';
		$toc = ContentParser::toc_from_content( $html );
		self::assertCount( 3, $toc );
		self::assertSame( 2, $toc[0]['level'] );
		self::assertSame( 3, $toc[1]['level'] );
		// تیترهای فارسی اسلاگ لاتین ندارند؛ fallback شمارنده‌ای یکتا می‌گیرند.
		self::assertSame( 'heading-1', $toc[0]['id'] );
		self::assertSame( 'heading-2', $toc[1]['id'] );
		self::assertSame( 'heading-3', $toc[2]['id'] );
		self::assertSame( 3, ContentParser::reading_time_from_content( $html ) );

		$with_ids = ContentParser::add_heading_ids( $html, $toc );
		self::assertStringContainsString( 'id="heading-1"', $with_ids );
		self::assertStringContainsString( 'id="heading-3"', $with_ids );
	}

	public function test_content_parser_manual_reading_time_wins(): void {
		update_post_meta( 21, '_jaam_reading_time', '7' );
		self::assertSame( 7, ContentParser::reading_time( 21, '<p>کوتاه</p>' ) );
		self::assertSame( 1, ContentParser::reading_time( 22, '<p>فقط چند کلمه</p>' ) );
	}
}
