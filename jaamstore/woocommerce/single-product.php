<?php
/**
 * صفحه تک‌محصول (فاز ۵ — پلن 04).
 *
 * ProductPage رفرنس (product-detail.tsx): چیدمان سه‌ستونه ویژوال/اطلاعات/باکس
 * خرید، گالری چندتصویری ووکامرس با مودال زوم، تب‌های مشخصات فنی و درباره
 * محصول، و ریل محصولات مشابه. داده محصول از ProductAdapter (DTO فاز ۳).
 *
 * @package JaamStore
 */

use JaamStore\Admin\ThemeOptions\OptionsStorage;
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\Catalog\ProductAdapter;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

get_header();

$product = function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null;
if ( ! $product ) {
	get_footer();
	return;
}

$dto     = ProductAdapter::to_dto( $product );
$general = OptionsStorage::get_section( 'general' );
$contact = OptionsStorage::get_section( 'contact' );
$orders  = OptionsStorage::get_section( 'orders' );

$shop_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/shop' );
if ( '' === $shop_url ) {
	$shop_url = home_url( '/shop' );
}

$brand     = (string) ( $dto['brand'] ?? '' );
$brand_url = '' !== $brand ? add_query_arg( 'brand', $brand, $shop_url ) : '';
$sku       = (string) ( $dto['sku'] ?? '' );
if ( '' === $sku ) {
	$sku = (string) $product->get_id();
}
$product_title = (string) ( $dto['short_name'] ?? '' );
if ( '' === $product_title ) {
	$product_title = (string) $dto['name'];
}
$caption           = (string) ( $dto['caption'] ?? '' );
$can_order         = ! empty( $dto['can_order'] );
$in_stock          = ! empty( $dto['in_stock'] );
$image_is_original = ! empty( $dto['image_is_original'] );

$phone_raw   = (string) ( $contact['phone'] ?? '' );
$tel_href    = MegaMenuResolver::tel_href( $phone_raw );
$phone_label = MegaMenuResolver::phone_label( $phone_raw );

// گالری: تصویر اصلی + بندانگشتی‌های گالری ووکامرس (اگر بیش از یکی باشد).
$main_image     = (string) ( $dto['image'] ?? '' );
$fallback_image = (string) ( $dto['fallback_image'] ?? '' );
$gallery        = array();
if ( method_exists( $product, 'get_gallery_image_ids' ) ) {
	foreach ( (array) $product->get_gallery_image_ids() as $attachment_id ) {
		$full  = function_exists( 'wp_get_attachment_image_url' ) ? wp_get_attachment_image_url( (int) $attachment_id, 'large' ) : '';
		$thumb = function_exists( 'wp_get_attachment_image_url' ) ? wp_get_attachment_image_url( (int) $attachment_id, 'thumbnail' ) : '';
		if ( $full ) {
			$gallery[] = array(
				'full'  => (string) $full,
				'thumb' => (string) ( $thumb ? $thumb : $full ),
			);
		}
	}
}
$all_images = array();
if ( '' !== $main_image ) {
	$all_images[] = array(
		'full'  => $main_image,
		'thumb' => $main_image,
	);
}
foreach ( $gallery as $item ) {
	if ( $item['full'] !== $main_image ) {
		$all_images[] = $item;
	}
}

// ویژگی‌های کلیدی (حداکثر ۶ ردیف پر از details_summary).
$summary = array();
foreach ( (array) ( $dto['details'] ?? array() ) as $row ) {
	if ( is_array( $row ) && isset( $row[0], $row[1] ) && '' !== trim( (string) $row[1] ) ) {
		$summary[] = array( (string) $row[0], (string) $row[1] );
	}
}
$summary = array_slice( $summary, 0, 6 );

// گروه‌های مشخصات و مشخصات خام برای تب‌ها.
$groups   = isset( $dto['groups'] ) && is_array( $dto['groups'] ) ? $dto['groups'] : array();
$specs    = isset( $dto['specs'] ) && is_array( $dto['specs'] ) ? $dto['specs'] : array();
$warranty = (string) ( $dto['warranty'] ?? '' );
if ( '' === $warranty && isset( $specs['گارانتی'] ) ) {
	$warranty = (string) $specs['گارانتی'];
}
$in_box = (string) ( $dto['in_box'] ?? '' );
if ( '' === $in_box && isset( $specs['اقلام همراه'] ) ) {
	$in_box = (string) $specs['اقلام همراه'];
}

// رنگ‌ها: [hex => [hex, name]].
$colors = isset( $dto['colors'] ) && is_array( $dto['colors'] ) ? $dto['colors'] : array();

// محصولات مشابه: خانواده دسته (دسته مادر یا خود دسته) عین relatedProducts
// رفرنس؛ پالایش/مرتب‌سازی/حذف تکراری تصویر در ProductAdapter::related_from.
$related     = array();
$primary_cat = (string) ( $dto['category'] ?? '' );
if ( '' !== $primary_cat ) {
	$family_param = $primary_cat;
	if ( ! empty( $dto['primary_category_id'] ) && function_exists( 'get_term' ) ) {
		$cat_term_obj = get_term( (int) $dto['primary_category_id'], 'product_cat' );
		if ( $cat_term_obj && ! is_wp_error( $cat_term_obj ) && ! empty( $cat_term_obj->parent ) ) {
			$family_param = (string) (int) $cat_term_obj->parent;
		}
	}
	$related_result = CollectionQuery::query(
		array(
			'category' => $family_param,
			'limit'    => 40,
		)
	);
	$related        = ProductAdapter::related_from(
		isset( $related_result['products'] ) && is_array( $related_result['products'] ) ? $related_result['products'] : array(),
		$dto
	);
}
$related_url = '';
if ( ! empty( $dto['primary_category_id'] ) ) {
	$cat_term = function_exists( 'get_term' ) ? get_term( (int) $dto['primary_category_id'], 'product_cat' ) : null;
	if ( $cat_term && ! is_wp_error( $cat_term ) ) {
		$cat_link    = get_term_link( $cat_term );
		$related_url = is_string( $cat_link ) ? $cat_link : $shop_url;
	}
}
if ( '' === $related_url ) {
	$related_url = $shop_url;
}

// مسیر راهنما: فروشگاه ← دسته اصلی ← نام کوتاه محصول (عین رفرنس).
$crumbs = array( array( __( 'فروشگاه', 'jaamstore' ), $shop_url ) );
if ( ! empty( $dto['primary_category_id'] ) ) {
	$cat_term = function_exists( 'get_term' ) ? get_term( (int) $dto['primary_category_id'], 'product_cat' ) : null;
	if ( $cat_term && ! is_wp_error( $cat_term ) ) {
		$cat_link = get_term_link( $cat_term );
		$crumbs[] = is_string( $cat_link ) ? array( (string) $cat_term->name, $cat_link ) : (string) $cat_term->name;
	}
}
$crumbs[] = $product_title;

$compare_page = function_exists( 'get_page_by_path' ) ? get_page_by_path( 'compare' ) : null;
$compare_url  = $compare_page ? (string) get_permalink( $compare_page ) : home_url( '/compare' );

$buy_box_note = trim( (string) ( $orders['buy_box_note'] ?? '' ) );
?>
<main id="main-content">
	<div class="wrap inner-page product-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => $crumbs,
				'auto'  => false,
			)
		);
		?>

		<div class="detail-layout">
			<div class="detail-visual">
				<div class="detail-controls">
					<button
						type="button"
						class="icon-button favorite-action"
						data-jaam-favorite="<?php echo esc_attr( $product->get_id() ); ?>"
						aria-pressed="false"
						aria-label="<?php esc_attr_e( 'افزودن به علاقه‌مندی‌ها', 'jaamstore' ); ?>"
						title="<?php esc_attr_e( 'افزودن به علاقه‌مندی‌ها', 'jaamstore' ); ?>"
					>
						<?php echo Icons::get( 'heart', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</button>
					<button
						type="button"
						class="icon-button compare-action"
						data-jaam-compare="<?php echo esc_attr( $product->get_id() ); ?>"
						aria-pressed="false"
						aria-label="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>"
						title="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>"
					>
						<?php echo Icons::get( 'arrow-right-left', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</button>
				</div>

				<button
					type="button"
					class="detail-zoom"
					data-jaam-open-viewer
					aria-label="<?php esc_attr_e( 'بزرگ‌نمایی تصویر محصول', 'jaamstore' ); ?>"
				>
					<?php if ( $all_images ) : ?>
					<img
						data-jaam-main-image
						src="<?php echo esc_url( $all_images[0]['full'] ); ?>"
						alt="<?php echo esc_attr( $product_title ); ?>"
						fetchpriority="high"
						<?php if ( '' !== $fallback_image && $fallback_image !== $all_images[0]['full'] ) : ?>
						onerror="if(!this.src.endsWith('<?php echo esc_js( addslashes( $fallback_image ) ); ?>'))this.src='<?php echo esc_js( addslashes( $fallback_image ) ); ?>';"
						<?php endif; ?>
					>
					<?php endif; ?>
					<span>
						<?php echo Icons::get( 'expand', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</span>
				</button>

				<?php if ( count( $all_images ) > 1 ) : ?>
				<div class="detail-thumbs">
					<?php foreach ( $all_images as $img_index => $img ) : ?>
					<button
						type="button"
						data-jaam-thumb="<?php echo esc_url( $img['full'] ); ?>"
						data-jaam-alt="<?php echo esc_attr( $product_title ); ?>"
						class="<?php echo 0 === $img_index ? 'active' : ''; ?>"
						aria-pressed="<?php echo 0 === $img_index ? 'true' : 'false'; ?>"
						aria-label="<?php /* translators: %s: مقدار جای‌گذاری‌شده در رشته ترجمه */  echo esc_attr( sprintf( __( 'تصویر %s محصول', 'jaamstore' ), Normalizer::fa( (string) ( $img_index + 1 ) ) ) ); ?>"
					>
						<img src="<?php echo esc_url( $img['thumb'] ); ?>" alt="" loading="lazy">
					</button>
					<?php endforeach; ?>
				</div>
				<?php endif; ?>

				<?php if ( ! $image_is_original ) : ?>
				<small><?php esc_html_e( 'تصویر نمایشی است', 'jaamstore' ); ?></small>
				<?php endif; ?>
			</div>

			<div class="detail-main">
				<div class="detail-brand">
					<?php if ( '' !== $brand ) : ?>
						<?php if ( '' !== $brand_url ) : ?>
					<a href="<?php echo esc_url( $brand_url ); ?>"><?php echo esc_html( $brand ); ?></a>
						<?php else : ?>
					<span><?php echo esc_html( $brand ); ?></span>
						<?php endif; ?>
					<i></i>
					<?php endif; ?>
					<?php
					printf(
						/* translators: %s کد کالا (SKU یا شناسه) */
						esc_html__( 'کد کالا: %s', 'jaamstore' ),
						esc_html( Normalizer::fa( $sku ) )
					);
					?>
				</div>

				<h1><?php echo esc_html( $product_title ); ?></h1>

				<?php if ( '' !== $caption ) : ?>
				<p class="detail-caption"><?php echo esc_html( $caption ); ?></p>
				<?php endif; ?>

				<?php if ( $colors ) : ?>
				<div class="color-options" data-jaam-colors>
					<b><?php esc_html_e( 'رنگ‌بندی', 'jaamstore' ); ?></b>
					<?php
					$color_index = 0;
					foreach ( $colors as $color ) {
						$hex        = is_array( $color ) ? (string) ( $color[0] ?? '' ) : (string) $color;
						$color_name = is_array( $color ) ? (string) ( $color[1] ?? '' ) : '';
						if ( '' === $hex ) {
							continue;
						}
						?>
					<button
						type="button"
						data-jaam-color
						data-jaam-color-name="<?php echo esc_attr( $color_name ); ?>"
						class="<?php echo 0 === $color_index ? 'active' : ''; ?>"
						aria-pressed="<?php echo 0 === $color_index ? 'true' : 'false'; ?>"
					>
						<i style="background-color: <?php echo esc_attr( $hex ); ?>"></i>
						<?php echo esc_html( $color_name ); ?>
					</button>
						<?php
						++$color_index;
					}
					?>
					<small data-jaam-color-name-display></small>
				</div>
				<?php endif; ?>

				<?php if ( $summary ) : ?>
				<h2><?php esc_html_e( 'ویژگی‌های اصلی', 'jaamstore' ); ?></h2>
				<dl class="summary-features">
					<?php foreach ( $summary as $row ) : ?>
					<div>
						<dt><?php echo esc_html( $row[0] ); ?></dt>
						<dd dir="auto"><?php echo esc_html( Normalizer::fa( $row[1] ) ); ?></dd>
					</div>
					<?php endforeach; ?>
				</dl>
				<?php endif; ?>

				<a class="text-action" href="#specs">
					<?php esc_html_e( 'مشاهده مشخصات کامل', 'jaamstore' ); ?>
					<?php echo Icons::get( 'chevron-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</a>
			</div>

			<aside class="buy-box">
				<h2>
					<?php echo Icons::get( 'badge-check', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php
					printf(
						/* translators: %s نام فروشگاه */
						esc_html__( 'فروشگاه %s', 'jaamstore' ),
						esc_html( (string) ( $general['brand_name'] ?? __( 'جم استور', 'jaamstore' ) ) )
					);
					?>
				</h2>

				<div class="seller-line">
					<?php echo Icons::get( 'shield-check', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php esc_html_e( 'ضمانت اصالت کالا', 'jaamstore' ); ?>
				</div>
				<div class="seller-line">
					<?php echo Icons::get( 'truck', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php esc_html_e( 'ارسال به سراسر ایران', 'jaamstore' ); ?>
				</div>
				<?php if ( '' !== $tel_href ) : ?>
				<a class="seller-line" href="<?php echo esc_url( $tel_href ); ?>">
					<?php echo Icons::get( 'phone', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?>
					<b dir="ltr"><?php echo esc_html( $phone_label ); ?></b>
				</a>
				<?php endif; ?>

				<div class="detail-price">
					<?php if ( $can_order ) : ?>
					<span><?php esc_html_e( 'قیمت ثبت‌شده', 'jaamstore' ); ?></span>
					<span class="money"><b data-jaam-price-amount><?php echo esc_html( Normalizer::format_price( (float) ( $dto['price'] ?? 0 ) ) ); ?></b> <small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small></span>
					<?php else : ?>
					<strong><?php echo $in_stock ? esc_html__( 'نیاز به استعلام قیمت', 'jaamstore' ) : esc_html__( 'ناموجود', 'jaamstore' ); ?></strong>
					<?php endif; ?>
				</div>

				<p>
					<?php echo Icons::get( 'info', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php
					if ( '' !== $buy_box_note ) {
						echo esc_html( $buy_box_note );
					} elseif ( $can_order ) {
						esc_html_e( 'قیمت آرشیوی است. قیمت و موجودی نهایی پس از استعلام مشخص می‌شود.', 'jaamstore' );
					} else {
						esc_html_e( 'برای اطلاع از قیمت و موجودی روز با ما تماس بگیرید.', 'jaamstore' );
					}
					?>
				</p>

				<?php if ( $can_order ) : ?>
				<button
					type="button"
					class="button yellow"
					data-jaam-add-to-cart="<?php echo esc_attr( $product->get_id() ); ?>"
					data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
				>
					<?php echo Icons::get( 'shopping-cart', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php esc_html_e( 'افزودن به سبد خرید', 'jaamstore' ); ?>
				</button>
				<?php elseif ( '' !== $tel_href ) : ?>
				<a class="button yellow" href="<?php echo esc_url( $tel_href ); ?>">
					<?php echo Icons::get( 'phone', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php esc_html_e( 'استعلام از فروشگاه', 'jaamstore' ); ?>
				</a>
				<?php endif; ?>

				<button
					type="button"
					class="button outline compare-action"
					data-jaam-compare="<?php echo esc_attr( $product->get_id() ); ?>"
					aria-pressed="false"
					aria-label="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>"
				>
					<?php echo Icons::get( 'arrow-right-left', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php esc_html_e( 'افزودن به مقایسه', 'jaamstore' ); ?>
				</button>
			</aside>
		</div>

		<section class="specs-panel" id="specs" data-jaam-tabs>
			<div class="segmented-tabs">
				<button type="button" data-jaam-tab="specs" aria-pressed="true" class="active">
					<?php esc_html_e( 'مشخصات فنی', 'jaamstore' ); ?>
				</button>
				<button type="button" data-jaam-tab="about" aria-pressed="false">
					<?php esc_html_e( 'درباره محصول', 'jaamstore' ); ?>
				</button>
				<a href="<?php echo esc_url( $compare_url ); ?>">
					<?php esc_html_e( 'صفحه مقایسه', 'jaamstore' ); ?>
					<?php echo Icons::get( 'arrow-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</a>
			</div>

			<div data-jaam-tab-panel="specs">
				<h2>
					<?php
					printf(
						/* translators: %s نام محصول */
						esc_html__( 'مشخصات %s', 'jaamstore' ),
						esc_html( $product_title )
					);
					?>
				</h2>
				<?php if ( ! $groups ) : ?>
				<p><?php esc_html_e( 'هنوز مشخصاتی برای این محصول ثبت نشده است.', 'jaamstore' ); ?></p>
				<?php endif; ?>
				<?php
				foreach ( $groups as $group ) {
					$group_name = is_array( $group ) ? (string) ( $group['name'] ?? '' ) : '';
					$group_keys = is_array( $group ) && isset( $group['keys'] ) && is_array( $group['keys'] ) ? $group['keys'] : array();
					if ( '' === $group_name || ! $group_keys ) {
						continue;
					}
					?>
				<details open class="specs-group">
					<summary>
						<?php echo Icons::get( 'layers', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<?php echo esc_html( $group_name ); ?>
						<?php echo Icons::get( 'chevron-down', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</summary>
					<dl>
						<?php
						foreach ( $group_keys as $spec_key ) {
							if ( ! isset( $specs[ $spec_key ] ) || '' === trim( (string) $specs[ $spec_key ] ) ) {
								continue;
							}
							?>
						<div class="spec-row">
							<dt><?php echo esc_html( (string) $spec_key ); ?></dt>
							<dd><bdi><?php echo esc_html( Normalizer::fa( (string) $specs[ $spec_key ] ) ); ?></bdi></dd>
						</div>
						<?php } ?>
					</dl>
				</details>
				<?php } ?>
			</div>

			<div data-jaam-tab-panel="about" hidden>
				<div class="about-product">
					<h2>
						<?php
						printf(
							/* translators: %s نام محصول */
							esc_html__( 'درباره %s', 'jaamstore' ),
							esc_html( $product_title )
						);
						?>
					</h2>
					<p><?php echo esc_html( Normalizer::fa( (string) ( $dto['name'] ?? '' ) ) ); ?></p>
					<?php if ( '' !== $warranty ) : ?>
					<p>
						<strong><?php esc_html_e( 'گارانتی:', 'jaamstore' ); ?></strong>
						<?php echo esc_html( Normalizer::fa( $warranty ) ); ?>
					</p>
					<?php endif; ?>
					<?php if ( '' !== $in_box ) : ?>
					<p>
						<strong><?php esc_html_e( 'همراه محصول:', 'jaamstore' ); ?></strong>
						<?php echo esc_html( Normalizer::fa( $in_box ) ); ?>
					</p>
					<?php endif; ?>
					<?php
					$content = get_post_field( 'post_content', $product->get_id() );
					if ( is_string( $content ) && '' !== trim( $content ) ) {
						?>
					<div class="article-body">
						<?php echo apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.Security.EscapeOutput -- محتوای مدیر با فیلتر استاندارد وردپرس. ?>
					</div>
					<?php } ?>
				</div>
			</div>
		</section>

		<?php
		if ( $related ) {
			get_template_part(
				'template-parts/catalog/product-rail',
				null,
				array(
					'title'    => __( 'محصولات مشابه', 'jaamstore' ),
					'href'     => $related_url,
					'products' => $related,
				)
			);
		}
		?>
	</div>
</main>

<?php
// مودال زوم تصویر (همان بندانگشتی‌های گالری).
ob_start();
if ( $all_images ) {
	?>
	<img
		data-jaam-modal-image
		src="<?php echo esc_url( $all_images[0]['full'] ); ?>"
		alt="<?php echo esc_attr( $product_title ); ?>"
	>
	<?php if ( count( $all_images ) > 1 ) : ?>
	<div class="detail-thumbs">
		<?php foreach ( $all_images as $img_index => $img ) : ?>
		<button
			type="button"
			data-jaam-thumb="<?php echo esc_url( $img['full'] ); ?>"
			data-jaam-alt="<?php echo esc_attr( $product_title ); ?>"
			class="<?php echo 0 === $img_index ? 'active' : ''; ?>"
			aria-pressed="<?php echo 0 === $img_index ? 'true' : 'false'; ?>"
			aria-label="<?php /* translators: %s: مقدار جای‌گذاری‌شده در رشته ترجمه */  echo esc_attr( sprintf( __( 'تصویر %s محصول', 'jaamstore' ), Normalizer::fa( (string) ( $img_index + 1 ) ) ) ); ?>"
		>
			<img src="<?php echo esc_url( $img['thumb'] ); ?>" alt="" loading="lazy">
		</button>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>
	<?php
}
$viewer_html = (string) ob_get_clean();

get_template_part(
	'template-parts/ui/modal',
	null,
	array(
		'id'           => 'jaam-image-viewer',
		'title'        => $product_title,
		'class'        => 'image-viewer',
		'content_html' => $viewer_html,
	)
);

get_footer();
