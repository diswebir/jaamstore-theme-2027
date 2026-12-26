<?php
use JaamStore\Catalog\Storefront;
use JaamStore\UI\Icons;
$items = isset( $args['items'] ) && is_array( $args['items'] )
	? $args['items']
	: Storefront::products( $args, $args['exclude'] ?? 0 );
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
$card_style = isset( $args['card_style'] ) && is_string( $args['card_style'] ) ? $args['card_style'] : Storefront::card_style( 'default' );
foreach ( $items as $item ) {
	get_template_part(
		'template-parts/catalog/product-card',
		null,
		array(
			'id'         => $item->ID,
			'card_style' => $card_style,
		)
	);
}
?>
</div></section>
