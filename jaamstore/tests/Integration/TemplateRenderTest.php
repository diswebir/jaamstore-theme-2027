<?php
/**
 * تست دود (smoke) رندر واقعی پارشیال‌های قالب — پوشش HTML خروجی سرور:
 * کارت محصول (قابل سفارش/استعلامی/خالی/فراردهی XSS)، مودال، و قاعده
 * «دقیقاً یک h1» در هیرو (بازبینی دور ۱).
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class TemplateRenderTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
	}

	/** رندر یک پارشیال قالب با $args در اسکوپ آن (همان قرارداد get_template_part). */
	private function render( string $file, array $args ): string {
		$path = dirname( __DIR__, 2 ) . '/' . $file;
		self::assertFileExists( $path );
		ob_start();
		try {
			include $path;
		} finally {
			$html = (string) ob_get_clean();
		}
		return $html;
	}

	private function product_dto( array $overrides = [] ): array {
		return array_merge( [
			'id'             => 301,
			'name'           => 'گوشی موبایل اپل مدل آیفون ۱۷ پرو مکس ظرفیت ۲۵۶ گیگابایت',
			'short_name'     => 'آیفون ۱۷ پرو مکس',
			'caption'        => 'ظرفیت ۲۵۶ گیگابایت',
			'url'            => 'https://example.test/product/iphone17/',
			'image'          => 'https://example.test/img/iphone.webp',
			'fallback_image' => 'https://example.test/img/fallback.webp',
			'can_order'      => true,
			'in_stock'       => true,
			'price'          => 12500000.0,
			'colors'         => [],
		], $overrides );
	}

	public function test_product_card_purchasable_renders_buy_box(): void {
		$html = $this->render( 'template-parts/catalog/product-card.php', [ 'product' => $this->product_dto() ] );

		self::assertStringContainsString( 'data-jaam-product-id="301"', $html );
		self::assertStringContainsString( 'آیفون ۱۷ پرو مکس', $html );
		self::assertStringContainsString( 'data-jaam-add-to-cart="301"', $html );
		self::assertStringContainsString( 'data-jaam-favorite="301"', $html );
		self::assertStringContainsString( 'data-jaam-compare="301"', $html );
		self::assertStringContainsString( 'تومان', $html );
		self::assertStringContainsString( 'loading="lazy"', $html );
		self::assertStringNotContainsString( 'استعلام قیمت', $html );
	}

	public function test_product_card_inquiry_renders_inquiry_label(): void {
		$html = $this->render( 'template-parts/catalog/product-card.php', [
			'product' => $this->product_dto( [ 'can_order' => false, 'in_stock' => true ] ),
		] );

		self::assertStringContainsString( 'استعلام قیمت', $html );
		self::assertStringContainsString( 'go-detail', $html );
		self::assertStringNotContainsString( 'data-jaam-add-to-cart', $html );
	}

	public function test_product_card_out_of_stock_label(): void {
		$html = $this->render( 'template-parts/catalog/product-card.php', [
			'product' => $this->product_dto( [ 'can_order' => false, 'in_stock' => false ] ),
		] );

		self::assertStringContainsString( 'ناموجود', $html );
	}

	public function test_product_card_without_product_renders_nothing(): void {
		$html = $this->render( 'template-parts/catalog/product-card.php', [] );
		self::assertSame( '', trim( $html ) );
	}

	public function test_product_card_escapes_name_html(): void {
		$html = $this->render( 'template-parts/catalog/product-card.php', [
			'product' => $this->product_dto( [
				'name'       => '<script>alert(1)</script>',
				'short_name' => '<b>bad</b>',
			] ),
		] );

		self::assertStringNotContainsString( '<script>alert(1)</script>', $html );
		self::assertStringNotContainsString( '<b>bad</b>', $html );
	}

	public function test_modal_renders_dialog_with_escaped_title(): void {
		$html = $this->render( 'template-parts/ui/modal.php', [
			'id'    => 'viewer',
			'title' => '<script>x</script>',
		] );

		self::assertStringContainsString( '<dialog', $html );
		self::assertStringContainsString( 'id="viewer"', $html );
		self::assertStringNotContainsString( '<script>x</script>', $html );
	}

	public function test_hero_has_exactly_one_h1(): void {
		$slide = static function ( string $title ): array {
			return [
				'art'         => 'orange',
				'image_url'   => 'https://example.test/img/hero.webp',
				'alt'         => $title,
				'title'       => $title,
				'subtitle'    => '',
				'button_text' => '',
				'url'         => 'https://example.test/',
				'icon'        => '',
			];
		};
		$html = $this->render( 'template-parts/home/hero.php', [
			'slides'       => [ $slide( 'تیتر اول' ), $slide( 'تیتر دوم' ), $slide( 'تیتر سوم' ) ],
			'side_banners' => [],
		] );

		self::assertSame( 1, substr_count( $html, '<h1' ), 'دقیقاً یک h1 در هیرو' );
		self::assertSame( 2, substr_count( $html, '<h2' ), 'اسلایدهای بعد از اول h2 می‌شوند' );
		self::assertStringContainsString( 'fetchpriority="high"', $html );
	}
}
