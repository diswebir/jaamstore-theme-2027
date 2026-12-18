<?php
/**
 * Storage seam for OptionsStore/ImportExport (plan 02/01 §4).
 * Production implementation talks to $wpdb with a conditional
 * UPDATE on wp_options (atomic CAS, §4.2) inside one transaction
 * together with the revision row. Tests inject an in-memory fake
 * honouring the same conditional-update semantics.
 */

declare(strict_types=1);

namespace JaamStoreCore\Options;

/** $wpdb-backed implementation. Table names derive from $wpdb->prefix. */
final class WpdbOptionsDb implements OptionsDb
{
	/** @var object wpdb */
	private object $wpdb;

	/**
	 * Production construction (no injected $wpdb) reads the
	 * option through the WordPress object cache (fix round 3,
	 * seo-perf §5): get_option() serves the cached value, so
	 * repeat make() instances in one request (panel, preview,
	 * notifications, logo) cost zero SELECTs. An explicitly
	 * injected $wpdb is the unit seam and keeps the direct
	 * query, so tests asserting SQL shape stay honest.
	 */
	private bool $useWpCache;

	public function __construct(?object $wpdb = null)
	{
		$this->useWpCache = null === $wpdb;
		$this->wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? new \stdClass());
	}

	private function revisions_table(): string
	{
		return $this->wpdb->prefix . 'jaam_option_revisions';
	}

	private function tokens_table(): string
	{
		return $this->wpdb->prefix . 'jaam_import_tokens';
	}

	/**
	 * DDL is owned by SchemaSetup (activation / version check only,
	 * never per request). Kept for callers that explicitly set up.
	 */
	public function ensure_tables(): void
	{
		SchemaSetup::createTables($this->wpdb);
	}

	public function raw_option(): ?string
	{
		if ($this->useWpCache && function_exists('get_option')) {
			// Null default distinguishes "row absent" from a
			// stored empty string. The stored value is a JSON
			// string, so maybe_unserialize inside get_option
			// returns it verbatim; a non-string result means a
			// foreign/serialized row, whose exact raw bytes
			// only the direct SELECT can report (CAS expected
			// value), so fall through for that case. A stale
			// cache can only make the revision token / CAS
			// lose (409 conflict), never overwrite: the
			// conditional UPDATE still compares BINARY.
			$cached = get_option(OptionsSchema::OPTION_NAME, null);
			if (null === $cached || is_string($cached)) {
				return $cached;
			}
		}
		$value = $this->wpdb->get_var($this->wpdb->prepare(
			"SELECT option_value FROM {$this->wpdb->options} WHERE option_name = %s",
			OptionsSchema::OPTION_NAME
		));
		return null === $value ? null : (string) $value;
	}

	public function cas_update(string $new_raw, ?string $expected_raw): bool
	{
		if (null !== $expected_raw && $new_raw === $expected_raw) {
			// Same-value CAS (fix round 2, security T7): MySQL
			// reports 0 changed rows for a no-op UPDATE, which
			// made an exact-expected write look like a lost race.
			// The contract is "the row holds exactly this value":
			// verify it (BINARY) and report the idempotent win.
			$current = $this->wpdb->get_var($this->wpdb->prepare(
				"SELECT option_value FROM {$this->wpdb->options} "
				. "WHERE option_name = %s AND BINARY option_value = BINARY %s",
				OptionsSchema::OPTION_NAME,
				$expected_raw
			));
			return null !== $current;
		}
		if (null === $expected_raw) {
			// First write wins only if the row is still absent.
			$inserted = $this->wpdb->query($this->wpdb->prepare(
				"INSERT IGNORE INTO {$this->wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				OptionsSchema::OPTION_NAME,
				$new_raw
			));
			return 1 === (int) $inserted;
		}
		// §4.2: conditional UPDATE on the exact previous raw value.
		// BINARY compare: collation must not equate case/accent/
		// trailing-space variants (security S6, exactly one winner).
		$changed = $this->wpdb->query($this->wpdb->prepare(
			"UPDATE {$this->wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s",
			$new_raw,
			OptionsSchema::OPTION_NAME,
			$expected_raw
		));
		return 1 === (int) $changed;
	}

	public function insert_revision(string $tab, int $user_id, int $revision_number, ?string $raw, string $created_at): int
	{
		$result = $this->wpdb->insert($this->revisions_table(), [
			'tab' => $tab, 'user_id' => $user_id,
			'revision_number' => $revision_number,
			'option_value' => $raw, 'created_at' => $created_at,
		]);
		return false === $result ? 0 : (int) $this->wpdb->insert_id;
	}

	public function list_revisions(int $limit): array
	{
		$rows = $this->wpdb->get_results($this->wpdb->prepare(
			"SELECT id, tab, user_id, revision_number, created_at FROM {$this->revisions_table()} ORDER BY id DESC LIMIT %d",
			$limit
		), ARRAY_A);
		return is_array($rows) ? $rows : [];
	}

	public function get_revision(int $id): ?array
	{
		$row = $this->wpdb->get_row($this->wpdb->prepare(
			"SELECT id, tab, user_id, revision_number, option_value, created_at FROM {$this->revisions_table()} WHERE id = %d",
			$id
		), ARRAY_A);
		return is_array($row) ? $row : null;
	}

	public function prune_revisions(int $keep): void
	{
		$result = $this->wpdb->query($this->wpdb->prepare(
			"DELETE FROM {$this->revisions_table()} WHERE id NOT IN (SELECT id FROM (SELECT id FROM {$this->revisions_table()} ORDER BY id DESC LIMIT %d) AS keep_rows)",
			$keep
		));
		if (false === $result) {
			throw new \RuntimeException('revision prune failed');
		}
	}

	public function transaction(callable $fn): mixed
	{
		$this->wpdb->query('START TRANSACTION');
		try {
			$result = $fn();
			if (false === $result) {
				$this->wpdb->query('ROLLBACK');
				return false;
			}
			$this->wpdb->query('COMMIT');
			return $result;
		} catch (\Throwable $e) {
			$this->wpdb->query('ROLLBACK');
			throw $e;
		}
	}

	public function save_import_token(string $token_hash, string $payload_json, int $expires_at): void
	{
		$this->wpdb->replace($this->tokens_table(), [
			'token_hash' => $token_hash, 'payload' => $payload_json,
			'status' => 'pending', 'expires_at' => $expires_at,
		]);
	}

	public function get_import_token(string $token_hash): ?array
	{
		$payload = $this->wpdb->get_var($this->wpdb->prepare(
			"SELECT payload FROM {$this->tokens_table()} WHERE token_hash = %s",
			$token_hash
		));
		if (null === $payload) {
			return null;
		}
		$decoded = json_decode((string) $payload, true);
		return is_array($decoded) ? $decoded : null;
	}

	public function update_import_token(string $token_hash, string $payload_json): void
	{
		$decoded = json_decode($payload_json, true);
		$this->wpdb->update($this->tokens_table(),
			['payload' => $payload_json,
			 'status' => is_array($decoded) ? (string) ($decoded['status'] ?? 'pending') : 'pending'],
			['token_hash' => $token_hash]);
	}

	/**
	 * Atomic status claim: exactly one concurrent apply wins the
	 * pending -> applying transition (conditional UPDATE).
	 */
	public function claim_import_token(string $token_hash, string $from, string $to, string $payload_json): bool
	{
		if ($from === $to) {
			$record = $this->get_import_token($token_hash);
			return null !== $record && $from === (string) ($record['status'] ?? '');
		}
		$changed = $this->wpdb->query($this->wpdb->prepare(
			"UPDATE {$this->tokens_table()} SET status = %s, payload = %s "
			. "WHERE token_hash = %s AND status = %s",
			$to, $payload_json, $token_hash, $from
		));
		return 1 === (int) $changed;
	}

	/** Delete expired token records (payload never retained past TTL). */
	public function prune_import_tokens(int $now): void
	{
		$this->wpdb->query($this->wpdb->prepare(
			"DELETE FROM {$this->tokens_table()} WHERE expires_at < %d "
			. "AND status != 'applied'",
			$now
		));
		// Applied records keep only the stripped result for
		// idempotent replay; drop them after a day.
		$this->wpdb->query($this->wpdb->prepare(
			"DELETE FROM {$this->tokens_table()} WHERE expires_at < %d",
			$now - 86400
		));
	}

	public function delete_import_token(string $token_hash): void
	{
		$this->wpdb->delete($this->tokens_table(), ['token_hash' => $token_hash]);
	}
}
