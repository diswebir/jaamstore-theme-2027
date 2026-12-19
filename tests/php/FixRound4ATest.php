<?php
declare(strict_types=1);

use JaamStore\Bootstrap;
use JaamStore\Setup\Enqueue;
use JaamStore\Setup\ThemeSetup;
use JaamStore\Setup\WooCompat;
use JaamStore\UI\SlotHtml;
use JaamStoreCore\Media\SvgSanitizer;
use JaamStoreCore\Media\SvgUploadGate;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Media/SvgSanitizer.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Support/ErrorMessages.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Media/SvgUploadGate.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/SlotHtml.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Setup/Enqueue.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Setup/ThemeSetup.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Bootstrap.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Setup/WooCompat.php';

/**
 * Fix round 4, agent A (PHP/security/templates): adversarial cells
 * for audit-round-4 WP-woo #1/#2/#3/#11, security S4-1..S4-6,
 * architect #3/#4/#6/#7 and merchant M1/M2/M3. The option tests
 * model the real WordPress 7.2 option.php hook sequence
 * (sanitize_option_{$name} -> add_option action -> insert ->
 * add_option_{$name} -> added_option; update: sanitize -> old ->
 * pre_update_option_{$name} -> pre_update_option) instead of
 * calling guard methods directly — the round-3 dead-hook bug hid
 * behind direct calls.
 */
final class FixRound4ATest extends TestCase
{
	private const VALID = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="80" viewBox="0 0 120 80">'
		. '<rect width="120" height="80" fill="#FFD510"/></svg>';

	private string $dir;

	protected function setUp(): void
	{
		$this->dir = sys_get_temp_dir() . '/jaam-a4-' . bin2hex(random_bytes(4));
		mkdir($this->dir, 0777, true);
		$GLOBALS['jaam_test_hooks'] = [];
		$GLOBALS['jaam_a_hooks'] = [];
		$GLOBALS['jaam_a_filters'] = [];
		$GLOBALS['jaam_a_caps'] = [];
		$GLOBALS['jaam_a_route'] = [];
		$GLOBALS['jaam_a_did_action'] = [];
		$GLOBALS['jaam_a_removed'] = [];
		$GLOBALS['jaam_b_meta_rows'] = [];
		$GLOBALS['jaam_test_options'] = [];
		$GLOBALS['jaam_test_attached_files'] = [];
		$GLOBALS['jaam_test_post_meta'] = [];
		$GLOBALS['jaam_test_posts'] = [];
		$GLOBALS['jaam_test_transients'] = [];
		$GLOBALS['jaam_test_transient_writes'] = 0;
		$GLOBALS['jaam_test_enqueued_styles'] = [];
		$GLOBALS['jaam_test_enqueued_scripts'] = [];
		$GLOBALS['jaam_test_sidebars'] = [];
		$GLOBALS['jaam_test_active_sidebars'] = [];
		$GLOBALS['jaam_test_locate_template'] = [];
		// 40 = SVG attachment, 43 = verified raster (mime evidence).
		$GLOBALS['jaam_test_mimes'] = [40 => 'image/svg+xml', 43 => 'image/png'];
		Enqueue::resetJsBudgetPool();
		SvgUploadGate::register();
	}

	protected function tearDown(): void
	{
		Enqueue::resetJsBudgetPool();
		$GLOBALS['jaam_a_filters'] = [];
		$GLOBALS['jaam_a_route'] = [];
		foreach (glob($this->dir . '/*') ?: [] as $file) {
			unlink($file);
		}
		rmdir($this->dir);
	}

	// --- mini WordPress 7.2 option.php sequence ---------------------

	/** Dispatch registered filter callbacks in priority order. */
	private function dispatchFilter(string $tag, $value, array $args = [])
	{
		$callbacks = $GLOBALS['jaam_a_hooks'][$tag] ?? [];
		usort($callbacks, static fn(array $a, array $b): int => $a[1] <=> $b[1]);
		foreach ($callbacks as [$callback, $priority, $argc]) {
			$value = $callback(...array_slice([$value, ...$args], 0, max(1, $argc)));
		}
		return $value;
	}

	/** Dispatch registered action callbacks in priority order. */
	private function dispatchAction(string $tag, array $args = []): void
	{
		$callbacks = $GLOBALS['jaam_a_hooks'][$tag] ?? [];
		usort($callbacks, static fn(array $a, array $b): int => $a[1] <=> $b[1]);
		foreach ($callbacks as [$callback, $priority, $argc]) {
			$callback(...array_slice($args, 0, max(1, $argc)));
		}
	}

	/** add_option() as WP 7.2 runs it (option.php:1071-1191). */
	private function wpAddOption(string $option, $value): bool
	{
		$option = trim($option);
		$value = $this->dispatchFilter(
			'sanitize_option_' . $option, $value, [$option, $value]
		);
		$existing = jaam_test_option_key($option);
		if (null !== $existing && false !== get_option($option)) {
			return false;
		}
		$this->dispatchAction('add_option', [$option, $value]);
		if (null !== $existing) {
			unset($GLOBALS['jaam_test_options'][$existing]);
		}
		$GLOBALS['jaam_test_options'][$option] = $value;
		$this->dispatchAction('add_option_' . $option, [$option, $value]);
		$this->dispatchAction('added_option', [$option, $value]);
		return true;
	}

	/** update_option() as WP 7.2 runs it (option.php:846-1032). */
	private function wpUpdateOption(string $option, $value): bool
	{
		$option = trim($option);
		$value = $this->dispatchFilter(
			'sanitize_option_' . $option, $value, [$option, $value]
		);
		$old = get_option($option);
		$value = $this->dispatchFilter(
			'pre_update_option_' . $option, $value, [$old, $option]
		);
		$value = $this->dispatchFilter(
			'pre_update_option', $value, [$option, $old]
		);
		if ($value === $old) {
			return false;
		}
		if (null === jaam_test_option_key($option)) {
			return $this->wpAddOption($option, $value);
		}
		$GLOBALS['jaam_test_options'][jaam_test_option_key($option)] = $value;
		$this->dispatchAction('update_option', [$option, $old, $value]);
		$this->dispatchAction('updated_option', [$option, $old, $value]);
		return true;
	}

	private function wpGetOption(string $option)
	{
		return $this->dispatchFilter('option_' . $option, get_option($option), [$option]);
	}

	// --- 1. Option guard on real hooks (WP-woo #1, S4-1) -------------

	public function testAddOptionSvgBlockedOnRealHookSequence(): void
	{
		// The round-4 live bypass: delete then add stored the SVG.
		self::assertTrue($this->wpAddOption('site_icon', 40));
		self::assertSame([], $GLOBALS['jaam_test_options'], 'no SVG row remains');
		self::assertFalse($this->wpGetOption('site_icon'));

		// A later legitimate add still works (rollback removed the
		// row instead of leaving a blocking false row).
		self::assertTrue($this->wpAddOption('site_icon', 43));
		self::assertSame(43, $this->wpGetOption('site_icon'));

		// Update path preserves the raster, exact and accent names.
		self::assertFalse($this->wpUpdateOption('site_icon', 40));
		self::assertSame(43, $this->wpGetOption('site_icon'));
		self::assertFalse($this->wpUpdateOption('síte_icon', 40));
		self::assertSame(43, $this->wpGetOption('site_icon'));

		// Clearing stays allowed.
		self::assertTrue($this->wpUpdateOption('site_icon', 0));
		self::assertSame(0, $this->wpGetOption('site_icon'));

		// No pending-marker leak: a blocked update (sanitize saw
		// it, pre_update handled it) must not roll back a later
		// legitimate add of the same name.
		$GLOBALS['jaam_test_options'] = ['site_icon' => 43];
		self::assertFalse($this->wpUpdateOption('site_icon', 40));
		$GLOBALS['jaam_test_options'] = [];
		self::assertTrue($this->wpAddOption('site_icon', 43));
		self::assertSame(43, $this->wpGetOption('site_icon'));

		// Blocked update with no existing row stores nothing and
		// leaves the name addable.
		$GLOBALS['jaam_test_options'] = [];
		self::assertFalse($this->wpUpdateOption('site_icon', 40));
		self::assertSame([], $GLOBALS['jaam_test_options']);
		self::assertTrue($this->wpAddOption('site_icon', 43));
		self::assertSame(43, $this->wpGetOption('site_icon'));
	}

	public function testAddOptionCollationSpellingsBlocked(): void
	{
		$spellings = [
			'síte_icon',               // accent (live S4-1)
			'ｓite_icon',              // fullwidth
			"site_icon\u{00A0}",      // NBSP trailing
			"s\u{0301}ite_icon",      // combining acute
			"si\u{200D}te_icon",      // ZWJ inside
			'Site_Icon',               // case
			' site_icon ',             // whitespace
		];
		foreach ($spellings as $spelling) {
			$GLOBALS['jaam_test_options'] = [];
			$this->wpAddOption($spelling, 40);
			self::assertSame(
				[], $GLOBALS['jaam_test_options'],
				'blocked add: ' . bin2hex($spelling)
			);
			self::assertFalse($this->wpGetOption('site_icon'), $spelling);
		}

		foreach (['site_logo', 'custom_logo'] as $option) {
			$GLOBALS['jaam_test_options'] = [];
			$this->wpAddOption($option, 40);
			self::assertSame([], $GLOBALS['jaam_test_options'], $option);
			$this->wpAddOption($option, 43);
			self::assertSame(43, $this->wpGetOption($option), $option . ' raster');
		}

		// header_image URL / header_image_data id shapes.
		$GLOBALS['jaam_test_options'] = [];
		$this->wpAddOption('header_image', 'https://example.test/logo.svg');
		self::assertSame([], $GLOBALS['jaam_test_options'], 'header_image svg url');
		$this->wpAddOption('header_image_data', ['attachment_id' => 40]);
		self::assertSame([], $GLOBALS['jaam_test_options'], 'header_image_data svg id');
		$this->wpAddOption('header_image', 'https://example.test/logo.png');
		self::assertSame(
			'https://example.test/logo.png', $this->wpGetOption('header_image')
		);
	}

	public function testThemeModsAddAndUpdateGuarded(): void
	{
		// Add: blocked entries stripped, other mods survive.
		$this->wpAddOption('theme_mods_jaamstore', [
			'custom_logo' => 40, 'header_image' => 'https://x.test/a.svg',
			'other' => 'keep',
		]);
		self::assertSame(
			['other' => 'keep'],
			$GLOBALS['jaam_test_options']['theme_mods_jaamstore'] ?? null
		);

		// Accent theme_mods prefix (S4-1) takes the same path.
		$GLOBALS['jaam_test_options'] = [];
		$this->wpAddOption('theme_mods_jaamstoré', ['custom_logo' => 40]);
		self::assertSame([], $GLOBALS['jaam_test_options'], 'accent theme_mods');

		// Update: previous raster logo preserved per-key.
		$GLOBALS['jaam_test_options'] = [
			'theme_mods_jaamstore' => ['custom_logo' => 43, 'other' => 'keep'],
		];
		$this->wpUpdateOption('theme_mods_jaamstore', [
			'custom_logo' => 40, 'other' => 'changed',
		]);
		self::assertSame(
			['custom_logo' => 43, 'other' => 'changed'],
			$GLOBALS['jaam_test_options']['theme_mods_jaamstore']
		);
	}

	public function testOptionReadGuardHidesPreexistingSvg(): void
	{
		$GLOBALS['jaam_test_options'] = ['site_icon' => 40, 'site_logo' => 43];
		self::assertFalse($this->wpGetOption('site_icon'));
		self::assertSame(43, $this->wpGetOption('site_logo'));
		// No dead hook is registered any more.
		self::assertEmpty($GLOBALS['jaam_a_hooks']['pre_add_option'] ?? []);
	}

	// --- 2. Disk identity fail-closed (S4-2) --------------------------

	public function testDiskIdentityDisguisedSvgNeverRaster(): void
	{
		$post = $GLOBALS['jaam_test_hooks']['update_post_metadata'][0];
		$utf16le = '';
		foreach (str_split(self::VALID) as $char) {
			$utf16le .= $char . "\0";
		}
		$utf16be = '';
		foreach (str_split(self::VALID) as $char) {
			$utf16be .= "\0" . $char;
		}
		$disguised = [
			'long comment' => '<!--' . str_repeat('x', 5000) . '-->' . self::VALID,
			'12 comments' => str_repeat('<!--c-->', 12) . self::VALID,
			'12 PIs' => str_repeat('<?pi data?>', 12) . self::VALID,
			'BOM + padding' => "\xEF\xBB\xBF" . str_repeat(' ', 5000) . self::VALID,
			'UTF-16LE' => "\xFF\xFE" . $utf16le,
			'UTF-16BE' => "\xFE\xFF" . $utf16be,
			'gzip' => "\x1F\x8B\x08\0" . str_repeat("\0", 64),
			'HTML wrapping svg' => '<html><body><svg onload="alert(1)"></svg></body></html>',
			'plain text' => 'not an image at all',
			'empty-ish' => "\0\0\0\0",
		];
		$id = 100;
		foreach ($disguised as $label => $bytes) {
			$file = $this->dir . '/photo-' . $id . '.png';
			file_put_contents($file, $bytes);
			$GLOBALS['jaam_test_mimes'][$id] = 'image/png';
			$GLOBALS['jaam_test_attached_files'][$id] = $file;
			self::assertFalse(
				$post(null, 7, '_thumbnail_id', $id, null),
				'disguised identity blocked: ' . $label
			);
			$id++;
		}

		// Known path, missing file: unknown, never extension-raster.
		$GLOBALS['jaam_test_mimes'][200] = 'image/png';
		$GLOBALS['jaam_test_attached_files'][200] = $this->dir . '/missing.png';
		self::assertFalse($post(null, 7, '_thumbnail_id', 200, null), 'missing file');

		// .svg name over raster bytes is still SVG identity.
		$file = $this->dir . '/logo.svg';
		file_put_contents($file, "\x89PNG\r\n\x1A\n" . str_repeat("\0", 64));
		$GLOBALS['jaam_test_mimes'][201] = 'image/png';
		$GLOBALS['jaam_test_attached_files'][201] = $file;
		self::assertFalse($post(null, 7, '_thumbnail_id', 201, null), 'svg name, png bytes');

		// Raster bytes with an SVG mime claim fail closed.
		$file = $this->dir . '/photo2.png';
		file_put_contents($file, "\x89PNG\r\n\x1A\n" . str_repeat("\0", 64));
		$GLOBALS['jaam_test_mimes'][202] = 'image/svg+xml';
		$GLOBALS['jaam_test_attached_files'][202] = $file;
		self::assertFalse($post(null, 7, '_thumbnail_id', 202, null), 'png bytes, svg mime');
	}

	public function testDiskIdentityRasterMagicPasses(): void
	{
		$post = $GLOBALS['jaam_test_hooks']['update_post_metadata'][0];
		$rasters = [
			'png' => "\x89PNG\r\n\x1A\n" . str_repeat("\0", 64),
			'jpg' => "\xFF\xD8\xFF\xE0" . str_repeat("\0", 64),
			'gif' => 'GIF89a' . str_repeat("\0", 64),
			'webp' => 'RIFF' . "\x40\0\0\0" . 'WEBP' . str_repeat("\0", 64),
			'avif' => "\0\0\0\x18" . 'ftypavif' . str_repeat("\0", 64),
			'bmp' => 'BM' . str_repeat("\0", 64),
			'ico' => "\0\0\x01\0" . str_repeat("\0", 64),
		];
		$id = 300;
		foreach ($rasters as $ext => $bytes) {
			$file = $this->dir . '/real-' . $id . '.' . $ext;
			file_put_contents($file, $bytes);
			$GLOBALS['jaam_test_mimes'][$id] = '';
			$GLOBALS['jaam_test_attached_files'][$id] = $file;
			self::assertNull(
				$post(null, 7, '_thumbnail_id', $id, null),
				'raster magic passes: ' . $ext
			);
			$id++;
		}
	}

	// --- 3. Sanitizer accumulation (S4-3) -----------------------------

	public function testSanitizerShadowAndFontAccumulation(): void
	{
		$wrap = static fn(string $inner): string =>
			'<svg xmlns="http://www.w3.org/2000/svg" width="120" height="80" '
			. 'viewBox="0 0 120 80">' . $inner . '</svg>';
		$blocked = [
			'shadow use' => '<defs><g id="b" transform="scale(100)">'
				. '<rect width="1" height="1"/></g></defs>'
				. '<g transform="scale(100)"><use href="#b"/></g>',
			'symbol chain' => '<defs><symbol id="a"><g transform="scale(100)">'
				. '<rect width="1" height="1"/></g></symbol>'
				. '<symbol id="b"><use href="#a" transform="scale(100)"/></symbol></defs>'
				. '<use href="#b"/>',
			'pattern transform' => '<defs><pattern id="p" width="10" height="10" '
				. 'patternTransform="scale(100)"><g transform="scale(100)">'
				. '<rect width="1" height="1"/></g></pattern></defs>'
				. '<rect width="10" height="10" fill="url(#p)"/>',
			'use cycle' => '<defs><g id="a"><use href="#b"/></g>'
				. '<g id="b"><use href="#a"/></g></defs><use href="#a"/>',
			'font em chain' => str_repeat('<g font-size="10em">', 6)
				. '<text>x</text>' . str_repeat('</g>', 6),
			'font percent chain' => str_repeat('<g font-size="1000%">', 6)
				. '<text>x</text>' . str_repeat('</g>', 6),
			'font larger chain' => str_repeat('<g font-size="larger">', 30)
				. '<text>x</text>' . str_repeat('</g>', 30),
			'stroke under accumulated font' => str_repeat('<g font-size="10em">', 3)
				. '<rect width="1" height="1" stroke-width="10em"/>'
				. str_repeat('</g>', 3),
			'shadow font' => '<defs><g id="t" font-size="10em">'
				. '<text font-size="10em">x</text></g></defs>'
				. '<g font-size="10em"><use href="#t"/></g>',
		];
		foreach ($blocked as $label => $inner) {
			$result = SvgSanitizer::sanitize($wrap($inner));
			self::assertFalse($result['ok'], 'accumulation blocked: ' . $label);
		}

		$legit = '<defs><g id="b" transform="scale(2)">'
			. '<rect width="10" height="10"/></g></defs>'
			. '<g transform="scale(2)" font-size="1.2em"><use href="#b"/>'
			. '<text font-size="1.2em">x</text></g>';
		self::assertTrue(SvgSanitizer::sanitize($wrap($legit))['ok'], 'legit shadow/font');
	}

	// --- 4. Slot backslash URLs (S4-4) --------------------------------

	public function testSlotBackslashExternalUrlsRemoved(): void
	{
		foreach ([
			'<img src="https:/\evil.test/x.png" alt="">',
			'<img src="https:\\\\evil.test/x.png" alt="">',
			'<img src="https:/&#92;evil.test/x.png" alt="">',
			'<img src="https:evil.test/x.png" alt="">',
			'<img src="https:///evil.test/x.png" alt="">',
			'<img src="\\/evil.test/x.png" alt="">',
		] as $html) {
			$clean = SlotHtml::sanitize($html);
			self::assertStringNotContainsString('evil.test', $clean, $html);
		}
		// Protocol-relative href in backslash form goes too.
		$clean = SlotHtml::sanitize('<a href="\/evil.test/x">y</a>');
		self::assertStringNotContainsString('evil.test', $clean);
		// Form action into wp-admin in backslash form loses action.
		$clean = SlotHtml::sanitize(
			'<form action="\wp-admin\admin-post.php" method="post"></form>'
		);
		self::assertStringNotContainsString('admin-post', $clean);
		// Same-host absolute and relative images stay.
		$clean = SlotHtml::sanitize(
			'<img src="https://example.test/uploads/x.png" alt="">'
			. '<img src="/uploads/y.png" alt="">'
		);
		self::assertStringContainsString('example.test/uploads/x.png', $clean);
		self::assertStringContainsString('/uploads/y.png', $clean);
	}

	// --- 5. Provenance control characters (S4-5) ----------------------

	public function testProvenanceControlCharSegments(): void
	{
		foreach ([
			"https://example.test/wp-includes\t/blocks/x.js",
			"https://example.test/wp-includes\n/blocks/x.js",
			"https://example.test/wp-includes\0/blocks/x.js",
			'https://example.test/wp-includes%09/blocks/x.js',
			'https://example.test/wp-includes%00/blocks/x.js',
			'https://example.test/wp-includes/blocks%09/x.js',
			'https://example.test/wp-includes/blocks;/x.js',
			'https://example.test/wp-includes/blocks;jsessionid=1/x.js',
			'https://example.test/wp-includes/blocks%3b/x.js',
		] as $src) {
			self::assertTrue(
				Enqueue::hasBlockProvenance($src),
				'provenance: ' . bin2hex($src)
			);
		}
		// Gateway nesting the same sequence under its own folder
		// still is not provenance.
		self::assertFalse(Enqueue::hasBlockProvenance(
			"https://example.test/wp-content/plugins/gateway/wp-includes\t/blocks/x.js"
		));
	}

	// --- 6. User/comment meta matrix (S4-6) ---------------------------

	public function testUserCommentMetaImageGuards(): void
	{
		foreach (['user', 'comment'] as $type) {
			$add = $GLOBALS['jaam_test_hooks']['add_' . $type . '_metadata'][0];
			$update = $GLOBALS['jaam_test_hooks']['update_' . $type . '_metadata'][0];
			$byMid = $GLOBALS['jaam_test_hooks']['update_' . $type . '_metadata_by_mid'][0];
			foreach (['thumbnail_id', '_thumbnail_id', 'avatar_id',
				'_Thumbnail_ID', 'thumbnail_id '] as $key) {
				self::assertFalse($add(null, 5, $key, 40, true), "$type add $key");
				self::assertFalse($update(null, 5, $key, 40, null), "$type update $key");
				self::assertNull($update(null, 5, $key, 43, null), "$type raster $key");
			}
			// by_mid with the row key resolved from the meta row.
			$GLOBALS['jaam_b_meta_rows'] = [$type => [77 => 'thumbnail_id']];
			self::assertFalse($byMid(null, 77, 40, false), "$type by_mid resolved");
			self::assertNull($byMid(null, 77, 43, false), "$type by_mid raster");
			// by_mid explicit rename target.
			self::assertFalse($byMid(null, 77, 40, 'avatar_id'), "$type by_mid rename");
			// Non-image meta untouched.
			self::assertNull($update(null, 5, 'nickname', 40, null), "$type other meta");
		}
	}

	// --- 7. Woo templates + child override (WP-woo #2/#11) ------------

	public function testWooTemplatesStandardHooksAndVersions(): void
	{
		$theme = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
		$archive = (string) file_get_contents($theme . '/woocommerce/archive-product.php');
		$single = (string) file_get_contents($theme . '/woocommerce/single-product.php');

		self::assertStringContainsString('@version 8.6.0', $archive);
		self::assertStringContainsString('@version 1.6.4', $single);

		$order = static function (string $code, array $hooks): array {
			$positions = [];
			foreach ($hooks as $hook) {
				$positions[$hook] = strpos($code, "do_action('" . $hook . "')");
			}
			return $positions;
		};
		$archiveHooks = $order($archive, [
			'woocommerce_before_main_content',
			'woocommerce_shop_loop_header',
			'woocommerce_before_shop_loop',
			'woocommerce_after_shop_loop',
			'woocommerce_after_main_content',
			'woocommerce_sidebar',
		]);
		foreach ($archiveHooks as $hook => $position) {
			self::assertNotFalse($position, 'archive fires ' . $hook);
		}
		$sorted = array_values($archiveHooks);
		$expected = $sorted;
		sort($expected);
		self::assertSame($expected, $sorted, 'archive hook order matches Woo default');

		$singleHooks = $order($single, [
			'woocommerce_before_main_content',
			'woocommerce_after_main_content',
			'woocommerce_sidebar',
		]);
		foreach ($singleHooks as $hook => $position) {
			self::assertNotFalse($position, 'single fires ' . $hook);
		}
		$sorted = array_values($singleHooks);
		$expected = $sorted;
		sort($expected);
		self::assertSame($expected, $sorted, 'single hook order matches Woo default');

		// No duplicate direct breadcrumb/title: hooks own them now.
		self::assertStringNotContainsString('woocommerce_breadcrumb()', $archive);
		self::assertStringNotContainsString('woocommerce_breadcrumb()', $single);
		self::assertStringNotContainsString('woocommerce_page_title()', $archive);

		// Wrapper removal is registered on init.
		WooCompat::register();
		self::assertNotEmpty($GLOBALS['jaam_a_hooks']['init'] ?? []);
		WooCompat::remove_default_wrappers();
		$removed = array_map(
			static fn(array $r): string => $r[0] . ':' . $r[1],
			$GLOBALS['jaam_a_removed']
		);
		self::assertContains(
			'woocommerce_before_main_content:woocommerce_output_content_wrapper',
			$removed
		);
		self::assertContains(
			'woocommerce_after_main_content:woocommerce_output_content_wrapper_end',
			$removed
		);
	}

	public function testChildThemeWooClassicOverride(): void
	{
		// Subprocess: defining a WooCommerce stub class here would
		// flip woo_active() for every later suite in this process.
		$child = $this->dir . '/woo-classic.php';
		file_put_contents($child, '<?php // child override');
		$root = dirname(__DIR__, 2);
		$script = $this->dir . '/probe.php';
		file_put_contents($script, '<?php
			class WooCommerce {}
			$GLOBALS["jaam_a_route"] = ["is_cart" => true];
			$GLOBALS["jaam_test_locate_template"] = ["woo-classic.php" => '
			. var_export($child, true) . '];
			require ' . var_export($root . '/tests/php/wp-stubs.php', true) . ';
			require ' . var_export($root . '/tests/php/FixRound1ATest.php', true) . ';
		');
		// FixRound1ATest would run PHPUnit classes; instead inline
		// the few stubs WooCompat needs.
		file_put_contents($script, '<?php
			class WooCommerce {}
			function is_cart(): bool { return true; }
			function is_checkout(): bool { return false; }
			function add_filter(...$a): bool { return true; }
			function add_action(...$a): bool { return true; }
			function apply_filters($t, $v) { return $v; }
			function get_template_directory(): string { return '
			. var_export($root . '/wp-content/themes/jaamstore', true) . '; }
			function locate_template($names): string {
				return ' . var_export($child, true) . ';
			}
			require ' . var_export(
				$root . '/wp-content/themes/jaamstore/inc/Bootstrap.php', true
			) . ';
			require ' . var_export(
				$root . '/wp-content/themes/jaamstore/inc/Setup/WooCompat.php', true
			) . ';
			echo \\JaamStore\\Setup\\WooCompat::template_include("/fallback.php");
		');
		$output = (string) shell_exec(
			escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)
		);
		self::assertSame($child, $output, 'child woo-classic.php override served');
	}

	// --- 8. Sidebar render, woo-off contact, labels (M1/M2/M3) --------

	public function testWidgetAreaRendersWhenAssigned(): void
	{
		$GLOBALS['jaam_test_active_sidebars'] = [
			'jaamstore-widgets' => '<section class="widget">ابزارک آزمایشی</section>',
		];
		ob_start();
		get_template_part('template-parts/ui/widget-area');
		$html = (string) ob_get_clean();
		self::assertStringContainsString('ابزارک آزمایشی', $html);
		self::assertStringContainsString('widget-area', $html);

		$GLOBALS['jaam_test_active_sidebars'] = [];
		ob_start();
		get_template_part('template-parts/ui/widget-area');
		self::assertSame('', trim((string) ob_get_clean()), 'empty area prints nothing');

		// Every front shell renders it; shop/single via the hook.
		$theme = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
		foreach (['index.php', 'woo-classic.php', 'sidebar-shop.php'] as $shell) {
			self::assertStringContainsString(
				'template-parts/ui/widget-area',
				(string) file_get_contents($theme . '/' . $shell),
				$shell . ' renders widget area'
			);
		}
		// Admin description names the real placement.
		ThemeSetup::register_sidebar();
		$sidebar = $GLOBALS['jaam_test_sidebars'][0] ?? [];
		self::assertSame('jaamstore-widgets', $sidebar['id'] ?? null);
		self::assertStringContainsString('پایین محتوای اصلی', $sidebar['description'] ?? '');
	}

	public function testWooOffCartCheckoutContactPath(): void
	{
		foreach (['render_cart', 'render_checkout'] as $method) {
			ob_start();
			WooCompat::$method();
			$html = (string) ob_get_clean();
			self::assertStringContainsString('موقتاً در دسترس نیست', $html, $method);
			self::assertStringContainsString('با فروشگاه تماس بگیرید', $html, $method);
			self::assertStringContainsString('بازگشت به صفحه اصلی', $html, $method);
			self::assertStringNotContainsString('بازگشت به فروشگاه', $html, $method);
		}
		// Routing (integration): woo-off cart/checkout pages are
		// identified by the recorded Woo page IDs so template_include
		// actually serves woo-classic.php (live-proven unreachable
		// before); other pages stay on their own template.
		$GLOBALS['jaam_test_options'] = [
			'woocommerce_cart_page_id' => 6,
			'woocommerce_checkout_page_id' => 7,
		];
		$GLOBALS['jaam_test_queried_id'] = 6;
		self::assertTrue(WooCompat::is_classic_route(), 'woo-off cart page');
		self::assertTrue(WooCompat::is_cart_route(), 'woo-off cart route');
		self::assertStringEndsWith(
			'woo-classic.php', WooCompat::template_include('index.php')
		);
		$GLOBALS['jaam_test_queried_id'] = 7;
		self::assertTrue(WooCompat::is_classic_route(), 'woo-off checkout page');
		self::assertFalse(WooCompat::is_cart_route(), 'checkout is not cart');
		$GLOBALS['jaam_test_queried_id'] = 99;
		self::assertFalse(WooCompat::is_classic_route(), 'other page untouched');
		self::assertSame('index.php', WooCompat::template_include('index.php'));
		$GLOBALS['jaam_test_queried_id'] = 0;
		$GLOBALS['jaam_test_options'] = [];
		// Panel contact text replaces the generic wording.
		$GLOBALS['jaam_a_filters'] = [
			'jaamstore_order_contact_text' => 'برای سفارش با شماره فروشگاه تماس بگیرید.',
		];
		ob_start();
		WooCompat::render_cart();
		$html = (string) ob_get_clean();
		self::assertStringContainsString('شماره فروشگاه', $html);
	}

	public function testGatedServiceLabelValidationAndCounting(): void
	{
		$noop = static function (): void {
		};
		Bootstrap::register_core_dependent_service('r4-unknown-one', $noop);
		Bootstrap::register_core_dependent_service('r4-unknown-two', $noop);
		Bootstrap::register_core_dependent_service(
			'r4-english-label', $noop, 'English Service'
		);
		Bootstrap::register_core_dependent_service(
			'r4-persian-label', $noop, 'خدمت فارسی دور چهار'
		);
		$labels = Bootstrap::gated_service_labels();
		self::assertContains('خدمت فارسی دور چهار', $labels);
		self::assertNotContains('English Service', $labels);
		self::assertNotContains('r4-unknown-one', $labels);
		// Unknown services are counted, not collapsed to one
		// ambiguous generic label (prior suites may add more).
		self::assertNotContains('یک سرویس جم استور', $labels);
		$counted = array_filter(
			$labels,
			static fn(string $l): bool => (bool) preg_match('/^[۰-۹]+ سرویس جم استور$/u', $l)
		);
		self::assertNotEmpty($counted, 'unknown services counted in Persian');
	}

	// --- 9. Handle injectivity + unified JS pool ----------------------

	public function testHandleBoundaryInjectivity(): void
	{
		self::assertNotSame(
			Enqueue::handleForPath('a-/b.js'),
			Enqueue::handleForPath('a/-b.js')
		);
		self::assertSame(
			'jaamstore-assets-sjs-sui-smodal',
			Enqueue::handleForPath('assets/js/ui/modal.js')
		);
		// Brute force: every path of 1-3 segments over a hostile
		// alphabet (edge dashes, dots, escape letters, digits,
		// empty segment) encodes distinctly.
		$alphabet = ['', '-', 'a', 'b', 'd', 'u', 'x', '0', '.', '-a', 'a-',
			'--', '-d', 'a.b', 'A', '+', 'a-b'];
		$seen = [];
		$paths = $alphabet;
		foreach ($alphabet as $one) {
			foreach ($alphabet as $two) {
				$paths[] = $one . '/' . $two;
				foreach ($alphabet as $three) {
					$paths[] = $one . '/' . $two . '/' . $three;
				}
			}
		}
		foreach ($paths as $path) {
			$handle = Enqueue::handleForPath($path . '.js');
			if (isset($seen[$handle])) {
				self::fail(
					'handle collision: ' . $seen[$handle] . ' vs ' . $path
					. ' -> ' . $handle
				);
			}
			$seen[$handle] = $path;
		}
		self::assertCount(count($paths), $seen);
	}

	public function testUnifiedJsBudgetPoolAndTransientWriteOnChange(): void
	{
		$theme = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
		// Import graph of the default entry.
		$graph = Enqueue::jsImportGraph('assets/js/main.js');
		sort($graph);
		// Phase-4 graph: header search + megamenu + mobile nav join
		// the phase-1 primitives (integration E).
		// Static graph only (phase-6 integration): dynamic
		// chunks (store/tray/header-search/megamenu) are
		// deferred, not first-load JS under README §7 caps.
		// Phase-6 fix round 2 (item 8): modal is intent-lazy
		// too, so it left the static graph and MODULE_PRELOAD.
		self::assertSame([
			'assets/js/main.js',
			'assets/js/navigation.js',
			'assets/js/timings.js',
			'assets/js/ui/bars.js',
			'assets/js/ui/toast.js',
		], $graph);

		// front() charges entry+graph; modulePreload() charges the
		// same pool (preloads already in the graph charge once, a
		// new preload file adds its bytes).
		$GLOBALS['jaam_a_route'] = ['is_page' => true];
		Enqueue::front();
		$pool = new ReflectionProperty(Enqueue::class, 'jsBudgetPool');
		$state = $pool->getValue();
		$graphBytes = 0;
		foreach ($graph as $relative) {
			$graphBytes += Enqueue::gzipBytes($theme . '/' . $relative);
		}
		self::assertSame($graphBytes, $state['content']['used'] ?? null);

		$GLOBALS['jaam_a_filters'] = [
			'jaamstore_module_preloads' => [
				'assets/js/ui/toast.js',      // already counted
				'assets/js/tinymce-table.js', // new charge
			],
		];
		ob_start();
		Enqueue::modulePreload();
		ob_end_clean();
		$state = $pool->getValue();
		self::assertSame(
			$graphBytes + Enqueue::gzipBytes($theme . '/assets/js/tinymce-table.js'),
			$state['content']['used'] ?? null,
			'entry + graph + preload share one pool'
		);

		// Pool near the cap: a further preload and a further entry
		// are refused with a report (seeded pool: current theme JS
		// alone cannot reach the route cap).
		$cap = Enqueue::scriptBudgetForRoute('content');
		$pool->setValue(null, [
			'content' => ['used' => $cap - 10, 'counted' => []],
		]);
		// tinymce-table.js is outside the main import graph, so
		// the over-cap entry charge does not count it first.
		$GLOBALS['jaam_a_filters'] = [
			'jaamstore_module_preloads' => ['assets/js/tinymce-table.js'],
		];
		ob_start();
		Enqueue::modulePreload();
		$preloads = (string) ob_get_clean();
		self::assertStringNotContainsString('tinymce-table.js', $preloads);
		$drops = $GLOBALS['jaam_test_transients']['jaamstore_budget_drops'] ?? [];
		self::assertContains(
			'js-preload', array_column(array_values($drops), 'kind')
		);

		$GLOBALS['jaam_test_enqueued_scripts'] = [];
		$GLOBALS['jaam_a_filters'] = [
			'jaamstore_front_scripts' => [
				['handle' => 'jaam-over', 'path' => 'assets/js/ui/toast.js'],
			],
		];
		Enqueue::front();
		self::assertArrayNotHasKey(
			'jaam-over', $GLOBALS['jaam_test_enqueued_scripts'],
			'entry refused when the shared pool is full'
		);

		// Transient writes only on change: same report twice, one
		// write; changed record, one more.
		$GLOBALS['jaam_test_transients'] = [];
		$GLOBALS['jaam_test_transient_writes'] = 0;
		$report = new ReflectionMethod(Enqueue::class, 'reportBudgetExceeded');
		$report->invoke(null, 'content', 'assets/js/x.js', 99999, $cap, 'js');
		$report->invoke(null, 'content', 'assets/js/x.js', 99999, $cap, 'js');
		self::assertSame(1, $GLOBALS['jaam_test_transient_writes']);
		$report->invoke(null, 'content', 'assets/js/x.js', 88888, $cap, 'js');
		self::assertSame(2, $GLOBALS['jaam_test_transient_writes']);

		// Stale-record cleanup (integration): a recorded drop whose
		// cause is fixed disappears on the next in-budget request
		// instead of warning until transient expiry; unrelated
		// records survive, and an emptied set deletes the transient.
		$bundle = Enqueue::bundlePath('content');
		$GLOBALS['jaam_test_transients'] = [
			'jaamstore_budget_drops' => [
				'css:content:' . $bundle => [
					'route' => 'content', 'path' => $bundle,
					'gzip' => 99999, 'cap' => 1, 'kind' => 'css',
				],
				'js:content:assets/js/x.js' => [
					'route' => 'content', 'path' => 'assets/js/x.js',
					'gzip' => 88888, 'cap' => $cap, 'kind' => 'js',
				],
			],
		];
		$GLOBALS['jaam_a_filters'] = [];
		$GLOBALS['jaam_a_route'] = ['is_page' => true];
		Enqueue::resetJsBudgetPool();
		Enqueue::front();
		$drops = $GLOBALS['jaam_test_transients']['jaamstore_budget_drops'] ?? [];
		self::assertArrayNotHasKey(
			'css:content:' . $bundle, $drops,
			'in-budget bundle clears its stale budget record'
		);
		self::assertArrayHasKey(
			'js:content:assets/js/x.js', $drops,
			'unrelated stale record is not swept away'
		);
		$clear = new ReflectionMethod(Enqueue::class, 'clearBudgetRecord');
		$clear->invoke(null, 'content', 'assets/js/x.js', 'js');
		self::assertArrayNotHasKey(
			'jaamstore_budget_drops', $GLOBALS['jaam_test_transients'],
			'emptied record set deletes the transient'
		);
	}
}
