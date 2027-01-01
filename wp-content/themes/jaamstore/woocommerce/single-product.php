<?php
use JaamStore\Catalog\{ProductAdapter, ProductImages, Storefront as Shop, Normalizer};
use JaamStore\Navigation\MegaMenuResolver as Nav;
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
	if ( ! function_exists( 'wc_get_product' ) ) {
		continue;
	}
	if ( ! ( $product instanceof \WC_Product ) ) {
		$product = wc_get_product( get_the_ID() );
	}
	if ( ! ( $product instanceof \WC_Product ) ) {
		continue;
	}
	do_action( 'woocommerce_before_single_product' );
	get_template_part( 'template-parts/ui/crumbs' );
	$product_card = ProductAdapter::card( $product );
	$fallback     = ProductImages::fallback( (int) $product_card['id'] );
	$photos       = array_filter( array_unique( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) ) );
	$images       = array();
	foreach ( $photos as $photo_id ) {
		$full = wp_get_attachment_image_url( $photo_id, 'full' );
		if ( $full ) {
			$images[ $full ] = \JaamStore\Meta::populated( wp_get_attachment_image_url( $photo_id, 'thumbnail' ) ) ?? $full;
		}
	}
	if ( ! $images && $product_card['image'] ) {
		$images[ $product_card['image'] ] = $product_card['image'];
	}
	$render_thumbnails = static function () use ( $images, $fallback ) {
		if ( count( $images ) < 2 ) {
			return;
		}
		echo '<div class="jaam-thumbs">';
		foreach ( $images as $image_url => $thumb ) {
			printf(
				'<button type="button" aria-label="%s" data-photo="%s" aria-pressed="%s"><img data-jaam-fallback="%s" src="%s" alt=""></button>',
				esc_attr__( 'انتخاب تصویر', 'jaamstore' ),
				esc_url( $image_url ),
				array_key_first( $images ) === $image_url ? 'true' : 'false',
				esc_url( $fallback ),
				esc_url( $thumb )
			);
		}
		echo '</div>';
	};
	$buy_box_style     = (string) ( jaam_settings( 'variants' )['layout'] ?? 'dark' );
	if ( ! in_array( $buy_box_style, array( 'dark', 'split' ), true ) ) {
		$buy_box_style = 'dark';
	}
	$contact_cfg   = jaam_settings( 'contact' );
	$support_raw   = (string) ( \JaamStore\Meta::populated( $contact_cfg['mobile'] ) ?? $contact_cfg['phone'] );
	$support_tel   = preg_replace( '/[^\d+]/', '', Normalizer::latin( $support_raw ) );
	$support_fa    = Normalizer::fa( $support_raw );
	$support_shown = ( '' !== $support_raw && strlen( $support_tel ) === 11 && str_starts_with( $support_tel, '09' ) )
		? Normalizer::fa( substr( $support_tel, 0, 4 ) . '-' . substr( $support_tel, 4, 3 ) . '-' . substr( $support_tel, 7 ) )
		: $support_fa;
	$stock_info    = Shop::stock_info( $product );
	$stock_tone    = 'inquiry' === $product_card['mode']
		? 'inq'
		: ( ! $stock_info['in_stock'] ? 'out' : ( $stock_info['is_low'] ? 'low' : 'ok' ) );
	$stock_label   = 'inquiry' === $product_card['mode']
		? __( 'نیاز به استعلام', 'jaamstore' )
		: ( $stock_info['managed']
			? sprintf(
				/* translators: %s: available stock count */
				$stock_info['is_low'] ? __( 'تنها %s عدد', 'jaamstore' ) : __( '%s عدد در انبار', 'jaamstore' ),
				Normalizer::fa( (string) $stock_info['qty'] )
			)
			: $stock_info['label'] );
	$discount_pct   = 'buy' === $product_card['mode']
		? Shop::discount_percent( $product, (int) ( $product_card['regular'] ?? 0 ), (int) ( $product_card['price'] ?? 0 ) )
		: 0;
	$warranty_lines = Shop::warranty_lines( $product_card );
	$price_heading  = 'buy' === $product_card['mode'] ? __( 'قیمت روز', 'jaamstore' ) : __( 'وضعیت موجودی', 'jaamstore' );
	$promise_parts  = array_values( array_filter( array_map( 'trim', explode( '·', jaam_label( 'catalog', 'promise' ) ) ) ) );
	$promise_icons  = array( 'shield-check', 'truck', 'info' );
	$short_clean    = trim( (string) preg_replace( '/[\s\x{00A0}\x{200B}]+/u', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $product->get_short_description() ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	$lead_cats      = get_the_terms( $product->get_id(), 'product_cat' );
	$lead_cats      = is_array( $lead_cats ) ? array_values( array_filter( $lead_cats, static fn( $t ) => $t instanceof \WP_Term ) ) : array();
	$seo_lead       = $short_clean;
	if ( '' === $seo_lead ) {
		$lead_specs = array();
		foreach ( array_slice( $product_card['summary'], 0, 3, true ) as $s_key => $s_val ) {
			$s_val_clean = trim( (string) $s_val );
			if ( '' === $s_val_clean ) {
				continue;
			}
			if ( 'حافظه رم' === $s_key && 1 === preg_match( '/^(?:رم|ram)(?:\s|$)/iu', $s_val_clean ) ) {
				$lead_specs[] = 'حافظه ' . $s_val_clean;
			} else {
				$lead_specs[] = $s_key . ' ' . $s_val_clean;
			}
		}
		$seo_lead = $lead_specs
			? sprintf(
				/* translators: 1: product title, 2: comma-separated key specs */
				__( 'بررسی مشخصات فنی، قیمت روز و خرید اینترنتی %1$s با %2$s، تضمین اصالت کالا و ارسال سریع از جم استور.', 'jaamstore' ),
				(string) $product_card['title'],
				implode( '، ', $lead_specs )
			)
			: sprintf(
				/* translators: %s: product title */
				__( 'بررسی مشخصات فنی، قیمت روز و خرید اینترنتی %s با تضمین اصالت کالا و ارسال سریع از جم استور.', 'jaamstore' ),
				(string) $product_card['title']
			);
	}
	?>
<div class="product detail-layout" data-buy-box="<?php echo esc_attr( $buy_box_style ); ?>">
<div><div class="detail-visual"><div class="detail-controls"><?php Shop::actions( $product_card ); ?></div>
<button class="detail-zoom" data-modal-open="image-viewer"><img data-current data-jaam-fallback="<?php echo esc_url( $fallback ); ?>" src="<?php echo esc_url( array_key_first( $images ) ); ?>" alt="<?php echo esc_attr( $product_card['name'] ); ?>"><span><?php echo wp_kses( Icons::get( 'expand' ), \JaamStore\UI\Icons::allowed() ); ?></span></button></div>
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
			<img data-current data-jaam-fallback="<?php echo esc_url( $fallback ); ?>" src="<?php echo esc_url( array_key_first( $images ) ); ?>" alt="<?php echo esc_attr( $product_card['name'] ); ?>">
			<?php if ( count( $images ) > 1 ) : ?>
			<button type="button" class="viewer-nav viewer-next" data-viewer-next aria-label="<?php esc_attr_e( 'بعدی', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'chevron-left', 20 ), \JaamStore\UI\Icons::allowed() ); ?></button>
			<?php endif; ?>
		</div>
		<?php $render_thumbnails(); ?>
	</div>
</dialog>
<section class="detail-main"><div class="detail-brand"><a href="<?php echo esc_url( add_query_arg( 'brand', rawurlencode( $product_card['brand'] ), Nav::route( 'shop' ) ) ); ?>"><?php echo esc_html( $product_card['brand'] ); ?></a><i></i><?php echo esc_html( jaam_label( 'catalog', 'sku' ) ); ?> <bdi data-current-sku><?php echo esc_html( \JaamStore\Meta::populated( $product->get_sku() ) ?? Normalizer::fa( (string) $product_card['id'] ) ); ?></bdi></div>
<h1><?php the_title(); ?></h1>
<p class="detail-lead"><?php echo esc_html( $seo_lead ); ?></p>
	<?php if ( $lead_cats || ! empty( $product_card['warranty'] ) ) : ?>
		<nav class="detail-seo-meta" aria-label="<?php esc_attr_e( 'دسته‌بندی و مشخصات کلیدی', 'jaamstore' ); ?>">
			<?php
			foreach ( array_slice( $lead_cats, 0, 2 ) as $cat_term ) :
				$cat_link = get_term_link( $cat_term );
				if ( is_wp_error( $cat_link ) ) {
					continue;
				}
				?>
				<a class="detail-tax-chip" href="<?php echo esc_url( $cat_link ); ?>"><?php echo esc_html( $cat_term->name ); ?></a>
				<?php
			endforeach;
			if ( ! empty( $product_card['warranty'] ) ) :
				?>
				<span class="detail-tax-chip is-warranty"><?php echo wp_kses( Icons::get( 'file-badge', 14 ), Icons::allowed() ), esc_html( (string) $product_card['warranty'] ); ?></span>
			<?php endif; ?>
		</nav>
	<?php endif; ?>
	<?php
	if ( ! $product->is_type( 'variable' ) && $product_card['colors'] ) :
		?>
		<div class="color-options">
		<?php
		foreach ( $product_card['colors'] as $color ) :
			$hex_swatch = sanitize_hex_color( (string) ( $color['color'] ?? '' ) );
			?>
		<span>
			<?php if ( $hex_swatch ) : ?>
			<i style="background:<?php echo esc_attr( $hex_swatch ); ?>"></i>
			<?php endif; ?>
			<?php echo esc_html( $color['title'] ); ?></span><?php endforeach; ?></div>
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
<div class="buy-box-col buy-box-style-<?php echo esc_attr( $buy_box_style ); ?>">
	<?php if ( 'split' === $buy_box_style ) : ?>
	<aside class="summary buy-box bb-split">
		<div class="bb-split-top">
			<h2><?php echo wp_kses( Icons::get( 'badge-check', 20 ), Icons::allowed() ), esc_html( jaam_settings( 'brand' )['name'] ); ?></h2>
			<span class="bb-stock-pill is-<?php echo esc_attr( $stock_tone ); ?>" data-bb-stock-pill><i></i><span><?php echo esc_html( $stock_label ); ?></span></span>
		</div>
			<?php if ( $promise_parts ) : ?>
			<div class="bb-split-trust">
				<?php foreach ( $promise_parts as $promise_index => $promise_text ) : ?>
					<span><?php echo wp_kses( Icons::get( $promise_icons[ $promise_index ] ?? 'info', 15 ), Icons::allowed() ), esc_html( $promise_text ); ?></span>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php if ( $warranty_lines ) : ?>
			<div class="bb-warranty-info is-split">
				<?php foreach ( $warranty_lines as $w_line ) : ?>
					<div class="bb-warranty-row">
						<?php echo wp_kses( Icons::get( 'file-badge', 15 ), Icons::allowed() ); ?>
						<span>
							<?php if ( '' !== $w_line['label'] ) : ?>
								<b><?php echo esc_html( $w_line['label'] ); ?>:</b>
							<?php endif; ?>
							<?php echo esc_html( $w_line['value'] ); ?>
						</span>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
			<?php jaam_placement( 'buy' ); ?>
		<div class="detail-price-wrap">
			<div class="bb-price-meta">
				<span class="detail-price-label" data-bb-price-label><?php echo esc_html( $price_heading ); ?></span>
				<?php if ( $discount_pct > 0 ) : ?>
					<span class="bb-disc-badge" dir="ltr" data-bb-disc>−<?php echo esc_html( Normalizer::fa( (string) $discount_pct ) ); ?>٪</span>
				<?php else : ?>
					<span class="bb-disc-badge" dir="ltr" data-bb-disc hidden></span>
				<?php endif; ?>
			</div>
			<div class="price detail-price"><?php Shop::money( $product_card ); ?></div>
		</div>
		<div class="jaam-color-data" data-config="<?php echo esc_attr( wp_json_encode( \JaamStore\Catalog\VariationOptions::config( $product ) ) ); ?>" hidden data-key="<?php echo esc_attr( $product_card['color_key'] ); ?>" data-colors="<?php echo esc_attr( wp_json_encode( $product_card['all_colors'] ?? $product_card['colors'] ) ); ?>"></div>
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
	</aside>
		<?php if ( '' !== $support_raw ) : ?>
		<a class="bb-split-support" href="<?php echo esc_url( 'tel:' . ( '' !== $support_tel ? $support_tel : $support_raw ) ); ?>">
			<span class="bb-split-sup-top">
				<span class="bb-split-sup-ico"><?php echo wp_kses( Icons::get( 'headset', 18 ), Icons::allowed() ); ?></span>
				<span class="bb-split-sup-copy">
					<strong><?php esc_html_e( 'مشاوره خرید و پشتیبانی', 'jaamstore' ); ?></strong>
					<small><?php esc_html_e( 'پاسخگویی سریع قبل و بعد از ثبت سفارش', 'jaamstore' ); ?></small>
				</span>
			</span>
			<span class="bb-split-sup-btn" dir="ltr"><?php echo wp_kses( Icons::get( 'phone', 14 ), Icons::allowed() ), esc_html( $support_shown ); ?></span>
		</a>
	<?php endif; ?>
	<?php else : ?>
	<aside class="summary buy-box bb-dark">
		<div class="bb-dark-head">
			<div class="bb-dark-brand">
				<span class="bb-dark-brand-ico"><?php echo wp_kses( Icons::get( 'badge-check', 19 ), Icons::allowed() ); ?></span>
				<div>
					<h2><?php echo esc_html( jaam_settings( 'brand' )['name'] ); ?></h2>
					<small><?php esc_html_e( 'ضمانت اصالت و رجیستری', 'jaamstore' ); ?></small>
				</div>
			</div>
			<?php if ( '' !== $support_raw ) : ?>
				<a class="bb-dark-call" href="<?php echo esc_url( 'tel:' . ( '' !== $support_tel ? $support_tel : $support_raw ) ); ?>"><?php echo wp_kses( Icons::get( 'phone', 13 ), Icons::allowed() ), esc_html__( 'تماس', 'jaamstore' ); ?></a>
			<?php endif; ?>
		</div>
		<div class="bb-dark-body">
			<?php jaam_placement( 'buy' ); ?>
			<div class="bb-dark-price-card detail-price-wrap">
				<div class="bb-price-meta">
					<span class="detail-price-label" data-bb-price-label><?php echo esc_html( $price_heading ); ?></span>
					<span class="bb-stock-pill is-<?php echo esc_attr( $stock_tone ); ?>" data-bb-stock-pill><i></i><span><?php echo esc_html( $stock_label ); ?></span></span>
				</div>
				<div class="bb-price-row">
					<div class="price detail-price"><?php Shop::money( $product_card ); ?></div>
					<?php if ( $discount_pct > 0 ) : ?>
						<span class="bb-disc-badge" dir="ltr" data-bb-disc>−<?php echo esc_html( Normalizer::fa( (string) $discount_pct ) ); ?>٪</span>
					<?php else : ?>
						<span class="bb-disc-badge" dir="ltr" data-bb-disc hidden></span>
					<?php endif; ?>
				</div>
				<?php if ( $warranty_lines ) : ?>
					<div class="bb-warranty-info">
						<?php foreach ( $warranty_lines as $w_line ) : ?>
							<div class="bb-warranty-row">
								<?php echo wp_kses( Icons::get( 'file-badge', 15 ), Icons::allowed() ); ?>
								<span>
									<?php if ( '' !== $w_line['label'] ) : ?>
										<b><?php echo esc_html( $w_line['label'] ); ?>:</b>
									<?php endif; ?>
									<?php echo esc_html( $w_line['value'] ); ?>
								</span>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
			<?php if ( $promise_parts ) : ?>
				<div class="bb-dark-trust">
					<?php foreach ( $promise_parts as $promise_index => $promise_text ) : ?>
						<div class="seller-line"><?php echo wp_kses( Icons::get( $promise_icons[ $promise_index ] ?? 'info', 16 ), Icons::allowed() ), esc_html( $promise_text ); ?></div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<div class="jaam-color-data" data-config="<?php echo esc_attr( wp_json_encode( \JaamStore\Catalog\VariationOptions::config( $product ) ) ); ?>" hidden data-key="<?php echo esc_attr( $product_card['color_key'] ); ?>" data-colors="<?php echo esc_attr( wp_json_encode( $product_card['all_colors'] ?? $product_card['colors'] ) ); ?>"></div>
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
				<?php if ( '' !== $support_raw ) : ?>
				<a class="bb-dark-foot-sup" href="<?php echo esc_url( 'tel:' . ( '' !== $support_tel ? $support_tel : $support_raw ) ); ?>"><?php echo wp_kses( Icons::get( 'headset', 15 ), Icons::allowed() ), esc_html__( 'مشاوره خرید:', 'jaamstore' ); ?> <b dir="ltr"><?php echo esc_html( $support_shown ); ?></b></a>
			<?php endif; ?>
		</div>
	</aside>
	<?php endif; ?>
</div></div>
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
