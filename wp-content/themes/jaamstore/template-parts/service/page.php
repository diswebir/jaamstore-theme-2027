<?php
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
get_header(); ?>
<main class="wrap inner-page service-page" id="main">
	<?php
	while ( have_posts() ) :
		the_post();
		get_template_part( 'template-parts/ui/crumbs' );
		?>
	<div class="service-layout">
		<aside class="service-navigation">
			<h2><?php echo esc_html( jaam_label( 'general', 'services' ) ); ?></h2>
			<?php
			foreach ( array(
				'tracing'  => esc_html( jaam_label( 'customer', 'track' ) ),
				'faq'      => esc_html__( 'سوالات متداول', 'jaamstore' ),
				'terms'    => esc_html__( 'قوانین و مقررات', 'jaamstore' ),
				'licenses' => esc_html__( 'مجوزهای فروشگاه', 'jaamstore' ),
				'contact'  => esc_html__( 'ارتباط با ما', 'jaamstore' ),
			) as $key => $label ) :
				?>
			<a href="<?php echo esc_url( Nav::route( $key ) ); ?>"
				<?php
				if ( $args['service'] === $key ) {
					echo 'aria-current="page"';
				}
				?>
			><?php echo esc_html( $label ), wp_kses( Icons::get( 'chevron-left', 16 ), \JaamStore\UI\Icons::allowed() ); ?></a>
			<?php endforeach; ?>
		</aside>
		<div class="service-main">
			<?php
			get_template_part( 'template-parts/ui/page-head' );
			if ( post_password_required() ) {
				the_content();
			} else {
				get_template_part( 'template-parts/service/' . $args['service'] );
				if ( in_array( $args['service'], array( 'contact', 'licenses' ), true ) ) :
					?>
					<div class="jaam-entry"><?php the_content(); ?></div>
					<?php
				endif;
			}
			$contact = jaam_settings( 'contact' );
			$number  = \JaamStore\Meta::populated( $contact['mobile'] ) ?? $contact['phone'];
			?>
			<a class="contact-line" href="<?php echo esc_url( 'contact' === $args['service'] && $number ? \JaamStore\Navigation\Shell::tel_href( (string) $number ) : Nav::route( 'contact' ) ); ?>">
				<?php echo wp_kses( Icons::get( 'headset', 24 ), Icons::allowed() ); ?>
				<div>
					<strong><?php echo 'contact' === $args['service'] ? esc_html__( 'نیاز به مشاوره فوری قبل از خرید دارید؟', 'jaamstore' ) : esc_html__( 'نیاز به راهنمایی دارید؟', 'jaamstore' ); ?></strong>
					<p><?php echo 'contact' === $args['service'] && $number ? esc_html__( 'مستقیم با واحد پشتیبانی و مشاوره جم استور تماس بگیرید:', 'jaamstore' ) . ' ' . esc_html( $number ) : esc_html__( 'با کارشناسان جم استور در ارتباط باشید.', 'jaamstore' ); ?></p>
				</div>
				<?php echo wp_kses( Icons::get( 'arrow-left', 20 ), Icons::allowed() ); ?>
			</a>
		</div>
	</div>
	<?php endwhile; ?>
</main>
<?php get_footer(); ?>
