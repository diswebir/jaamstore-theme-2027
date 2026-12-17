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
        echo get_the_password_form();
        continue;
    }
    do_action( 'woocommerce_before_single_product' );
    get_template_part( 'template-parts/ui/crumbs' );
    $product_card      = ProductAdapter::card( $product );
    $photos = array_filter( array_unique( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) ) );
    $images = array();
    foreach ( $photos as $photo_id ) {
        $full = wp_get_attachment_image_url( $photo_id, 'full' );
        if ( $full ) {
            $images[ $full ] = wp_get_attachment_image_url( $photo_id, 'thumbnail' ) ?: $full;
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
            printf( '<button type="button" aria-label="' . esc_attr__( 'انتخاب تصویر', 'jaamstore' ) . '" data-photo="%s" aria-pressed="%s"><img src="%s" alt=""></button>', esc_url( $image_url ), $image_url === array_key_first( $images ) ? 'true' : 'false', esc_url( $thumb ) );
        }
        echo '</div>';
    };
    ?>
<div class="product detail-layout">
<div><div class="detail-visual"><div class="detail-controls"><?php Shop::actions( $product_card ); ?></div>
<button class="detail-zoom" data-modal-open="image-viewer"><img data-current src="<?php echo esc_url( array_key_first( $images ) ); ?>" alt="<?php echo esc_attr( $product_card['name'] ); ?>"><span><?php echo Icons::get( 'expand' ); ?></span></button></div>
    <?php $render_thumbnails(); ?></div>
<dialog class="modal image-viewer" id="image-viewer" aria-label="<?php esc_attr_e( 'نمایش تصویر محصول', 'jaamstore' ); ?>"><div class="modal-inside"><button data-modal-close aria-label="<?php esc_attr_e( 'بستن', 'jaamstore' ); ?>"><?php echo Icons::get( 'x' ); ?></button><img data-current src="<?php echo esc_url( array_key_first( $images ) ); ?>" alt="<?php echo esc_attr( $product_card['name'] ); ?>"><?php $render_thumbnails(); ?></div></dialog>
<section class="detail-main"><div class="detail-brand"><a href="<?php echo esc_url( add_query_arg( 'brand', rawurlencode( $product_card['brand'] ), Nav::route( 'shop' ) ) ); ?>"><?php echo esc_html( $product_card['brand'] ); ?></a><i></i><?php esc_html_e( 'کد کالا:', 'jaamstore' ); ?> <?php echo esc_html( $product->get_sku() ?: Normalizer::fa( (string) $product_card['id'] ) ); ?></div>
<h1><?php the_title(); ?></h1><p class="detail-caption"><?php echo esc_html( $product_card['caption'] ); ?></p>
    <?php
    if ( ! $product->is_type( 'variable' ) ) :
        ?>
        <div class="color-options">
        <?php
        foreach ( $product_card['colors'] as $color ) :
            ?>
        <span><i style="background:<?php echo esc_attr( sanitize_hex_color( $color['color'] ) ); ?>"></i><?php echo esc_html( $color['title'] ); ?></span><?php endforeach; ?></div><?php endif; ?>
    <?php
    if ( $product_card['summary'] ) :
        ?>
        <h2><?php esc_html_e( 'ویژگی‌های اصلی', 'jaamstore' ); ?></h2><dl class="summary-features">
        <?php
        foreach ( array_slice( $product_card['summary'], 0, 6, true ) as $key => $value ) :
            ?>
        <div><dt><?php echo esc_html( $key ); ?></dt><dd><bdi><?php echo esc_html( $value ); ?></bdi></dd></div><?php endforeach; ?></dl><?php endif; ?>
<a class="text-action" href="#specs"><?php esc_html_e( 'مشاهده مشخصات کامل', 'jaamstore' ); ?></a></section>
<aside class="summary buy-box"><div class="seller-line"><?php echo Icons::get( 'badge-check' ), esc_html( jaam_settings( 'brand' )['name'] ); ?></div><p><?php esc_html_e( 'تضمین اصالت کالا · ارسال به سراسر ایران', 'jaamstore' ); ?></p>
    <?php Shell::support(); ?><div class="price detail-price"><?php Shop::money( $product_card ); ?></div>
<div class="jaam-color-data" hidden data-key="<?php echo esc_attr( $product_card['color_key'] ); ?>" data-colors="<?php echo esc_attr( wp_json_encode( $product_card['colors'] ) ); ?>"></div>
    <?php
    if ( $product_card['canOrder'] ) :
        woocommerce_template_single_add_to_cart();
    elseif ( $product_card['mode'] === 'inquiry' ) :
            ?>
        <a class="button yellow" href="<?php echo esc_url( Nav::route( 'contact' ) ); ?>"><?php esc_html_e( 'استعلام از فروشگاه', 'jaamstore' ); ?></a>
            <?php
endif;
        Shop::actions( $product_card, true );
        ?>
    </aside></div>
<section class="specs-panel" id="specs"><div class="segmented-tabs"><button aria-pressed="true"><?php esc_html_e( 'مشخصات فنی', 'jaamstore' ); ?></button><button aria-pressed="false"><?php esc_html_e( 'درباره محصول', 'jaamstore' ); ?></button></div>
<div data-pane>
    <?php
    foreach ( $product_card['groups'] as $name => $rows ) :
        ?>
    <details class="specs-group" open><summary><?php echo esc_html( $name ); ?></summary>
        <?php
        foreach ( $rows as $key => $value ) :
            ?>
    <div class="spec-row"><strong><?php echo esc_html( $key ); ?></strong><span><?php echo esc_html( $value ); ?></span></div><?php endforeach; ?></details>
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
            echo '<p>', $label, ': ', esc_html( $product_card[ $key ] ), '</p>';
        }
    }
    ?>
</div></section>
    <?php
    if ( $product->get_category_ids() ) {
        get_template_part(
            'template-parts/catalog/product-rail',
            null,
            array(
                'title'    => esc_html__( 'محصولات مشابه', 'jaamstore' ),
                'count'    => 8,
                'category' => $product->get_category_ids(),
                'source'   => 'latest',
                'exclude'  => $product_card['id'],
            )
        );
    }
    do_action( 'woocommerce_after_single_product' );
endwhile;
?>
</main><?php get_footer(); ?>
