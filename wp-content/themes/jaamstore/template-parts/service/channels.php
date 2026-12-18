<?php $contact = jaam_settings( 'contact' ); ?>
<?php
foreach ( array(
	'mobile' => 'tel:',
	'phone'  => 'tel:',
	'email'  => 'mailto:',
) as $key => $prefix ) :
	?>
	<?php if ( $contact[ $key ] ) : ?>
		<a class="contact-line" href="<?php echo esc_url( $prefix . $contact[ $key ] ); ?>"><bdi dir="ltr"><?php echo esc_html( $contact[ $key ] ); ?></bdi></a>
	<?php endif; ?>
<?php endforeach; ?>
<?php foreach ( ( empty( $args['footer'] ) ? array( 'address', 'postal' ) : array() ) as $key ) : ?>
	<?php
	if ( $contact[ $key ] ) :
		?>
		<p><?php echo esc_html( $contact[ $key ] ); ?></p><?php endif; ?>
<?php endforeach; ?>
<?php
foreach ( array(
	'map'       => __( 'مسیریابی', 'jaamstore' ),
	'instagram' => __( 'اینستاگرام', 'jaamstore' ),
	'telegram'  => __( 'تلگرام', 'jaamstore' ),
	'whatsapp'  => __( 'واتساپ', 'jaamstore' ),
	'eitaa'     => __( 'ایتا', 'jaamstore' ),
	'rubika'    => __( 'روبیکا', 'jaamstore' ),
) as $key => $label ) :
	?>
	<?php
	if ( $contact[ $key ] ) :
		?>
		<a href="<?php echo esc_url( $contact[ $key ] ); ?>"><?php echo esc_html( $label ); ?></a><?php endif; ?>
<?php endforeach; ?>
