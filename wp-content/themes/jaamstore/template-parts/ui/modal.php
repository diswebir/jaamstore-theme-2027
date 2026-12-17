<?php
/**
 * Modal primitive (JS-P1-T36; plan 01/03 §5.6 + §6, top-layer contract
 * 01/02 §4.5.1). Behaviour lives in assets/js/ui/modal.js: native
 * showModal(), focus trap, focus return, backdrop/Escape close, scroll
 * lock. A second dialog (gallery) opened after this one stacks above it;
 * Escape closes only the top layer (native dialog semantics).
 * content_html is sanitized through SlotHtml (wp_kses whitelist),
 * never printed raw. Non-string $args values degrade to empty.
 * Mark the first meaningful control with data-initial-focus; for a
 * destructive confirmation set destructive=true so initial focus lands
 * on the close button instead.
 *
 * @param array{id?: string, title?: string, content_html?: string, class?: string, close_label?: string, destructive?: bool} $args
 */

declare(strict_types=1);

use JaamStore\UI\Icons;
use JaamStore\UI\SlotHtml;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_str          = static fn($value, string $default = ''): string => is_string($value) ? trim($value) : $default;
$jaam_id           = (string) preg_replace('/[^A-Za-z0-9_\-]/', '', $jaam_str($args['id'] ?? null));
$jaam_title        = $jaam_str($args['title'] ?? null);
$jaam_content_html = SlotHtml::sanitize(is_string($args['content_html'] ?? null) ? $args['content_html'] : '');
$jaam_class        = $jaam_str($args['class'] ?? null);
$jaam_close_label  = $jaam_str($args['close_label'] ?? null, 'بستن پنجره');
$jaam_destructive  = true === ($args['destructive'] ?? false);

if ('' === $jaam_id || '' === $jaam_title) {
	return; // A dialog without an accessible name must not render.
}
?>
<dialog
	class="modal<?php echo '' !== $jaam_class ? ' ' . esc_attr($jaam_class) : ''; ?>"
	id="<?php echo esc_attr($jaam_id); ?>"
	role="dialog"
	aria-modal="true"
	aria-labelledby="<?php echo esc_attr($jaam_id); ?>-title"
	<?php echo $jaam_destructive ? 'data-destructive="true"' : ''; ?>
>
	<div class="modal-inside">
		<div class="modal-title">
			<h2 id="<?php echo esc_attr($jaam_id); ?>-title"><?php echo esc_html($jaam_title); ?></h2>
			<button type="button" class="icon-button modal-close" data-modal-close aria-label="<?php echo esc_attr($jaam_close_label); ?>">
				<?php echo Icons::get('x', 22); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
			</button>
		</div>
		<div class="modal-body">
			<?php echo $jaam_content_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SlotHtml wp_kses whitelist above. ?>
		</div>
	</div>
</dialog>
