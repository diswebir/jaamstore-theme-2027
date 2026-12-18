<?php
/**
 * Export / three-stage import with dry-run diff and one-time apply
 * token (plan 02/01 §4.3, TOCTOU-closed).
 *
 * Public API for the panel (agent B):
 *   $ie = new ImportExport($store);
 *   $ie->export(int $user_id): array   // {ok, filename, json, revision, warning}
 *   $ie->dry_run(string $json, int $user_id): array
 *       // {ok, status, diff: field=>{change,before,after}, unknown,
 *       //  apply_token, expires_at} — zero DB change to settings
 *   $ie->apply(string $apply_token, string $json, int $user_id): array
 *       // {ok, status, code?, revision?, already_applied?}
 * Caps: 256KB, depth 10, 5000 keys — overflow rejects whole (§4.3).
 * Token: >=32 random bytes, only its sha256 hash is stored, bound to
 * file sha256 + settings revision + actor + schema_version, 15 min.
 */

declare(strict_types=1);

namespace JaamStoreCore\Options;

use JaamStoreCore\Support\ErrorMessages;

final class ImportExport
{
	public const MAX_BYTES = 262144; // 256KB
	public const MAX_DEPTH = 10;
	public const MAX_KEYS  = 5000;
	public const TOKEN_TTL = 900;    // 15 minutes
	/** Claim lease for a stuck 'applying' token (fix round 2). */
	public const CLAIM_LEASE = 300;  // 5 minutes

	private OptionsStore $store;
	/** @var callable(): int */
	private $clock;

	/** @param null|callable(): int $clock */
	public function __construct(OptionsStore $store, ?callable $clock = null)
	{
		$this->store = $store;
		$this->clock = $clock ?? static fn(): int => time();
	}

	/**
	 * Export JSON. Contains notification recipients/template and
	 * symbol codes, so the panel MUST show the explicit internal-
	 * document warning before download (§4.3); download itself is
	 * POST+nonce with attachment/no-store headers (panel's job).
	 *
	 * @return array<string,mixed>
	 */
	public function export(int $user_id): array
	{
		$meta = $this->store->get_with_meta();
		if (!empty($meta['blocked'])) {
			// Never export display defaults under the stored revision.
			return ['ok' => false, 'status' => 409,
				'code' => 'schema_version_incompatible',
				'message' => 'نسخه ذخیره‌شده تنظیمات سازگار نیست؛ برون‌بری متوقف شد تا داده پیش‌فرض به‌جای داده واقعی صادر نشود.'];
		}
		if (!$this->store->audit('settings_exported', $user_id,
			['revision' => $meta['revision']])) {
			return ['ok' => false, 'status' => 500, 'code' => 'audit_failed',
				'message' => 'ثبت گزارش حسابرسی انجام نشد و برون‌بری متوقف شد.'];
		}
		$json = (string) json_encode([
			'schema_version' => OptionsSchema::SCHEMA_VERSION,
			'exported_at'    => gmdate('Y-m-d\TH:i:s\Z', ($this->clock)()),
			'revision'       => $meta['revision'],
			'values'         => $meta['values'],
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
		return ['ok' => true, 'status' => 200,
			'filename' => 'jaamstore-options-' . gmdate('Ymd-His', ($this->clock)()) . '.json',
			'json' => $json, 'revision' => $meta['revision'],
			'contains_sensitive' => true];
	}

	/** @return array<string,mixed> */
	public function dry_run(string $json, int $user_id): array
	{
		$this->pruneTokens();
		if (!empty($this->store->get_with_meta()['blocked'])) {
			return ['ok' => false, 'status' => 409,
				'code' => 'schema_version_incompatible',
				'message' => 'نسخه ذخیره‌شده تنظیمات سازگار نیست؛ درون‌ریزی تا بازگردانی یا مهاجرت متوقف است.'];
		}
		$parsed = $this->parse($json);
		if (!$parsed['ok']) {
			return $parsed;
		}
		$check = OptionsValidator::validate_all($parsed['values'], true);
		if ([] !== $check['errors']) {
			return ['ok' => false, 'status' => 422, 'code' => 'import_file_invalid',
				'message' => ErrorMessages::message('import_file_invalid'),
				'errors' => $check['errors'], 'unknown' => $check['unknown']];
		}
		$meta     = $this->store->get_with_meta();
		$defaults = OptionsSchema::defaults();
		$diff     = [];
		foreach ($check['values'] as $key => $after) {
			$before = $meta['values'][$key] ?? null;
			if ($before === $after) {
				continue;
			}
			$change = ($before === ($defaults[$key] ?? null)) ? 'added'
				: (($after === ($defaults[$key] ?? null)) ? 'removed' : 'changed');
			$diff[$key] = ['change' => $change, 'before' => $before, 'after' => $after];
		}
		$token   = bin2hex(random_bytes(32));
		$expires = ($this->clock)() + self::TOKEN_TTL;
		$record  = [
			'status' => 'pending',
			'file_hash' => hash('sha256', $json),
			'revision' => $meta['revision'],
			'revision_token' => $meta['revision_token'],
			'user_id' => $user_id,
			'schema_version' => OptionsSchema::SCHEMA_VERSION,
			'expires_at' => $expires,
			'values' => $check['values'],
			'result_revision' => null,
		];
		$this->store->db()->save_import_token(
			hash('sha256', $token), (string) json_encode($record), $expires
		);
		return ['ok' => true, 'status' => 200, 'diff' => $diff,
			'unknown' => $check['unknown'], 'apply_token' => $token,
			'expires_at' => $expires, 'revision' => $meta['revision']];
	}

	/** @return array<string,mixed> */
	public function apply(string $apply_token, string $json, int $user_id): array
	{
		$this->pruneTokens();
		$hash   = hash('sha256', $apply_token);
		$record = $this->store->db()->get_import_token($hash);
		if (null === $record) {
			return $this->conflict();
		}
		// Binding FIRST (security S6/architect A6): a consumed token
		// is not an oracle for another user or a different file.
		$bound = (int) ($record['user_id'] ?? -1) === $user_id
			&& hash_equals((string) ($record['file_hash'] ?? ''), hash('sha256', $json))
			&& (int) ($record['schema_version'] ?? -1) === OptionsSchema::SCHEMA_VERSION;
		if (!$bound) {
			return $this->conflict();
		}
		// Stuck-claim recovery (fix round 2 B2 + round 3 C2): a
		// token claimed pending->applying whose process died
		// previously kept sensitive values until prune and could
		// never complete. After the lease, reconcile against the
		// store — but seal applied ONLY on landed proof: the
		// exact post-import revision token, or current values
		// equal to the imported values with the revision
		// advanced. Revision advance alone proved nothing: an
		// unrelated settings save during the stuck window made a
		// never-landed import report already_applied success.
		// Without proof the claim releases to pending and the
		// retry below conflicts honestly on the moved revision.
		if ('applying' === ($record['status'] ?? '')) {
			$claimedAt = (int) ($record['claimed_at'] ?? 0);
			if (($this->clock)() - $claimedAt <= self::CLAIM_LEASE) {
				return $this->conflict(); // another apply owns it
			}
			$this->store->refresh();
			$metaNow = $this->store->get_with_meta();
			if ($this->importLanded($record, $metaNow)) {
				$record['result_revision'] = (int) $metaNow['revision'];
				$this->finishToken($hash, $record, 'applied');
				return ['ok' => true, 'status' => 200, 'already_applied' => true,
					'recovered' => true, 'revision' => $record['result_revision']];
			}
			if (($this->clock)() > (int) ($record['expires_at'] ?? 0)) {
				$this->finishToken($hash, $record, 'invalidated');
				return $this->conflict();
			}
			$released = $record;
			$released['status'] = 'pending';
			unset($released['claimed_at']);
			if (!$this->claimToken($hash, $released, 'applying', 'pending')) {
				return $this->conflict();
			}
			$record = $released;
		}
		if ('applied' === ($record['status'] ?? '')) {
			// Repeat of the same bound apply: previous result, no
			// second change (§4.3 idempotency).
			return ['ok' => true, 'status' => 200, 'already_applied' => true,
				'revision' => $record['result_revision'] ?? null];
		}
		$meta = $this->store->get_with_meta();
		$valid = 'pending' === ($record['status'] ?? '')
			&& ($this->clock)() <= (int) ($record['expires_at'] ?? 0)
			&& (int) ($record['revision'] ?? -1) === $meta['revision']
			&& empty($meta['blocked']);
		if (!$valid) {
			$this->finishToken($hash, $record, 'invalidated');
			return $this->conflict();
		}
		// Atomic claim: concurrent applies cannot both proceed, and
		// a loser can never overwrite 'applied' with 'invalidated'.
		$claimed = $record;
		$claimed['status'] = 'applying';
		$claimed['claimed_at'] = ($this->clock)();
		if (!$this->claimToken($hash, $claimed)) {
			return $this->conflict();
		}
		if (!$this->store->audit('settings_import_intent', $user_id,
			['revision' => $meta['revision']])) {
			$this->finishToken($hash, $claimed, 'invalidated');
			return ['ok' => false, 'status' => 500, 'code' => 'audit_failed',
				'message' => 'ثبت گزارش حسابرسی انجام نشد و درون‌ریزی متوقف شد؛ چیزی تغییر نکرد.'];
		}
		$result = $this->store->replace_all(
			(array) ($record['values'] ?? []), (string) $record['revision_token'], $user_id, 'tools'
		);
		if (!$result['ok']) {
			$this->finishToken($hash, $claimed, 'invalidated');
			return $result;
		}
		$claimed['result_revision'] = $result['revision'];
		$this->finishToken($hash, $claimed, 'applied');
		return ['ok' => true, 'status' => 200, 'already_applied' => false,
			'revision' => $result['revision'], 'revision_token' => $result['revision_token']];
	}

	/**
	 * Landed proof for stuck-import recovery: exact expected
	 * post-import token (deterministic commit encoding at
	 * bound revision + 1), or values-equal with revision
	 * advanced past the bound revision. Anything else — in
	 * particular a bare revision advance from an unrelated
	 * save — is not proof and never seals applied.
	 *
	 * @param array<string,mixed> $record
	 * @param array<string,mixed> $metaNow
	 */
	private function importLanded(array $record, array $metaNow): bool
	{
		$boundRevision = (int) ($record['revision'] ?? -1);
		$values = (array) ($record['values'] ?? []);
		if ([] === $values || !empty($metaNow['blocked'])) {
			return false;
		}
		$expectedRaw = json_encode([
			'schema_version' => OptionsSchema::SCHEMA_VERSION,
			'revision' => $boundRevision + 1,
			'values' => $values,
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (false !== $expectedRaw
			&& hash_equals(
				OptionsStore::token_for($expectedRaw, $boundRevision + 1),
				(string) ($metaNow['revision_token'] ?? ''))) {
			return true;
		}
		return (int) ($metaNow['revision'] ?? -1) > $boundRevision
			&& ($metaNow['values'] ?? null) === $values;
	}

	/** Claim a status transition atomically when the store supports it. */
	private function claimToken(string $hash, array $claimed, string $from = 'pending', string $to = 'applying'): bool
	{
		$db = $this->store->db();
		if (method_exists($db, 'claim_import_token')) {
			return $db->claim_import_token($hash, $from, $to,
				(string) json_encode($claimed));
		}
		$db->update_import_token($hash, (string) json_encode($claimed));
		return true;
	}

	/**
	 * Terminal token state with the sensitive payload stripped:
	 * imported values (recipients/templates) are never retained
	 * after apply/invalidation (security S6).
	 */
	private function finishToken(string $hash, array $record, string $status): void
	{
		unset($record['values'], $record['revision_token'], $record['claimed_at']);
		$record['status'] = $status;
		$this->store->db()->update_import_token($hash, (string) json_encode($record));
	}

	private function pruneTokens(): void
	{
		$db = $this->store->db();
		if (method_exists($db, 'prune_import_tokens')) {
			$db->prune_import_tokens(($this->clock)());
		}
	}

	/**
	 * Parse + caps + schema-version gate. Zero side effects.
	 *
	 * @return array<string,mixed>
	 */
	private function parse(string $json): array
	{
		if (strlen($json) > self::MAX_BYTES) {
			return $this->invalid('too_large');
		}
		$data = json_decode($json, true, self::MAX_DEPTH + 2);
		if (!is_array($data) || !isset($data['values']) || !is_array($data['values'])) {
			return $this->invalid('malformed_json');
		}
		$keys = 0;
		if (!$this->within_caps($data, 1, $keys)) {
			return $this->invalid('too_deep_or_too_many_keys');
		}
		$fileVersion = $data['schema_version'] ?? null;
		if (!is_int($fileVersion)) {
			return $this->invalid('schema_version_incompatible');
		}
		if ($fileVersion !== OptionsSchema::SCHEMA_VERSION) {
			// Older export files migrate through the same T51
			// steps as stored roots; unknown/newer reject whole.
			$migrated = OptionsDecoder::migrateValues(
				$data['values'], $fileVersion, OptionsSchema::SCHEMA_VERSION);
			if (null === $migrated) {
				return $this->invalid('schema_version_incompatible');
			}
			$data['values'] = $migrated['values'];
		}
		return ['ok' => true, 'values' => $data['values']];
	}

	/** Depth/key caps over the whole document (§4.3). */
	private function within_caps(mixed $node, int $depth, int &$keys): bool
	{
		if (!is_array($node)) {
			return true;
		}
		if ($depth > self::MAX_DEPTH) {
			return false;
		}
		foreach ($node as $child) {
			$keys++;
			if ($keys > self::MAX_KEYS || !$this->within_caps($child, $depth + 1, $keys)) {
				return false;
			}
		}
		return true;
	}

	/** @return array<string,mixed> */
	private function invalid(string $reason): array
	{
		return ['ok' => false, 'status' => 422, 'code' => 'import_file_invalid',
			'reason' => $reason,
			'message' => ErrorMessages::message('import_file_invalid')];
	}

	/** @return array<string,mixed> */
	private function conflict(): array
	{
		return ['ok' => false, 'status' => 409, 'code' => 'import_conflict',
			'message' => ErrorMessages::message('import_conflict')];
	}
}
