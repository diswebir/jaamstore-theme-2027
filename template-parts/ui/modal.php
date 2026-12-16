<?php
/**
 * jaamstore — دیالوگ مودال استاندارد (<dialog class="modal">)
 *
 * رفتار: باز/بسته شدن، قفل اسکرول بدنه، بستن با کلیک روی پس‌زمینه و Escape.
 *
 * استفاده:
 *   get_template_part( 'template-parts/ui/modal', null, array(
 *       'id'      => 'jaam-compare-picker',
 *       'title'   => 'انتخاب محصول برای مقایسه',
 *       'content' => '<p>…</p>',
 *       'size'    => 'wide', // اختیاری
 *   ) );
 *   سپس دکمه بازکننده: <button data-modal-open="jaam-compare-picker">…</button>
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type string $id      شناسه یکتا (الزامی).
 *     @type string $title   عنوان مودال.
 *     @type string $content HTML محتوای بدنه.
 *     @type string $size    اندازه: 'default' | 'wide' | 'full'.
 *     @type bool   $open    در صورت true بلافاصله باز می‌شود.
 * }
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$id      = isset( $args['id'] ) ? sanitize_html_class( (string) $args['id'] ) : 'jaam-modal';
$title   = isset( $args['title'] ) ? (string) $args['title'] : '';
$content = isset( $args['content'] ) ? (string) $args['content'] : '';
$size    = isset( $args['size'] ) ? (string) $args['size'] : 'default';
$open    = ! empty( $args['open'] );
$extra   = isset( $args['class'] ) ? ' ' . sanitize_html_class( (string) $args['class'] ) : '';

$size_class = 'wide' === $size ? ' modal-wide' : ( 'full' === $size ? ' modal-full' : '' );
?>
<dialog class="modal<?php echo esc_attr( $size_class . $extra ); ?>" id="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $title ); ?>"<?php echo $open ? ' open' : ''; ?>>
	<div class="modal-inside">
		<div class="modal-title">
			<h2><?php echo esc_html( $title ); ?></h2>
			<button type="button" class="icon-button" data-modal-close aria-label="<?php esc_attr_e( 'بستن پنجره', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'X', 22 ); // phpcs:ignore -- خروجی SVG امن ?>
			</button>
		</div>
		<div class="modal-body">
			<?php echo $content; // phpcs:ignore -- اسلات HTML امن ?>
		</div>
	</div>
</dialog>
<?php if ( ! defined( 'JAAMSTORE_MODAL_JS' ) ) : ?>
<?php define( 'JAAMSTORE_MODAL_JS', true ); ?>
<script>
	(function () {
		function lock(on){ document.body.style.overflow = on ? 'hidden' : ''; }
		document.addEventListener('click', function (e) {
			var opener = e.target.closest('[data-modal-open]');
			if (opener) {
				var dlg = document.getElementById(opener.getAttribute('data-modal-open'));
				if (dlg && typeof dlg.showModal === 'function') { e.preventDefault(); dlg.showModal(); lock(true); }
				return;
			}
			var dlg = e.target.closest('dialog.modal');
			if (!dlg) return;
			if (e.target.closest('[data-modal-close]') || e.target === dlg) { dlg.close(); }
		});
		document.addEventListener('close', function (e) {
			if (e.target && e.target.matches && e.target.matches('dialog.modal')) lock(false);
		}, true);
		document.addEventListener('cancel', function (e) {
			if (e.target && e.target.matches && e.target.matches('dialog.modal')) lock(false);
		}, true);
	})();
</script>
<?php endif; ?>
