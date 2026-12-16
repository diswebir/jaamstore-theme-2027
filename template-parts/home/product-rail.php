<?php
/**
 * jaamstore — ریل افقی محصولات (بخش‌های rail_1 و rail_2 + محصولات مشابه).
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type array $rail        دادهٔ ریل از HomeBuilder::rail() یا دستی (title/icon/url/label/products).
 *     @type bool  $empty_hint  نمایش راهنمای مدیر وقتی ریل خالی است.
 * }
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$rail = isset( $args['rail'] ) && is_array( $args['rail'] ) ? $args['rail'] : array();
$products = (array) ( $rail['products'] ?? array() );

if ( ! $products ) {
	// حالت خالی: فقط برای ویرایشگرها راهنمای ظریف افزودن محصول.
	if ( ! empty( $args['empty_hint'] ) && current_user_can( 'edit_posts' ) && function_exists( 'admin_url' ) ) {
		?>
		<section class="rail-section">
			<div class="empty-state">
				<div class="empty-symbol"><?php echo Icons::get( 'Plus', 33 ); // phpcs:ignore ?></div>
				<h2><?php esc_html_e( 'هنوز محصولی در فروشگاه منتشر نکرده‌اید', 'jaamstore' ); ?></h2>
				<p><?php esc_html_e( 'پس از افزودن محصولات، این بخش به‌صورت خودکار پر می‌شود.', 'jaamstore' ); ?></p>
				<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=product' ) ); ?>" class="button yellow">
					<?php esc_html_e( '+ افزودن اولین محصول در ووکامرس', 'jaamstore' ); ?>
					<?php echo Icons::get( 'ArrowLeft', 18 ); // phpcs:ignore ?>
				</a>
			</div>
		</section>
		<?php
	}

	return;
}

$actions = '';
if ( count( $products ) > 5 ) {
	$actions = '<div class="rail-arrows">'
		. '<button type="button" data-rail-prev aria-label="' . esc_attr__( 'محصولات قبلی', 'jaamstore' ) . '">' . Icons::get( 'ChevronRight', 18 ) . '</button>'
		. '<button type="button" data-rail-next aria-label="' . esc_attr__( 'محصولات بعدی', 'jaamstore' ) . '">' . Icons::get( 'ChevronLeft', 18 ) . '</button>'
		. '</div>';
}
?>
<section class="rail-section">
	<?php
	get_template_part(
		'template-parts/ui/section-title',
		null,
		array(
			'title'   => (string) ( $rail['title'] ?? '' ),
			'icon'    => (string) ( $rail['icon'] ?? '' ),
			'href'    => (string) ( $rail['url'] ?? '' ),
			'label'   => (string) ( $rail['label'] ?? '' ),
			'actions' => $actions,
		)
	);
	?>
	<div class="product-rail" data-rail>
		<?php foreach ( $products as $product ) : ?>
			<?php get_template_part( 'template-parts/catalog/product-card', null, array( 'product' => $product ) ); ?>
		<?php endforeach; ?>
	</div>
</section>
