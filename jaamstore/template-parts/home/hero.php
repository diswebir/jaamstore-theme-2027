<?php
/**
 * هیرو صفحه اصلی: اسلایدر اصلی + دو بنر کناری (StoreHero رفرنس — home.tsx).
 *
 * $args:
 *  - slides: خروجی HomepageResolver::slides()
 *  - side_banners: خروجی HomepageResolver::side_banners()
 *
 * اولین اسلاید سمت سرور قابل‌مشاهده است (بدون جاوااسکریپت هم معتبر)؛
 * `assets/js/sliders.js` چرخش اسلایدها را وصل می‌کند.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

$slides  = isset( $args['slides'] ) && is_array( $args['slides'] ) ? $args['slides'] : array();
$banners = isset( $args['side_banners'] ) && is_array( $args['side_banners'] ) ? $args['side_banners'] : array();
if ( ! $slides && ! $banners ) {
	return;
}

$first_art = $slides ? (string) $slides[0]['art'] : '';
?>
<section class="showcase" aria-label="<?php esc_attr_e( 'محصولات ویژه', 'jaamstore' ); ?>">
	<?php if ( $slides ) : ?>
	<div
		class="main-banner<?php echo '' !== $first_art ? ' slide-' . esc_attr( $first_art ) : ''; ?>"
		data-jaam-hero
		role="region"
		aria-roledescription="<?php esc_attr_e( 'اسلایدر', 'jaamstore' ); ?>"
		tabindex="0"
	>
		<?php foreach ( $slides as $i => $slide ) : ?>
			<?php if ( '' !== $slide['image_url'] ) : ?>
		<img
			class="studio"
			data-jaam-slide="<?php echo esc_attr( $i ); ?>"
			data-jaam-art="<?php echo esc_attr( $slide['art'] ); ?>"
			src="<?php echo esc_url( $slide['image_url'] ); ?>"
			alt="<?php echo esc_attr( $slide['alt'] ); ?>"
				<?php echo 0 === $i ? 'fetchpriority="high"' : 'loading="lazy"'; // phpcs:ignore WordPress.Security.EscapeOutput -- مقدار ثابت داخلی. ?>
				<?php echo $i > 0 ? 'hidden' : ''; ?>
		>
			<?php endif; ?>
		<div
			class="hero-copy"
			data-jaam-slide="<?php echo esc_attr( $i ); ?>"
			data-jaam-art="<?php echo esc_attr( $slide['art'] ); ?>"
			aria-live="polite"
			<?php echo $i > 0 ? 'hidden' : ''; ?>
		>
			<?php if ( ! empty( $slide['icon'] ) ) : ?>
				<?php echo Icons::get( (string) $slide['icon'], 34, array( 'class' => 'apple-mark' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			<?php endif; ?>
			<?php if ( '' !== $slide['title'] ) : ?>
				<?php if ( 0 === $i ) : ?>
			<h1><?php echo esc_html( $slide['title'] ); ?></h1>
			<?php else : ?>
			<h2><?php echo esc_html( $slide['title'] ); ?></h2>
			<?php endif; ?>
			<?php endif; ?>
			<?php if ( '' !== $slide['subtitle'] ) : ?>
			<p><?php echo esc_html( $slide['subtitle'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $slide['button_text'] ) : ?>
			<a class="button dark" href="<?php echo esc_url( $slide['url'] ); ?>">
				<?php echo esc_html( $slide['button_text'] ); ?>
				<?php echo Icons::get( 'arrow-left', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>
			<?php endif; ?>
		</div>
		<?php endforeach; ?>

		<?php if ( count( $slides ) > 1 ) : ?>
		<div class="slide-arrows">
			<button type="button" data-jaam-hero-prev aria-label="<?php esc_attr_e( 'اسلاید قبلی', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'chevron-right', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</button>
			<button type="button" data-jaam-hero-next aria-label="<?php esc_attr_e( 'اسلاید بعدی', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'chevron-left', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</button>
		</div>
		<div class="slide-dots">
			<?php foreach ( $slides as $i => $slide ) : ?>
			<button
				type="button"
				data-jaam-hero-dot="<?php echo esc_attr( $i ); ?>"
				<?php echo 0 === $i ? 'aria-current="true"' : ''; ?>
				aria-label="<?php /* translators: %1$s, %2$s: مقدار جای‌گذاری‌شده در رشته ترجمه */  echo esc_attr( sprintf( __( 'اسلاید %1$s: %2$s', 'jaamstore' ), Normalizer::fa( (string) ( $i + 1 ) ), $slide['title'] ) ); ?>"
			><span></span></button>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<?php if ( $banners ) : ?>
	<div class="side-banners">
		<?php foreach ( $banners as $banner ) : ?>
			<?php if ( '' === $banner['title'] && '' === $banner['image_url'] ) { ?>
				<?php continue; ?>
			<?php } ?>
		<a class="ad <?php echo esc_attr( $banner['class'] ); ?>" href="<?php echo esc_url( $banner['url'] ); ?>">
			<?php if ( '' !== $banner['image_url'] ) : ?>
			<div class="ad-image">
				<img src="<?php echo esc_url( $banner['image_url'] ); ?>" alt="" loading="lazy">
			</div>
			<?php endif; ?>
			<div class="ad-text">
				<?php if ( '' !== $banner['mobile_label'] ) : ?>
				<h2><b class="wide-label"><?php echo esc_html( $banner['title'] ); ?></b><b class="small-label"><?php echo esc_html( $banner['mobile_label'] ); ?></b></h2>
				<?php elseif ( '' !== $banner['title'] ) : ?>
				<h2><?php echo esc_html( $banner['title'] ); ?></h2>
				<?php endif; ?>
				<span>
					<?php esc_html_e( 'مشاهده همه', 'jaamstore' ); ?>
					<?php echo Icons::get( 'arrow-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</span>
			</div>
		</a>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>
</section>
