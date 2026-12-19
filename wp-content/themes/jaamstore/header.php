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
$settings = jaam_settings( 'header' );
$groups   = Nav::groups( $settings );
?>
<?php jaam_placement( 'notice' ); ?>
<header class="site-header">
<div class="wrap masthead">
<button class="icon-button mobile-menu-button" data-modal-open="phone-menu" aria-label="<?php esc_attr_e( 'منو', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'menu' ), \JaamStore\UI\Icons::allowed() ); ?></button>
<?php
get_template_part( 'template-parts/ui/brand' );
get_template_part( 'template-parts/navigation/search-bar', null, $settings );
?>
<div class="header-actions">
<a class="account-link" href="<?php echo esc_url( Nav::route( 'my_account' ) ); ?>">
<?php
echo wp_kses( Icons::get( 'user-round' ), \JaamStore\UI\Icons::allowed() );
echo esc_html( jaam_label( 'general', 'account' ) );
?>
</a>
<span class="action-divider"></span>
<?php
foreach ( array(
	'wishlist' => array( 'heart', esc_html__( 'علاقه‌مندی‌ها', 'jaamstore' ) ),
	'cart'     => array( 'shopping-cart', esc_html( jaam_label( 'customer', 'cart' ) ) ),
) as $key => [$icon, $title] ) :
	?>
<a class="icon-button counter-link" aria-label="<?php echo esc_attr( $title ); ?>" href="<?php echo esc_url( Nav::route( $key ) ); ?>">
	<?php
	echo wp_kses( Icons::get( $icon, 24 ), \JaamStore\UI\Icons::allowed() ), wp_kses(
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
</div></div>
<?php get_template_part( 'template-parts/navigation/desktop-megamenu', null, array( 'groups' => $groups ) ); ?>
</header>
<div class="mega-shade" hidden></div>
<?php get_template_part( 'template-parts/navigation/mobile-drawer', null, array( 'groups' => $groups ) ); ?>
<?php jaam_placement( 'header' ); ?>
