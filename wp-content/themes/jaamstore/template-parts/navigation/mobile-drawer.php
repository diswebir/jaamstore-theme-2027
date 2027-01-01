<?php
use JaamStore\Navigation\{MegaMenuResolver as Nav, Shell};
use JaamStore\UI\Icons;
?>
<dialog class="modal phone-drawer" id="phone-menu" aria-labelledby="phone-title"><div class="modal-inside">
<div class="modal-title"><h2 id="phone-title"><?php esc_html_e( 'منوی', 'jaamstore' ); ?> <?php echo esc_html( \JaamStore\Meta::populated( jaam_settings( 'brand' )['name'] ) ?? get_bloginfo( 'name' ) ); ?></h2><button data-modal-close aria-label="<?php esc_attr_e( 'بستن', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'x' ), \JaamStore\UI\Icons::allowed() ); ?></button></div>
<div class="drawer-body"><div class="drawer-shortcuts"><?php Shell::menu( 'mobile_shortcuts' ); ?></div>
<?php foreach ( $args['groups'] as $group ) : ?>
<div class="drawer-group"><button aria-expanded="false"><?php echo wp_kses( Icons::get( $group['icon'] ), \JaamStore\UI\Icons::allowed() ), esc_html( $group['title'] ), wp_kses( Icons::get( 'chevron-down' ), \JaamStore\UI\Icons::allowed() ); ?></button>
<div class="drawer-child<?php echo 'promo-support' === ( $group['style'] ?? '' ) ? ' is-contact' : ''; ?>" hidden><a href="<?php echo esc_url( $group['url'] ); ?>"><span><?php echo esc_html( \JaamStore\Meta::populated( $group['heading'] ?? '' ) ?? ( __( 'مشاهده همه', 'jaamstore' ) . ' ' . $group['title'] ) ); ?></span><?php echo wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?></a>
	<?php get_template_part( 'template-parts/navigation/columns', null, $group + array( 'drawer' => true ) ); ?></div></div>
<?php endforeach; ?>
<h3><?php esc_html_e( 'خدمات مشتریان', 'jaamstore' ); ?></h3><div class="drawer-services"><?php Shell::menu( 'footer_service', array(), true ); ?></div>
<?php Shell::support_banner(); ?></div></div></dialog>
<?php if ( $args['bar'] ?? true ) : ?>
<nav class="mobile-bottom" aria-label="<?php esc_attr_e( 'ناوبری موبایل', 'jaamstore' ); ?>">
	<?php
	foreach ( array(
		'home'       => array( 'home', esc_html__( 'خانه', 'jaamstore' ) ),
		'categories' => array( 'layout-grid', esc_html__( 'دسته‌بندی', 'jaamstore' ) ),
		'compare'    => array( 'arrow-right-left', esc_html__( 'مقایسه', 'jaamstore' ) ),
		'cart'       => array( 'shopping-cart', esc_html__( 'سبد خرید', 'jaamstore' ) ),
		'my_account' => array( 'user-round', esc_html__( 'حساب من', 'jaamstore' ) ),
	) as $key => [$icon, $title] ) :
		$active = match ( $key ) {
			'home'=>is_front_page(), 'categories'=>is_tax( 'product_cat' ) || is_post_type_archive( 'product' ), default=>false};
		$url    = 'home' === $key ? home_url( '/' ) : Nav::route( $key );
		$active = $active || ( 'home' !== $key && is_page() && get_permalink( get_queried_object_id() ) === $url );
		$button = 'categories' === $key;
		echo $button ? '<button type="button" data-modal-open="phone-menu"' : '<a href="' . esc_url( $url ) . '"';
		echo ! $button && $active ? ' aria-current="page">' : '>';
		?>
<span>
		<?php
		echo wp_kses( Icons::get( $icon ), \JaamStore\UI\Icons::allowed() );
		if ( in_array( $key, array( 'compare', 'cart' ), true ) ) {
			echo wp_kses(
				Shell::badge( $key ),
				array(
					'i' => array(
						'hidden'     => true,
						'data-count' => true,
					),
				)
			);
		}
		?>
</span>
		<?php
		echo esc_html( $title ), $button ? '</button>' : '</a>';
endforeach;
	?>
</nav>
<?php endif; ?>
