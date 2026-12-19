<?php
/**
 * Header search combobox markup (JS-P4-T03/T06; plan 04/01 §3.2).
 * Exact ARIA structure of §3.2; behaviour lives in
 * assets/js/header-search.js. Without JS the form still works:
 * GET {shop}/?s=… (canonical `s` only — `q` is REST-only and never
 * appears in shell links/forms). Suggestion capsules come from the
 * classic panel tab 3 (search_capsules) and are plain links, not
 * listbox options; no capsules = no suggestions section, no error.
 * Placeholder from tab 3 (search_placeholder). REST base is
 * rest_url() — dynamic, never hard-coded.
 *
 * @param array{values?: array<string,mixed>, placeholder?: string,
 *              capsules?: list<string>, shop_url?: string,
 *              rest_url?: string, query?: string} $args
 */

declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Navigation\ShellNav;
use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_values = is_array($args['values'] ?? null) ? $args['values'] : null;
if (null === $jaam_values && class_exists(CoreOptions::class)) {
	$jaam_values = CoreOptions::values()['values'] ?? [];
}
$jaam_values = is_array($jaam_values) ? $jaam_values : [];

$jaam_placeholder = is_string($args['placeholder'] ?? null)
	? trim($args['placeholder']) : '';
if ('' === $jaam_placeholder && is_string($jaam_values['search_placeholder'] ?? null)) {
	$jaam_placeholder = trim($jaam_values['search_placeholder']);
}
if ('' === $jaam_placeholder) {
	$jaam_placeholder = __('جستجو در جم استور…', 'jaamstore');
}

$jaam_capsules = [];
$jaam_raw_capsules = $args['capsules'] ?? ($jaam_values['search_capsules'] ?? []);
if (is_array($jaam_raw_capsules)) {
	foreach ($jaam_raw_capsules as $jaam_capsule) {
		$jaam_label = is_array($jaam_capsule)
			? trim((string) ($jaam_capsule['label'] ?? ''))
			: trim((string) $jaam_capsule);
		if ('' !== $jaam_label) {
			$jaam_capsules[] = $jaam_label;
		}
	}
}

$jaam_shop_url = is_string($args['shop_url'] ?? null) && '' !== trim($args['shop_url'])
	? trim($args['shop_url'])
	: (class_exists(ShellNav::class)
		? ShellNav::pageUrl('shop')
		: (function_exists('home_url') ? home_url('/shop/') : '/shop/'));
$jaam_rest_url = is_string($args['rest_url'] ?? null) && '' !== trim($args['rest_url'])
	? trim($args['rest_url'])
	: (function_exists('rest_url') ? rest_url('jaamstore/v1/catalog') : '');
$jaam_query = is_string($args['query'] ?? null) ? $args['query'] : '';
?>
<form class="header-search" role="search" method="get"
	action="<?php echo esc_url($jaam_shop_url); ?>"
	data-jaam-search
	data-rest-url="<?php echo esc_url($jaam_rest_url); ?>"
	data-shop-url="<?php echo esc_url($jaam_shop_url); ?>">
	<div class="search-field">
		<button type="submit" class="search-submit" aria-label="<?php esc_attr_e('جستجو', 'jaamstore'); ?>">
			<?php echo Icons::get('search', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
		</button>
		<label class="visually-hidden" for="jaam-search-input"><?php esc_html_e('جستجوی محصول', 'jaamstore'); ?></label>
		<input id="jaam-search-input" name="s" type="text" autocomplete="off"
			role="combobox" aria-expanded="false" aria-controls="jaam-search-listbox"
			aria-autocomplete="list" aria-activedescendant=""
			placeholder="<?php echo esc_attr($jaam_placeholder); ?>"
			value="<?php echo esc_attr($jaam_query); ?>">
		<kbd aria-hidden="true">/</kbd>
		<button type="button" class="icon-button search-clear"
			aria-label="<?php esc_attr_e('پاک کردن جستجو', 'jaamstore'); ?>" hidden>
			<?php echo Icons::get('x', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
		</button>
	</div>
	<div id="jaam-search-panel" class="search-panel" hidden>
		<div data-search-suggestions>
			<?php if ([] !== $jaam_capsules) : ?>
				<p class="shell-title">
					<?php echo Icons::get('trending-up', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
					<?php esc_html_e('جستجوهای پیشنهادی', 'jaamstore'); ?>
				</p>
				<div class="search-pills">
					<?php foreach ($jaam_capsules as $jaam_capsule_label) : ?>
						<a class="search-capsule" rel="nofollow" href="<?php echo esc_url(add_query_arg('s', $jaam_capsule_label, $jaam_shop_url)); ?>"><?php echo esc_html($jaam_capsule_label); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<a class="search-all" data-search-all-products href="<?php echo esc_url($jaam_shop_url); ?>">
				<span><?php esc_html_e('همه محصولات فروشگاه', 'jaamstore'); ?></span>
				<?php echo Icons::get('arrow-left', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
			</a>
		</div>
		<div data-search-state hidden></div>
		<ul id="jaam-search-listbox" role="listbox" aria-label="<?php esc_attr_e('نتایج جستجو', 'jaamstore'); ?>"></ul>
	</div>
	<p class="visually-hidden" role="status" aria-live="polite" data-search-status></p>
</form>
