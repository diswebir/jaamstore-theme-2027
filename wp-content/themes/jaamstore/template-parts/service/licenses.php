<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Admin\Fields;
?>
<section class="license-card"><?php echo wp_kses( JaamStore\UI\Icons::get( \JaamStore\Meta::populated( JaamStore\Meta::page( 'license_icon' ) ) ?? 'file-badge', 48 ), \JaamStore\UI\Icons::allowed() ); ?>
<h2><?php echo esc_html( \JaamStore\Meta::populated( JaamStore\Meta::page( 'license_title' ) ) ?? esc_html__( 'مجوزهای فروشگاه', 'jaamstore' ) ); ?></h2>
<p><?php echo esc_html( JaamStore\Meta::page( 'license_description' ) ); ?></p>
<div class="jaam-licenses">
	<?php foreach ( \JaamStore\Meta::populated( JaamStore\Meta::rows( get_post_meta( get_the_ID(), '_jaam_badges', true ), array( 'title', 'html', 'image' ) ) ) ?? array() as $badge ) : ?>
		<figure>
			<?php
			$url = StudioPresets::url( $badge['image'] );
			if ( $url ) :
				?>
				<img src="<?php echo esc_url( $url ); ?>" alt="<?php echo esc_attr( $badge['title'] ); ?>">
			<?php endif; ?>
			<?php
			echo wp_kses(
				Fields::clean(
					array(
						'html' => array(
							'label' => '',
							'type'  => 'badge',
						),
					),
					$badge
				)['html'],
				array(
					'a'   => array(
						'href'           => true,
						'referrerpolicy' => true,
						'rel'            => true,
					),
					'img' => array(
						'src'            => true,
						'alt'            => true,
						'code'           => true,
						'referrerpolicy' => true,
					),
				)
			);
			?>
			<figcaption><?php echo esc_html( $badge['title'] ); ?></figcaption>
		</figure>
	<?php endforeach; ?>
</div>
</section>
