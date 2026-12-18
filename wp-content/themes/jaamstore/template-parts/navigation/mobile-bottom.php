<?php
/**
 * Fixed mobile bottom bar: home, categories (opens drawer), compare,
 * cart, account — with live badges and aria-current on the active tab.
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$currentId = get_queried_object_id();
$isHome    = is_front_page();
$isCats    = (function_exists('is_shop') && (is_shop() || is_product_taxonomy()))
    || (is_page() && $currentId === (int) get_option('jaam_page_categories'));
$isCompare = is_page() && $currentId === (int) get_option('jaam_page_compare');
$isCart    = is_page() && in_array(
    $currentId,
    [(int) get_option('woocommerce_cart_page_id'), (int) get_option('woocommerce_checkout_page_id')],
    true
);
$isAccount = is_page() && $currentId === (int) get_option('woocommerce_myaccount_page_id');
?>
<nav class="mobile-bottom" aria-label="دسترسی سریع">
	<a href="<?php echo esc_url(home_url('/')); ?>"<?php echo $isHome ? ' aria-current="page"' : ''; ?>>
		<?php echo Icons::get('home', 22); ?>
		خانه
	</a>
	<button type="button" data-drawer-open aria-label="دسته‌بندی کالاها"<?php echo $isCats ? ' aria-current="page"' : ''; ?>>
		<?php echo Icons::get('layout-grid', 22); ?>
		دسته‌بندی
	</button>
	<a href="<?php echo esc_url(jaam_page_url('compare')); ?>"<?php echo $isCompare ? ' aria-current="page"' : ''; ?>>
		<span>
			<?php echo Icons::get('arrow-right-left', 22); ?>
			<i data-count="compare" hidden></i>
		</span>
		مقایسه
	</a>
	<a href="<?php echo esc_url(jaam_page_url('cart')); ?>"<?php echo $isCart ? ' aria-current="page"' : ''; ?>>
		<span>
			<?php echo Icons::get('shopping-cart', 22); ?>
			<i data-count="cart"></i>
		</span>
		سبد خرید
	</a>
	<a href="<?php echo esc_url(jaam_page_url('my_account')); ?>"<?php echo $isAccount ? ' aria-current="page"' : ''; ?>>
		<?php echo Icons::get('user-round', 22); ?>
		حساب من
	</a>
</nav>
