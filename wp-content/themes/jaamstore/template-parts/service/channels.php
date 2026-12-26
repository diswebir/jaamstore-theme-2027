<?php
use JaamStore\UI\Icons;
$contact = jaam_settings( 'contact' );
$in_foot = ! empty( $args['footer'] );
foreach ( array(
	'mobile' => array( 'tel:', 'headset' ),
	'phone'  => array( 'tel:', 'phone' ),
	'email'  => array( 'mailto:', 'mail' ),
) as $key => [$prefix, $icon] ) :
	if ( empty( $contact[ $key ] ) ) {
		continue;
	}
	?>
	<a class="<?php echo $in_foot ? '' : 'contact-line'; ?>" href="<?php echo esc_url( $prefix . $contact[ $key ] ); ?>"><?php echo wp_kses( Icons::get( $icon, 18 ), Icons::allowed() ); ?><bdi dir="ltr"><?php echo esc_html( $contact[ $key ] ); ?></bdi></a>
<?php endforeach; ?>
<?php foreach ( ( $in_foot ? array() : array( 'address', 'postal' ) ) as $key ) : ?>
	<?php if ( ! empty( $contact[ $key ] ) ) : ?>
		<p><?php echo esc_html( $contact[ $key ] ); ?></p>
	<?php endif; ?>
<?php endforeach; ?>
<?php
foreach ( array(
	'map'       => __( 'مسیریابی', 'jaamstore' ),
	'instagram' => __( 'اینستاگرام جم استور', 'jaamstore' ),
	'bale'      => __( 'پیام‌رسان بله جم استور', 'jaamstore' ),
	'telegram'  => __( 'تلگرام جم استور', 'jaamstore' ),
	'whatsapp'  => __( 'واتساپ پشتیبانی', 'jaamstore' ),
	'eitaa'     => __( 'ایتا جم استور', 'jaamstore' ),
	'rubika'    => __( 'روبیکا جم استور', 'jaamstore' ),
) as $key => $label ) :
	if ( empty( $contact[ $key ] ) || ( $in_foot && 'map' === $key ) ) {
		continue;
	}
	?>
	<a href="<?php echo esc_url( $contact[ $key ] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $label ), wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?></a>
<?php endforeach; ?>
