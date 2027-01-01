<?php
use JaamStore\UI\FooterSupport;
use JaamStore\UI\Icons;

$in_foot = ! empty( $args['footer'] );
if ( ! $in_foot ) :
	$contact = jaam_settings( 'contact' );
	foreach ( array(
		'mobile' => array( 'tel:', 'headset' ),
		'phone'  => array( 'tel:', 'phone' ),
		'email'  => array( 'mailto:', 'mail' ),
	) as $key => [$prefix, $icon] ) :
		if ( empty( $contact[ $key ] ) ) {
			continue;
		}
		?>
		<a class="contact-line" href="<?php echo esc_url( 'mailto:' === $prefix ? $prefix . $contact[ $key ] : \JaamStore\Navigation\Shell::tel_href( (string) $contact[ $key ] ) ); ?>"><?php echo wp_kses( Icons::get( $icon, 18 ), Icons::allowed() ); ?><bdi dir="ltr"><?php echo esc_html( $contact[ $key ] ); ?></bdi></a>
	<?php endforeach; ?>
	<?php foreach ( array( 'address', 'postal' ) as $key ) : ?>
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
		if ( empty( $contact[ $key ] ) ) {
			continue;
		}
		?>
		<a href="<?php echo esc_url( $contact[ $key ] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $label ), wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?></a>
	<?php endforeach; ?>
	<?php
	return;
endif;

$fs        = FooterSupport::data();
$style     = $fs['style'];
$direct    = $fs['direct'];
$primary   = $fs['primary'];
$secondary = $fs['secondary'];
$address   = $fs['address'];
$socials   = $fs['socials'];
$hours     = $fs['hours'];
$show_copy = $fs['show_copy'];
$map       = $fs['map'];
?>
<div class="jaam-fs jaam-fs--<?php echo esc_attr( $style ); ?>" data-fs-style="<?php echo esc_attr( $style ); ?>">
<?php if ( 'minimal' === $style ) : ?>
	<?php if ( $direct || $address ) : ?>
		<div class="jaam-fs-s1-list">
			<?php foreach ( $direct as $item ) : ?>
				<a class="jaam-fs-s1-item" href="<?php echo esc_url( $item['href'] ); ?>">
					<span class="jaam-fs-s1-ico"><?php echo wp_kses( Icons::get( $item['icon'], $item['is_email'] || 'mobile' !== $item['key'] ? 17 : 18 ), Icons::allowed() ); ?></span>
					<span class="jaam-fs-s1-meta">
						<span class="jaam-fs-s1-lbl"><?php echo esc_html( $item['label'] ); ?></span>
						<bdi class="jaam-fs-s1-val<?php echo $item['is_email'] ? ' is-email' : ''; ?>" dir="ltr"><?php echo esc_html( $item['shown'] ); ?></bdi>
					</span>
				</a>
			<?php endforeach; ?>
			<?php if ( $address ) : ?>
				<a class="jaam-fs-s1-item is-address" href="<?php echo esc_url( $address['url'] ); ?>">
					<span class="jaam-fs-s1-ico"><?php echo wp_kses( Icons::get( 'map-pin', 17 ), Icons::allowed() ); ?></span>
					<span class="jaam-fs-s1-meta">
						<span class="jaam-fs-s1-lbl"><?php echo esc_html( $address['label'] ); ?></span>
						<span class="jaam-fs-s1-val is-address"><?php echo esc_html( $address['text'] ); ?></span>
					</span>
				</a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( $socials ) : ?>
		<div class="jaam-fs-s1-socials">
			<?php foreach ( $socials as $social ) : ?>
				<a class="jaam-fs-s1-soc is-<?php echo esc_attr( $social['slug'] ); ?>" href="<?php echo esc_url( $social['url'] ); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr( $social['title'] ); ?>" aria-label="<?php echo esc_attr( $social['label'] ); ?>"><?php echo wp_kses( Icons::get( $social['icon'], 18 ), Icons::allowed() ); ?></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
<?php elseif ( 'card' === $style ) : ?>
	<?php if ( $primary || $secondary || $address ) : ?>
		<div class="jaam-fs-s2-card">
			<?php if ( $primary ) : ?>
				<a class="jaam-fs-s2-main" href="<?php echo esc_url( $primary['href'] ); ?>">
					<span class="jaam-fs-s2-badge"><?php echo wp_kses( Icons::get( $primary['icon'], 20 ), Icons::allowed() ); ?></span>
					<span class="jaam-fs-s2-main-copy">
						<small><?php echo esc_html( $primary['label'] ); ?></small>
						<bdi dir="ltr"><?php echo esc_html( $primary['shown'] ); ?></bdi>
					</span>
				</a>
			<?php endif; ?>
			<?php if ( $secondary || $address ) : ?>
				<div class="jaam-fs-s2-sub">
					<?php foreach ( $secondary as $item ) : ?>
						<a href="<?php echo esc_url( $item['href'] ); ?>">
							<span><?php echo wp_kses( Icons::get( $item['icon'], 14 ), Icons::allowed() ), esc_html( $item['label'] ); ?></span>
							<bdi class="<?php echo $item['is_email'] ? 'is-email' : ''; ?>" dir="ltr"><?php echo esc_html( $item['shown'] ); ?></bdi>
						</a>
					<?php endforeach; ?>
					<?php if ( $address ) : ?>
						<a class="is-address" href="<?php echo esc_url( $address['url'] ); ?>">
							<span><?php echo wp_kses( Icons::get( 'map-pin', 14 ), Icons::allowed() ), esc_html( $address['label'] ); ?></span>
							<span class="jaam-fs-s2-addr"><?php echo esc_html( $address['text'] ); ?></span>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( $socials ) : ?>
		<div class="jaam-fs-s2-socials">
			<?php foreach ( $socials as $social ) : ?>
				<a class="jaam-fs-s2-pill is-<?php echo esc_attr( $social['slug'] ); ?>" href="<?php echo esc_url( $social['url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<?php echo wp_kses( Icons::get( $social['icon'], 16 ), Icons::allowed() ); ?>
					<span><?php echo esc_html( $social['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
<?php elseif ( 'contrast' === $style ) : ?>
	<?php if ( $primary ) : ?>
		<a class="jaam-fs-s3-cta" href="<?php echo esc_url( $primary['href'] ); ?>">
			<span class="jaam-fs-s3-cta-info">
				<small><?php echo esc_html( $primary['label'] ); ?></small>
				<bdi dir="ltr"><?php echo esc_html( $primary['shown'] ); ?></bdi>
			</span>
			<span class="jaam-fs-s3-cta-ico"><?php echo wp_kses( Icons::get( $primary['icon'], 20 ), Icons::allowed() ); ?></span>
		</a>
	<?php endif; ?>
	<?php if ( $secondary || $address ) : ?>
		<div class="jaam-fs-s3-links">
			<?php foreach ( $secondary as $item ) : ?>
				<a href="<?php echo esc_url( $item['href'] ); ?>">
					<?php echo wp_kses( Icons::get( $item['icon'], 16 ), Icons::allowed() ); ?>
					<?php if ( ! $item['is_email'] || $item['custom_label'] ) : ?>
						<span><?php echo esc_html( $item['label'] . ':' ); ?></span>
					<?php endif; ?>
					<bdi class="<?php echo $item['is_email'] ? 'is-email' : ''; ?>" dir="ltr"><?php echo esc_html( $item['shown'] ); ?></bdi>
				</a>
			<?php endforeach; ?>
			<?php if ( $address ) : ?>
				<a class="is-address" href="<?php echo esc_url( $address['url'] ); ?>">
					<?php echo wp_kses( Icons::get( 'map-pin', 16 ), Icons::allowed() ); ?>
					<span class="jaam-fs-s3-addr"><?php echo esc_html( $address['text'] ); ?></span>
				</a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( $socials ) : ?>
		<div class="jaam-fs-s3-socials">
			<?php foreach ( $socials as $social ) : ?>
				<a class="jaam-fs-s3-chip is-<?php echo esc_attr( $social['slug'] ); ?>" href="<?php echo esc_url( $social['url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<?php echo wp_kses( Icons::get( $social['icon'], 14 ), Icons::allowed() ); ?>
					<span><?php echo esc_html( $social['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
<?php elseif ( 'editorial' === $style ) : ?>
	<?php if ( $direct || $address ) : ?>
		<div class="jaam-fs-s4-rows">
			<?php foreach ( $direct as $item ) : ?>
				<a class="jaam-fs-s4-row" href="<?php echo esc_url( $item['href'] ); ?>">
					<span class="jaam-fs-s4-row-lbl"><?php echo wp_kses( Icons::get( $item['icon'], 15 ), Icons::allowed() ), esc_html( $item['label'] ); ?></span>
					<bdi class="<?php echo $item['is_email'] ? 'is-email' : ''; ?>" dir="ltr"><?php echo esc_html( $item['shown'] ); ?></bdi>
				</a>
			<?php endforeach; ?>
			<?php if ( $address ) : ?>
				<a class="jaam-fs-s4-row is-address" href="<?php echo esc_url( $address['url'] ); ?>">
					<span class="jaam-fs-s4-row-lbl"><?php echo wp_kses( Icons::get( 'map-pin', 15 ), Icons::allowed() ), esc_html( $address['label'] ); ?></span>
					<span class="jaam-fs-s4-addr"><?php echo esc_html( $address['text'] ); ?></span>
				</a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( ( $direct || $address ) && $socials ) : ?>
		<div class="jaam-fs-s4-divider" aria-hidden="true"></div>
	<?php endif; ?>
	<?php if ( $socials ) : ?>
		<div class="jaam-fs-s4-socials">
			<?php foreach ( $socials as $social ) : ?>
				<a class="jaam-fs-s4-soc" href="<?php echo esc_url( $social['url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<span class="jaam-fs-s4-dot is-<?php echo esc_attr( $social['slug'] ); ?>" aria-hidden="true"></span>
					<span class="jaam-fs-s4-soc-copy">
						<strong><?php echo esc_html( $social['label'] ); ?></strong>
						<?php if ( '' !== $social['handle'] ) : ?>
							<bdi dir="ltr"><?php echo esc_html( $social['handle'] ); ?></bdi>
						<?php endif; ?>
					</span>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
<?php elseif ( 'dock' === $style ) : ?>
	<?php if ( '' !== $hours ) : ?>
		<div class="jaam-fs-s5-hours"><i aria-hidden="true"></i><span><?php echo esc_html( $hours ); ?></span></div>
	<?php endif; ?>
	<?php if ( $direct || $address ) : ?>
		<div class="jaam-fs-s5-pills">
			<?php foreach ( $direct as $item ) : ?>
				<div class="jaam-fs-s5-pill">
					<a href="<?php echo esc_url( $item['href'] ); ?>">
						<span class="jaam-fs-s5-pill-l">
							<?php echo wp_kses( Icons::get( $item['icon'], 14 ), Icons::allowed() ); ?>
							<?php if ( ! $item['is_email'] || $item['custom_label'] ) : ?>
								<span><?php echo esc_html( $item['label'] ); ?></span>
							<?php endif; ?>
						</span>
						<bdi class="<?php echo $item['is_email'] ? 'is-email' : ''; ?>" dir="ltr"><?php echo esc_html( $item['shown'] ); ?></bdi>
					</a>
					<?php if ( $show_copy ) : ?>
						<button type="button" class="jaam-fs-s5-copy" data-copy="<?php echo esc_attr( $item['raw'] ); ?>" title="<?php esc_attr_e( 'کپی', 'jaamstore' ); ?>" aria-label="<?php /* translators: %s: Contact method label. */ echo esc_attr( sprintf( __( 'کپی %s', 'jaamstore' ), $item['label'] ) ); ?>"><?php echo wp_kses( Icons::get( 'clipboard', 14 ), Icons::allowed() ); ?></button>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<?php if ( $address ) : ?>
				<div class="jaam-fs-s5-pill is-address">
					<a href="<?php echo esc_url( $address['url'] ); ?>">
						<span class="jaam-fs-s5-pill-l">
							<?php echo wp_kses( Icons::get( 'map-pin', 14 ), Icons::allowed() ); ?>
							<span><?php echo esc_html( $address['label'] ); ?></span>
						</span>
						<span class="jaam-fs-s5-addr"><?php echo esc_html( $address['text'] ); ?></span>
					</a>
					<?php if ( $show_copy ) : ?>
						<button type="button" class="jaam-fs-s5-copy" data-copy="<?php echo esc_attr( $address['text'] ); ?>" title="<?php esc_attr_e( 'کپی', 'jaamstore' ); ?>" aria-label="<?php /* translators: %s: Contact method label. */ echo esc_attr( sprintf( __( 'کپی %s', 'jaamstore' ), $address['label'] ) ); ?>"><?php echo wp_kses( Icons::get( 'clipboard', 14 ), Icons::allowed() ); ?></button>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( $socials ) : ?>
		<div class="jaam-fs-s5-dock">
			<?php foreach ( $socials as $social ) : ?>
				<a class="is-<?php echo esc_attr( $social['slug'] ); ?>" href="<?php echo esc_url( $social['url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<?php echo wp_kses( Icons::get( $social['icon'], 18 ), Icons::allowed() ); ?>
					<span><?php echo esc_html( $social['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
<?php endif; ?>
<?php if ( $map ) : ?>
	<a class="jaam-fs-map" href="<?php echo esc_url( $map['url'] ); ?>" target="_blank" rel="noopener noreferrer">
		<?php echo wp_kses( Icons::get( 'map-pin', 15 ), Icons::allowed() ); ?>
		<span><?php echo esc_html( $map['label'] ); ?></span>
		<?php echo wp_kses( Icons::get( 'arrow-left', 14 ), Icons::allowed() ); ?>
	</a>
<?php endif; ?>
</div>
