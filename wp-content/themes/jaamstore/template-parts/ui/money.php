<?php
/**
 * Money primitive (JS-P1-T35; plan 01/03 §5.5).
 *
 * The ONLY place price formatting and rial->toman conversion happen;
 * formatting prices elsewhere in templates is a review reject.
 * Three distinct states: priced (including a real zero), empty/invalid
 * (renders nothing) and inquiry (never prints "۰ تومان", and an empty
 * inquiry label falls back to the default label instead of blank).
 * Latin, Persian and Arabic-Indic digit input are all accepted; output
 * is uniformly Persian with the fa-IR thousands separator (٬), matching
 * refrence formatPrice (Intl.NumberFormat('fa-IR')).
 *
 * Strict input contract (fix round 1, merchant D1 / security S-5):
 * corrupt data renders NOTHING, never a fake price. amount must be
 * int|float|numeric-string (bool/array/object/null, exponent strings,
 * negatives, NaN/INF are invalid). currency is a whitelist only:
 * 'toman'|'IRT'|'تومان' or 'rial'|'IRR'|'ریال' (the plan names the Woo
 * unit «ریال», so the Persian word converts; 'rials', 'USD', '' and any
 * other unit render nothing instead of silently assuming toman).
 * state must be 'price'|'inquiry'|'empty' (case-insensitive); an
 * unknown state renders nothing. Arithmetic is exact decimal-string
 * math (no float cast), and a final amount over 15 integer digits is
 * corrupt data, not a price: nothing renders instead of a silently
 * overflowed/wrong number.
 *
 * Float ruling (fix round 2, S2-8): a float is read through its
 * shortest round-trip decimal representation (the value the caller
 * wrote: 0.4999999999 stays 0.4999999999 and rounds DOWN to 0, it is
 * not pre-rounded to 0.500000 by a fixed-precision format). String
 * ruling: '.5' and '5.' are accepted as 0.5 / 5; thousands grouping,
 * when separators are present, must be real grouping (first group
 * 1-3 digits, then groups of 3) — '5,00,0' is corrupt, not 5000.
 *
 * @param array{amount?: int|float|string|null, currency?: string, state?: string, inquiry_label?: string, class?: string} $args
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
	exit;
}

$jaam_str = static fn($value): ?string => is_string($value) ? $value : null;

// --- state -------------------------------------------------------------
$jaam_state_raw = $args['state'] ?? 'price';
$jaam_state     = is_string($jaam_state_raw) ? strtolower(trim($jaam_state_raw)) : '';
if (!in_array($jaam_state, ['price', 'inquiry', 'empty'], true)) {
	return; // Unknown/corrupt state: never guess a priced rendering.
}
if ('empty' === $jaam_state) {
	return;
}
if ('inquiry' === $jaam_state) {
	$jaam_label = trim($jaam_str($args['inquiry_label'] ?? null) ?? '');
	if ('' === $jaam_label) {
		$jaam_label = 'استعلام قیمت';
	}
	echo '<span class="money money--inquiry">' . esc_html($jaam_label) . '</span>';
	return;
}

// --- currency whitelist -------------------------------------------------
$jaam_currency_raw = $args['currency'] ?? 'toman';
$jaam_currency     = is_string($jaam_currency_raw) ? trim($jaam_currency_raw) : '';
$jaam_is_rial      = in_array($jaam_currency, ['rial', 'IRR', 'ریال'], true)
	|| in_array(strtolower($jaam_currency), ['rial', 'irr'], true);
$jaam_is_toman     = in_array($jaam_currency, ['toman', 'IRT', 'تومان'], true)
	|| in_array(strtolower($jaam_currency), ['toman', 'irt'], true);
if (!$jaam_is_rial && !$jaam_is_toman) {
	return; // Unknown unit: a 10x-wrong price is worse than no price.
}

// --- amount -> exact decimal string "INT[.FRAC]" ------------------------
$jaam_amount = $args['amount'] ?? null;
if (is_int($jaam_amount)) {
	if ($jaam_amount < 0) {
		return;
	}
	$jaam_decimal = (string) $jaam_amount;
} elseif (is_float($jaam_amount)) {
	if (!is_finite($jaam_amount) || $jaam_amount < 0 || $jaam_amount > 9999999999999999.0) {
		return; // Overflow/precision guard: beyond this a float lies.
	}
	// Negative zero is zero (fix round 3, merchant N1 / S3-7):
	// -0.0 < 0 is false and json_encode(-0.0) is "-0", which used
	// to print «-۰ تومان» (and «- تومان» in rial). Normalise first.
	if (0.0 === $jaam_amount) {
		$jaam_amount = 0.0;
	}
	// Shortest round-trip decimal (json_encode honours
	// serialize_precision=-1): exact value as written, no fixed
	// 6-digit pre-rounding (S2-8: 0.4999999999 must round down).
	$jaam_decimal = json_encode($jaam_amount);
	if (!is_string($jaam_decimal)) {
		return;
	}
	if (str_contains($jaam_decimal, 'e') || str_contains($jaam_decimal, 'E')) {
		// Expand exponent form (1.0e-7, 1.0e+15) to a plain decimal
		// string by shifting the point; digits stay exact.
		[$jaam_mantissa, $jaam_exponent] = preg_split('/[eE]/', $jaam_decimal);
		$jaam_exponent = (int) $jaam_exponent;
		[$jaam_int_part, $jaam_frac_part] = array_pad(explode('.', $jaam_mantissa, 2), 2, '');
		$jaam_digits = $jaam_int_part . $jaam_frac_part;
		$jaam_point  = strlen($jaam_int_part) + $jaam_exponent;
		if ($jaam_point <= 0) {
			$jaam_decimal = '0.' . str_repeat('0', -$jaam_point) . $jaam_digits;
		} elseif ($jaam_point >= strlen($jaam_digits)) {
			$jaam_decimal = $jaam_digits . str_repeat('0', $jaam_point - strlen($jaam_digits));
		} else {
			$jaam_decimal = substr($jaam_digits, 0, $jaam_point)
				. '.' . substr($jaam_digits, $jaam_point);
		}
	}
	if (str_contains($jaam_decimal, '.')) {
		$jaam_decimal = rtrim(rtrim($jaam_decimal, '0'), '.');
	}
	$jaam_decimal = '' === $jaam_decimal ? '0' : $jaam_decimal;
} elseif (is_string($jaam_amount)) {
	$jaam_normalized = strtr(trim($jaam_amount), [
		'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
		'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
		'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
		'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		'٬' => ',', ' ' => '', "\u{00A0}" => '', '٫' => '.',
	]);
	// Thousands grouping, when present, must be real grouping
	// (S2-8): '5,00,0' is corrupt data, not 5000. Grouping applies
	// to the integer part only.
	if (str_contains($jaam_normalized, ',')) {
		$jaam_int_raw = explode('.', $jaam_normalized, 2)[0];
		if (!preg_match('/^\+?\d{1,3}(?:,\d{3})+$/', $jaam_int_raw)) {
			return;
		}
		$jaam_normalized = str_replace(',', '', $jaam_normalized);
	}
	if (!preg_match('/^\+?(?:(\d+)(?:\.(\d*))?|\.(\d+))$/', $jaam_normalized, $jaam_m)) {
		return; // '', 'abc', '-5', '1e30', '1.2.3', '.': corrupt, renders nothing.
	}
	// '.5' is 0.5 and '5.' is 5 (S2-8 ruling). Leading zeros do not
	// count toward the length cap: 000...005 is five, not corrupt.
	$jaam_int_digits = ltrim($jaam_m[1] ?? '', '0');
	$jaam_frac_digits = ($jaam_m[2] ?? '') !== '' ? $jaam_m[2] : ($jaam_m[3] ?? '');
	if (strlen($jaam_int_digits) + strlen($jaam_frac_digits) > 40) {
		return;
	}
	$jaam_decimal = ('' === $jaam_int_digits ? '0' : $jaam_int_digits)
		. ('' !== $jaam_frac_digits ? '.' . $jaam_frac_digits : '');
} else {
	return; // null/bool/array/object: empty or corrupt, never 0/1 تومان.
}

// --- rial -> toman (divide by 10, exact decimal shift) ------------------
if ($jaam_is_rial) {
	[$jaam_int, $jaam_frac] = array_pad(explode('.', $jaam_decimal, 2), 2, '');
	$jaam_digits  = ltrim($jaam_int, '0');
	$jaam_decimal = (strlen($jaam_digits) > 1 ? substr($jaam_digits, 0, -1) : '0')
		. '.' . ('' === $jaam_digits ? '0' : substr($jaam_digits, -1)) . $jaam_frac;
}

// --- round half-up to whole toman, exact string increment ---------------
[$jaam_int, $jaam_frac] = array_pad(explode('.', $jaam_decimal, 2), 2, '');
$jaam_int = ltrim($jaam_int, '0');
$jaam_int = '' === $jaam_int ? '0' : $jaam_int;
if ('' !== $jaam_frac && $jaam_frac[0] >= '5') {
	$jaam_i = strlen($jaam_int) - 1;
	while ($jaam_i >= 0 && '9' === $jaam_int[$jaam_i]) {
		$jaam_int[$jaam_i] = '0';
		$jaam_i--;
	}
	if ($jaam_i < 0) {
		$jaam_int = '1' . $jaam_int;
	} else {
		$jaam_int[$jaam_i] = (string) ((int) $jaam_int[$jaam_i] + 1);
	}
}
if (strlen($jaam_int) > 15) {
	return; // > 999,999,999,999,999 تومان is corrupt data, not a price.
}

// --- Persian grouping ----------------------------------------------------
$jaam_grouped   = strrev(implode(',', str_split(strrev($jaam_int), 3)));
$jaam_formatted = strtr($jaam_grouped, [
	'0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
	'5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
	',' => '٬',
]);
$jaam_class = trim($jaam_str($args['class'] ?? null) ?? '');
?>
<span class="money<?php echo '' !== $jaam_class ? ' ' . esc_attr($jaam_class) : ''; ?>"><b><?php echo esc_html($jaam_formatted); ?></b> <small><?php echo esc_html__('تومان', 'jaamstore'); ?></small></span>
