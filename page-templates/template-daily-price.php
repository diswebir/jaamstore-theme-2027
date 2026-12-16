<?php
/**
 * Template Name: لیست قیمت روز
 *
 * jaamstore — صفحهٔ جدول لیست قیمت روز (متصل به تب ۵ پنل کلاسیک).
 *
 * @package JaamStore
 */

use JaamStore\Catalog\CollectionQuery;
use JaamStore\Storefront\ArchiveView;
use JaamStore\Storefront\DailyPrice;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$cq     = DailyPrice::request( $_GET );
$result = CollectionQuery::query( $cq );
$banner = DailyPrice::banner();
$phone  = DailyPrice::phone();

$base   = get_permalink() ?: home_url( '/' );
$q      = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
$brands = (array) ( $result['brands'] ?? array() );

/**
 * ساخت URL لیست قیمت با اعمال تغییرات (ریست صفحه).
 *
 * @param array<string, string> $changes تغییرات؛ مقدار خالی = حذف.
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

$sort_key = (string) ( $cq['sort'] ?? 'default' );
$has_q    = '' !== $q || ! empty( $cq['brand'] );
?>
<div class="wrap inner-page catalog-page daily-page">
	<?php get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => array( __( 'لیست قیمت', 'jaamstore' ) ) ) ); ?>

	<?php
	get_template_part(
		'template-parts/ui/page-head',
		null,
		array(
			'title'   => get_the_title() ?: __( 'لیست قیمت', 'jaamstore' ),
			'actions' => $phone['url']
				? '<a class="button outline" href="' . esc_url( $phone['url'] ) . '">' . esc_html__( 'استعلام تلفنی', 'jaamstore' ) . Icons::get( 'ArrowLeft', 17 ) . '</a>'
				: '',
		)
	);
	?>

	<?php if ( $banner['on'] ) : ?>
		<div class="daily-banner">
			<div>
				<?php echo Icons::get( 'Info', 20 ); // phpcs:ignore ?>
				<p><?php echo esc_html( $banner['text'] ); ?></p>
			</div>
		</div>
	<?php endif; ?>

	<div class="listing-layout daily">
		<div class="listing-main">
			<div class="results-toolbar">
				<form class="input-search" method="get" action="<?php echo esc_url( $base ); ?>">
					<button aria-label="<?php esc_attr_e( 'جستجو در قیمت‌ها', 'jaamstore' ); ?>" type="submit">
						<?php echo Icons::get( 'Search', 19 ); // phpcs:ignore ?>
					</button>
					<input type="search" name="q" aria-label="<?php esc_attr_e( 'نام مدل', 'jaamstore' ); ?>" placeholder="<?php esc_attr_e( 'جستجوی مدل گوشی', 'jaamstore' ); ?>" value="<?php echo esc_attr( $q ); ?>">
					<?php if ( ! empty( $cq['brand'] ) ) : ?>
						<input type="hidden" name="brand" value="<?php echo esc_attr( (string) $cq['brand'] ); ?>">
					<?php endif; ?>
					<?php if ( 'default' !== $sort_key ) : ?>
						<input type="hidden" name="sort" value="<?php echo esc_attr( $sort_key ); ?>">
					<?php endif; ?>
				</form>

				<form method="get" action="<?php echo esc_url( $base ); ?>" data-daily-brand>
					<select class="daily-brand" aria-label="<?php esc_attr_e( 'انتخاب برند', 'jaamstore' ); ?>" name="brand" data-auto-submit>
						<option value=""><?php esc_html_e( 'همه برندها', 'jaamstore' ); ?></option>
						<?php foreach ( $brands as $brand ) : ?>
							<option value="<?php echo esc_attr( $brand ); ?>"<?php selected( (string) ( $cq['brand'] ?? '' ), $brand ); ?>><?php echo esc_html( $brand ); ?></option>
						<?php endforeach; ?>
						<?php if ( ! empty( $cq['brand'] ) && ! in_array( (string) $cq['brand'], $brands, true ) ) : ?>
							<option value="<?php echo esc_attr( (string) $cq['brand'] ); ?>" selected><?php echo esc_html( (string) $cq['brand'] ); ?></option>
						<?php endif; ?>
					</select>
					<?php if ( '' !== $q ) : ?>
						<input type="hidden" name="q" value="<?php echo esc_attr( $q ); ?>">
					<?php endif; ?>
					<?php if ( 'default' !== $sort_key ) : ?>
						<input type="hidden" name="sort" value="<?php echo esc_attr( $sort_key ); ?>">
					<?php endif; ?>
				</form>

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
					<?php if ( '' !== $q ) : ?>
						<input type="hidden" name="q" value="<?php echo esc_attr( $q ); ?>">
					<?php endif; ?>
					<?php if ( ! empty( $cq['brand'] ) ) : ?>
						<input type="hidden" name="brand" value="<?php echo esc_attr( (string) $cq['brand'] ); ?>">
					<?php endif; ?>
					<noscript><button type="submit" class="button outline"><?php esc_html_e( 'اعمال', 'jaamstore' ); ?></button></noscript>
				</form>
			</div>

			<?php if ( $result['products'] ) : ?>
				<?php get_template_part( 'template-parts/catalog/daily-table', null, array( 'products' => $result['products'] ) ); ?>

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
			<?php else : ?>
				<?php
				get_template_part(
					'template-parts/ui/empty-state',
					null,
					array(
						'icon'   => 'SearchX',
						'title'  => $has_q ? __( 'نتیجه‌ای پیدا نشد', 'jaamstore' ) : __( 'هنوز محصولی در لیست قیمت نیست', 'jaamstore' ),
						'text'   => $has_q
							? __( 'عبارت جستجو را کوتاه‌تر کنید یا برند دیگری را انتخاب کنید.', 'jaamstore' )
							: __( 'پس از ثبت محصولات قیمت‌دار، این جدول به‌صورت خودکار پر می‌شود.', 'jaamstore' ),
						'href'   => $has_q ? $base : ( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) ),
						'action' => $has_q ? __( 'پاک کردن جستجو', 'jaamstore' ) : __( 'رفتن به فروشگاه', 'jaamstore' ),
					)
				);
				?>
			<?php endif; ?>
		</div>
	</div>
</div>
<?php
get_footer();
