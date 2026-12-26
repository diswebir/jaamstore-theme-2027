<?php
use JaamStore\UI\FooterTrust;

$trust = FooterTrust::data();
if ( ! $trust['enabled'] || ( ! $trust['seals'] && ! $trust['payments'] ) ) {
	return;
}

$render_seal_media = static function ( array $item ): void {
	if ( 'embed' === $item['kind'] ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted admin-only embed code gated by unfiltered_html on save.
		echo $item['code'];
		return;
	}
	printf(
		'<img loading="lazy" decoding="async" src="%s" alt="%s">',
		esc_url( $item['image'] ),
		esc_attr( $item['title'] )
	);
};
?>
<div class="footer-trust">
<?php if ( 'bento' === $trust['style'] ) : ?>
	<?php
	$bento_classes = array( 'ft-bento' );
	if ( $trust['show_check'] ) {
		$bento_classes[] = 'has-checks';
	}
	if ( $trust['seals'] && ! $trust['payments'] ) {
		$bento_classes[] = 'only-seals';
	} elseif ( ! $trust['seals'] && $trust['payments'] ) {
		$bento_classes[] = 'only-payments';
	}
	?>
	<div class="<?php echo esc_attr( implode( ' ', $bento_classes ) ); ?>">
		<?php if ( $trust['seals'] ) : ?>
		<div class="ft-bento-seals">
			<?php
			foreach ( $trust['seals'] as $seal ) :
				$is_link = 'image' === $seal['kind'] && '' !== $seal['url'];
				$tag     = $is_link ? 'a' : 'div';
				$attrs   = 'class="ft-bento-seal' . ( 'embed' === $seal['kind'] ? ' is-embed' : '' ) . '"';
				if ( $is_link ) {
					$attrs .= ' href="' . esc_url( $seal['url'] ) . '"';
					if ( $seal['new_tab'] ) {
						$attrs .= ' target="_blank" rel="noopener noreferrer"';
					}
				}
				?>
				<<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed literal tag name (a|div). ?> <?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above. ?>>
					<span class="ft-bento-art"><?php $render_seal_media( $seal ); ?></span>
					<?php if ( '' !== $seal['title'] ) : ?>
						<span class="ft-bento-label"><?php echo esc_html( $seal['title'] ); ?></span>
					<?php endif; ?>
				</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed literal tag name (a|div). ?>>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>

		<?php if ( $trust['payments'] ) : ?>
		<div class="ft-bento-gateways">
			<?php
			foreach ( $trust['payments'] as $payment ) :
				$is_link = '' !== $payment['url'];
				$tag     = $is_link ? 'a' : 'div';
				$attrs   = 'class="ft-gw"';
				if ( $is_link ) {
					$attrs .= ' href="' . esc_url( $payment['url'] ) . '"';
					if ( $payment['new_tab'] ) {
						$attrs .= ' target="_blank" rel="noopener noreferrer"';
					}
				}
				?>
				<<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed literal tag name (a|div). ?> <?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above. ?>>
					<span class="ft-gw-start">
						<?php if ( '' !== $payment['image'] ) : ?>
							<span class="ft-gw-logo"><img loading="lazy" decoding="async" src="<?php echo esc_url( $payment['image'] ); ?>" alt="<?php echo esc_attr( $payment['title'] ); ?>"></span>
						<?php endif; ?>
						<span class="ft-gw-text">
							<?php if ( '' !== $payment['title'] ) : ?>
								<strong><?php echo esc_html( $payment['title'] ); ?></strong>
							<?php endif; ?>
							<?php if ( '' !== $payment['subtitle'] ) : ?>
								<small><?php echo esc_html( $payment['subtitle'] ); ?></small>
							<?php endif; ?>
						</span>
					</span>
					<?php if ( '' !== $payment['badge'] ) : ?>
						<span class="ft-gw-pill"><?php echo esc_html( $payment['badge'] ); ?></span>
					<?php endif; ?>
				</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed literal tag name (a|div). ?>>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</div>
<?php else : ?>
	<?php if ( $trust['tiles'] ) : ?>
	<div class="ft-dark">
		<?php if ( '' !== $trust['eyebrow'] || '' !== $trust['heading'] || '' !== $trust['subtitle'] ) : ?>
		<div class="ft-dark-copy">
			<?php if ( '' !== $trust['eyebrow'] ) : ?>
				<span class="ft-dark-badge"><?php echo esc_html( $trust['eyebrow'] ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $trust['heading'] ) : ?>
				<strong><?php echo esc_html( $trust['heading'] ); ?></strong>
			<?php endif; ?>
			<?php if ( '' !== $trust['subtitle'] ) : ?>
				<small><?php echo esc_html( $trust['subtitle'] ); ?></small>
			<?php endif; ?>
		</div>
		<?php endif; ?>
		<div class="ft-dark-tiles" style="--trust-count: <?php echo (int) min( 6, max( 1, count( $trust['tiles'] ) ) ); ?>;">
			<?php
			foreach ( $trust['tiles'] as $tile ) :
				$is_link = 'image' === $tile['kind'] && '' !== $tile['url'];
				$tag     = $is_link ? 'a' : 'div';
				$attrs   = 'class="ft-dark-tile' . ( 'embed' === $tile['kind'] ? ' is-embed' : '' ) . '"';
				if ( '' !== $tile['title'] ) {
					$attrs .= ' title="' . esc_attr( $tile['title'] ) . '"';
				}
				if ( $is_link ) {
					$attrs .= ' href="' . esc_url( $tile['url'] ) . '"';
					if ( $tile['new_tab'] ) {
						$attrs .= ' target="_blank" rel="noopener noreferrer"';
					}
				}
				?>
				<<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed literal tag name (a|div). ?> <?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above. ?>>
					<?php $render_seal_media( $tile ); ?>
				</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed literal tag name (a|div). ?>>
			<?php endforeach; ?>
		</div>
	</div>
	<?php endif; ?>
<?php endif; ?>
</div>
