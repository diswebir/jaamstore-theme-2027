<?php
/**
 * Section title primitive (JS-P1-T34; plan 01/03 §5.3).
 * "View all" link renders only with a valid destination; its arrow motion
 * is CSS-owned and removed under prefers-reduced-motion (step 2 tokens).
 * controls_html (slider controls) is sanitized through SlotHtml
 * (wp_kses whitelist), never printed raw; an invalid URL renders no
 * link at all (no href=""). Non-string $args values degrade to empty.
 *
 * @param array{title?: string, icon?: string, url?: string, link_label?: string, controls_html?: string, heading_level?: int} $args
 */

declare(strict_types=1);

use JaamStore\UI\Icons;
use JaamStore\UI\SlotHtml;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_str           = static fn($value, string $default = ''): string => is_string($value) ? trim($value) : $default;
$jaam_title         = $jaam_str($args['title'] ?? null);
$jaam_icon          = $jaam_str($args['icon'] ?? null);
$jaam_url           = esc_url($jaam_str($args['url'] ?? null));
$jaam_link_label    = $jaam_str($args['link_label'] ?? null, 'مشاهده همه');
$jaam_controls_html = SlotHtml::sanitize(is_string($args['controls_html'] ?? null) ? $args['controls_html'] : '');
$jaam_level         = 3 === ($args['heading_level'] ?? 2) ? 3 : 2;

if ('' === $jaam_title) {
	return;
}
?>
<div class="section-heading">
	<h<?php echo $jaam_level; ?>>
		<?php if ('' !== $jaam_icon) : ?>
			<?php echo Icons::get($jaam_icon, 22); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG; unknown name renders empty. ?>
		<?php endif; ?>
		<?php echo esc_html($jaam_title); ?>
	</h<?php echo $jaam_level; ?>>
	<div class="section-actions">
		<?php if ('' !== trim($jaam_controls_html)) : ?>
			<?php echo $jaam_controls_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SlotHtml wp_kses whitelist above. ?>
		<?php endif; ?>
		<?php if ('' !== $jaam_url && '' !== $jaam_link_label) : ?>
			<a class="all-link" href="<?php echo $jaam_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url() above; invalid URL renders no link. ?>">
				<?php echo esc_html($jaam_link_label); ?>
				<?php echo Icons::get('arrow-left', 18, ['class' => 'all-link-arrow']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
			</a>
		<?php endif; ?>
	</div>
</div>
