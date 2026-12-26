<?php
use JaamStore\UI\Icons;
$icon_name  = (string) ( $args['icon'] ?? '' );
$icon_size  = 'zap' === $icon_name ? 30 : 25;
$icon_attrs = 'zap' === $icon_name ? array( 'class' => 'bolt' ) : array();
?>
<div class="section-heading">
	<h2><?php echo wp_kses( Icons::get( $icon_name, $icon_size, $icon_attrs ), \JaamStore\UI\Icons::allowed() ), esc_html( $args['title'] ?? '' ); ?></h2>
	<div class="section-actions">
		<?php
		if ( ( $args['actions'] ?? null ) instanceof Closure ) {
			$args['actions']();
		}
		?>
		<?php if ( ! empty( $args['url'] ) ) : ?>
			<a class="all-link" href="<?php echo esc_url( $args['url'] ); ?>">
				<?php echo esc_html( $args['label'] ?? jaam_label( 'general', 'all' ) ), wp_kses( Icons::get( 'arrow-left', 18 ), \JaamStore\UI\Icons::allowed() ); ?>
			</a>
		<?php endif; ?>
	</div>
</div>
