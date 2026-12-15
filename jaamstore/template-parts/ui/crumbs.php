<?php
/**
 * کامپوننت مسیر راهنما (Crumbs رفرنس — ui.tsx).
 *
 * $args:
 *  - items: آرایه‌ای از string (آیتم پایانی، aria-current) یا [label, url]
 *  - home_label: متن لینک اول (پیش‌فرض «خانه»)
 *  - home_url: آدرس لینک اول (پیش‌فرض home_url('/'))
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : [];
$home_label = isset( $args['home_label'] ) ? (string) $args['home_label'] : __( 'خانه', 'jaamstore' );
$home_url = isset( $args['home_url'] ) ? (string) $args['home_url'] : home_url( '/' );
?>
<nav class="crumbs" aria-label="<?php esc_attr_e( 'مسیر صفحه', 'jaamstore' ); ?>">
	<a href="<?php echo esc_url( $home_url ); ?>"><?php echo esc_html( $home_label ); ?></a>
	<?php foreach ( $items as $item ) : ?>
		<span>
			<?php echo Icons::get( 'chevron-left', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			<?php if ( is_array( $item ) && isset( $item[0], $item[1] ) ) : ?>
				<a href="<?php echo esc_url( $item[1] ); ?>"><?php echo esc_html( $item[0] ); ?></a>
			<?php else : ?>
				<span aria-current="page"><?php echo esc_html( (string) $item ); ?></span>
			<?php endif; ?>
		</span>
	<?php endforeach; ?>
</nav>
