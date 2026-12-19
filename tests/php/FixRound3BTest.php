<?php
declare(strict_types=1);

use JaamStore\Bootstrap;
use JaamStore\Setup\ClassicMode;
use JaamStore\Setup\Enqueue;
use JaamStore\Setup\ThemeSetup;
use JaamStore\Setup\WooCompat;
use JaamStore\UI\Icons;
use JaamStore\UI\SlotHtml;
use JaamStoreCore\Media\SvgSanitizer;
use JaamStoreCore\Media\SvgUploadGate;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Media/SvgSanitizer.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Support/ErrorMessages.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Media/SvgUploadGate.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/Icons.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/SlotHtml.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Setup/Enqueue.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Setup/ClassicMode.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Setup/ThemeSetup.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Bootstrap.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Setup/WooCompat.php';

/**
 * Fix round 3, agent B (security/Enqueue/PHP): adversarial cells for
 * audit-round-3 security S3-1..S3-7, architect #1/#2/#4/#5/#6,
 * WP-woo #1/#5/#9/#10/#11, merchant N1/N2, SEO-perf budget guard.
 * Each test names the bypass it locks shut.
 */
final class FixRound3BTest extends TestCase
{
	private const SELLER = ['jaam_upload_logo_svg', 'jaam_manage_storefront', 'upload_files'];
	private const ADMIN  = ['manage_options', 'upload_files'];
	private const VALID  = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="80" viewBox="0 0 120 80">'
		. '<rect width="120" height="80" fill="#FFD510"/></svg>';

	private string $dir;

	protected function setUp(): void
	{
		$this->dir = sys_get_temp_dir() . '/jaam-b3-' . bin2hex(random_bytes(4));
		mkdir($this->dir, 0777, true);
		$GLOBALS['jaam_test_hooks'] = [];
		$GLOBALS['jaam_a_hooks'] = [];
		$GLOBALS['jaam_a_filters'] = [];
		$GLOBALS['jaam_a_caps'] = [];
		$GLOBALS['jaam_a_route'] = [];
		$GLOBALS['jaam_a_did_action'] = [];
		$GLOBALS['jaam_b_user_id'] = 0;
		$GLOBALS['jaam_b_block_handles'] = [];
		$GLOBALS['jaam_test_template'] = 'jaamstore';
		$GLOBALS['jaam_test_attached_files'] = [];
		$GLOBALS['jaam_test_post_meta'] = [];
		$GLOBALS['jaam_test_posts'] = [];
		$GLOBALS['jaam_test_transients'] = [];
		$GLOBALS['jaam_test_enqueued_styles'] = [];
		$GLOBALS['jaam_test_enqueued_scripts'] = [];
		$GLOBALS['jaam_test_sidebars'] = [];
		// 40 = SVG, 43 = raster.
		$GLOBALS['jaam_test_mimes'] = [40 => 'image/svg+xml', 43 => 'image/png'];
		unset(
			$GLOBALS['jaam_test_page_template'],
			$GLOBALS['jaam_test_uploads_dir'],
			$GLOBALS['jaam_test_includes_url'],
			$GLOBALS['jaam_test_plugins_url'],
			$GLOBALS['jaam_test_content_url'],
			$GLOBALS['jaam_test_shop_permalink'],
			$GLOBALS['wp_scripts'],
			$GLOBALS['wp_styles']
		);
	}

	protected function tearDown(): void
	{
		$GLOBALS['jaam_a_filters'] = [];
		$GLOBALS['jaam_a_route'] = [];
		$GLOBALS['jaam_a_caps'] = [];
		unset(
			$GLOBALS['jaam_test_page_template'],
			$GLOBALS['jaam_test_uploads_dir'],
			$GLOBALS['jaam_test_includes_url'],
			$GLOBALS['jaam_test_plugins_url'],
			$GLOBALS['jaam_test_content_url'],
			$GLOBALS['wp_scripts'],
			$GLOBALS['wp_styles']
		);
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($iterator as $file) {
			if ($file->isLink() || $file->isFile()) {
				unlink($file->getPathname());
			} elseif ($file->isDir()) {
				rmdir($file->getPathname());
			}
		}
		rmdir($this->dir);
	}

	// --- S3-1: meta key identity vs collation -------------------------

	public function testMetaKeyCaseAndWhitespaceVariantsBlocked(): void
	{
		SvgUploadGate::register();
		$post = $GLOBALS['jaam_test_hooks']['update_post_metadata'][0];
		$addPost = $GLOBALS['jaam_test_hooks']['add_post_metadata'][0];
		$term = $GLOBALS['jaam_test_hooks']['update_term_metadata'][0];
		$byMid = $GLOBALS['jaam_test_hooks']['update_post_metadata_by_mid'][0];

		// Live-proven collation bypasses: case and trailing space.
		foreach (['_Thumbnail_ID', '_thumbnail_id ', ' _THUMBNAIL_ID', "_thumbnail_id\t"] as $key) {
			self::assertFalse($post(null, 7, $key, 40, null), $key);
			self::assertFalse($addPost(null, 7, $key, '40', true), $key);
			self::assertNull($post(null, 7, $key, 43, null), $key . ' raster passes');
		}
		self::assertFalse($post(null, 7, '_Product_Image_Gallery', '43,40', null));
		self::assertFalse($post(null, 7, '_product_image_gallery ', '40', null));
		foreach (['Thumbnail_ID', 'thumbnail_id ', 'THUMBNAIL_ID'] as $key) {
			self::assertFalse($term(null, 7, $key, 40, null), $key);
			self::assertNull($term(null, 7, $key, 43, null), $key . ' raster passes');
		}
		// by_mid rename target and resolved row key, both normalised.
		self::assertFalse($byMid(null, 99, 40, '_Thumbnail_ID'));
		$GLOBALS['jaam_b_meta_rows'] = ['post' => [99 => '_Thumbnail_ID ']];
		self::assertFalse($byMid(null, 99, 40, false));
		$GLOBALS['jaam_b_meta_rows'] = [];
		// Non-image keys stay untouched whatever their case.
		self::assertNull($post(null, 7, '_Price', 40, null));
		// Accent/width-insensitive collation spellings fold too.
		self::assertFalse($post(null, 7, '_thumbnaíl_id', 40, null));
		self::assertFalse($term(null, 7, '_thumbnail_id', 40, null));
		// Term gallery key (live integration r3: term guard lacked it).
		self::assertFalse($term(null, 7, '_Product_Image_Gallery', 40, null));
		self::assertFalse($term(null, 7, '_product_image_gallery ', '43,40', null));
		self::assertNull($term(null, 7, '_Product_Image_Gallery', 43, null));
	}

	public function testMetaValueStrictIdGrammar(): void
	{
		SvgUploadGate::register();
		$post = $GLOBALS['jaam_test_hooks']['update_post_metadata'][0];

		// '40abc' was cast to 40 downstream and landed the SVG live;
		// every non-pure-id shape is refused on an image key.
		foreach (['40abc', '43abc', 40.9, 43.0, '+40', '+43', true, -40,
			'40.0', '4e1', '9999999999999999999', new stdClass()] as $bad) {
			self::assertFalse(
				$post(null, 7, '_thumbnail_id', $bad, null),
				'refused: ' . var_export($bad, true)
			);
		}
		self::assertFalse($post(null, 7, '_product_image_gallery', '43,40abc', null));
		self::assertFalse($post(null, 7, '_thumbnail_id', ['43', ['40abc']], null));
		// Pure ids and clearing values pass (raster verified).
		foreach ([43, '43', ' 43 ', '043', 0, '0', '', null, false, []] as $good) {
			self::assertNull(
				$post(null, 7, '_thumbnail_id', $good, null),
				'allowed: ' . var_export($good, true)
			);
		}
		self::assertNull($post(null, 7, '_product_image_gallery', '43, 43', null));
		self::assertNull($post(null, 7, '_product_image_gallery', '', null));
	}

	public function testAttachmentIdentityIgnoresFakeAndEmptyMime(): void
	{
		SvgUploadGate::register();
		$post = $GLOBALS['jaam_test_hooks']['update_post_metadata'][0];

		// Fake raster mime and empty mime on a .svg file (live 41/42).
		$GLOBALS['jaam_test_mimes'][41] = 'image/png';
		$GLOBALS['jaam_test_attached_files'][41] = '/var/www/uploads/logo.svg';
		$GLOBALS['jaam_test_mimes'][42] = '';
		$GLOBALS['jaam_test_attached_files'][42] = '/var/www/uploads/logo2.SVG';
		self::assertFalse($post(null, 7, '_thumbnail_id', 41, null), 'fake mime .svg');
		self::assertFalse($post(null, 7, '_thumbnail_id', 42, null), 'empty mime .svg');

		// SVG document hiding behind a raster name+mime on disk.
		$disguised = $this->dir . '/photo.png';
		file_put_contents($disguised, self::VALID);
		$GLOBALS['jaam_test_mimes'][44] = 'image/png';
		$GLOBALS['jaam_test_attached_files'][44] = $disguised;
		self::assertFalse($post(null, 7, '_thumbnail_id', 44, null), 'svg content, png name');

		// Raster file with empty mime is verified by magic bytes
		// (fix round 4, S4-2: extension alone no longer verifies;
		// a known path with a missing file is unknown, asserted in
		// FixRound4ATest).
		$jpeg = $this->dir . '/photo.jpg';
		file_put_contents($jpeg, "\xFF\xD8\xFF\xE0" . str_repeat("\0", 64));
		$GLOBALS['jaam_test_mimes'][45] = '';
		$GLOBALS['jaam_test_attached_files'][45] = $jpeg;
		self::assertNull($post(null, 7, '_thumbnail_id', 45, null));

		// No file evidence + empty/unknown mime: fail closed.
		$GLOBALS['jaam_test_mimes'][46] = '';
		self::assertFalse($post(null, 7, '_thumbnail_id', 46, null), 'unknown identity');
		$GLOBALS['jaam_test_mimes'][47] = 'application/octet-stream';
		self::assertFalse($post(null, 7, '_thumbnail_id', 47, null), 'unknown mime');

		// Guid evidence when no attached file is reachable.
		$GLOBALS['jaam_test_mimes'][48] = 'image/png';
		$GLOBALS['jaam_test_posts'][48] = (object) [
			'guid' => 'https://example.test/wp-content/uploads/brand.svg',
		];
		self::assertFalse($post(null, 7, '_thumbnail_id', 48, null), 'guid .svg');

		// Selection: caller-claimed raster mime cannot bless an SVG
		// or unknown attachment; own logo still re-selectable.
		self::assertFalse(SvgUploadGate::authorize_selection(
			'product-image', 'image/png', 41, 41, self::ADMIN
		));
		self::assertFalse(SvgUploadGate::authorize_selection(
			'product-image', 'image/png', 46, 41, self::ADMIN
		));
		self::assertTrue(SvgUploadGate::authorize_selection(
			'logo-field', 'image/png', 41, 41, self::SELLER
		));
		self::assertTrue(SvgUploadGate::authorize_selection(
			'product-image', 'image/svg+xml', 43, 41, self::ADMIN
		), 'verified raster passes whatever the caller claims');
	}

	// --- S3-2: pipe mime keys + option/theme_mod guards ---------------

	public function testPipeMimeKeysAndOptionGuards(): void
	{
		$mimes = SvgUploadGate::strip_svg_mimes([
			'svg|png' => 'image/png',
			'png|svgz' => 'image/png',
			' svg | png ' => 'image/png',
			'jpg|jpeg' => 'image/jpeg',
			'png' => 'image/png',
		]);
		self::assertSame(
			['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png'],
			$mimes
		);

		SvgUploadGate::register();
		foreach (['pre_update_option', 'theme_mod_custom_logo',
			'theme_mod_header_image', 'theme_mod_header_image_data'] as $hook) {
			self::assertNotEmpty($GLOBALS['jaam_test_hooks'][$hook] ?? [], $hook);
		}
		// site_icon cannot receive the SVG id; old raster survives.
		self::assertSame(43, SvgUploadGate::guard_image_option(40, 'site_icon', 43));
		self::assertSame(43, SvgUploadGate::guard_image_option(43, 'site_icon', 40));
		self::assertSame(0, SvgUploadGate::guard_image_option(0, 'site_icon', 43));
		self::assertSame(43, SvgUploadGate::guard_image_option('40abc', 'site_logo', 43));
		self::assertSame('x', SvgUploadGate::guard_image_option('x', 'blogname', 'y'));
		// theme_mods array: custom_logo/header_image revert to old.
		$mods = SvgUploadGate::guard_image_option(
			['custom_logo' => 40, 'header_image' => 'https://example.test/h.svg'],
			'theme_mods_jaamstore',
			['custom_logo' => 43, 'header_image' => 'https://example.test/h.png']
		);
		self::assertSame(43, $mods['custom_logo']);
		self::assertSame('https://example.test/h.png', $mods['header_image']);
		// theme_mod filters (set and get both judged).
		self::assertFalse(SvgUploadGate::guard_custom_logo_mod(40));
		self::assertSame(43, SvgUploadGate::guard_custom_logo_mod(43));
		self::assertSame('', SvgUploadGate::guard_header_image_mod(
			'https://example.test/wp-content/uploads/h.svg'
		));
		self::assertSame('remove-header', SvgUploadGate::guard_header_image_mod('remove-header'));
		self::assertFalse(SvgUploadGate::guard_header_image_data_mod(
			(object) ['attachment_id' => 40, 'url' => 'https://example.test/h.png']
		));
		// add_option on a missing site_icon cannot bypass either.
		// Fix round 4 (WP-woo #1): pre_add_option does not exist in
		// WordPress 7.2, so the add path is guarded on the hooks WP
		// actually fires; the full add/update sequence is modelled
		// in FixRound4ATest.
		self::assertEmpty($GLOBALS['jaam_test_hooks']['pre_add_option'] ?? []);
		self::assertNotEmpty($GLOBALS['jaam_test_hooks']['add_option'] ?? []);
		self::assertNotEmpty($GLOBALS['jaam_test_hooks']['sanitize_option_site_icon'] ?? []);
	}

	// --- S3-4: slot entity / CSS-escape narrowing ---------------------

	public function testSlotEntityAndCssEscapeBypassClosed(): void
	{
		// The stub must model real wp_kses entity preservation, or
		// this test would pass for the wrong reason (DOM decoding).
		$kses = wp_kses(
			'<input type="pass&#119;ord" name="p">',
			['input' => ['type' => true, 'name' => true]],
			['http', 'https']
		);
		self::assertStringContainsString('pass&#119;ord', $kses, 'stub preserves entities');

		foreach ([
			'<input type="passwor&#100" name="p">',
			'<input type="pass&#119;ord" name="p">',
			'<input type="pass&#x77;ord" name="p">',
			'<input type="hid&#100;en" name="h">',
			'<input type="&#112;assword" name="p">',
		] as $evil) {
			$out = SlotHtml::sanitize($evil . '<input type="text" name="ok">');
			self::assertStringNotContainsString('name="p"', $out, $evil);
			self::assertStringNotContainsString('name="h"', $out, $evil);
			self::assertStringContainsString('name="ok"', $out, $evil);
		}
		$out = SlotHtml::sanitize(
			'<a href="&#47;&#47;evil.test/x">x</a>'
			. '<img src="&#47;&#47;evil.test/x.png" alt="">'
			. '<a href="/shop/">good</a>'
		);
		self::assertStringNotContainsString('evil.test', $out);
		self::assertStringContainsString('href="/shop/"', $out);

		// CSS escapes and entity-encoded url() in paint attributes.
		foreach ([
			'fill="u\\72l(https://evil.test/x)"',
			'stroke="\\75rl(https://evil.test/x)"',
			'fill="url(&#104;ttps://evil.test/x)"',
		] as $attr) {
			$out = SlotHtml::sanitize(
				'<svg viewBox="0 0 24 24"><path d="M0 0" ' . $attr . '/></svg>'
			);
			self::assertStringNotContainsString('evil.test', $out, $attr);
		}
		$good = SlotHtml::sanitize(
			'<svg viewBox="0 0 24 24"><path d="M0 0" fill="url(#grad)"/></svg>'
		);
		self::assertStringContainsString('fill="url(#grad)"', $good);

		// Form action: entity-encoded external and wp-admin actions go.
		foreach ([
			'<form action="https&#58;//evil.test/collect"><input type="text"></form>',
			'<form action="/wp-admin/admin-post.php"><input type="text"></form>',
			'<form action="&#47;wp-admin/admin-ajax.php"><input type="text"></form>',
		] as $evil) {
			$out = SlotHtml::sanitize($evil);
			self::assertStringNotContainsString('action=', $out, $evil);
			self::assertStringNotContainsString('evil.test', $out, $evil);
		}
		// External img src dropped; same-host and relative kept.
		$out = SlotHtml::sanitize(
			'<img src="https://evil.test/track.png" alt="">'
			. '<img src="https://example.test/wp-content/uploads/p.png" alt="">'
			. '<img src="/wp-content/uploads/q.png" alt="">'
		);
		self::assertStringNotContainsString('evil.test', $out);
		self::assertStringContainsString('example.test/wp-content/uploads/p.png', $out);
		self::assertStringContainsString('/wp-content/uploads/q.png', $out);
	}

	// --- S3-3: sanitizer grammar caps ---------------------------------

	public function testSanitizerGrammarCaps(): void
	{
		$wrap = static fn(string $inner): string =>
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">'
			. $inner . '</svg>';
		$nestedScale = str_repeat('<g transform="scale(100)">', 6)
			. '<rect width="9" height="9"/>' . str_repeat('</g>', 6);
		foreach ([
			'<rect width="1e5" height="10"/>',
			'<rect width="+99999" height="10"/>',
			'<rect width=".5e4" height="10"/>',
			'<rect width="2000in" height="10"/>',
			'<rect width="2000cm" height="10"/>',
			'<rect width="2000vw" height="10"/>',
			'<rect width="2000em" height="10"/>',
			'<rect width="calc(99999px)" height="10"/>',
			'<rect width="auto" height="10"/>',
			'<use href="#x" width="1e5" height="10"/>',
			'<circle cx="5" cy="5" r="1e9"/>',
			'<text font-size="1e9">x</text>',
			'<text font-size="2000in">x</text>',
			'<text font-size="+99999">x</text>',
			'<rect width="9" height="9" stroke-width="1e9"/>',
			$nestedScale,
			'<g transform="scale(10)"><g transform="scale(10)">'
				. '<g transform="scale(10)"><rect width="9" height="9"/></g></g></g>',
			'<g transform="matrix(1,1e9,1e9,1,0,0)"><rect width="9" height="9"/></g>',
			'<g transform="translate(1e9)"><rect width="9" height="9"/></g>',
			'<g transform="skewX(89.9999)"><rect width="9" height="9"/></g>',
			'<g transform="translateX(10)"><rect width="9" height="9"/></g>',
			'<g transform="scale(200%)"><rect width="9" height="9"/></g>',
			'<filter id="f"><feGaussianBlur stdDeviation="10000"/></filter>',
			'<filter id="f"><feGaussianBlur stdDeviation="2 10000"/></filter>',
		] as $inner) {
			$result = SvgSanitizer::sanitize($wrap($inner));
			self::assertFalse($result['ok'], $inner);
		}
		// Root grammar: units converted before the cap too.
		self::assertFalse(SvgSanitizer::sanitize(
			'<svg xmlns="http://www.w3.org/2000/svg" width="2000in" viewBox="0 0 10 10"/>'
		)['ok']);
		self::assertFalse(SvgSanitizer::sanitize(
			'<svg xmlns="http://www.w3.org/2000/svg" width="1e5" viewBox="0 0 10 10"/>'
		)['ok']);
		// Legit grammar still passes: converted units, exponent,
		// relative font size, cumulative scale exactly at the cap.
		foreach ([
			'<rect width="20in" height="10"/>',       // 1920px
			'<rect width="1e2" height="10"/>',
			'<text font-size="1.5em">x</text>',
			'<g transform="scale(10)"><g transform="scale(10)">'
				. '<rect width="9" height="9"/></g></g>',
			'<filter id="f"><feGaussianBlur stdDeviation="2"/></filter>',
			'<filter id="f" x="-10%" y="-10%" width="120%" height="120%">'
				. '<feGaussianBlur stdDeviation="2"/></filter>',
			'<g transform="translate(10 20) rotate(45)"><rect width="9" height="9"/></g>',
		] as $inner) {
			$result = SvgSanitizer::sanitize($wrap($inner));
			self::assertTrue($result['ok'], $inner . ' ' . json_encode($result['errors']));
		}
		self::assertTrue(SvgSanitizer::sanitize(
			'<svg xmlns="http://www.w3.org/2000/svg" width="10in" viewBox="0 0 10 10"/>'
		)['ok']);
	}

	// --- S3-5: logo target confinement + logo_url encoding ------------

	public function testLogoTargetConfinedUnderUploads(): void
	{
		$uploads = $this->dir . '/uploads';
		$outside = $this->dir . '/outside';
		mkdir($uploads . '/jaamstore', 0777, true);
		mkdir($outside, 0777, true);
		$GLOBALS['jaam_test_uploads_dir'] = $uploads;

		$tmp = $this->dir . '/upload.tmp';
		file_put_contents($tmp, self::VALID);
		$file = ['name' => 'logo.svg', 'type' => 'image/svg+xml',
			'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK,
			'size' => strlen(self::VALID)];
		$reader = static fn(string $path) => file_get_contents($path);

		$ok = SvgUploadGate::handle_logo_upload(
			$file, self::ADMIN, $uploads . '/jaamstore/logo.svg', $reader, true
		);
		self::assertTrue($ok['ok'], json_encode($ok));

		// Traversal outside uploads is refused and writes nothing.
		$escape = SvgUploadGate::handle_logo_upload(
			$file, self::ADMIN, $uploads . '/../outside/escape.svg', $reader, true
		);
		self::assertFalse($escape['ok']);
		self::assertFileDoesNotExist($outside . '/escape.svg');

		// Symlinked parent escaping uploads is refused.
		symlink($outside, $uploads . '/link');
		$linked = SvgUploadGate::handle_logo_upload(
			$file, self::ADMIN, $uploads . '/link/escape.svg', $reader, true
		);
		self::assertFalse($linked['ok']);
		self::assertFileDoesNotExist($outside . '/escape.svg');

		// Existing target symlink to outside is refused.
		file_put_contents($outside . '/existing.svg', 'PREVIOUS');
		symlink($outside . '/existing.svg', $uploads . '/logo-link.svg');
		$targetLink = SvgUploadGate::handle_logo_upload(
			$file, self::ADMIN, $uploads . '/logo-link.svg', $reader, true
		);
		self::assertFalse($targetLink['ok']);
		self::assertSame('PREVIOUS', file_get_contents($outside . '/existing.svg'));
	}

	public function testLogoUrlEncodingVariants(): void
	{
		$home = 'https://example.test/';
		foreach ([
			'/wp-content/uploads/logo.svg%00.png',
			'/wp-content/uploads/%252e%252e/wp-admin/x.svg',
			'/wp-content/uploads/logo.svg;.png',
			'/wp-content/uploads/%2e%2e/wp-admin/x.svg',
			'/wp-content/uploads/../wp-admin/x.svg',
		] as $evil) {
			$html = Icons::brand(['home_url' => $home, 'logo_url' => $evil, 'name' => 'جم']);
			self::assertStringNotContainsString('<img', $html, $evil);
		}
		// Case-variant and slash-less relative uploads paths are the
		// same stored logo (availability edge).
		foreach ([
			'/WP-CONTENT/UPLOADS/logo.svg',
			'wp-content/uploads/logo.svg',
			'uploads/logo.svg',
		] as $good) {
			$html = Icons::brand(['home_url' => $home, 'logo_url' => $good, 'name' => 'جم']);
			self::assertStringContainsString('<img', $html, $good);
			self::assertStringContainsString($good, $html, $good);
		}
	}

	// --- S3-6 / architect / WP-woo: Enqueue ---------------------------

	public function testProvenanceNestedDotAndCustomContentDir(): void
	{
		// Gateway nesting a full block sequence under its own folder
		// survives; it is not Woo/core provenance.
		self::assertFalse(Enqueue::isBlockAsset('gw',
			'https://example.test/wp-content/plugins/gateway/wp-content/plugins/woocommerce/assets/client/blocks/gw.js'));
		self::assertFalse(Enqueue::isBlockAsset('gw',
			'https://example.test/gateway/wp-includes/blocks/gw.js'));
		// Dot/double-slash/encoded/uppercase escapes are stripped.
		foreach ([
			'https://example.test/wp-includes/./blocks/x.js',
			'https://example.test/wp-includes//blocks/x.js',
			'https://example.test/wp-includes/%2e/blocks/x.js',
			'https://example.test/WP-INCLUDES/BLOCKS/x.js',
			'https://example.test/wp-content/plugins/woocommerce/assets/client/./blocks/x.js',
			'https://example.test/wp-includes/css/dist/block-library/style.css',
		] as $block) {
			self::assertTrue(Enqueue::isBlockAsset('unknown-handle', $block), $block);
		}
		// Custom content/plugin dir: roots derive from plugins_url().
		$GLOBALS['jaam_test_plugins_url'] = 'https://example.test/assets/plugins/';
		$GLOBALS['jaam_test_includes_url'] = 'https://example.test/core/wp-includes/';
		self::assertTrue(Enqueue::isBlockAsset('wc-block-x',
			'https://example.test/assets/plugins/woocommerce/assets/client/blocks/x.js'));
		self::assertTrue(Enqueue::isBlockAsset('wp-block-x',
			'https://example.test/core/wp-includes/blocks/x.js'));
		// The stock path is no longer a root on this install.
		self::assertFalse(Enqueue::isBlockAsset('gw',
			'https://example.test/wp-content/plugins/woocommerce/assets/client/blocks/gw.js'));
		$kept = Enqueue::strip_block_resource_hints([
			'https://example.test/assets/plugins/woocommerce/assets/client/blocks/data.js',
			'https://example.test/assets/plugins/gateway/wp-content/plugins/woocommerce/assets/client/blocks/gw.js',
		], 'prefetch');
		self::assertCount(1, $kept);
		self::assertStringContainsString('gateway', $kept[0]);
	}

	public function testHandleInjectivity(): void
	{
		$pairs = [
			['assets/a.b/c.js', 'assets/a/b.c.js'],
			['assets/a.b/c.js', 'assets/a/b-c.js'],
			['assets/a/b.c.js', 'assets/a/b-c.js'],
			['assets/a+b/c.js', 'assets/ab/c.js'],
			['assets/A.js', 'assets/a.js'],
			['assets/a.min.js', 'assets/a-min.js'],
			['assets/a/b-c.js', 'assets/a-b/c.js'],
		];
		foreach ($pairs as [$one, $two]) {
			self::assertNotSame(
				Enqueue::handleForPath($one),
				Enqueue::handleForPath($two),
				$one . ' vs ' . $two
			);
		}
		// Handles stay readable with the '-s' segment separator
		// (fix round 4, architect #4: '-' join collided at edges).
		self::assertSame(
			'jaamstore-assets-sjs-sui-smodal',
			Enqueue::handleForPath('assets/js/ui/modal.js')
		);
		self::assertSame(
			'jaamstore-assets-sa-sb--c',
			Enqueue::handleForPath('assets/a/b-c.js')
		);
	}

	public function testUnknownBlockDepDroppedByRegisteredSrc(): void
	{
		$GLOBALS['wp_scripts'] = (object) ['registered' => [
			'mystery-block-dep' => (object) [
				'src' => 'https://example.test/wp-content/plugins/woocommerce/assets/client/blocks/dep.js',
			],
			'gateway-dep' => (object) [
				'src' => 'https://example.test/wp-content/plugins/my-gateway/dep.js',
			],
		]];
		$entry = Enqueue::validateAssetEntry(
			['handle' => 'route-x', 'path' => 'assets/js/x.js',
				'deps' => ['jquery', 'mystery-block-dep', 'gateway-dep']],
			'js'
		);
		self::assertSame(['jquery', 'gateway-dep'], $entry['deps']);
	}

	public function testDetectRouteGoverningTemplateNames(): void
	{
		$cases = [
			'page-templates/template-daily-price.php' => 'shop',
			'page-templates/template-categories.php' => 'shop',
			'page-templates/template-compare.php' => 'compare',
			'page-templates/template-tracing.php' => 'orders',
		];
		foreach ($cases as $template => $route) {
			$GLOBALS['jaam_test_page_template'] = $template;
			self::assertSame($route, Enqueue::detectRoute(), $template);
		}
		// Dead names from before the fix no longer claim a route.
		$GLOBALS['jaam_a_route'] = ['is_page' => true];
		foreach (['template-price-list.php', 'template-all-categories.php',
			'template-order-tracking.php'] as $dead) {
			$GLOBALS['jaam_test_page_template'] = $dead;
			self::assertSame('content', Enqueue::detectRoute(), $dead);
		}
		// The constant matches the stored _wp_page_template slugs
		// (page-templates/ prefix; phase-5 E live probe proved the
		// bare file name never matches is_page_template()).
		self::assertSame(
			['page-templates/template-daily-price.php', 'page-templates/template-categories.php'],
			Enqueue::ROUTE_PAGE_TEMPLATES['shop']
		);
	}

	public function testBudgetManifestObservabilityAndJsGuard(): void
	{
		$theme = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
		// Bundle gzip comes from the manifest, not a re-gzip.
		$manifest = json_decode((string) file_get_contents(
			$theme . '/assets/css/bundles/bundle-manifest.json'
		), true);
		$bundle = Enqueue::bundlePath('content');
		self::assertSame(
			$manifest['bundles'][basename($bundle)]['gzip'],
			Enqueue::gzipBytes($theme . '/' . $bundle)
		);

		// Front CSS: filter entries over the content cap drop with a
		// report (action + transient), never silently.
		$GLOBALS['jaam_a_route'] = ['is_page' => true];
		$GLOBALS['jaam_a_filters'] = [
			'jaamstore_front_stylesheets' => [
				$bundle,
				'assets/css/tokens.css',
				'assets/css/reset.css',
				'assets/css/globals.css',
			],
			'jaamstore_front_scripts' => array_map(
				static fn(int $i): array => [
					'handle' => 'jaam-x' . $i,
					'path' => 'assets/js/ui/modal.js',
				],
				range(1, 8)
			),
		];
		Enqueue::front();
		self::assertArrayHasKey(
			'jaamstore-bundle-content',
			$GLOBALS['jaam_test_enqueued_styles']
		);
		self::assertContains(
			'jaamstore_asset_budget_exceeded',
			$GLOBALS['jaam_a_did_action']
		);
		$drops = $GLOBALS['jaam_test_transients']['jaamstore_budget_drops'] ?? [];
		$kinds = array_column(array_values($drops), 'kind');
		self::assertContains('css', $kinds);
		// Fix round 4 (architect #3): JS charges the unified pool
		// by delivered file, so eight entries for the same modal.js
		// are one delivered file charged once, not eight charges
		// against the cap. Pool-cap refusal is asserted in
		// FixRound4ATest.
		self::assertNotContains('js', $kinds);
		self::assertCount(8, $GLOBALS['jaam_test_enqueued_scripts']);

		// Admin notice surfaces the recorded drops in Persian.
		$GLOBALS['jaam_a_caps'] = ['manage_woocommerce'];
		ob_start();
		Enqueue::budget_admin_notice();
		$notice = (string) ob_get_clean();
		self::assertStringContainsString('سقف حجم', $notice);

		// Module preloads charge the same unified pool (fix round
		// 4): modal.js was already counted through the front()
		// entries above, so duplicate preloads of it are not
		// charged again and all print; the entry preload prints
		// once. Cap refusal on the shared pool is in FixRound4ATest.
		$GLOBALS['jaam_a_filters'] = [
			'jaamstore_module_preloads' => array_fill(0, 12, 'assets/js/ui/modal.js'),
		];
		ob_start();
		Enqueue::modulePreload();
		$preloads = (string) ob_get_clean();
		self::assertSame(13, substr_count($preloads, 'modulepreload'));
		self::assertSame(1, substr_count($preloads, '/assets/js/main.js?ver='));
		self::assertSame(12, substr_count($preloads, 'fetchpriority="low"'));
		$drops = $GLOBALS['jaam_test_transients']['jaamstore_budget_drops'] ?? [];
		self::assertNotContains('js-preload', array_column(array_values($drops), 'kind'));
	}

	public function testModuleTagOnlyOpeningTag(): void
	{
		$commented = '<!-- <script src="x"></script> -->'
			. '<script src="https://example.test/main.js"></script>';
		self::assertSame(
			$commented,
			Enqueue::module_tag($commented, 'jaamstore-main', 'x')
		);
	}

	public function testEditorAssetsCacheBustedAndRtlRemoved(): void
	{
		ClassicMode::editor_style();
		$style = (string) ($GLOBALS['jaam_a_editor_style'] ?? '');
		self::assertMatchesRegularExpression(
			'#/assets/css/bundles/bundle-editor(-nofont)?\.css\?ver=\d+$#',
			$style
		);
		// Empty rtl.css disposition: removed (never enqueued; the
		// theme is natively RTL with logical properties).
		$theme = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
		self::assertFileDoesNotExist($theme . '/rtl.css');
	}

	// --- Architect #2: Customizer removal scope -----------------------

	public function testCustomizerRemovalScopedToJaamstoreTheme(): void
	{
		$manager = new class {
			/** @var string[] */
			public array $controls = ['custom_logo'];
			/** @var string[] */
			public array $settings = ['custom_logo'];
			public function remove_control(string $id): void
			{
				$this->controls = array_values(array_diff($this->controls, [$id]));
			}
			public function remove_setting(string $id): void
			{
				$this->settings = array_values(array_diff($this->settings, [$id]));
			}
		};
		// Foreign theme (degraded/multisite): no side effect.
		$GLOBALS['jaam_test_template'] = 'twentytwentyfive';
		SvgUploadGate::close_customizer_logo($manager);
		self::assertSame(['custom_logo'], $manager->controls);
		// JaamStore theme (or child: get_template returns the parent).
		$GLOBALS['jaam_test_template'] = 'jaamstore';
		SvgUploadGate::close_customizer_logo($manager);
		self::assertSame([], $manager->controls);
		self::assertSame([], $manager->settings);
	}

	// --- WP-woo #1: widgets screen ------------------------------------

	public function testClassicSidebarRegistered(): void
	{
		ThemeSetup::register();
		self::assertNotEmpty($GLOBALS['jaam_a_hooks']['widgets_init'] ?? []);
		ThemeSetup::register_sidebar();
		self::assertCount(1, $GLOBALS['jaam_test_sidebars']);
		$sidebar = $GLOBALS['jaam_test_sidebars'][0];
		self::assertSame(ThemeSetup::SIDEBAR_ID, $sidebar['id']);
		self::assertNotEmpty($sidebar['name']);
	}

	// --- Merchant N1/N2 + architect #6 --------------------------------

	private function money(array $args): string
	{
		ob_start();
		include __DIR__ . '/../../wp-content/themes/jaamstore/template-parts/ui/money.php';
		return trim((string) ob_get_clean());
	}

	public function testMoneyNegativeZero(): void
	{
		$toman = $this->money(['amount' => -0.0]);
		self::assertStringContainsString('<b>۰</b>', $toman);
		self::assertStringNotContainsString('-', $toman);
		$rial = $this->money(['amount' => -0.0, 'currency' => 'rial']);
		self::assertStringContainsString('<b>۰</b>', $rial);
		self::assertStringNotContainsString('-', $rial);
	}

	public function testMerchantDegradeTexts(): void
	{
		$message = new ReflectionMethod(WooCompat::class, 'inquiry_unavailable_message');
		$message->setAccessible(true);
		$text = (string) $message->invoke(null);
		self::assertStringContainsString('موقتاً در دسترس نیست', $text);
		self::assertStringContainsString('تماس بگیرید', $text);
		self::assertStringNotContainsString('به‌زودی', $text);
		// Panel contact text (phase 2) replaces the generic path.
		$GLOBALS['jaam_a_filters'] = [
			'jaamstore_order_contact_text' => 'برای سفارش با شماره فروشگاه تماس بگیرید.',
		];
		self::assertStringContainsString(
			'شماره فروشگاه',
			(string) $message->invoke(null)
		);
		$GLOBALS['jaam_a_filters'] = [];

		// Return label names the destination: home here (no Woo).
		ob_start();
		WooCompat::render_cart();
		$html = (string) ob_get_clean();
		self::assertStringContainsString('بازگشت به صفحه اصلی', $html);
		self::assertStringNotContainsString('بازگشت به فروشگاه', $html);
	}

	public function testDegradeRegistrantPersianLabelContract(): void
	{
		Bootstrap::register_core_dependent_service(
			'inquiry-checkout', static function (): void {
			}
		);
		Bootstrap::register_core_dependent_service(
			'some-internal-slug-r3', static function (): void {
			}
		);
		Bootstrap::register_core_dependent_service(
			'custom-r3', static function (): void {
			}, 'خدمت سفارشی'
		);
		$labels = Bootstrap::gated_service_labels();
		self::assertContains('ثبت درخواست سفارش', $labels);
		self::assertContains('خدمت سفارشی', $labels);
		self::assertNotContains('some-internal-slug-r3', $labels);
		self::assertNotContains('inquiry-checkout', $labels);
		// Internal names remain available for tests/dedupe.
		self::assertContains('inquiry-checkout', Bootstrap::gated_services());
	}
}
