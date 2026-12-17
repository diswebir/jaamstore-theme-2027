<?php
/**
 * Breadcrumb primitive (JS-P1-T33; plan 01/03 §5.1).
 *
 * Caller supplies the hierarchy (WooCommerce category / magazine trail);
 * this part runs no query. Last item is always the current page.
 *
 * @param array{items?: array<int, string|array{0: string, 1?: string}|array{label: string, url?: string}>, home_label?: string, home_url?: string} $args
 */

declare(strict_types=1);

use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_str        = static fn($value, string $default = ''): string => is_string($value) ? trim($value) : $default;
$jaam_raw        = is_array($args['items'] ?? null) ? array_values($args['items']) : [];
$jaam_home_label = $jaam_str($args['home_label'] ?? null, 'خانه');
$jaam_home_url   = esc_url($jaam_str($args['home_url'] ?? null, '/'));
// Drop empty-label items BEFORE choosing the current page: an empty
// last item must not swallow aria-current (fix round 1), and an
// intermediate item without a URL is plain text, never "current".
$jaam_items = [];
foreach ($jaam_raw as $jaam_item) {
	if (is_array($jaam_item)) {
		$jaam_label = $jaam_str($jaam_item['label'] ?? $jaam_item[0] ?? null);
		// Invalid URL (javascript:, data:) becomes '' => plain text, no href="".
		$jaam_url   = esc_url($jaam_str($jaam_item['url'] ?? $jaam_item[1] ?? null));
	} else {
		$jaam_label = $jaam_str($jaam_item);
		$jaam_url   = '';
	}
	if ('' !== $jaam_label) {
		$jaam_items[] = ['label' => $jaam_label, 'url' => $jaam_url];
	}
}
$jaam_last = count($jaam_items) - 1;
?>
<nav class="crumbs" aria-label="<?php echo esc_attr__('مسیر صفحه', 'jaamstore'); ?>">
	<?php if ('' !== $jaam_home_label && '' !== $jaam_home_url) : ?>
		<a class="crumbs-item" href="<?php echo $jaam_home_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url() above. ?>"<?php echo $jaam_last < 0 ? ' aria-current="page"' : ''; ?>><?php echo esc_html($jaam_home_label); ?></a>
	<?php endif; ?>
	<?php foreach ($jaam_items as $jaam_i => $jaam_item) : ?>
		<span>
			<?php echo Icons::get('chevron-left', 14); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG, attrs whitelisted in Icons. ?>
			<?php if ($jaam_i === $jaam_last) : ?>
				<span aria-current="page"><?php echo esc_html($jaam_item['label']); ?></span>
			<?php elseif ('' === $jaam_item['url']) : ?>
				<span><?php echo esc_html($jaam_item['label']); ?></span>
			<?php else : ?>
				<a class="crumbs-item" href="<?php echo $jaam_item['url']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url() above. ?>"><?php echo esc_html($jaam_item['label']); ?></a>
			<?php endif; ?>
		</span>
	<?php endforeach; ?>
</nav>
