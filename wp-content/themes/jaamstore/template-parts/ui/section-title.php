<?php use JaamStore\UI\Icons; ?>
<div class="section-heading">
	<h2><?php echo wp_kses( Icons::get( $args['icon'] ?? '', 24 ), \JaamStore\UI\Icons::allowed() ), esc_html( $args['title'] ?? '' ); ?></h2>
	<div class="section-actions">
		<?php
		if ( ( $args['actions'] ?? null ) instanceof Closure ) {
			$args['actions']();
		}
		?>
		<?php if ( ! empty( $args['url'] ) ) : ?>
			<a class="all-link" href="<?php echo esc_url( $args['url'] ); ?>">
				<?php echo esc_html( $args['label'] ?? __( 'مشاهده همه', 'jaamstore' ) ), wp_kses( Icons::get( 'arrow-left', 18 ), \JaamStore\UI\Icons::allowed() ); ?>
			</a>
		<?php endif; ?>
	</div>
</div>
