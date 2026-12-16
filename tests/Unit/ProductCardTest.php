<?php
/**
 * تست‌های رندر بخش کارت محصول (فاز ۵).
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ProductCardTest extends TestCase {

	/** @var array<string, mixed> خروجی DTO کارت. */
	private array $dto = array();

	protected function setUp(): void {
		jaam_test_reset();
		$this->dto = array(
			'id'        => 101,
			'name'      => 'گلکسی اس ۲۵ الترا',
			'short_name' => 'گلکسی اس ۲۵',
			'caption'   => 'ظاهری مدرن',
			'brand'     => 'سامسونگ',
			'price'     => 95000000,
			'regular'   => 105000000,
			'on_sale'   => true,
			'in_stock'  => true,
			'status'    => 'buy',
			'can_order' => true,
			'image'     => array(
				'url'      => 'https://example.test/a.webp',
				'original' => 'https://example.test/a-full.webp',
			),
			'colors'    => array(
				array( '#111111', 'مشکی' ),
				array( '#eeeeee', 'نقره‌ای' ),
				array( '#2244aa', 'آبی' ),
				array( '#227744', 'سبز' ),
				array( '#881122', 'قرمز' ),
				array( '#996633', 'برنزی' ),
			),
			'url'       => 'https://example.test/product/galaxy/',
			'categories' => array( 'گوشی موبایل' ),
			'date'      => '2026-12-01',
		);
	}

	/** رندر کارت با DTO فعلی. */
	private function render(): string {
		$product = $this->dto;
		ob_start();
		$file = dirname( __DIR__, 2 ) . '/template-parts/catalog/product-card.php';
		require $file;

		return (string) ob_get_clean();
	}

	public function test_buy_state_renders_add_link_price_and_swatches(): void {
		$html = $this->render();

		$this->assertStringContainsString( 'class="product-card"', $html );
		$this->assertStringContainsString( 'data-product-id="101"', $html );
		$this->assertStringContainsString( 'add-to-cart=101', $html );
		$this->assertStringContainsString( 'data-add-cart', $html );
		$this->assertStringContainsString( 'افزودن به سبد', $html );
		// قیمت فعلی + قیمت قبل از تخفیف.
		$this->assertStringContainsString( 'money', $html );
		$this->assertStringContainsString( 'was-price', $html );
		$this->assertStringContainsString( 'قیمت اقساط', $html );
		// ۴ نمونه رنگ + باقی‌مانده به‌صورت ‎+n‎.
		$this->assertStringContainsString( 'class="swatches"', $html );
		$this->assertStringContainsString( 'dir="ltr">+۲', $html );
		// فیلدهای دکمه‌ها.
		$this->assertStringContainsString( 'data-favorite', $html );
		$this->assertStringContainsString( 'data-compare', $html );
		// بدون حالت استعلام.
		$this->assertStringNotContainsString( 'go-detail', $html );
	}

	public function test_inquiry_state_hides_purchase_links(): void {
		$this->dto['status']    = 'inquiry';
		$this->dto['can_order'] = false;
		$html                  = $this->render();

		$this->assertStringContainsString( 'استعلام قیمت', $html );
		$this->assertStringContainsString( 'go-detail', $html );
		$this->assertStringNotContainsString( 'data-add-cart', $html );
		$this->assertStringNotContainsString( 'was-price', $html );
	}

	public function test_out_of_stock_state(): void {
		$this->dto['status']    = 'out';
		$this->dto['in_stock']  = false;
		$this->dto['can_order'] = false;
		$html                  = $this->render();

		$this->assertStringContainsString( 'ناموجود', $html );
		$this->assertStringNotContainsString( 'data-add-cart', $html );
		$this->assertStringContainsString( 'go-detail', $html );
		$this->assertStringNotContainsString( 'استعلام قیمت', $html );
	}

	public function test_eager_flag_sets_fetchpriority(): void {
		$html = $this->render(); // بدون eager → بدون fetchpriority.
		$this->assertStringNotContainsString( 'fetchpriority', $html );

		$product = $this->dto;
		ob_start();
		$file = dirname( __DIR__, 2 ) . '/template-parts/catalog/product-card.php';
		$eager = true; // فیلگر پارامتری require.
		require $file;
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'fetchpriority="high"', $html );
	}

	public function test_empty_product_renders_nothing(): void {
		$this->dto = array();
		$this->assertSame( '', $this->render() );
	}
}
