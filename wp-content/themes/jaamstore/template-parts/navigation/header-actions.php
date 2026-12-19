<?php
/**
 * Header actions (JS-P4-T02; plan 04/01 §3.1.4).
 * Account / wishlist / cart with Persian counter badges. Badge shows
 * only when count > 0; the accessible name is textual («سبد خرید،
 * ۳ کالا»), never just the number on the icon. URLs are canonical:
 * core jaam_page_url() when present, else ShellNav::pageUrl()
 * (Woo permalinks / live page slug) — never an alias, never a
 * hard-coded slug that breaks when the admin renames a page.
 * Counts: cart from WooCommerce server data until the phase-6 store
 * lands; wishlist via the jaamstore_wishlist_count filter (phase 6).
 * Badges carry data-jaam-badge so live stores can update in place.
 *
 * @param array{account_url?: string, wishlist_url?: string,
 *              cart_url?: string, cart_count?: int,
 *              wishlist_count?: int} $args
 */

declare(strict_types=1);

use JaamStore\Navigation\ShellNav;
use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_page_url = static function (string $key, $override): string {
	if (is_string($override) && '' !== trim($override)) {
		return trim($override);
	}
	if (function_exists('jaam_page_url')) {
		$url = jaam_page_url($key);
		if (is_string($url) && '' !== $url) {
			return $url;
		}
	}
	if (class_exists(ShellNav::class)) {
		return ShellNav::pageUrl($key);
	}
	return function_exists('home_url') ? home_url('/' . $key . '/') : '/' . $key . '/';
};

$jaam_fa = static function (int $count): string {
	return strtr((string) $count, [
		'0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
		'5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
	]);
};

$jaam_cart_count = $args['cart_count'] ?? null;
if (!is_int($jaam_cart_count)) {
	$jaam_cart_count = 0;
	if (function_exists('WC') && WC() && isset(WC()->cart) && WC()->cart) {
		$jaam_cart_count = (int) WC()->cart->get_cart_contents_count();
	}
}
$jaam_wishlist_count = $args['wishlist_count'] ?? null;
if (!is_int($jaam_wishlist_count)) {
	$jaam_wishlist_count = function_exists('apply_filters')
		? (int) apply_filters('jaamstore_wishlist_count', 0) : 0;
}
$jaam_cart_count     = max(0, $jaam_cart_count);
$jaam_wishlist_count = max(0, $jaam_wishlist_count);

$jaam_account_label = __('حساب کاربری', 'jaamstore');
$jaam_wishlist_label = $jaam_wishlist_count > 0
	? sprintf(
		/* translators: %s: wishlist item count in Persian digits. */
		__('علاقه‌مندی‌ها، %s کالا', 'jaamstore'),
		$jaam_fa($jaam_wishlist_count)
	)
	: __('علاقه‌مندی‌ها', 'jaamstore');
$jaam_cart_label = $jaam_cart_count > 0
	? sprintf(
		/* translators: %s: cart item count in Persian digits. */
		__('سبد خرید، %s کالا', 'jaamstore'),
		$jaam_fa($jaam_cart_count)
	)
	: __('سبد خرید', 'jaamstore');
?>
<div class="header-actions">
	<a class="account-link" href="<?php echo esc_url($jaam_page_url('my_account', $args['account_url'] ?? null)); ?>">
		<?php echo Icons::get('user-round', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
		<span><?php echo esc_html($jaam_account_label); ?></span>
	</a>
	<span class="action-divider" aria-hidden="true"></span>
	<a class="icon-button counter-link" href="<?php echo esc_url($jaam_page_url('wishlist', $args['wishlist_url'] ?? null)); ?>" aria-label="<?php echo esc_attr($jaam_wishlist_label); ?>">
		<?php echo Icons::get('heart', 23); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
		<?php // Always rendered (hidden at 0): the client Store
		// fills the guest wishlist count after GET /state —
		// no server filter exists for guests (fix round 1/6). ?>
		<i data-jaam-badge="wishlist" aria-hidden="true"<?php echo $jaam_wishlist_count > 0 ? '' : ' hidden'; ?>><?php echo esc_html($jaam_fa($jaam_wishlist_count)); ?></i>
	</a>
	<a class="icon-button counter-link" href="<?php echo esc_url($jaam_page_url('cart', $args['cart_url'] ?? null)); ?>" aria-label="<?php echo esc_attr($jaam_cart_label); ?>">
		<?php echo Icons::get('shopping-cart', 23); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
		<i data-jaam-badge="cart" aria-hidden="true"<?php echo $jaam_cart_count > 0 ? '' : ' hidden'; ?>><?php echo esc_html($jaam_fa($jaam_cart_count)); ?></i>
	</a>
</div>
