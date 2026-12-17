<?php
/**
 * Page head primitive (JS-P1-T33; plan 01/03 §5.2).
 * Unique <h1>; an empty title renders no empty <h1>.
 * action_html is sanitized through SlotHtml (wp_kses whitelist),
 * never printed raw. Non-string $args values degrade to empty.
 *
 * @param array{title?: string, description?: string, action_html?: string} $args
 */

declare(strict_types=1);

use JaamStore\UI\SlotHtml;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_str         = static fn($value): string => is_string($value) ? trim($value) : '';
$jaam_title       = $jaam_str($args['title'] ?? null);
$jaam_description = $jaam_str($args['description'] ?? null);
$jaam_action_html = SlotHtml::sanitize(is_string($args['action_html'] ?? null) ? $args['action_html'] : '');

if ('' === $jaam_title && '' === $jaam_description && '' === trim($jaam_action_html)) {
	return;
}
?>
<div class="page-head">
	<div class="page-head-text">
		<?php if ('' !== $jaam_title) : ?>
			<h1><?php echo esc_html($jaam_title); ?></h1>
		<?php endif; ?>
		<?php if ('' !== $jaam_description) : ?>
			<p><?php echo esc_html($jaam_description); ?></p>
		<?php endif; ?>
	</div>
	<?php if ('' !== trim($jaam_action_html)) : ?>
		<div class="page-head-action"><?php echo $jaam_action_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SlotHtml wp_kses whitelist above. ?></div>
	<?php endif; ?>
</div>
