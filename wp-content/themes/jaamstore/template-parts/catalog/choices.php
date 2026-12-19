<?php
use JaamStore\Catalog\Storefront;
use JaamStore\Meta;
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;
$orbs  = $args['orbs'];
$items = $args['items'];
if ( 'auto' === $args['mode'] ) {
	$query = array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
	);
	if ( $orbs ) {
		$query += array(
			'meta_key'   => '_jaam_show_orb',
			'meta_value' => '1',
		);
	} elseif ( $args['parent'] ) {
		$query['parent'] = $args['parent'];
	} else {
		return;
	}
	$terms = get_terms( $query );
	if ( $orbs && array() === $terms ) {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 10,
				'meta_query' => array(
					array(
						'key'     => '_jaam_show_orb',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
	}
	if ( ! is_array( $terms ) ) {
		return;
	}
	$items = array();
	foreach ( $terms as $term ) {
		$id      = $term->term_id;
		$items[] = array(
			'category' => $id,
			'cord'     => get_term_meta( $id, '_jaam_cord', true ) === '1',
			'order'    => (int) Meta::text( get_term_meta( $id, '_jaam_orb_order', true ) ),
			'style'    => Meta::populated( Meta::text( get_term_meta( $id, '_jaam_orb_style', true ) ) ) ?? 'orange',
		);
	}
	if ( $orbs ) {
		usort( $items, fn( $a, $b )=>$a['order'] <=> $b['order'] );
	}
}
if ( ! $items && ! $orbs ) {
	return;
}
if ( ! $orbs ) {
	echo '<section class="brand-choices"><h2>' . esc_html__( 'خرید بر اساس برند', 'jaamstore' ) . '</h2>';
}
?>
<div class="<?php echo $orbs ? 'quick-categories' : 'brand-links'; ?>">
<?php
foreach ( $items as $row ) :
	$id   = $row['category'];
	$term = $id ? get_term( $id, 'product_cat' ) : null;
	if ( is_wp_error( $term ) ) {
		continue;
	}
	$url = Meta::populated( $row['url'] ?? '' ) ?? ( $term ? get_term_link( $term ) : '' );
	if ( ! $url || is_wp_error( $url ) ) {
		continue;
	}
	$title = Meta::populated( $row['title'] ?? '' ) ?? ( \JaamStore\Meta::populated( Meta::text( get_term_meta( $id, '_jaam_short_label', true ) ) ) ?? ( $term->name ?? '' ) );
	$image = \JaamStore\Meta::populated( StudioPresets::url( $row['image'] ?? '' ) ) ?? Storefront::art( $id );
	?>
<a href="<?php echo esc_url( $url ); ?>">
	<?php
	if ( $orbs ) :
		?>
	<span class="category-orb orb-<?php echo esc_attr( sanitize_html_class( $row['style'] ?? 'orange' ) ); ?>">
		<?php
		if ( $image ) :
			?>
	<img loading="lazy" src="<?php echo esc_url( $image ); ?>" alt="">
			<?php
		else :
			echo wp_kses( Icons::get( 'layout-grid', 32 ), Icons::allowed() );
		endif; if ( ! empty( $row['cord'] ) ) :
			?>
	<img class="cord" src="<?php echo esc_url( StudioPresets::url( 'store/cord.webp' ) ); ?>" alt=""><?php endif; ?></span><?php endif; ?><b><?php echo esc_html( $title ); ?></b></a>
	<?php
endforeach; if ( $orbs ) :
	?>
	<a href="<?php echo esc_url( MegaMenuResolver::route( 'categories' ) ); ?>"><span class="category-orb all-cats"><?php echo wp_kses( Icons::get( 'layout-grid' ), \JaamStore\UI\Icons::allowed() ); ?></span><b><?php echo esc_html( jaam_label( 'general', 'categories' ) ); ?></b></a><?php endif; ?></div>
<?php if ( ! $orbs ) {
	echo '</section>';} ?>
