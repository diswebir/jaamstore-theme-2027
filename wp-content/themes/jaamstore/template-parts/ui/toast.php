<?php
/**
 * Toast container (JS-P1-T37; plan 01/03 §6, top-layer 01/02 §4.5.1).
 * One replace-single node, adopted by assets/js/ui/toast.js. popover=
 * "manual" so showPopover() after a dialog puts it in the top layer
 * above the modal/gallery; --z-toast covers only the normal layer.
 * Message text is set by JS via textContent (never innerHTML) and error
 * texts come from the phase-8 catalog, not from callers inventing copy.
 *
 * NOTE for integration: this file and skeleton.php extend the 00/02 §3
 * tree (which lists modal.php as the last ui part); sync the tree.
 */

declare(strict_types=1);

use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
	exit;
}
?>
<div class="toast" id="jaam-toast" popover="manual" role="status" aria-live="polite" hidden>
	<?php
	// Both state icons render; globals.css shows check for status and
	// info for .toast--error — an error must not carry a success tick
	// (audit r3 UX §4). No alert-triangle exists in the registry.
	echo Icons::get('check', 18, ['class' => 'toast-icon toast-icon--success']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG.
	echo Icons::get('info', 18, ['class' => 'toast-icon toast-icon--error']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG.
	?>
	<span class="toast-message"></span>
	<button type="button" class="toast-action" hidden></button>
	<button type="button" class="toast-close" aria-label="<?php echo esc_attr__('بستن پیام', 'jaamstore'); ?>">
		<?php echo Icons::get('x', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
	</button>
</div>
