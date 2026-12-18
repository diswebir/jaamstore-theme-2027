<?php
/**
 * Strict save/import validation (plan 02/01 §3, §3.2, §7.1).
 * Overflow is REJECTED, never silently truncated/clamped. Unknown
 * keys are dropped and reported. A tab validates as a whole: any
 * field error rejects the whole tab (no partial save). User-facing
 * text comes only from Support\ErrorMessages (catalog code
 * validation_failed + machine reason for the panel).
 */

declare(strict_types=1);

namespace JaamStoreCore\Options;

use JaamStoreCore\Support\ErrorMessages;

final class OptionsValidator
{
	/** Single grapheme implementation: Options\Grapheme (architect A5). */
	public static function grapheme_length(string $text): int
	{
		return Grapheme::length($text);
	}

	public static function grapheme_truncate(string $text, int $max): string
	{
		return Grapheme::truncate($text, $max);
	}

	public static function nfc(string $text): string
	{
		return Grapheme::nfc($text);
	}

	/** Persian/Arabic digits to Latin, spaces/dashes removed (phone/postal). */
	public static function normalize_digits(string $text): string
	{
		$text = strtr($text, [
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
			'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
			'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		]);
		return (string) preg_replace('/[\s\-()]+/u', '', $text);
	}

	/**
	 * Validate one tab's submitted values against current values.
	 * Fields absent from $values keep their current value. Sensitive
	 * fields (§7.1) sent by a user without manage_options are ignored
	 * BEFORE validation, current value kept, reported in warnings.
	 *
	 * @param array<string,mixed> $values submitted (may contain unknown keys)
	 * @param array<string,mixed> $current full current decoded values
	 * @return array{values: array<string,mixed>, errors: array<string,array{code:string,reason:string,message:string}>,
	 *               warnings: string[], unknown: string[]}
	 */
	public static function validate_tab(string $tab, array $values, array $current, bool $can_manage_options): array
	{
		$fields  = OptionsSchema::fields();
		$tabkeys = OptionsSchema::tab_fields($tab);
		$errors  = [];
		$warnings = [];
		$unknown = [];
		$clean   = $current;

		foreach (array_keys($values) as $key) {
			if (!in_array($key, $tabkeys, true)) {
				// Notification secret keys are refused, not merely
				// dropped (fix round 4, ADR-027d consumer): a
				// token/api-key posted to the orders tab is an
				// error the merchant sees in Persian, never a
				// silently ignored unknown key.
				if ('orders' === $tab
					&& 1 === preg_match('/token|api[_-]?key|secret|password/i', (string) $key)) {
					$errors[(string) $key] = self::error('secret_not_allowed_in_option', (string) $key);
					continue;
				}
				$unknown[] = (string) $key; // dropped + reported (§3)
			}
		}
		foreach ($tabkeys as $key) {
			if (!array_key_exists($key, $values)) {
				continue;
			}
			$def = $fields[$key];
			if (!empty($def['sensitive']) && !$can_manage_options) {
				if ($values[$key] !== ($current[$key] ?? null)) {
					$warnings[] = $key; // ignored, audited by caller (§7.1)
				}
				continue;
			}
			[$ok, $clean_value, $reason] = self::validate_value($def, $values[$key]);
			if (!$ok) {
				$errors[$key] = self::error($reason, $key);
			} else {
				$clean[$key] = $clean_value;
			}
		}
		// Cross-field registry rules (§6 tab 5 / tab 4).
		if ('shop' === $tab && !isset($errors['filter_attributes'])) {
			$seen = [];
			foreach ((array) ($clean['filter_attributes'] ?? []) as $row) {
				$slug = (string) ($row['slug'] ?? '');
				if (in_array($slug, OptionsSchema::RESERVED_FILTER_SLUGS, true) || isset($seen[$slug])) {
					$errors['filter_attributes'] = self::error('reserved_or_duplicate_slug');
					break;
				}
				$seen[$slug] = true;
			}
		}
		if ('home' === $tab && !isset($errors['home_sections'])) {
			$seen = [];
			foreach ((array) ($clean['home_sections'] ?? []) as $row) {
				$k = (string) ($row['key'] ?? '');
				if (isset($seen[$k])) {
					$errors['home_sections'] = self::error('duplicate_section');
					break;
				}
				$seen[$k] = true;
			}
		}
		return ['values' => $clean, 'errors' => $errors, 'warnings' => $warnings, 'unknown' => $unknown];
	}

	/**
	 * Validate a full settings array (import). Missing fields fall
	 * back to schema defaults; unknown keys dropped + reported.
	 *
	 * @param array<string,mixed> $values
	 * @return array{values: array<string,mixed>, errors: array<string,mixed>, warnings: string[], unknown: string[]}
	 */
	public static function validate_all(array $values, bool $can_manage_options): array
	{
		$current = OptionsSchema::defaults();
		$errors  = [];
		$warnings = [];
		$unknown = [];
		foreach (array_keys(OptionsSchema::tabs()) as $tab) {
			$subset = array_intersect_key($values, array_flip(OptionsSchema::tab_fields($tab)));
			$r = self::validate_tab($tab, $subset, $current, $can_manage_options);
			$current  = $r['values'];
			$errors  += $r['errors'];
			$warnings = array_merge($warnings, $r['warnings']);
			$unknown  = array_merge($unknown, $r['unknown']);
		}
		foreach (array_keys($values) as $key) {
			if (!isset(OptionsSchema::fields()[$key])) {
				$unknown[] = (string) $key;
			}
		}
		return ['values' => $current, 'errors' => $errors, 'warnings' => $warnings,
			'unknown' => array_values(array_unique($unknown))];
	}

	/**
	 * Field error with a merchant message. Notification codes
	 * render their dedicated catalog text at this save boundary
	 * (fix round 4, ADR-027d): invalid_email /
	 * unknown_placeholder / secret_not_allowed_in_option pass
	 * through, and the schema's generic reasons on the
	 * notification fields map to subject_length / body_length /
	 * too_many_recipients. Every other reason keeps the generic
	 * validation_failed text; the raw code never reaches the
	 * merchant as the message.
	 *
	 * @return array{code:string,reason:string,message:string}
	 */
	public static function error(string $reason, string $field = ''): array
	{
		$bare = str_contains($reason, ':')
			? substr($reason, strrpos($reason, ':') + 1) : $reason;
		$code = match (true) {
			in_array($bare, ['invalid_email', 'unknown_placeholder',
				'secret_not_allowed_in_option'], true) => $bare,
			'too_long' === $bare && 'notification_subject' === $field
				=> 'subject_length',
			'too_long' === $bare && 'notification_template' === $field
				=> 'body_length',
			'too_many_items' === $bare
				&& 'notification_recipients' === $field
				=> 'too_many_recipients',
			default => 'validation_failed',
		};
		return ['code' => 'validation_failed', 'reason' => $reason,
			'message' => ErrorMessages::message($code)];
	}

	/**
	 * @param array<string,mixed> $def
	 * @return array{0: bool, 1: mixed, 2: string} ok, clean value, reason
	 */
	public static function validate_value(array $def, mixed $value): array
	{
		switch ($def['type'] ?? 'string') {
			case 'bool':
				if (is_bool($value)) {
					return [true, $value, ''];
				}
				if (in_array($value, [0, 1, '0', '1'], true)) {
					return [true, (bool) (int) $value, ''];
				}
				return [false, null, 'invalid_bool'];
			case 'int':
				if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
					if (strlen(ltrim(ltrim(trim($value), '-'), '0')) > 18) {
						return [false, null, 'above_max']; // no silent overflow
					}
					$value = (int) trim($value);
				}
				if (!is_int($value)) {
					return [false, null, 'invalid_int'];
				}
				if (isset($def['min']) && $value < (int) $def['min']) {
					return [false, null, 'below_min'];
				}
				if (isset($def['max_int']) && $value > (int) $def['max_int']) {
					return [false, null, 'above_max']; // reject, never clamp (§3.2)
				}
				return [true, $value, ''];
			case 'enum':
				// Choices are value => Persian label in schema v2
				// (plain lists still accepted for fixtures).
				$choices = (array) ($def['choices'] ?? []);
				$values = array_is_list($choices) ? $choices : array_keys($choices);
				return is_string($value) && in_array($value, $values, true)
					? [true, $value, ''] : [false, null, 'invalid_choice'];
			case 'color':
				if ('' === $value) {
					return [true, '', ''];
				}
				return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value)
					? [true, strtolower($value), ''] : [false, null, 'invalid_color'];
			case 'email':
				if (!is_string($value)) {
					return [false, null, 'invalid_email'];
				}
				$value = trim($value);
				if ('' === $value) {
					return [true, '', ''];
				}
				if (strlen($value) > (int) ($def['max'] ?? 254) || preg_match('/[^\x00-\x7F]/', $value)
					|| false === filter_var($value, FILTER_VALIDATE_EMAIL)) {
					return [false, null, 'invalid_email'];
				}
				return [true, $value, ''];
			case 'phone':
				if (!is_string($value) && !is_int($value)) {
					return [false, null, 'invalid_phone'];
				}
				$value = self::normalize_digits((string) $value);
				if ('' === $value) {
					return [true, '', ''];
				}
				$pattern = 'mobile' === ($def['format'] ?? '') ? '/^09\d{9}$/' : '/^0\d{10}$/';
				return preg_match($pattern, $value) ? [true, $value, ''] : [false, null, 'invalid_phone'];
			case 'url':
				return self::validate_url($def, $value);
			case 'image':
				return self::validate_image($def, $value);
			case 'repeater':
				return self::validate_repeater($def, $value);
			default: // string
				return self::validate_string($def, $value);
		}
	}

	/** @param array<string,mixed> $def @return array{0:bool,1:mixed,2:string} */
	private static function validate_string(array $def, mixed $value): array
	{
		if (!is_string($value) && !is_int($value)) {
			return [false, null, 'invalid_string'];
		}
		$value = self::nfc(trim((string) $value));
		if (str_contains($value, '<') || str_contains($value, '>')) {
			return [false, null, 'html_forbidden']; // raw HTML rejected (§3.2)
		}
		$format = $def['format'] ?? '';
		if ('postal' === $format) {
			$value = self::normalize_digits($value);
			if ('' !== $value && !preg_match('/^\d{10}$/', $value)) {
				return [false, null, 'invalid_postal_code'];
			}
			return [true, $value, ''];
		}
		if ('attr_slug' === $format && '' !== $value
			&& !preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $value)) {
			return [false, null, 'invalid_slug'];
		}
		if ('filter_slug' === $format
			&& !preg_match('/^[a-z][a-z0-9_]{1,31}$/', $value)) {
			return [false, null, 'invalid_slug']; // §6 tab 5 pattern
		}
		if ('notification_template' === $format
			&& preg_match_all('/\{([a-z_]+)\}/', $value, $m)) {
			foreach ($m[1] as $placeholder) {
				// Only last-4 tracking digits, name, amount (§6 tab 6);
				// a full tracking-code placeholder does not exist.
				$allowed = class_exists('JaamStoreCore\\Notifications\\OrderNotificationSettings')
					? array_map(static fn (string $p): string => trim($p, '{}'), \JaamStoreCore\Notifications\OrderNotificationSettings::PLACEHOLDERS)
					: ['tracking_last4', 'name', 'amount'];
				if (!in_array($placeholder, $allowed, true)) {
					return [false, null, 'unknown_placeholder'];
				}
			}
		}
		if (isset($def['max']) && self::grapheme_length($value) > (int) $def['max']) {
			return [false, null, 'too_long']; // reject overflow, never truncate
		}
		return [true, $value, ''];
	}

	/** @param array<string,mixed> $def @return array{0:bool,1:mixed,2:string} */
	private static function validate_url(array $def, mixed $value): array
	{
		if (!is_string($value)) {
			return [false, null, 'invalid_url'];
		}
		$value = trim($value);
		if ('' === $value) {
			return [true, '', '']; // empty = channel hidden, not a dead link
		}
		// Stored values must be clean at rest (security S7): no
		// backslash, quotes, angle brackets, backtick, space or
		// control characters ever reach the option.
		if (strlen($value) > (int) ($def['max'] ?? 2048)
			|| preg_match('/[^\x21-\x7E]/', $value)
			|| preg_match('/[\\\\"\'<>`]/', $value)) {
			return [false, null, 'invalid_url'];
		}
		if (str_starts_with(strtolower($value), 'https://')) {
			$parts = parse_url($value);
			$host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
			if (!is_array($parts) || '' === $host
				|| isset($parts['user']) || isset($parts['pass'])
				|| !preg_match('/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+$/', $host)
				|| (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535))) {
				return [false, null, 'invalid_url'];
			}
			// Social fields are bound to their own domain: a
			// look-alike host in the Instagram slot is phishing.
			$domains = (array) ($def['domains'] ?? []);
			if ([] !== $domains) {
				$bound = false;
				foreach ($domains as $domain) {
					if ($host === $domain || str_ends_with($host, '.' . $domain)) {
						$bound = true;
						break;
					}
				}
				if (!$bound) {
					return [false, null, 'domain_not_allowed'];
				}
			}
			return [true, $value, ''];
		}
		if (!empty($def['https_only'])) {
			return [false, null, 'https_required'];
		}
		// Internal relative only: /path, ?query, #fragment. Never
		// protocol-relative //host, /\host, javascript:, data:, http:.
		if (preg_match('~^(?:/(?![/\\\\])|\?|#)[^\s]*$~', $value)) {
			return [true, $value, ''];
		}
		return [false, null, 'invalid_url'];
	}

	/** @param array<string,mixed> $def @return array{0:bool,1:mixed,2:string} */
	private static function validate_image(array $def, mixed $value): array
	{
		if (!is_array($value)) {
			return [false, null, 'invalid_image'];
		}
		$id = $value['id'] ?? 0;
		if (is_string($id) && preg_match('/^\d+$/', $id)) {
			$id = (int) $id;
		}
		if (!is_int($id) || $id < 0) {
			return [false, null, 'invalid_image'];
		}
		// Studio preset (T62 panel gallery, fix round 2): a shipped
		// theme image by relative path. Precedence: attachment
		// beats preset — a submitted pair stores the attachment
		// only, matching the metabox rule. Logo/favicon never take
		// a preset (allow_svg marks the logo; favicon is identity).
		$preset = is_string($value['preset'] ?? null) ? trim($value['preset']) : '';
		if ($id > 0) {
			$preset = '';
		}
		if ('' !== $preset && !preg_match(
			'#^(?:store/[a-z0-9][a-z0-9_-]*\.webp|fallbacks/[a-z0-9][a-z0-9-]*-(?:320|640|960)\.webp)$#',
			$preset
		)) {
			return [false, null, 'invalid_preset'];
		}
		$alt = is_string($value['alt'] ?? null) ? self::nfc(trim($value['alt'])) : '';
		if (self::grapheme_length($alt) > 160) {
			return [false, null, 'too_long']; // alt cap §3.2
		}
		$decorative = !empty($value['decorative']);
		if (($id > 0 || '' !== $preset) && '' === $alt && !$decorative) {
			return [false, null, 'alt_required']; // empty alt only if decorative
		}
		// Existing-attachment gate (security S4): SVG/animated
		// selection rejected everywhere except the logo field.
		$gate = \JaamStoreCore\Meta\AttachmentGate::check($id, !empty($def['allow_svg']));
		if (null !== $gate) {
			return [false, null, $gate];
		}
		foreach (['focal_x', 'focal_y'] as $axis) {
			$v = $value[$axis] ?? 50;
			if (is_string($v) && preg_match('/^\d+$/', $v)) {
				$v = (int) $v;
			}
			if (!is_int($v) || $v < 0 || $v > 100) {
				return [false, null, 'invalid_focal_point'];
			}
			$value[$axis] = $v;
		}
		return [true, ['id' => $id, 'preset' => $preset, 'alt' => $alt,
			'decorative' => $decorative,
			'focal_x' => $value['focal_x'], 'focal_y' => $value['focal_y']], ''];
	}

	/** @param array<string,mixed> $def @return array{0:bool,1:mixed,2:string} */
	private static function validate_repeater(array $def, mixed $value): array
	{
		if (!is_array($value)) {
			return [false, null, 'invalid_repeater'];
		}
		$value = array_values($value);
		if (count($value) > (int) ($def['max_items'] ?? PHP_INT_MAX)) {
			return [false, null, 'too_many_items']; // reject, never drop extras
		}
		$clean = [];
		foreach ($value as $item) {
			if (!is_array($item)) {
				return [false, null, 'invalid_item'];
			}
			$row = [];
			foreach (($def['item'] ?? []) as $sub_key => $sub_def) {
				$sub_value = array_key_exists($sub_key, $item)
					? $item[$sub_key] : OptionsSchema::expand_default($sub_def);
				[$ok, $clean_sub, $reason] = self::validate_value($sub_def, $sub_value);
				if (!$ok) {
					return [false, null, $sub_key . ':' . $reason];
				}
				$row[$sub_key] = $clean_sub;
			}
			$clean[] = $row;
		}
		return [true, $clean, ''];
	}
}
