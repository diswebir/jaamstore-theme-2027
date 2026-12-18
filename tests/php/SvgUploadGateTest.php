<?php
declare(strict_types=1);

use JaamStoreCore\Media\SvgUploadGate;
use JaamStoreCore\Support\ErrorMessages;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Media/SvgSanitizer.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Support/ErrorMessages.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Media/SvgUploadGate.php';

// Minimal WP hook registry so register() wiring itself is under test:
// callbacks are captured and then invoked as direct requests would.
if (!function_exists('add_filter')) {
	$GLOBALS['jaam_test_hooks'] = [];
	function add_filter(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
	{
		$GLOBALS['jaam_test_hooks'][$tag][] = $callback;
		return true;
	}
	function add_action(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
	{
		$GLOBALS['jaam_test_hooks'][$tag][] = $callback;
		return true;
	}
}
if (!function_exists('get_post_mime_type')) {
	function get_post_mime_type(int $id): string|false
	{
		return $GLOBALS['jaam_test_mimes'][$id] ?? false;
	}
}

/**
 * JS-P1-T32 direct-request matrix at unit level (plan 01/03 §4.6;
 * fix round 1, merchant D5 / security S-1): three paths (logo field,
 * media library, product image) x two roles (shop manager, admin),
 * plus upload_files-only. Live-WP repetition stays a G1 item.
 */
final class SvgUploadGateTest extends TestCase
{
	private const SELLER = ['jaam_upload_logo_svg', 'jaam_manage_storefront', 'upload_files'];
	private const ADMIN  = ['manage_options', 'upload_files'];
	private const VALID  = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="80" viewBox="0 0 120 80">'
		. '<rect width="120" height="80" fill="#FFD510"/></svg>';

	private string $dir;
	private string $target;
	/** @var array<string,mixed> globals saved for tearDown */
	private array $savedGlobals = [];

	protected function setUp(): void
	{
		// Pin caps/user empty (r10 QA broad sweep: a leaked
		// manage_options made the upload_files-only logo
		// upload succeed through the current-user check).
		$this->savedGlobals = [];
		foreach (['jaam_test_hooks', 'jaam_test_mimes',
			'jaam_a_caps', 'jaam_c_test_caps',
			'jaam_panel_test_caps', 'jaam_b_user_id',
			'jaam_c_test_user_id', 'jaam_r8b_user_id',
			'jaam_test_options', 'jaam_test_transients'] as $key) {
			$this->savedGlobals[$key] = $GLOBALS[$key] ?? null;
			$this->savedGlobals['__has_' . $key] =
				array_key_exists($key, $GLOBALS);
		}
		$GLOBALS['jaam_a_caps'] = [];
		$GLOBALS['jaam_c_test_caps'] = [];
		$GLOBALS['jaam_panel_test_caps'] = [];
		$GLOBALS['jaam_b_user_id'] = 0;
		$GLOBALS['jaam_c_test_user_id'] = 0;
		$GLOBALS['jaam_r8b_user_id'] = 0;
		$this->dir    = sys_get_temp_dir() . '/jaam-gate-' . bin2hex(random_bytes(4));
		mkdir($this->dir);
		$this->target = $this->dir . '/logo.svg';
		file_put_contents($this->target, 'PREVIOUS');
		$GLOBALS['jaam_test_hooks'] = [];
		$GLOBALS['jaam_test_mimes'] = [42 => 'image/svg+xml', 43 => 'image/png'];
	}

	protected function tearDown(): void
	{
		foreach (glob($this->dir . '/*') ?: [] as $file) {
			unlink($file);
		}
		rmdir($this->dir);
		foreach ($this->savedGlobals as $key => $value) {
			if (str_starts_with($key, '__has_')) {
				continue;
			}
			if (empty($this->savedGlobals['__has_' . $key])) {
				unset($GLOBALS[$key]);
			} else {
				$GLOBALS[$key] = $value;
			}
		}
	}

	public function testRegisterWiresAllDenyHooks(): void
	{
		SvgUploadGate::register();
		foreach (['upload_mimes', 'wp_handle_upload_prefilter',
			'wp_handle_sideload_prefilter', 'wp_check_filetype_and_ext',
			'update_post_metadata', 'update_term_metadata',
			'customize_register'] as $hook) {
			self::assertNotEmpty($GLOBALS['jaam_test_hooks'][$hook] ?? [], $hook);
		}
	}

	/** Media + product paths refuse SVG for seller AND admin. */
	public function testMediaAndProductPathsDeniedBothRoles(): void
	{
		SvgUploadGate::register();
		$prefilter = $GLOBALS['jaam_test_hooks']['wp_handle_upload_prefilter'][0];
		$filetype  = $GLOBALS['jaam_test_hooks']['wp_check_filetype_and_ext'][0];
		$mimes     = $GLOBALS['jaam_test_hooks']['upload_mimes'][0];

		// The generic upload handler has no role exemption: whoever the
		// current user is, SVG through media/product upload is refused
		// with a Persian message (not a machine code).
		foreach ([self::SELLER, self::ADMIN, ['upload_files']] as $caps) {
			$file = $prefilter(['name' => 'logo.svg', 'type' => 'image/svg+xml', 'error' => 0]);
			self::assertNotEmpty($file['error']);
			self::assertStringContainsString('فیلد لوگو', $file['error']);
			self::assertFalse(\JaamStoreCore\Media\SvgSanitizer::authorize('media-library', $caps));
			self::assertFalse(\JaamStoreCore\Media\SvgSanitizer::authorize('product-image', $caps));
			// Selecting an existing SVG for a product is refused too.
			self::assertFalse(SvgUploadGate::authorize_selection(
				'product-image', 'image/svg+xml', 42, 42, $caps
			));
			self::assertFalse(SvgUploadGate::authorize_selection(
				'media-library', 'image/svg+xml', 42, 42, $caps
			));
		}
		$data = $filetype(['ext' => 'svg', 'type' => 'image/svg+xml'], null, 'logo.svg', []);
		self::assertFalse($data['ext']);
		self::assertFalse($data['type']);
		self::assertSame(['png' => 'image/png'], $mimes(['svg' => 'image/svg+xml', 'png' => 'image/png']));

		// Direct meta writes: product thumbnail/gallery + category thumb.
		$post_guard = $GLOBALS['jaam_test_hooks']['update_post_metadata'][0];
		$term_guard = $GLOBALS['jaam_test_hooks']['update_term_metadata'][0];
		self::assertFalse($post_guard(null, 7, '_thumbnail_id', 42, null));
		self::assertFalse($post_guard(null, 7, '_product_image_gallery', '43,42', null));
		self::assertNull($post_guard(null, 7, '_thumbnail_id', 43, null));
		self::assertNull($post_guard(null, 7, '_price', '42', null));
		self::assertFalse($term_guard(null, 7, 'thumbnail_id', 42, null));
		self::assertNull($term_guard(null, 7, 'thumbnail_id', 43, null));
	}

	/** Logo field: seller + admin succeed; upload_files-only is refused. */
	public function testLogoFieldMatrix(): void
	{
		$tmp = $this->dir . '/upload.tmp';
		file_put_contents($tmp, self::VALID);
		$file   = ['name' => 'logo.svg', 'type' => 'image/svg+xml',
			'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen(self::VALID)];
		$reader = static fn(string $path) => file_get_contents($path);

		foreach ([self::SELLER, self::ADMIN] as $caps) {
			$result = SvgUploadGate::handle_logo_upload($file, $caps, $this->target, $reader, true);
			self::assertTrue($result['ok'], json_encode($result));
			self::assertStringContainsString('<svg', (string) file_get_contents($this->target));
			// Own logo may be re-selected in the logo field only.
			self::assertTrue(SvgUploadGate::authorize_selection(
				'logo-field', 'image/svg+xml', 42, 42, $caps
			));
			self::assertFalse(SvgUploadGate::authorize_selection(
				'logo-field', 'image/svg+xml', 99, 42, $caps
			));
		}

		file_put_contents($this->target, 'PREVIOUS');
		$denied = SvgUploadGate::handle_logo_upload($file, ['upload_files'], $this->target, $reader, true);
		self::assertFalse($denied['ok']);
		self::assertStringContainsString('اجازه', $denied['message']);
		self::assertSame('PREVIOUS', file_get_contents($this->target));
	}

	/** Malicious/oversized logo: Persian message, previous logo intact. */
	public function testLogoFieldRejectsWithPersianMessage(): void
	{
		// process_logo_svg is private (fix round 2 S2-10): the public
		// entry is handle_logo_upload with the explicit test-reader flag.
		$upload = function (string $contents, array $caps): array {
			$tmp = $this->dir . '/upload.tmp';
			file_put_contents($tmp, $contents);
			return SvgUploadGate::handle_logo_upload(
				['name' => 'logo.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp,
					'error' => UPLOAD_ERR_OK, 'size' => strlen($contents)],
				$caps,
				$this->target,
				static fn(string $path) => file_get_contents($path),
				true
			);
		};
		$evil = $upload(
			'<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)" viewBox="0 0 10 10"/>',
			self::ADMIN
		);
		self::assertFalse($evil['ok']);
		self::assertSame(['event_handler_forbidden'], $evil['errors']);
		self::assertStringContainsString('پذیرفته نشد', $evil['message']);
		self::assertStringNotContainsString('event_handler_forbidden', $evil['message']);
		self::assertSame('PREVIOUS', file_get_contents($this->target));

		$big = $upload(
			'<svg xmlns="http://www.w3.org/2000/svg" width="3000" viewBox="0 0 10 10"/>',
			self::SELLER
		);
		self::assertFalse($big['ok']);
		self::assertStringContainsString('۲۰۴۸', $big['message']);
		self::assertSame('PREVIOUS', file_get_contents($this->target));
	}

	/** Customizer parallel logo path is closed. */
	public function testCustomizerLogoClosed(): void
	{
		$manager = new class {
			/** @var string[] */
			public array $removed = [];
			public function remove_control(string $id): void
			{
				$this->removed[] = 'control:' . $id;
			}
			public function remove_setting(string $id): void
			{
				$this->removed[] = 'setting:' . $id;
			}
		};
		SvgUploadGate::close_customizer_logo($manager);
		self::assertSame(['control:custom_logo', 'setting:custom_logo'], $manager->removed);
	}

	/** Every sanitizer/gate code has Persian text; unknown never leaks raw. */
	public function testErrorMessagesCoverAllCodes(): void
	{
		foreach (['empty', 'too_large', 'dimension_too_large', 'dimension_invalid',
			'doctype_forbidden', 'malformed_xml', 'root_not_svg',
			'root_namespace_invalid', 'event_handler_forbidden', 'style_forbidden',
			'href_forbidden', 'url_forbidden', 'attr_value_forbidden',
			'serialize_failed', 'verify_failed', 'element_forbidden:script',
			'svg_forbidden_context', 'svg_forbidden_capability',
			'svg_selection_forbidden', 'svg_write_failed'] as $code) {
			$message = ErrorMessages::message($code);
			self::assertMatchesRegularExpression('/\p{Arabic}/u', $message, $code);
			self::assertStringNotContainsString($code, $message, $code);
		}
		self::assertSame(
			ErrorMessages::message('upload_invalid'),
			ErrorMessages::message('no_such_code_xyz')
		);
	}

	/**
	 * Two-way catalog sync (fix round 1 integration): every code this
	 * class implements appears in the 08/02 §1.7 table with the exact
	 * Persian text, including the parameterised element_forbidden:*
	 * family row. A code without a table row (or edited text) fails.
	 */
	public function testErrorCatalogTableMatchesCode(): void
	{
		$table = (string) file_get_contents(
			__DIR__ . '/../../plan/08-phase-8-optimization-security-and-qa/02-performance-security-and-qa-checklist.md'
		);
		foreach (ErrorMessages::codes() as $code) {
			self::assertStringContainsString('`' . $code . '`', $table, $code);
			self::assertStringContainsString(
				'«' . ErrorMessages::message($code) . '»',
				$table,
				$code
			);
		}
		self::assertStringContainsString('`element_forbidden:*`', $table);
		self::assertStringContainsString(
			'«' . ErrorMessages::message('element_forbidden:script') . '»',
			$table
		);
	}
}
