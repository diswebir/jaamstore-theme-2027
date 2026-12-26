<?php
/** Combined search with independent catalog and journal pagination. */
use JaamStore\Catalog\{CollectionQuery, Normalizer, Storefront};
use JaamStore\Navigation\MegaMenuResolver;

$phrase     = trim( get_search_query( false ) );
$normalized = Normalizer::search( $phrase );
$catalog    = array(
	'products' => array(),
	'pages'    => 0,
);
$articles   = new WP_Query();
if ( '' !== $normalized && function_exists( 'wc_get_product' ) ) {
	$catalog = CollectionQuery::run(
		array(
			'q'    => $phrase,
			'page' => Storefront::input( 'catalog_page' ),
		),
		jaam_settings( 'shop' )['page_size']
	);
}
if ( '' !== $phrase ) {
	$articles->query(
		array(
			's'                   => $phrase,
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'ignore_sticky_posts' => true,
			'paged'               => max( 1, (int) Storefront::input( 'journal_page' ) ),
		)
	);
}
$paginate = static function ( string $key, int $total, int $current ): void {
	if ( $total > 1 ) {
		echo wp_kses_post(
			paginate_links(
				array(
					'base'    => str_replace( '999999999', '%#%', add_query_arg( $key, '999999999' ) ),
					'total'   => $total,
					'current' => $current,
				)
			)
		);
	}
};
$title    = jaam_label( 'general', 'search' );
get_header();
?>
<main id="main" class="wrap inner-page">
	<?php
	get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => array( array( $title ) ) ) );
	get_template_part(
		'template-parts/ui/page-head',
		null,
		array(
			'title'       => $title,
			'description' => $phrase,
		)
	);
	get_search_form();
	if ( $catalog['products'] ) :
		?>
		<section>
			<h2><?php echo esc_html( jaam_label( 'general', 'products' ) ); ?></h2>
			<div class="product-grid shop-product-grid">
				<?php $card_style = Storefront::card_style( 'search' ); ?>
				<?php foreach ( $catalog['products'] as $card ) : ?>
					<?php
					get_template_part(
						'template-parts/catalog/product-card',
						null,
						array(
							'id'         => $card['id'],
							'card_style' => $card_style,
						)
					);
					?>
				<?php endforeach; ?>
			</div>
			<?php $paginate( 'catalog_page', $catalog['pages'], $catalog['page'] ); ?>
		</section>
	<?php endif; ?>
	<?php if ( $articles->posts ) : ?>
		<section>
			<h2><?php echo esc_html( jaam_label( 'general', 'articles' ) ); ?></h2>
			<div class="article-grid">
				<?php foreach ( $articles->posts as $article ) : ?>
					<?php get_template_part( 'template-parts/magazine/card', null, array( 'item' => $article ) ); ?>
				<?php endforeach; ?>
			</div>
			<?php $paginate( 'journal_page', $articles->max_num_pages, $articles->get( 'paged' ) ); ?>
		</section>
	<?php elseif ( ! $catalog['products'] ) : ?>
		<?php
		get_template_part(
			'template-parts/ui/empty-state',
			null,
			array(
				'title' => __( 'نتیجه‌ای پیدا نشد', 'jaamstore' ),
				'label' => __( 'بازگشت به فروشگاه', 'jaamstore' ),
				'url'   => \JaamStore\Meta::populated( MegaMenuResolver::route( 'shop' ) ) ?? home_url( '/' ),
			)
		);
		?>
	<?php endif; ?>
</main>
<?php get_footer(); ?>
