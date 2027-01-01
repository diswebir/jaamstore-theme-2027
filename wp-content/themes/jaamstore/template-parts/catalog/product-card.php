<?php
use JaamStore\Catalog\Storefront as Shop;
use JaamStore\Catalog\ProductAdapter;
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

if ( ! function_exists( 'wc_get_product' ) ) {
	return;
}
$product = wc_get_product( $args['id'] ?? 0 );
if ( ! $product || ! $product->is_visible() ) {
	return;
}
$card          = ProductAdapter::card( $product );
$terms         = get_the_terms( $product->get_id(), 'product_cat' );
$category_name = is_array( $terms ) && $terms ? (string) $terms[0]->name : '';
$caption       = \JaamStore\Meta::populated( $card['caption'] ) ?? $category_name;
$url           = $card['url'];
$buy           = $card['canOrder'] && $product->is_type( 'simple' );
$action_icon   = $buy ? 'shopping-cart' : 'arrow-left';
$style_arg     = isset( $args['card_style'] ) && is_string( $args['card_style'] ) ? $args['card_style'] : '';
$style         = in_array( $style_arg, array( 'classic', 'modern', 'commerce', 'compact', 'dark', 'ticket', 'tray' ), true )
	? $style_arg
	: Shop::card_style( 'default' );
$appearance    = jaam_settings( 'appearance' );
$show_swatches = ! empty( $appearance['swatches'] );
$show_caption  = ! empty( $appearance['caption'] );
$colors        = array_values(
	array_filter(
		is_array( $card['colors'] ?? null ) ? $card['colors'] : array(),
		static fn( $c ): bool => is_array( $c ) && '' !== (string) sanitize_hex_color( (string) ( $c['color'] ?? '' ) )
	)
);
$storage_txt   = trim( (string) ( $card['storage'] ?? '' ) );
$ram_raw       = trim( (string) ( $card['ram'] ?? '' ) );
$ram_txt       = '' !== $ram_raw ? ( 1 === preg_match( '/^(?:رم|ram)(?:\s|$)/iu', $ram_raw ) ? $ram_raw : 'رم ' . $ram_raw ) : '';
$storage_fa    = '' !== $storage_txt ? Normalizer::fa( $storage_txt ) : '';
$ram_fa        = '' !== $ram_txt ? Normalizer::fa( $ram_txt ) : '';
$ram_stripped  = trim( (string) preg_replace( '/^(?:رم|ram)\s*/iu', '', $ram_fa ) );
$ram_ticket    = '' !== $ram_stripped
	? ( 1 === preg_match( '/^[0-9۰-۹]+$/u', $ram_stripped ) ? $ram_stripped . ' ' . __( 'گیگ', 'jaamstore' ) : $ram_stripped )
	: '';
$brand_txt     = \JaamStore\Meta::populated( trim( (string) ( $card['brand'] ?? '' ) ) ) ?? $category_name;
$discount_pct  = ( 'buy' === $card['mode'] && ! empty( $card['regular'] ) && $card['regular'] > $card['price'] && $card['price'] > 0 )
	? (int) round( ( ( $card['regular'] - $card['price'] ) / $card['regular'] ) * 100 )
	: 0;
$cta_class     = $buy ? 'add-button ajax_add_to_cart add_to_cart_button product_type_simple' : 'go-detail';
$cta_href      = $buy ? $product->add_to_cart_url() : $url;
$cta_label     = $buy ? esc_html__( 'افزودن به سبد خرید', 'jaamstore' ) : esc_html__( 'مشاهده محصول', 'jaamstore' );
$card_class    = 'classic' === $style ? 'product-card' : 'product-card card-style-' . $style;
$mode          = (string) $card['mode'];
$fallback      = JaamStore\Catalog\ProductImages::fallback( $card['id'] );

$render_cta = static function ( string $text = '' ) use ( $buy, $cta_class, $cta_href, $cta_label, $product, $action_icon ): void {
	$cart_attrs = ( $buy && class_exists( 'WC_AJAX' ) )
		? sprintf(
			' data-cart-api="%s" data-product_id="%d" data-quantity="1"',
			esc_url( WC_AJAX::get_endpoint( 'add_to_cart' ) ),
			(int) $product->get_id()
		)
		: sprintf( ' data-product_id="%d"', (int) $product->get_id() );
	printf(
		'<a%s class="%s" href="%s" aria-label="%s">%s%s</a>',
		$cart_attrs, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above.
		esc_attr( $cta_class . ( '' !== $text ? ' card-cta-pill' : '' ) ),
		esc_url( $cta_href ),
		esc_attr( $cta_label ),
		'' !== $text ? '' : wp_kses( Icons::get( $action_icon ), \JaamStore\UI\Icons::allowed() ),
		'' !== $text ? esc_html( $text ) : ''
	);
};

$render_image = static function () use ( $url, $fallback, $card ): void {
	?>
	<a class="product-image" href="<?php echo esc_url( $url ); ?>"><img width="300" height="300" loading="lazy" data-jaam-fallback="<?php echo esc_url( $fallback ); ?>" src="<?php echo esc_url( $card['image'] ); ?>" alt="<?php echo esc_attr( $card['title'] ); ?>"></a>
	<?php
};

$render_dots = static function ( int $limit = 4, bool $show_plus = true ) use ( $colors ): void {
	foreach ( array_slice( $colors, 0, $limit ) as $color ) :
		?>
		<span title="<?php echo esc_attr( (string) ( $color['title'] ?? '' ) ); ?>" style="background:<?php echo esc_attr( (string) sanitize_hex_color( (string) ( $color['color'] ?? '' ) ) ); ?>"></span>
		<?php
	endforeach;
	if ( $show_plus && count( $colors ) > $limit ) :
		?>
		<small dir="ltr">+<?php echo esc_html( Normalizer::fa( (string) ( count( $colors ) - $limit ) ) ); ?></small>
		<?php
	endif;
};
?>
<article class="<?php echo esc_attr( $card_class ); ?>" data-card-style="<?php echo esc_attr( $style ); ?>">
<?php if ( 'modern' === $style ) : ?>
	<div class="card-visual">
		<div class="card-actions"><?php Shop::actions( $card ); ?></div>
		<?php if ( $discount_pct > 0 ) : ?>
			<span class="card-discount" dir="ltr">−<?php echo esc_html( Normalizer::fa( (string) $discount_pct ) ); ?>%</span>
		<?php endif; ?>
		<?php $render_image(); ?>
		<?php if ( $show_swatches && $colors ) : ?>
			<div class="swatches card-swatch-pill"><?php $render_dots( 3, true ); ?></div>
		<?php endif; ?>
	</div>
	<a class="card-data" href="<?php echo esc_url( $url ); ?>">
		<h3><?php echo esc_html( $card['title'] ); ?></h3>
		<?php if ( $show_caption && ( $storage_fa || $ram_fa || $caption ) ) : ?>
			<div class="card-meta-row">
				<?php if ( $storage_fa && $ram_fa ) : ?>
					<span><?php echo esc_html( $storage_fa ); ?></span><i class="card-spec-dot" aria-hidden="true"></i><span><?php echo esc_html( $ram_fa ); ?></span>
				<?php else : ?>
					<span><?php echo esc_html( $storage_fa ? $storage_fa : ( $ram_fa ? $ram_fa : $caption ) ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</a>
	<div class="product-bottom">
		<div class="card-price-box">
			<?php if ( 'buy' === $mode ) : ?>
				<?php Shop::money( $card ); ?>
			<?php else : ?>
				<span class="card-status is-<?php echo esc_attr( $mode ); ?>"><?php echo 'inquiry' === $mode ? esc_html__( 'استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ); ?></span>
			<?php endif; ?>
		</div>
		<?php $render_cta(); ?>
	</div>
<?php elseif ( 'commerce' === $style ) : ?>
	<div class="card-top-bar">
		<?php if ( '' !== $brand_txt ) : ?>
			<span class="card-brand-tag"><?php echo esc_html( $brand_txt ); ?></span>
		<?php else : ?>
			<span></span>
		<?php endif; ?>
		<div class="card-actions"><?php Shop::actions( $card ); ?></div>
	</div>
	<div class="card-visual"><?php $render_image(); ?></div>
	<a class="card-data" href="<?php echo esc_url( $url ); ?>">
		<h3><?php echo esc_html( $card['title'] ); ?></h3>
		<?php if ( $show_caption && ( $storage_fa || $ram_fa || $caption ) ) : ?>
			<div class="card-spec-badges">
				<?php if ( $storage_fa ) : ?>
					<span class="card-spec-pill"><?php echo esc_html( $storage_fa ); ?></span>
				<?php endif; ?>
				<?php if ( $ram_fa ) : ?>
					<span class="card-spec-pill"><?php echo esc_html( $ram_fa ); ?></span>
				<?php endif; ?>
				<?php if ( ! $storage_fa && ! $ram_fa && $caption ) : ?>
					<span class="card-spec-pill"><?php echo esc_html( $caption ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $show_swatches && $colors ) : ?>
			<div class="swatches card-swatch-row">
				<?php $render_dots( 4, false ); ?>
				<small><?php echo esc_html( Normalizer::fa( (string) count( $colors ) ) ); ?> <?php esc_html_e( 'رنگ', 'jaamstore' ); ?></small>
			</div>
		<?php endif; ?>
	</a>
	<div class="product-bottom">
		<div class="card-price-box">
			<?php if ( 'buy' === $mode ) : ?>
				<?php if ( $discount_pct > 0 ) : ?>
					<span class="card-discount-inline" dir="ltr"><?php echo esc_html( Normalizer::fa( (string) $discount_pct ) ); ?>%</span>
				<?php endif; ?>
				<?php Shop::money( $card ); ?>
			<?php else : ?>
				<span class="card-status is-<?php echo esc_attr( $mode ); ?>"><?php echo 'inquiry' === $mode ? esc_html__( 'استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ); ?></span>
			<?php endif; ?>
		</div>
		<?php $render_cta( $buy ? __( 'خرید', 'jaamstore' ) : __( 'مشاهده', 'jaamstore' ) ); ?>
	</div>
<?php elseif ( 'compact' === $style ) : ?>
	<div class="card-visual">
		<div class="card-actions"><?php Shop::actions( $card ); ?></div>
		<?php $render_image(); ?>
		<span class="card-avail is-<?php echo esc_attr( $mode ); ?>">
			<i aria-hidden="true"></i>
			<?php
			if ( 'buy' === $mode ) {
				esc_html_e( 'موجود', 'jaamstore' );
			} elseif ( 'inquiry' === $mode ) {
				esc_html_e( 'استعلام قیمت', 'jaamstore' );
			} else {
				esc_html_e( 'ناموجود', 'jaamstore' );
			}
			?>
		</span>
		<?php if ( $show_swatches && $colors ) : ?>
			<div class="swatches card-colors-left"><?php $render_dots( 4, false ); ?></div>
		<?php endif; ?>
	</div>
	<a class="card-data" href="<?php echo esc_url( $url ); ?>">
		<h3><?php echo esc_html( $card['title'] ); ?></h3>
		<?php if ( $show_caption && ( $storage_fa || $ram_fa || $caption ) ) : ?>
			<div class="card-spec-line">
				<?php if ( $storage_fa && $ram_fa ) : ?>
					<span><?php echo esc_html( $storage_fa ); ?></span><span><?php echo esc_html( $ram_fa ); ?></span>
				<?php else : ?>
					<span><?php echo esc_html( $storage_fa ? $storage_fa : ( $ram_fa ? $ram_fa : $caption ) ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</a>
	<div class="product-bottom">
		<div class="card-price-box">
			<?php if ( 'buy' === $mode ) : ?>
				<?php Shop::money( $card ); ?>
				<?php if ( $discount_pct > 0 ) : ?>
					<span class="card-off-tag" dir="ltr"><?php echo esc_html( Normalizer::fa( (string) $discount_pct ) ); ?>%</span>
				<?php endif; ?>
			<?php else : ?>
				<span class="card-status is-<?php echo esc_attr( $mode ); ?>"><?php echo 'inquiry' === $mode ? esc_html__( 'استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ); ?></span>
			<?php endif; ?>
		</div>
		<?php $render_cta(); ?>
	</div>
<?php elseif ( 'dark' === $style ) : ?>
	<div class="card-visual">
		<div class="card-actions"><?php Shop::actions( $card ); ?></div>
		<?php if ( $discount_pct > 0 ) : ?>
			<span class="card-dark-badge is-sale" dir="ltr">−<?php echo esc_html( Normalizer::fa( (string) $discount_pct ) ); ?>%</span>
		<?php endif; ?>
		<?php $render_image(); ?>
		<?php if ( $show_swatches && $colors ) : ?>
			<div class="swatches card-dark-swatches"><?php $render_dots( 4, true ); ?></div>
		<?php endif; ?>
	</div>
	<a class="card-data" href="<?php echo esc_url( $url ); ?>">
		<h3><?php echo esc_html( $card['title'] ); ?></h3>
		<?php if ( $show_caption && ( $storage_fa || $ram_fa || $caption ) ) : ?>
			<div class="card-dark-specs">
				<?php if ( $storage_fa ) : ?>
					<span><?php echo esc_html( $storage_fa ); ?></span>
				<?php endif; ?>
				<?php if ( $ram_fa ) : ?>
					<span><?php echo esc_html( $ram_fa ); ?></span>
				<?php endif; ?>
				<?php if ( ! $storage_fa && ! $ram_fa && $caption ) : ?>
					<span><?php echo esc_html( $caption ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</a>
	<div class="product-bottom">
		<div class="card-price-box">
			<?php if ( 'buy' === $mode ) : ?>
				<?php Shop::money( $card ); ?>
			<?php else : ?>
				<span class="card-status is-<?php echo esc_attr( $mode ); ?>"><?php echo 'inquiry' === $mode ? esc_html__( 'استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ); ?></span>
			<?php endif; ?>
		</div>
		<?php $render_cta(); ?>
	</div>
<?php elseif ( 'ticket' === $style ) : ?>
	<div class="card-ticket-top">
		<span class="card-ticket-brand"><i class="is-<?php echo esc_attr( $mode ); ?>" aria-hidden="true"></i><?php echo esc_html( '' !== $brand_txt ? $brand_txt : jaam_settings( 'brand' )['name'] ); ?></span>
		<?php if ( 'buy' === $mode && $discount_pct > 0 ) : ?>
			<span class="card-ticket-off" dir="ltr">−<?php echo esc_html( Normalizer::fa( (string) $discount_pct ) ); ?>%</span>
		<?php else : ?>
			<span class="card-ticket-status is-<?php echo esc_attr( $mode ); ?>">
				<?php
				if ( 'buy' === $mode ) {
					esc_html_e( 'موجود', 'jaamstore' );
				} elseif ( 'inquiry' === $mode ) {
					esc_html_e( 'استعلام', 'jaamstore' );
				} else {
					esc_html_e( 'ناموجود', 'jaamstore' );
				}
				?>
			</span>
		<?php endif; ?>
	</div>
	<div class="card-visual">
		<div class="card-actions"><?php Shop::actions( $card ); ?></div>
		<?php $render_image(); ?>
		<?php if ( $show_swatches && $colors ) : ?>
			<div class="swatches card-ticket-swatches"><?php $render_dots( 4, true ); ?></div>
		<?php endif; ?>
	</div>
	<a class="card-data" href="<?php echo esc_url( $url ); ?>">
		<h3><?php echo esc_html( $card['title'] ); ?></h3>
		<?php if ( $show_caption && ( $storage_fa || $ram_ticket || $caption ) ) : ?>
			<div class="card-ticket-grid">
				<?php if ( $storage_fa && $ram_ticket ) : ?>
					<div class="card-ticket-cell"><small><?php esc_html_e( 'حافظه داخلی', 'jaamstore' ); ?></small><b><?php echo esc_html( $storage_fa ); ?></b></div>
					<div class="card-ticket-cell"><small><?php esc_html_e( 'حافظه رم', 'jaamstore' ); ?></small><b><?php echo esc_html( $ram_ticket ); ?></b></div>
				<?php else : ?>
					<div class="card-ticket-cell is-full"><small><?php esc_html_e( 'مشخصه کلیدی', 'jaamstore' ); ?></small><b><?php echo esc_html( $storage_fa ? $storage_fa : ( $ram_ticket ? $ram_ticket : $caption ) ); ?></b></div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</a>
	<div class="product-bottom card-ticket-foot">
		<div class="card-price-box">
			<?php if ( 'buy' === $mode ) : ?>
				<?php Shop::money( $card ); ?>
			<?php else : ?>
				<span class="card-status is-<?php echo esc_attr( $mode ); ?>"><?php echo 'inquiry' === $mode ? esc_html__( 'استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ); ?></span>
			<?php endif; ?>
		</div>
		<?php $render_cta( $buy ? __( 'خرید', 'jaamstore' ) : __( 'بررسی', 'jaamstore' ) ); ?>
	</div>
<?php elseif ( 'tray' === $style ) : ?>
	<div class="card-tray-surface">
		<div class="card-tray-head">
			<span class="card-tray-chip is-<?php echo esc_attr( $mode ); ?>">
				<i aria-hidden="true"></i>
				<?php
				if ( 'buy' === $mode ) {
					esc_html_e( 'موجود', 'jaamstore' );
				} elseif ( 'inquiry' === $mode ) {
					esc_html_e( 'استعلام', 'jaamstore' );
				} else {
					esc_html_e( 'ناموجود', 'jaamstore' );
				}
				?>
			</span>
			<div class="card-actions"><?php Shop::actions( $card ); ?></div>
		</div>
		<div class="card-visual"><?php $render_image(); ?></div>
		<a class="card-data" href="<?php echo esc_url( $url ); ?>">
			<h3><?php echo esc_html( $card['title'] ); ?></h3>
			<?php
			$tray_spec = $show_caption ? ( $storage_fa && $ram_fa ? $storage_fa . ' | ' . $ram_fa : ( $storage_fa ? $storage_fa : ( $ram_fa ? $ram_fa : $caption ) ) ) : '';
			$tray_dots = $show_swatches && $colors;
			if ( '' !== $tray_spec || $tray_dots ) :
				?>
				<div class="card-tray-meta">
					<?php if ( '' !== $tray_spec ) : ?>
						<span class="card-tray-spec"><?php echo esc_html( $tray_spec ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $tray_spec && $tray_dots ) : ?>
						<i class="card-tray-sep" aria-hidden="true"></i>
					<?php endif; ?>
					<?php if ( $tray_dots ) : ?>
						<div class="swatches card-tray-swatches"><?php $render_dots( 4, true ); ?></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</a>
	</div>
	<div class="product-bottom card-tray-deck">
		<div class="card-price-box">
			<?php if ( 'buy' === $mode ) : ?>
				<?php Shop::money( $card ); ?>
				<?php if ( $discount_pct > 0 ) : ?>
					<span class="card-tray-off" dir="ltr">−<?php echo esc_html( Normalizer::fa( (string) $discount_pct ) ); ?>%</span>
				<?php endif; ?>
			<?php else : ?>
				<span class="card-status is-<?php echo esc_attr( $mode ); ?>"><?php echo 'inquiry' === $mode ? esc_html__( 'استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ); ?></span>
			<?php endif; ?>
		</div>
		<?php $render_cta(); ?>
	</div>
<?php else : ?>
	<div class="card-visual">
		<div class="card-actions"><?php Shop::actions( $card ); ?></div>
		<?php $render_image(); ?>
		<?php if ( $show_swatches ) : ?>
			<div class="swatches"><?php $render_dots( 4, true ); ?></div>
		<?php endif; ?>
	</div>
	<a class="card-data" href="<?php echo esc_url( $url ); ?>">
		<h3><?php echo esc_html( $card['title'] ); ?></h3>
		<?php if ( $show_caption ) : ?>
			<p><?php echo esc_html( $caption ); ?></p>
		<?php endif; ?>
	</a>
	<div class="product-bottom">
		<div><?php Shop::money( $card ); ?></div>
		<?php $render_cta(); ?>
	</div>
<?php endif; ?>
</article>
