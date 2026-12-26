<?php
$brand = jaam_settings( 'brand' );
$frame = JaamStore\Navigation\Frame::settings( 'footbuilder' );
if ( 'hidden' !== $frame['mode'] ) {
	jaam_placement( 'footer' );
}
if ( 'builder' === $frame['mode'] ) :
	?>
<footer class="footer frame-footer"><?php JaamStore\Navigation\Frame::render( $frame, false ); ?></footer>
	<?php
elseif ( 'classic' === $frame['mode'] ) :
	?>
<footer class="footer">
	<div class="wrap">
		<div class="footer-head">
			<?php get_template_part( 'template-parts/ui/brand' ); ?>
			<?php
			if ( $brand['back_top'] ) :
				?>
				<a class="back-top" href="#jaam-top"><?php echo esc_html( jaam_label( 'general', 'back' ) ); ?></a><?php endif; ?>
		</div>
		<div class="footer-grid">
			<div><h3><?php echo esc_html__( 'درباره', 'jaamstore' ) . ' ' . esc_html( \JaamStore\Meta::populated( $brand['name'] ) ?? get_bloginfo( 'name' ) ); ?></h3><p><?php echo nl2br( esc_html( $brand['about'] ) ); ?></p><a class="foot-address" href="<?php echo esc_url( JaamStore\Navigation\MegaMenuResolver::route( 'contact' ) ); ?>"><?php echo wp_kses( JaamStore\UI\Icons::get( 'map-pin', 18 ), JaamStore\UI\Icons::allowed() ), esc_html( \JaamStore\Meta::populated( trim( jaam_settings( 'contact' )['address'] ) ) ?? __( 'ارتباط با ما', 'jaamstore' ) ); ?></a></div>
			<?php
			foreach ( array(
				'footer_quick'   => jaam_label( 'general', 'quick' ),
				'footer_service' => jaam_label( 'general', 'services' ),
			) as $location => $title ) :
				?>
				<div>
					<h3><?php echo esc_html( $title ); ?></h3>
						<?php JaamStore\Navigation\Shell::menu( $location ); ?>
				</div>
			<?php endforeach; ?>
			<div class="footer-support-col"><h3><?php echo esc_html( JaamStore\UI\FooterSupport::heading() ); ?></h3><?php get_template_part( 'template-parts/service/channels', null, array( 'footer' => true ) ); ?></div>
			<?php get_template_part( 'template-parts/service/footer-trust' ); ?>
		</div>
		<p class="footer-end"><?php echo esc_html( $brand['copyright'] ); ?></p>
	</div>
</footer>
<?php endif; ?>
<div class="toast" id="jaam-toast" role="status" aria-live="polite" hidden>
	<?php echo wp_kses( JaamStore\UI\Icons::get( 'circle-check-big' ), \JaamStore\UI\Icons::allowed() ); ?><span></span>
</div>
<?php
if ( function_exists( 'WC' ) ) {
	get_template_part( 'template-parts/navigation/compare-tray' );
}
?>
<?php wp_footer(); ?>
</body>
</html>
