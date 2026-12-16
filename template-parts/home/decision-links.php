<?php
/**
 * jaamstore — بنرهای دوگانهٔ تصمیم‌گیری (بخش decision).
 *
 * @package JaamStore
 */

use JaamStore\Storefront\HomeBuilder;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$data   = HomeBuilder::decision();
$compare = $data['compare'];
$price   = $data['price'];

if ( '' === $compare['title'] && '' === $price['title'] ) {
	return;
}
?>
<section class="decision-links">
	<?php if ( '' !== $compare['title'] ) : ?>
		<a href="<?php echo esc_url( $compare['url'] ); ?>" class="decision-compare">
			<div>
				<h2><?php echo esc_html( $compare['title'] ); ?></h2>
				<?php if ( '' !== $compare['line'] ) : ?>
					<p><?php echo esc_html( $compare['line'] ); ?></p>
				<?php endif; ?>
				<b>
					<?php echo esc_html( $compare['button'] ); ?>
					<?php echo Icons::get( 'ArrowLeft', 17 ); // phpcs:ignore ?>
				</b>
			</div>
			<div class="decision-art">
				<?php if ( $compare['image_a'] ) : ?>
					<img src="<?php echo esc_url( $compare['image_a'] ); ?>" alt="" loading="lazy">
				<?php endif; ?>
				<span><?php echo Icons::get( 'ArrowRightLeft', 21 ); // phpcs:ignore ?></span>
				<?php if ( $compare['image_b'] ) : ?>
					<img src="<?php echo esc_url( $compare['image_b'] ); ?>" alt="" loading="lazy">
				<?php endif; ?>
			</div>
		</a>
	<?php endif; ?>
	<?php if ( '' !== $price['title'] ) : ?>
		<a href="<?php echo esc_url( $price['url'] ); ?>" class="decision-price">
			<div>
				<h2><?php echo esc_html( $price['title'] ); ?></h2>
				<?php if ( '' !== $price['line'] ) : ?>
					<p><?php echo esc_html( $price['line'] ); ?></p>
				<?php endif; ?>
				<b>
					<?php echo esc_html( $price['button'] ); ?>
					<?php echo Icons::get( 'ArrowLeft', 17 ); // phpcs:ignore ?>
				</b>
			</div>
			<?php if ( $price['image'] ) : ?>
				<img src="<?php echo esc_url( $price['image'] ); ?>" alt="" loading="lazy">
			<?php endif; ?>
		</a>
	<?php endif; ?>
</section>
