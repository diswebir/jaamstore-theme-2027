<?php
/**
 * jaamstore — جدول ۴ ستونهٔ لیست قیمت روز.
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type array $products محصولات (DTO) برای ردیف‌های جدول.
 * }
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$products = isset( $args['products'] ) && is_array( $args['products'] ) ? $args['products'] : array();

if ( ! $products ) {
	return;
}
?>
<div class="daily-list">
	<div class="daily-line daily-key">
		<b><?php esc_html_e( 'مدل گوشی', 'jaamstore' ); ?></b>
		<b><?php esc_html_e( 'حافظه و رم', 'jaamstore' ); ?></b>
		<b><?php esc_html_e( 'قیمت ثبت‌شده', 'jaamstore' ); ?></b>
		<b><?php esc_html_e( 'مقایسه', 'jaamstore' ); ?></b>
	</div>
	<?php foreach ( $products as $product ) : ?>
		<?php
		$id     = (int) ( $product['id'] ?? 0 );
		$image  = (array) ( $product['image'] ?? array() );
		$status = (string) ( $product['status'] ?? 'buy' );
		?>
		<div class="daily-line" data-product-id="<?php echo esc_attr( (string) $id ); ?>">
			<a href="<?php echo esc_url( (string) ( $product['url'] ?? '' ) ); ?>">
				<img width="300" height="300" src="<?php echo esc_url( (string) ( $image['url'] ?? '' ) ); ?>" alt="<?php echo esc_attr( (string) ( $product['short_name'] ?? '' ) ); ?>" loading="lazy">
				<strong><?php echo esc_html( (string) ( $product['short_name'] ?? $product['name'] ?? '' ) ); ?></strong>
			</a>
			<span><?php echo esc_html( (string) ( $product['caption'] ?? '' ) ); ?></span>
			<?php if ( 'buy' === $status ) : ?>
				<?php get_template_part( 'template-parts/ui/money', null, array( 'amount' => (float) ( $product['price'] ?? 0 ) ) ); ?>
			<?php elseif ( 'inquiry' === $status ) : ?>
				<span class="inquiry"><?php esc_html_e( 'استعلام قیمت', 'jaamstore' ); ?></span>
			<?php else : ?>
				<span class="inquiry"><?php esc_html_e( 'ناموجود', 'jaamstore' ); ?></span>
			<?php endif; ?>
			<button type="button" class="icon-button compare-action" data-compare data-product-id="<?php echo esc_attr( (string) $id ); ?>" aria-label="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>" aria-pressed="false">
				<?php echo Icons::get( 'ArrowRightLeft', 19 ); // phpcs:ignore ?>
			</button>
			<?php
			$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'IRR';
			$to_toman = in_array( strtoupper( $currency ), array( 'IRR', 'RIAL' ), true );
			$json     = $product;
			if ( $to_toman ) {
				$json['price']   = (float) $json['price'] / 10;
				$json['regular'] = (float) $json['regular'] / 10;
			}
			?>
			<script type="application/json" class="product-json"><?php echo wp_json_encode( $json ); // phpcs:ignore ?></script>
		</div>
	<?php endforeach; ?>
</div>
