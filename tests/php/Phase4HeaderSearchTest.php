<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/Icons.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Admin/CoreOptions.php';
if (is_file(__DIR__ . '/../../wp-content/themes/jaamstore/inc/Navigation/ShellNav.php')) {
	require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Navigation/ShellNav.php';
}
if (!function_exists('add_query_arg')) {
	function add_query_arg(string $key, string $value, string $url): string
	{
		return $url . (str_contains($url, '?') ? '&' : '?')
			. $key . '=' . rawurlencode($value);
	}
}
if (!function_exists('rest_url')) {
	function rest_url(string $path = ''): string
	{
		return 'https://shop.example/wp-json/' . $path;
	}
}
if (!function_exists('home_url')) {
	function home_url(string $path = ''): string
	{
		return 'https://shop.example' . $path;
	}
}
if (!function_exists('get_bloginfo')) {
	function get_bloginfo(string $show = ''): string
	{
		return 'جم استور';
	}
}

/** JS-P4-T01/T02/T03/T06: header template parts (builder A). */
final class Phase4HeaderSearchTest extends TestCase
{
	private function render(string $part, array $args): string
	{
		ob_start();
		include __DIR__ . '/../../wp-content/themes/jaamstore/template-parts/navigation/'
			. $part . '.php';
		return (string) ob_get_clean();
	}

	public function testBrandFromPanelValues(): void
	{
		$html = $this->render('brand', [
			'values' => ['brand_name' => 'فروشگاه تست', 'logo_image' => ['id' => 0]],
			'home_url' => 'https://shop.example/',
		]);
		self::assertStringContainsString('فروشگاه تست', $html);
		self::assertStringContainsString('href="https://shop.example/"', $html);
		self::assertStringContainsString('aria-label="فروشگاه تست — صفحه اصلی"', $html);
		self::assertStringContainsString('<svg', $html); // diamond mark fallback
	}

	public function testActionsBadgesAlwaysRenderedHiddenAtZeroWithTextualLabels(): void
	{
		$empty = $this->render('header-actions', [
			'account_url' => 'https://shop.example/my_account/',
			'wishlist_url' => 'https://shop.example/wishlist/',
			'cart_url' => 'https://shop.example/cart/',
			'cart_count' => 0,
			'wishlist_count' => 0,
		]);
		// Guest badge always rendered, hidden at 0, so the
		// Store can fill it after GET /state (fix round 1/6).
		self::assertStringContainsString(
			'data-jaam-badge="wishlist" aria-hidden="true" hidden>۰</i>', $empty);
		self::assertStringContainsString(
			'data-jaam-badge="cart" aria-hidden="true" hidden>۰</i>', $empty);
		self::assertStringContainsString('aria-label="سبد خرید"', $empty);

		$full = $this->render('header-actions', [
			'account_url' => 'https://shop.example/my_account/',
			'wishlist_url' => 'https://shop.example/wishlist/',
			'cart_url' => 'https://shop.example/cart/',
			'cart_count' => 3,
			'wishlist_count' => 12,
		]);
		self::assertStringContainsString('aria-label="سبد خرید، ۳ کالا"', $full);
		self::assertStringContainsString('data-jaam-badge="cart" aria-hidden="true">۳</i>', $full);
		self::assertStringContainsString('>۱۲</i>', $full);
		self::assertStringContainsString('user-round', $full);
	}

	public function testSearchBarComboboxContractAndNoJsFallback(): void
	{
		$html = $this->render('search-bar', [
			'values' => [
				'search_placeholder' => 'جستجو…',
				'search_capsules' => [['label' => 'آیفون ۱۷'], ['label' => '']],
			],
			'shop_url' => 'https://shop.example/shop/',
			'rest_url' => 'https://shop.example/wp-json/jaamstore/v1/catalog',
		]);
		self::assertStringContainsString('role="search"', $html);
		self::assertStringContainsString('method="get"', $html);
		self::assertStringContainsString('action="https://shop.example/shop/"', $html);
		self::assertStringContainsString('name="s"', $html);
		self::assertStringContainsString('role="combobox"', $html);
		self::assertStringContainsString('aria-expanded="false"', $html);
		self::assertStringContainsString('aria-controls="jaam-search-listbox"', $html);
		self::assertStringContainsString('aria-autocomplete="list"', $html);
		self::assertStringContainsString('aria-activedescendant=""', $html);
		self::assertStringContainsString('role="listbox"', $html);
		self::assertStringContainsString('role="status"', $html);
		self::assertStringContainsString('جستجوهای پیشنهادی', $html);
		self::assertStringContainsString('?s=' . rawurlencode('آیفون ۱۷'), $html);
		self::assertStringContainsString('همه محصولات فروشگاه', $html);
		self::assertStringContainsString('data-rest-url="https://shop.example/wp-json/jaamstore/v1/catalog"', $html);
		// q is REST-only; never a shell form/link parameter.
		self::assertStringNotContainsString('name="q"', $html);
		self::assertStringNotContainsString('?q=', $html);
	}

	public function testSearchBarWithoutCapsulesOmitsSection(): void
	{
		$html = $this->render('search-bar', [
			'values' => ['search_capsules' => []],
			'shop_url' => 'https://shop.example/shop/',
			'rest_url' => 'https://shop.example/wp-json/jaamstore/v1/catalog',
		]);
		self::assertStringNotContainsString('جستجوهای پیشنهادی', $html);
		self::assertStringContainsString('همه محصولات فروشگاه', $html);
	}
}
