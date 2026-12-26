<?php
use JaamStore\Catalog\{ProductAdapter, Storefront as Shop, Normalizer};
use JaamStore\Navigation\{MegaMenuResolver as Nav, Shell};
use JaamStore\UI\Icons;
get_header(); ?>
<main data-variation-api="<?php echo esc_url( WC_AJAX::get_endpoint( 'get_variation' ) ); ?>" class="wrap inner-page" id="main">
<?php
while ( have_posts() ) :
	the_post();
	global $product;
	if ( post_password_required() ) {
		the_content();
		continue;
	}
	do_action( 'woocommerce_before_single_product' );
	get_template_part( 'template-parts/ui/crumbs' );
	$product_card = ProductAdapter::card( $product );
	$photos       = array_filter( array_unique( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) ) );
	$images       = array();
	foreach ( $photos as $photo_id ) {
		$full = wp_get_attachment_image_url( $photo_id, 'full' );
		if ( $full ) {
			$images[ $full ] = \JaamStore\Meta::populated( wp_get_attachment_image_url( $photo_id, 'thumbnail' ) ) ?? $full;
		}
	}
	if ( ! $images ) {
		$images[ $product_card['image'] ] = $product_card['image'];
	}
	$render_thumbnails = static function () use ( $images ) {
		if ( count( $images ) < 2 ) {
			return;
		}
		echo '<div class="jaam-thumbs">';
		foreach ( $images as $image_url => $thumb ) {
			printf( '<button type="button" aria-label="' . esc_attr__( 'انتخاب تصویر', 'jaamstore' ) . '" data-photo="%s" aria-pressed="%s"><img src="%s" alt=""></button>', esc_url( $image_url ), array_key_first( $images ) === $image_url ? 'true' : 'false', esc_url( $thumb ) );
		}
		echo '</div>';
	};
	$variant_layout    = (string) ( jaam_settings( 'variants' )['layout'] ?? 'middle' );
	if ( ! in_array( $variant_layout, array( 'middle', 'buybox' ), true ) ) {
		$variant_layout = 'middle';
	}
	?>
<div class="product detail-layout" data-variant-layout="<?php echo esc_attr( $variant_layout ); ?>">
<div><div class="detail-visual"><div class="detail-controls"><?php Shop::actions( $product_card ); ?></div>
<button class="detail-zoom" data-modal-open="image-viewer"><img data-current src="<?php echo esc_url( array_key_first( $images ) ); ?>" alt="<?php echo esc_attr( $product_card['name'] ); ?>"><span><?php echo wp_kses( Icons::get( 'expand' ), \JaamStore\UI\Icons::allowed() ); ?></span></button></div>
	<?php $render_thumbnails(); ?></div>
<dialog class="modal image-viewer" id="image-viewer" aria-label="<?php esc_attr_e( 'نمایش تصویر محصول', 'jaamstore' ); ?>">
	<div class="modal-inside">
		<div class="modal-title">
			<h2><?php echo esc_html( $product_card['title'] ); ?></h2>
			<div class="viewer-tools">
				<?php if ( count( $images ) > 1 ) : ?>
				<span class="viewer-count" data-viewer-count aria-live="polite"><?php echo esc_html( Normalizer::fa( '1 / ' . count( $images ) ) ); ?></span>
				<?php endif; ?>
				<button type="button" class="icon-button" data-modal-close aria-label="<?php esc_attr_e( 'بستن', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'x' ), \JaamStore\UI\Icons::allowed() ); ?></button>
			</div>
		</div>
		<div class="image-viewer-stage">
			<?php if ( count( $images ) > 1 ) : ?>
			<button type="button" class="viewer-nav viewer-prev" data-viewer-prev aria-label="<?php esc_attr_e( 'قبلی', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'chevron-right', 20 ), \JaamStore\UI\Icons::allowed() ); ?></button>
			<?php endif; ?>
			<img data-current src="<?php echo esc_url( array_key_first( $images ) ); ?>" alt="<?php echo esc_attr( $product_card['name'] ); ?>">
			<?php if ( count( $images ) > 1 ) : ?>
			<button type="button" class="viewer-nav viewer-next" data-viewer-next aria-label="<?php esc_attr_e( 'بعدی', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'chevron-left', 20 ), \JaamStore\UI\Icons::allowed() ); ?></button>
			<?php endif; ?>
		</div>
		<?php $render_thumbnails(); ?>
	</div>
</dialog>
<section class="detail-main"><div class="detail-brand"><a href="<?php echo esc_url( add_query_arg( 'brand', rawurlencode( $product_card['brand'] ), Nav::route( 'shop' ) ) ); ?>"><?php echo esc_html( $product_card['brand'] ); ?></a><i></i><?php echo esc_html( jaam_label( 'catalog', 'sku' ) ); ?> <bdi data-current-sku><?php echo esc_html( \JaamStore\Meta::populated( $product->get_sku() ) ?? Normalizer::fa( (string) $product_card['id'] ) ); ?></bdi></div>
<h1><?php the_title(); ?></h1><p class="detail-caption"><?php echo esc_html( $product_card['caption'] ); ?></p>
	<?php
	if ( ! $product->is_type( 'variable' ) ) :
		?>
		<div class="color-options">
		<?php
		foreach ( $product_card['colors'] as $color ) :
			?>
		<span><i style="background:<?php echo esc_attr( sanitize_hex_color( $color['color'] ) ); ?>"></i><?php echo esc_html( $color['title'] ); ?></span><?php endforeach; ?></div>
		<?php
	elseif ( $product_card['canOrder'] && 'middle' === $variant_layout ) :
		?>
		<div class="jaam-variant-slot" data-variant-slot hidden></div>
		<?php
	endif;
	?>
	<?php
	if ( $product_card['summary'] && jaam_dimension( 'features' ) ) :
		?>
		<h2><?php echo esc_html( jaam_label( 'catalog', 'features' ) ); ?></h2><dl class="summary-features">
		<?php
		foreach ( array_slice( $product_card['summary'], 0, jaam_dimension( 'features' ), true ) as $key => $value ) :
			?>
		<div><dt><?php echo esc_html( $key ); ?></dt><dd><bdi><?php echo esc_html( $value ); ?></bdi></dd></div><?php endforeach; ?></dl><?php endif; ?>
<a class="text-action" href="#specs"><?php echo esc_html( jaam_label( 'catalog', 'spec_link' ) ); ?></a></section>
<aside class="summary buy-box">
	<h2><?php echo wp_kses( Icons::get( 'badge-check', 22 ), \JaamStore\UI\Icons::allowed() ), esc_html( jaam_settings( 'brand' )['name'] ); ?></h2>
	<?php
	$promise_parts = array_filter( array_map( 'trim', explode( '·', jaam_label( 'catalog', 'promise' ) ) ) );
	$promise_icons = array( 'shield-check', 'truck', 'info' );
	foreach ( array_values( $promise_parts ) as $promise_index => $promise_text ) :
		$promise_icon = $promise_icons[ $promise_index ] ?? 'info';
		?>
		<div class="seller-line"><?php echo wp_kses( Icons::get( $promise_icon, 19 ), \JaamStore\UI\Icons::allowed() ), esc_html( $promise_text ); ?></div>
		<?php
	endforeach;
	Shell::support_banner();
	jaam_placement( 'buy' );
	?>
	<div class="detail-price-wrap">
		<?php if ( 'buy' === $product_card['mode'] ) : ?>
			<span class="detail-price-label"><?php esc_html_e( 'قیمت روز', 'jaamstore' ); ?></span>
		<?php endif; ?>
		<div class="price detail-price"><?php Shop::money( $product_card ); ?></div>
	</div>
	<div class="jaam-color-data" data-config="<?php echo esc_attr( wp_json_encode( \JaamStore\Catalog\VariationOptions::config( $product ) ) ); ?>" hidden data-key="<?php echo esc_attr( $product_card['color_key'] ); ?>" data-colors="<?php echo esc_attr( wp_json_encode( $product_card['colors'] ) ); ?>"></div>
	<?php
	if ( $product_card['canOrder'] ) :
		woocommerce_template_single_add_to_cart();
	elseif ( 'inquiry' === $product_card['mode'] ) :
		?>
		<a class="button yellow" href="<?php echo esc_url( Nav::route( 'contact' ) ); ?>"><?php echo esc_html( jaam_label( 'catalog', 'inquiry' ) ); ?></a>
		<?php
	endif;
	Shop::actions( $product_card, true );
	?>
</aside></div>
<section class="specs-panel" id="specs"><div class="segmented-tabs"><button aria-pressed="true"><?php echo esc_html( jaam_label( 'catalog', 'specs' ) ); ?></button><button aria-pressed="false"><?php echo esc_html( jaam_label( 'catalog', 'about' ) ); ?></button></div>
<div data-pane>
	<?php
	foreach ( $product_card['groups'] as $name => $rows ) :
		?>
	<details class="specs-group" open>
		<summary>
			<span class="specs-group-dot" aria-hidden="true"></span>
			<span class="specs-group-title"><?php echo esc_html( $name ); ?></span>
			<span class="specs-group-count"><?php echo esc_html( Normalizer::fa( (string) count( $rows ) ) ); ?></span>
			<?php echo wp_kses( Icons::get( 'chevron-down', 18 ), \JaamStore\UI\Icons::allowed() ); ?>
		</summary>
		<dl class="specs-list">
			<?php foreach ( $rows as $key => $value ) : ?>
			<div class="spec-row"><dt><?php echo esc_html( $key ); ?></dt><dd><bdi><?php echo esc_html( $value ); ?></bdi></dd></div>
			<?php endforeach; ?>
		</dl>
	</details>
		<?php
	endforeach;
	if ( ! $product_card['groups'] ) {
		echo '<p>' . esc_html__( 'مشخصاتی ثبت نشده است.', 'jaamstore' ) . '</p>';
	}
	?>
				</div>
<div data-pane hidden class="about-product jaam-entry">
	<?php
	the_content();
	foreach ( array(
		'warranty' => esc_html__( 'گارانتی', 'jaamstore' ),
		'in_box'   => esc_html__( 'اقلام همراه', 'jaamstore' ),
	) as $key => $label ) {
		if ( $product_card[ $key ] ) {
			echo '<p>', esc_html( $label ), ': ', esc_html( $product_card[ $key ] ), '</p>';
		}
	}
	?>
</div></section>
	<?php
	if ( $product->get_category_ids() && jaam_dimension( 'related_products' ) ) {
		get_template_part(
			'template-parts/catalog/product-rail',
			null,
			array(
				'title'      => esc_html( jaam_label( 'catalog', 'similar' ) ),
				'count'      => jaam_dimension( 'related_products' ),
				'category'   => $product->get_category_ids(),
				'source'     => 'latest',
				'exclude'    => $product_card['id'],
				'card_style' => Shop::card_style( 'related' ),
			)
		);
	}
	do_action( 'woocommerce_after_single_product' );
endwhile;
?>
</main><?php get_footer(); ?>
