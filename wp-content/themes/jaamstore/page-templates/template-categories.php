<?php
/* Template Name: همه دسته‌بندی‌ها */
use JaamStore\Catalog\{Normalizer, ProductAdapter, Storefront};
use JaamStore\UI\Icons;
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
	$image    = Storefront::art( $root->term_id );
	$children = array();
	foreach ( $tree[ $root->term_id ] ?? array() as $child ) {
		$child_url = get_term_link( $child );
		if ( is_wp_error( $child_url ) ) {
			continue;
		}
		$children[] = array(
			'term' => $child,
			'url'  => $child_url,
		);
	}
	?>
<section class="family-card"><a class="family-heading" href="<?php echo esc_url( $root_url ); ?>"><div><h2><?php echo esc_html( $root->name ); ?></h2><span><?php esc_html_e( 'مشاهده', 'jaamstore' ); ?> <?php echo esc_html( Normalizer::fa( (string) $root->count ) ); ?> <?php esc_html_e( 'محصول', 'jaamstore' ); ?></span></div>
	<?php
	if ( $image ) :
		?>
	<img src="<?php echo esc_url( $image ); ?>" alt=""><?php endif; ?></a>
	<?php if ( $children ) : ?>
<div class="family-links">
		<?php foreach ( $children as $item ) : ?>
			<?php $child = $item['term']; ?>
	<a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $child->name ); ?><small><?php echo $child->count ? esc_html( Normalizer::fa( (string) $child->count ) ) : esc_html__( 'بدون محصول', 'jaamstore' ); ?></small></a><?php endforeach; ?></div>
	<?php else : ?>
		<?php
		$products = array();
		if ( function_exists( 'wc_get_products' ) ) {
			$indexed = JaamStore\Catalog\CollectionQuery::run(
				array(
					'category' => (string) $root->term_id,
					'sort'     => 'new',
				),
				5
			);
			foreach ( $indexed['products'] as $row ) {
				$short      = \JaamStore\Meta::populated( \JaamStore\Meta::text( get_post_meta( (int) $row['id'], '_jaam_short_name', true ) ) );
				$products[] = array(
					'title' => $short ?? (string) $row['name'],
					'url'   => (string) $row['url'],
					'mode'  => (string) $row['mode'],
					'price' => (int) $row['price'],
				);
			}
			if ( ! $products ) {
				$raw_products = wc_get_products(
					array(
						'status'     => 'publish',
						'limit'      => 50,
						'orderby'    => 'date',
						'order'      => 'DESC',
						'visibility' => 'catalog',
						'tax_query'  => array(
							array(
								'taxonomy' => 'product_cat',
								'field'    => 'term_id',
								'terms'    => $root->term_id,
							),
						),
					)
				);
				$buckets      = array(
					'buy'         => array(),
					'inquiry'     => array(),
					'unavailable' => array(),
				);
				if ( is_array( $raw_products ) ) {
					foreach ( $raw_products as $candidate ) {
						if ( ! ( $candidate instanceof \WC_Product ) || '' !== get_post_field( 'post_password', $candidate->get_id() ) ) {
							continue;
						}
						$offer                       = ProductAdapter::offer( $candidate );
						$buckets[ $offer['mode'] ][] = array(
							'title' => \JaamStore\Meta::populated( \JaamStore\Meta::text( $candidate->get_meta( '_jaam_short_name' ) ) ) ?? $candidate->get_name(),
							'url'   => (string) $candidate->get_permalink(),
							'mode'  => $offer['mode'],
							'price' => (int) $offer['price'],
						);
					}
				}
				$products = array_slice( array_merge( $buckets['buy'], $buckets['inquiry'], $buckets['unavailable'] ), 0, 5 );
			}
		}
		?>
<div class="family-products-wrap">
		<?php if ( $products ) : ?>
	<ul class="family-products">
			<?php foreach ( $products as $item ) : ?>
		<li>
			<a href="<?php echo esc_url( $item['url'] ); ?>">
				<span class="family-product-name" title="<?php echo esc_attr( $item['title'] ); ?>"><?php echo esc_html( $item['title'] ); ?></span>
				<?php if ( 'buy' === $item['mode'] ) : ?>
				<span class="money family-product-price"><?php echo esc_html( Normalizer::fa( number_format( $item['price'], 0, '', '٬' ) ) ); ?> <small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small></span>
				<?php elseif ( 'inquiry' === $item['mode'] ) : ?>
				<span class="family-product-price is-muted"><?php esc_html_e( 'استعلام قیمت', 'jaamstore' ); ?></span>
				<?php else : ?>
				<span class="family-product-price is-muted"><?php esc_html_e( 'ناموجود', 'jaamstore' ); ?></span>
				<?php endif; ?>
			</a>
		</li>
			<?php endforeach; ?>
	</ul>
	<div class="family-more">
		<a class="button outline" href="<?php echo esc_url( $root_url ); ?>"><?php esc_html_e( 'مشاهده بیشتر', 'jaamstore' ); ?><?php echo wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?></a>
	</div>
		<?php else : ?>
	<p class="family-empty"><?php esc_html_e( 'بدون محصول', 'jaamstore' ); ?></p>
		<?php endif; ?>
</div>
	<?php endif; ?></section>
<?php endforeach; ?></div></main><?php get_footer(); ?>
