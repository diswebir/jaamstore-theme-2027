<?php
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

foreach ( array(
	'warranty' => __( 'گارانتی', 'jaamstore' ),
	'in_box'   => __( 'اقلام همراه', 'jaamstore' ),
) as $key => $label ) :
	if ( ! empty( $args[ $key ] ) ) :
		?>
		<p><strong><?php echo esc_html( $label ); ?>:</strong> <?php echo esc_html( $args[ $key ] ); ?></p>
		<?php
	endif;
endforeach;
?>
<div class="specs-groups">
	<?php foreach ( $args['groups'] as $group => $specs ) : ?>
		<details class="specs-group" open>
			<summary>
				<span class="specs-group-dot" aria-hidden="true"></span>
				<span class="specs-group-title"><?php echo esc_html( $group ); ?></span>
				<span class="specs-group-count"><?php echo esc_html( Normalizer::fa( (string) count( $specs ) ) ); ?></span>
				<?php echo wp_kses( Icons::get( 'chevron-down', 18 ), Icons::allowed() ); ?>
			</summary>
			<dl class="specs-list">
				<?php foreach ( $specs as $name => $value ) : ?>
					<div class="spec-row"><dt><?php echo esc_html( $name ); ?></dt><dd><bdi><?php echo esc_html( $value ); ?></bdi></dd></div>
				<?php endforeach; ?>
			</dl>
		</details>
	<?php endforeach; ?>
</div>
