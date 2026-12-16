<?php
/**
 * jaamstore — صفحهٔ تک‌محصول سه‌ستونه (فاز ۵).
 *
 * گالری چندتصویری + مدال زوم، شناسنامه و ویژگی‌های کلیدی، باکس خرید،
 * تب‌های مشخصات/درباره و ریل محصولات مشابه.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\Catalog\ProductAdapter;
use JaamStore\Storefront\HomeBuilder;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header( 'shop' );

do_action( 'woocommerce_before_main_content' );

global $product, $post;

if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
	$product = function_exists( 'wc_get_product' ) && $post ? wc_get_product( $post->ID ) : false;
}

if ( ! $product ) {
	get_template_part(
		'template-parts/ui/empty-state',
		null,
		array(
			'icon'   => 'SearchX',
			'title'  => __( 'محصول پیدا نشد', 'jaamstore' ),
			'text'   => __( 'این محصول ممکن است حذف شده باشد.', 'jaamstore' ),
			'href'   => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
			'action' => __( 'رفتن به فروشگاه', 'jaamstore' ),
		)
	);
	do_action( 'woocommerce_after_main_content' );
	get_footer( 'shop' );

	return;
}

$p       = ProductAdapter::adapt( $product );
$id      = (int) $p['id'];
$status  = (string) $p['status'];
$image   = (array) $p['image'];
$gallery = array_values( array_unique( array_filter( array_merge( array( (string) ( $image['url'] ?? '' ) ), (array) $p['gallery'] ) ) ) );
$colors  = is_array( $p['colors'] ?? null ) ? $p['colors'] : array();
$specs   = is_array( $p['specs'] ?? null ) ? $p['specs'] : array();
$groups  = is_array( $p['spec_groups'] ?? null ) ? $p['spec_groups'] : array();
$add_url = add_query_arg( 'add-to-cart', $id, (string) $p['url'] );

$brand = (string) ( $p['brand'] ?? '' );
$sku   = method_exists( $product, 'get_sku' ) ? trim( (string) $product->get_sku() ) : '';
$code  = '' !== $sku ? Normalizer::fa( $sku ) : Normalizer::fa( (string) $id );

$support_mobile = (string) \JaamStore\Admin\ThemeOptions\OptionsSchema::get( 'contact.support_mobile', '' );
$support_label  = (string) \JaamStore\Admin\ThemeOptions\OptionsSchema::get( 'contact.support_label', '' );
$brand_name     = (string) \JaamStore\Admin\ThemeOptions\OptionsSchema::get( 'general.brand_name', '' );
$buy_hint       = (string) \JaamStore\Admin\ThemeOptions\OptionsSchema::get( 'orders.buy_box_hint', '' );
$tel_url        = '' !== preg_replace( '/[^0-9+]/', '', $support_mobile ) ? 'tel:' . preg_replace( '/[^0-9+]/', '', $support_mobile ) : '';

// ویژگی‌های اصلی: اولویت با کلیدهای پرکاربرد موجود، سپس تکمیل از بقیه.
$priority = array( 'حافظه داخلی', 'حافظه رم', 'اندازه نمایشگر', 'نمایشگر', 'صفحه نمایش', 'تراشه', 'پردازنده', 'دوربین اصلی', 'باتری', 'سیستم عامل', 'شبکه ارتباطی', 'وزن' );
$summary  = array();
foreach ( $priority as $key ) {
	if ( isset( $specs[ $key ] ) && '' !== (string) $specs[ $key ] ) {
		$summary[ $key ] = (string) $specs[ $key ];
	}
	if ( count( $summary ) >= 6 ) {
		break;
	}
}
if ( count( $summary ) < 6 ) {
	foreach ( $specs as $key => $value ) {
		if ( isset( $summary[ $key ] ) || '' === (string) $value ) {
			continue;
		}
		$summary[ $key ] = (string) $value;
		if ( count( $summary ) >= 6 ) {
			break;
		}
	}
}

// مسیر راهنما.
$terms = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'all' ) );
$terms = ( is_array( $terms ) && ! is_wp_error( $terms ) ) ? $terms : array();
$crumbs = array( array( __( 'فروشگاه', 'jaamstore' ), function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) ) );
if ( $terms ) {
	$chain   = array();
	$current = $terms[0];
	while ( $current ) {
		array_unshift( $chain, $current );
		$current = ! empty( $current->parent ) ? get_term( (int) $current->parent, 'product_cat' ) : null;
		if ( $current && is_wp_error( $current ) ) {
			$current = null;
		}
	}
	foreach ( $chain as $cat ) {
		$crumbs[] = array( (string) $cat->name, get_term_link( $cat, 'product_cat' ) );
	}
}
$crumbs[] = (string) $p['short_name'];
get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => $crumbs ) );

// محصولات مشابه: هم‌دسته و موجود (تا ۸).
$related = array();
if ( $terms ) {
	$rel = CollectionQuery::query(
		array(
			'category'  => (string) $terms[0]->slug,
			'available' => true,
			'per_page'  => 9,
			'facets'    => false,
		)
	);
	foreach ( $rel['products'] as $item ) {
		if ( (int) $item['id'] !== $id ) {
			$related[] = $item;
		}
		if ( count( $related ) >= 8 ) {
			break;
		}
	}
}
?>
<div class="wrap inner-page product-page">
	<div class="detail-layout">
		<div class="detail-visual">
			<div class="detail-controls">
				<button type="button" class="icon-button favorite-action" data-favorite data-product-id="<?php echo esc_attr( (string) $id ); ?>" aria-label="<?php esc_attr_e( 'افزودن به علاقه‌مندی‌ها', 'jaamstore' ); ?>" aria-pressed="false">
					<?php echo Icons::get( 'Heart', 20 ); // phpcs:ignore ?>
				</button>
				<button type="button" class="icon-button compare-action" data-compare data-product-id="<?php echo esc_attr( (string) $id ); ?>" aria-label="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>" aria-pressed="false">
					<?php echo Icons::get( 'ArrowRightLeft', 19 ); // phpcs:ignore ?>
				</button>
			</div>
			<button type="button" class="detail-zoom" data-modal-open="jaam-image-viewer" aria-label="<?php esc_attr_e( 'بزرگ‌نمایی تصویر محصول', 'jaamstore' ); ?>">
				<img src="<?php echo esc_url( (string) ( $image['url'] ?? '' ) ); ?>" alt="<?php echo esc_attr( (string) $p['short_name'] ); ?>" width="600" height="600" fetchpriority="high">
				<span><?php echo Icons::get( 'Expand', 18 ); // phpcs:ignore ?></span>
			</button>
			<?php if ( empty( $image['original'] ) ) : ?>
				<small class="visual-note"><?php esc_html_e( 'تصویر نمایشی است', 'jaamstore' ); ?></small>
			<?php endif; ?>
			<?php if ( count( $gallery ) > 1 ) : ?>
				<div class="detail-thumbs" data-gallery="main">
					<?php foreach ( $gallery as $i => $src ) : ?>
						<button type="button" class="<?php echo 0 === $i ? 'is-active' : ''; ?>" data-gallery-src="<?php echo esc_url( $src ); ?>" aria-label="<?php echo esc_attr( 'تصویر ' . Normalizer::fa( $i + 1 ) ); ?>">
							<img src="<?php echo esc_url( $src ); ?>" alt="" loading="lazy">
						</button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>

		<?php
		$viewer_content = '<img class="viewer-main" src="' . esc_url( (string) ( $image['url'] ?? '' ) ) . '" alt="' . esc_attr( (string) $p['short_name'] ) . '" data-viewer-main>';
		if ( count( $gallery ) > 1 ) {
			$viewer_content .= '<div class="detail-thumbs" data-gallery="modal">';
			foreach ( $gallery as $i => $src ) {
				$viewer_content .= '<button type="button" class="' . ( 0 === $i ? 'is-active' : '' ) . '" data-gallery-src="' . esc_url( $src ) . '"><img src="' . esc_url( $src ) . '" alt="" loading="lazy"></button>';
			}
			$viewer_content .= '</div>';
		}
		get_template_part(
			'template-parts/ui/modal',
			null,
			array(
				'id'      => 'jaam-image-viewer',
				'class'   => 'image-viewer',
				'title'   => (string) $p['short_name'],
				'content' => $viewer_content,
			)
		);
		?>

		<div class="detail-main">
			<div class="detail-brand">
				<?php if ( '' !== $brand ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'brand', rawurlencode( $brand ), function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) ) ); ?>"><?php echo esc_html( $brand ); ?></a>
					<i></i>
				<?php endif; ?>
				<?php echo esc_html( 'کد کالا: ' . $code ); ?>
			</div>
			<h1><?php echo esc_html( (string) $p['short_name'] ); ?></h1>
			<?php if ( ! empty( $p['caption'] ) ) : ?>
				<p class="detail-caption"><?php echo esc_html( (string) $p['caption'] ); ?></p>
			<?php endif; ?>

			<?php if ( $colors ) : ?>
				<div class="color-options">
					<b><?php esc_html_e( 'رنگ‌بندی', 'jaamstore' ); ?></b>
					<?php foreach ( $colors as $color ) : ?>
						<?php
						$hex  = is_array( $color ) ? (string) ( $color[0] ?? '' ) : (string) $color;
						$name = is_array( $color ) ? (string) ( $color[1] ?? '' ) : '';
						if ( '' === $hex ) {
							continue;
						}
						?>
						<span>
							<i style="background:<?php echo esc_attr( $hex ); ?>"></i>
							<?php echo esc_html( $name ); ?>
						</span>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( $summary ) : ?>
				<h2><?php esc_html_e( 'ویژگی‌های اصلی', 'jaamstore' ); ?></h2>
				<dl class="summary-features">
					<?php foreach ( $summary as $key => $value ) : ?>
						<div>
							<dt><?php echo esc_html( $key ); ?></dt>
							<dd dir="auto"><?php echo esc_html( Normalizer::fa( $value ) ); ?></dd>
						</div>
					<?php endforeach; ?>
				</dl>
				<a class="text-action" href="#specs">
					<?php esc_html_e( 'مشاهده مشخصات کامل', 'jaamstore' ); ?>
					<?php echo Icons::get( 'ChevronLeft', 16 ); // phpcs:ignore ?>
				</a>
			<?php endif; ?>
		</div>

		<aside class="buy-box">
			<h2>
				<?php echo Icons::get( 'BadgeCheck', 22 ); // phpcs:ignore ?>
				<?php echo esc_html( '' !== $brand_name ? sprintf( __( 'فروشگاه %s', 'jaamstore' ), $brand_name ) : __( 'فروشگاه', 'jaamstore' ) ); ?>
			</h2>
			<div class="seller-line">
				<?php echo Icons::get( 'ShieldCheck', 19 ); // phpcs:ignore ?>
				<?php esc_html_e( 'ضمانت اصالت کالا', 'jaamstore' ); ?>
			</div>
			<div class="seller-line">
				<?php echo Icons::get( 'Truck', 19 ); // phpcs:ignore ?>
				<?php esc_html_e( 'ارسال به سراسر ایران', 'jaamstore' ); ?>
			</div>
			<?php if ( $tel_url ) : ?>
				<a class="seller-line" href="<?php echo esc_url( $tel_url ); ?>">
					<?php echo Icons::get( 'Phone', 18 ); // phpcs:ignore ?>
					<?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?>
					<?php if ( '' !== $support_label ) : ?>
						<b dir="ltr"><?php echo esc_html( $support_label ); ?></b>
					<?php endif; ?>
				</a>
			<?php endif; ?>

			<div class="detail-price">
				<?php if ( 'buy' === $status ) : ?>
					<span><?php esc_html_e( 'قیمت ثبت‌شده', 'jaamstore' ); ?></span>
					<?php if ( ! empty( $p['on_sale'] ) && (float) $p['regular'] > (float) $p['price'] ) : ?>
						<del class="was-price">
							<?php get_template_part( 'template-parts/ui/money', null, array( 'amount' => (float) $p['regular'] ) ); ?>
						</del>
					<?php endif; ?>
					<?php get_template_part( 'template-parts/ui/money', null, array( 'amount' => (float) $p['price'] ) ); ?>
				<?php elseif ( 'inquiry' === $status ) : ?>
					<strong><?php esc_html_e( 'نیاز به استعلام قیمت', 'jaamstore' ); ?></strong>
				<?php else : ?>
					<strong><?php esc_html_e( 'ناموجود', 'jaamstore' ); ?></strong>
				<?php endif; ?>
			</div>

			<?php if ( '' !== trim( $buy_hint ) ) : ?>
				<p class="buy-hint">
					<?php echo Icons::get( 'Info', 16 ); // phpcs:ignore ?>
					<?php echo wp_kses_post( $buy_hint ); ?>
				</p>
			<?php endif; ?>

			<?php if ( 'buy' === $status ) : ?>
				<a class="button yellow" href="<?php echo esc_url( $add_url ); ?>" data-add-cart data-product-id="<?php echo esc_attr( (string) $id ); ?>">
					<?php echo Icons::get( 'ShoppingCart', 19 ); // phpcs:ignore ?>
					<?php esc_html_e( 'افزودن به سبد خرید', 'jaamstore' ); ?>
				</a>
			<?php elseif ( $tel_url ) : ?>
				<a class="button yellow" href="<?php echo esc_url( $tel_url ); ?>">
					<?php echo Icons::get( 'Phone', 19 ); // phpcs:ignore ?>
					<?php esc_html_e( 'استعلام از فروشگاه', 'jaamstore' ); ?>
				</a>
			<?php endif; ?>
			<button type="button" class="button outline compare-action" data-compare data-product-id="<?php echo esc_attr( (string) $id ); ?>" aria-pressed="false">
				<?php echo Icons::get( 'ArrowRightLeft', 19 ); // phpcs:ignore ?>
				<?php esc_html_e( 'افزودن به مقایسه', 'jaamstore' ); ?>
			</button>
		</aside>
	</div>

	<section class="specs-panel" id="specs">
		<div class="segmented-tabs">
			<button type="button" data-tab="specs" aria-pressed="true"><?php esc_html_e( 'مشخصات فنی', 'jaamstore' ); ?></button>
			<button type="button" data-tab="about" aria-pressed="false"><?php esc_html_e( 'درباره محصول', 'jaamstore' ); ?></button>
			<a href="<?php echo esc_url( HomeBuilder::url( '/compare' ) ); ?>">
				<?php esc_html_e( 'صفحه مقایسه', 'jaamstore' ); ?>
				<?php echo Icons::get( 'ArrowLeft', 16 ); // phpcs:ignore ?>
			</a>
		</div>

		<div data-tabpanel="specs">
			<h2><?php echo esc_html( sprintf( __( 'مشخصات %s', 'jaamstore' ), (string) $p['short_name'] ) ); ?></h2>
			<?php if ( ! $groups ) : ?>
				<p><?php esc_html_e( 'هنوز مشخصاتی برای این محصول ثبت نشده است.', 'jaamstore' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $groups as $group ) : ?>
				<details open class="specs-group">
					<summary>
						<?php echo Icons::get( 'Layers', 18 ); // phpcs:ignore ?>
						<?php echo esc_html( (string) ( $group['name'] ?? '' ) ); ?>
						<?php echo Icons::get( 'ChevronDown', 18 ); // phpcs:ignore ?>
					</summary>
					<dl>
						<?php foreach ( (array) ( $group['rows'] ?? array() ) as $row ) : ?>
							<div class="spec-row">
								<dt><?php echo esc_html( (string) ( is_array( $row ) ? ( $row[0] ?? '' ) : '' ) ); ?></dt>
								<dd><bdi><?php echo esc_html( Normalizer::fa( (string) ( is_array( $row ) ? ( $row[1] ?? '' ) : '' ) ) ); ?></bdi></dd>
							</div>
						<?php endforeach; ?>
					</dl>
				</details>
			<?php endforeach; ?>
		</div>

		<div data-tabpanel="about">
			<div class="about-product">
				<h2><?php echo esc_html( sprintf( __( 'درباره %s', 'jaamstore' ), (string) $p['short_name'] ) ); ?></h2>
				<?php if ( $post && trim( (string) ( $post->post_content ?? '' ) ) ) : ?>
					<div class="about-content">
						<?php the_content(); ?>
					</div>
				<?php endif; ?>
				<?php
				$warranty = trim( (string) get_post_meta( $id, '_jaam_warranty', true ) );
				$in_box   = trim( (string) get_post_meta( $id, '_jaam_in_box', true ) );
				if ( '' !== $warranty ) :
					?>
					<p><strong><?php esc_html_e( 'گارانتی:', 'jaamstore' ); ?></strong> <?php echo esc_html( Normalizer::fa( $warranty ) ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $in_box ) : ?>
					<p><strong><?php esc_html_e( 'همراه محصول:', 'jaamstore' ); ?></strong> <?php echo esc_html( Normalizer::fa( $in_box ) ); ?></p>
				<?php endif; ?>
				<?php if ( ! $warranty && ! $in_box && ! trim( (string) ( $post->post_content ?? '' ) ) ) : ?>
					<p><?php esc_html_e( 'توضیحاتی برای این محصول ثبت نشده است.', 'jaamstore' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
	</section>

	<?php if ( $related ) : ?>
		<?php
		get_template_part(
			'template-parts/home/product-rail',
			null,
			array(
				'rail' => array(
					'title'    => __( 'محصولات مشابه', 'jaamstore' ),
					'icon'     => '',
					'url'      => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
					'label'    => __( 'مشاهده همه', 'jaamstore' ),
					'products' => $related,
				),
			)
		);
		?>
	<?php endif; ?>
</div>

<?php
do_action( 'woocommerce_after_main_content' );

get_footer( 'shop' );
