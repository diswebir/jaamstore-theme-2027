<?php
/**
 * بخش «خرید بر اساس برند» صفحه اصلی (brand-choices رفرنس — home.tsx).
 *
 * $args:
 *  - brands: خروجی HomepageResolver::brands() — ['title','url','items']
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$brands = isset( $args['brands'] ) && is_array( $args['brands'] ) ? $args['brands'] : array();
$items  = isset( $brands['items'] ) && is_array( $brands['items'] ) ? $brands['items'] : array();
if ( ! $items ) {
	return;
}
?>
<section class="brand-choices">
	<?php
	get_template_part(
		'template-parts/ui/section-title',
		null,
		array(
			'title' => isset( $brands['title'] ) ? (string) $brands['title'] : __( 'خرید بر اساس برند', 'jaamstore' ),
			'href'  => isset( $brands['url'] ) ? (string) $brands['url'] : '',
		)
	);
	?>
	<div>
		<?php foreach ( $items as $item ) : ?>
		<a href="<?php echo esc_url( $item['url'] ); ?>">
			<strong><?php echo esc_html( $item['label'] ); ?></strong>
			<?php echo Icons::get( 'chevron-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</a>
		<?php endforeach; ?>
	</div>
</section>
