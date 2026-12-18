<?php
/**
 * Options read/write with revisions + atomic CAS (plan 02/01 §4.1-4.2).
 *
 * Fix round 1: schema-mismatch/corrupt root BLOCKS writes (display
 * defaults are never committed over stored data; rollback to a
 * healthy revision stays open); contact/external-link changes need
 * the T57 confirmation; reset/rollback require manage_options in
 * WordPress; every write is audited fail-closed (intent before,
 * completion inside the same transaction); reads are memoized per
 * instance and the WP option cache is invalidated on commit;
 * make() runs no DDL (SchemaSetup owns tables).
 *
 * Public API for the panel (agent B):
 *   $store = OptionsStore::make();
 *   $store->get() / get_with_meta() / revision_token()
 *   $store->save_tab(tab, values, token, user_id, context)
 *     context: can_manage_options, contact_confirmation
 *     unconfirmed guarded change -> status 428 +
 *     code contact_confirmation_required + changes[] +
 *     confirmation_token (resubmit with it in context)
 *   $store->revisions() / rollback(id, user_id, token, context?)
 *   $store->reset_tab(tab, user_id, token, context?)
 *   $store->reset_all(user_id, token, context?)
 */

declare(strict_types=1);

namespace JaamStoreCore\Options;

use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Support\ErrorMessages;

final class OptionsStore
{
	public const MAX_REVISIONS = 5; // §4.1 single governing number

	private OptionsDb $db;
	private OptionsDecoder $decoder;
	/** @var callable(): int */
	private $clock;
	/** @var null|callable(string,int,array,string,int):bool */
	private $audit;
	/** @var array{raw:?string,decoded:array}|null request memo */
	private ?array $memo = null;

	/**
	 * @param null|callable(): int $clock
	 * @param null|callable(string,int,array,string,int):bool $audit
	 *        fail-closed audit writer; production make() wires
	 *        AuditLog. Direct construction without it is the unit
	 *        seam (no WordPress, no audit store).
	 */
	public function __construct(OptionsDb $db, ?OptionsDecoder $decoder = null, ?callable $clock = null, ?callable $audit = null)
	{
		$this->db      = $db;
		$this->decoder = $decoder ?? new OptionsDecoder();
		$this->clock   = $clock ?? static fn(): int => time();
		$this->audit   = $audit;
	}

	public static function make(): self
	{
		// No DDL here: SchemaSetup (activation/version check) owns it.
		return new self(new WpdbOptionsDb(), null, null,
			static fn (string $event, int $actor, array $details, string $type = '', int $id = 0): bool =>
				AuditLog::record($event, $actor, $details, $type, $id));
	}

	public function db(): OptionsDb
	{
		return $this->db;
	}

	/** Drop the request memo so the next read re-reads storage. */
	public function refresh(): void
	{
		$this->memo = null;
	}

	/** Audit through the wired writer; true when no writer (unit seam). */
	public function audit(string $event, int $actorId, array $details = [], string $objectType = 'options', int $objectId = 0): bool
	{
		if (null === $this->audit) {
			return true;
		}
		try {
			return (bool) ($this->audit)($event, $actorId, $details, $objectType, $objectId);
		} catch (\Throwable) {
			return false;
		}
	}

	/** @return array<string,mixed> decoded values (defaults on corruption) */
	public function get(): array
	{
		return $this->get_with_meta()['values'];
	}

	/** @return array<string,mixed> */
	public function get_with_meta(): array
	{
		[$raw, $decoded] = $this->read();
		$decoded['revision_token'] = self::token_for($raw, $decoded['revision']);
		return $decoded;
	}

	public function revision_token(): string
	{
		[$raw, $decoded] = $this->read();
		return self::token_for($raw, $decoded['revision']);
	}

	public static function token_for(?string $raw, int $revision): string
	{
		return hash('sha256', ($raw ?? '') . '|' . $revision);
	}

	/** @return array{0:?string,1:array<string,mixed>} memoized raw + decoded */
	private function read(): array
	{
		if (null === $this->memo) {
			$raw = $this->db->raw_option();
			$this->memo = ['raw' => $raw, 'decoded' => $this->decoder->decode($raw)];
		}
		return [$this->memo['raw'], $this->memo['decoded']];
	}

	/**
	 * @param array<string,mixed> $values
	 * @param array{can_manage_options?:bool,contact_confirmation?:string} $context
	 * @return array<string,mixed>
	 */
	public function save_tab(string $tab, array $values, string $revision_token, int $user_id, array $context = []): array
	{
		if (!isset(OptionsSchema::tabs()[$tab])) {
			return $this->failure(422, 'validation_failed', ['tab' => OptionsValidator::error('unknown_tab')]);
		}
		[$raw, $current] = $this->read();
		if (!empty($current['blocked'])) {
			return $this->blocked($current);
		}
		$canManage = $this->can_manage_options($context);
		$check = OptionsValidator::validate_tab($tab, $values, $current['values'], $canManage);
		$unknown = array_values(array_unique(array_merge(
			$check['unknown'], self::storedUnknownKeys($current)
		)));
		if ([] !== $check['errors']) {
			return $this->failure(422, 'validation_failed', $check['errors'],
				$check['warnings'], $unknown);
		}
		if (!hash_equals(self::token_for($raw, $current['revision']), $revision_token)) {
			return $this->conflict($check['warnings'], $unknown);
		}
		// T57: guarded contact/external-link changes need the
		// confirmation bound to these exact before/after values.
		$guarded = ContactChangeGuard::changes($current['values'], $check['values']);
		if ([] !== $guarded) {
			$confirmation = (string) ($context['contact_confirmation'] ?? '');
			if (!ContactChangeGuard::verify($confirmation, $guarded, $user_id, $revision_token)) {
				return [
					'ok' => false, 'status' => 428,
					'code' => 'contact_confirmation_required',
					'message' => 'تغییر اطلاعات تماس یا لینک بیرونی نیازمند تأیید صریح است؛ مقدار قبل و بعد را بررسی و تأیید کنید.',
					'changes' => array_map(static fn (array $c): array => [
						'field' => $c['field'], 'label' => $c['label'],
						'before' => AuditLog::mask(['v' => $c['before']])['v'],
						'after' => AuditLog::mask(['v' => $c['after']])['v'],
						'domain' => $c['domain'],
					], $guarded),
					'confirmation_token' => ContactChangeGuard::tokenFor($guarded, $user_id, $revision_token),
					'warnings' => $check['warnings'], 'unknown' => $unknown,
				];
			}
		}
		return $this->commit($check['values'], $raw, $current['revision'], $tab, $user_id,
			$check['warnings'], $unknown, [
				'event' => 'settings_saved',
				'details' => ['tab' => $tab, 'warnings' => $check['warnings']],
				'guarded' => $guarded,
				'is_admin' => $canManage,
				'current' => $current['values'],
			]);
	}

	/**
	 * Replace all values (import apply). Blocked state refuses:
	 * migration/rollback first, never defaults over stored data.
	 *
	 * @param array<string,mixed> $values
	 * @return array<string,mixed>
	 */
	public function replace_all(array $values, string $expected_token, int $user_id, string $tab): array
	{
		[$raw, $current] = $this->read();
		if (!empty($current['blocked'])) {
			return $this->blocked($current);
		}
		if (!hash_equals(self::token_for($raw, $current['revision']), $expected_token)) {
			return $this->conflict([], []);
		}
		$guarded = ContactChangeGuard::changes($current['values'], $values);
		return $this->commit($values, $raw, $current['revision'], $tab, $user_id, [], [], [
			'event' => 'settings_imported',
			'details' => ['tab' => $tab],
			'guarded' => $guarded,
			'is_admin' => true, // import is manage_options-only at the endpoint
			'current' => $current['values'],
		]);
	}

	/** @return array<int,array<string,mixed>> newest first, site-local time added */
	public function revisions(int $limit = self::MAX_REVISIONS): array
	{
		$rows = $this->db->list_revisions(max(1, $limit));
		foreach ($rows as $i => $row) {
			$gmt = (string) ($row['created_at'] ?? '');
			$ts = '' !== $gmt ? strtotime($gmt . ' UTC') : false;
			$rows[$i]['created_at_local'] = false !== $ts && function_exists('wp_date')
				? (string) wp_date('Y-m-d H:i:s', $ts) : $gmt;
		}
		return $rows;
	}

	/**
	 * Restore a revision (itself undoable). In WordPress the CAS
	 * token is mandatory and manage_options is required; rollback
	 * stays open in the blocked state (the recovery path).
	 *
	 * @param array{can_manage_options?:bool}|null $context
	 * @return array<string,mixed>
	 */
	public function rollback(int $revision_id, int $user_id, ?string $revision_token = null, ?array $context = null): array
	{
		if (!$this->actorMayManage($user_id, $context)) {
			return $this->failure(403, 'forbidden', []);
		}
		$row = $this->db->get_revision($revision_id);
		if (null === $row) {
			return $this->failure(404, 'validation_failed',
				['revision' => OptionsValidator::error('revision_not_found')]);
		}
		[$raw, $current] = $this->read();
		if (null === $revision_token) {
			if ($this->inWordPress()) {
				return $this->conflict([], []); // token mandatory in WP
			}
			$revision_token = self::token_for($raw, $current['revision']);
		}
		if (!hash_equals(self::token_for($raw, $current['revision']), $revision_token)) {
			return $this->conflict([], []);
		}
		$restored = $this->decoder->decode($row['option_value'] ?? null);
		if (!empty($restored['blocked'])) {
			return $this->blocked($restored);
		}
		return $this->commit($restored['values'], $raw, $current['revision'],
			(string) ($row['tab'] ?? 'tools'), $user_id, [], [], [
				'event' => 'settings_rollback',
				'details' => ['revision_id' => $revision_id],
				'guarded' => [],
				'is_admin' => true,
				'current' => $current['values'],
			]);
	}

	/**
	 * Reset one tab (destructive, manage_options in WP).
	 * @param array{can_manage_options?:bool}|null $context
	 * @return array<string,mixed>
	 */
	public function reset_tab(string $tab, int $user_id, string $revision_token, ?array $context = null): array
	{
		if (!isset(OptionsSchema::tabs()[$tab])) {
			return $this->failure(422, 'validation_failed', ['tab' => OptionsValidator::error('unknown_tab')]);
		}
		if (!$this->actorMayManage($user_id, $context)) {
			return $this->failure(403, 'forbidden', []);
		}
		[$raw, $current] = $this->read();
		if (!empty($current['blocked'])) {
			return $this->blocked($current);
		}
		$values = $current['values'];
		$defaults = OptionsSchema::defaults();
		foreach (OptionsSchema::tab_fields($tab) as $key) {
			$values[$key] = $defaults[$key];
		}
		if (!hash_equals(self::token_for($raw, $current['revision']), $revision_token)) {
			return $this->conflict([], []);
		}
		return $this->commit($values, $raw, $current['revision'], $tab, $user_id, [], [], [
			'event' => 'settings_reset', 'details' => ['tab' => $tab],
			'guarded' => [], 'is_admin' => true, 'current' => $current['values'],
		]);
	}

	/**
	 * Reset everything (destructive, manage_options in WP).
	 * @param array{can_manage_options?:bool}|null $context
	 * @return array<string,mixed>
	 */
	public function reset_all(int $user_id, string $revision_token, ?array $context = null): array
	{
		if (!$this->actorMayManage($user_id, $context)) {
			return $this->failure(403, 'forbidden', []);
		}
		[$raw, $current] = $this->read();
		if (!hash_equals(self::token_for($raw, $current['revision']), $revision_token)) {
			return $this->conflict([], []);
		}
		// Blocked-state recovery (fix round 2, architect B3):
		// reset_all is the audited escape hatch from a corrupt /
		// schema-mismatched root with no healthy revision. The
		// commit preserves the blocked raw verbatim as a revision
		// row before defaults land, so nothing is destroyed
		// silently; reset_tab stays blocked (one tab cannot
		// honestly reset while the rest is display defaults).
		$blocked = !empty($current['blocked']);
		return $this->commit(OptionsSchema::defaults(), $raw, $current['revision'],
			'tools', $user_id, [], [], [
				'event' => $blocked ? 'settings_blocked_reset' : 'settings_reset',
				'details' => ['tab' => 'all', 'blocked_recovery' => $blocked,
					'schema_version' => $current['schema_version'] ?? null],
				'guarded' => [], 'is_admin' => true, 'current' => $current['values'],
			]);
	}

	/**
	 * One transaction: audit intent first (fail-closed), then
	 * conditional UPDATE (exactly one winner) + revision row +
	 * prune + audit completion inside the same transaction. A
	 * failed revision/audit insert rolls the option write back.
	 *
	 * @param array<string,mixed> $values
	 * @param string[] $warnings
	 * @param string[] $unknown
	 * @param array{event:string,details:array,guarded:array,is_admin:bool,current:array} $auditCtx
	 * @return array<string,mixed>
	 */
	private function commit(array $values, ?string $raw, int $revision, string $tab, int $user_id, array $warnings, array $unknown, array $auditCtx): array
	{
		$new_revision = $revision + 1;
		$new_raw = json_encode([
			'schema_version' => OptionsSchema::SCHEMA_VERSION,
			'revision'       => $new_revision,
			'values'         => $values,
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (false === $new_raw) {
			return $this->failure(500, 'internal', [], $warnings, $unknown);
		}
		if (!$this->audit('settings_save_intent', $user_id,
			$auditCtx['details'] + ['event' => $auditCtx['event']])) {
			return $this->auditFailure($warnings, $unknown);
		}
		$created = gmdate('Y-m-d H:i:s', ($this->clock)());
		$failureKind = null;
		// Fix round 2 (security T5 / architect B4): contact-change
		// and sensitive-ignored audit rows are written INSIDE the
		// CAS transaction — a losing concurrent save rolls them
		// back instead of alerting/auditing a change that never
		// landed — and the admin alert fires only after the win.
		$won = $this->db->transaction(function () use ($new_raw, $raw, $tab, $user_id, $revision, $created, $auditCtx, $warnings, &$failureKind): bool {
			if (!$this->db->cas_update($new_raw, $raw)) {
				$failureKind = 'conflict';
				return false;
			}
			if ($this->db->insert_revision($tab, $user_id, $revision, $raw, $created) <= 0) {
				$failureKind = 'revision';
				return false; // no revision row, no save (§4.1)
			}
			$this->db->prune_revisions(self::MAX_REVISIONS);
			foreach ($warnings as $field) {
				if (!$this->audit('settings_sensitive_ignored', $user_id, [
					'field' => $field,
					'before' => $auditCtx['current'][$field] ?? null,
					'after' => $auditCtx['current'][$field] ?? null,
				])) {
					$failureKind = 'audit';
					return false;
				}
			}
			if ([] !== $auditCtx['guarded']
				&& null !== $this->audit
				&& !ContactChangeGuard::audit($auditCtx['guarded'], $user_id, $this->audit)) {
				$failureKind = 'audit';
				return false;
			}
			if (!$this->audit($auditCtx['event'], $user_id, $auditCtx['details'])) {
				$failureKind = 'audit';
				return false;
			}
			return true;
		});
		if (true !== $won) {
			if ('conflict' === $failureKind) {
				$this->memo = null;
				return $this->conflict($warnings, $unknown);
			}
			return $this->auditFailure($warnings, $unknown);
		}
		$this->memo = null;
		$this->invalidateOptionCache($raw, $new_raw);
		// Alert only after the CAS commit won (T5).
		if ([] !== $auditCtx['guarded']) {
			ContactChangeGuard::alert($auditCtx['guarded'], $user_id, $auditCtx['is_admin']);
		}
		return ['ok' => true, 'status' => 200, 'revision' => $new_revision,
			'revision_token' => self::token_for($new_raw, $new_revision),
			'warnings' => $warnings, 'unknown' => $unknown];
	}

	/**
	 * Direct-$wpdb writes must not leave WP serving a stale
	 * option. Write-through instead of delete (fix round 3,
	 * seo-perf §5): the fresh raw value lands in the object
	 * cache so the next get_option() is a hit, a first-write
	 * row leaves notoptions, and alloptions is touched only
	 * when it actually holds the key (the row is autoload=no,
	 * so deleting alloptions used to force a full reload on
	 * the next request for nothing).
	 */
	private function invalidateOptionCache(?string $oldRaw, string $newRaw): void
	{
		if (function_exists('wp_cache_set')) {
			wp_cache_set(OptionsSchema::OPTION_NAME, $newRaw, 'options');
			if (function_exists('wp_cache_get')) {
				$notoptions = wp_cache_get('notoptions', 'options');
				if (is_array($notoptions)
					&& isset($notoptions[OptionsSchema::OPTION_NAME])) {
					unset($notoptions[OptionsSchema::OPTION_NAME]);
					wp_cache_set('notoptions', $notoptions, 'options');
				}
				$alloptions = wp_cache_get('alloptions', 'options');
				if (is_array($alloptions)
					&& array_key_exists(OptionsSchema::OPTION_NAME, $alloptions)) {
					$alloptions[OptionsSchema::OPTION_NAME] = $newRaw;
					wp_cache_set('alloptions', $alloptions, 'options');
				}
			}
		} elseif (function_exists('wp_cache_delete')) {
			wp_cache_delete(OptionsSchema::OPTION_NAME, 'options');
			wp_cache_delete('alloptions', 'options');
			wp_cache_delete('notoptions', 'options');
		}
		if (function_exists('do_action')) {
			do_action('update_option_' . OptionsSchema::OPTION_NAME, $oldRaw, $newRaw, OptionsSchema::OPTION_NAME);
			do_action('updated_option', OptionsSchema::OPTION_NAME, $oldRaw, $newRaw);
		}
	}

	private function inWordPress(): bool
	{
		return function_exists('get_current_user_id') && (int) get_current_user_id() > 0;
	}

	/**
	 * manage_options gate for reset/rollback. Explicit context
	 * wins; in WordPress the acting user must hold it; direct
	 * non-WP construction (unit seam) is the trusted caller.
	 *
	 * @param array{can_manage_options?:bool}|null $context
	 */
	private function actorMayManage(int $user_id, ?array $context): bool
	{
		if (null !== $context && array_key_exists('can_manage_options', $context)) {
			return (bool) $context['can_manage_options'];
		}
		if ($this->inWordPress()) {
			return (int) get_current_user_id() === $user_id
				&& function_exists('current_user_can')
				&& current_user_can('manage_options');
		}
		return true;
	}

	/** @param array{can_manage_options?: bool} $context */
	private function can_manage_options(array $context): bool
	{
		if (array_key_exists('can_manage_options', $context)) {
			return (bool) $context['can_manage_options'];
		}
		return function_exists('current_user_can') && current_user_can('manage_options');
	}

	/** @param array<string,mixed> $decoded @return string[] */
	private static function storedUnknownKeys(array $decoded): array
	{
		$keys = [];
		foreach ((array) ($decoded['warnings'] ?? []) as $warning) {
			if ('unknown_key' === ($warning['reason'] ?? '')) {
				$keys[] = (string) $warning['field'];
			}
		}
		return $keys;
	}

	/** @param array<string,mixed> $decoded @return array<string,mixed> */
	private function blocked(array $decoded): array
	{
		return [
			'ok' => false, 'status' => 409,
			'code' => 'schema_version_incompatible',
			'message' => 'نسخه ذخیره‌شده تنظیمات با نسخه فعلی سازگار نیست یا داده خراب است؛ ذخیره متوقف شد تا داده قبلی از بین نرود. از بازبینی سالم بازگردانی کنید یا مهاجرت را انجام دهید.',
			'errors' => [], 'warnings' => [], 'unknown' => [],
			'schema_version' => $decoded['schema_version'] ?? null,
		];
	}

	/** @param string[] $warnings @param string[] $unknown @return array<string,mixed> */
	private function auditFailure(array $warnings, array $unknown): array
	{
		return [
			'ok' => false, 'status' => 500, 'code' => 'audit_failed',
			'message' => 'ثبت گزارش حسابرسی انجام نشد و عملیات برای امنیت متوقف شد؛ چیزی ذخیره نشد. دوباره تلاش کنید و اگر ادامه داشت با پشتیبانی تماس بگیرید.',
			'errors' => [], 'warnings' => $warnings, 'unknown' => $unknown,
		];
	}

	/**
	 * @param array<string,mixed> $errors
	 * @param string[] $warnings
	 * @param string[] $unknown
	 * @return array<string,mixed>
	 */
	private function failure(int $status, string $code, array $errors, array $warnings = [], array $unknown = []): array
	{
		return ['ok' => false, 'status' => $status, 'code' => $code,
			'message' => ErrorMessages::message($code), 'errors' => $errors,
			'warnings' => $warnings, 'unknown' => $unknown];
	}

	/** @param string[] $warnings @param string[] $unknown @return array<string,mixed> */
	private function conflict(array $warnings, array $unknown): array
	{
		return ['ok' => false, 'status' => 409, 'code' => 'revision_conflict',
			'message' => ErrorMessages::message('revision_conflict'),
			'errors' => [], 'warnings' => $warnings, 'unknown' => $unknown,
			'revision_token' => $this->revision_token()];
	}
}
