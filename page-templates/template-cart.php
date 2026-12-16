<?php
/**
 * Template Name: سبد خرید جم استور
 *
 * jaamstore — سبد خرید با مراحل ۳گانه (فاز ۶).
 * سرور: نوار مراحل، مهارکننده‌های رندر سمت کلاینت، خلاصهٔ استیکی و
 * حالت خالی + پیشنهادها؛ `orders.js` آیتم‌ها را از state می‌سازد.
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

$has_items = true; // بدون JS هم ساختار مراحل/خلاصه دیده می‌شود.
$suggest   = CollectionQuery::query(
	array(
		'per_page' => 8,
		'facets'   => false,
	)
);
$checkout_url = MegaMenuResolver::url( '/checkout' );
$shop_url     = MegaMenuResolver::url( '/shop' );
?>
<div class="wrap inner-page order-page">
	<?php get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => array( __( 'سبد خرید', 'jaamstore' ) ) ) ); ?>

	<ol class="order-steps" data-order-steps data-step="0">
		<li class="complete" aria-current="step"><span>۱</span><?php esc_html_e( 'سبد خرید', 'jaamstore' ); ?></li>
		<li><span>۲</span><?php esc_html_e( 'مشخصات تحویل', 'jaamstore' ); ?></li>
		<li><span>۳</span><?php esc_html_e( 'ثبت درخواست', 'jaamstore' ); ?></li>
	</ol>

	<?php
	get_template_part(
		'template-parts/ui/page-head',
		null,
		array(
			'title'   => __( 'سبد خرید شما', 'jaamstore' ),
			'actions' => '<a class="text-action" href="' . esc_url( $shop_url ) . '">' . esc_html__( 'ادامه خرید', 'jaamstore' ) . Icons::get( 'ArrowLeft', 17 ) . '</a>',
		)
	);
	?>

	<div class="order-layout" data-cart-layout>
		<div class="cart-items" data-cart-items>
			<p class="lookup-state" role="status"><?php esc_html_e( 'در حال دریافت اطلاعات…', 'jaamstore' ); ?></p>
		</div>

		<aside class="summary-wrap">
			<div class="summary-box">
				<h2><?php esc_html_e( 'خلاصه سفارش', 'jaamstore' ); ?></h2>
				<div data-cart-preview></div>
				<div class="cost-line">
					<span><?php esc_html_e( 'تعداد کالاها', 'jaamstore' ); ?></span>
					<b data-cart-qty>۰ عدد</b>
				</div>
				<div class="cost-line">
					<span><?php esc_html_e( 'هزینه ارسال', 'jaamstore' ); ?></span>
					<b><?php esc_html_e( 'پس از هماهنگی', 'jaamstore' ); ?></b>
				</div>
				<div class="cost-line total-line">
					<span><?php esc_html_e( 'جمع تقریبی', 'jaamstore' ); ?></span>
					<b class="money" data-cart-total><b>۰</b> <small>تومان</small></b>
				</div>
				<p class="summary-note"><?php echo Icons::get( 'Info', 17 ); // phpcs:ignore ?> <?php esc_html_e( 'به دلیل تغییرات قیمت و موجودی، مبلغ نهایی پس از استعلام مشخص می‌شود.', 'jaamstore' ); ?></p>
				<a class="button yellow" href="<?php echo esc_url( $checkout_url ); ?>" data-cart-checkout>
					<?php esc_html_e( 'ادامه و ثبت درخواست', 'jaamstore' ); ?>
					<?php echo Icons::get( 'ArrowLeft', 19 ); // phpcs:ignore ?>
				</a>
			</div>
			<a class="support-link" href="<?php echo esc_url( 'tel:' . \JaamStore\Admin\ThemeOptions\OptionsSchema::get( 'contact.support_mobile', '' ) ); ?>">
				<?php echo Icons::get( 'Headset', 21 ); // phpcs:ignore ?>
				<span><?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?></span>
				<b dir="ltr"><?php echo esc_html( \JaamStore\Admin\ThemeOptions\OptionsSchema::get( 'contact.support_label', '' ) ); ?></b>
			</a>
		</aside>
	</div>

	<div class="cart-empty" data-cart-empty hidden>
		<?php
		get_template_part(
			'template-parts/ui/empty-state',
			null,
			array(
				'icon'   => 'ShoppingBag',
				'title'  => __( 'سبد خرید شما خالی است', 'jaamstore' ),
				'text'   => __( 'برای ثبت درخواست، ابتدا محصولی به سبد اضافه کنید.', 'jaamstore' ),
				'href'   => $shop_url,
				'action' => __( 'مشاهده محصولات', 'jaamstore' ),
			)
		);
		?>
	</div>

	<?php if ( $suggest['products'] ) : ?>
		<div data-cart-suggest>
			<?php
			get_template_part(
				'template-parts/home/product-rail',
				null,
				array(
					'rail'       => array(
						'title'    => __( 'محصولات پیشنهادی', 'jaamstore' ),
						'icon'     => 'Sparkles',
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
</div>
<?php
get_footer();
