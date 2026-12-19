<?php
/**
 * سرتیتر بخش‌ها (SectionTitle رفرنس — ui.tsx).
 *
 * $args:
 *  - title: عنوان بخش
 *  - icon: نام آیکون Lucide کنار عنوان (اختیاری؛ میان‌بُر icon_html)
 *  - icon_size: اندازه آیکون (پیش‌فرض ۲۰)
 *  - icon_html: SVG از پیش رندرشده آیکون کنار عنوان (اختیاری؛ بر icon مقدم است)
 *  - href: لینک «مشاهده همه» (اختیاری)
 *  - label: متن لینک (پیش‌فرض «مشاهده همه»)
 *  - actions_html: کنترل‌های اضافه (مثلاً فلش‌های ریل) — HTML خود قالب.
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$section_title = isset( $args['title'] ) ? (string) $args['title'] : '';
$icon_html     = isset( $args['icon_html'] ) ? (string) $args['icon_html'] : '';
if ( '' === $icon_html && isset( $args['icon'] ) && '' !== (string) $args['icon'] ) {
	$icon_html = Icons::get( (string) $args['icon'], isset( $args['icon_size'] ) ? (int) $args['icon_size'] : 20 );
}
$href         = isset( $args['href'] ) ? (string) $args['href'] : '';
$label        = isset( $args['label'] ) ? (string) $args['label'] : __( 'مشاهده همه', 'jaamstore' );
$actions_html = isset( $args['actions_html'] ) ? (string) $args['actions_html'] : '';
?>
<div class="section-heading">
	<h2>
		<?php if ( '' !== $icon_html ) : ?>
			<?php echo $icon_html; // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<?php endif; ?>
		<?php echo esc_html( $section_title ); ?>
	</h2>
	<div class="section-actions">
		<?php if ( '' !== $actions_html ) : ?>
			<?php echo $actions_html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML خود قالب. ?>
		<?php endif; ?>
		<?php if ( '' !== $href ) : ?>
			<a class="all-link" href="<?php echo esc_url( $href ); ?>">
				<?php echo esc_html( $label ); ?>
				<?php echo Icons::get( 'arrow-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود. ?>
			</a>
		<?php endif; ?>
	</div>
</div>
