<?php
/**
 * لینک پشتیبانی/مشاوره خرید (SupportLink رفرنس — orders.tsx).
 *
 * شماره از تب «تماس» تنظیمات قالب می‌آید؛ اگر خالی باشد چیزی رندر نمی‌شود.
 *
 * @package JaamStore
 */

use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

$mobile_raw = (string) jaam_option( 'contact', 'mobile', '' );
$href       = MegaMenuResolver::tel_href( $mobile_raw );

if ( '' === $href ) {
	return;
}
?>
<a class="support-link" href="<?php echo esc_attr( $href ); ?>">
	<?php echo Icons::get( 'headset', 21 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
	<span><?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?></span>
	<b dir="ltr"><?php echo esc_html( MegaMenuResolver::phone_label( $mobile_raw ) ); ?></b>
</a>
