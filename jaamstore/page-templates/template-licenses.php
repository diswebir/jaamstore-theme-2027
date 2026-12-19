<?php
/**
 * Template Name: مجوزهای فروشگاه
 *
 * کارت مجوزها (licenses رفرنس — service.tsx): عنوان/متن و نمادهای اینماد و
 * ساماندهی از متاباکس کلاسیک برگه؛ بدون نماد ثبت‌شده، دکمه سایت اصلی.
 *
 * @package JaamStore
 */

use JaamStore\Admin\MetaBoxes\ServicePagesMetaBox;
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;

get_header();

$license_post_id = get_the_ID();
$card_title      = ServicePagesMetaBox::licenses_title( $license_post_id );
$card_text       = trim( ServicePagesMetaBox::licenses_text( $license_post_id ) );
if ( '' === $card_text ) {
	$card_text = __( 'برای بررسی اعتبار مجوزها و دیدن اطلاعات به‌روز، صفحه مجوزهای جم استور را در سایت اصلی باز کنید.', 'jaamstore' );
}
$badges = ServicePagesMetaBox::licenses_badges( $license_post_id );

ob_start();
?>
<div class="licenses-card">
	<span class="empty-symbol">
		<?php echo Icons::get( 'file-badge', 33 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
	</span>
	<h2><?php echo esc_html( $card_title ); ?></h2>
	<p><?php echo esc_html( $card_text ); ?></p>

	<?php if ( $badges ) : ?>
		<div class="licenses-badges">
			<?php foreach ( $badges as $badge ) : ?>
				<?php
				$badge_title = (string) ( $badge['title'] ?? '' );
				$badge_html  = (string) ( $badge['html'] ?? '' );
				$badge_image = isset( $badge['image'] ) ? StudioPresets::resolve_image_value( $badge['image'] ) : '';
				?>
				<div class="license-badge">
					<?php if ( '' !== $badge_html ) : ?>
						<?php echo $badge_html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML نماد فقط با allowlist در ذخیره‌سازی مدیر کل سانیتایز شده است. ?>
					<?php elseif ( '' !== $badge_image ) : ?>
						<img src="<?php echo esc_url( $badge_image ); ?>" alt="<?php echo esc_attr( $badge_title ); ?>" loading="lazy">
					<?php endif; ?>
					<?php if ( '' !== $badge_title ) : ?>
						<small><?php echo esc_html( $badge_title ); ?></small>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<a class="button yellow" href="https://jaamstore.ir/مجوز-ها/" target="_blank" rel="noreferrer">
			<?php esc_html_e( 'مشاهده مجوزها', 'jaamstore' ); ?>
			<?php echo Icons::get( 'external-link', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</a>
	<?php endif; ?>
</div>
<?php
$editor_content = get_the_content();
if ( '' !== trim( $editor_content ) ) :
	?>
	<div class="article-body">
		<?php echo apply_filters( 'the_content', $editor_content ); // phpcs:ignore WordPress.Security.EscapeOutput -- محتوای ادیتور کلاسیک پس از فیلتر وردپرس. ?>
	</div>
	<?php
endif;
$service_content = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page service-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'مجوزهای فروشگاه', 'jaamstore' ) ),
				'auto'  => false,
			)
		);

		get_template_part(
			'template-parts/ui/page-head',
			null,
			array( 'title' => __( 'مجوزهای فروشگاه', 'jaamstore' ) )
		);

		get_template_part(
			'template-parts/services/service-layout',
			null,
			array(
				'kind'         => 'licenses',
				'content_html' => $service_content,
			)
		);
		?>
	</div>
</main>

<?php get_footer(); ?>
