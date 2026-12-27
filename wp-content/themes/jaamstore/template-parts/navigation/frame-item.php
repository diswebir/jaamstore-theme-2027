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
	case 'social':
		$frame_contact = jaam_settings( 'contact' );
		$frame_socials = array(
			'instagram' => array( 'instagram', __( 'اینستاگرام', 'jaamstore' ) ),
			'bale'      => array( 'bale', __( 'بله', 'jaamstore' ) ),
			'telegram'  => array( 'telegram', __( 'تلگرام', 'jaamstore' ) ),
			'whatsapp'  => array( 'whatsapp', __( 'واتساپ', 'jaamstore' ) ),
			'eitaa'     => array( 'eitaa', __( 'ایتا', 'jaamstore' ) ),
			'rubika'    => array( 'rubika', __( 'روبیکا', 'jaamstore' ) ),
		);
		?>
		<div class="frame-social">
			<?php foreach ( $frame_socials as $key => [$icon, $label] ) : ?>
				<?php
				if ( empty( $frame_contact[ $key ] ) ) {
					continue;
				}
				?>
				<a class="is-<?php echo esc_attr( $key ); ?>" href="<?php echo esc_url( (string) $frame_contact[ $key ] ); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr( $label ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
					<?php echo wp_kses( Icons::get( $icon, 18 ), Icons::allowed() ); ?>
				</a>
			<?php endforeach; ?>
		</div>
		<?php
		break;
	case 'divider':
		?>
		<hr class="frame-divider">
		<?php
		break;
	case 'html':
		$frame_html = trim( (string) ( $config['html'] ?? '' ) );
		if ( '' !== $frame_html ) {
			?>
			<div class="frame-html"><?php echo wp_kses_post( do_shortcode( $frame_html ) ); ?></div>
			<?php
		}
		break;
	case 'announce':
		$frame_text = trim( (string) ( $config['announce_text'] ?? '' ) );
		if ( '' !== $frame_text ) {
			$frame_url = (string) ( $config['announce_url'] ?? '' );
			?>
			<div class="frame-announce">
				<?php if ( $frame_url ) : ?>
					<a href="<?php echo esc_url( $frame_url ); ?>"><?php echo esc_html( $frame_text ); ?><span aria-hidden="true"> ←</span></a>
				<?php else : ?>
					<span><?php echo esc_html( $frame_text ); ?></span>
				<?php endif; ?>
			</div>
			<?php
		}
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
		break;
	case 'channels':
		printf( '<h3>%s</h3>', esc_html( JaamStore\UI\FooterSupport::heading() ) );
		get_template_part( 'template-parts/service/channels', null, array( 'footer' => true ) );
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
		printf( '<a class="back-top" href="#jaam-top">%s</a>', esc_html( jaam_label( 'general', 'back' ) ) );
		break;
}
