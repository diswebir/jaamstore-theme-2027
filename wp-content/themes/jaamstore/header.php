<!doctype html>
<html <?php language_attributes(); ?>
<?php
if ( ! is_rtl() ) {
	echo ' dir="rtl"';
}
?>
>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body id="jaam-top" <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link skip" href="#main"><?php esc_html_e( 'پرش به محتوا', 'jaamstore' ); ?></a>
<?php
use JaamStore\Navigation\{MegaMenuResolver as Nav, Shell};
use JaamStore\UI\Icons;

$frame = JaamStore\Navigation\Frame::settings( 'masthead' );
if ( 'hidden' !== $frame['mode'] ) :
	$settings = jaam_settings( 'header' );
	$groups   = Nav::groups( $settings );
	$contact  = jaam_settings( 'contact' );
	$phone    = \JaamStore\Meta::populated( $contact['mobile'] ) ?? $contact['phone'];
	?>
	<?php jaam_placement( 'notice' ); ?>
	<header class="site-header site-header--pro"
		<?php
		if ( 'builder' === $frame['mode'] ) :
			?>
			data-sticky="<?php echo esc_attr( $frame['sticky'] ); ?>"<?php endif; ?>>
		<?php if ( 'builder' === $frame['mode'] ) : ?>
			<?php JaamStore\Navigation\Frame::render( $frame, true ); ?>
		<?php else : ?>
			<div class="header-utility">
				<div class="wrap header-utility__inner">
					<p class="header-utility__message">
						<?php echo wp_kses( Icons::get( 'sparkles', 16 ), Icons::allowed() ); ?>
						<span><?php esc_html_e( 'پشتیبانی قبل و بعد از خرید', 'jaamstore' ); ?></span>
					</p>
					<div class="header-utility__links">
						<?php if ( $phone ) : ?>
							<a class="header-utility__link" href="<?php echo esc_url( Nav::route( 'contact' ) ); ?>" aria-label="<?php esc_attr_e( 'مشاوره خرید', 'jaamstore' ); ?>">
								<?php echo wp_kses( Icons::get( 'headset', 16 ), Icons::allowed() ); ?>
								<span><?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?></span>
								<bdi dir="ltr"><?php echo esc_html( $phone ); ?></bdi>
							</a>
						<?php endif; ?>
						<?php if ( ! empty( $contact['email'] ) ) : ?>
							<a class="header-utility__link header-utility__email" href="<?php echo esc_url( 'mailto:' . $contact['email'] ); ?>" aria-label="<?php esc_attr_e( 'ایمیل فروشگاه', 'jaamstore' ); ?>">
								<?php echo wp_kses( Icons::get( 'mail', 16 ), Icons::allowed() ); ?>
								<bdi dir="ltr"><?php echo esc_html( $contact['email'] ); ?></bdi>
							</a>
						<?php endif; ?>
						<a class="header-utility__link" href="<?php echo esc_url( Nav::route( 'tracing' ) ); ?>" aria-label="<?php esc_attr_e( 'پیگیری سفارش', 'jaamstore' ); ?>">
							<?php echo wp_kses( Icons::get( 'package-check', 16 ), Icons::allowed() ); ?>
							<span><?php esc_html_e( 'پیگیری سفارش', 'jaamstore' ); ?></span>
						</a>
					</div>
				</div>
			</div>
			<div class="wrap masthead">
				<button class="icon-button mobile-menu-button" type="button" data-modal-open="phone-menu" aria-label="<?php esc_attr_e( 'منو', 'jaamstore' ); ?>">
					<?php echo wp_kses( Icons::get( 'menu' ), Icons::allowed() ); ?>
					<span class="mobile-menu-label"><?php esc_html_e( 'منو', 'jaamstore' ); ?></span>
				</button>
				<div class="masthead-brand">
					<?php
					get_template_part(
						'template-parts/ui/brand',
						null,
						array(
							'logo'          => (string) ( $frame['logo'] ?? '' ),
							'brand_desktop' => (string) ( $frame['brand_desktop'] ?? 'both' ),
							'brand_mobile'  => (string) ( $frame['brand_mobile'] ?? 'both' ),
						)
					);
					?>
				</div>
				<div class="masthead-search">
					<?php get_template_part( 'template-parts/navigation/search-bar', null, $settings ); ?>
				</div>
				<div class="header-actions">
					<a class="account-link header-action header-action--account" href="<?php echo esc_url( Nav::route( 'my_account' ) ); ?>" aria-label="<?php echo esc_attr( jaam_label( 'general', 'account' ) ); ?>">
						<span class="header-action__icon"><?php echo wp_kses( Icons::get( 'user-round' ), Icons::allowed() ); ?></span>
						<span class="header-action__label"><?php echo esc_html( jaam_label( 'general', 'account' ) ); ?></span>
					</a>
					<span class="action-divider" aria-hidden="true"></span>
					<?php
					foreach (
						array(
							'wishlist' => array( 'heart', esc_html__( 'علاقه‌مندی‌ها', 'jaamstore' ) ),
							'cart'     => array( 'shopping-cart', esc_html( jaam_label( 'customer', 'cart' ) ) ),
						) as $key => [ $icon, $title ]
					) :
						?>
						<a class="header-action counter-link counter-link--<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $title ); ?>" href="<?php echo esc_url( Nav::route( $key ) ); ?>">
							<span class="header-action__icon"><?php echo wp_kses( Icons::get( $icon, 22 ), Icons::allowed() ); ?></span>
							<span class="header-action__label"><?php echo esc_html( $title ); ?></span>
							<?php
							echo wp_kses(
								Shell::badge( $key ),
								array(
									'i' => array(
										'hidden'     => true,
										'data-count' => true,
									),
								)
							);
							?>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
		<?php if ( 'classic' === $frame['mode'] || $frame['nav'] ) : ?>
			<div class="nav-shell">
				<?php get_template_part( 'template-parts/navigation/desktop-megamenu', null, array( 'groups' => $groups ) ); ?>
			</div>
		<?php endif; ?>
	</header>
	<div class="mega-shade" hidden></div>
	<?php
	get_template_part(
		'template-parts/navigation/mobile-drawer',
		null,
		array(
			'groups' => $groups,
			'bar'    => 'classic' === $frame['mode'] || $frame['bar'],
		)
	);
	?>
	<?php jaam_placement( 'header' ); ?>
<?php endif; ?>
