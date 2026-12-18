<?php
declare(strict_types=1);

use JaamStoreCore\Options\ImportExport;
use JaamStoreCore\Options\OptionsDb;
use JaamStoreCore\Options\OptionsDecoder;
use JaamStoreCore\Options\OptionsSchema;
use JaamStoreCore\Options\OptionsStore;
use JaamStoreCore\Options\OptionsValidator;
use JaamStoreCore\Roles\CapabilityMatrix;
use JaamStoreCore\Roles\ShopManagerRole;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $src . '/Support/ErrorMessages.php';
require_once $src . '/Options/Grapheme.php';
require_once $src . '/Meta/AttachmentGate.php';
require_once $src . '/Roles/AuditLog.php';
require_once $src . '/Options/ContactChangeGuard.php';
require_once $src . '/Options/SchemaSetup.php';
require_once $src . '/Options/OptionsSchema.php';
require_once $src . '/Options/OptionsValidator.php';
require_once $src . '/Options/OptionsDecoder.php';
require_once $src . '/Options/OptionsDb.php';
require_once $src . '/Options/OptionsStore.php';
require_once $src . '/Options/ImportExport.php';
require_once $src . '/Roles/CapabilityMatrix.php';
require_once $src . '/Roles/ShopManagerRole.php';
require_once $src . '/Notifications/OrderNotificationSettings.php';

// --- Role stubs (only what wp-stubs.php lacks) ---------------------
if (!class_exists('JaamTestRole')) {
	final class JaamTestRole
	{
		/** @var array<string,bool> */
		public array $capabilities = [];
		public function add_cap(string $cap): void { $this->capabilities[$cap] = true; }
		public function remove_cap(string $cap): void { unset($this->capabilities[$cap]); }
	}
}
if (!function_exists('get_role')) {
	function get_role(string $slug): ?JaamTestRole
	{
		return $GLOBALS['jaam_test_roles'][$slug] ?? null;
	}
	function add_role(string $slug, string $name, array $caps): JaamTestRole
	{
		$role = new JaamTestRole();
		$role->capabilities = $caps;
		$GLOBALS['jaam_test_roles'][$slug] = $role;
		return $role;
	}
	function remove_role(string $slug): void
	{
		unset($GLOBALS['jaam_test_roles'][$slug]);
	}
	function get_users(array $args): array
	{
		return $GLOBALS['jaam_test_role_users'] ?? [];
	}
}

/** In-memory OptionsDb honouring conditional-update CAS semantics. */
final class Phase2FakeDb implements OptionsDb
{
	public ?string $raw = null;
	/** @var array<int,array<string,mixed>> */
	public array $revisions = [];
	/** @var array<string,string> */
	public array $tokens = [];
	private int $next_id = 1;

	public function raw_option(): ?string { return $this->raw; }

	public function cas_update(string $new_raw, ?string $expected_raw): bool
	{
		if ($this->raw !== $expected_raw) {
			return false; // exactly the SQL WHERE option_value = <expected>
		}
		$this->raw = $new_raw;
		return true;
	}

	public function insert_revision(string $tab, int $user_id, int $revision_number, ?string $raw, string $created_at): int
	{
		$id = $this->next_id++;
		$this->revisions[] = ['id' => $id, 'tab' => $tab, 'user_id' => $user_id,
			'revision_number' => $revision_number, 'option_value' => $raw,
			'created_at' => $created_at];
		return $id;
	}

	public function list_revisions(int $limit): array
	{
		return array_slice(array_reverse($this->revisions), 0, $limit);
	}

	public function get_revision(int $id): ?array
	{
		foreach ($this->revisions as $row) {
			if ($id === $row['id']) {
				return $row;
			}
		}
		return null;
	}

	public function prune_revisions(int $keep): void
	{
		$this->revisions = array_slice($this->revisions, -$keep);
	}

	public function transaction(callable $fn): mixed
	{
		$snapshot = [$this->raw, $this->revisions, $this->next_id];
		$result = $fn();
		if (false === $result) {
			[$this->raw, $this->revisions, $this->next_id] = $snapshot;
		}
		return $result;
	}

	public function save_import_token(string $token_hash, string $payload_json, int $expires_at): void
	{
		$this->tokens[$token_hash] = $payload_json;
	}

	public function get_import_token(string $token_hash): ?array
	{
		$decoded = isset($this->tokens[$token_hash])
			? json_decode($this->tokens[$token_hash], true) : null;
		return is_array($decoded) ? $decoded : null;
	}

	public function update_import_token(string $token_hash, string $payload_json): void
	{
		$this->tokens[$token_hash] = $payload_json;
	}
}

/**
 * Phase 2 builder A: schema/decoder/CAS/revisions/import-export/
 * validation/role (plan 02/01 §3, §3.1, §3.2, §4, §6, §7.1).
 */
final class Phase2OptionsTest extends TestCase
{
	private Phase2FakeDb $db;
	private OptionsStore $store;
	private int $now = 1_700_000_000;
	/** @var array<string,mixed> globals saved for tearDown */
	private array $savedGlobals = [];

	protected function setUp(): void
	{
		// Save + pin options/caps/user/transient state (r10
		// QA seed 2025: leaked caps made saves forbidden and
		// leaked options/roles poisoned later suites; this
		// suite had no tearDown at all).
		$this->savedGlobals = [];
		foreach (['jaam_a_post_types', 'jaam_test_mimes',
			'jaam_test_options', 'jaam_test_roles',
			'jaam_test_role_users', 'jaam_a_caps',
			'jaam_c_test_caps', 'jaam_panel_test_caps',
			'jaam_b_user_id', 'jaam_c_test_user_id',
			'jaam_r8b_user_id', 'jaam_test_transients'] as $key) {
			$this->savedGlobals[$key] = $GLOBALS[$key] ?? null;
			$this->savedGlobals['__has_' . $key] =
				array_key_exists($key, $GLOBALS);
		}
		$GLOBALS['jaam_a_caps'] = ['manage_options'];
		$GLOBALS['jaam_c_test_caps'] = ['manage_options'];
		$GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
		// User 0 = the store's non-WP unit seam (rollback
		// without a token); a leaked positive id flips
		// inWordPress() and demands a token (seed 2025).
		$GLOBALS['jaam_b_user_id'] = 0;
		$GLOBALS['jaam_c_test_user_id'] = 0;
		$GLOBALS['jaam_r8b_user_id'] = 0;
		foreach (array_keys((array) ($GLOBALS['jaam_test_transients'] ?? [])) as $key) {
			if (str_starts_with((string) $key, 'jaam_audit_rl_')) {
				unset($GLOBALS['jaam_test_transients'][$key]);
			}
		}
		$GLOBALS['jaam_a_post_types'][5] = 'attachment';
		$GLOBALS['jaam_test_mimes'][5] = 'image/png';
		$this->db    = new Phase2FakeDb();
		$this->store = new OptionsStore($this->db, null, fn(): int => $this->now);
		$GLOBALS['jaam_test_options'] = [];
		$GLOBALS['jaam_test_roles'] = ['administrator' => new JaamTestRole()];
		$GLOBALS['jaam_test_role_users'] = [];
	}

	protected function tearDown(): void
	{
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

	private function save(string $tab, array $values, bool $admin = true): array
	{
		return $this->store->save_tab($tab, $values, $this->store->revision_token(), 7,
			['can_manage_options' => $admin]);
	}

	// --- Schema -----------------------------------------------------
	public function testSchemaCoversSevenTabsWithPersianLabelsAndCaps(): void
	{
		self::assertSame(
			['identity', 'contact', 'header', 'home', 'shop', 'orders', 'tools'],
			array_keys(OptionsSchema::tabs())
		);
		$fields = OptionsSchema::fields();
		self::assertGreaterThanOrEqual(40, count($fields));
		foreach ($fields as $key => $def) {
			self::assertMatchesRegularExpression('/\p{Arabic}/u', $def['label'], $key);
			self::assertArrayHasKey($def['tab'], OptionsSchema::tabs(), $key);
			self::assertContains($def['type'],
				['string', 'int', 'bool', 'enum', 'url', 'phone', 'email', 'color', 'image', 'repeater'], $key);
		}
		// §3.2 caps spot-checks.
		self::assertSame(40, $fields['brand_name']['max']);
		self::assertSame(320, $fields['about_text']['max']);
		self::assertSame(8, $fields['search_capsules']['max_items']);
		self::assertSame(6, $fields['hero_slides']['max_items']);
		self::assertSame(100, $fields['daily_price_per_page']['default']);
		self::assertSame(5, count($fields['megamenu_groups']['default']));
		self::assertSame(5, count($fields['spec_groups']['default']));
		self::assertSame([], OptionsSchema::tab_fields('tools'));
		// Defaults validate clean as a whole.
		$check = OptionsValidator::validate_all(OptionsSchema::defaults(), true);
		self::assertSame([], $check['errors'], json_encode($check['errors'], JSON_UNESCAPED_UNICODE));
	}

	public function testGraphemeCountingVectors(): void
	{
		self::assertSame(5, OptionsValidator::grapheme_length('می‌شود')); // ZWNJ is not its own cluster
		self::assertSame(1, OptionsValidator::grapheme_length("e\u{0301}")); // combining
		self::assertSame(1, OptionsValidator::grapheme_length('👨‍👩‍👧‍👦')); // family emoji = 1
		self::assertSame(4, OptionsValidator::grapheme_length('سلام'));
	}

	// --- Validation -------------------------------------------------
	public function testOverflowRejectedNeverTruncated(): void
	{
		$r = $this->save('identity', ['brand_name' => str_repeat('ا', 41)]);
		self::assertFalse($r['ok']);
		self::assertSame(422, $r['status']);
		self::assertSame('too_long', $r['errors']['brand_name']['reason']);
		self::assertSame('validation_failed', $r['errors']['brand_name']['code']);
		self::assertNull($this->db->raw); // whole tab rejected, nothing saved

		$r = $this->save('shop', ['daily_price_per_page' => 201]);
		self::assertFalse($r['ok']);
		self::assertSame('above_max', $r['errors']['daily_price_per_page']['reason']);

		$r = $this->save('header', ['search_capsules' => array_fill(0, 9, ['label' => 'x'])]);
		self::assertFalse($r['ok']);
		self::assertSame('too_many_items', $r['errors']['search_capsules']['reason']);
	}

	public function testPhoneEmailPostalUrlFormats(): void
	{
		$contact = [
			'consult_mobile' => '۰۹۱۲ ۳۴۵ ۶۷۸۹', // Persian digits + spaces normalize
			'landline_phone' => '03112345678',
			'contact_email' => 'shop@example.ir',
			'postal_code' => '۱۲۳۴۵۶۷۸۹۰',
			'social_instagram' => 'https://instagram.com/jaamstore',
			'map_url' => 'https://maps.example.ir/x',
		];
		// T57: adding external links needs explicit confirmation.
		$r = $this->save('contact', $contact);
		self::assertSame(428, $r['status']);
		$r = $this->store->save_tab('contact', $contact, $this->store->revision_token(), 7,
			['can_manage_options' => true, 'contact_confirmation' => $r['confirmation_token']]);
		self::assertTrue($r['ok'], json_encode($r, JSON_UNESCAPED_UNICODE));
		$values = $this->store->get();
		self::assertSame('09123456789', $values['consult_mobile']);
		self::assertSame('1234567890', $values['postal_code']);

		foreach ([
			['consult_mobile' => '08123456789'],
			['consult_mobile' => '0912345678'],
			['landline_phone' => '123'],
			['contact_email' => 'not-an-email'],
			['postal_code' => '12345'],
			['social_telegram' => 'http://t.me/x'],       // https only
			['social_telegram' => '/relative'],            // social: https only
			['map_url' => 'javascript:alert(1)'],
		] as $bad) {
			$r = $this->save('contact', $bad);
			self::assertFalse($r['ok'], json_encode($bad));
		}
		// Panel links: internal relative or https; never js/data/http.
		self::assertTrue($this->save('header', ['desktop_nav' => [['label' => 'فروشگاه', 'url' => '/shop/']]])['ok']);
		self::assertFalse($this->save('header', ['desktop_nav' => [['label' => 'x', 'url' => 'http://evil.test']]])['ok']);
		self::assertFalse($this->save('header', ['desktop_nav' => [['label' => 'x', 'url' => '//evil.test']]])['ok']);
		self::assertFalse($this->save('header', ['desktop_nav' => [['label' => 'x', 'url' => 'data:text/html,x']]])['ok']);
	}

	public function testUnknownKeyDroppedAndReportedSensitiveIgnoredForSeller(): void
	{
		$r = $this->save('identity', ['brand_name' => 'جم', 'no_such_key' => 'x']);
		self::assertTrue($r['ok']);
		self::assertSame(['no_such_key'], $r['unknown']);
		self::assertArrayNotHasKey('no_such_key', $this->store->get());

		// Seller sends sensitive order_mode: ignored + warning, rest saves (§7.1).
		$r = $this->save('orders', ['order_mode' => 'online', 'buy_box_guide' => 'راهنما'], false);
		self::assertTrue($r['ok']);
		self::assertSame(['order_mode'], $r['warnings']);
		self::assertSame('inquiry', $this->store->get()['order_mode']);
		self::assertSame('راهنما', $this->store->get()['buy_box_guide']);
		// Admin can change it.
		self::assertTrue($this->save('orders', ['order_mode' => 'online'], true)['ok']);
		self::assertSame('online', $this->store->get()['order_mode']);
	}

	public function testFilterRegistryAndNotificationTemplateRules(): void
	{
		$r = $this->save('shop', ['filter_attributes' => [['slug' => 'storage', 'label' => 'x']]]);
		self::assertFalse($r['ok']); // reserved slug
		$r = $this->save('shop', ['filter_attributes' => [
			['slug' => 'battery', 'label' => 'باتری'], ['slug' => 'battery', 'label' => 'تکراری']]]);
		self::assertFalse($r['ok']); // duplicate
		$r = $this->save('shop', ['filter_attributes' => [['slug' => 'Bad Slug', 'label' => 'x']]]);
		self::assertFalse($r['ok']); // pattern
		self::assertTrue($this->save('shop', ['filter_attributes' => [['slug' => 'battery', 'label' => 'باتری']]])['ok']);

		$r = $this->save('orders', ['notification_template' => 'کد {tracking_code}']);
		self::assertFalse($r['ok']); // full-code placeholder does not exist
		self::assertTrue($this->save('orders',
			['notification_template' => '{name} عزیز، کد …{tracking_last4} مبلغ {amount}'])['ok']);
	}

	public function testImageAltRule(): void
	{
		$r = $this->save('identity', ['logo_image' => ['id' => 5, 'alt' => '', 'decorative' => false, 'focal_x' => 50, 'focal_y' => 50]]);
		self::assertFalse($r['ok']);
		self::assertSame('alt_required', $r['errors']['logo_image']['reason']);
		self::assertTrue($this->save('identity',
			['logo_image' => ['id' => 5, 'alt' => '', 'decorative' => true, 'focal_x' => 0, 'focal_y' => 100]])['ok']);
	}

	// --- Decoder ----------------------------------------------------
	public function testDecoderCorruptionDegradesToDefaultsWithLog(): void
	{
		$logs = [];
		$decoder = new OptionsDecoder(static function (string $e, array $c) use (&$logs): void {
			$logs[] = $e;
		});
		$r = $decoder->decode('{not json');
		self::assertTrue($r['corrupted']);
		self::assertSame('جم استور', $r['values']['brand_name']);

		$raw = (string) json_encode(['schema_version' => 1, 'revision' => 3, 'values' => [
			'brand_name' => str_repeat('ب', 50),           // over cap -> explicit truncation
			'back_to_top_enabled' => 'yes-please',          // wrong type -> default
			'search_capsules' => [['label' => 'خوب'], 'junk', ['label' => str_repeat('x', 40)]],
			'mystery_key' => 1,
		]]);
		$r = $decoder->decode($raw);
		self::assertTrue($r['corrupted']);
		self::assertSame(40, OptionsValidator::grapheme_length($r['values']['brand_name']));
		self::assertTrue($r['values']['back_to_top_enabled']); // default
		self::assertCount(2, $r['values']['search_capsules']);  // junk dropped; over-cap label truncated with warning (fix round 1)
		$reasons = array_column($r['warnings'], 'reason');
		self::assertContains('truncated', $reasons);
		self::assertContains('unknown_key', $reasons);
		$trunc = array_values(array_filter($r['warnings'], static fn($w) => 'truncated' === $w['reason']))[0];
		self::assertSame(50, $trunc['before']);
		self::assertSame(40, $trunc['after']);
		self::assertNotSame([], $logs);
	}

	// --- CAS + revisions --------------------------------------------
	public function testCasConflictExactlyOneWinner(): void
	{
		$token = $this->store->revision_token();
		$a = $this->store->save_tab('identity', ['brand_name' => 'الف'], $token, 7, ['can_manage_options' => true]);
		$b = $this->store->save_tab('identity', ['brand_name' => 'ب'], $token, 8, ['can_manage_options' => true]);
		self::assertTrue($a['ok']);
		self::assertFalse($b['ok']);
		self::assertSame(409, $b['status']);
		self::assertSame('revision_conflict', $b['code']);
		self::assertSame('الف', $this->store->get()['brand_name']);
		self::assertCount(1, $this->db->revisions); // only winner made a revision
		self::assertSame('identity', $this->db->revisions[0]['tab']);
	}

	public function testRevisionCapFiveAndRollbackFreshRevision(): void
	{
		for ($i = 1; $i <= 7; $i++) {
			self::assertTrue($this->save('identity', ['brand_name' => 'برند ' . $i])['ok']);
		}
		self::assertCount(5, $this->store->revisions()); // cap §4.1
		self::assertSame(7, $this->store->get_with_meta()['revision']);

		$oldest_kept = $this->store->revisions()[4];
		$r = $this->store->rollback((int) $oldest_kept['id'], 7);
		self::assertTrue($r['ok'], json_encode($r));
		self::assertSame(8, $r['revision']); // fresh number, never recycled
		self::assertSame('برند 2', $this->store->get()['brand_name']);
		self::assertCount(5, $this->store->revisions());
		// Rollback itself is undoable: newest revision holds pre-rollback state.
		$undo = $this->store->rollback((int) $this->store->revisions()[0]['id'], 7);
		self::assertTrue($undo['ok']);
		self::assertSame('برند 7', $this->store->get()['brand_name']);
	}

	public function testResetTabAndAll(): void
	{
		$this->save('identity', ['brand_name' => 'تغییر']);
		// Fix round 2 (T57): first fill of a contact value needs
		// the same explicit confirmation as a change.
		$first = $this->save('contact', ['consult_mobile' => '09123456789']);
		self::assertSame(428, $first['status']);
		$this->store->save_tab('contact', ['consult_mobile' => '09123456789'],
			$this->store->revision_token(), 7,
			['can_manage_options' => true,
			 'contact_confirmation' => $first['confirmation_token']]);
		$r = $this->store->reset_tab('identity', 7, $this->store->revision_token());
		self::assertTrue($r['ok']);
		self::assertSame('جم استور', $this->store->get()['brand_name']);
		self::assertSame('09123456789', $this->store->get()['consult_mobile']); // other tab intact
		$r = $this->store->reset_all(7, $this->store->revision_token());
		self::assertTrue($r['ok']);
		self::assertSame('', $this->store->get()['consult_mobile']);
	}

	// --- Import / export --------------------------------------------
	private function importExport(): ImportExport
	{
		return new ImportExport($this->store, fn(): int => $this->now);
	}

	public function testExportDryRunApplyHappyPathAndIdempotentRepeat(): void
	{
		$this->save('identity', ['brand_name' => 'مبدأ']);
		$export = $this->importExport()->export(7);
		self::assertTrue($export['ok']);
		self::assertTrue($export['contains_sensitive']);

		// Change current state, then import the export back.
		$this->save('identity', ['brand_name' => 'مقصد']);
		$dry = $this->importExport()->dry_run($export['json'], 7);
		self::assertTrue($dry['ok'], json_encode($dry, JSON_UNESCAPED_UNICODE));
		self::assertSame('changed', $dry['diff']['brand_name']['change']);
		self::assertSame('مقصد', $this->store->get()['brand_name']); // dry-run changed nothing

		$applied = $this->importExport()->apply($dry['apply_token'], $export['json'], 7);
		self::assertTrue($applied['ok'], json_encode($applied));
		self::assertSame('مبدأ', $this->store->get()['brand_name']);

		$repeat = $this->importExport()->apply($dry['apply_token'], $export['json'], 7);
		self::assertTrue($repeat['ok']);
		self::assertTrue($repeat['already_applied']);
		self::assertSame($applied['revision'], $this->store->get_with_meta()['revision']);
	}

	public function testImportTokenBindingsAllConflictWithZeroChange(): void
	{
		$this->save('identity', ['brand_name' => 'الف']);
		$json = $this->importExport()->export(7)['json'];

		// Wrong user.
		$dry = $this->importExport()->dry_run($json, 7);
		$r = $this->importExport()->apply($dry['apply_token'], $json, 99);
		self::assertSame(409, $r['status']);
		self::assertSame('import_conflict', $r['code']);

		// File changed after preview.
		$dry = $this->importExport()->dry_run($json, 7);
		$r = $this->importExport()->apply($dry['apply_token'], $json . ' ', 7);
		self::assertSame(409, $r['status']);

		// Settings revision moved after preview.
		$dry = $this->importExport()->dry_run($json, 7);
		$this->save('identity', ['brand_name' => 'ب']);
		$r = $this->importExport()->apply($dry['apply_token'], $json, 7);
		self::assertSame(409, $r['status']);
		self::assertSame('ب', $this->store->get()['brand_name']); // zero import change

		// Expired token (15 min).
		$dry = $this->importExport()->dry_run($json, 7);
		$this->now += 901;
		$r = $this->importExport()->apply($dry['apply_token'], $json, 7);
		self::assertSame(409, $r['status']);

		// Unknown token.
		$r = $this->importExport()->apply(str_repeat('0', 64), $json, 7);
		self::assertSame(409, $r['status']);
	}

	public function testImportCapsAndSchemaGate(): void
	{
		$ie = $this->importExport();
		self::assertFalse($ie->dry_run(str_repeat('x', ImportExport::MAX_BYTES + 1), 7)['ok']);
		self::assertFalse($ie->dry_run('{broken', 7)['ok']);
		self::assertFalse($ie->dry_run((string) json_encode(
			['schema_version' => 99, 'values' => []]), 7)['ok']);
		// Depth > 10.
		$deep = ['schema_version' => 1, 'values' => ['brand_name' => 'x']];
		$node = &$deep['values'];
		for ($i = 0; $i < 12; $i++) {
			$node['n'] = [];
			$node = &$node['n'];
		}
		self::assertFalse($ie->dry_run((string) json_encode($deep), 7)['ok']);
		// > 5000 keys.
		$many = ['schema_version' => 1, 'values' => array_fill_keys(
			array_map(static fn(int $i): string => 'k' . $i, range(1, 5001)), 1)];
		self::assertFalse($ie->dry_run((string) json_encode($many), 7)['ok']);
		// Invalid field value rejects whole import.
		$bad = ['schema_version' => 1, 'values' => ['consult_mobile' => '123']];
		$r = $ie->dry_run((string) json_encode($bad), 7);
		self::assertFalse($r['ok']);
		self::assertSame('import_file_invalid', $r['code']);
	}

	// --- Roles --------------------------------------------------------
	public function testRoleEnsureIdempotentClosedListAndAdminCaps(): void
	{
		$first = ShopManagerRole::ensure();
		self::assertTrue($first['created']);
		$role = get_role('jaam_shop_manager');
		self::assertNotNull($role);
		$caps = array_keys(array_filter($role->capabilities));
		sort($caps);
		$wanted = CapabilityMatrix::seller_caps();
		sort($wanted);
		self::assertSame($wanted, $caps);
		foreach (['jaam_manage_storefront', 'jaam_edit_prices', 'jaam_manage_orders',
			'jaam_upload_logo_svg', 'read_private_products', 'edit_private_products'] as $cap) {
			self::assertContains($cap, $caps);
		}
		foreach (['manage_options', 'jaam_refund_orders', 'jaam_manage_redirects',
			'delete_products', 'delete_posts', 'unfiltered_html', 'edit_users'] as $cap) {
			self::assertNotContains($cap, $caps, $cap);
		}
		$admin_caps = array_keys(array_filter(get_role('administrator')->capabilities));
		foreach (CapabilityMatrix::ALL_JAAM_CAPS as $cap) {
			self::assertContains($cap, $admin_caps);
		}
		$second = ShopManagerRole::ensure(); // idempotent
		self::assertFalse($second['created']);
		self::assertSame([], $second['added']);
		self::assertSame([], $second['removed']);
	}

	public function testRoleDeactivateKeepsManualCapsUninstallStrips(): void
	{
		ShopManagerRole::ensure();
		get_role('jaam_shop_manager')->add_cap('manual_extra_cap');
		$r = ShopManagerRole::deactivate();
		self::assertContains('jaam_edit_prices', $r['removed']);
		self::assertSame(['manual_extra_cap'], $r['manual_kept']);
		$caps = array_keys(array_filter(get_role('jaam_shop_manager')->capabilities));
		sort($caps);
		self::assertSame(['manual_extra_cap', 'read'], $caps);

		ShopManagerRole::ensure();
		$r = ShopManagerRole::uninstall(); // no users -> role removed
		self::assertTrue($r['role_removed']);
		self::assertNull(get_role('jaam_shop_manager'));
		$admin_caps = array_keys(array_filter(get_role('administrator')->capabilities));
		foreach (CapabilityMatrix::ALL_JAAM_CAPS as $cap) {
			self::assertNotContains($cap, $admin_caps);
		}
	}

	public function testCapabilityMatrixActions(): void
	{
		$seller = CapabilityMatrix::seller_caps();
		self::assertTrue(CapabilityMatrix::allows($seller, 'bulk_prices'));
		self::assertTrue(CapabilityMatrix::allows($seller, 'upload_logo_svg'));
		self::assertFalse(CapabilityMatrix::allows($seller, 'refund_order'));
		self::assertFalse(CapabilityMatrix::allows($seller, 'import_settings'));
		self::assertFalse(CapabilityMatrix::allows($seller, 'delete_product'));
		self::assertFalse(CapabilityMatrix::allows($seller, 'no_such_action'));
		$admin = array_merge(['manage_options'], CapabilityMatrix::ALL_JAAM_CAPS);
		self::assertTrue(CapabilityMatrix::allows($admin, 'refund_order'));
		self::assertTrue(CapabilityMatrix::allows($admin, 'import_settings'));
	}
	/** Phase-2 integration: D notification settings ride A's schema store. */
	public function testNotificationSettingsRoundTripThroughSchemaStore(): void
	{
		$settings = \JaamStoreCore\Notifications\OrderNotificationSettings::defaults();
		$settings['recipients'] = ['shop@example.com'];
		$settings['subject'] = 'سفارش {name}';
		$settings['body'] = 'مبلغ {amount} — کد …{tracking_last4}';
		self::assertTrue(\JaamStoreCore\Notifications\OrderNotificationSettings::save(
			$settings, 7, $this->store));
		// Envelope intact: schema keys flat, no nested notifications key.
		$raw = json_decode((string) $this->db->raw, true);
		self::assertArrayHasKey('values', $raw);
		self::assertArrayNotHasKey('notifications', $raw);
		self::assertSame([['email' => 'shop@example.com']],
			$raw['values']['notification_recipients']);
		$loaded = \JaamStoreCore\Notifications\OrderNotificationSettings::load($this->store);
		self::assertSame(['shop@example.com'], $loaded['recipients']);
		self::assertSame('سفارش {name}', $loaded['subject']);
		// Other tab values survive a notification save (no wipe).
		$r = $this->store->save_tab('identity', ['brand_name' => 'جم'],
			$this->store->revision_token(), 7, ['can_manage_options' => true]);
		self::assertTrue($r['ok']);
		self::assertTrue(\JaamStoreCore\Notifications\OrderNotificationSettings::save(
			$settings, 7, $this->store));
		self::assertSame('جم', $this->store->get()['brand_name']);
	}
}
