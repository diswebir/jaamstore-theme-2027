<?php
/**
 * jaamstore — نوار شناور مقایسه (فاز ۶).
 *
 * پوستهٔ ثابت؛ پر شدن/نمایش با `compare.js` از state سمت کلاینت.
 * بدون JS همیشه مخفی می‌ماند (پایهٔ بدون JS دست‌نخورده).
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<button class="tray-mini" type="button" data-tray-mini hidden>
	<?php echo Icons::get( 'ArrowRightLeft', 18 ); // phpcs:ignore ?>
	<span data-tray-mini-label>مقایسه</span>
	<?php echo Icons::get( 'ChevronUp', 16 ); // phpcs:ignore ?>
</button>
<aside class="compare-tray" data-compare-tray hidden>
	<div class="wrap tray-inner">
		<button class="icon-button" type="button" data-tray-collapse title="<?php esc_attr_e( 'کوچک کردن', 'jaamstore' ); ?>" aria-label="<?php esc_attr_e( 'کوچک کردن نوار مقایسه', 'jaamstore' ); ?>">
			<?php echo Icons::get( 'ChevronDown', 22 ); // phpcs:ignore ?>
		</button>
		<strong data-tray-count>۰ از ۴ محصول</strong>
		<div class="tray-products" data-tray-products></div>
		<button class="tray-remove" type="button" data-tray-clear><?php esc_html_e( 'پاک کردن', 'jaamstore' ); ?></button>
		<a class="button yellow" href="<?php echo esc_url( \JaamStore\Navigation\MegaMenuResolver::url( '/compare' ) ); ?>">
			<?php esc_html_e( 'مقایسه محصولات', 'jaamstore' ); ?>
			<?php echo Icons::get( 'ArrowLeft', 18 ); // phpcs:ignore ?>
		</a>
	</div>
</aside>
