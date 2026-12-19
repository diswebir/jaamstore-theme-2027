<?php
/* Template Name: علاقه‌مندی‌ها */
get_header(); ?>
<main class="wrap inner-page" id="main"><?php get_template_part( 'template-parts/ui/crumbs' ); ?><h1><?php the_title(); ?> <small data-fav-count></small></h1>
<div class="product-grid" data-wishlist></div><div hidden data-no-favorites>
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
<?php
get_template_part(
	'template-parts/catalog/product-rail',
	null,
	array(
		'title'    => esc_html( jaam_label( 'catalog', 'recommended' ) ),
		'source'   => 'latest',
		'count'    => 8,
		'category' => 0,
	)
);
?>
</main><?php get_footer(); ?>
