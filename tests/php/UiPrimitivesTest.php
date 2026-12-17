<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/Icons.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/SlotHtml.php';

/** JS-P1-T33/T34/T35/T39: template-parts/ui rendering + injection. */
final class UiPrimitivesTest extends TestCase
{
	private function render(string $part, array $args): string
	{
		ob_start();
		include __DIR__ . '/../../wp-content/themes/jaamstore/template-parts/ui/' . $part . '.php';
		return (string) ob_get_clean();
	}

	public function testCrumbsDeepTrail(): void
	{
		$html = $this->render('crumbs', ['items' => [
			['فروشگاه', '/shop/'],
			['گوشی موبایل', '/product-category/mobile/'],
			'آیفون',
		]]);
		self::assertStringContainsString('aria-label="مسیر صفحه"', $html);
		self::assertStringContainsString('>خانه</a>', $html);
		self::assertStringContainsString('aria-current="page">آیفون</span>', $html);
		self::assertSame(3, substr_count($html, 'chevron-left'));
	}

	public function testPageHeadEmptyTitleNoEmptyH1(): void
	{
		self::assertSame('', trim($this->render('page-head', ['title' => ''])));
		$html = $this->render('page-head', ['title' => 'فروشگاه', 'description' => 'توضیح']);
		self::assertStringContainsString('<h1>فروشگاه</h1>', $html);
		self::assertStringContainsString('<p>توضیح</p>', $html);
	}

	public function testSectionTitleAndEmptyState(): void
	{
		$no_link = $this->render('section-title', ['title' => 'پیشنهادها']);
		self::assertStringNotContainsString('all-link', $no_link);
		$link = $this->render('section-title', ['title' => 'پیشنهادها', 'url' => '/shop/', 'icon' => 'zap']);
		self::assertStringContainsString('مشاهده همه', $link);

		$empty = $this->render('empty-state', [
			'title' => 'محصولی نیست', 'text' => 'دسته خالی است',
			'action_label' => 'رفتن به فروشگاه', 'action_url' => '/shop/',
		]);
		self::assertStringContainsString('empty-symbol', $empty);
		self::assertStringContainsString('button yellow', $empty);
		$no_action = $this->render('empty-state', ['title' => 'خالی']);
		self::assertStringNotContainsString('<a ', $no_action);
	}

	/** @return array<string, array{array, string}> */
	public static function moneyMatrix(): array
	{
		return [
			'toman'          => [['amount' => 1234567], '۱٬۲۳۴٬۵۶۷'],
			'rial converts'  => [['amount' => 12345670, 'currency' => 'rial'], '۱٬۲۳۴٬۵۶۷'],
			'IRR code'       => [['amount' => 10000, 'currency' => 'IRR'], '۱٬۰۰۰'],
			'persian input'  => [['amount' => '۱۲٬۵۰۰'], '۱۲٬۵۰۰'],
			'arabic input'   => [['amount' => '١٢٥٠٠'], '۱۲٬۵۰۰'],
			'zero is priced' => [['amount' => 0], '۰'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('moneyMatrix')]
	public function testMoneyMatrix(array $args, string $expected): void
	{
		$html = $this->render('money', $args);
		self::assertStringContainsString('<b>' . $expected . '</b> <small>تومان</small>', $html);
	}

	public function testMoneyStatesAreDistinct(): void
	{
		self::assertSame('', trim($this->render('money', ['amount' => null])));
		self::assertSame('', trim($this->render('money', ['amount' => ''])));
		self::assertSame('', trim($this->render('money', ['state' => 'empty', 'amount' => 5000])));
		$inquiry = $this->render('money', ['state' => 'inquiry', 'amount' => 0]);
		self::assertStringContainsString('استعلام قیمت', $inquiry);
		self::assertStringNotContainsString('۰ تومان', $inquiry);
		self::assertSame('', trim($this->render('money', ['amount' => 'abc'])));
		self::assertSame('', trim($this->render('money', ['amount' => -5])));
	}

	public function testModalMarkupContract(): void
	{
		$html = $this->render('modal', [
			'id' => 'compare-picker', 'title' => 'انتخاب محصول',
			'content_html' => '<button data-initial-focus>انتخاب</button>',
		]);
		self::assertStringContainsString('<dialog', $html);
		self::assertStringContainsString('role="dialog"', $html);
		self::assertStringContainsString('aria-modal="true"', $html);
		self::assertStringContainsString('aria-labelledby="compare-picker-title"', $html);
		self::assertStringContainsString('data-modal-close', $html);
		self::assertSame('', trim($this->render('modal', ['id' => 'x', 'title' => ''])));
	}

	public function testInjectionEscapedEverywhere(): void
	{
		$evil = '<script>alert(1)</script>';
		foreach ([
			$this->render('crumbs', ['items' => [$evil]]),
			$this->render('page-head', ['title' => $evil]),
			$this->render('section-title', ['title' => $evil, 'url' => 'javascript:alert(1)']),
			$this->render('empty-state', ['title' => $evil, 'text' => $evil]),
			$this->render('modal', ['id' => 'm', 'title' => $evil]),
		] as $html) {
			self::assertStringNotContainsString('<script>alert(1)</script>', $html);
			self::assertStringNotContainsString('javascript:', $html);
		}
	}

	/** Fix round 1 (merchant D1 / security S-5): corrupt money never prints a fake price. */
	public function testMoneyCorruptDataRendersNothing(): void
	{
		$corrupt = [
			'array amount'      => ['amount' => []],
			'array amount 2'    => ['amount' => [5000]],
			'true amount'       => ['amount' => true],
			'false amount'      => ['amount' => false],
			'object amount'     => ['amount' => new stdClass()],
			'stringable object' => ['amount' => new class {
				public function __toString(): string
				{
					return '5000';
				}
			}],
			'rials unit'        => ['amount' => 100000, 'currency' => 'rials'],
			'USD unit'          => ['amount' => 100000, 'currency' => 'USD'],
			'empty unit'        => ['amount' => 100000, 'currency' => ''],
			'array unit'        => ['amount' => 100000, 'currency' => ['rial']],
			'unknown state'     => ['amount' => 0, 'state' => 'weird'],
			'array state'       => ['amount' => 5000, 'state' => ['inquiry']],
			'overflow string'   => ['amount' => '12345678901234567890'],
			'overflow float'    => ['amount' => 1e30],
			'exponent string'   => ['amount' => '1e30'],
			'int max'           => ['amount' => PHP_INT_MAX],
			'nan'               => ['amount' => NAN],
			'inf'               => ['amount' => INF],
			'negative string'   => ['amount' => '-5000'],
		];
		foreach ($corrupt as $label => $args) {
			self::assertSame('', trim($this->render('money', $args)), $label);
		}
	}

	public function testMoneyStrictEdgesThatStillRender(): void
	{
		// Plan 01/03 §5.5 names the Woo unit «ریال»: it converts, not toman.
		self::assertStringContainsString('<b>۱۰٬۰۰۰</b>',
			$this->render('money', ['amount' => 100000, 'currency' => 'ریال']));
		self::assertStringContainsString('<b>۱۰۰٬۰۰۰</b>',
			$this->render('money', ['amount' => 100000, 'currency' => 'تومان']));
		self::assertStringContainsString('<b>۱٬۵۰۰</b>',
			$this->render('money', ['amount' => 15000, 'currency' => 'IRR']));
		// Exact half-up rounding, incl. rial conversion.
		self::assertStringContainsString('<b>۲</b>',
			$this->render('money', ['amount' => 15, 'currency' => 'rial']));
		self::assertStringContainsString('<b>۳</b>',
			$this->render('money', ['amount' => '2.5']));
		self::assertStringContainsString('<b>۲</b>',
			$this->render('money', ['amount' => '2.49']));
		// Largest valid price (15 digits) renders exactly, no float drift.
		self::assertStringContainsString('<b>۹۹۹٬۹۹۹٬۹۹۹٬۹۹۹٬۹۹۹</b>',
			$this->render('money', ['amount' => '999999999999999']));
		// State case is normalized; empty inquiry label uses the default.
		$inquiry = $this->render('money', ['state' => 'INQUIRY', 'inquiry_label' => '']);
		self::assertStringContainsString('استعلام قیمت', $inquiry);
		self::assertStringNotContainsString('۰ تومان', $inquiry);
		$inquiry2 = $this->render('money', ['state' => 'inquiry', 'inquiry_label' => ['x']]);
		self::assertStringContainsString('استعلام قیمت', $inquiry2);
	}

	/** Fix round 1 (merchant D2): action-only empty state is not a blank page. */
	public function testEmptyStateActionOnlyRendersButton(): void
	{
		$html = $this->render('empty-state', [
			'action_label' => 'بازگشت به خانه', 'action_url' => '/',
		]);
		self::assertStringContainsString('empty-state', $html);
		self::assertStringContainsString('button yellow', $html);
		self::assertStringContainsString('بازگشت به خانه', $html);
		// Invalid action URL alone: no dead link, no blank box.
		self::assertSame('', trim($this->render('empty-state', [
			'action_label' => 'کلیک', 'action_url' => 'javascript:alert(1)',
		])));
		$html2 = $this->render('empty-state', [
			'title' => 'خالی', 'action_label' => 'کلیک',
			'action_url' => 'javascript:alert(1)',
		]);
		self::assertStringNotContainsString('href=""', $html2);
		self::assertStringNotContainsString('javascript:', $html2);
	}

	/** Fix round 1 (security S-6): *_html slots sanitized, invalid URL = no link. */
	public function testHtmlSlotsSanitizedAndInvalidUrlsOmitted(): void
	{
		$evil_slot = '<script>alert(1)</script><button type="button" onclick="alert(2)" data-initial-focus>انتخاب</button>'
			. '<a href="javascript:alert(3)">بد</a><a href="/shop/">خوب</a>';
		foreach ([
			$this->render('modal', ['id' => 'm', 'title' => 't', 'content_html' => $evil_slot]),
			$this->render('page-head', ['title' => 't', 'action_html' => $evil_slot]),
			$this->render('section-title', ['title' => 't', 'controls_html' => $evil_slot]),
			$this->render('empty-state', ['title' => 't', 'action_html' => $evil_slot]),
		] as $html) {
			self::assertStringNotContainsString('<script', $html);
			self::assertStringNotContainsString('onclick', $html);
			self::assertStringNotContainsString('javascript:', $html);
			self::assertStringContainsString('انتخاب', $html);
			self::assertStringContainsString('href="/shop/"', $html);
		}
		$section = $this->render('section-title', ['title' => 't', 'url' => 'javascript:alert(1)']);
		self::assertStringNotContainsString('all-link', $section);
		self::assertStringNotContainsString('href=""', $section);
		$crumbs = $this->render('crumbs', ['home_url' => 'javascript:alert(1)', 'items' => [
			['دسته', 'javascript:alert(1)'], 'فعلی',
		]]);
		self::assertStringNotContainsString('href=""', $crumbs);
		self::assertStringNotContainsString('javascript:', $crumbs);
		self::assertStringContainsString('aria-current="page">فعلی</span>', $crumbs);
	}

	/** Fix round 1 (security S-6): array/object $args never warn or print "Array". */
	public function testComponentArgsTypeGuards(): void
	{
		$renders = [
			$this->render('page-head', ['title' => ['x'], 'description' => new stdClass(), 'action_html' => ['x']]),
			$this->render('section-title', ['title' => 't', 'icon' => ['x'], 'url' => ['x'], 'link_label' => ['x'], 'controls_html' => ['x'], 'heading_level' => ['3']]),
			$this->render('empty-state', ['icon' => ['x'], 'title' => ['x'], 'text' => ['x'], 'action_label' => ['x'], 'action_url' => ['x'], 'action_html' => ['x']]),
			$this->render('modal', ['id' => ['x'], 'title' => 't', 'content_html' => ['x'], 'class' => ['x'], 'close_label' => ['x'], 'destructive' => ['yes']]),
			$this->render('skeleton', ['rows' => ['x'], 'label' => ['x'], 'class' => ['x']]),
			$this->render('crumbs', ['home_label' => ['x'], 'home_url' => ['x'], 'items' => [[['x'], ['y']], ['z']]]),
			$this->render('money', ['amount' => 5000, 'class' => ['x']]),
		];
		foreach ($renders as $html) {
			self::assertStringNotContainsString('Array', $html);
		}
		self::assertStringContainsString('<b>۵٬۰۰۰</b>', $renders[6]);
	}
}
