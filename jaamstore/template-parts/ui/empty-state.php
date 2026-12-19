<?php
/**
 * وضعیت خالی استاندارد (Empty رفرنس — ui.tsx).
 *
 * استفاده در: دسته‌بندی تازه بدون محصول، نتایج جستجوی خالی، سبد/علاقه‌مندی
 * خالی و 404 — دقیقاً با همان مارکاپ .empty-state / .empty-symbol.
 *
 * $args:
 *  - icon: نام آیکون Lucide (پیش‌فرض 'search-x') یا HTML از پیش رندرشده با کلید icon_html
 *  - title: عنوان
 *  - text: توضیح
 *  - href: مقصد دکمه (پیش‌فرض فروشگاه) | action: متن دکمه (پیش‌فرض «رفتن به فروشگاه»)
 *  - children_html: جایگزین دکمه (HTML خود قالب)
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$icon        = isset( $args['icon'] ) ? (string) $args['icon'] : 'search-x';
$icon_html   = isset( $args['icon_html'] ) ? (string) $args['icon_html'] : '';
$empty_title = isset( $args['title'] ) ? (string) $args['title'] : __( 'چیزی پیدا نشد', 'jaamstore' );
$text        = isset( $args['text'] ) ? (string) $args['text'] : '';
$href        = isset( $args['href'] ) ? (string) $args['href'] : '';
if ( '' === $href ) {
	$href = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/shop' );
	if ( '' === $href ) {
		$href = home_url( '/shop' );
	}
}
$empty_action  = isset( $args['action'] ) ? (string) $args['action'] : __( 'رفتن به فروشگاه', 'jaamstore' );
$children_html = isset( $args['children_html'] ) ? (string) $args['children_html'] : '';
?>
<div class="empty-state">
	<div class="empty-symbol">
		<?php if ( '' !== $icon_html ) : ?>
			<?php echo $icon_html; // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<?php else : ?>
			<?php echo Icons::get( $icon, 33 ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود. ?>
		<?php endif; ?>
	</div>
	<h2><?php echo esc_html( $empty_title ); ?></h2>
	<?php if ( '' !== $text ) : ?>
		<p><?php echo esc_html( $text ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $children_html ) : ?>
		<?php echo $children_html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML خود قالب. ?>
	<?php elseif ( '' !== $empty_action ) : ?>
		<a href="<?php echo esc_url( $href ); ?>" class="button yellow">
			<?php echo esc_html( $empty_action ); ?>
			<?php echo Icons::get( 'arrow-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود. ?>
		</a>
	<?php endif; ?>
</div>
