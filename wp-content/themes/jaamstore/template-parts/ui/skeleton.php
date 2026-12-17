<?php
/**
 * Loading skeleton (plan 01/03 §5.6, ADR-UX-1 in plan/00/page-state-matrix.md).
 * Same size as the content it stands in for (caller sets rows/height via
 * CSS), aria-busy on the container, no pulse under prefers-reduced-motion
 * (CSS, step 2). The reference .spin loader stays a separate element.
 *
 * @param array{rows?: int, label?: string, class?: string} $args
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
	exit;
}

$jaam_str   = static fn($value, string $default = ''): string => is_string($value) ? trim($value) : $default;
$jaam_rows  = max(1, min(12, is_int($args['rows'] ?? null) ? $args['rows'] : 3));
$jaam_label = $jaam_str($args['label'] ?? null, 'در حال بارگذاری');
$jaam_class = $jaam_str($args['class'] ?? null);
?>
<div class="jaam-skeleton<?php echo '' !== $jaam_class ? ' ' . esc_attr($jaam_class) : ''; ?>" style="--jaam-skeleton-rows: <?php echo (int) $jaam_rows; ?>" aria-busy="true" role="status" aria-label="<?php echo esc_attr($jaam_label); ?>">
	<?php for ($jaam_i = 0; $jaam_i < $jaam_rows; $jaam_i++) : ?>
		<span class="jaam-skeleton-row" aria-hidden="true"></span>
	<?php endfor; ?>
</div>
