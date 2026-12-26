<?php
use JaamStore\Catalog\{CollectionQuery, Normalizer, Storefront as Shop};
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
global $wp_query;
get_header();
$term = is_tax( 'product_cat' ) ? get_queried_object() : null;
$base = is_tax() ? get_term_link( get_queried_object() ) : Nav::route( 'shop' );
if ( is_wp_error( $base ) ) {
	$base = Nav::route( 'shop' );
}
$search_phrase = Shop::input( 'q' );
$category      = $term ? $term->term_id : Shop::input( 'category' );
$facets        = CollectionQuery::run(
	array(
		'category' => $category,
		'q'        => $search_phrase,
	),
	0,
	true
);
$filters       = array();
foreach ( array(
	'brand'   => esc_html__( 'برند', 'jaamstore' ),
	'storage' => esc_html__( 'حافظه داخلی', 'jaamstore' ),
	'ram'     => esc_html__( 'رم', 'jaamstore' ),
) as $key => $label ) {
	$values = $facets[ 'brand' === $key ? 'brands' : $key ] ?? array();
	if ( $values ) {
		$filters[ $key ] = array( $label, array_combine( $values, $values ) );
	}
}
foreach ( jaam_settings( 'shop' )['filters'] as $taxonomy ) {
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
		)
	);
	if ( is_array( $terms ) && $terms ) {
		$filters[ 'facet_' . $taxonomy ] = array( wc_attribute_label( $taxonomy ), wp_list_pluck( $terms, 'name', 'term_id' ) );
	}
}
$children = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'parent'     => $term->term_id ?? 0,
		'hide_empty' => false,
	)
);
if ( ! $children && $term ) {
	$children = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'parent'     => $term->parent,
			'hide_empty' => false,
		)
	);
}
$title = $search_phrase ? esc_html__( 'نتایج جستجو برای «', 'jaamstore' ) . $search_phrase . '»' : woocommerce_page_title( false );
$list  = Shop::input( 'view' ) === 'list';
?>
<main class="wrap inner-page" id="main">
<?php
get_template_part( 'template-parts/ui/crumbs' );
woocommerce_output_all_notices();
?>
<h1><?php echo esc_html( $title ); ?> <small aria-live="polite"><?php echo esc_html( Normalizer::fa( (string) $wp_query->found_posts ) ); ?> <?php esc_html_e( 'محصول', 'jaamstore' ); ?></small></h1>
<?php if ( is_array( $children ) && $children ) : ?>
<nav class="category-strip category-marquee" data-category-marquee aria-label="<?php echo esc_attr( $title ); ?>">
	<div class="category-strip-track">
		<div class="category-strip-group">
			<?php
			foreach ( $children as $child ) :
				$child_url = get_term_link( $child );
				if ( is_wp_error( $child_url ) ) {
					continue;
				}
				?>
				<a href="<?php echo esc_url( $child_url ); ?>"
					<?php
					if ( ( $term->term_id ?? 0 ) === $child->term_id ) {
						echo 'aria-current="page"';
					}
					?>
				><?php echo esc_html( $child->name ); ?></a>
				<?php
			endforeach;
			?>
		</div>
	</div>
</nav>
<?php endif; ?>
<form class="listing-layout" action="<?php echo esc_url( $base ); ?>" data-catalog>
<?php
parse_str( (string) wp_parse_url( $base, PHP_URL_QUERY ), $routing );
foreach ( $routing + array(
	'q'        => $search_phrase,
	'category' => Shop::input( 'category' ),
	'on_sale'  => Shop::input( 'on_sale' ),
	'view'     => $list ? 'list' : 'grid',
) as $key => $value ) {
	if ( $value && is_scalar( $value ) ) {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $key ), esc_attr( (string) $value ) );
	}
}
?>
<aside class="filter-side"><div class="filter-form">
<div class="filter-top"><strong><?php echo esc_html( jaam_label( 'catalog', 'filters' ) ); ?></strong><a href="<?php echo esc_url( $base ); ?>"><?php echo esc_html( jaam_label( 'catalog', 'clear' ) ); ?></a><button type="button" data-modal-close><?php esc_html_e( 'بستن', 'jaamstore' ); ?></button></div>
<label class="toggle-line"><input type="checkbox" role="switch" name="available" value="1" <?php checked( Shop::input( 'available' ), '1' ); ?>> <?php echo esc_html( jaam_label( 'catalog', 'available' ) ); ?></label>
<details open class="filter-group"><summary><?php esc_html_e( 'قیمت (تومان)', 'jaamstore' ); ?></summary><div class="amount-inputs">
<?php
foreach ( array(
	'min' => esc_html__( 'از', 'jaamstore' ),
	'max' => esc_html__( 'تا', 'jaamstore' ),
) as $key => $label ) :
	?>
	<label><?php echo esc_html( $label ); ?><input name="<?php echo esc_attr( $key ); ?>" inputmode="numeric" data-amount value="<?php echo esc_attr( Shop::input( $key ) ); ?>"></label><?php endforeach; ?></div></details>
<?php foreach ( $filters as $key => [$label, $values] ) : ?>
<details class="filter-group" open><summary><?php echo esc_html( $label ); ?></summary><div class="filter-options">
	<?php
	foreach ( $values as $value => $text ) :
		?>
		<label><input type="radio" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" <?php checked( Shop::input( $key ), (string) $value ); ?>><?php echo esc_html( Normalizer::fa( (string) $text ) ); ?></label><?php endforeach; ?></div></details>
<?php endforeach; ?><button class="button yellow" name="sort" value="<?php echo esc_attr( \JaamStore\Meta::populated( Shop::input( 'sort' ) ) ?? 'default' ); ?>"><?php echo esc_html( jaam_label( 'catalog', 'apply' ) ); ?></button></div></aside>
<div class="listing-main">
<div class="results-toolbar"><button type="button" class="filter-toggle" data-modal-open="filters"><?php echo esc_html( jaam_label( 'catalog', 'filters' ) ); ?></button>
<?php get_template_part( 'template-parts/catalog/sort' ); ?>
<div class="view-modes">
<?php
foreach ( array(
	'grid' => 'layout-grid',
	'list' => 'list',
) as $mode => $icon ) :
	?>
	<a aria-label="<?php echo 'list' === $mode ? esc_html__( 'فهرست', 'jaamstore' ) : esc_html__( 'شبکه', 'jaamstore' ); ?>" href="<?php echo esc_url( add_query_arg( 'view', $mode ) ); ?>"><?php echo wp_kses( Icons::get( $icon ), \JaamStore\UI\Icons::allowed() ); ?></a><?php endforeach; ?></div></div>
<div class="applied-filters">
<?php
foreach ( $filters + array(
	'available' => array( esc_html__( 'موجود', 'jaamstore' ), array() ),
	'min'       => array( esc_html__( 'از', 'jaamstore' ), array() ),
	'max'       => array( esc_html__( 'تا', 'jaamstore' ), array() ),
	'q'         => array( esc_html__( 'جستجو', 'jaamstore' ), array() ),
) as $key => [$label, $values] ) :
	$value = Shop::input( $key );
	if ( '' === $value ) {
		continue;
	}
	?>
<a href="<?php echo esc_url( remove_query_arg( array( $key, 'paged' ), get_pagenum_link( 1, false ) ) ); ?>"><?php echo esc_html( $label . ' ' . Normalizer::fa( (string) ( $values[ $value ] ?? $value ) ) ); ?> ×</a><?php endforeach; ?></div>
<?php
if ( ! have_posts() ) {
	get_template_part( 'template-parts/ui/empty-state' );
}
?>
<div class="product-grid shop-product-grid <?php echo $list ? 'as-list' : ''; ?>">
<?php
$card_style = Shop::card_style( 'archive' );
while ( have_posts() ) {
	the_post();
	get_template_part(
		'template-parts/catalog/product-card',
		null,
		array(
			'id'         => get_the_ID(),
			'card_style' => $card_style,
		)
	);
}
?>
</div>
<?php
Shop::pagination( max( 1, (int) get_query_var( 'paged' ) ), (int) $wp_query->max_num_pages, 'paged' );
if ( $term ) {
	echo '<div class="jaam-entry">', wp_kses_post( term_description() ), '</div>';
}
?>
</div>
<dialog id="filters" aria-label="<?php esc_attr_e( 'فیلترهای فروشگاه', 'jaamstore' ); ?>" class="modal filter-sheet"><div class="modal-inside"></div></dialog></form></main>
<?php get_footer(); ?>
