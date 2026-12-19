<?php
/**
 * Template Name: ارتباط با ما
 *
 * صفحه «ارتباط با ما» (Contact رفرنس — service.tsx): کارت موقعیت فروشگاه
 * (نشانی/کد پستی/لینک نقشه از تب تماس، تصویر و iframe نقشه از متاباکس) و
 * کارت‌های کانال تماس (تکرارگر متاباکس، وگرنه تنظیمات تماس).
 *
 * @package JaamStore
 */

use JaamStore\Admin\MetaBoxes\ServicePagesMetaBox;
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Catalog\Normalizer;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

get_header();

$contact_post_id = get_the_ID();
$address         = (string) jaam_option( 'contact', 'address', '' );
$postal          = (string) jaam_option( 'contact', 'postal_code', '' );
$maps_url        = (string) jaam_option( 'contact', 'maps_url', '' );
$store_image     = StudioPresets::resolve_image_value( ServicePagesMetaBox::contact_image_value( $contact_post_id ) );
$map_iframe      = ServicePagesMetaBox::contact_map_iframe( $contact_post_id );

// کانال‌ها: متاباکس در اولویت؛ وگرنه تب تماس (عین کارت‌های رفرنس).
$channels = array();
foreach ( ServicePagesMetaBox::contact_channels( $contact_post_id ) as $channel ) {
	$url  = (string) ( $channel['url'] ?? '' );
	$icon = 'headset';
	if ( 0 === strpos( $url, 'tel:' ) ) {
		$icon = 'phone';
	} elseif ( 0 === strpos( $url, 'mailto:' ) ) {
		$icon = 'mail';
	}
	$channels[] = array(
		'label' => (string) ( $channel['label'] ?? '' ),
		'value' => (string) ( $channel['value'] ?? '' ),
		'url'   => $url,
		'icon'  => $icon,
	);
}

if ( ! $channels ) {
	$landline_raw = (string) jaam_option( 'contact', 'phone', '' );
	$mobile_raw   = (string) jaam_option( 'contact', 'mobile', '' );
	$email        = (string) jaam_option( 'contact', 'email', '' );

	if ( '' !== MegaMenuResolver::tel_href( $landline_raw ) ) {
		$channels[] = array(
			'label' => __( 'دفتر فروش', 'jaamstore' ),
			'value' => MegaMenuResolver::phone_label( $landline_raw ),
			'url'   => MegaMenuResolver::tel_href( $landline_raw ),
			'icon'  => 'phone',
		);
	}
	if ( '' !== MegaMenuResolver::tel_href( $mobile_raw ) ) {
		$channels[] = array(
			'label' => __( 'پشتیبانی فروش', 'jaamstore' ),
			'value' => MegaMenuResolver::phone_label( $mobile_raw ),
			'url'   => MegaMenuResolver::tel_href( $mobile_raw ),
			'icon'  => 'headset',
		);
	}
	if ( '' !== $email ) {
		$channels[] = array(
			'label' => __( 'ایمیل فروشگاه', 'jaamstore' ),
			'value' => $email,
			'url'   => 'mailto:' . $email,
			'icon'  => 'mail',
		);
	}

	$socials = array(
		'social_instagram' => __( 'اینستاگرام', 'jaamstore' ),
		'social_telegram'  => __( 'تلگرام', 'jaamstore' ),
		'social_whatsapp'  => __( 'واتس‌اپ', 'jaamstore' ),
		'social_eita'      => __( 'ایتا', 'jaamstore' ),
		'social_rubika'    => __( 'روبیکا', 'jaamstore' ),
	);
	foreach ( $socials as $key => $label ) {
		$social_url = (string) jaam_option( 'contact', $key, '' );
		if ( '' === trim( $social_url ) ) {
			continue;
		}
		$channels[] = array(
			'label' => $label,
			'value' => (string) preg_replace( '#^https?://#i', '', trim( $social_url ) ),
			'url'   => $social_url,
			'icon'  => 'share-2',
		);
	}
}

ob_start();
?>
<div class="contacts">
	<div class="contact-location">
		<div>
			<h2>
				<?php echo Icons::get( 'map-pin', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<?php esc_html_e( 'فروشگاه اصفهان', 'jaamstore' ); ?>
			</h2>
			<?php if ( '' !== $address ) : ?>
				<p><?php echo esc_html( Normalizer::fa( $address ) ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== trim( $postal ) ) : ?>
				<p>
					<?php esc_html_e( 'کد پستی:', 'jaamstore' ); ?>
					<?php echo esc_html( Normalizer::fa( $postal ) ); ?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== trim( $maps_url ) ) : ?>
				<a
					class="button dark"
					href="<?php echo esc_url( $maps_url ); ?>"
					target="_blank"
					rel="noreferrer"
				>
					<?php esc_html_e( 'جستجو روی نقشه', 'jaamstore' ); ?>
					<?php echo Icons::get( 'external-link', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</a>
			<?php endif; ?>
		</div>
		<?php if ( '' !== $store_image ) : ?>
			<img src="<?php echo esc_url( $store_image ); ?>" alt="" loading="lazy">
		<?php endif; ?>
	</div>

	<?php if ( '' !== trim( $map_iframe ) ) : ?>
		<div class="contact-map">
			<?php echo $map_iframe; // phpcs:ignore WordPress.Security.EscapeOutput -- iframe نقشه فقط با allowlist برای مدیر کل در ذخیره‌سازی سانیتایز شده است. ?>
		</div>
	<?php endif; ?>

	<?php if ( $channels ) : ?>
		<div class="contact-channels">
			<?php foreach ( $channels as $channel ) : ?>
				<?php if ( '' !== $channel['url'] ) : ?>
					<a href="<?php echo esc_url( $channel['url'] ); ?>"<?php echo 0 !== strpos( $channel['url'], 'tel:' ) && 0 !== strpos( $channel['url'], 'mailto:' ) ? ' target="_blank" rel="noreferrer"' : ''; ?>>
						<?php echo Icons::get( $channel['icon'], 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<span><?php echo esc_html( $channel['label'] ); ?></span>
						<?php if ( '' !== $channel['value'] ) : ?>
							<b dir="ltr"><?php echo esc_html( Normalizer::fa( $channel['value'] ) ); ?></b>
						<?php endif; ?>
					</a>
				<?php else : ?>
					<div>
						<?php echo Icons::get( $channel['icon'], 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<span><?php echo esc_html( $channel['label'] ); ?></span>
						<?php if ( '' !== $channel['value'] ) : ?>
							<b dir="ltr"><?php echo esc_html( Normalizer::fa( $channel['value'] ) ); ?></b>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
<?php
$service_content = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page service-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'ارتباط با ما', 'jaamstore' ) ),
				'auto'  => false,
			)
		);

		get_template_part(
			'template-parts/ui/page-head',
			null,
			array( 'title' => __( 'ارتباط با ما', 'jaamstore' ) )
		);

		get_template_part(
			'template-parts/services/service-layout',
			null,
			array(
				'kind'         => 'contact',
				'content_html' => $service_content,
			)
		);
		?>
	</div>
</main>

<?php get_footer(); ?>
