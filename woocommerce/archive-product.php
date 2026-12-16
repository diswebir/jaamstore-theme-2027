<?php
/**
 * jaamstore — آرشیو فروشگاه و دسته‌بندی‌های ووکامرس (فاز ۵).
 *
 * مسیر راهنما، عنوان پویا، نوار زیرگروه‌ها، فیلترها (دسکتاپ + شیت موبایل)،
 * مرتب‌سازی، نما، چیپ‌های فیلتر فعال، صفحه‌بندی فارسی و حالت خالی.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\CollectionQuery;
use JaamStore\Storefront\ArchiveView;
use JaamStore\Storefront\HomeBuilder;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header( 'shop' );

do_action( 'woocommerce_before_main_content' );

$term = ( function_exists( 'is_product_category' ) && is_product_category() ) ? get_queried_object() : null;
if ( $term && is_wp_error( $term ) ) {
	$term = null;
}

$q  = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
$cq = ArchiveView::request( $_GET );

$result = CollectionQuery::query( $cq );

// پایهٔ لینک‌سازی: آدرس دستهٔ جاری یا صفحهٔ فروشگاه.
$base = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
if ( $term ) {
	$term_link = get_term_link( $term, 'product_cat' );
	if ( ! is_wp_error( $term_link ) ) {
		$base = $term_link;
	}
}

/**
 * ساخت URL با اعمال تغییرات روی پارامترهای جاری (صفحه همیشه ریست می‌شود).
 *
 * @param array<string, string> $changes تغییرات؛ مقدار خالی = حذف پارامتر.
 */
$href_for = static function ( array $changes ) use ( $base ): string {
	$qs = $_GET; // phpcs:ignore
	unset( $qs['paged'], $qs['page'] );
	foreach ( $changes as $key => $value ) {
		if ( '' === $value || null === $value ) {
			unset( $qs[ $key ] );
		} else {
			$qs[ $key ] = $value;
		}
	}
	$qs = array_filter( $qs, static fn( $v ) => '' !== $v && null !== $v );

	return $base . ( $qs ? '?' . http_build_query( $qs ) : '' );
};

/* ————— مسیر راهنمای پویا ————— */
$crumbs = array();
if ( $term || '' !== $q ) {
	$crumbs[] = array( __( 'فروشگاه', 'jaamstore' ), $base );
} else {
	$crumbs[] = __( 'فروشگاه', 'jaamstore' );
}
if ( $term ) {
	$ancestors = get_ancestors( (int) $term->term_id, 'product_cat', 'taxonomy' );
	foreach ( array_reverse( $ancestors ) as $ancestor_id ) {
		$ancestor = get_term( $ancestor_id, 'product_cat' );
		if ( $ancestor && ! is_wp_error( $ancestor ) ) {
			$crumbs[] = array( $ancestor->name, get_term_link( $ancestor, 'product_cat' ) );
		}
	}
	$crumbs[] = (string) $term->name;
}
if ( '' !== $q ) {
	$crumbs[] = __( 'جستجو', 'jaamstore' );
}
get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => $crumbs ) );

/* ————— سرتیتر + شمارنده ————— */
$count_label = sprintf(
	/* translators: %s: تعداد محصولات */
	__( '%s محصول', 'jaamstore' ),
	\JaamStore\Catalog\Normalizer::fa( number_format( (int) $result['total'], 0, '.', '٬' ) )
);
get_template_part(
	'template-parts/ui/page-head',
	null,
	array(
		'title'   => ArchiveView::title( $q, $term ),
		'actions' => '<span class="count">' . esc_html( $count_label ) . '</span>',
	)
);

/* ————— نوار کپسولی زیرگروه‌ها ————— */
$strip = ArchiveView::strip( $term );
if ( $strip || ! $term ) {
	?>
	<nav class="category-strip" aria-label="<?php esc_attr_e( 'زیرگروه‌ها', 'jaamstore' ); ?>">
		<?php foreach ( $strip as $item ) : ?>
			<a href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $item['active'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item['name'] ); ?></a>
		<?php endforeach; ?>
		<?php if ( ! $term ) : ?>
			<a href="<?php echo esc_url( HomeBuilder::url( '/categories' ) ); ?>">
				<?php esc_html_e( 'همه دسته‌بندی‌ها', 'jaamstore' ); ?>
				<?php echo Icons::get( 'ChevronLeft', 15 ); // phpcs:ignore ?>
			</a>
		<?php endif; ?>
	</nav>
	<?php
}

$chips     = ArchiveView::chips( $cq );
$has_active = ArchiveView::has_active( $cq, $q );
$chip_count = count( $chips ) + ( '' !== $q ? 1 : 0 );
$sort_key   = (string) ( $cq['sort'] ?? 'default' );
$is_list    = 'list' === ( $cq['view'] ?? '' );
?>
<div class="listing-layout">
	<aside class="filter-side">
		<?php
		get_template_part(
			'template-parts/catalog/filter-form',
			null,
			array(
				'action' => $base,
				'args'   => $cq,
				'q'      => $q,
				'result' => $result,
				'mobile' => false,
			)
		);
		?>
	</aside>

	<?php
	ob_start();
	get_template_part(
		'template-parts/catalog/filter-form',
		null,
		array(
			'action' => $base,
			'args'   => $cq,
			'q'      => $q,
			'result' => $result,
			'mobile' => true,
		)
	);
	$filter_sheet_content = ob_get_clean();
	get_template_part(
		'template-parts/ui/modal',
		null,
		array(
			'id'      => 'jaam-filter-sheet',
			'class'   => 'filter-sheet',
			'title'   => __( 'فیلتر محصولات', 'jaamstore' ),
			'content' => $filter_sheet_content,
		)
	);
	?>

	<div class="listing-main">
		<div class="results-toolbar">
			<button type="button" class="filter-toggle" data-modal-open="jaam-filter-sheet">
				<?php echo Icons::get( 'SlidersHorizontal', 18 ); // phpcs:ignore ?>
				<?php esc_html_e( 'فیلترها', 'jaamstore' ); ?>
				<?php echo $chip_count ? esc_html( \JaamStore\Catalog\Normalizer::fa( (string) $chip_count ) ) : ''; ?>
			</button>

			<div class="sort-choices">
				<span>
					<?php echo Icons::get( 'ArrowUpDown', 18 ); // phpcs:ignore ?>
					<?php esc_html_e( 'مرتب‌سازی:', 'jaamstore' ); ?>
				</span>
				<?php foreach ( ArchiveView::sort_options() as $option ) : ?>
					<a href="<?php echo esc_url( $href_for( array( 'sort' => $option['key'] ) ) ); ?>" aria-pressed="<?php echo $sort_key === $option['key'] ? 'true' : 'false'; ?>">
						<?php echo esc_html( $option['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</div>

			<form class="mobile-sort" method="get" action="<?php echo esc_url( $base ); ?>">
				<?php echo Icons::get( 'ArrowUpDown', 16 ); // phpcs:ignore ?>
				<select aria-label="<?php esc_attr_e( 'مرتب‌سازی', 'jaamstore' ); ?>" name="sort" data-auto-submit>
					<?php foreach ( ArchiveView::sort_options() as $option ) : ?>
						<option value="<?php echo esc_attr( $option['key'] ); ?>"<?php selected( $sort_key, $option['key'] ); ?>><?php echo esc_html( $option['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php foreach ( ArchiveView::preserved_params( $cq ) as $name => $value ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
				<?php endforeach; ?>
				<noscript><button type="submit" class="button outline"><?php esc_html_e( 'اعمال', 'jaamstore' ); ?></button></noscript>
			</form>

			<div class="view-modes">
				<a class="icon-button" href="<?php echo esc_url( $href_for( array( 'view' => '' ) ) ); ?>" aria-label="<?php esc_attr_e( 'نمای شبکه‌ای', 'jaamstore' ); ?>" aria-pressed="<?php echo $is_list ? 'false' : 'true'; ?>">
					<?php echo Icons::get( 'Grid2X2', 19 ); // phpcs:ignore ?>
				</a>
				<a class="icon-button" href="<?php echo esc_url( $href_for( array( 'view' => 'list' ) ) ); ?>" aria-label="<?php esc_attr_e( 'نمای فهرستی', 'jaamstore' ); ?>" aria-pressed="<?php echo $is_list ? 'true' : 'false'; ?>">
					<?php echo Icons::get( 'List', 21 ); // phpcs:ignore ?>
				</a>
			</div>
		</div>

		<?php if ( $has_active ) : ?>
			<div class="applied-filters">
				<?php if ( '' !== $q ) : ?>
					<a class="chip" href="<?php echo esc_url( $href_for( array( 'q' => '' ) ) ); ?>">
						<?php echo esc_html( 'جستجو: ' . $q ); ?>
						<?php echo Icons::get( 'X', 15 ); // phpcs:ignore ?>
					</a>
				<?php endif; ?>
				<?php foreach ( $chips as $chip ) : ?>
					<a class="chip" href="<?php echo esc_url( $href_for( array( $chip['key'] => '' ) ) ); ?>">
						<?php echo esc_html( $chip['label'] ); ?>
						<?php echo Icons::get( 'X', 15 ); // phpcs:ignore ?>
					</a>
				<?php endforeach; ?>
				<a href="<?php echo esc_url( $base ); ?>">
					<?php echo Icons::get( 'RefreshCcw', 14 ); // phpcs:ignore ?>
					<?php esc_html_e( 'حذف همه', 'jaamstore' ); ?>
				</a>
			</div>
		<?php endif; ?>

		<?php if ( $result['products'] ) : ?>
			<div class="product-grid shop-product-grid<?php echo $is_list ? ' as-list' : ''; ?>">
				<?php foreach ( $result['products'] as $product ) : ?>
					<?php get_template_part( 'template-parts/catalog/product-card', null, array( 'product' => $product ) ); ?>
				<?php endforeach; ?>
			</div>

			<?php if ( (int) $result['pages'] > 1 ) : ?>
				<nav class="pages-links" aria-label="<?php esc_attr_e( 'صفحه‌بندی', 'jaamstore' ); ?>">
					<?php if ( (int) $result['page'] > 1 ) : ?>
						<a aria-label="<?php esc_attr_e( 'صفحه قبل', 'jaamstore' ); ?>" href="<?php echo esc_url( $href_for( array( 'paged' => (string) ( (int) $result['page'] - 1 ) ) ) ); ?>">
							<?php echo Icons::get( 'ChevronRight', 20 ); // phpcs:ignore ?>
						</a>
					<?php endif; ?>
					<?php foreach ( ArchiveView::pager( (int) $result['page'], (int) $result['pages'] ) as $piece ) : ?>
						<?php if ( 'gap' === $piece['type'] ) : ?>
							<span>…</span>
						<?php else : ?>
							<a href="<?php echo esc_url( $href_for( array( 'paged' => (string) $piece['n'] ) ) ); ?>"<?php echo (int) $result['page'] === (int) $piece['n'] ? ' aria-current="page"' : ''; ?>>
								<?php echo esc_html( \JaamStore\Catalog\Normalizer::fa( (string) $piece['n'] ) ); ?>
							</a>
						<?php endif; ?>
					<?php endforeach; ?>
					<?php if ( (int) $result['page'] < (int) $result['pages'] ) : ?>
						<a aria-label="<?php esc_attr_e( 'صفحه بعد', 'jaamstore' ); ?>" href="<?php echo esc_url( $href_for( array( 'paged' => (string) ( (int) $result['page'] + 1 ) ) ) ); ?>">
							<?php echo Icons::get( 'ChevronLeft', 20 ); // phpcs:ignore ?>
						</a>
					<?php endif; ?>
				</nav>
			<?php endif; ?>

			<?php
			$note = HomeBuilder::note();
			if ( '' === $q && $note['on'] && '' !== trim( $note['text'] ) ) :
				?>
				<p class="catalog-note"><?php echo esc_html( $note['text'] ); ?></p>
			<?php endif; ?>
		<?php else : ?>
			<?php
			if ( $has_active ) {
				get_template_part(
					'template-parts/ui/empty-state',
					null,
					array(
						'icon'   => 'SearchX',
						'title'  => __( 'نتیجه‌ای پیدا نشد', 'jaamstore' ),
						'text'   => __( 'عبارت جستجو را کوتاه‌تر کنید یا یکی از فیلترها را بردارید.', 'jaamstore' ),
						'href'   => $base,
						'action' => __( 'پاک کردن جستجو و فیلترها', 'jaamstore' ),
					)
				);
			} else {
				get_template_part(
					'template-parts/ui/empty-state',
					null,
					array(
						'icon'   => 'SearchX',
						'title'  => __( 'در این دسته هنوز محصولی نیست', 'jaamstore' ),
						'text'   => __( 'می‌توانید محصولات گروه‌های دیگر را بررسی کنید.', 'jaamstore' ),
						'href'   => HomeBuilder::url( '/categories' ),
						'action' => __( 'همه دسته‌بندی‌ها', 'jaamstore' ),
					)
				);
			}
			?>
		<?php endif; ?>

		<?php if ( $term && ! empty( $term->description ) && '' === $q ) : ?>
			<div class="archive-description">
				<?php echo wp_kses_post( $term->description ); ?>
			</div>
		<?php endif; ?>
	</div>
</div>

<?php
do_action( 'woocommerce_after_main_content' );
do_action( 'woocommerce_after_shop_loop' );

get_footer( 'shop' );
