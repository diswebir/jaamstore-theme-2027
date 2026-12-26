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
				printf( '<a href="%s">%s%s</a>', esc_url( $link['url'] ), wp_kses( Icons::get( $link['icon'] ), Icons::allowed() ), esc_html( $link['title'] ) );
			}
		}
		break;
	case 'content':
		$picture = StudioPresets::url( $config['picture'] );
		if ( $picture ) {
			printf( '<img loading="lazy" src="%s" alt="">', esc_url( $picture ) );
		}
		echo wp_kses_post( wpautop( $config['copy'] ) );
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
				printf( '<a href="%s" rel="noopener noreferrer"><img loading="lazy" src="%s" alt="%s"></a>', esc_url( $badge['url'] ), esc_url( $image ), esc_attr( $badge['title'] ) );
			}
		}
		break;
	case 'quick':
	case 'service':
		printf( '<h3>%s</h3>', esc_html( jaam_label( 'general', 'quick' === $component ? 'quick' : 'services' ) ) );
		Shell::menu( 'footer_' . $component );
		break;
	case 'about':
		echo nl2br( esc_html( $brand['about'] ) );
		printf( '<a class="foot-address" href="%s">%s</a>', esc_url( Nav::route( 'contact' ) ), esc_html( JaamStore\Meta::populated( jaam_settings( 'contact' )['address'] ) ?? __( 'ارتباط با ما', 'jaamstore' ) ) );
		break;
	case 'channels':
		printf( '<h3>%s</h3>', esc_html( JaamStore\UI\FooterSupport::heading() ) );
		get_template_part( 'template-parts/service/channels', null, array( 'footer' => true ) );
		break;
	case 'copyright':
		echo esc_html( $brand['copyright'] );
		break;
	case 'back':
		printf( '<a class="back-top" href="#jaam-top">%s</a>', esc_html( jaam_label( 'general', 'back' ) ) );
		break;
}
