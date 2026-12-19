<?php
/**
 * کارت محصول واحد (ProductCard رفرنس — product-card.tsx).
 *
 * $args:
 *  - product: DTO محصول از ProductAdapter::to_dto (الزامی)
 *  - eager: true برای بارگذاری بی‌تنبل تصویر (پیش‌فرض false)
 *
 * دکمه‌های علاقه‌مندی/مقایسه/افزودن به سبد با data-jaam-* نشانه‌گذاری می‌شوند
 * و موتور واکنش‌گرای فاز ۶ آن‌ها را وصل می‌کند (فاز ۵ رفتار بدون جاوااسکریپت
 * هم معتبر است: لینک‌ها کار می‌کنند و دکمه‌ها aria-pressed=false می‌مانند).
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

$p = isset( $args['product'] ) && is_array( $args['product'] ) ? $args['product'] : array();
if ( ! $p ) {
	return;
}

$eager           = ! empty( $args['eager'] );
$url             = isset( $p['url'] ) ? (string) $p['url'] : '#';
$card_product_id = isset( $p['id'] ) ? (int) $p['id'] : 0;
$name            = isset( $p['name'] ) ? (string) $p['name'] : '';
$short_name      = isset( $p['short_name'] ) && '' !== (string) $p['short_name'] ? (string) $p['short_name'] : $name;
$caption         = isset( $p['caption'] ) ? (string) $p['caption'] : '';
$image           = isset( $p['image'] ) ? (string) $p['image'] : '';
$fallback        = isset( $p['fallback_image'] ) ? (string) $p['fallback_image'] : '';
$can_order       = ! empty( $p['can_order'] );
$in_stock        = ! empty( $p['in_stock'] );
$colors          = isset( $p['colors'] ) && is_array( $p['colors'] ) ? $p['colors'] : array();
?>
<article class="product-card" data-jaam-product-id="<?php echo esc_attr( $card_product_id ); ?>">
	<div class="card-visual">
		<a class="product-image" href="<?php echo esc_url( $url ); ?>">
			<?php if ( '' !== $image ) : ?>
			<img
				width="300" height="300"
				src="<?php echo esc_url( $image ); ?>"
				alt="<?php echo esc_attr( $short_name ); ?>"
				loading="<?php echo $eager ? 'eager' : 'lazy'; ?>"
				<?php if ( '' !== $fallback && $fallback !== $image ) : ?>
				onerror="if(!this.src.endsWith('<?php echo esc_js( addslashes( $fallback ) ); ?>'))this.src='<?php echo esc_js( addslashes( $fallback ) ); ?>';"
				<?php endif; ?>
			>
			<?php endif; ?>
		</a>
		<div class="card-actions">
			<button
				type="button"
				class="icon-button favorite-action"
				data-jaam-favorite="<?php echo esc_attr( $card_product_id ); ?>"
				aria-pressed="false"
				aria-label="<?php esc_attr_e( 'افزودن به علاقه‌مندی‌ها', 'jaamstore' ); ?>"
				title="<?php esc_attr_e( 'افزودن به علاقه‌مندی‌ها', 'jaamstore' ); ?>"
			>
				<?php echo Icons::get( 'heart', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</button>
			<button
				type="button"
				class="icon-button compare-action"
				data-jaam-compare="<?php echo esc_attr( $card_product_id ); ?>"
				aria-pressed="false"
				aria-label="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>"
				title="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>"
			>
				<?php echo Icons::get( 'arrow-right-left', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</button>
		</div>
		<?php if ( $colors ) : ?>
		<div class="swatches">
			<?php
			$shown = 0;
			foreach ( $colors as $color ) {
				if ( $shown >= 4 ) {
					break;
				}
				// ساختار DTO: [hex => [hex, name]].
				$hex   = is_array( $color ) ? (string) ( $color[0] ?? '' ) : (string) $color;
				$cname = is_array( $color ) ? (string) ( $color[1] ?? '' ) : '';
				if ( '' === $hex ) {
					continue;
				}
				?>
			<span style="background-color: <?php echo esc_attr( $hex ); ?>" title="<?php echo esc_attr( $cname ); ?>"></span>
				<?php
				++$shown;
			}
			?>
			<?php if ( count( $colors ) > 4 ) : ?>
			<small dir="ltr">+<?php echo esc_html( Normalizer::fa( (string) ( count( $colors ) - 4 ) ) ); ?></small>
			<?php endif; ?>
		</div>
		<?php endif; ?>
	</div>
	<a href="<?php echo esc_url( $url ); ?>" class="card-data" title="<?php echo esc_attr( Normalizer::fa( $name ) ); ?>">
		<h3><?php echo esc_html( $short_name ); ?></h3>
		<?php if ( '' !== $caption ) : ?>
		<p><?php echo esc_html( $caption ); ?></p>
		<?php endif; ?>
	</a>
	<div class="product-bottom">
		<?php if ( $can_order ) : ?>
		<button
			type="button"
			class="icon-button add-button"
			data-jaam-add-to-cart="<?php echo esc_attr( $card_product_id ); ?>"
			data-product-id="<?php echo esc_attr( $card_product_id ); ?>"
			aria-label="<?php esc_attr_e( 'افزودن به سبد خرید', 'jaamstore' ); ?>"
			title="<?php esc_attr_e( 'افزودن به سبد خرید', 'jaamstore' ); ?>"
		>
			<?php echo Icons::get( 'shopping-cart', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
		<span class="money"><b><?php echo esc_html( Normalizer::format_price( isset( $p['price'] ) ? (float) $p['price'] : 0.0 ) ); ?></b> <small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small></span>
		<?php else : ?>
		<a
			class="icon-button go-detail"
			title="<?php esc_attr_e( 'مشاهده مشخصات', 'jaamstore' ); ?>"
			aria-label="<?php esc_attr_e( 'مشاهده مشخصات', 'jaamstore' ); ?>"
			href="<?php echo esc_url( $url ); ?>"
		>
			<?php echo Icons::get( 'arrow-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</a>
		<span class="inquiry"><?php echo $in_stock ? esc_html__( 'استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ); ?></span>
		<?php endif; ?>
	</div>
</article>
