<?php
use JaamStore\UI\Icons;

if ( ! jaam_settings( 'appearance' )['crumbs'] ) {
	return;
}
$items = $args['items'] ?? array();
if ( ! $items ) {
	$object = get_queried_object();
	$term   = $object instanceof WP_Term ? $object : null;
	if ( is_singular( array( 'product', 'post' ) ) ) {
		$terms = get_the_terms( get_queried_object_id(), is_singular( 'product' ) ? 'product_cat' : 'category' );
		if ( is_array( $terms ) ) {
			$depth = -1;
			foreach ( $terms as $candidate ) {
				$level = count( get_ancestors( $candidate->term_id, $candidate->taxonomy, 'taxonomy' ) );
				if ( $level > $depth ) {
					$term  = $candidate;
					$depth = $level;
				}
			}
		}
	}
	if ( $term ) {
		$ids   = array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) );
		$ids[] = $term->term_id;
		foreach ( $ids as $id ) {
			$ancestor = get_term( $id, $term->taxonomy );
			if ( $ancestor instanceof WP_Term ) {
				$url     = get_term_link( $ancestor );
				$items[] = array( $ancestor->name, is_wp_error( $url ) ? '' : $url );
			}
		}
	}
	if ( ! $items || ! ( $object instanceof WP_Term ) ) {
		$crumb_title = is_singular()
			? get_the_title()
			: ( ( function_exists( 'is_shop' ) && is_shop() ) ? __( 'فروشگاه', 'jaamstore' ) : wp_get_document_title() );
		$items[]     = array( $crumb_title );
	}
}
JaamStore\Setup\Seo::crumbs( $items );
?>
<nav class="crumbs" aria-label="<?php esc_attr_e( 'مسیر صفحه', 'jaamstore' ); ?>">
	<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'خانه', 'jaamstore' ); ?></a>
	<?php foreach ( $items as $i => $item ) : ?>
		<span><?php echo wp_kses( Icons::get( 'chevron-left', 14 ), \JaamStore\UI\Icons::allowed() ); ?>
		<?php if ( array_key_last( $items ) === $i ) : ?>
			<span aria-current="page"><?php echo esc_html( $item[0] ); ?></span>
		<?php elseif ( ! empty( $item[1] ) ) : ?>
			<a href="<?php echo esc_url( $item[1] ); ?>"><?php echo esc_html( $item[0] ); ?></a>
			<?php
		else :
			echo esc_html( $item[0] );
endif;
		?>
		</span>
	<?php endforeach; ?>
</nav>
