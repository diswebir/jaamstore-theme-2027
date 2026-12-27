<?php
use JaamStore\UI\Icons;

$brand = jaam_settings( 'brand' );
$frame = JaamStore\Navigation\Frame::settings( 'footbuilder' );
if ( 'hidden' !== $frame['mode'] ) {
	jaam_placement( 'footer' );
}
$brand_name = \JaamStore\Meta::populated( $brand['name'] ) ?? get_bloginfo( 'name' );
?>
<?php if ( 'builder' === $frame['mode'] ) : ?>
	<footer class="footer footer--pro frame-footer">
		<?php JaamStore\Navigation\Frame::render( $frame, false ); ?>
	</footer>
<?php elseif ( 'classic' === $frame['mode'] ) : ?>
	<footer class="footer footer--pro">
		<div class="wrap">
			<div class="footer-head">
				<div class="footer-identity">
					<?php
					get_template_part(
						'template-parts/ui/brand',
						null,
						array(
							'logo'          => (string) ( $frame['logo'] ?? '' ),
							'brand_desktop' => (string) ( $frame['brand_desktop'] ?? 'both' ),
							'brand_mobile'  => (string) ( $frame['brand_mobile'] ?? 'both' ),
						)
					);
					?>
					<p class="footer-tagline"><?php esc_html_e( 'انتخاب هوشمندانه، خرید مطمئن', 'jaamstore' ); ?></p>
				</div>
				<?php if ( $brand['back_top'] ) : ?>
					<a class="back-top" href="#jaam-top">
						<?php echo wp_kses( Icons::get( 'arrow-up', 17 ), Icons::allowed() ); ?>
						<span><?php echo esc_html( jaam_label( 'general', 'back' ) ); ?></span>
					</a>
				<?php endif; ?>
			</div>
			<div class="footer-perks" role="group" aria-label="<?php esc_attr_e( 'مزایای خرید از جم استور', 'jaamstore' ); ?>">
				<div class="footer-perk">
					<span class="footer-perk__icon"><?php echo wp_kses( Icons::get( 'truck' ), Icons::allowed() ); ?></span>
					<span><strong><?php esc_html_e( 'ارسال سریع و مطمئن', 'jaamstore' ); ?></strong><small><?php esc_html_e( 'پیگیری سفارش در هر مرحله', 'jaamstore' ); ?></small></span>
				</div>
				<div class="footer-perk">
					<span class="footer-perk__icon"><?php echo wp_kses( Icons::get( 'headset' ), Icons::allowed() ); ?></span>
					<span><strong><?php esc_html_e( 'پشتیبانی خرید', 'jaamstore' ); ?></strong><small><?php esc_html_e( 'راهنمای قبل و بعد از ثبت سفارش', 'jaamstore' ); ?></small></span>
				</div>
				<div class="footer-perk">
					<span class="footer-perk__icon"><?php echo wp_kses( Icons::get( 'shield-check' ), Icons::allowed() ); ?></span>
					<span><strong><?php esc_html_e( 'پرداخت امن', 'jaamstore' ); ?></strong><small><?php esc_html_e( 'خرید با آرامش خاطر', 'jaamstore' ); ?></small></span>
				</div>
			</div>
			<div class="footer-grid">
				<div class="footer-about">
					<h3><?php echo esc_html__( 'درباره', 'jaamstore' ) . ' ' . esc_html( $brand_name ); ?></h3>
					<p><?php echo nl2br( esc_html( $brand['about'] ) ); ?></p>
				</div>
				<?php
				foreach (
					array(
						'footer_quick'   => jaam_label( 'general', 'quick' ),
						'footer_service' => jaam_label( 'general', 'services' ),
					) as $location => $title
				) :
					?>
					<div class="footer-menu-col footer-<?php echo esc_attr( $location ); ?>">
						<h3><?php echo esc_html( $title ); ?></h3>
						<?php JaamStore\Navigation\Shell::menu( $location ); ?>
					</div>
				<?php endforeach; ?>
				<div class="footer-support-col">
					<h3><?php echo esc_html( JaamStore\UI\FooterSupport::heading() ); ?></h3>
					<?php get_template_part( 'template-parts/service/channels', null, array( 'footer' => true ) ); ?>
				</div>
				<?php get_template_part( 'template-parts/service/footer-trust' ); ?>
			</div>
			<div class="footer-end">
				<p class="footer-copy"><?php echo esc_html( $brand['copyright'] ); ?></p>
				<p class="footer-credit">
					<span><?php esc_html_e( 'طراحی و توسعه توسط', 'jaamstore' ); ?></span>
					<a class="footer-credit-link" href="https://disweb.ir" target="_blank" rel="noopener">
						<strong><?php esc_html_e( 'دیس وب', 'jaamstore' ); ?></strong>
						<bdi dir="ltr">disweb.ir</bdi>
					</a>
				</p>
			</div>
		</div>
	</footer>
<?php endif; ?>
<div class="toast" id="jaam-toast" role="status" aria-live="polite" hidden>
	<?php echo wp_kses( Icons::get( 'circle-check-big' ), Icons::allowed() ); ?><span></span>
</div>
<?php
if ( function_exists( 'WC' ) ) {
	get_template_part( 'template-parts/navigation/compare-tray' );
}
?>
<?php wp_footer(); ?>
</body>
</html>
