<?php
/* Template Name: مقایسه پیشرفته محصولات */
get_header(); ?>
<main class="wrap inner-page" id="main"><?php get_template_part( 'template-parts/ui/crumbs' ); ?><h1><?php the_title(); ?></h1>
<div id="comparison"></div>
<dialog class="modal compare-picker" id="picker" aria-label="<?php esc_attr_e( 'انتخاب محصول', 'jaamstore' ); ?>"><div class="modal-inside"><div class="modal-title"><h2><?php esc_html_e( 'انتخاب محصول', 'jaamstore' ); ?></h2><button data-modal-close><?php esc_html_e( 'بستن', 'jaamstore' ); ?></button></div>
<div class="picker-form"><input aria-label="<?php esc_attr_e( 'جستجوی محصول', 'jaamstore' ); ?>" data-initial-focus placeholder="<?php esc_attr_e( 'جستجوی محصول', 'jaamstore' ); ?>" maxlength="120"><select aria-label="<?php esc_attr_e( 'دسته', 'jaamstore' ); ?>"><option value=""><?php echo esc_html( jaam_label( 'general', 'categories' ) ); ?></option>
<?php
$terms = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'parent'     => 0,
		'hide_empty' => false,
	)
); if ( is_array( $terms ) ) {
	foreach ( $terms as $term ) :
		?>
	<option value="<?php echo (int) $term->term_id; ?>"><?php echo esc_html( $term->name ); ?></option>
		<?php
endforeach;
}
?>
	</select></div>
<div class="picker-items" aria-live="polite"></div><div class="picker-end"></div></div></dialog>
<div data-suggestions>
<?php
get_template_part(
	'template-parts/catalog/product-rail',
	null,
	array(
		'title'    => esc_html( jaam_label( 'catalog', 'compare' ) ),
		'category' => 0,
		'source'   => 'latest',
		'count'    => 8,
	)
);
?>
</div></main><?php get_footer(); ?>
