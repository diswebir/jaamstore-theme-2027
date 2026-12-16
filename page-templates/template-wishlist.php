<?php
/**
 * Template Name: علاقه‌مندی‌ها
 *
 * jaamstore — گید علاقه‌مندی‌ها (فاز ۶).
 * سرور: ساختار، شمارندهٔ اولیه، حالت خالی و ریل پیشنهادها؛
 * کلاینت (`store.js` + `orders.js`) گید را از state پر می‌کند.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\CollectionQuery;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$suggest = CollectionQuery::query(
	array(
		'per_page' => 8,
		'facets'   => false,
	)
);
?>
<div class="wrap inner-page wishlist-page">
	<?php get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => array( __( 'علاقه‌مندی‌ها', 'jaamstore' ) ) ) ); ?>

	<?php
	get_template_part(
		'template-parts/ui/page-head',
		null,
		array(
			'title'   => __( 'علاقه‌مندی‌ها', 'jaamstore' ),
			'actions' => '<span class="count" data-wishlist-count>۰ محصول</span>',
		)
	);
	?>

	<div class="product-grid" data-wishlist-grid hidden></div>

	<div data-wishlist-empty>
		<?php
		get_template_part(
			'template-parts/ui/empty-state',
			null,
			array(
				'icon'  => 'Heart',
				'title' => __( 'لیست علاقه‌مندی‌ها خالی است', 'jaamstore' ),
				'text'  => __( 'با انتخاب قلب روی کارت هر محصول، آن را اینجا نگه دارید.', 'jaamstore' ),
			)
		);
		?>
	</div>

	<?php if ( $suggest['products'] ) : ?>
		<div data-wishlist-suggest>
			<?php
			get_template_part(
				'template-parts/home/product-rail',
				null,
				array(
					'rail'       => array(
						'title'    => __( 'پیشنهادهای جم', 'jaamstore' ),
						'icon'     => 'Sparkles',
						'url'      => MegaMenuResolver::url( '/shop' ),
						'label'    => __( 'مشاهده همه', 'jaamstore' ),
						'products' => $suggest['products'],
					),
					'empty_hint' => false,
				)
			);
			?>
		</div>
	<?php endif; ?>
</div>
<?php
get_footer();
