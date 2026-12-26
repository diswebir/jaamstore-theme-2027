<?php
/* Template Name: علاقه‌مندی‌ها */
use JaamStore\Catalog\Storefront;
$appearance     = jaam_settings( 'appearance' );
$wishlist_style = Storefront::card_style( 'wishlist' );
get_header(); ?>
<main class="wrap inner-page" id="main"><?php get_template_part( 'template-parts/ui/crumbs' ); ?><h1><?php the_title(); ?> <small data-fav-count></small></h1>
<div class="product-grid" data-wishlist data-card-style="<?php echo esc_attr( $wishlist_style ); ?>" data-show-swatches="<?php echo ! empty( $appearance['swatches'] ) ? '1' : '0'; ?>" data-show-caption="<?php echo ! empty( $appearance['caption'] ) ? '1' : '0'; ?>"></div><div hidden data-no-favorites>
<?php
get_template_part(
	'template-parts/ui/empty-state',
	null,
	array(
		'title' => esc_html( jaam_label( 'catalog', 'wishlist' ) ),
		'icon'  => 'heart',
		'label' => esc_html( jaam_label( 'customer', 'store' ) ),
		'url'   => JaamStore\Navigation\MegaMenuResolver::route( 'shop' ),
	)
);
?>
</div>
<div hidden data-wishlist-recommended>
<?php
get_template_part(
	'template-parts/catalog/product-rail',
	null,
	array(
		'title'      => esc_html( jaam_label( 'catalog', 'recommended' ) ),
		'source'     => 'latest',
		'count'      => 8,
		'category'   => 0,
		'card_style' => Storefront::card_style( 'wishlist_recommended' ),
	)
);
?>
</div>
</main><?php get_footer(); ?>
