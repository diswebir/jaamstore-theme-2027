<?php
/**
 * Template Name: علاقه‌مندی‌ها
 *
 * صفحه «علاقه‌مندی‌ها» (WishlistPage رفرنس — orders.tsx).
 *
 * پوسته سمت سرور؛ گرید با `assets/js/orders.js` از state پر می‌شود (ترتیب:
 * معکوس افزودن، عین رفرنس). حالت خالی + ریل «پیشنهادهای جم» سمت سرور است و
 * JS بر اساس state آن‌ها را جابه‌جا می‌کند.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

get_header();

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

ob_start();
?>
<span class="count" data-jaam-wishlist-count><?php echo esc_html( Normalizer::fa( '0' ) ); ?> <?php esc_html_e( 'محصول', 'jaamstore' ); ?></span>
<?php
$head_actions = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'علاقه‌مندی‌ها', 'jaamstore' ) ),
				'auto'  => false,
			)
		);

		get_template_part(
			'template-parts/ui/page-head',
			null,
			array(
				'title'        => __( 'علاقه‌مندی‌ها', 'jaamstore' ),
				'actions_html' => $head_actions,
			)
		);
		?>

		<div class="wrap inner-page lookup-state" data-jaam-wishlist-waiting role="status">
			<?php echo Icons::get( 'loader-circle', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			<?php esc_html_e( 'در حال دریافت اطلاعات…', 'jaamstore' ); ?>
		</div>

		<div class="product-grid" data-jaam-wishlist-grid hidden></div>

		<div data-jaam-wishlist-empty hidden>
			<?php
			get_template_part(
				'template-parts/ui/empty-state',
				null,
				array(
					'icon'  => 'heart',
					'title' => __( 'لیست علاقه‌مندی‌ها خالی است', 'jaamstore' ),
					'text'  => __( 'با انتخاب قلب روی کارت هر محصول، آن را اینجا نگه دارید.', 'jaamstore' ),
				)
			);

			get_template_part(
				'template-parts/catalog/product-rail',
				null,
				array(
					'title'    => __( 'پیشنهادهای جم', 'jaamstore' ),
					'products' => $suggestions,
				)
			);
			?>
		</div>
	</div>
</main>

<?php get_footer(); ?>
