<?php
/**
 * jaamstore — پوستهٔ فوتر سراسری (۴ ستون + سربرگ + پاورقی)
 *
 * بدون دکمه‌های دانلود دموی رفرنس؛ همهٔ داده‌ها از پنل کلاسیک و
 * فهرست‌های وردپرس (footer_quick / footer_service) می‌آید.
 *
 * @package JaamStore
 */

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$support  = MegaMenuResolver::support();
$quick    = MegaMenuResolver::quick_links();
$service  = MegaMenuResolver::help_links();
$social   = MegaMenuResolver::social();
$about    = (string) OptionsSchema::get( 'general.footer_about', '' );
$copy     = (string) OptionsSchema::get( 'general.footer_copyright', '' );
$back_top = (bool) OptionsSchema::get( 'general.back_to_top', true );
$brand    = (string) OptionsSchema::get( 'general.brand_name', 'جم استور' );
?>
<footer class="footer">
	<div class="wrap">
		<div class="footer-head">
			<?php get_template_part( 'template-parts/navigation/brand', null, array( 'size' => 44, 'class' => 'footer-brand' ) ); ?>
			<?php if ( $back_top ) : ?>
				<div class="footer-head-actions">
					<button type="button" class="back-top" data-back-top>
						<?php esc_html_e( 'بازگشت به بالا', 'jaamstore' ); ?>
						<?php echo Icons::get( 'ArrowUp', 16 ); // phpcs:ignore -- خروجی SVG امن ?>
					</button>
				</div>
			<?php endif; ?>
		</div>

		<div class="footer-grid">
			<div>
				<h3><?php echo esc_html( sprintf( __( 'درباره %s', 'jaamstore' ), $brand ) ); ?></h3>
				<?php if ( '' !== $about ) : ?>
					<p><?php echo esc_html( $about ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $support['address'] ) : ?>
					<a class="foot-address" href="<?php echo esc_url( MegaMenuResolver::url( '/contact' ) ); ?>">
						<?php echo Icons::get( 'MapPin', 18 ); // phpcs:ignore -- خروجی SVG امن ?>
						<?php echo esc_html( $support['address'] ); ?>
					</a>
				<?php endif; ?>
			</div>

			<div>
				<h3><?php esc_html_e( 'دسترسی سریع', 'jaamstore' ); ?></h3>
				<?php foreach ( $quick as $item ) : ?>
					<a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['title'] ); ?></a>
				<?php endforeach; ?>
			</div>

			<div>
				<h3><?php esc_html_e( 'خدمات مشتریان', 'jaamstore' ); ?></h3>
				<?php foreach ( $service as $item ) : ?>
					<a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['title'] ); ?></a>
				<?php endforeach; ?>
			</div>

			<div>
				<h3><?php esc_html_e( 'پشتیبانی و مشاوره', 'jaamstore' ); ?></h3>
				<?php if ( '' !== $support['mobile'] ) : ?>
					<a href="tel:<?php echo esc_attr( $support['mobile'] ); ?>">
						<?php echo Icons::get( 'Headset', 18 ); // phpcs:ignore -- خروجی SVG امن ?>
						<b dir="ltr"><?php echo esc_html( $support['label'] !== '' ? $support['label'] : $support['mobile'] ); ?></b>
					</a>
				<?php endif; ?>
				<?php if ( '' !== $support['office'] ) : ?>
					<a href="tel:<?php echo esc_attr( $support['office'] ); ?>">
						<?php echo Icons::get( 'Phone', 17 ); // phpcs:ignore -- خروجی SVG امن ?>
						<b dir="ltr"><?php echo esc_html( $support['office_label'] !== '' ? $support['office_label'] : $support['office'] ); ?></b>
					</a>
				<?php endif; ?>
				<?php if ( '' !== $support['email'] ) : ?>
					<a href="mailto:<?php echo esc_attr( $support['email'] ); ?>">
						<?php echo Icons::get( 'Mail', 18 ); // phpcs:ignore -- خروجی SVG امن ?>
						<span dir="ltr"><?php echo esc_html( $support['email'] ); ?></span>
					</a>
				<?php endif; ?>
				<?php foreach ( $social as $item ) : ?>
					<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noreferrer">
						<?php echo esc_html( $item['label'] ); ?>
						<?php echo Icons::get( 'ArrowLeft', 16 ); // phpcs:ignore -- خروجی SVG امن ?>
					</a>
				<?php endforeach; ?>
			</div>
		</div>

		<?php if ( '' !== $copy ) : ?>
			<div class="footer-end"><?php echo esc_html( $copy ); ?></div>
		<?php endif; ?>
	</div>
<?php
	// اعلان شناور + نوار مقایسه (فاز ۶).
	get_template_part( 'template-parts/ui/toast' );
	get_template_part( 'template-parts/navigation/compare-tray' );
	?>
</footer>
<?php wp_footer(); ?>
