<?php
/**
 * آرشیو فروشگاه / دسته محصول / برچسب (فاز ۵ — پلن 03).
 *
 * Listing رفرنس (listing.tsx) روی موتور CollectionQuery فاز ۳:
 * فیلتر سمت سرور (موجود/برند/قیمت/حافظه/رم فقط اگر facet باشد)، مرتب‌سازی
 * چهارحالته، چیپ‌های فعال، صفحه‌بندی فارسی و توضیح دسته زیر لیست.
 * تعداد در هر صفحه از فیلتر `jaamstore_archive_per_page` (پیش‌فرض ۲۴) —
 * اسکیمای تب ۵ فیلد per_page آرشیو ندارد (انحراف ثبت‌شده در TASKS فاز ۵).
 *
 * @package JaamStore
 */

use JaamStore\Admin\MetaBoxes\CategoryTermMeta;
use JaamStore\Catalog\ArchivePresenter;
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

get_header();

$whitelist = array( 'q', 'brand', 'available', 'ram', 'storage', 'min', 'max', 'sort', 'page', 'view' );
$raw       = array();
foreach ( $whitelist as $key ) {
	if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- فرم GET فقط‌خواندنی (جستجو/فیلتر)؛ تغییر وضعیت ندارد.
		$raw[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- فرم GET فقط‌خواندنی؛ تغییر وضعیت ندارد.
	}
}

$queried_term = null;
if ( function_exists( 'is_product_category' ) && is_product_category() ) {
	$queried = get_queried_object();
	if ( $queried && isset( $queried->term_id ) ) {
		$queried_term    = $queried;
		$raw['category'] = (string) $queried_term->slug;
	}
} elseif ( function_exists( 'is_tax' ) && is_tax() ) {
	$queried = get_queried_object();
	if ( $queried && isset( $queried->term_id ) ) {
		$queried_term = $queried;
	}
}

$archive_per_page = (int) apply_filters( 'jaamstore_archive_per_page', 24 );
if ( $archive_per_page < 1 ) {
	$archive_per_page = 24;
}
$raw['limit'] = $archive_per_page;

$result        = CollectionQuery::query( $raw );
$state         = CollectionQuery::normalize_params( $raw );
$products      = isset( $result['products'] ) && is_array( $result['products'] ) ? $result['products'] : array();
$total         = isset( $result['total'] ) ? (int) $result['total'] : 0;
$archive_page  = isset( $result['page'] ) ? (int) $result['page'] : 1;
$archive_pages = isset( $result['pages'] ) ? (int) $result['pages'] : 1;
$facets        = array(
	'brands'  => isset( $result['brands'] ) && is_array( $result['brands'] ) ? $result['brands'] : array(),
	'storage' => isset( $result['storage'] ) && is_array( $result['storage'] ) ? $result['storage'] : array(),
	'ram'     => isset( $result['ram'] ) && is_array( $result['ram'] ) ? $result['ram'] : array(),
);

$shop_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/shop' );
if ( '' === $shop_url ) {
	$shop_url = home_url( '/shop' );
}
$base = $shop_url;
if ( $queried_term ) {
	$term_link = get_term_link( $queried_term );
	if ( is_string( $term_link ) && '' !== $term_link ) {
		$base = $term_link;
	}
}

// ساخت URL با حفظ پارامترهای فعلی (+ حذف page مثل رفتار رفرنس).
$build_url = static function ( array $changes ) use ( $base, $raw ): string {
	$params = array();
	foreach ( array( 'q', 'brand', 'available', 'ram', 'storage', 'min', 'max', 'sort', 'view' ) as $key ) {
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

$q       = isset( $state['q'] ) ? (string) $state['q'] : '';
$sort    = isset( $state['sort'] ) ? (string) $state['sort'] : 'default';
$is_list = ( isset( $raw['view'] ) && 'list' === $raw['view'] );

if ( '' !== $q ) {
	$archive_title = sprintf(
		/* translators: %s عبارت جستجو */
		__( 'نتایج جستجو برای «%s»', 'jaamstore' ),
		$q
	);
} elseif ( $queried_term ) {
	$archive_title = (string) $queried_term->name;
} else {
	$archive_title = __( 'همه محصولات', 'jaamstore' );
}

// لینک پاک‌کردن فیلترها (حفظ جستجو/مرتب‌سازی/نما مثل رفرنس).
$clear_url = $build_url(
	array(
		'brand'     => '',
		'available' => '',
		'ram'       => '',
		'storage'   => '',
		'min'       => '',
		'max'       => '',
	)
);

$chips       = ArchivePresenter::chips( $state, $base, $is_list ? array( 'view' => 'list' ) : array() );
$has_filters = ArchivePresenter::has_active_filters( $state );

// نوار دسته: زیردسته‌های جاری؛ در آخرین سطح هم‌سطح‌ها (خواهرها) با aria-current.
$strip_links = array();
$child_terms = static function ( int $parent_id ): array {
	if ( ! function_exists( 'get_terms' ) ) {
		return array();
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'parent'     => $parent_id,
		)
	);
	if ( ! is_array( $terms ) ) {
		return array();
	}
	$out = array();
	foreach ( $terms as $t ) {
		if ( is_object( $t ) && isset( $t->taxonomy ) && 'product_cat' === $t->taxonomy && (int) $t->parent === $parent_id ) {
			$out[] = $t;
		}
	}
	return $out;
};

if ( $queried_term ) {
	$parent_term = (int) $queried_term->parent > 0 && function_exists( 'get_term' ) ? get_term( (int) $queried_term->parent, 'product_cat' ) : null;
	$shorten     = $parent_term && ! is_wp_error( $parent_term ) && 'mobile-phone' === $parent_term->slug;
	$children    = $child_terms( (int) $queried_term->term_id );
	if ( $children ) {
		foreach ( $children as $child ) {
			$archive_link = get_term_link( $child );
			if ( ! is_string( $archive_link ) ) {
				continue;
			}
			$strip_links[] = array(
				'label'   => $shorten ? CategoryTermMeta::short_label( (int) $child->term_id, (string) $child->name ) : (string) $child->name,
				'url'     => $archive_link,
				'current' => false,
			);
		}
	} else {
		foreach ( $child_terms( (int) $queried_term->parent ) as $sibling ) {
			$archive_link = get_term_link( $sibling );
			if ( ! is_string( $archive_link ) ) {
				continue;
			}
			$strip_links[] = array(
				'label'   => $shorten ? CategoryTermMeta::short_label( (int) $sibling->term_id, (string) $sibling->name ) : (string) $sibling->name,
				'url'     => $archive_link,
				'current' => (int) $sibling->term_id === (int) $queried_term->term_id,
			);
		}
	}
	if ( 'apple-macbook' === (string) $queried_term->slug ) {
		$strip_links[] = array(
			'label'   => __( 'مک‌بوک ایر', 'jaamstore' ),
			'url'     => $build_url( array( 'q' => 'مک‌بوک ایر' ) ),
			'current' => false,
		);
		$strip_links[] = array(
			'label'   => __( 'مک‌بوک پرو', 'jaamstore' ),
			'url'     => $build_url( array( 'q' => 'مک‌بوک پرو' ) ),
			'current' => false,
		);
	}
} else {
	foreach ( $child_terms( 0 ) as $top ) {
		$archive_link = get_term_link( $top );
		if ( ! is_string( $archive_link ) ) {
			continue;
		}
		$strip_links[] = array(
			'label'   => (string) $top->name,
			'url'     => $archive_link,
			'current' => false,
		);
	}
}

ob_start();
?>
<span class="count"><?php /* translators: %s: مقدار جای‌گذاری‌شده در رشته ترجمه */  echo esc_html( sprintf( __( '%s محصول', 'jaamstore' ), Normalizer::format_price( (float) $total ) ) ); ?></span>
<?php
$count_html = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page catalog-page">
		<?php
		if ( '' !== $q && ! $queried_term ) {
			get_template_part(
				'template-parts/ui/crumbs',
				null,
				array(
					'items' => array( array( __( 'فروشگاه', 'jaamstore' ), $shop_url ), __( 'جستجو', 'jaamstore' ) ),
					'auto'  => false,
				)
			);
		} else {
			get_template_part( 'template-parts/ui/crumbs' );
		}

		get_template_part(
			'template-parts/ui/page-head',
			null,
			array(
				'title'        => $archive_title,
				'actions_html' => $count_html,
			)
		);
		?>

		<?php if ( $strip_links ) : ?>
		<nav class="category-strip" aria-label="<?php esc_attr_e( 'زیرگروه‌ها', 'jaamstore' ); ?>">
			<?php
			foreach ( $strip_links as $archive_link ) {
				?>
			<a href="<?php echo esc_url( $archive_link['url'] ); ?>"<?php echo $archive_link['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $archive_link['label'] ); ?></a>
				<?php
			}
			if ( ! $queried_term ) {
				$categories_page = function_exists( 'get_page_by_path' ) ? get_page_by_path( 'categories' ) : null;
				$categories_url  = $categories_page ? (string) get_permalink( $categories_page ) : home_url( '/categories' );
				?>
			<a href="<?php echo esc_url( $categories_url ); ?>">
				<?php esc_html_e( 'همه دسته‌بندی‌ها', 'jaamstore' ); ?>
				<?php echo Icons::get( 'chevron-left', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>
				<?php
			}
			?>
		</nav>
		<?php endif; ?>

		<div class="listing-layout">
			<aside class="filter-side">
				<?php
				get_template_part(
					'template-parts/catalog/filter-form',
					null,
					array(
						'state'     => $state,
						'facets'    => $facets,
						'action'    => $base,
						'clear_url' => $clear_url,
						'keep'      => array(
							'q'    => $q,
							'sort' => 'default' === $sort ? '' : $sort,
							'view' => $is_list ? 'list' : '',
						),
						'mobile'    => false,
					)
				);
				?>
			</aside>

			<div class="listing-main">
				<div class="results-toolbar">
					<button type="button" class="filter-toggle" data-jaam-open="jaam-filter-sheet">
						<?php echo Icons::get( 'sliders-horizontal', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<?php esc_html_e( 'فیلترها', 'jaamstore' ); ?>
						<?php if ( $chips ) : ?>
							<?php echo esc_html( Normalizer::fa( (string) count( $chips ) ) ); ?>
						<?php endif; ?>
					</button>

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

					<form class="mobile-sort-form" method="get" action="<?php echo esc_url( $base ); ?>">
						<?php foreach ( array( 'q', 'brand', 'available', 'ram', 'storage', 'min', 'max', 'view' ) as $hidden_key ) : ?>
							<?php if ( isset( $raw[ $hidden_key ] ) && '' !== (string) $raw[ $hidden_key ] ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $hidden_key ); ?>" value="<?php echo esc_attr( $raw[ $hidden_key ] ); ?>">
							<?php endif; ?>
						<?php endforeach; ?>
						<label class="mobile-sort">
							<?php echo Icons::get( 'arrow-up-down', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
							<select aria-label="<?php esc_attr_e( 'مرتب‌سازی', 'jaamstore' ); ?>" name="sort" data-jaam-mobile-sort>
								<?php
								foreach ( ArchivePresenter::sort_options() as $key => $label ) {
									?>
								<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $sort, $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php } ?>
							</select>
						</label>
					</form>

					<div class="view-modes">
						<a
							class="icon-button"
							href="<?php echo esc_url( $build_url( array( 'view' => '' ) ) ); ?>"
							aria-label="<?php esc_attr_e( 'نمای شبکه‌ای', 'jaamstore' ); ?>"
							aria-pressed="<?php echo $is_list ? 'false' : 'true'; ?>"
						>
							<?php echo Icons::get( 'grid-2x2', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</a>
						<a
							class="icon-button"
							href="<?php echo esc_url( $build_url( array( 'view' => 'list' ) ) ); ?>"
							aria-label="<?php esc_attr_e( 'نمای فهرستی', 'jaamstore' ); ?>"
							aria-pressed="<?php echo $is_list ? 'true' : 'false'; ?>"
						>
							<?php echo Icons::get( 'list', 21 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</a>
					</div>
				</div>

				<?php if ( $chips ) : ?>
				<div class="applied-filters">
					<?php foreach ( $chips as $chip ) : ?>
					<a class="applied-chip" href="<?php echo esc_url( $chip['url'] ); ?>">
						<?php echo esc_html( $chip['label'] ); ?>
						<?php echo Icons::get( 'x', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
					<?php endforeach; ?>
					<a href="<?php echo esc_url( $base ); ?>">
						<?php echo Icons::get( 'refresh-ccw', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<?php esc_html_e( 'حذف همه', 'jaamstore' ); ?>
					</a>
				</div>
				<?php endif; ?>

				<?php if ( $products ) : ?>
				<div class="product-grid shop-product-grid<?php echo $is_list ? ' as-list' : ''; ?>">
					<?php
					foreach ( $products as $product ) {
						get_template_part( 'template-parts/catalog/product-card', null, array( 'product' => $product ) );
					}
					?>
				</div>

					<?php if ( $archive_pages > 1 ) : ?>
				<nav class="pages-links" aria-label="<?php esc_attr_e( 'صفحه‌بندی', 'jaamstore' ); ?>">
						<?php if ( $archive_page > 1 ) : ?>
					<a href="<?php echo esc_url( $build_url( array( 'page' => (string) ( $archive_page - 1 ) ) ) ); ?>" aria-label="<?php esc_attr_e( 'صفحه قبل', 'jaamstore' ); ?>">
							<?php echo Icons::get( 'chevron-right', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
					<?php endif; ?>
						<?php
						foreach ( ArchivePresenter::pager_items( $archive_page, $archive_pages ) as $item ) {
							if ( '…' === $item ) {
								?>
					<span>…</span>
								<?php
							} else {
								?>
					<a
						href="<?php echo esc_url( $build_url( array( 'page' => (string) $item ) ) ); ?>"
								<?php echo (int) $item === $archive_page ? 'aria-current="page"' : ''; ?>
					><?php echo esc_html( Normalizer::fa( (string) $item ) ); ?></a>
								<?php
							}
						}
						?>
						<?php if ( $archive_page < $archive_pages ) : ?>
					<a href="<?php echo esc_url( $build_url( array( 'page' => (string) ( $archive_page + 1 ) ) ) ); ?>" aria-label="<?php esc_attr_e( 'صفحه بعد', 'jaamstore' ); ?>">
							<?php echo Icons::get( 'chevron-left', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
					<?php endif; ?>
				</nav>
				<?php endif; ?>

				<p class="catalog-note">
					<?php esc_html_e( 'قیمت‌ها آرشیوی‌اند و پیش از سفارش نیاز به تأیید دارند. برخی تصاویر، نمایشی‌اند.', 'jaamstore' ); ?>
				</p>
					<?php
				elseif ( $has_filters ) :
					get_template_part(
						'template-parts/ui/empty-state',
						null,
						array(
							'icon'   => 'search-x',
							'title'  => __( 'نتیجه‌ای پیدا نشد', 'jaamstore' ),
							'text'   => __( 'عبارت جستجو را کوتاه‌تر کنید یا یکی از فیلترها را بردارید.', 'jaamstore' ),
							'href'   => $base,
							'action' => __( 'پاک کردن جستجو و فیلترها', 'jaamstore' ),
						)
					);
				else :
					$categories_page = function_exists( 'get_page_by_path' ) ? get_page_by_path( 'categories' ) : null;
					$categories_url  = $categories_page ? (string) get_permalink( $categories_page ) : home_url( '/categories' );
					get_template_part(
						'template-parts/ui/empty-state',
						null,
						array(
							'icon'   => 'search-x',
							'title'  => __( 'در این دسته هنوز محصولی نیست', 'jaamstore' ),
							'text'   => __( 'می‌توانید محصولات گروه‌های دیگر را بررسی کنید.', 'jaamstore' ),
							'href'   => $categories_url,
							'action' => __( 'همه دسته‌بندی‌ها', 'jaamstore' ),
						)
					);
				endif;
				?>

				<?php
				if ( $queried_term ) {
					$description = term_description();
					if ( is_string( $description ) && '' !== trim( $description ) ) {
						?>
				<div class="article-body term-description">
						<?php echo $description; // phpcs:ignore WordPress.Security.EscapeOutput -- توضیح دسته از مدیر فروشگاه (ورودی مطمئن). ?>
				</div>
						<?php
					}
				}
				?>
			</div>
		</div>
	</div>
</main>

<?php
// شیت فیلتر موبایل: همان فرم در دیالوگ استاندارد.
ob_start();
get_template_part(
	'template-parts/catalog/filter-form',
	null,
	array(
		'state'     => $state,
		'facets'    => $facets,
		'action'    => $base,
		'clear_url' => $clear_url,
		'keep'      => array(
			'q'    => $q,
			'sort' => 'default' === $sort ? '' : $sort,
			'view' => $is_list ? 'list' : '',
		),
		'mobile'    => true,
	)
);
$filter_sheet_html = (string) ob_get_clean();

get_template_part(
	'template-parts/ui/modal',
	null,
	array(
		'id'           => 'jaam-filter-sheet',
		'title'        => __( 'فیلتر محصولات', 'jaamstore' ),
		'class'        => 'filter-sheet',
		'content_html' => $filter_sheet_html,
	)
);

get_footer();
