<?php
/**
 * jaamstore — کارت استاندارد محصول (ریل‌ها، آرشیو، لیست قیمت، مشابه).
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type array $product DTO خروجی ProductAdapter::adapt().
 *     @type bool  $eager   بارگذاری فوری تصویر (فقط تک‌محصول).
 * }
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$p = isset( $args['product'] ) && is_array( $args['product'] ) ? $args['product'] : null;

if ( ! $p || empty( $p['id'] ) ) {
	return;
}

$id     = (int) $p['id'];
$status = (string) ( $p['status'] ?? 'buy' );
$eager  = ! empty( $args['eager'] );
$image  = (array) ( $p['image'] ?? array() );
$colors = is_array( $p['colors'] ?? null ) ? $p['colors'] : array();
$url    = (string) ( $p['url'] ?? '' );
$add_url = $url ? add_query_arg( 'add-to-cart', $id, $url ) : ( home_url( '/' ) ? add_query_arg( 'add-to-cart', $id, home_url( '/' ) ) : '' );
?>
<article class="product-card" data-product-id="<?php echo esc_attr( (string) $id ); ?>">
	<div class="card-visual">
		<a class="product-image" href="<?php echo esc_url( $url ); ?>">
			<img
				width="300"
				height="300"
				src="<?php echo esc_url( (string) ( $image['url'] ?? '' ) ); ?>"
				alt="<?php echo esc_attr( (string) ( $p['short_name'] ?? $p['name'] ?? '' ) ); ?>"
				loading="<?php echo $eager ? 'eager' : 'lazy'; ?>"
				fetchpriority="<?php echo $eager ? 'high' : 'auto'; ?>"
			>
		</a>
		<div class="card-actions">
			<button type="button" class="icon-button favorite-action" data-favorite data-product-id="<?php echo esc_attr( (string) $id ); ?>" aria-label="<?php esc_attr_e( 'افزودن به علاقه‌مندی‌ها', 'jaamstore' ); ?>" title="<?php esc_attr_e( 'افزودن به علاقه‌مندی‌ها', 'jaamstore' ); ?>" aria-pressed="false">
				<?php echo Icons::get( 'Heart', 20 ); // phpcs:ignore ?>
			</button>
			<button type="button" class="icon-button compare-action" data-compare data-product-id="<?php echo esc_attr( (string) $id ); ?>" aria-label="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>" title="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>" aria-pressed="false">
				<?php echo Icons::get( 'ArrowRightLeft', 19 ); // phpcs:ignore ?>
			</button>
		</div>
		<?php if ( $colors ) : ?>
			<div class="swatches">
				<?php foreach ( array_slice( $colors, 0, 4 ) as $color ) : ?>
					<?php
					$hex  = is_array( $color ) ? (string) ( $color[0] ?? '' ) : (string) $color;
					$name = is_array( $color ) ? (string) ( $color[1] ?? '' ) : '';
					if ( '' === $hex ) {
						continue;
					}
					?>
					<span style="background:<?php echo esc_attr( $hex ); ?>"<?php echo $name ? ' title="' . esc_attr( $name ) . '"' : ''; ?>></span>
				<?php endforeach; ?>
				<?php if ( count( $colors ) > 4 ) : ?>
					<small dir="ltr">+<?php echo esc_html( Normalizer::fa( count( $colors ) - 4 ) ); ?></small>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
	<a href="<?php echo esc_url( $url ); ?>" class="card-data" title="<?php echo esc_attr( (string) ( $p['name'] ?? '' ) ); ?>">
		<h3><?php echo esc_html( (string) ( $p['short_name'] ?? $p['name'] ?? '' ) ); ?></h3>
		<?php if ( ! empty( $p['caption'] ) ) : ?>
			<p><?php echo esc_html( (string) $p['caption'] ); ?></p>
		<?php endif; ?>
	</a>
	<div class="product-bottom">
		<?php if ( 'buy' === $status ) : ?>
			<a class="icon-button add-button" href="<?php echo esc_url( $add_url ); ?>" data-add-cart data-product-id="<?php echo esc_attr( (string) $id ); ?>" aria-label="<?php esc_attr_e( 'افزودن به سبد خرید', 'jaamstore' ); ?>" title="<?php esc_attr_e( 'افزودن به سبد خرید', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'ShoppingCart', 19 ); // phpcs:ignore ?>
			</a>
			<?php if ( ! empty( $p['on_sale'] ) && (float) ( $p['regular'] ?? 0 ) > (float) ( $p['price'] ?? 0 ) ) : ?>
				<del class="was-price">
					<?php get_template_part( 'template-parts/ui/money', null, array( 'amount' => (float) $p['regular'] ) ); ?>
				</del>
			<?php endif; ?>
			<?php get_template_part( 'template-parts/ui/money', null, array( 'amount' => (float) ( $p['price'] ?? 0 ) ) ); ?>
		<?php elseif ( 'inquiry' === $status ) : ?>
			<span class="inquiry"><?php esc_html_e( 'استعلام قیمت', 'jaamstore' ); ?></span>
			<a class="icon-button go-detail" href="<?php echo esc_url( $url ); ?>" title="<?php esc_attr_e( 'مشاهده مشخصات', 'jaamstore' ); ?>" aria-label="<?php esc_attr_e( 'مشاهده مشخصات', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'ArrowLeft', 18 ); // phpcs:ignore ?>
			</a>
		<?php else : ?>
			<span class="inquiry"><?php esc_html_e( 'ناموجود', 'jaamstore' ); ?></span>
			<a class="icon-button go-detail" href="<?php echo esc_url( $url ); ?>" title="<?php esc_attr_e( 'مشاهده مشخصات', 'jaamstore' ); ?>" aria-label="<?php esc_attr_e( 'مشاهده مشخصات', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'ArrowLeft', 18 ); // phpcs:ignore ?>
			</a>
		<?php endif; ?>
	</div>
	<?php
	// DTO جاسازی‌شده برای store.js (افزودن بدون رفرش).
	$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'IRR';
	$to_toman = in_array( strtoupper( $currency ), array( 'IRR', 'RIAL' ), true );
	$json     = $p;
	if ( $to_toman ) {
		$json['price']   = (float) $json['price'] / 10;
		$json['regular'] = (float) $json['regular'] / 10;
	}
	?>
	<script type="application/json" class="product-json"><?php echo wp_json_encode( $json ); // phpcs:ignore ?></script>
</article>
