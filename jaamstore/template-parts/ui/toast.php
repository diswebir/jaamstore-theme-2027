<?php
/**
 * اعلان سراسری Toast (۲٫۲۵ ثانیه، پایین صفحه) — رندر اولیه؛ پیام با JaamUI.toast در ui.js.
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;
?>
<div class="toast" id="jaam-toast" role="status" aria-live="polite" hidden>
	<?php echo Icons::get( 'check', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
	<span class="toast-message"></span>
</div>
