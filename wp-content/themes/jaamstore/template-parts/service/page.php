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
			<a class="contact-line" href="<?php echo esc_url( 'contact' === $args['service'] && $number ? 'tel:' . $number : Nav::route( 'contact' ) ); ?>">
				<?php echo wp_kses( Icons::get( 'headset' ), \JaamStore\UI\Icons::allowed() ); ?><span><?php esc_html_e( 'نیاز به راهنمایی دارید؟ ارتباط با پشتیبانی', 'jaamstore' ); ?></span><?php echo wp_kses( Icons::get( 'chevron-left' ), \JaamStore\UI\Icons::allowed() ); ?>
			</a>
		</div>
	</div>
	<?php endwhile; ?>
</main>
<?php get_footer(); ?>
