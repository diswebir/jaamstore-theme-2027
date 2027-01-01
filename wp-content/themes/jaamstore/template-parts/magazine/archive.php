<?php
use JaamStore\Magazine\Journal;
use JaamStore\Catalog\Storefront;
use JaamStore\Navigation\MegaMenuResolver as Nav;
global $wp_query;
$listing    = $wp_query;
$standalone = ! empty( $args['standalone'] );
$page       = max( 1, (int) get_query_var( 'paged' ) );
if ( $standalone ) {
	$page    = max( 1, (int) Storefront::input( 'journal_page' ) );
	$listing = new WP_Query();
	Journal::configure( $listing, true );
	$listing->query( array_merge( $listing->query_vars, array( 'paged' => $page ) ) );
}
$feature    = 1 === $page ? (int) $listing->get( 'jaam_featured' ) : 0;
$blog       = Nav::route( 'blog' );
$home       = $standalone || is_home();
$base       = $home ? $blog : remove_query_arg( array( 'article_q', 'paged' ), get_pagenum_link( 1, false ) );
$posts_page = (int) get_option( 'page_for_posts' );
$title      = $home ? ( $posts_page ? get_the_title( $posts_page ) : __( 'مجله جم', 'jaamstore' ) ) : wp_strip_all_tags( get_the_archive_title() );
get_header(); ?>
<main class="wrap inner-page mag-page" id="main">
<?php get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => array( array( $title ) ) ) ); ?>
<div class="page-head"><div><h1><?php echo esc_html( wp_strip_all_tags( $title ) ); ?></h1>
<p><?php echo esc_html( jaam_settings( 'brand' )['journal_subtitle'] ); ?></p></div>
<form role="search" data-journal action="<?php echo esc_url( $base ); ?>">
<?php
parse_str( (string) wp_parse_url( $base, PHP_URL_QUERY ), $params );
foreach ( $params as $key => $value ) {
	if ( is_scalar( $value ) ) {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $key ), esc_attr( $value ) );
	}
}
?>
<input type="search" class="input-search" name="article_q" maxlength="120" aria-label="<?php esc_attr_e( 'جستجو در مجله', 'jaamstore' ); ?>" placeholder="<?php esc_attr_e( 'جستجو در مجله', 'jaamstore' ); ?>" value="<?php echo esc_attr( Journal::search() ); ?>">
</form></div>
<nav class="category-strip"><a href="<?php echo esc_url( $blog ); ?>"
<?php
if ( $home ) {
	echo 'aria-current="page"';
}
?>
><?php echo esc_html( jaam_label( 'journal', 'all_posts' ) ); ?></a>
<?php foreach ( get_categories( array( 'hide_empty' => false ) ) as $topic ) : ?>
<a href="<?php echo esc_url( get_category_link( $topic ) ); ?>"
	<?php
	if ( is_category( $topic->term_id ) ) {
		echo 'aria-current="page"';
	}
	?>
><?php echo esc_html( $topic->name ); ?></a>
<?php endforeach; ?></nav>
<section id="journal-results" aria-live="polite">
<?php
if ( $feature ) {
	$featured_post = get_post( $feature );
	if ( $featured_post instanceof \WP_Post ) {
		get_template_part(
			'template-parts/magazine/card',
			null,
			array(
				'item'     => $featured_post,
				'featured' => true,
			)
		);
	}
}
?>
<div class="article-grid">
<?php
foreach ( $listing->posts as $item ) {
	get_template_part( 'template-parts/magazine/card', null, array( 'item' => $item ) );
}
?>
</div>
<?php
if ( ! $feature && ! $listing->posts ) {
	get_template_part( 'template-parts/ui/empty-state', null, array( 'title' => esc_html__( 'مقاله‌ای پیدا نشد', 'jaamstore' ) ) );
}
Storefront::pagination( $page, (int) $listing->max_num_pages, $standalone ? 'journal_page' : 'paged' );
?>
</section></main>
<?php get_footer(); ?>
