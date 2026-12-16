<?php
/**
 * jaamstore — ویترین هیرو و بنرهای کناری (بخش‌های hero و banners).
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type bool $banners_on نمایش بنرهای کناری.
 * }
 */

use JaamStore\Storefront\HomeBuilder;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$slides      = HomeBuilder::hero();
$banners_on  = ! empty( $args['banners_on'] );
$banners     = $banners_on ? HomeBuilder::banners() : array();

if ( ! $slides ) {
	return;
}
?>
<section aria-label="<?php esc_attr_e( 'محصولات ویژه', 'jaamstore' ); ?>" class="showcase<?php echo $banners ? '' : ' no-side'; ?>">
	<div class="main-banner slide-<?php echo esc_attr( $slides[0]['art'] ); ?>" role="region" aria-roledescription="<?php esc_attr_e( 'اسلایدر', 'jaamstore' ); ?>" tabindex="0" data-hero>
		<div class="hero-track">
			<?php foreach ( $slides as $i => $slide ) : ?>
				<div class="hero-slide slide-<?php echo esc_attr( $slide['art'] ); ?><?php echo 0 === $i ? ' is-active' : ''; ?>"<?php echo 0 === $i ? '' : ' hidden'; ?>>
					<?php if ( $slide['image'] ) : ?>
						<img class="studio" src="<?php echo esc_url( $slide['image'] ); ?>" alt="<?php echo esc_attr( $slide['alt'] ); ?>"<?php echo 0 === $i ? ' fetchpriority="high"' : ' loading="lazy"'; ?>>
					<?php endif; ?>
					<div class="hero-copy" aria-live="polite">
						<?php echo Icons::get( $slide['icon'] ? $slide['icon'] : 'ArrowRightLeft', 34, array( 'class' => 'apple-mark' ) ); // phpcs:ignore ?>
						<h1><?php echo esc_html( $slide['title'] ); ?></h1>
						<?php if ( '' !== $slide['line'] ) : ?>
							<p><?php echo esc_html( $slide['line'] ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $slide['button'] ) : ?>
							<a class="button dark" href="<?php echo esc_url( $slide['url'] ); ?>">
								<?php echo esc_html( $slide['button'] ); ?>
								<?php echo Icons::get( 'ArrowLeft', 19 ); // phpcs:ignore ?>
							</a>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="slide-arrows">
			<button type="button" data-hero-prev aria-label="<?php esc_attr_e( 'اسلاید قبلی', 'jaamstore' ); ?>"><?php echo Icons::get( 'ChevronRight', 20 ); // phpcs:ignore ?></button>
			<button type="button" data-hero-next aria-label="<?php esc_attr_e( 'اسلاید بعدی', 'jaamstore' ); ?>"><?php echo Icons::get( 'ChevronLeft', 20 ); // phpcs:ignore ?></button>
		</div>
		<div class="slide-dots">
			<?php foreach ( $slides as $i => $slide ) : ?>
				<button type="button" data-hero-dot="<?php echo (int) $i; ?>" aria-current="<?php echo 0 === $i ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( 'اسلاید ' . \JaamStore\Catalog\Normalizer::fa( $i + 1 ) . ': ' . $slide['title'] ); ?>"><span></span></button>
			<?php endforeach; ?>
		</div>
	</div>
	<?php if ( $banners ) : ?>
		<div class="side-banners">
			<?php foreach ( $banners as $key => $banner ) : ?>
				<a class="ad <?php echo 'a' === $key ? 'ad-audio' : 'ad-watch'; ?>" href="<?php echo esc_url( $banner['url'] ); ?>">
					<?php if ( $banner['image'] ) : ?>
						<div class="ad-image">
							<img src="<?php echo esc_url( $banner['image'] ); ?>" alt="" loading="lazy">
						</div>
					<?php endif; ?>
					<div class="ad-text">
						<h2>
							<?php
							if ( '' !== $banner['title_mobile'] && str_contains( $banner['title'], ' ' ) ) {
								$words   = explode( ' ', $banner['title'] );
								$last    = array_pop( $words );
								$head    = implode( ' ', $words );
								echo esc_html( $head ) . ' <b class="wide-label">' . esc_html( $last ) . '</b><b class="small-label">' . esc_html( $banner['title_mobile'] ) . '</b>';
							} elseif ( '' !== $banner['title_mobile'] ) {
								echo '<b class="wide-label">' . esc_html( $banner['title'] ) . '</b><b class="small-label">' . esc_html( $banner['title_mobile'] ) . '</b>';
							} else {
								echo esc_html( $banner['title'] );
							}
							?>
						</h2>
						<span>
							<?php esc_html_e( 'مشاهده همه', 'jaamstore' ); ?>
							<?php echo Icons::get( 'ArrowLeft', 16 ); // phpcs:ignore ?>
						</span>
					</div>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</section>
