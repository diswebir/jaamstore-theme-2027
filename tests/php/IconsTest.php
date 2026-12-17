<?php
declare(strict_types=1);

use JaamStore\UI\Icons;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/Icons.php';

/** JS-P1-T29/T30/T31. */
final class IconsTest extends TestCase
{
	/** Registry list must equal reference lucide-react imports minus demo-only icons. */
	public function testRegistryMatchesReferenceImports(): void
	{
		$root  = __DIR__ . '/../../refrence/src';
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
		foreach ($files as $file) {
			if (!$file->isFile() || !in_array($file->getExtension(), ['ts', 'tsx'], true)) {
				continue;
			}
			$path    = $file->getPathname();
			$is_demo = str_contains($path, 'download-bar')
				|| str_contains($path, 'telegram-sender')
				|| str_contains($path, '/telegram/');
			if ($is_demo) {
				continue;
			}
			$text = (string) file_get_contents($path);
			if (preg_match_all("/import\\s*\\{([^}]*)\\}\\s*from\\s*'lucide-react'/s", $text, $imports)) {
				foreach ($imports[1] as $group) {
					foreach (explode(',', $group) as $part) {
						$part = trim($part);
						if ('' === $part || str_starts_with($part, 'type ')) {
							continue;
						}
						$found[self::kebab(trim(explode(' as ', $part)[0]))] = true;
					}
				}
			}
		}

		$registry = array_keys(Icons::all_choices());
		sort($registry);
		$expected = array_keys($found);
		sort($expected);
		self::assertSame($expected, $registry);
		self::assertCount(59, $registry);
	}

	private static function kebab(string $pascal): string
	{
		$special = ['Grid2X2' => 'grid-2x2', 'Clock3' => 'clock-3', 'Trash2' => 'trash-2'];
		if (isset($special[$pascal])) {
			return $special[$pascal];
		}
		return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '-', $pascal));
	}

	public function testValidIconContract(): void
	{
		$svg = Icons::get('search', 22);
		self::assertStringContainsString('width="22"', $svg);
		self::assertStringContainsString('viewBox="0 0 24 24"', $svg);
		self::assertStringContainsString('stroke-width="1.85"', $svg);
		self::assertStringContainsString('stroke="currentColor"', $svg);
		self::assertStringContainsString('fill="none"', $svg);
		self::assertStringContainsString('aria-hidden="true"', $svg);
		self::assertStringContainsString('focusable="false"', $svg);
		self::assertTrue(Icons::exists('search'));
	}

	public function testInvalidIconIsEmptyNotError(): void
	{
		self::assertSame('', Icons::get('no-such-icon'));
		self::assertSame('', Icons::get('<script>alert(1)</script>'));
		self::assertFalse(Icons::exists('download')); // Demo-only, not registered.
	}

	public function testAttrsWhitelistBlocksInjection(): void
	{
		$svg = Icons::get('heart', 20, [
			'class'   => 'fav" onclick="alert(1)',
			'onclick' => 'alert(1)',
			'style'   => 'color:red',
			'href'    => 'javascript:alert(1)',
		]);
		self::assertStringNotContainsString('onclick="alert(1)"', $svg);
		self::assertStringNotContainsString('style=', $svg);
		self::assertStringNotContainsString('javascript:', $svg);
		self::assertStringContainsString('&quot;', $svg);
	}

	public function testAriaLabelNamesIcon(): void
	{
		$svg = Icons::get('heart', 20, ['aria-label' => 'علاقه‌مندی']);
		self::assertStringContainsString('role="img"', $svg);
		self::assertStringContainsString('aria-label="علاقه‌مندی"', $svg);
		self::assertStringNotContainsString('aria-hidden', $svg);
	}

	public function testAllChoicesHavePersianLabels(): void
	{
		foreach (Icons::all_choices() as $name => $choice) {
			self::assertNotSame('', $choice['label'], $name);
			self::assertStringStartsWith('<svg', $choice['svg'], $name);
		}
	}

	public function testBrandDefaultAndUploadedLogo(): void
	{
		$default = Icons::brand(['name' => 'جم استور', 'home_url' => '/', 'aria_label' => 'جم استور، صفحه اصلی']);
		self::assertStringContainsString('#FFD510', $default);
		self::assertStringContainsString('<strong>جم استور</strong>', $default);
		self::assertStringNotContainsString('<img', $default);

		// Same-host absolute logo (panel uploads URL + absolute home).
		$uploaded = Icons::brand([
			'name' => 'جم استور', 'home_url' => 'https://example.test/',
			'logo_url' => 'https://example.test/uploads/logo.svg',
		]);
		self::assertStringContainsString('<img class="brand-logo" src="https://example.test/uploads/logo.svg"', $uploaded);
		self::assertStringNotContainsString('#FFD510', $uploaded);

		// Site-relative logo path.
		$relative = Icons::brand(['home_url' => '/', 'logo_url' => '/uploads/logo.svg']);
		self::assertStringContainsString('src="/uploads/logo.svg"', $relative);

		// External https logo: hotlink/sanitizer bypass, default mark wins.
		$external = Icons::brand([
			'home_url' => 'https://example.test/',
			'logo_url' => 'https://evil.test/logo.svg',
		]);
		self::assertStringNotContainsString('evil.test', $external);
		self::assertStringContainsString('#FFD510', $external);
		// Absolute logo with unverifiable (relative) home is also refused.
		$unverifiable = Icons::brand(['home_url' => '/', 'logo_url' => 'https://example.test/logo.svg']);
		self::assertStringNotContainsString('<img', $unverifiable);

		$evil = Icons::brand(['name' => '<b>x</b>', 'logo_url' => 'javascript:alert(1)']);
		self::assertStringNotContainsString('javascript:', $evil);
		self::assertStringContainsString('&lt;b&gt;', $evil);
	}

	public function testAppleMark(): void
	{
		$svg = Icons::apple_mark();
		self::assertStringContainsString('viewBox="0 0 36 42"', $svg);
		self::assertStringContainsString('fill="currentColor"', $svg);
		self::assertSame($svg, Icons::get('apple-mark', 34));
	}

	/** Fix round 1 (security S-4): browser URL-normalization bypasses. */
	public function testBrandUrlBypassesRejected(): void
	{
		$bypasses = [
			'/\\evil.test/x.svg',
			"/\t/evil.test/x.svg",
			'//evil.test/x.svg',
			"https://good.test\n@evil.test/x.svg",
			'https://good.test@evil.test/x.svg',
			"java\tscript:alert(1)",
			'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=',
		];
		foreach ($bypasses as $evil) {
			$as_logo = Icons::brand(['home_url' => 'https://good.test/', 'logo_url' => $evil]);
			self::assertStringNotContainsString('evil.test', $as_logo, $evil);
			self::assertStringNotContainsString('<img', $as_logo, $evil);
			$as_home = Icons::brand(['home_url' => $evil, 'name' => 'جم استور']);
			self::assertStringNotContainsString('evil.test', $as_home, $evil);
			self::assertStringNotContainsString('href=', $as_home, $evil);
		}
		// Non-string args degrade without warnings.
		$guarded = Icons::brand(['name' => ['x'], 'home_url' => ['x'], 'logo_url' => ['x'], 'aria_label' => ['x']]);
		self::assertStringNotContainsString('Array', $guarded);
		self::assertStringContainsString('#FFD510', $guarded);
	}
}
