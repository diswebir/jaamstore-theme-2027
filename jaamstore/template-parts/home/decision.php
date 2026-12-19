<?php
/**
 * بنرهای تصمیم صفحه اصلی: مقایسه محصولات + لیست قیمت (decision رفرنس — home.tsx).
 *
 * $args:
 *  - decision: خروجی HomepageResolver::decision()
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$decision = isset( $args['decision'] ) && is_array( $args['decision'] ) ? $args['decision'] : array();
$compare  = isset( $decision['compare'] ) && is_array( $decision['compare'] ) ? $decision['compare'] : array();
$price    = isset( $decision['price'] ) && is_array( $decision['price'] ) ? $decision['price'] : array();
if ( ! $compare && ! $price ) {
	return;
}
?>
<section class="decision-links">
	<?php if ( $compare ) : ?>
	<a href="<?php echo esc_url( $compare['url'] ); ?>" class="decision-compare">
		<div>
			<?php if ( '' !== $compare['title'] ) : ?>
			<h2><?php echo esc_html( $compare['title'] ); ?></h2>
			<?php endif; ?>
			<?php if ( '' !== $compare['text'] ) : ?>
			<p><?php echo esc_html( $compare['text'] ); ?></p>
			<?php endif; ?>
			<b>
				<?php echo esc_html( $compare['link_text'] ); ?>
				<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</b>
		</div>
		<div class="decision-art">
			<?php if ( '' !== $compare['image1_url'] ) : ?>
			<img src="<?php echo esc_url( $compare['image1_url'] ); ?>" alt="" loading="lazy">
			<?php endif; ?>
			<span>
				<?php echo Icons::get( 'arrow-right-left', 21 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</span>
			<?php if ( '' !== $compare['image2_url'] ) : ?>
			<img src="<?php echo esc_url( $compare['image2_url'] ); ?>" alt="" loading="lazy">
			<?php endif; ?>
		</div>
	</a>
	<?php endif; ?>

	<?php if ( $price ) : ?>
	<a href="<?php echo esc_url( $price['url'] ); ?>" class="decision-price">
		<div>
			<?php if ( '' !== $price['title'] ) : ?>
			<h2><?php echo esc_html( $price['title'] ); ?></h2>
			<?php endif; ?>
			<?php if ( '' !== $price['text'] ) : ?>
			<p><?php echo esc_html( $price['text'] ); ?></p>
			<?php endif; ?>
			<b>
				<?php echo esc_html( $price['link_text'] ); ?>
				<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</b>
		</div>
		<?php if ( '' !== $price['image_url'] ) : ?>
		<img src="<?php echo esc_url( $price['image_url'] ); ?>" alt="" loading="lazy">
		<?php endif; ?>
	</a>
	<?php endif; ?>
</section>
