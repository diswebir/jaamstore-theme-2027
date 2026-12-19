<?php
/**
 * نتایج جستجوی سراسری: محصولات کاتالوگ (موتور CollectionQuery با
 * نرمال‌سازی فارسی) و مقالات مجله، هر بخش با صفحه‌بندی مستقل
 * (`catalog_page` و `journal_page`)؛ لینک هر صفحه‌بند، پارامتر صفحه‌ی
 * بخش دیگر را حفظ می‌کند.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\ArchivePresenter;
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

get_header();

$query_text = function_exists( 'get_search_query' ) ? (string) get_search_query() : '';
$has_term   = '' !== trim( $query_text );

// صفحه‌ی مستقل هر بخش از پارامتر جدا خوانده می‌شود (پیش‌فرض ۱).
$raw_page = static function ( string $key ): int {
	if ( ! isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- پارامترهای جست‌وجوی عمومی (فقط خواندن).
		return 1;
	}
	$value = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- پارامترهای جست‌وجوی عمومی (فقط خواندن).
	return max( 1, (int) Normalizer::latin_digits( $value ) );
};

$catalog_page = $raw_page( 'catalog_page' );
$journal_page = $raw_page( 'journal_page' );

// ساخت URL با حفظ عبارت جستجو و صفحه‌ی هر دو بخش (به‌جز مورد تغییریافته).
$build_url = static function ( array $changes ) use ( $query_text, $catalog_page, $journal_page ): string {
	$params = array(
		's'            => $query_text,
		'catalog_page' => $catalog_page,
		'journal_page' => $journal_page,
	);
	foreach ( $changes as $key => $value ) {
		$params[ $key ] = $value;
	}
	return (string) add_query_arg( $params, home_url( '/' ) );
};

// صفحه‌بند یک بخش (همان الگوی صفحه‌بندی آرشیو مجله/فروشگاه).
$render_pager = static function ( int $current, int $pages, string $param ) use ( $build_url ): void {
	if ( $pages <= 1 ) {
		return;
	}
	?>
	<nav class="pages-links" aria-label="<?php esc_attr_e( 'صفحه‌بندی', 'jaamstore' ); ?>">
		<?php if ( $current > 1 ) : ?>
			<a href="<?php echo esc_url( $build_url( array( $param => $current - 1 ) ) ); ?>" aria-label="<?php esc_attr_e( 'صفحه قبل', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'chevron-right', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>
		<?php endif; ?>
		<?php foreach ( ArchivePresenter::pager_items( $current, $pages ) as $item ) : ?>
			<?php if ( '…' === $item ) : ?>
				<span>…</span>
			<?php else : ?>
				<a href="<?php echo esc_url( $build_url( array( $param => (int) $item ) ) ); ?>"<?php echo (int) $item === $current ? ' aria-current="page"' : ''; ?>>
					<?php echo esc_html( Normalizer::fa( (string) $item ) ); ?>
				</a>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php if ( $current < $pages ) : ?>
			<a href="<?php echo esc_url( $build_url( array( $param => $current + 1 ) ) ); ?>" aria-label="<?php esc_attr_e( 'صفحه بعد', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'chevron-left', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>
		<?php endif; ?>
	</nav>
	<?php
};

$catalog_products = array();
$catalog_total    = 0;
$catalog_pages    = 1;
$catalog_current  = $catalog_page;
$journal_ids      = array();
$journal_total    = 0;
$journal_pages    = 1;
$journal_current  = $journal_page;

if ( $has_term ) {
	// بخش محصولات: جستجوی تایپ‌دار کاتالوگ با نرمال‌سازی فارسی.
	$catalog_result   = CollectionQuery::query(
		array(
			'q'     => $query_text,
			'page'  => $catalog_page,
			'limit' => 24,
		)
	);
	$catalog_products = isset( $catalog_result['products'] ) && is_array( $catalog_result['products'] ) ? $catalog_result['products'] : array();
	$catalog_total    = isset( $catalog_result['total'] ) ? (int) $catalog_result['total'] : 0;
	$catalog_pages    = max( 1, isset( $catalog_result['pages'] ) ? (int) $catalog_result['pages'] : 1 );
	$catalog_current  = max( 1, isset( $catalog_result['page'] ) ? (int) $catalog_result['page'] : $catalog_page );

	// بخش مجله: جستجوی استاندارد وردپرس روی نوشته‌ها.
	if ( class_exists( 'WP_Query' ) ) {
		$journal_query = new WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				's'              => $query_text,
				'paged'          => $journal_page,
				'posts_per_page' => 9,
				'no_found_rows'  => false,
			)
		);
		foreach ( (array) ( $journal_query->posts ?? array() ) as $found_post ) {
			$journal_ids[] = is_object( $found_post ) ? (int) ( $found_post->ID ?? 0 ) : (int) $found_post;
		}
		$journal_ids     = array_filter( $journal_ids );
		$journal_total   = (int) ( $journal_query->found_posts ?? 0 );
		$journal_pages   = max( 1, (int) ( $journal_query->max_num_pages ?? 1 ) );
		$journal_current = max( 1, min( $journal_pages, $journal_page ) );
	}
}
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php
		get_template_part(
			'template-parts/ui/page-head',
			null,
			array(
				'title'       => __( 'نتایج جستجو', 'jaamstore' ),
				'description' => sprintf(
					/* translators: %s: عبارت جستجو */
					__( 'نتایج برای «%s»', 'jaamstore' ),
					$query_text
				),
			)
		);
		?>

		<?php if ( ! $has_term ) : ?>
			<?php
			get_template_part(
				'template-parts/ui/empty-state',
				null,
				array(
					'icon'  => 'search-x',
					'title' => __( 'عبارتی برای جستجو وارد نشده است', 'jaamstore' ),
					'text'  => __( 'نام کالای موردنظر یا موضوع مقاله را بنویسید تا در فروشگاه و مجله جستجو شود.', 'jaamstore' ),
				)
			);
			?>
		<?php else : ?>
			<section>
				<div class="section-heading">
					<h2><?php esc_html_e( 'محصولات', 'jaamstore' ); ?></h2>
					<span class="count">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: تعداد نتایج */
								__( '%s نتیجه', 'jaamstore' ),
								Normalizer::fa( (string) $catalog_total )
							)
						);
						?>
					</span>
				</div>

				<?php if ( $catalog_products ) : ?>
					<div class="product-grid shop-product-grid">
						<?php
						foreach ( $catalog_products as $product ) {
							get_template_part( 'template-parts/catalog/product-card', null, array( 'product' => $product ) );
						}
						?>
					</div>
				<?php else : ?>
					<?php
					get_template_part(
						'template-parts/ui/empty-state',
						null,
						array(
							'icon'  => 'search-x',
							'title' => __( 'محصولی پیدا نشد', 'jaamstore' ),
							'text'  => __( 'نام دیگری را امتحان کنید یا به فروشگاه بروید.', 'jaamstore' ),
						)
					);
					?>
				<?php endif; ?>

				<?php $render_pager( $catalog_current, $catalog_pages, 'catalog_page' ); ?>
			</section>

			<section>
				<div class="section-heading">
					<h2><?php esc_html_e( 'مقالات مجله', 'jaamstore' ); ?></h2>
					<span class="count">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: تعداد نتایج */
								__( '%s نتیجه', 'jaamstore' ),
								Normalizer::fa( (string) $journal_total )
							)
						);
						?>
					</span>
				</div>

				<?php if ( $journal_ids ) : ?>
					<div class="article-grid">
						<?php
						foreach ( $journal_ids as $journal_id ) {
							get_template_part(
								'template-parts/magazine/article-card',
								null,
								array( 'post_id' => $journal_id )
							);
						}
						?>
					</div>
				<?php else : ?>
					<?php
					get_template_part(
						'template-parts/ui/empty-state',
						null,
						array(
							'icon'  => 'search-x',
							'title' => __( 'مقاله‌ای پیدا نشد', 'jaamstore' ),
							'text'  => __( 'نام دیگری را امتحان کنید یا به مجله بروید.', 'jaamstore' ),
						)
					);
					?>
				<?php endif; ?>

				<?php $render_pager( $journal_current, $journal_pages, 'journal_page' ); ?>
			</section>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
