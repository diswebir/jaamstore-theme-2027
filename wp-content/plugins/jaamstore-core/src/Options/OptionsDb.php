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

interface OptionsDb
{
	/** Raw option_value of jaamstore_options, or null when absent. */
	public function raw_option(): ?string;

	/**
	 * Atomic compare-and-swap: replace the raw value only if it still
	 * equals $expected (null = row must still be absent).
	 * Returns true iff exactly one row won.
	 */
	public function cas_update(string $new_raw, ?string $expected_raw): bool;

	/** Insert a revision row (previous raw value); returns its id. */
	public function insert_revision(string $tab, int $user_id, int $revision_number, ?string $raw, string $created_at): int;

	/** @return array<int,array<string,mixed>> newest first */
	public function list_revisions(int $limit): array;

	/** @return array<string,mixed>|null */
	public function get_revision(int $id): ?array;

	/** Keep only the newest $keep revisions (§4.1 cap = 5). */
	public function prune_revisions(int $keep): void;

	/**
	 * Run $fn in one DB transaction; roll back on false/exception.
	 *
	 * @template T
	 * @param callable(): T $fn
	 * @return T
	 */
	public function transaction(callable $fn): mixed;

	/** Store an import apply-token record keyed by token hash (§4.3). */
	public function save_import_token(string $token_hash, string $payload_json, int $expires_at): void;

	/** @return array<string,mixed>|null decoded token record */
	public function get_import_token(string $token_hash): ?array;

	/** Update a token record (status transitions). */
	public function update_import_token(string $token_hash, string $payload_json): void;
}
