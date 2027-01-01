<?php
/* Template Name: لیست قیمت موبایل */
use JaamStore\Catalog\{CollectionQuery, Normalizer, ProductImages, Storefront as Shop};
use JaamStore\Navigation\Shell;
use JaamStore\UI\Icons;
get_header();
$options      = jaam_settings( 'shop' );
$daily_cat    = (string) ( \JaamStore\Meta::populated( $options['daily_category'] ) ?? '' );
$daily_tab    = 'accessories' === Shop::input( 'tab' ) ? 'accessories' : 'phones';
$current_sort = \JaamStore\Meta::populated( Shop::input( 'sort' ) ) ?? 'default';
$tab_counts   = CollectionQuery::daily_tab_counts( $daily_cat );
$tab_url      = static function ( string $tab ) use ( $current_sort ): string {
	$args = array();
	if ( 'phones' !== $tab ) {
		$args['tab'] = $tab;
	}
	if ( 'default' !== $current_sort ) {
		$args['sort'] = $current_sort;
	}
	return $args ? add_query_arg( $args, get_permalink() ) : (string) get_permalink();
};
$data         = CollectionQuery::run(
	array(
		'available' => '1',
		'category'  => $daily_cat,
		'q'         => Shop::input( 'q' ),
		'sort'      => Shop::input( 'sort' ),
		'brand'     => Shop::input( 'brand' ),
		'page'      => Shop::input( 'pg' ),
	),
	$options['daily_count'],
	false,
	true,
	$daily_tab
); ?>
<main class="wrap inner-page" id="main"><?php get_template_part( 'template-parts/ui/crumbs' ); ?>
<div class="section-heading"><h1><?php the_title(); ?></h1><?php Shell::support_banner(); ?></div>
<?php
if ( $options['daily_banner'] ) :
	?>
	<div class="daily-banner"><p><?php echo esc_html( $options['daily_banner'] ); ?></p></div><?php endif; ?>
<section class="daily">
<nav class="daily-tabs" aria-label="<?php esc_attr_e( 'تفکیک لیست قیمت', 'jaamstore' ); ?>">
	<?php
	foreach (
		array(
			'phones'      => array( 'smartphone', __( 'گوشی موبایل', 'jaamstore' ) ),
			'accessories' => array( 'headphones', __( 'لوازم جانبی', 'jaamstore' ) ),
		) as $tab_key => list( $tab_icon, $tab_label )
	) :
		$is_active = $daily_tab === $tab_key;
		?>
	<a class="daily-tab" href="<?php echo esc_url( $tab_url( $tab_key ) ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
		<?php echo wp_kses( Icons::get( $tab_icon, 18 ), Icons::allowed() ); ?>
		<span><?php echo esc_html( $tab_label ); ?></span>
		<b class="daily-tab-count"><?php echo esc_html( Normalizer::fa( (string) $tab_counts[ $tab_key ] ) ); ?></b>
	</a>
	<?php endforeach; ?>
</nav>
<form class="results-toolbar" action="<?php echo esc_url( get_permalink() ); ?>">
<?php
if ( ! get_option( 'permalink_structure' ) ) {
	echo '<input type="hidden" name="page_id" value="' . (int) get_queried_object_id() . '">';
}
if ( 'accessories' === $daily_tab ) {
	echo '<input type="hidden" name="tab" value="accessories">';
}
?>
<input class="input-search" name="q" aria-label="<?php esc_attr_e( 'جستجوی مدل', 'jaamstore' ); ?>" placeholder="<?php esc_attr_e( 'جستجوی مدل', 'jaamstore' ); ?>" value="<?php echo esc_attr( Shop::input( 'q' ) ); ?>">
<select class="daily-brand" name="brand" aria-label="<?php esc_attr_e( 'برند', 'jaamstore' ); ?>"><option value=""><?php esc_html_e( 'همه برندها', 'jaamstore' ); ?></option>
<?php
foreach ( $data['brands'] as $brand ) :
	?>
	<option <?php selected( Shop::input( 'brand' ), $brand ); ?>><?php echo esc_html( $brand ); ?></option><?php endforeach; ?></select>
<button class="button yellow" name="sort" value="<?php echo esc_attr( $current_sort ); ?>"><?php esc_html_e( 'جستجو', 'jaamstore' ); ?></button><?php get_template_part( 'template-parts/catalog/sort' ); ?></form>
<div class="daily-list"><div class="daily-line daily-key"><b><?php echo esc_html( 'accessories' === $daily_tab ? __( 'نام محصول', 'jaamstore' ) : __( 'مدل', 'jaamstore' ) ); ?></b><b><?php echo esc_html( 'accessories' === $daily_tab ? __( 'مشخصات', 'jaamstore' ) : __( 'حافظه و رم', 'jaamstore' ) ); ?></b><b><?php esc_html_e( 'قیمت (تومان)', 'jaamstore' ); ?></b><b><?php esc_html_e( 'مقایسه', 'jaamstore' ); ?></b></div>
<?php
foreach ( $data['products'] as $row ) :
	?>
	<div class="daily-line"><a href="<?php echo esc_url( $row['url'] ); ?>"><img loading="lazy" data-jaam-fallback="<?php echo esc_url( ProductImages::fallback( (int) $row['id'] ) ); ?>" src="<?php echo esc_url( $row['image'] ); ?>" alt=""><?php echo esc_html( $row['title'] ); ?></a><span><?php echo esc_html( $row['caption'] ); ?></span>
	<div class="daily-foot"><div class="daily-price">
	<?php Shop::money( $row ); ?>
	</div>
	<?php Shop::actions( $row, true ); ?>
	</div>
</div><?php endforeach; ?></div>
<?php
if ( ! $data['products'] ) {
	get_template_part( 'template-parts/ui/empty-state' );
}Shop::pagination( $data['page'], $data['pages'], 'pg' );
?>
</section></main><?php get_footer(); ?>
