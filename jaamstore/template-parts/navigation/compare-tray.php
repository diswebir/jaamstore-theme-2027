<?php
/**
 * نوار شناور مقایسه (CompareTray رفرنس — site-shell.tsx).
 *
 * پوسته سمت سرور در فوتر صفحات فروشگاهی رندر می‌شود و `assets/js/store.js`
 * (فاز ۶) اقلام، شمارنده و وضعیت کوچک‌شده را پر می‌کند. فقط وقتی دست‌کم یک
 * محصول برای مقایسه انتخاب شده باشد نمایش داده می‌شود (hidden سمت سرور تا
 * انتخاب اول).
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$compare_url = function_exists( 'jaam_page_url' ) ? jaam_page_url( 'compare', '/compare' ) : home_url( '/compare' );
?>
<button type="button" class="tray-mini" data-jaam-tray-mini hidden>
	<?php echo Icons::get( 'arrow-right-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
	<?php esc_html_e( 'مقایسه', 'jaamstore' ); ?>
	(<span data-jaam-tray-mini-count>۰</span>)
	<?php echo Icons::get( 'chevron-up', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
</button>
<aside class="compare-tray" data-jaam-compare-tray hidden aria-label="<?php esc_attr_e( 'محصولات انتخاب‌شده برای مقایسه', 'jaamstore' ); ?>">
	<div class="wrap tray-inner">
		<button
			type="button"
			class="icon-button"
			data-jaam-tray-collapse
			title="<?php esc_attr_e( 'کوچک کردن', 'jaamstore' ); ?>"
			aria-label="<?php esc_attr_e( 'کوچک کردن نوار مقایسه', 'jaamstore' ); ?>"
		>
			<?php echo Icons::get( 'chevron-down', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
		<strong data-jaam-tray-count>۰ از ۴ محصول</strong>
		<div class="tray-products" data-jaam-tray-items></div>
		<button type="button" class="tray-remove" data-jaam-tray-clear>
			<?php esc_html_e( 'پاک کردن', 'jaamstore' ); ?>
		</button>
		<a href="<?php echo esc_url( $compare_url ); ?>" class="button yellow">
			<?php esc_html_e( 'مقایسه محصولات', 'jaamstore' ); ?>
			<?php echo Icons::get( 'arrow-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</a>
	</div>
</aside>
