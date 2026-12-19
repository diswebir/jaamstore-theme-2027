<?php
/**
 * آرشیو مجله جم (Magazine رفرنس — magazine.tsx) — مشترک home.php و archive.php.
 *
 * جستجو روی کارت‌های صفحه جاری با magazine.js فیلتر می‌شود (صفحه‌بندی سرور).
 * کارت ویژه فقط در صفحه اولِ بدون دسته فعال است (عین شرط featured رفرنس).
 *
 * @package JaamStore
 */

use JaamStore\Catalog\ArchivePresenter;
use JaamStore\Catalog\Normalizer;
use JaamStore\Magazine\ArticlePresenter;
use JaamStore\UI\Icons;

global $wp_query;

$blog_url = home_url( '/blog' );
if ( function_exists( 'get_option' ) ) {
	$posts_page = (int) get_option( 'page_for_posts' );
	if ( $posts_page > 0 && function_exists( 'get_permalink' ) ) {
		$posts_link = (string) get_permalink( $posts_page );
		if ( '' !== $posts_link ) {
			$blog_url = $posts_link;
		}
	}
}

$is_category_archive = function_exists( 'is_category' ) && is_category();
$queried_term        = null;
$archive_title       = __( 'مجله جم', 'jaamstore' );
$archive_description = __( 'راهنمای خرید، مقایسه و بررسی تخصصی محصولات دیجیتال', 'jaamstore' );
if ( $is_category_archive && function_exists( 'get_queried_object' ) ) {
	$queried_term = get_queried_object();
	if ( $queried_term && isset( $queried_term->name ) ) {
		$archive_title = (string) $queried_term->name;
	}
	if ( $queried_term && ! empty( $queried_term->description ) ) {
		$archive_description = (string) $queried_term->description;
	}
}

// دسته‌های نوار موضوعات: همه دسته‌های نوشته دارای مقاله.
$strip_terms = array();
if ( function_exists( 'get_categories' ) ) {
	$fetched = get_categories(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => true,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);
	if ( is_array( $fetched ) ) {
		$strip_terms = $fetched;
	}
}

// مقاله ویژه: صفحه اول بدون دسته.
$archive_page = function_exists( 'get_query_var' ) ? max( 1, (int) get_query_var( 'paged' ) ) : 1;
$featured_id  = 0;
if ( ! $is_category_archive && 1 === $archive_page && isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
	$candidate_ids = array();
	foreach ( $wp_query->posts as $found_post ) {
		$candidate_ids[] = is_object( $found_post ) ? (int) ( $found_post->ID ?? 0 ) : (int) $found_post;
	}
	$featured_id = ArticlePresenter::featured_post_id( $candidate_ids );
}

ob_start();
?>
<label class="input-search">
	<?php echo Icons::get( 'search', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
	<input
		type="search"
		aria-label="<?php esc_attr_e( 'جستجو در مجله', 'jaamstore' ); ?>"
		placeholder="<?php esc_attr_e( 'جستجو در مقاله‌ها', 'jaamstore' ); ?>"
		data-jaam-mag-search
	>
</label>
<?php
$head_actions = (string) ob_get_clean();
?>
<main id="main-content" class="wrap inner-page mag-page">
	<?php
	get_template_part(
		'template-parts/ui/crumbs',
		null,
		$is_category_archive ? array() : array(
			'items' => array( __( 'مجله جم', 'jaamstore' ) ),
			'auto'  => false,
		)
	);

	get_template_part(
		'template-parts/ui/page-head',
		null,
		array(
			'title'        => $archive_title,
			'description'  => $archive_description,
			'actions_html' => $head_actions,
		)
	);
	?>

	<nav class="category-strip" aria-label="<?php esc_attr_e( 'موضوعات مجله', 'jaamstore' ); ?>">
		<a href="<?php echo esc_url( $blog_url ); ?>"<?php echo ! $is_category_archive ? ' aria-current="page"' : ''; ?>>
			<?php esc_html_e( 'همه مقاله‌ها', 'jaamstore' ); ?>
		</a>
		<?php foreach ( $strip_terms as $strip_term ) : ?>
			<?php
			$term_url = '';
			if ( function_exists( 'get_term_link' ) ) {
				$term_link = get_term_link( $strip_term );
				$term_url  = is_string( $term_link ) ? $term_link : '';
			}
			$is_active = $queried_term && isset( $strip_term->term_id, $queried_term->term_id )
				&& (int) $strip_term->term_id === (int) $queried_term->term_id;
			?>
			<a href="<?php echo esc_url( $term_url ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( Normalizer::fa( (string) $strip_term->name ) ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<?php if ( $featured_id > 0 ) : ?>
		<div data-jaam-mag-featured>
			<?php
			get_template_part(
				'template-parts/magazine/article-card',
				null,
				array(
					'post_id'  => $featured_id,
					'featured' => true,
				)
			);
			?>
		</div>
	<?php endif; ?>

	<?php if ( have_posts() ) : ?>
		<div class="article-grid" data-jaam-mag-grid>
			<?php
			while ( have_posts() ) :
				the_post();
				$loop_id = get_the_ID();
				if ( $loop_id === $featured_id ) {
					continue;
				}
				get_template_part(
					'template-parts/magazine/article-card',
					null,
					array( 'post_id' => $loop_id )
				);
			endwhile;
			?>
		</div>
		<p class="lookup-state" data-jaam-mag-noresult hidden>
			<?php esc_html_e( 'مقاله‌ای با این عبارت در این صفحه پیدا نشد.', 'jaamstore' ); ?>
		</p>

		<?php
		$max_pages = isset( $wp_query->max_num_pages ) ? (int) $wp_query->max_num_pages : 1;
		if ( $max_pages > 1 && function_exists( 'get_pagenum_link' ) ) :
			?>
			<nav class="pages-links" aria-label="<?php esc_attr_e( 'صفحه‌بندی', 'jaamstore' ); ?>">
				<?php if ( $archive_page > 1 ) : ?>
					<a href="<?php echo esc_url( get_pagenum_link( $archive_page - 1 ) ); ?>" aria-label="<?php esc_attr_e( 'صفحه قبل', 'jaamstore' ); ?>">
						<?php echo Icons::get( 'chevron-right', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
				<?php endif; ?>
				<?php foreach ( ArchivePresenter::pager_items( $archive_page, $max_pages ) as $item ) : ?>
					<?php if ( '…' === $item ) : ?>
						<span>…</span>
					<?php else : ?>
						<a href="<?php echo esc_url( get_pagenum_link( (int) $item ) ); ?>"<?php echo (int) $item === $archive_page ? ' aria-current="page"' : ''; ?>>
							<?php echo esc_html( Normalizer::fa( (string) $item ) ); ?>
						</a>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( $archive_page < $max_pages ) : ?>
					<a href="<?php echo esc_url( get_pagenum_link( $archive_page + 1 ) ); ?>" aria-label="<?php esc_attr_e( 'صفحه بعد', 'jaamstore' ); ?>">
						<?php echo Icons::get( 'chevron-left', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
				<?php endif; ?>
			</nav>
		<?php endif; ?>

	<?php else : ?>
		<?php
		ob_start();
		?>
		<a href="<?php echo esc_url( $blog_url ); ?>" class="button yellow">
			<?php esc_html_e( 'همه مقاله‌ها', 'jaamstore' ); ?>
		</a>
		<?php
		$empty_button = (string) ob_get_clean();
		get_template_part(
			'template-parts/ui/empty-state',
			null,
			array(
				'icon'          => 'search-x',
				'title'         => __( 'مقاله‌ای پیدا نشد', 'jaamstore' ),
				'text'          => __( 'موضوع یا عبارت جستجو را تغییر دهید.', 'jaamstore' ),
				'children_html' => $empty_button,
			)
		);
		?>
	<?php endif; ?>
</main>
