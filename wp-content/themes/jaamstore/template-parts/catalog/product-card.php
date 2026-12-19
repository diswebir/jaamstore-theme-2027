<?php
use JaamStore\Catalog\Storefront as Shop;
use JaamStore\Catalog\ProductAdapter;
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;
$product = wc_get_product( $args['id'] );
if ( ! $product || ! $product->is_visible() ) {
	return;
}
$card        = ProductAdapter::card( $product );
$terms       = get_the_terms( $product->get_id(), 'product_cat' );
$caption     = \JaamStore\Meta::populated( $card['caption'] ) ?? ( is_array( $terms ) ? $terms[0]->name : '' );
$url         = $card['url'];
$buy         = $card['canOrder'] && $product->is_type( 'simple' );
$action_icon = $buy ? 'shopping-cart' : 'arrow-left';
?>
<article class="product-card">
<div class="card-visual">
<div class="card-actions"><?php Shop::actions( $card ); ?></div>
<a class="product-image" href="<?php echo esc_url( $url ); ?>"><img width="300" height="300" loading="lazy" data-jaam-fallback="<?php echo esc_url( JaamStore\Catalog\ProductImages::fallback( $card['id'] ) ); ?>" src="<?php echo esc_url( $card['image'] ); ?>" alt="<?php echo esc_attr( $card['title'] ); ?>"></a>
<?php if ( jaam_settings( 'appearance' )['swatches'] ) : ?>
<div class="swatches">
	<?php foreach ( array_slice( $card['colors'], 0, 4 ) as $color ) : ?>
<span title="<?php echo esc_attr( $color['title'] ); ?>" style="background:<?php echo esc_attr( sanitize_hex_color( $color['color'] ) ); ?>"></span>
		<?php
endforeach;
	if ( count( $card['colors'] ) > 4 ) {
		echo '+', esc_html( Normalizer::fa( (string) ( count( $card['colors'] ) - 4 ) ) );
	}
	?>
</div><?php endif; ?></div>
<a class="card-data" href="<?php echo esc_url( $url ); ?>"><h3><?php echo esc_html( $card['title'] ); ?></h3>
<?php
if ( jaam_settings( 'appearance' )['caption'] ) :
	?>
	<p><?php echo esc_html( $caption ); ?></p><?php endif; ?></a>
<div class="product-bottom"><div><?php Shop::money( $card ); ?></div>
<a data-cart-api="<?php echo esc_url( WC_AJAX::get_endpoint( 'add_to_cart' ) ); ?>" class="<?php echo $buy ? 'add-button ajax_add_to_cart add_to_cart_button product_type_simple' : 'go-detail'; ?>" data-product_id="<?php echo (int) $product->get_id(); ?>" data-quantity="1" href="<?php echo $buy ? esc_url( $product->add_to_cart_url() ) : esc_url( $url ); ?>" aria-label="<?php echo $buy ? esc_html__( 'افزودن به سبد خرید', 'jaamstore' ) : esc_html__( 'مشاهده محصول', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( $action_icon ), \JaamStore\UI\Icons::allowed() ); ?></a></div></article>
