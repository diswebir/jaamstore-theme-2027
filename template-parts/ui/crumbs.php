<?php
/**
 * jaamstore — مسیر راهنمای صفحه (Breadcrumbs)
 *
 * استفاده:
 *   get_template_part( 'template-parts/ui/crumbs', null, array(
 *       'items' => array( 'فروشگاه', array( 'گوشی موبایل', $url ), 'عنوان نهایی' ),
 *   ) );
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type array $items آیتم‌ها؛ هر آیتم رشته (بدون لینک) یا آرایه (برچسب, URL) است.
 * }
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();

if ( empty( $items ) ) {
	return;
}
?>
<nav class="crumbs" aria-label="<?php esc_attr_e( 'مسیر صفحه', 'jaamstore' ); ?>">
	<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'خانه', 'jaamstore' ); ?></a>
	<?php foreach ( $items as $item ) : ?>
		<span>
			<?php echo Icons::get( 'ChevronLeft', 14 ); // phpcs:ignore -- خروجی SVG امن ?>
			<?php if ( is_array( $item ) && isset( $item[0], $item[1] ) ) : ?>
				<a href="<?php echo esc_url( $item[1] ); ?>"><?php echo esc_html( $item[0] ); ?></a>
			<?php else : ?>
				<span aria-current="page"><?php echo esc_html( (string) $item ); ?></span>
			<?php endif; ?>
		</span>
	<?php endforeach; ?>
</nav>
