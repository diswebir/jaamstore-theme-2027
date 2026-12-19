<?php
/**
 * Template Name: مقایسه محصولات
 *
 * صفحه «مقایسه پیشرفته محصولات» (ComparePage رفرنس — compare.tsx).
 *
 * پوسته سمت سرور است: برد مقایسه با `assets/js/compare.js` از اندپوینت
 * `GET /jaamstore/v1/compare` پر می‌شود (گروه‌بندی/تفاوت‌ها/کمترین قیمت سمت
 * سرور از `CompareData`)؛ حالت خالی، دکمه‌های سرتیتر و مودال پیکر همین‌جا
 * رندر می‌شوند و JS آن‌ها را با state واقعی به‌روز می‌کند. ریل «پیشنهادهای
 * مقایسه» سمت سرور با محصولات شاخص پر می‌شود و JS محصولات داخل مقایسه را
 * از آن پنهان می‌کند.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\CollectionQuery;
use JaamStore\UI\Icons;

get_header();

$shop_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/shop' );
if ( '' === $shop_url ) {
	$shop_url = home_url( '/shop' );
}

$suggestions_result = CollectionQuery::query(
	array(
		'source' => 'featured',
		'limit'  => 10,
		'page'   => 1,
	)
);
$suggestions        = isset( $suggestions_result['products'] ) && is_array( $suggestions_result['products'] )
	? $suggestions_result['products']
	: array();

// دسته‌های سطح اول برای select پیکر (عین رفرنس: همه دسته‌ها + خانواده‌ها).
$picker_categories = array();
if ( function_exists( 'get_terms' ) ) {
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'parent'     => 0,
			'hide_empty' => false,
			'orderby'    => 'term_order',
		)
	);
	if ( is_array( $terms ) && ! ( function_exists( 'is_wp_error' ) && is_wp_error( $terms ) ) ) {
		foreach ( $terms as $compare_term ) {
			$picker_categories[] = array(
				'slug' => (string) $compare_term->slug,
				'name' => (string) $compare_term->name,
			);
		}
	}
}

ob_start();
?>
<div class="comp-buttons" data-jaam-compare-actions hidden>
	<button type="button" class="text-action" data-jaam-compare-clear>
		<?php echo Icons::get( 'trash-2', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<?php esc_html_e( 'پاک کردن همه', 'jaamstore' ); ?>
	</button>
	<button type="button" class="button yellow" data-jaam-compare-addpick data-jaam-compare-pick>
		<?php echo Icons::get( 'plus', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<?php esc_html_e( 'افزودن محصول', 'jaamstore' ); ?>
	</button>
</div>
<?php
$head_actions = (string) ob_get_clean();

ob_start();
?>
<div class="picker-form">
	<label class="input-search">
		<?php echo Icons::get( 'search', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<input
			type="search"
			data-jaam-picker-search
			placeholder="<?php esc_attr_e( 'نام مدل یا برند را بنویسید', 'jaamstore' ); ?>"
			aria-label="<?php esc_attr_e( 'جستجوی محصول برای مقایسه', 'jaamstore' ); ?>"
		>
	</label>
	<select data-jaam-picker-category aria-label="<?php esc_attr_e( 'دسته محصول', 'jaamstore' ); ?>">
		<option value=""><?php esc_html_e( 'همه دسته‌ها', 'jaamstore' ); ?></option>
		<?php foreach ( $picker_categories as $picker_cat ) : ?>
			<option value="<?php echo esc_attr( $picker_cat['slug'] ); ?>"><?php echo esc_html( $picker_cat['name'] ); ?></option>
		<?php endforeach; ?>
	</select>
</div>
<div class="picker-items" data-jaam-picker-items></div>
<div class="picker-end">
	<span data-jaam-picker-count>۰ از ۴ محصول</span>
	<div data-jaam-picker-pager hidden>
		<button type="button" class="icon-button" data-jaam-picker-prev aria-label="<?php esc_attr_e( 'صفحه قبلی محصولات', 'jaamstore' ); ?>">
			<?php echo Icons::get( 'chevron-right', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
		<span data-jaam-picker-page-label>۱</span>
		<button type="button" class="icon-button" data-jaam-picker-next aria-label="<?php esc_attr_e( 'صفحه بعدی محصولات', 'jaamstore' ); ?>">
			<?php echo Icons::get( 'chevron-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
	</div>
</div>
<?php
$picker_content = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page comparison-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'مقایسه محصولات', 'jaamstore' ) ),
				'auto'  => false,
			)
		);

		get_template_part(
			'template-parts/ui/page-head',
			null,
			array(
				'title'        => __( 'مقایسه پیشرفته محصولات', 'jaamstore' ),
				'description'  => __( 'حداکثر ۴ محصول را انتخاب کنید و مشخصات آن‌ها را کنار هم ببینید.', 'jaamstore' ),
				'actions_html' => $head_actions,
			)
		);
		?>

		<div data-jaam-compare-board hidden></div>

		<section class="compare-start" data-jaam-compare-empty>
			<button type="button" data-jaam-compare-pick>
				<span><?php echo Icons::get( 'plus', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?></span>
				<strong><?php esc_html_e( 'انتخاب محصول اول', 'jaamstore' ); ?></strong>
				<small><?php esc_html_e( 'جستجو و افزودن', 'jaamstore' ); ?></small>
			</button>
			<div><?php echo Icons::get( 'arrow-right-left', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?></div>
			<button type="button" data-jaam-compare-pick>
				<span><?php echo Icons::get( 'plus', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?></span>
				<strong><?php esc_html_e( 'انتخاب محصول دوم', 'jaamstore' ); ?></strong>
				<small><?php esc_html_e( 'جستجو و افزودن', 'jaamstore' ); ?></small>
			</button>
		</section>

		<div data-jaam-compare-suggestions>
			<?php
			get_template_part(
				'template-parts/catalog/product-rail',
				null,
				array(
					'title'    => __( 'پیشنهادهای مقایسه', 'jaamstore' ),
					'products' => $suggestions,
				)
			);
			?>
		</div>
	</div>
</main>

<?php
get_template_part(
	'template-parts/ui/modal',
	null,
	array(
		'id'           => 'jaam-compare-picker',
		'title'        => __( 'انتخاب محصول برای مقایسه', 'jaamstore' ),
		'class'        => 'picker',
		'content_html' => $picker_content,
	)
);

get_footer();
