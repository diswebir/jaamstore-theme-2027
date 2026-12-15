<?php
/**
 * jaamstore — اعلان سراسری (.toast)
 *
 * نمایش پیام‌های وضعیت در پایین صفحه به مدت ۲.۲۵ ثانیه.
 * فراخوانی از هر نقطه سایت:  window.JaamStore.toast('پیام شما')
 *
 * استفاده (یک بار در footer):
 *   get_template_part( 'template-parts/ui/toast' );
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="toast" role="status" aria-live="polite" hidden>
	<?php echo Icons::get( 'Check', 18 ); // phpcs:ignore -- خروجی SVG امن ?>
	<span class="toast-text"></span>
</div>
<?php if ( ! defined( 'JAAMSTORE_TOAST_JS' ) ) : ?>
<?php define( 'JAAMSTORE_TOAST_JS', true ); ?>
<script>
	(function () {
		window.JaamStore = window.JaamStore || {};
		var box = document.querySelector('.toast');
		var timer = null;
		window.JaamStore.toast = function (message) {
			if (!box || !message) return;
			box.querySelector('.toast-text').textContent = message;
			box.hidden = false;
			clearTimeout(timer);
			timer = setTimeout(function () { box.hidden = true; }, 2250);
		};
	})();
</script>
<?php endif; ?>
