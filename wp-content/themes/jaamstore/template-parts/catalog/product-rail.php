<?php
use JaamStore\Catalog\Storefront;
use JaamStore\UI\Icons;
$items = Storefront::products( $args, $args['exclude'] ?? 0 );
if ( ! $items ) {
	return;
}
$args['actions'] = static function () use ( $items ) {
	if ( count( $items ) > 5 ) {
		echo '<div class="rail-arrows"><button aria-label="' . esc_attr__( 'قبلی', 'jaamstore' ) . '">', wp_kses( Icons::get( 'chevron-right' ), \JaamStore\UI\Icons::allowed() ), '</button><button aria-label="' . esc_attr__( 'بعدی', 'jaamstore' ) . '">', wp_kses( Icons::get( 'chevron-left' ), \JaamStore\UI\Icons::allowed() ), '</button></div>';
	}
}; ?>
<section class="rail-section">
<?php get_template_part( 'template-parts/ui/section-title', null, $args ); ?>
<div class="product-rail">
<?php
foreach ( $items as $item ) {
	get_template_part( 'template-parts/catalog/product-card', null, array( 'id' => $item->ID ) );
}
?>
</div></section>
