<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Admin\Fields;
use JaamStore\Meta;
use JaamStore\UI\Icons;
$art     = \JaamStore\Meta::populated( StudioPresets::url( Meta::page( 'contact_art' ) ) ) ?? StudioPresets::url( 'store/gear.webp' );
$contact = jaam_settings( 'contact' ); ?>
<div class="contact-location">
	<div><h2><?php echo wp_kses( Icons::get( 'map-pin' ), \JaamStore\UI\Icons::allowed() ), esc_html( \JaamStore\Meta::populated( Meta::page( 'location_title' ) ) ?? esc_html__( 'نشانی فروشگاه', 'jaamstore' ) ); ?></h2>
		<p><?php echo nl2br( esc_html( $contact['address'] ) ); ?></p>
		<?php
		if ( $contact['postal'] ) :
			?>
			<p><?php esc_html_e( 'کد پستی:', 'jaamstore' ); ?> <?php echo esc_html( $contact['postal'] ); ?></p><?php endif; ?>
		<?php
		if ( $contact['map'] ) :
			?>
			<a class="button yellow" href="<?php echo esc_url( $contact['map'] ); ?>"><?php echo esc_html( jaam_label( 'customer', 'map' ) ); ?></a><?php endif; ?>
	</div>
	<?php
	if ( $art ) :
		?>
		<img src="<?php echo esc_url( $art ); ?>" alt=""><?php endif; ?>
</div>
<?php
echo wp_kses(
	Fields::clean( array( 'map' => array( 'type' => 'map' ) ), array( 'map' => Meta::page( 'map_embed' ) ) )['map'],
	array(
		'iframe' => array(
			'src'     => true,
			'title'   => true,
			'loading' => true,
			'sandbox' => true,
		),
	)
);
?>
<div class="contact-channels">
<?php
foreach ( array(
	'phone'     => esc_html__( 'تلفن', 'jaamstore' ),
	'mobile'    => esc_html__( 'پشتیبانی', 'jaamstore' ),
	'email'     => esc_html__( 'ایمیل', 'jaamstore' ),
	'instagram' => esc_html__( 'اینستاگرام', 'jaamstore' ),
	'telegram'  => esc_html__( 'تلگرام', 'jaamstore' ),
	'whatsapp'  => esc_html__( 'واتساپ', 'jaamstore' ),
	'eitaa'     => esc_html__( 'ایتا', 'jaamstore' ),
	'rubika'    => esc_html__( 'روبیکا', 'jaamstore' ),
) as $key => $label ) :
	if ( ! $contact[ $key ] ) {
		continue;
	}
	$prefix = match ( $key ) {
		'phone', 'mobile'=>'tel:', 'email'=>'mailto:', default=>''};
	?>
	<a href="<?php echo esc_url( $prefix . $contact[ $key ] ); ?>">
		<?php echo wp_kses( Icons::get( 'mailto:' === $prefix ? 'mail' : ( $prefix ? 'phone' : 'external-link' ) ), \JaamStore\UI\Icons::allowed() ); ?>
		<span><?php echo esc_html( $label ); ?></span>
		<?php
		if ( $prefix ) :
			?>
			<bdi dir="ltr"><?php echo esc_html( $contact[ $key ] ); ?></bdi><?php endif; ?>
	</a>
<?php endforeach; ?></div>
<?php foreach ( Meta::rows( get_post_meta( get_the_ID(), '_jaam_channels', true ), array( 'title', 'details', 'url' ) ) as $channel ) : ?>
	<h2><?php echo esc_html( $channel['title'] ); ?></h2>
	<p><?php echo nl2br( esc_html( $channel['details'] ) ); ?></p>
	<?php
	if ( $channel['url'] ) :
		?>
		<a href="<?php echo esc_url( $channel['url'] ); ?>"><?php echo esc_html( jaam_label( 'customer', 'branch' ) ); ?></a><?php endif; ?>
<?php endforeach; ?>
