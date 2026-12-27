<?php
use JaamStore\Navigation\{MegaMenuResolver as Nav, Shell};
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;

$component = $args['id'];
$config    = $args['config'];
$brand     = jaam_settings( 'brand' );
switch ( $component ) {
	case 'brand':
		get_template_part( 'template-parts/ui/brand', null, $config );
		break;
	case 'menu':
		?>
		<button class="icon-button mobile-menu-button" data-modal-open="phone-menu" aria-label="<?php esc_attr_e( 'منو', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'menu' ), Icons::allowed() ); ?></button>
		<?php
		break;
	case 'search':
		get_template_part( 'template-parts/navigation/search-bar', null, jaam_settings( 'header' ) );
		break;
	case 'phone':
		Shell::support();
		break;
	case 'account':
		?>
		<a class="account-link" href="<?php echo esc_url( Nav::route( 'my_account' ) ); ?>"><?php echo wp_kses( Icons::get( 'user-round' ), Icons::allowed() ), esc_html( jaam_label( 'general', 'account' ) ); ?></a>
		<?php
		break;
	case 'wishlist':
	case 'cart':
	case 'compare':
		$icons = array(
			'wishlist' => 'heart',
			'cart'     => 'shopping-cart',
			'compare'  => 'arrow-right-left',
		);
		$names = array(
			'wishlist' => __( 'علاقه‌مندی‌ها', 'jaamstore' ),
			'cart'     => jaam_label( 'customer', 'cart' ),
			'compare'  => __( 'مقایسه', 'jaamstore' ),
		);
		?>
		<a class="icon-button counter-link" href="<?php echo esc_url( Nav::route( $component ) ); ?>" aria-label="<?php echo esc_attr( $names[ $component ] ); ?>">
		<?php
		echo wp_kses( Icons::get( $icons[ $component ], 24 ), Icons::allowed() ), wp_kses(
			Shell::badge( $component ),
			array(
				'i' => array(
					'hidden'     => true,
					'data-count' => true,
				),
			)
		);
		?>
													</a>
		<?php
		break;
	case 'links':
		foreach ( $config['links'] as $link ) {
			if ( $link['title'] && $link['url'] ) {
				printf( '<a class="frame-link" href="%s">%s%s</a>', esc_url( $link['url'] ), wp_kses( Icons::get( $link['icon'] ), Icons::allowed() ), esc_html( $link['title'] ) );
			}
		}
		break;
	case 'content':
		$picture = StudioPresets::url( $config['picture'] );
		if ( $picture ) {
			printf( '<figure class="frame-content-media"><img loading="lazy" decoding="async" src="%s" alt=""></figure>', esc_url( $picture ) );
		}
		if ( '' !== trim( wp_strip_all_tags( $config['copy'] ) ) ) {
			printf( '<div class="frame-content-copy">%s</div>', wp_kses_post( wpautop( $config['copy'] ) ) );
		}
		break;
	case 'cta':
		if ( $config['cta_text'] && $config['cta_url'] ) {
			printf( '<a class="button yellow" href="%s">%s</a>', esc_url( $config['cta_url'] ), esc_html( $config['cta_text'] ) );
		}
		break;
	case 'badges':
		foreach ( $config['badges'] as $badge ) {
			$image = StudioPresets::url( $badge['image'] );
			if ( $image && $badge['title'] && $badge['url'] ) {
				printf( '<a class="frame-badge" href="%s" rel="noopener noreferrer"><img loading="lazy" decoding="async" src="%s" alt="%s"></a>', esc_url( $badge['url'] ), esc_url( $image ), esc_attr( $badge['title'] ) );
			}
		}
		break;
	case 'quick':
	case 'service':
		$menu_title = jaam_label( 'general', 'quick' === $component ? 'quick' : 'services' );
		printf( '<h3>%s</h3><nav class="frame-menu" aria-label="%s">', esc_html( $menu_title ), esc_attr( $menu_title ) );
		Shell::menu( 'footer_' . $component );
		echo '</nav>';
		break;
	case 'about':
		printf( '<div class="frame-about-text">%s</div>', nl2br( esc_html( $brand['about'] ) ) );
		break;
	case 'channels':
		$channels_title = JaamStore\UI\FooterSupport::heading();
		printf( '<h3>%s</h3><nav class="frame-menu" aria-label="%s">', esc_html( $channels_title ), esc_attr( $channels_title ) );
		get_template_part( 'template-parts/service/channels', null, array( 'footer' => true ) );
		echo '</nav>';
		break;
	case 'copyright':
		?>
		<div class="footer-end is-frame">
			<p class="footer-copy"><?php echo esc_html( $brand['copyright'] ); ?></p>
			<p class="footer-credit">
				<span><?php esc_html_e( 'طراحی و توسعه توسط', 'jaamstore' ); ?></span>
				<a class="footer-credit-link" href="https://disweb.ir" target="_blank" rel="noopener">
					<strong><?php esc_html_e( 'دیس وب', 'jaamstore' ); ?></strong>
					<bdi dir="ltr">disweb.ir</bdi>
				</a>
			</p>
		</div>
		<?php
		break;
	case 'back':
		printf( '<a class="back-top frame-back-top" href="#jaam-top">%s%s</a>', wp_kses( Icons::get( 'arrow-up', 16 ), Icons::allowed() ), esc_html( jaam_label( 'general', 'back' ) ) );
		break;
}
