<?php
/* Template Name: همه دسته‌بندی‌ها */
use JaamStore\Catalog\{Normalizer, Storefront};
get_header(); ?>
<main class="wrap inner-page" id="main"><?php get_template_part( 'template-parts/ui/crumbs' ); ?><h1><?php the_title(); ?></h1>
<div class="family-cards">
<?php
$terms = JaamStore\Navigation\MegaMenuResolver::categories();
$tree  = array();
if ( is_array( $terms ) ) {
	foreach ( $terms as $term ) {
		$tree[ $term->parent ][] = $term;
	}
}
foreach ( $tree[0] ?? array() as $root ) :
	if ( ! $root->count && (int) get_option( 'default_product_cat' ) === $root->term_id ) {
		continue;
	}
	$root_url = get_term_link( $root );
	if ( is_wp_error( $root_url ) ) {
		continue;
	}
	$image = Storefront::art( $root->term_id );
	?>
<section class="family-card"><a class="family-heading" href="<?php echo esc_url( $root_url ); ?>"><div><h2><?php echo esc_html( $root->name ); ?></h2><span><?php esc_html_e( 'مشاهده', 'jaamstore' ); ?> <?php echo esc_html( Normalizer::fa( (string) $root->count ) ); ?> <?php esc_html_e( 'محصول', 'jaamstore' ); ?></span></div>
	<?php
	if ( $image ) :
		?>
	<img src="<?php echo esc_url( $image ); ?>" alt=""><?php endif; ?></a>
<div class="family-links">
	<?php
	foreach ( $tree[ $root->term_id ] ?? array() as $child ) :
		$child_url = get_term_link( $child );
		if ( is_wp_error( $child_url ) ) {
			continue;
		}
		?>
	<a href="<?php echo esc_url( $child_url ); ?>"><?php echo esc_html( $child->name ); ?><small><?php echo $child->count ? esc_html( Normalizer::fa( (string) $child->count ) ) : esc_html__( 'بدون محصول', 'jaamstore' ); ?></small></a><?php endforeach; ?></div></section>
<?php endforeach; ?></div></main><?php get_footer(); ?>
