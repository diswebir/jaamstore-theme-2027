<?php
/**
 * Header brand (JS-P4-T01; plan 04/01 §3.1.2).
 * Logo + brand name come from the classic panel (tab 1: logo_image /
 * brand_name); empty logo falls back to the diamond brand mark.
 * Fixed width/height on the mark keeps CLS at zero. The link target
 * is home_url(), never a hard-coded path.
 *
 * @param array{values?: array<string,mixed>, name?: string,
 *              logo_url?: string, home_url?: string} $args
 */

declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_values = is_array($args['values'] ?? null) ? $args['values'] : null;
if (null === $jaam_values && class_exists(CoreOptions::class)) {
	$jaam_values = CoreOptions::values()['values'] ?? [];
}
$jaam_values = is_array($jaam_values) ? $jaam_values : [];

$jaam_name = is_string($args['name'] ?? null) ? trim($args['name']) : '';
if ('' === $jaam_name && is_string($jaam_values['brand_name'] ?? null)) {
	$jaam_name = trim($jaam_values['brand_name']);
}
if ('' === $jaam_name && function_exists('get_bloginfo')) {
	$jaam_name = trim((string) get_bloginfo('name'));
}

$jaam_logo_url = is_string($args['logo_url'] ?? null) ? trim($args['logo_url']) : '';
$jaam_logo_srcset = is_string($args['logo_srcset'] ?? null) ? trim($args['logo_srcset']) : '';
if ('' === $jaam_logo_url) {
	$jaam_logo = is_array($jaam_values['logo_image'] ?? null)
		? $jaam_values['logo_image'] : [];
	$jaam_logo_id = (int) ($jaam_logo['id'] ?? 0);
	if ($jaam_logo_id > 0 && function_exists('wp_get_attachment_image_url')) {
		// 52x47 slot: thumbnail + srcset, never the 300px
		// medium on every page (phase-4 fix round 1, SEO 5).
		$jaam_logo_url = (string) (wp_get_attachment_image_url($jaam_logo_id, 'thumbnail') ?: '');
		$jaam_logo_srcset = function_exists('wp_get_attachment_image_srcset')
			? (string) (wp_get_attachment_image_srcset($jaam_logo_id, 'thumbnail') ?: '') : '';
	}
}

$jaam_home = is_string($args['home_url'] ?? null) && '' !== trim($args['home_url'])
	? trim($args['home_url'])
	: (function_exists('home_url') ? home_url('/') : '/');

// Icons::brand() owns logo-URL origin checks + fixed dimensions.
echo Icons::brand([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Icons::brand().
	'logo_url'   => $jaam_logo_url,
	'logo_srcset' => $jaam_logo_srcset,
	'name'       => $jaam_name,
	'home_url'   => $jaam_home,
	'aria_label' => '' !== $jaam_name
		? sprintf(
			/* translators: %s: store name. */
			__('%s — صفحه اصلی', 'jaamstore'),
			$jaam_name
		)
		: __('صفحه اصلی', 'jaamstore'),
]);
