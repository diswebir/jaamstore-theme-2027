<?php if ( empty( $args['id'] ) ) {
	return; } ?>
<dialog class="modal" id="<?php echo esc_attr( $args['id'] ); ?>" aria-label="<?php echo esc_attr( $args['title'] ?? __( 'پنجره', 'jaamstore' ) ); ?>">
	<div class="modal-inside">
		<div class="modal-title">
			<h2><?php echo esc_html( $args['title'] ?? '' ); ?></h2>
			<button type="button" class="icon-button" data-modal-close aria-label="<?php esc_attr_e( 'بستن پنجره', 'jaamstore' ); ?>">
				<?php echo wp_kses( JaamStore\UI\Icons::get( 'x', 22 ), \JaamStore\UI\Icons::allowed() ); ?>
			</button>
		</div>
		<?php
		if ( ( $args['content'] ?? null ) instanceof Closure ) {
			$args['content']();
		}
		?>
	</div>
</dialog>
