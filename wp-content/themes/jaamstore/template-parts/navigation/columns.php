<?php
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

$is_drawer  = ! empty( $args['drawer'] );
$is_contact = $is_drawer && 'promo-support' === ( $args['style'] ?? '' );
$daily_norm = untrailingslashit( rawurldecode( MegaMenuResolver::route( 'daily-price' ) ) );
$is_two_col = ! $is_drawer && 1 === count( $args['columns'] ) && count( $args['columns'][0]['links'] ?? array() ) >= 4;
?>
<div class="menu-cols<?php echo $is_two_col ? ' is-two-col' : ''; ?>">
<?php foreach ( $args['columns'] as $column ) : ?>
	<?php
	$col_has_special = false;
	if ( $is_drawer ) {
		foreach ( $column['links'] as $chk ) {
			$u = (string) ( $chk['url'] ?? '' );
			if ( str_starts_with( $u, 'tel:' ) || str_starts_with( $u, 'mailto:' ) || str_contains( (string) ( $chk['title'] ?? '' ), '@' ) ) {
				$col_has_special = true;
				break;
			}
		}
	}
	$col_class = ( $is_contact || $col_has_special ) ? 'menu-column is-drawer-list' : 'menu-column';
	?>
<div class="<?php echo esc_attr( $col_class ); ?>">
	<?php
	if ( $column['title'] ) :
		?>
		<h3><?php echo esc_html( $column['title'] ); ?></h3>
		<?php
	endif;
	if ( $is_contact || $col_has_special ) :
		echo '<div class="drawer-col-card">';
	endif;
	foreach ( $column['links'] as $link ) :
		$raw_title = (string) ( $link['title'] ?? '' );
		$raw_url   = (string) ( $link['url'] ?? '' );
		$is_tel    = str_starts_with( $raw_url, 'tel:' );
		$is_mail   = str_starts_with( $raw_url, 'mailto:' );
		$is_map    = 1 === preg_match( '~(?:google\.com/maps|neshan\.org|balad\.ir)~i', $raw_url );
		if ( $is_contact || $col_has_special ) :
			$label = $raw_title;
			$value = '';
			$icon  = 'chevron-left';
			if ( $is_tel ) {
				$icon = 'phone';
				if ( str_contains( $raw_title, ':' ) ) {
					[$label, $value] = array_map( 'trim', explode( ':', $raw_title, 2 ) );
				} else {
					$label = __( 'تماس تلفنی', 'jaamstore' );
					$value = $raw_title;
				}
			} elseif ( $is_mail ) {
				$icon  = 'mail';
				$label = __( 'ایمیل', 'jaamstore' );
				$value = trim( str_replace( 'mailto:', '', $raw_url ) );
			} elseif ( $is_map ) {
				$icon = 'map-pin';
			} elseif ( 1 === preg_match( '~(?:wa\.me|whatsapp\.com)~i', $raw_url ) ) {
				$icon = 'whatsapp';
			} elseif ( preg_match( '/^(.*?)\s*\(\s*(@?[A-Za-z0-9._-]+@?)\s*\)\s*$/u', $raw_title, $m ) ) {
				$label = trim( $m[1] );
				$value = '@' . trim( $m[2], '@' );
				$icon  = match ( true ) {
					1 === preg_match( '~instagram\.com~i', $raw_url ) => 'instagram',
					1 === preg_match( '~(?:t\.me|telegram\.(?:me|org))~i', $raw_url ) => 'telegram',
					1 === preg_match( '~ble\.ir~i', $raw_url ) => 'bale',
					1 === preg_match( '~eitaa\.com~i', $raw_url ) => 'eitaa',
					1 === preg_match( '~rubika\.ir~i', $raw_url ) => 'rubika',
					default => 'external-link',
				};
			}
			$url_host  = strtolower( (string) wp_parse_url( $raw_url, PHP_URL_HOST ) );
			$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$is_ext    = '' !== $url_host && $url_host !== $home_host && str_starts_with( strtolower( $raw_url ), 'http' );
			?>
			<a class="drawer-col-row" href="<?php echo esc_url( $raw_url ); ?>"<?php echo $is_ext ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
				<span class="drawer-col-label">
					<?php
					if ( 'chevron-left' !== $icon ) {
						echo wp_kses( Icons::get( $icon, 15 ), Icons::allowed() );
					}
					?>
					<span><?php echo esc_html( $label ); ?></span>
				</span>
				<?php if ( '' !== $value ) : ?>
					<bdi class="drawer-col-val" dir="ltr"><?php echo esc_html( $value ); ?></bdi>
				<?php else : ?>
					<?php echo wp_kses( Icons::get( 'chevron-left', 15 ), Icons::allowed() ); ?>
				<?php endif; ?>
			</a>
			<?php
		else :
			$is_daily_link = '' !== $daily_norm && untrailingslashit( rawurldecode( trim( $raw_url ) ) ) === $daily_norm;
			if ( $is_daily_link ) :
				?>
<a class="menu-link-price" href="<?php echo esc_url( $raw_url ); ?>"><?php echo wp_kses( Icons::get( 'list', 15 ), Icons::allowed() ); ?><span><?php echo esc_html( $raw_title ); ?></span><em><?php esc_html_e( 'به‌روز', 'jaamstore' ); ?></em></a>
				<?php
			elseif ( $is_two_col ) :
				?>
<a href="<?php echo esc_url( $raw_url ); ?>"><span><?php echo esc_html( $raw_title ); ?></span></a>
				<?php
			else :
				?>
<a href="<?php echo esc_url( $raw_url ); ?>">
				<?php
				echo esc_html( $raw_title );
				if ( ! empty( $link['empty'] ) ) :
					?>
	<small><?php esc_html_e( 'بدون محصول', 'jaamstore' ); ?></small><?php endif; ?></a>
				<?php
			endif;
		endif;
	endforeach;
	if ( $is_contact || $col_has_special ) :
		echo '</div>';
	endif;
	?>
</div>
<?php endforeach; ?></div>
