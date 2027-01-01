<?php $mobile = jaam_settings( 'contact' )['mobile'];
if ( 'inquiry' === $args['mode'] && $mobile ) : ?>
	<a class="button yellow" href="<?php echo esc_url( \JaamStore\Navigation\Shell::tel_href( (string) $mobile ) ); ?>"><?php esc_html_e( 'استعلام از فروشگاه', 'jaamstore' ); ?></a>
<?php endif; ?>
<?php if ( $args['summary'] ) : ?>
	<dl class="jaam-summary">
		<?php foreach ( $args['summary'] as $label => $value ) : ?>
			<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
		<?php endforeach; ?>
	</dl>
<?php endif; ?>
<div class="jaam-color-data" hidden data-key="<?php echo esc_attr( $args['color_key'] ); ?>" data-colors="<?php echo esc_attr( wp_json_encode( $args['colors'] ) ); ?>"></div>
