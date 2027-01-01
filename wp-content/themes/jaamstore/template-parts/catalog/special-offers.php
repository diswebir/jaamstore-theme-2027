<?php
use JaamStore\Catalog\{Normalizer, ProductAdapter, ProductImages, Storefront as Shop};
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;

$items = Shop::offers( $args );
if ( ! $items ) {
	return;
}

$shop         = Nav::route( 'shop' );
$source       = (string) ( $args['source'] ?? 'sale' );
$cta_url      = \JaamStore\Meta::populated( (string) ( $args['url'] ?? '' ) )
	?? ( 'manual' === $source ? $shop : add_query_arg( 'on_sale', '1', $shop ) );
$badge        = trim( (string) ( $args['badge'] ?? '' ) );
$title        = \JaamStore\Meta::populated( (string) ( $args['title'] ?? '' ) ) ?? __( 'پیشنهادهای ویژه', 'jaamstore' );
$subtitle     = trim( (string) ( $args['subtitle'] ?? '' ) );
$button_label = \JaamStore\Meta::populated( (string) ( $args['button'] ?? '' ) ) ?? __( 'مشاهده همه تخفیف‌ها', 'jaamstore' );
$show_stock   = ! isset( $args['show_stock'] ) || ! empty( $args['show_stock'] );
$stock_cap    = max( 1, (int) ( $args['stock_cap'] ?? 15 ) );
$appearance   = jaam_settings( 'appearance' );
$show_swatch  = ! empty( $appearance['swatches'] );

// Resolve countdown end timestamp strictly in the site's timezone.
$end_ts = 0;
if ( ! empty( $args['show_timer'] ) ) {
	$end_raw = trim( (string) ( $args['end_at'] ?? '' ) );
	$tz      = wp_timezone();
	$now     = time();
	if ( '' !== $end_raw ) {
		$end_latin = Normalizer::latin( $end_raw );
		foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i', 'Y-m-d' ) as $fmt ) {
			$parsed = \DateTimeImmutable::createFromFormat( '!' . $fmt, $end_latin, $tz );
			if ( $parsed instanceof \DateTimeImmutable && $parsed->format( $fmt ) === $end_latin && $parsed->getTimestamp() > $now ) {
				$end_ts = $parsed->getTimestamp();
				break;
			}
		}
	} elseif ( ! empty( $args['daily_timer'] ) ) {
		$end_ts = ( new \DateTimeImmutable( 'tomorrow', $tz ) )->getTimestamp();
	}
}
$timer_h = '00';
$timer_m = '00';
$timer_s = '00';
if ( $end_ts > time() ) {
	$diff    = $end_ts - time();
	$timer_h = sprintf( '%02d', intdiv( $diff, 3600 ) );
	$timer_m = sprintf( '%02d', intdiv( $diff % 3600, 60 ) );
	$timer_s = sprintf( '%02d', $diff % 60 );
}
?>
<section class="offers-section" aria-label="<?php echo esc_attr( $title ); ?>">
	<div class="offers-box">
		<aside class="offers-aside">
			<div class="offers-aside-top">
				<div>
					<?php if ( '' !== $badge ) : ?>
						<span class="offers-tag">
							<?php echo wp_kses( Icons::get( 'zap', 13 ), Icons::allowed() ); ?>
							<?php echo esc_html( $badge ); ?>
						</span>
					<?php endif; ?>
					<div class="offers-pct-mark" aria-hidden="true">٪</div>
				</div>
				<div class="offers-copy">
					<h2><?php echo esc_html( $title ); ?></h2>
					<?php if ( '' !== $subtitle ) : ?>
						<p><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="offers-aside-bottom">
				<?php if ( $end_ts > time() ) : ?>
					<div class="offers-timer" dir="ltr" data-offers-timer data-end-ts="<?php echo esc_attr( (string) $end_ts ); ?>" aria-label="<?php esc_attr_e( 'زمان باقی‌مانده تا پایان پیشنهاد ویژه', 'jaamstore' ); ?>">
						<span data-h><?php echo esc_html( Normalizer::fa( $timer_h ) ); ?></span><i>:</i><span data-m><?php echo esc_html( Normalizer::fa( $timer_m ) ); ?></span><i>:</i><span data-s><?php echo esc_html( Normalizer::fa( $timer_s ) ); ?></span>
					</div>
				<?php endif; ?>
				<a class="offers-cta" href="<?php echo esc_url( $cta_url ); ?>">
					<span><?php echo esc_html( $button_label ); ?></span>
					<?php echo wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?>
				</a>
			</div>
		</aside>
		<div class="offers-rail-wrap">
			<?php if ( count( $items ) > 1 ) : ?>
				<div class="offers-nav-slot is-prev">
					<button type="button" class="offers-nav-btn" data-offers-dir="prev" aria-label="<?php esc_attr_e( 'قبلی', 'jaamstore' ); ?>">
						<?php echo wp_kses( Icons::get( 'chevron-right', 18 ), Icons::allowed() ); ?>
					</button>
				</div>
			<?php endif; ?>
			<div class="offers-rail" data-offers-rail>
				<?php
				foreach ( $items as $item ) :
					if ( ! function_exists( 'wc_get_product' ) ) {
						break;
					}
					$product = wc_get_product( $item->ID );
					if ( ! $product || ! $product->is_visible() ) {
						continue;
					}
					$card         = ProductAdapter::card( $product );
					$url          = (string) $card['url'];
					$mode         = (string) $card['mode'];
					$buy          = ! empty( $card['canOrder'] ) && $product->is_type( 'simple' );
					$discount_pct = Shop::discount_percent( $product, (int) ( $card['regular'] ?? 0 ), (int) ( $card['price'] ?? 0 ) );
					$fallback     = ProductImages::fallback( (int) $card['id'] );
					$stock        = $show_stock ? Shop::stock_info( $product ) : null;
					$bar_pct      = 0;
					$bar_tone     = 'is-ok';
					if ( null !== $stock ) {
						if ( ! $stock['in_stock'] ) {
							$bar_pct  = 0;
							$bar_tone = 'is-out';
						} elseif ( $stock['managed'] ) {
							$bar_pct  = min( 100, max( 10, (int) round( ( $stock['qty'] / $stock_cap ) * 100 ) ) );
							$bar_tone = $stock['is_low'] ? 'is-low' : ( $stock['is_mid'] ? 'is-mid' : 'is-ok' );
						} else {
							$bar_pct  = 100;
							$bar_tone = 'is-ok';
						}
					}
					$colors   = array_values(
						array_filter(
							is_array( $card['colors'] ?? null ) ? $card['colors'] : array(),
							static fn( $c ): bool => is_array( $c ) && '' !== (string) sanitize_hex_color( (string) ( $c['color'] ?? '' ) )
						)
					);
					$fav_item = wp_json_encode(
						array_intersect_key( $card, array_flip( array( 'id', 'title', 'url', 'image', 'slug' ) ) )
					);
					?>
					<article class="offer-card">
						<div class="offer-img-box">
							<?php if ( $discount_pct > 0 ) : ?>
								<span class="offer-disc" dir="ltr">−<?php echo esc_html( Normalizer::fa( (string) $discount_pct ) ); ?>٪</span>
							<?php endif; ?>
							<button type="button" class="icon-button favorite-action offer-fav" aria-label="<?php esc_attr_e( 'علاقه‌مندی', 'jaamstore' ); ?>" aria-pressed="false" data-list="favorites" data-item="<?php echo esc_attr( (string) $fav_item ); ?>">
								<?php echo wp_kses( Icons::get( 'heart', 15 ), Icons::allowed() ); ?>
							</button>
							<a class="offer-img-link" href="<?php echo esc_url( $url ); ?>">
								<img width="260" height="260" loading="lazy" data-jaam-fallback="<?php echo esc_url( $fallback ); ?>" src="<?php echo esc_url( (string) $card['image'] ); ?>" alt="<?php echo esc_attr( (string) $card['title'] ); ?>">
							</a>
							<?php if ( $show_swatch && $colors ) : ?>
								<div class="offer-colors">
									<?php foreach ( array_slice( $colors, 0, 3 ) as $color ) : ?>
										<i title="<?php echo esc_attr( (string) ( $color['title'] ?? '' ) ); ?>" style="background:<?php echo esc_attr( (string) sanitize_hex_color( (string) ( $color['color'] ?? '' ) ) ); ?>"></i>
									<?php endforeach; ?>
									<?php if ( count( $colors ) > 3 ) : ?>
										<small dir="ltr">+<?php echo esc_html( Normalizer::fa( (string) ( count( $colors ) - 3 ) ) ); ?></small>
									<?php endif; ?>
								</div>
							<?php endif; ?>
						</div>
						<a class="offer-title" href="<?php echo esc_url( $url ); ?>">
							<h3><?php echo esc_html( (string) $card['title'] ); ?></h3>
						</a>
						<?php if ( null !== $stock ) : ?>
							<div class="offer-stock <?php echo esc_attr( $bar_tone ); ?>">
								<div class="offer-stock-label">
									<span><?php esc_html_e( 'تعداد موجود در انبار', 'jaamstore' ); ?></span>
									<b><?php echo esc_html( $stock['label'] ); ?></b>
								</div>
								<div class="offer-stock-bar"><i style="width:<?php echo esc_attr( (string) $bar_pct ); ?>%"></i></div>
							</div>
						<?php endif; ?>
						<div class="offer-bottom">
							<div class="offer-price-col">
								<?php if ( 'buy' === $mode ) : ?>
									<?php if ( ! empty( $card['regular'] ) && $card['regular'] > $card['price'] ) : ?>
										<del class="offer-price-old"><?php echo esc_html( Normalizer::fa( str_replace( ',', '٬', number_format( (int) $card['regular'] ) ) ) ); ?></del>
									<?php endif; ?>
									<span class="offer-price-new">
										<b><?php echo esc_html( Normalizer::fa( str_replace( ',', '٬', number_format( (int) $card['price'] ) ) ) ); ?></b>
										<small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small>
									</span>
								<?php else : ?>
									<span class="offer-status is-<?php echo esc_attr( $mode ); ?>">
										<?php echo 'inquiry' === $mode ? esc_html__( 'استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ); ?>
									</span>
								<?php endif; ?>
							</div>
							<?php
							$cta_class  = $buy ? 'offer-cart add-button ajax_add_to_cart add_to_cart_button product_type_simple' : 'offer-cart is-detail';
							$cta_href   = $buy ? $product->add_to_cart_url() : $url;
							$cta_aria   = $buy ? esc_html__( 'افزودن به سبد خرید', 'jaamstore' ) : esc_html__( 'مشاهده محصول', 'jaamstore' );
							$cart_attrs = ( $buy && class_exists( 'WC_AJAX' ) )
								? sprintf(
									' data-cart-api="%s" data-product_id="%d" data-quantity="1"',
									esc_url( WC_AJAX::get_endpoint( 'add_to_cart' ) ),
									(int) $product->get_id()
								)
								: '';
							printf(
								'<a%s class="%s" href="%s" aria-label="%s">%s</a>',
								$cart_attrs, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above.
								esc_attr( $cta_class ),
								esc_url( $cta_href ),
								esc_attr( $cta_aria ),
								wp_kses( Icons::get( $buy ? 'shopping-cart' : 'arrow-left', 16 ), Icons::allowed() )
							);
							?>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
			<?php if ( count( $items ) > 1 ) : ?>
				<div class="offers-nav-slot is-next">
					<button type="button" class="offers-nav-btn" data-offers-dir="next" aria-label="<?php esc_attr_e( 'بعدی', 'jaamstore' ); ?>">
						<?php echo wp_kses( Icons::get( 'chevron-left', 18 ), Icons::allowed() ); ?>
					</button>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
