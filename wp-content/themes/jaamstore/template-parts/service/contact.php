<?php
use JaamStore\Admin\Fields;
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Catalog\Normalizer;
use JaamStore\Meta;
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;

$art           = Meta::populated( StudioPresets::url( Meta::page( 'contact_art' ) ) ) ?? StudioPresets::url( 'store/gear.webp' );
$contact       = jaam_settings( 'contact' );
$handle        = static function ( string $key, string $url ): string {
	$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
	if ( 'whatsapp' === $key ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$digits = preg_replace( '/\D+/', '', (string) ( $query['phone'] ?? '' ) );
		if ( '' !== $digits ) {
			return '+' . $digits;
		}
	}
	$segment = basename( $path );
	if ( ( '' !== $segment && ! str_contains( $segment, '.' ) ) || ( 'instagram' === $key && '' !== $segment ) ) {
		return '@' . rawurldecode( $segment );
	}
	return '';
};
$phone_display = static function ( string $raw ): string {
	$digits = preg_replace( '/\D+/', '', Normalizer::latin( $raw ) );
	if ( 11 === strlen( $digits ) && str_starts_with( $digits, '09' ) ) {
		return substr( $digits, 0, 4 ) . ' ' . substr( $digits, 4, 3 ) . ' ' . substr( $digits, 7 );
	}
	if ( 11 === strlen( $digits ) && str_starts_with( $digits, '031' ) ) {
		return substr( $digits, 0, 3 ) . ' ' . substr( $digits, 3, 4 ) . ' ' . substr( $digits, 7 );
	}
	return $raw;
};
$map_html      = Fields::clean( array( 'map' => array( 'type' => 'map' ) ), array( 'map' => Meta::page( 'map_embed' ) ) )['map'];
$direct_items  = array();
if ( ! empty( $contact['phone'] ) ) {
	$direct_items[] = array(
		'key'   => 'phone',
		'icon'  => 'phone',
		'label' => __( 'تلفن دفتر فروش', 'jaamstore' ),
		'value' => $contact['phone'],
		'shown' => $phone_display( $contact['phone'] ),
		'hint'  => __( 'پاسخگویی در ساعات کاری فروشگاه', 'jaamstore' ),
		'href'  => 'tel:' . $contact['phone'],
		'alt'   => $contact['phone_alt'] ?? '',
	);
}
if ( ! empty( $contact['mobile'] ) ) {
	$direct_items[] = array(
		'key'   => 'mobile',
		'icon'  => 'headset',
		'label' => __( 'پشتیبانی و مشاوره خرید', 'jaamstore' ),
		'value' => $contact['mobile'],
		'shown' => $phone_display( $contact['mobile'] ),
		'hint'  => __( 'مشاوره قبل از خرید و پیگیری سفارش', 'jaamstore' ),
		'href'  => 'tel:' . $contact['mobile'],
		'alt'   => '',
	);
}
if ( ! empty( $contact['email'] ) ) {
	$direct_items[] = array(
		'key'   => 'email',
		'icon'  => 'mail',
		'label' => __( 'ایمیل فروشگاه', 'jaamstore' ),
		'value' => $contact['email'],
		'shown' => $contact['email'],
		'hint'  => __( 'پاسخ به مکاتبات و درخواست‌های رسمی', 'jaamstore' ),
		'href'  => 'mailto:' . $contact['email'],
		'alt'   => '',
	);
}
$social_items = array();
foreach ( array(
	'instagram' => array( __( 'اینستاگرام', 'jaamstore' ), __( 'معرفی محصولات و استوری روزانه', 'jaamstore' ) ),
	'bale'      => array( __( 'پیام‌رسان بله', 'jaamstore' ), __( 'اعلام موجودی و قیمت روز', 'jaamstore' ) ),
	'telegram'  => array( __( 'تلگرام', 'jaamstore' ), __( 'ارتباط سریع با پشتیبانی', 'jaamstore' ) ),
	'whatsapp'  => array( __( 'واتساپ', 'jaamstore' ), __( 'گفتگو و استعلام مستقیم', 'jaamstore' ) ),
	'eitaa'     => array( __( 'ایتا', 'jaamstore' ), __( 'کانال رسمی فروشگاه', 'jaamstore' ) ),
	'rubika'    => array( __( 'روبیکا', 'jaamstore' ), __( 'صفحه رسمی فروشگاه', 'jaamstore' ) ),
) as $social_key => [$social_label, $social_hint] ) {
	if ( empty( $contact[ $social_key ] ) ) {
		continue;
	}
	$social_items[] = array(
		'key'    => $social_key,
		'label'  => $social_label,
		'hint'   => $social_hint,
		'url'    => (string) $contact[ $social_key ],
		'handle' => $handle( $social_key, (string) $contact[ $social_key ] ),
	);
}
$branches = Meta::rows( get_post_meta( get_the_ID(), '_jaam_channels', true ), array( 'title', 'details', 'url' ) );
?>
<div class="contacts">
	<div class="contact-location">
		<div class="contact-location-body">
			<h2><?php echo wp_kses( Icons::get( 'map-pin', 22 ), Icons::allowed() ), esc_html( Meta::populated( Meta::page( 'location_title' ) ) ?? __( 'فروشگاه حضوری اصفهان', 'jaamstore' ) ); ?></h2>
			<?php if ( ! empty( $contact['address'] ) ) : ?>
				<p class="contact-address"><?php echo nl2br( esc_html( $contact['address'] ) ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $contact['postal'] ) || ! empty( $contact['hours'] ) ) : ?>
				<div class="contact-meta-pills">
					<?php if ( ! empty( $contact['postal'] ) ) : ?>
						<span class="contact-pill">
							<span><?php esc_html_e( 'کد پستی:', 'jaamstore' ); ?></span>
							<bdi dir="ltr"><?php echo esc_html( $contact['postal'] ); ?></bdi>
							<button type="button" class="contact-pill-copy" data-copy="<?php echo esc_attr( $contact['postal'] ); ?>" aria-label="<?php esc_attr_e( 'کپی کد پستی', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'clipboard', 14 ), Icons::allowed() ); ?></button>
						</span>
					<?php endif; ?>
					<?php if ( ! empty( $contact['hours'] ) ) : ?>
						<span class="contact-pill">
							<?php echo wp_kses( Icons::get( 'clock3', 15 ), Icons::allowed() ); ?>
							<span><?php echo esc_html( $contact['hours'] ); ?></span>
						</span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<div class="contact-hero-actions">
				<?php if ( ! empty( $contact['map'] ) ) : ?>
					<a class="button dark" href="<?php echo esc_url( $contact['map'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( jaam_label( 'customer', 'map' ) ), wp_kses( Icons::get( 'external-link', 16 ), Icons::allowed() ); ?></a>
				<?php endif; ?>
				<?php if ( ! empty( $contact['mobile'] ) ) : ?>
					<a class="button outline" href="<?php echo esc_url( 'tel:' . $contact['mobile'] ); ?>"><?php echo wp_kses( Icons::get( 'headset', 17 ), Icons::allowed() ), esc_html__( 'تماس با پشتیبانی', 'jaamstore' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( $art ) : ?>
			<img src="<?php echo esc_url( $art ); ?>" alt="<?php esc_attr_e( 'فروشگاه جم استور', 'jaamstore' ); ?>">
		<?php endif; ?>
	</div>

	<?php if ( $direct_items ) : ?>
		<div class="contact-channels">
			<?php foreach ( $direct_items as $item ) : ?>
				<div class="contact-card contact-card-<?php echo esc_attr( $item['key'] ); ?>">
					<button type="button" class="contact-copy" data-copy="<?php echo esc_attr( $item['value'] ); ?>" title="<?php esc_attr_e( 'کپی', 'jaamstore' ); ?>" aria-label="<?php /* translators: %s: Contact method label. */ echo esc_attr( sprintf( __( 'کپی %s', 'jaamstore' ), $item['label'] ) ); ?>"><?php echo wp_kses( Icons::get( 'clipboard', 16 ), Icons::allowed() ); ?></button>
					<a class="contact-card-link" href="<?php echo esc_url( $item['href'] ); ?>">
						<span class="contact-card-icon"><?php echo wp_kses( Icons::get( $item['icon'], 22 ), Icons::allowed() ); ?></span>
						<span class="contact-card-label"><?php echo esc_html( $item['label'] ); ?></span>
						<bdi class="contact-card-value" dir="ltr"><?php echo esc_html( $item['shown'] ); ?></bdi>
						<small><?php echo esc_html( $item['hint'] ); ?></small>
					</a>
					<?php if ( '' !== $item['alt'] ) : ?>
						<a class="contact-alt-link" href="<?php echo esc_url( 'tel:' . $item['alt'] ); ?>">
							<span><?php esc_html_e( 'خط دوم:', 'jaamstore' ); ?></span>
							<bdi dir="ltr"><?php echo esc_html( $phone_display( $item['alt'] ) ); ?></bdi>
						</a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<div class="contact-info-grid">
		<div class="contact-info-card">
			<span class="contact-info-icon"><?php echo wp_kses( Icons::get( 'clock3', 20 ), Icons::allowed() ); ?></span>
			<div>
				<h3><?php esc_html_e( 'ساعات پاسخگویی و مراجعه حضوری', 'jaamstore' ); ?></h3>
				<p><?php echo esc_html( Meta::populated( $contact['hours'] ?? '' ) ?? __( 'شنبه تا پنج‌شنبه، ساعت ۱۰:۰۰ تا ۲۰:۰۰ (به‌جز تعطیلات رسمی)', 'jaamstore' ) ); ?></p>
			</div>
		</div>
		<div class="contact-info-card">
			<span class="contact-info-icon"><?php echo wp_kses( Icons::get( 'package-check', 20 ), Icons::allowed() ); ?></span>
			<div>
				<h3><?php esc_html_e( 'ثبت سفارش و پیگیری آنلاین', 'jaamstore' ); ?></h3>
				<p><?php esc_html_e( 'ثبت سفارش در تمام ساعات شبانه‌روز انجام می‌شود. پردازش و ارسال در روزهای کاری صورت می‌گیرد.', 'jaamstore' ); ?></p>
				<div class="contact-quick-links">
					<a href="<?php echo esc_url( Nav::route( 'tracing' ) ); ?>"><?php echo esc_html( jaam_label( 'customer', 'track' ) ), wp_kses( Icons::get( 'arrow-left', 15 ), Icons::allowed() ); ?></a>
					<a href="<?php echo esc_url( Nav::route( 'faq' ) ); ?>"><?php esc_html_e( 'سوالات متداول', 'jaamstore' ); ?><?php echo wp_kses( Icons::get( 'arrow-left', 15 ), Icons::allowed() ); ?></a>
				</div>
			</div>
		</div>
	</div>

	<?php if ( $social_items ) : ?>
		<section class="contact-socials-section">
			<h2><?php esc_html_e( 'شبکه‌های اجتماعی و پیام‌رسان‌ها', 'jaamstore' ); ?></h2>
			<div class="contact-socials">
				<?php foreach ( $social_items as $social ) : ?>
					<a class="contact-social contact-social-<?php echo esc_attr( $social['key'] ); ?>" href="<?php echo esc_url( $social['url'] ); ?>" target="_blank" rel="noopener noreferrer">
						<span class="contact-social-dot" aria-hidden="true"></span>
						<span class="contact-social-copy">
							<strong><?php echo esc_html( $social['label'] ); ?></strong>
							<?php if ( '' !== $social['handle'] ) : ?>
								<bdi dir="ltr"><?php echo esc_html( $social['handle'] ); ?></bdi>
							<?php else : ?>
								<small><?php echo esc_html( $social['hint'] ); ?></small>
							<?php endif; ?>
						</span>
						<?php echo wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( '' !== $map_html ) : ?>
		<div class="contact-map-wrap">
			<?php
			echo wp_kses(
				$map_html,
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
		</div>
	<?php endif; ?>

	<?php if ( $branches ) : ?>
		<section class="contact-branches">
			<?php foreach ( $branches as $channel ) : ?>
				<div class="contact-branch-card">
					<h2><?php echo esc_html( $channel['title'] ); ?></h2>
					<p><?php echo nl2br( esc_html( $channel['details'] ) ); ?></p>
					<?php if ( $channel['url'] ) : ?>
						<a class="text-action" href="<?php echo esc_url( $channel['url'] ); ?>"><?php echo esc_html( jaam_label( 'customer', 'branch' ) ), wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?></a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>
</div>
