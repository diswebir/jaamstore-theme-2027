<?php
/**
 * ریل افقی محصولات (ProductRail رفرنس — product-card.tsx).
 *
 * $args:
 *  - title: عنوان بخش
 *  - icon: نام آیکون Lucide کنار عنوان (اختیاری)
 *  - href: لینک «مشاهده همه» در سرتیتر (اختیاری)
 *  - label: متن لینک (پیش‌فرض «مشاهده همه»)
 *  - products: آرایه DTO محصولات؛ اگر خالی باشد چیزی رندر نمی‌شود (عین رفرنس)
 *
 * اسکرول و فلش‌ها را `assets/js/sliders.js` (فاز ۵) وصل می‌کند؛ فلش‌ها فقط
 * وقتی بیش از ۵ محصول هست رندر می‌شوند (عین رفرنس).
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$products = isset( $args['products'] ) && is_array( $args['products'] ) ? $args['products'] : array();
if ( ! $products ) {
	return;
}

$rail_title = isset( $args['title'] ) ? (string) $args['title'] : '';
$href       = isset( $args['href'] ) ? (string) $args['href'] : '';
$label      = isset( $args['label'] ) ? (string) $args['label'] : __( 'مشاهده همه', 'jaamstore' );
$icon       = isset( $args['icon'] ) ? (string) $args['icon'] : '';

$arrows_html = '';
if ( count( $products ) > 5 ) {
	ob_start();
	?>
	<div class="rail-arrows">
		<button type="button" data-jaam-rail-prev aria-label="<?php esc_attr_e( 'محصولات قبلی', 'jaamstore' ); ?>">
			<?php echo Icons::get( 'chevron-right', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
		<button type="button" data-jaam-rail-next aria-label="<?php esc_attr_e( 'محصولات بعدی', 'jaamstore' ); ?>">
			<?php echo Icons::get( 'chevron-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
	</div>
	<?php
	$arrows_html = (string) ob_get_clean();
}

?>
<section class="rail-section" data-jaam-rail>
	<?php
	get_template_part(
		'template-parts/ui/section-title',
		null,
		array(
			'title'        => $rail_title,
			'icon'         => $icon,
			'href'         => $href,
			'label'        => $label,
			'actions_html' => $arrows_html,
		)
	);
	?>
	<div class="product-rail">
		<?php
		foreach ( $products as $product ) {
			get_template_part( 'template-parts/catalog/product-card', null, array( 'product' => $product ) );
		}
		?>
	</div>
</section>
