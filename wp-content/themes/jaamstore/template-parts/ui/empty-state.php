<section class="empty-state">
	<span class="empty-symbol"><?php echo wp_kses( JaamStore\UI\Icons::get( $args['icon'] ?? 'search-x', 32 ), \JaamStore\UI\Icons::allowed() ); ?></span>
	<h2><?php echo esc_html( $args['title'] ?? __( 'موردی پیدا نشد', 'jaamstore' ) ); ?></h2>
	<p><?php echo esc_html( $args['description'] ?? __( 'در حال حاضر محتوایی برای نمایش وجود ندارد.', 'jaamstore' ) ); ?></p>
	<?php if ( ! empty( $args['url'] ) && ! empty( $args['label'] ) ) : ?>
		<a class="button yellow" href="<?php echo esc_url( $args['url'] ); ?>"><?php echo esc_html( $args['label'] ), wp_kses( JaamStore\UI\Icons::get( 'arrow-left', 18 ), \JaamStore\UI\Icons::allowed() ); ?></a>
	<?php endif; ?>
</section>
