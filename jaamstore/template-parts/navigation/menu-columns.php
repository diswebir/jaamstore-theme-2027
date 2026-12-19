<?php
/**
 * ستون‌های لینک منو (مشترک مگامنوی دسکتاپ و آکاردئون دراور موبایل).
 *
 * ورودی: $args['columns'] — خروجی MegaMenuResolver؛ ستون‌هایی با
 * title/links و پرچم empty روی هر لینک (برچسب «بدون محصول»).
 *
 * @package JaamStore
 */

$menu_columns = isset( $args['columns'] ) && is_array( $args['columns'] ) ? $args['columns'] : array();
?>
<div class="menu-cols">
	<?php foreach ( $menu_columns as $column ) : ?>
		<?php if ( ! is_array( $column ) ) { continue; } ?>
		<div class="menu-column">
			<?php if ( '' !== (string) ( $column['title'] ?? '' ) ) : ?>
				<h3><?php echo esc_html( (string) $column['title'] ); ?></h3>
			<?php endif; ?>
			<?php foreach ( (array) ( $column['links'] ?? array() ) as $link ) : ?>
				<?php if ( ! is_array( $link ) ) { continue; } ?>
				<a href="<?php echo esc_url( (string) ( $link['url'] ?? '#' ) ); ?>">
					<?php echo esc_html( (string) ( $link['label'] ?? '' ) ); ?>
					<?php if ( ! empty( $link['empty'] ) ) : ?>
						<small><?php esc_html_e( 'بدون محصول', 'jaamstore' ); ?></small>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endforeach; ?>
</div>
