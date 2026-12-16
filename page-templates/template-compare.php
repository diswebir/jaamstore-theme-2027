<?php
/**
 * Template Name: مقایسه محصولات
 *
 * jaamstore — مقایسهٔ پیشرفتهٔ ۴ ستونه (فاز ۶).
 * سرور: ساختار صفحه، حالت شروع، ریل پیشنهادها و مودال انتخابگر.
 * کلاینت (`compare.js`): جدول تطبیقی، جستجوی زنده و state مقایسه.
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

$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );

// پیشنهادهای مقایسه: محصولات واقعی موجود (بدون هاردکد).
$suggest = CollectionQuery::query(
	array(
		'per_page' => 8,
		'facets'   => false,
	)
);

// دسته‌های مادر واقعی برای فیلتر مودال.
$parents = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'parent'     => 0,
	)
);
if ( ! is_array( $parents ) || is_wp_error( $parents ) ) {
	$parents = array();
}

$picker_content  = '<div class="picker-form">';
$picker_content .= '<label class="input-search">' . Icons::get( 'Search', 20 )
	. '<input type="search" data-picker-search placeholder="' . esc_attr__( 'نام مدل یا برند را بنویسید', 'jaamstore' )
	. '" aria-label="' . esc_attr__( 'جستجوی محصول برای مقایسه', 'jaamstore' ) . '"></label>';
$picker_content .= '<select aria-label="' . esc_attr__( 'دسته محصول', 'jaamstore' ) . '" data-picker-category>';
$picker_content .= '<option value="">' . esc_html__( 'همه دسته‌ها', 'jaamstore' ) . '</option>';
foreach ( $parents as $term ) {
	$picker_content .= '<option value="' . esc_attr( (string) $term->slug ) . '">' . esc_html( (string) $term->name ) . '</option>';
}
$picker_content .= '</select></div>';
$picker_content .= '<div class="picker-items" data-picker-items></div>';
$picker_content .= '<div class="picker-end"><span data-picker-count>۰ از ۴ محصول</span><div data-picker-pager></div></div>';
?>
<div class="wrap inner-page comparison-page">
	<?php get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => array( __( 'مقایسه محصولات', 'jaamstore' ) ) ) ); ?>

	<?php
	get_template_part(
		'template-parts/ui/page-head',
		null,
		array(
			'title'       => __( 'مقایسه پیشرفته محصولات', 'jaamstore' ),
			'description' => __( 'حداکثر ۴ محصول را انتخاب کنید و مشخصات آن‌ها را کنار هم ببینید.', 'jaamstore' ),
			'actions'     => '<div class="comp-buttons" data-compare-actions hidden></div>',
		)
	);
	?>

	<section class="compare-start" data-compare-start>
		<button type="button" data-picker-open data-modal-open="jaam-compare-picker">
			<span><?php echo Icons::get( 'Plus', 24 ); // phpcs:ignore ?></span>
			<strong><?php esc_html_e( 'انتخاب محصول اول', 'jaamstore' ); ?></strong>
			<small><?php esc_html_e( 'جستجو و افزودن', 'jaamstore' ); ?></small>
		</button>
		<div><?php echo Icons::get( 'ArrowRightLeft', 24 ); // phpcs:ignore ?></div>
		<button type="button" data-picker-open data-modal-open="jaam-compare-picker">
			<span><?php echo Icons::get( 'Plus', 24 ); // phpcs:ignore ?></span>
			<strong><?php esc_html_e( 'انتخاب محصول دوم', 'jaamstore' ); ?></strong>
			<small><?php esc_html_e( 'جستجو و افزودن', 'jaamstore' ); ?></small>
		</button>
	</section>

	<div data-compare-board hidden></div>

	<?php if ( $suggest['products'] ) : ?>
		<div data-compare-suggest>
			<?php
			get_template_part(
				'template-parts/home/product-rail',
				null,
				array(
					'rail'       => array(
						'title'    => __( 'پیشنهادهای مقایسه', 'jaamstore' ),
						'icon'     => 'ArrowRightLeft',
						'url'      => $shop_url,
						'label'    => __( 'مشاهده همه', 'jaamstore' ),
						'products' => $suggest['products'],
					),
					'empty_hint' => false,
				)
			);
			?>
		</div>
	<?php endif; ?>

	<?php
	get_template_part(
		'template-parts/ui/modal',
		null,
		array(
			'id'      => 'jaam-compare-picker',
			'title'   => __( 'انتخاب محصول برای مقایسه', 'jaamstore' ),
			'content' => $picker_content,
			'size'    => 'wide',
			'class'   => 'picker',
		)
	);
	?>
</div>
<?php
get_footer();
