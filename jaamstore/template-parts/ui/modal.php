<?php
/**
 * دیالوگ مودال استاندارد (Modal رفرنس — ui.tsx) به صورت <dialog class="modal">.
 *
 * $args:
 *  - id: شناسه دیالوگ (برای data-jaam-open)
 *  - title: عنوان هدر مودال
 *  - class: کلاس اضافه (مثلاً image-viewer)
 *  - content_html: محتوای داخل مودال (HTML خود قالب)
 *
 * رفتار باز/بسته و قفل اسکرول در assets/js/ui.js است (JaamUI).
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$modal_id     = isset( $args['id'] ) ? (string) $args['id'] : '';
$modal_title  = isset( $args['title'] ) ? (string) $args['title'] : '';
$class        = isset( $args['class'] ) ? (string) $args['class'] : '';
$content_html = isset( $args['content_html'] ) ? (string) $args['content_html'] : '';
?>
<dialog class="modal<?php echo '' !== $class ? ' ' . esc_attr( $class ) : ''; ?>"<?php echo '' !== $modal_id ? ' id="' . esc_attr( $modal_id ) . '"' : ''; ?> aria-label="<?php echo esc_attr( $modal_title ); ?>">
	<div class="modal-inside">
		<div class="modal-title">
			<h2><?php echo esc_html( $modal_title ); ?></h2>
			<button type="button" class="icon-button" data-jaam-close aria-label="<?php esc_attr_e( 'بستن پنجره', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'x', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود. ?>
			</button>
		</div>
		<?php if ( '' !== $content_html ) : ?>
			<?php echo $content_html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML خود قالب. ?>
		<?php endif; ?>
	</div>
</dialog>
