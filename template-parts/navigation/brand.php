<?php
/**
 * jaamstore — لوگو و نام برند (هدر و فوتر)
 *
 * لوگوی آپلودشده از تب ۱ پنل کلاسیک یا الماس SVG پیش‌فرض قالب.
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type int    $size  اندازهٔ آیکون پیش‌فرض (پیش‌فرض ۵۲).
 *     @type string $class کلاس اضافی (مثلاً برای فوتر).
 * }
 */

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$size  = isset( $args['size'] ) ? (int) $args['size'] : 52;
$class = isset( $args['class'] ) ? ' ' . sanitize_html_class( (string) $args['class'] ) : '';
$brand = (string) OptionsSchema::get( 'general.brand_name', 'جم استور' );
$logo  = (string) OptionsSchema::get( 'general.logo', '' );
$height = (int) OptionsSchema::get( 'general.logo_height', 46 );
?>
<a class="brand<?php echo esc_attr( $class ); ?>" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $brand . '، ' . __( 'صفحه اصلی', 'jaamstore' ) ); ?>">
	<?php if ( '' !== $logo ) : ?>
		<img
			src="<?php echo esc_url( str_starts_with( $logo, 'http' ) || str_starts_with( $logo, '/' ) ? $logo : JAAMSTORE_URI . '/assets/images/' . ltrim( $logo, '/' ) ); ?>"
			alt="<?php echo esc_attr( $brand ); ?>"
			height="<?php echo esc_attr( $height ); ?>"
		/>
	<?php else : ?>
		<?php echo Icons::get( 'Brand', $size ); // phpcs:ignore -- خروجی SVG امن ?>
	<?php endif; ?>
	<strong><?php echo esc_html( $brand ); ?></strong>
</a>
