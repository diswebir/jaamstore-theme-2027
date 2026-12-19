<?php
/**
 * Template Name: لیست قیمت روز
 *
 * صفحه «لیست قیمت موبایل» (حالت daily در Listing رفرنس — listing.tsx):
 * جدول قیمت دسته انتخابی تب ۵ (`shop.daily_price`) با جستجوی مدل، فیلتر برند
 * و مرتب‌سازی. سقف ردیف‌ها همان per_page تنظیمات است.
 *
 * @package JaamStore
 */

use JaamStore\Admin\ThemeOptions\OptionsStorage;
use JaamStore\Catalog\ArchivePresenter;
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

get_header();

$shop_settings = OptionsStorage::get_section( 'shop' );
$daily         = isset( $shop_settings['daily_price'] ) && is_array( $shop_settings['daily_price'] ) ? $shop_settings['daily_price'] : array();
$contact       = OptionsStorage::get_section( 'contact' );

$daily_per_page = isset( $daily['per_page'] ) ? max( 1, min( 500, (int) $daily['per_page'] ) ) : 100;
$banner_text    = trim( (string) ( $daily['banner_text'] ?? '' ) );

// لیست قیمت روز فقط کالاهای قابل سفارش را نشان می‌دهد (عین daily رفرنس:
// available=1 + دسته انتخابی تب ۵؛ پیش‌فرض رفرنس دسته موبایل بود که این‌جا
// با category_id تنظیمات قابل تغییر است — ممیزی BUG-7).
$raw = array(
	'limit'     => $daily_per_page,
	'available' => '1',
);
foreach ( array( 'q', 'brand', 'sort', 'page' ) as $key ) {
	if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- فرم GET فقط‌خواندنی (جستجو/فیلتر)؛ تغییر وضعیت ندارد.
		$raw[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- فرم GET فقط‌خواندنی؛ تغییر وضعیت ندارد.
	}
}
if ( ! empty( $daily['category_id'] ) ) {
	$raw['category'] = (string) (int) $daily['category_id'];
}

$result      = CollectionQuery::query( $raw );
$state       = CollectionQuery::normalize_params( $raw );
$products    = isset( $result['products'] ) && is_array( $result['products'] ) ? $result['products'] : array();
$daily_page  = isset( $result['page'] ) ? (int) $result['page'] : 1;
$daily_pages = isset( $result['pages'] ) ? (int) $result['pages'] : 1;
$brands      = isset( $result['brands'] ) && is_array( $result['brands'] ) ? $result['brands'] : array();

$q              = isset( $state['q'] ) ? (string) $state['q'] : '';
$brand_selected = (string) ( $state['brand'] ?? '' );
$sort           = (string) ( $state['sort'] ?? 'default' );
$tel_href       = MegaMenuResolver::tel_href( (string) ( $contact['phone'] ?? '' ) );

$base = get_permalink();
if ( ! is_string( $base ) || '' === $base ) {
	$base = home_url( '/daily-price' );
}

$build_url = static function ( array $changes ) use ( $base, $raw ): string {
	$params = array();
	foreach ( array( 'q', 'brand', 'sort' ) as $key ) {
		if ( isset( $raw[ $key ] ) && '' !== (string) $raw[ $key ] ) {
			$params[ $key ] = (string) $raw[ $key ];
		}
	}
	foreach ( $changes as $key => $value ) {
		if ( '' === (string) $value ) {
			unset( $params[ $key ] );
		} else {
			$params[ $key ] = (string) $value;
		}
	}
	return $params ? $base . '?' . http_build_query( $params ) : $base;
};

ob_start();
if ( '' !== $tel_href ) {
	?>
<a class="button outline" href="<?php echo esc_url( $tel_href ); ?>">
	<?php esc_html_e( 'استعلام تلفنی', 'jaamstore' ); ?>
	<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
</a>
	<?php
}
$head_actions = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page catalog-page daily-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'لیست قیمت', 'jaamstore' ) ),
				'auto'  => false,
			)
		);

		get_template_part(
			'template-parts/ui/page-head',
			null,
			array(
				'title'        => __( 'لیست قیمت موبایل', 'jaamstore' ),
				'actions_html' => $head_actions,
			)
		);

		if ( '' !== $banner_text ) :
			?>
		<div class="daily-banner">
			<div>
				<?php echo Icons::get( 'info', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<p><?php echo esc_html( $banner_text ); ?></p>
			</div>
		</div>
			<?php
		endif;
		?>

		<div class="listing-layout daily">
			<div class="listing-main">
				<div class="results-toolbar">
					<form class="input-search" method="get" action="<?php echo esc_url( $base ); ?>">
						<?php if ( '' !== $brand_selected ) : ?>
						<input type="hidden" name="brand" value="<?php echo esc_attr( $brand_selected ); ?>">
						<?php endif; ?>
						<?php if ( 'default' !== $sort ) : ?>
						<input type="hidden" name="sort" value="<?php echo esc_attr( $sort ); ?>">
						<?php endif; ?>
						<button type="submit" aria-label="<?php esc_attr_e( 'جستجو در قیمت‌ها', 'jaamstore' ); ?>">
							<?php echo Icons::get( 'search', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</button>
						<input
							type="search"
							name="q"
							aria-label="<?php esc_attr_e( 'نام مدل', 'jaamstore' ); ?>"
							placeholder="<?php esc_attr_e( 'جستجوی مدل گوشی', 'jaamstore' ); ?>"
							value="<?php echo esc_attr( $q ); ?>"
						>
					</form>

					<form method="get" action="<?php echo esc_url( $base ); ?>">
						<?php if ( '' !== $q ) : ?>
						<input type="hidden" name="q" value="<?php echo esc_attr( $q ); ?>">
						<?php endif; ?>
						<?php if ( 'default' !== $sort ) : ?>
						<input type="hidden" name="sort" value="<?php echo esc_attr( $sort ); ?>">
						<?php endif; ?>
						<select class="daily-brand" name="brand" aria-label="<?php esc_attr_e( 'انتخاب برند', 'jaamstore' ); ?>" data-jaam-mobile-sort>
							<option value=""><?php esc_html_e( 'همه برندها', 'jaamstore' ); ?></option>
							<?php
							$brand_options = array_values( array_unique( array_merge( $brands, '' !== $brand_selected ? array( $brand_selected ) : array() ) ) );
							foreach ( $brand_options as $brand_option ) {
								?>
							<option value="<?php echo esc_attr( $brand_option ); ?>"<?php selected( $brand_selected, (string) $brand_option ); ?>><?php echo esc_html( $brand_option ); ?></option>
							<?php } ?>
						</select>
					</form>

					<div class="sort-choices">
						<span>
							<?php echo Icons::get( 'arrow-up-down', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
							<?php esc_html_e( 'مرتب‌سازی:', 'jaamstore' ); ?>
						</span>
						<?php
						foreach ( ArchivePresenter::sort_options() as $key => $label ) {
							?>
						<a
							href="<?php echo esc_url( $build_url( array( 'sort' => 'default' === $key ? '' : $key ) ) ); ?>"
							aria-pressed="<?php echo $sort === $key ? 'true' : 'false'; ?>"
						><?php echo esc_html( $label ); ?></a>
						<?php } ?>
					</div>
				</div>

				<?php if ( $products ) : ?>
				<div class="daily-list">
					<div class="daily-line daily-key">
						<b><?php esc_html_e( 'مدل گوشی', 'jaamstore' ); ?></b>
						<b><?php esc_html_e( 'حافظه و رم', 'jaamstore' ); ?></b>
						<b><?php esc_html_e( 'قیمت ثبت‌شده', 'jaamstore' ); ?></b>
						<b><?php esc_html_e( 'مقایسه', 'jaamstore' ); ?></b>
					</div>
					<?php
					foreach ( $products as $product ) {
						$p_url      = (string) ( $product['url'] ?? '#' );
						$p_name     = (string) ( $product['short_name'] ?? ( $product['name'] ?? '' ) );
						$p_caption  = (string) ( $product['caption'] ?? '' );
						$p_image    = (string) ( $product['image'] ?? '' );
						$p_fallback = (string) ( $product['fallback_image'] ?? '' );
						$p_price    = (float) ( $product['price'] ?? 0 );
						?>
					<div class="daily-line">
						<a href="<?php echo esc_url( $p_url ); ?>">
							<?php if ( '' !== $p_image ) : ?>
							<img
								width="300" height="300"
								src="<?php echo esc_url( $p_image ); ?>"
								alt="<?php echo esc_attr( $p_name ); ?>"
								loading="lazy"
								<?php if ( '' !== $p_fallback && $p_fallback !== $p_image ) : ?>
								onerror="if(!this.src.endsWith('<?php echo esc_js( addslashes( $p_fallback ) ); ?>'))this.src='<?php echo esc_js( addslashes( $p_fallback ) ); ?>';"
								<?php endif; ?>
							>
							<?php endif; ?>
							<strong><?php echo esc_html( $p_name ); ?></strong>
						</a>
						<span><?php echo esc_html( $p_caption ); ?></span>
						<?php if ( $p_price > 0 ) : ?>
						<span class="money"><b><?php echo esc_html( Normalizer::format_price( $p_price ) ); ?></b> <small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small></span>
						<?php else : ?>
						<span class="inquiry"><?php esc_html_e( 'استعلام قیمت', 'jaamstore' ); ?></span>
						<?php endif; ?>
						<button
							type="button"
							class="icon-button compare-action"
							data-jaam-compare="<?php echo esc_attr( $product['id'] ?? 0 ); ?>"
							aria-pressed="false"
							aria-label="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>"
							title="<?php esc_attr_e( 'افزودن به مقایسه', 'jaamstore' ); ?>"
						>
							<?php echo Icons::get( 'arrow-right-left', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</button>
					</div>
					<?php } ?>
				</div>

					<?php if ( $daily_pages > 1 ) : ?>
				<nav class="pages-links" aria-label="<?php esc_attr_e( 'صفحه‌بندی', 'jaamstore' ); ?>">
						<?php if ( $daily_page > 1 ) : ?>
					<a href="<?php echo esc_url( $build_url( array( 'page' => (string) ( $daily_page - 1 ) ) ) ); ?>" aria-label="<?php esc_attr_e( 'صفحه قبل', 'jaamstore' ); ?>">
							<?php echo Icons::get( 'chevron-right', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
					<?php endif; ?>
						<?php
						foreach ( ArchivePresenter::pager_items( $daily_page, $daily_pages ) as $item ) {
							if ( '…' === $item ) {
								?>
					<span>…</span>
								<?php
							} else {
								?>
					<a
						href="<?php echo esc_url( $build_url( array( 'page' => (string) $item ) ) ); ?>"
								<?php echo (int) $item === $daily_page ? 'aria-current="page"' : ''; ?>
					><?php echo esc_html( Normalizer::fa( (string) $item ) ); ?></a>
								<?php
							}
						}
						?>
						<?php if ( $daily_page < $daily_pages ) : ?>
					<a href="<?php echo esc_url( $build_url( array( 'page' => (string) ( $daily_page + 1 ) ) ) ); ?>" aria-label="<?php esc_attr_e( 'صفحه بعد', 'jaamstore' ); ?>">
							<?php echo Icons::get( 'chevron-left', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
					<?php endif; ?>
				</nav>
				<?php endif; ?>
					<?php
				else :
					get_template_part(
						'template-parts/ui/empty-state',
						null,
						array(
							'icon'   => 'search-x',
							'title'  => __( 'نتیجه‌ای پیدا نشد', 'jaamstore' ),
							'text'   => __( 'عبارت جستجو را کوتاه‌تر کنید یا برند دیگری را انتخاب کنید.', 'jaamstore' ),
							'href'   => $base,
							'action' => __( 'پاک کردن جستجو و فیلترها', 'jaamstore' ),
						)
					);
				endif;
				?>
			</div>
		</div>
	</div>
</main>
<?php
get_footer();
