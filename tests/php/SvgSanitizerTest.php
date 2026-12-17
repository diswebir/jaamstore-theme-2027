<?php
declare(strict_types=1);

use JaamStoreCore\Media\SvgSanitizer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Media/SvgSanitizer.php';

/** JS-P1-T32 malicious matrix (plan 01/03 §4.6), unit level. */
final class SvgSanitizerTest extends TestCase
{
	private const VALID = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="80" viewBox="0 0 120 80">'
		. '<defs><linearGradient id="g"><stop offset="0" stop-color="#FFD510"/></linearGradient></defs>'
		. '<rect width="120" height="80" fill="url(#g)"/><use href="#g"/></svg>';

	public function testValidLogoSurvives(): void
	{
		$result = SvgSanitizer::sanitize(self::VALID);
		self::assertTrue($result['ok'], json_encode($result));
		self::assertStringContainsString('url(#g)', (string) $result['svg']);
	}

	/** @return array<string, array{string}> */
	public static function malicious(): array
	{
		$wrap = static fn(string $inner): string =>
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">' . $inner . '</svg>';

		return [
			'script'            => [$wrap('<script>alert(1)</script>')],
			'event handler'     => ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)" viewBox="0 0 10 10"/>'],
			'foreignObject'     => [$wrap('<foreignObject><body xmlns="http://www.w3.org/1999/xhtml">x</body></foreignObject>')],
			'iframe'            => [$wrap('<iframe src="https://evil.test"/>')],
			'xxe'               => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
				. '<svg xmlns="http://www.w3.org/2000/svg"><text>&xxe;</text></svg>'],
			'billion laughs'    => ['<!DOCTYPE svg [<!ENTITY a "xxxxxxxxxx"><!ENTITY b "&a;&a;&a;">]>'
				. '<svg xmlns="http://www.w3.org/2000/svg"><text>&b;</text></svg>'],
			'use external'      => [$wrap('<use href="https://evil.test/x.svg#y"/>')],
			'use javascript'    => [$wrap('<use href="javascript:alert(1)"/>')],
			'a external'        => [$wrap('<a href="https://evil.test"><rect width="10" height="10"/></a>')],
			'image external'    => [$wrap('<image href="https://evil.test/x.png" width="10" height="10"/>')],
			'style import'      => [$wrap('<style>@import "https://evil.test/x.css";</style>')],
			'style url'         => [$wrap('<style>.a{fill:url(https://evil.test/x)}</style>')],
			'style attr url'    => [$wrap('<rect width="10" height="10" style="fill:url(https://evil.test/x)"/>')],
			'style expression'  => [$wrap('<rect width="10" height="10" style="width:expression(alert(1))"/>')],
			'smil animate'      => [$wrap('<rect width="10" height="10"><animate attributeName="x" values="0;9"/></rect>')],
			'smil set'          => [$wrap('<set attributeName="href" to="javascript:alert(1)"/>')],
			'fill external url' => [$wrap('<rect width="10" height="10" fill="url(https://evil.test/x)"/>')],
			'data href'         => [$wrap('<a href="data:text/html;base64,PHNjcmlwdD4="><rect width="10" height="10"/></a>')],
			'nested in unknown' => [$wrap('<foo><script>alert(1)</script></foo>')],
			'malformed xml'     => ['<svg><rect></svg>'],
			'fake mime html'    => ['<html><body><script>alert(1)</script></body></html>'],
			'empty'             => [''],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('malicious')]
	public function testMaliciousFamiliesRejectedWholeFile(string $svg): void
	{
		$result = SvgSanitizer::sanitize($svg);
		self::assertFalse($result['ok']);
		self::assertNull($result['svg']);
		self::assertNotSame([], $result['errors']);
	}

	public function testSizeAndDimensionCaps(): void
	{
		$big = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><!--'
			. str_repeat('x', SvgSanitizer::MAX_BYTES) . '--></svg>';
		self::assertSame(['too_large'], SvgSanitizer::sanitize($big)['errors']);

		foreach ([
			'<svg width="2049" viewBox="0 0 10 10"/>',
			'<svg height="3000" viewBox="0 0 10 10"/>',
			'<svg viewBox="0 0 2049 10"/>',
			'<svg viewBox="0 0 10 5000"/>',
		] as $svg) {
			self::assertSame(['dimension_too_large'], SvgSanitizer::sanitize($svg)['errors'], $svg);
		}
		self::assertTrue(SvgSanitizer::sanitize('<svg width="2048" height="2048" viewBox="0 0 2048 2048"/>')['ok']);
	}

	public function testUnknownHarmlessRemovedAndReported(): void
	{
		$result = SvgSanitizer::sanitize(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><!-- c -->'
			. '<foo/><rect width="10" height="10" data-track="1" fill="#fff"/></svg>'
		);
		self::assertTrue($result['ok'], json_encode($result));
		self::assertContains('element:foo', $result['removed']);
		self::assertContains('attr:data-track', $result['removed']);
		self::assertContains('comment', $result['removed']);
		self::assertStringNotContainsString('data-track', (string) $result['svg']);
	}

	public function testAuthorizeMatrix(): void
	{
		$seller = ['jaam_upload_logo_svg', 'jaam_manage_storefront', 'upload_files'];
		$admin  = ['manage_options', 'upload_files'];
		self::assertTrue(SvgSanitizer::authorize('logo-field', $seller));
		self::assertTrue(SvgSanitizer::authorize('logo-field', $admin));
		foreach (['media-library', 'product-image', 'category-image', 'banner', ''] as $context) {
			self::assertFalse(SvgSanitizer::authorize($context, $seller), $context);
			self::assertFalse(SvgSanitizer::authorize($context, $admin), $context);
		}
		self::assertFalse(SvgSanitizer::authorize('logo-field', ['upload_files']));
		self::assertFalse(SvgSanitizer::authorize('logo-field', ['jaam_upload_logo_svg']));
	}

	public function testAtomicReplaceKeepsPreviousOnFailure(): void
	{
		$dir    = sys_get_temp_dir() . '/jaam-svg-' . bin2hex(random_bytes(4));
		mkdir($dir);
		$target = $dir . '/logo.svg';
		file_put_contents($target, 'PREVIOUS');

		// Rejected upload: caller never writes, previous file intact.
		$bad = SvgSanitizer::sanitize('<svg onload="alert(1)"/>');
		self::assertFalse($bad['ok']);
		self::assertSame('PREVIOUS', file_get_contents($target));

		$good = SvgSanitizer::sanitize(self::VALID);
		self::assertTrue(SvgSanitizer::write_atomically($target, (string) $good['svg']));
		self::assertStringContainsString('<svg', (string) file_get_contents($target));
		self::assertSame([], glob($dir . '/.jaam-logo-*') ?: []);

		self::assertFalse(SvgSanitizer::write_atomically($dir . '/nope/logo.svg', 'x'));
		unlink($target);
		rmdir($dir);
	}

	/** Fix round 1 (security S-2): canon deviations closed. */
	public function testSanitizerEdgesRound1(): void
	{
		$wrap = static fn(string $inner): string =>
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">' . $inner . '</svg>';

		// UTF-16 DOCTYPE/ENTITY (LE and BE) rejects like ASCII.
		$doc = '<?xml version="1.0" encoding="UTF-16"?>'
			. '<!DOCTYPE svg [<!ENTITY x "y">]>'
			. '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><text>&x;</text></svg>';
		foreach (['UTF-16LE', 'UTF-16BE'] as $encoding) {
			$result = SvgSanitizer::sanitize(mb_convert_encoding($doc, $encoding, 'UTF-8'));
			self::assertFalse($result['ok'], $encoding);
			self::assertSame(['doctype_forbidden'], $result['errors'], $encoding);
		}
		// SMIL family beyond the plan list rejects whole-file.
		foreach (['<animateColor attributeName="fill" values="red;blue"/>',
			'<discard begin="1s"/>', '<mpath href="#x"/>'] as $inner) {
			$result = SvgSanitizer::sanitize($wrap('<rect width="9" height="9">' . $inner . '</rect>'));
			self::assertFalse($result['ok'], $inner);
		}
		// CSS-escaped @import in <style> and style attribute rejects.
		self::assertFalse(SvgSanitizer::sanitize(
			$wrap('<style>@\\69mport "https://evil.test/x.css";</style>')
		)['ok']);
		self::assertFalse(SvgSanitizer::sanitize(
			$wrap('<rect width="9" height="9" style="fill:\\75rl(https://evil.test/x)"/>')
		)['ok']);
		// Nested <svg>/<symbol> dimensions obey the root cap.
		self::assertSame(['dimension_too_large'], SvgSanitizer::sanitize(
			$wrap('<svg width="99999" height="10"><rect width="9" height="9"/></svg>')
		)['errors']);
		self::assertSame(['dimension_too_large'], SvgSanitizer::sanitize(
			$wrap('<symbol viewBox="0 0 99999 10"><rect width="9" height="9"/></symbol>')
		)['errors']);
		// Foreign root namespace rejects; missing xmlns is added+reported.
		self::assertSame(['root_namespace_invalid'], SvgSanitizer::sanitize(
			'<svg xmlns="http://www.w3.org/1999/xhtml" viewBox="0 0 10 10"><rect width="9" height="9"/></svg>'
		)['errors']);
		$no_ns = SvgSanitizer::sanitize('<svg viewBox="0 0 10 10"><rect width="9" height="9"/></svg>');
		self::assertTrue($no_ns['ok']);
		self::assertContains('xmlns-added', $no_ns['removed']);
		self::assertStringContainsString('xmlns="http://www.w3.org/2000/svg"', (string) $no_ns['svg']);
		// PI/comment outside the root are dropped and reported.
		$pi = SvgSanitizer::sanitize(
			'<?xml-stylesheet type="text/css" href="https://evil.test/x.css"?>' . self::VALID
		);
		self::assertTrue($pi['ok']);
		self::assertContains('processing-instruction', $pi['removed']);
		self::assertStringNotContainsString('evil.test', (string) $pi['svg']);
	}

	/** Fix round 1 (security S-3): write_atomically verifies + permissions. */
	public function testWriteAtomicallyVerifiesInputAndPermissions(): void
	{
		$dir    = sys_get_temp_dir() . '/jaam-svg-' . bin2hex(random_bytes(4));
		mkdir($dir);
		$target = $dir . '/logo.svg';

		// Raw malicious input is refused by the writer itself.
		self::assertFalse(SvgSanitizer::write_atomically(
			$target,
			'<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)" viewBox="0 0 10 10"/>'
		));
		self::assertFileDoesNotExist($target);

		// New logo: 0644, not tempnam's 0600.
		self::assertTrue(SvgSanitizer::write_atomically($target, self::VALID));
		clearstatcache();
		self::assertSame(0644, fileperms($target) & 0777);

		// Mode is clamped, not preserved (fix round 2 S2-4): a legacy
		// 0600 logo becomes web-readable 0644 instead of 403ing.
		chmod($target, 0600);
		self::assertTrue(SvgSanitizer::write_atomically($target, self::VALID));
		clearstatcache();
		self::assertSame(0644, fileperms($target) & 0777);

		unlink($target);
		rmdir($dir);
	}
}
