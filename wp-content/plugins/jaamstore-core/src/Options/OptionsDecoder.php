<?php
/**
 * Malformed-data decoder (plan 02/01 §3.1, README C4): corrupt
 * option data degrades to schema defaults per field + log, never a
 * fatal. A bad repeater item is dropped, siblings survive. Any
 * forced truncation is explicit: warning carries field + before /
 * after grapheme lengths (no silent cut, §3.2).
 */

declare(strict_types=1);

namespace JaamStoreCore\Options;

final class OptionsDecoder
{
	/** @var null|callable(string, array<string,mixed>): void */
	private $logger;

	/** @param null|callable(string, array<string,mixed>): void $logger */
	public function __construct(?callable $logger = null)
	{
		$this->logger = $logger;
	}

	/**
	 * @param mixed $raw raw wp_options value (JSON string) or null
	 * @return array{values: array<string,mixed>, revision: int, schema_version: int,
	 *               corrupted: bool, warnings: array<int,array<string,mixed>>}
	 */
	public function decode(mixed $raw): array
	{
		$defaults = OptionsSchema::defaults();
		if (null === $raw || '' === $raw) {
			return ['values' => $defaults, 'revision' => 0,
				'schema_version' => OptionsSchema::SCHEMA_VERSION,
				'corrupted' => false, 'blocked' => false, 'warnings' => []];
		}
		$warnings = [];
		$data = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
		if (!is_array($data) || !isset($data['values']) || !is_array($data['values'])) {
			$this->log('options_corrupt_root', []);
			// Blocked: writes must refuse until rollback/migration;
			// defaults are display-only, never committed over data.
			return ['values' => $defaults, 'revision' => 0,
				'schema_version' => OptionsSchema::SCHEMA_VERSION, 'corrupted' => true,
				'blocked' => true,
				'warnings' => [['field' => '*', 'reason' => 'corrupt_root']]];
		}
		$revision = is_int($data['revision'] ?? null) && $data['revision'] >= 0 ? $data['revision'] : 0;
		$version  = is_int($data['schema_version'] ?? null) ? $data['schema_version'] : 0;
		$migratedFrom = null;
		if ($version !== OptionsSchema::SCHEMA_VERSION) {
			// T51 migration mechanism (fix round 3): a known older
			// version migrates step by step through migrateValues()
			// and reads normally (the next commit stamps the new
			// version; the revision token still covers the raw).
			// Unknown/newer versions stay blocked — no silent
			// guessing on data this build does not understand (§3).
			$migrated = self::migrateValues(
				(array) $data['values'], $version, OptionsSchema::SCHEMA_VERSION);
			if (null === $migrated) {
				$warnings[] = ['field' => '*', 'reason' => 'schema_version_mismatch', 'found' => $version];
				$this->log('options_schema_version_mismatch', ['found' => $version]);
				return ['values' => $defaults, 'revision' => $revision,
					'schema_version' => $version, 'corrupted' => true,
					'blocked' => true, 'warnings' => $warnings];
			}
			$migratedFrom = $version;
			$data['values'] = $migrated['values'];
			$warnings = array_merge($warnings, $migrated['warnings']);
			$warnings[] = ['field' => '*', 'reason' => 'schema_migrated',
				'from' => $version, 'to' => OptionsSchema::SCHEMA_VERSION];
			$this->log('options_schema_migrated',
				['from' => $version, 'to' => OptionsSchema::SCHEMA_VERSION]);
			$version = OptionsSchema::SCHEMA_VERSION;
		}
		$values = $defaults;
		foreach ($data['values'] as $key => $value) {
			$def = OptionsSchema::fields()[$key] ?? null;
			if (null === $def) {
				$warnings[] = ['field' => (string) $key, 'reason' => 'unknown_key'];
				continue;
			}
			[$ok, $clean, $field_warnings] = $this->decode_field($def, $value);
			$warnings = array_merge($warnings, $field_warnings);
			if ($ok) {
				$values[$key] = $clean;
			} else {
				$warnings[] = ['field' => (string) $key, 'reason' => 'invalid_type_default_used'];
				$this->log('options_field_default_used', ['field' => (string) $key]);
			}
		}
		$corrupted = array_filter($warnings,
			static fn (array $w): bool => 'schema_migrated' !== ($w['reason'] ?? ''));
		return ['values' => $values, 'revision' => $revision,
			'schema_version' => $version, 'corrupted' => [] !== $corrupted,
			'blocked' => false, 'migrated_from' => $migratedFrom,
			'warnings' => $warnings];
	}

	/**
	 * Schema migration steps (T51): pure value transforms from
	 * one version to the next. A version bump without a step
	 * here blocks reads instead of guessing — that gate is the
	 * mechanism, tested v1->v2 and missing-step alike.
	 *
	 * @param array<string,mixed> $values
	 * @return array{values:array<string,mixed>,warnings:array<int,array<string,mixed>>}|null
	 *         null when no step chain exists (unknown/newer)
	 */
	public static function migrateValues(array $values, int $from, int $to): ?array
	{
		if ($from === $to) {
			return ['values' => $values, 'warnings' => []];
		}
		if ($from < 1 || $from > $to) {
			return null;
		}
		$warnings = [];
		for ($v = $from; $v < $to; $v++) {
			$step = self::migrationStep($v);
			if (null === $step) {
				return null;
			}
			[$values, $stepWarnings] = $step($values);
			$warnings = array_merge($warnings, $stepWarnings);
		}
		return ['values' => $values, 'warnings' => $warnings];
	}

	/** @return null|callable(array<string,mixed>):array{0:array<string,mixed>,1:array<int,array<string,mixed>>} */
	private static function migrationStep(int $fromVersion): ?callable
	{
		return match ($fromVersion) {
			// v1 -> v2: descriptions/enum labels moved into core;
			// values shape unchanged. Carry known fields, fill
			// defaults for anything absent, drop unknown keys
			// with a warning (never silently keep them).
			1 => static function (array $values): array {
				$warnings = [];
				$out = OptionsSchema::defaults();
				foreach ($values as $key => $value) {
					if (!isset(OptionsSchema::fields()[$key])) {
						$warnings[] = ['field' => (string) $key,
							'reason' => 'unknown_key'];
						continue;
					}
					$out[$key] = $value;
				}
				return [$out, $warnings];
			},
			default => null,
		};
	}

	/**
	 * @param array<string,mixed> $def
	 * @return array{0: bool, 1: mixed, 2: array<int,array<string,mixed>>}
	 */
	private function decode_field(array $def, mixed $value): array
	{
		// Over-cap stored text: explicit truncation + warning (§3.2).
		if ('string' === ($def['type'] ?? '') && is_string($value) && isset($def['max'])
			&& empty($def['format'])) {
			$len = OptionsValidator::grapheme_length($value);
			if ($len > (int) $def['max']) {
				$cut = OptionsValidator::grapheme_truncate($value, (int) $def['max']);
				$this->log('options_field_truncated', ['field' => $def['key'] ?? '?',
					'before' => $len, 'after' => (int) $def['max']]);
				return [true, $cut, [['field' => (string) ($def['key'] ?? '?'),
					'reason' => 'truncated', 'before' => $len, 'after' => (int) $def['max']]]];
			}
		}
		if ('repeater' === ($def['type'] ?? '')) {
			if (!is_array($value)) {
				return [false, null, []];
			}
			$warnings = [];
			$items = [];
			foreach (array_values($value) as $item) {
				if (!is_array($item)) {
					$warnings[] = ['field' => (string) ($def['key'] ?? '?'), 'reason' => 'bad_item_dropped'];
					continue; // bad item dropped, siblings survive (§3.1)
				}
					// Over-cap nested text: explicit truncation with
				// field + before/after lengths (§3.1/§3.2), item kept.
				$item = $this->truncate_item_strings(
					(string) ($def['key'] ?? '?'), (array) ($def['item'] ?? []), $item, $warnings
				);
				[$ok, $clean] = OptionsValidator::validate_value(
					['type' => 'repeater', 'max_items' => PHP_INT_MAX, 'item' => $def['item'] ?? []],
					[$item]
				);
				if ($ok) {
					$items[] = $clean[0];
				} else {
					$warnings[] = ['field' => (string) ($def['key'] ?? '?'), 'reason' => 'bad_item_dropped'];
				}
			}
			$max = (int) ($def['max_items'] ?? PHP_INT_MAX);
			if (count($items) > $max) {
				$warnings[] = ['field' => (string) ($def['key'] ?? '?'), 'reason' => 'truncated',
					'before' => count($items), 'after' => $max];
				$items = array_slice($items, 0, $max);
			}
			return [true, $items, $warnings];
		}
		[$ok, $clean] = OptionsValidator::validate_value($def, $value);
		return [$ok, $clean, []];
	}

	/**
	 * Recursively truncate over-cap stored strings inside a
	 * repeater item, warning per cut with before/after lengths.
	 *
	 * @param array<string,mixed> $item_schema
	 * @param array<string,mixed> $item
	 * @param array<int,array<string,mixed>> $warnings
	 * @return array<string,mixed>
	 */
	private function truncate_item_strings(string $field, array $item_schema, array $item, array &$warnings): array
	{
		foreach ($item_schema as $sub_key => $sub_def) {
			if (!array_key_exists($sub_key, $item)) {
				continue;
			}
			if ('repeater' === ($sub_def['type'] ?? '') && is_array($item[$sub_key])) {
				foreach ($item[$sub_key] as $i => $sub_item) {
					if (is_array($sub_item)) {
						$item[$sub_key][$i] = $this->truncate_item_strings(
							$field . '.' . $sub_key, (array) ($sub_def['item'] ?? []), $sub_item, $warnings
						);
					}
				}
				continue;
			}
			if ('string' === ($sub_def['type'] ?? '') && is_string($item[$sub_key])
				&& isset($sub_def['max']) && empty($sub_def['format'])) {
				$len = OptionsValidator::grapheme_length($item[$sub_key]);
				if ($len > (int) $sub_def['max']) {
					$warnings[] = ['field' => $field . '.' . $sub_key,
						'reason' => 'truncated', 'before' => $len,
						'after' => (int) $sub_def['max']];
					$item[$sub_key] = OptionsValidator::grapheme_truncate(
						$item[$sub_key], (int) $sub_def['max']
					);
				}
			}
		}
		return $item;
	}

	/** @param array<string,mixed> $context */
	private function log(string $event, array $context): void
	{
		if (null !== $this->logger) {
			($this->logger)($event, $context);
			return;
		}
		error_log('[jaamstore-core] ' . $event . ' ' . (string) json_encode($context));
	}
}
