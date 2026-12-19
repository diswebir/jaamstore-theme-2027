<?php
declare(strict_types=1);

/**
 * Phase 5 builder B (JS-P5-T09/T11; plan 05/02): product card +
 * horizontal rail. The inquiry cases are the point: a corrupt DTO
 * that still carries the stored price must not leak it anywhere.
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';

final class Phase5BTest extends TestCase
{
    private function card(array $over = []): array
    {
        return array_merge([
            'id' => 42, 'slug' => 'phone', 'url' => 'https://shop.test/product/phone/',
            'title' => 'گوشی تست', 'short_name' => null, 'type' => 'simple',
            'brand' => ['key' => 'apple', 'label' => 'اپل', 'source' => 'manual', 'count' => 3],
            'price' => ['price_toman' => 12500000, 'regular_price_toman' => 12500000,
                'on_sale' => false, 'is_inquiry' => false],
            'in_stock' => true, 'purchasable' => true,
            'image' => ['src' => 'https://shop.test/i.webp', 'srcset' => '', 'alt' => '', 'is_fallback' => false],
            'colors' => [], 'rating' => ['avg' => null, 'count' => 0], 'badges' => [],
        ], $over);
    }

    private function render(array $args, string $part = 'template-parts/catalog/product-card'): string
    {
        ob_start();
        get_template_part($part, null, $args);
        return (string) ob_get_clean();
    }

    public function testInquiryNeverLeaksStoredPrice(): void
    {
        // Corrupt caller: inquiry flag set, numbers still present.
        $html = $this->render(['card' => $this->card([
            'price' => ['price_toman' => 987654321, 'regular_price_toman' => 999999999,
                'on_sale' => true, 'is_inquiry' => true],
            'badges' => [['key' => 'sale', 'label' => 'فروش ویژه', 'tone' => 'sale']],
        ])]);
        self::assertStringContainsString('استعلام قیمت', $html);
        self::assertStringContainsString('data-card-state="inquiry"', $html);
        foreach (['987654321', '۹۸۷', '999999999', '۹۹۹', 'تخفیف', 'data-jaam-card-action="cart"',
                  'add-button', '۰ تومان'] as $leak) {
            self::assertStringNotContainsString($leak, $html, "leak: $leak");
        }
        self::assertStringContainsString('go-detail', $html); // view button
    }

    public function testZeroMissingAndStringPriceBecomeInquiry(): void
    {
        foreach ([0, -5, null, '12500000', true] as $bad) {
            $html = $this->render(['card' => $this->card([
                'price' => ['price_toman' => $bad, 'regular_price_toman' => 777000,
                    'on_sale' => true, 'is_inquiry' => false],
            ])]);
            self::assertStringContainsString('data-card-state="inquiry"', $html, var_export($bad, true));
            self::assertStringNotContainsString('۷۷۷', $html);
            self::assertStringNotContainsString('data-jaam-card-action="cart"', $html);
        }
    }

    public function testFiveStatesPriority(): void
    {
        // unavailable beats variable/sale; no price, no disabled cart
        $html = $this->render(['card' => $this->card(['type' => 'variable', 'in_stock' => false])]);
        self::assertStringContainsString('ناموجود', $html);
        self::assertStringNotContainsString('۱۲٬۵۰۰٬۰۰۰', $html);
        self::assertStringNotContainsString('disabled', $html);

        // variable: «از» + choose, never direct add, no regular strike
        $html = $this->render(['card' => $this->card(['type' => 'variable',
            'price' => ['price_toman' => 10000000, 'regular_price_toman' => 20000000,
                'on_sale' => true, 'is_inquiry' => false]])]);
        self::assertStringContainsString('انتخاب گزینه‌ها', $html);
        self::assertStringContainsString('card-price-from', $html);
        self::assertStringNotContainsString('data-jaam-card-action="cart"', $html);
        self::assertStringNotContainsString('<s ', $html);

        // sale: price + struck regular + discount badge, add button
        $html = $this->render(['card' => $this->card([
            'price' => ['price_toman' => 8000000, 'regular_price_toman' => 10000000,
                'on_sale' => true, 'is_inquiry' => false],
            'badges' => [['key' => 'new', 'label' => 'جدید', 'tone' => 'info']],
        ])]);
        self::assertStringContainsString('٪۲۰ تخفیف', $html);
        self::assertStringNotContainsString('>جدید<', $html); // one badge max
        self::assertStringContainsString('<s class="card-regular">', $html);
        self::assertStringContainsString('data-jaam-card-action="cart"', $html);

        // plain priced + grouped/external never direct-add
        $html = $this->render(['card' => $this->card()]);
        self::assertStringContainsString('۱۲٬۵۰۰٬۰۰۰', $html);
        self::assertStringContainsString('data-jaam-card-action="cart"', $html);
        foreach (['grouped', 'external'] as $type) {
            $html = $this->render(['card' => $this->card(['type' => $type])],
                );
            self::assertStringNotContainsString('data-jaam-card-action="cart"', $html, $type);
        }
    }

    public function testCapsPlaceholderColorsAndCorruptDto(): void
    {
        $colors = [];
        foreach (['#111111', '#222', 'red', '#333333', '#444444', '#555555', '#666666', '#777777'] as $i => $hex) {
            $colors[] = ['key' => "c$i", 'label' => "رنگ $i", 'hex' => $hex];
        }
        $html = $this->render(['card' => $this->card([
            'title' => str_repeat('عنوان بسیار بلند ', 12),
            'image' => ['src' => '', 'srcset' => 'javascript:alert(1) 300w', 'alt' => '', 'is_fallback' => true],
            'colors' => $colors,
            'price' => ['price_toman' => 123456789, 'regular_price_toman' => 123456789,
                'on_sale' => false, 'is_inquiry' => false],
        ])]);
        self::assertStringContainsString('card-placeholder', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertSame(4, substr_count($html, 'style="background:#'));
        self::assertStringContainsString('+۳', $html); // 7 valid - 4 shown
        self::assertStringContainsString('۱۲۳٬۴۵۶٬۷۸۹', $html); // 9-digit price
        self::assertStringContainsString('aria-label="' . trim(str_repeat('عنوان بسیار بلند ', 12)) . '"', $html);

        self::assertSame('', trim($this->render(['card' => ['id' => 0]])));
        self::assertSame('', trim($this->render([])));
    }

    public function testInCartAndRailCapAndNoJsArrows(): void
    {
        $html = $this->render(['card' => $this->card(),
            'state' => ['in_cart' => true, 'favorite' => true],
            'cart_url' => 'https://shop.test/cart/']);
        self::assertStringContainsString('مشاهده سبد خرید', $html);
        self::assertStringContainsString('aria-pressed="true"', $html);
        self::assertStringNotContainsString('data-jaam-card-action="cart"', $html);

        $cards = [];
        for ($i = 1; $i <= 15; $i++) {
            $cards[] = $this->card(['id' => $i, 'title' => "محصول $i"]);
        }
        $rail = $this->render(['title' => 'پیشنهادها', 'cards' => $cards],
            'template-parts/catalog/product-rail');
        self::assertSame(12, substr_count($rail, 'data-jaam-product-card'));
        self::assertStringContainsString('data-rail-arrows hidden', $rail); // JS reveals on overflow
        self::assertStringContainsString('data-rail-track', $rail);
        self::assertSame('', trim($this->render(['title' => 'خالی', 'cards' => []],
            'template-parts/catalog/product-rail')));
    }
}
