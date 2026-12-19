<?php
/**
 * نوار مزیت‌های صفحه اصلی (Benefits رفرنس — home.tsx).
 *
 * $args:
 *  - benefits: خروجی HomepageResolver::benefits()
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$benefits = isset( $args['benefits'] ) && is_array( $args['benefits'] ) ? $args['benefits'] : array();
if ( ! $benefits ) {
	return;
}
?>
<div class="benefits">
	<?php foreach ( $benefits as $benefit ) : ?>
	<a href="<?php echo esc_url( $benefit['url'] ); ?>">
		<?php if ( ! empty( $benefit['icon'] ) ) : ?>
			<?php echo Icons::get( (string) $benefit['icon'], 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<?php endif; ?>
		<div>
			<strong><?php echo esc_html( $benefit['title'] ); ?></strong>
			<?php if ( '' !== $benefit['text'] ) : ?>
			<small><?php echo esc_html( $benefit['text'] ); ?></small>
			<?php endif; ?>
		</div>
	</a>
	<?php endforeach; ?>
</div>
