<?php
/**
 * Single capability matrix (plan 02/01 §7.1 — the only role matrix
 * in the plan). Closed native-capability list for jaam_shop_manager:
 * anything outside it is denied, including a copy of WooCommerce's
 * shop_manager role. Field-level sensitive settings require
 * manage_options exactly (§7.1).
 */

declare(strict_types=1);

namespace JaamStoreCore\Roles;

final class CapabilityMatrix
{
	public const ROLE = 'jaam_shop_manager';

	/** Custom jaam_* capabilities the seller holds. */
	public const SELLER_JAAM_CAPS = [
		'jaam_manage_storefront', 'jaam_edit_prices',
		'jaam_manage_orders', 'jaam_upload_logo_svg',
	];

	/** All jaam_* capabilities; administrator holds every one (§7.1). */
	public const ALL_JAAM_CAPS = [
		'jaam_manage_storefront', 'jaam_edit_prices', 'jaam_manage_orders',
		'jaam_refund_orders', 'jaam_upload_logo_svg', 'jaam_manage_redirects',
	];

	/**
	 * Closed native list (§7.1 table). Deliberately absent: every
	 * delete_* product/coupon/comment/media cap, manage_options,
	 * manage_woocommerce, edit_users, unfiltered_html, delete_posts,
	 * delete_pages, edit_others_posts.
	 */
	public const SELLER_NATIVE_CAPS = [
		'read',
		// Product & category (+ private/draft of others, §7.1).
		'edit_products', 'edit_published_products', 'edit_others_products',
		'read_private_products', 'edit_private_products', 'publish_products',
		'assign_product_terms', 'edit_product_terms',
		// Media upload (SVG only via logo field + jaam_upload_logo_svg).
		'upload_files',
		// Orders (refund stays admin-only via jaam_refund_orders).
		'edit_shop_orders', 'edit_others_shop_orders',
		// Coupons (caps enforced in core save handler, JS-P2-T56).
		'edit_shop_coupons', 'edit_published_shop_coupons',
		'edit_others_shop_coupons', 'edit_private_shop_coupons',
		'publish_shop_coupons', 'read_private_shop_coupons',
		// Product reviews only (meta-cap guard, JS-P2-T55).
		'moderate_comments',
		// Limited content: own magazine article + FAQ/service page.
		'edit_posts', 'edit_published_posts', 'publish_posts',
		'edit_pages', 'edit_published_pages', 'edit_others_pages',
	];

	/** @return string[] exact capability set granted to the seller role */
	public static function seller_caps(): array
	{
		return array_merge(self::SELLER_JAAM_CAPS, self::SELLER_NATIVE_CAPS);
	}

	/**
	 * Action matrix (§7.1 rows) for panel/handler checks.
	 * Values: capability required, or 'manage_options', or null=denied
	 * for seller. Administrator (manage_options) may do everything
	 * except where a jaam_* cap is named, which admin also holds.
	 *
	 * @return array<string, array{admin: string, seller: ?string}>
	 */
	public static function matrix(): array
	{
		$admin = 'manage_options';
		return [
			'view_dashboard'        => ['admin' => $admin, 'seller' => 'jaam_manage_storefront'],
			'edit_storefront'       => ['admin' => $admin, 'seller' => 'jaam_manage_storefront'],
			'edit_attribute_mapping' => ['admin' => $admin, 'seller' => 'jaam_manage_storefront'],
			'bulk_prices'           => ['admin' => $admin, 'seller' => 'jaam_edit_prices'],
			'price_anomaly_override' => ['admin' => $admin, 'seller' => null],
			'manage_orders'         => ['admin' => $admin, 'seller' => 'jaam_manage_orders'],
			'cancel_order'          => ['admin' => $admin, 'seller' => 'jaam_manage_orders'],
			'refund_order'          => ['admin' => 'jaam_refund_orders', 'seller' => null],
			'export_customers'      => ['admin' => $admin, 'seller' => null],
			'edit_coupons'          => ['admin' => $admin, 'seller' => 'edit_shop_coupons'],
			'delete_coupon'         => ['admin' => $admin, 'seller' => null],
			'edit_products'         => ['admin' => $admin, 'seller' => 'edit_products'],
			'trash_product'         => ['admin' => $admin, 'seller' => 'edit_products'],
			'empty_trash'           => ['admin' => $admin, 'seller' => null],
			'delete_product'        => ['admin' => $admin, 'seller' => null],
			'upload_media'          => ['admin' => $admin, 'seller' => 'upload_files'],
			'upload_logo_svg'       => ['admin' => 'jaam_upload_logo_svg', 'seller' => 'jaam_upload_logo_svg'],
			'edit_own_article'      => ['admin' => $admin, 'seller' => 'edit_posts'],
			'edit_service_page'     => ['admin' => $admin, 'seller' => 'edit_pages'],
			'raw_symbol_html'       => ['admin' => $admin, 'seller' => null],
			'view_order_settings'   => ['admin' => $admin, 'seller' => 'jaam_manage_orders'],
			'change_order_settings' => ['admin' => $admin, 'seller' => null],
			'export_settings'       => ['admin' => $admin, 'seller' => null],
			'import_settings'       => ['admin' => $admin, 'seller' => null],
			'rollback_revision'     => ['admin' => $admin, 'seller' => null],
			'reset_settings'        => ['admin' => $admin, 'seller' => null],
			'system_pages_and_cache' => ['admin' => $admin, 'seller' => null],
			'manage_users'          => ['admin' => $admin, 'seller' => null],
			'view_customers_reports' => ['admin' => $admin, 'seller' => null],
			'moderate_product_reviews' => ['admin' => $admin, 'seller' => 'moderate_comments'],
			'delete_comment'        => ['admin' => $admin, 'seller' => null],
			'delete_category'       => ['admin' => $admin, 'seller' => null],
			'delete_media'          => ['admin' => $admin, 'seller' => null],
			'woocommerce_settings'  => ['admin' => $admin, 'seller' => null],
			'privacy_requests'      => ['admin' => $admin, 'seller' => null],
			'manage_redirects'      => ['admin' => 'jaam_manage_redirects', 'seller' => null],
			'apply_held_prices'     => ['admin' => $admin, 'seller' => null],
			'confirm_contact_change' => ['admin' => $admin, 'seller' => 'jaam_manage_storefront'],
			'edit_shop_settings'    => ['admin' => $admin, 'seller' => null],
		];
	}

	/** Whether a capability set may perform an action (server-side check). */
	public static function allows(array $caps, string $action): bool
	{
		$row = self::matrix()[$action] ?? null;
		if (null === $row) {
			return false;
		}
		if (in_array('manage_options', $caps, true)) {
			return in_array($row['admin'], $caps, true) || 'manage_options' === $row['admin'];
		}
		// A named jaam_* admin cap (jaam_refund_orders,
		// jaam_manage_redirects) grants its holder directly:
		// the refund ruling is "without jaam_refund_orders",
		// not "without manage_options" (fix round 2).
		if ('manage_options' !== $row['admin']
			&& in_array($row['admin'], $caps, true)) {
			return true;
		}
		return null !== $row['seller'] && in_array($row['seller'], $caps, true);
	}

	/**
	 * Panel tab -> matrix action (fix round 2, architect B1: the
	 * tab->capability truth lived in Panel, CoreOptions fallback
	 * and here, and they disagreed on the shop tab). This map is
	 * the single source; theme code must derive from it. Tab 5
	 * schema fields are attribute mapping/storefront (the bulk
	 * price editor inside it is the separate bulk_prices action);
	 * tab 6 save is change_order_settings (seller: view only);
	 * tab 7 is system_pages_and_cache (seller: denied).
	 *
	 * @return array<string,string>
	 */
	public static function tabActions(): array
	{
		return [
			'identity' => 'edit_storefront',
			'contact'  => 'edit_storefront',
			'header'   => 'edit_storefront',
			'home'     => 'edit_storefront',
			'shop'     => 'edit_attribute_mapping',
			'orders'   => 'change_order_settings',
			'tools'    => 'system_pages_and_cache',
		];
	}

	/**
	 * Capability required to save a panel tab, derived from the
	 * matrix row (never a second hand-written list). Unknown tab
	 * fails closed to manage_options.
	 */
	public static function tabSaveCapability(string $tab): string
	{
		$action = self::tabActions()[$tab] ?? null;
		if (null === $action) {
			return 'manage_options';
		}
		return self::matrix()[$action]['seller'] ?? 'manage_options';
	}

	/** @param string[] $caps */
	public static function canSaveTab(array $caps, string $tab): bool
	{
		$action = self::tabActions()[$tab] ?? null;
		return null !== $action && self::allows($caps, $action);
	}

	/**
	 * Panel tab -> VIEW action (fix round 4, security §3.8):
	 * viewing is not saving. The lazy-tab endpoint gated only
	 * on "any panel view capability", so a custom single-cap
	 * user (e.g. only jaam_manage_storefront) could fetch the
	 * orders tab HTML with its read-only sensitive values
	 * (notification recipients) and the tools tab. View truth
	 * per tab: storefront tabs view with the storefront row,
	 * orders views with view_order_settings (seller holds
	 * jaam_manage_orders; saving stays admin). Tools views
	 * with view_dashboard: for a non-admin that HTML is the
	 * onboarding checklist plus an admin-only hint (the
	 * sensitive tools/revisions/export markup is gated to
	 * manage_options inside the renderer, and running a tool
	 * stays system_pages_and_cache). Unknown tab has no view
	 * action and is denied for everyone.
	 *
	 * @return array<string,string>
	 */
	public static function tabViewActions(): array
	{
		return [
			'identity' => 'view_dashboard',
			'contact'  => 'view_dashboard',
			'header'   => 'view_dashboard',
			'home'     => 'view_dashboard',
			'shop'     => 'view_dashboard',
			'orders'   => 'view_order_settings',
			'tools'    => 'view_dashboard',
		];
	}

	/**
	 * Capability required to VIEW a panel tab, derived from
	 * the matrix row. Unknown tab fails closed to
	 * manage_options (canViewTab still denies it outright).
	 */
	public static function tabViewCapability(string $tab): string
	{
		$action = self::tabViewActions()[$tab] ?? null;
		if (null === $action) {
			return 'manage_options';
		}
		return self::matrix()[$action]['seller'] ?? 'manage_options';
	}

	/** @param string[] $caps */
	public static function canViewTab(array $caps, string $tab): bool
	{
		$action = self::tabViewActions()[$tab] ?? null;
		if (null === $action) {
			return false;
		}
		if (self::allows($caps, $action)) {
			return true;
		}
		// The shop tab also hosts the bulk price editor: a
		// price-only user views it through bulk_prices (the
		// editor endpoint re-checks that row itself).
		return 'shop' === $tab && self::allows($caps, 'bulk_prices');
	}

	/**
	 * allows() for the current WordPress user: gathers the caps
	 * the matrix can name through current_user_can() so production
	 * handlers check the matrix, not a scattered cap literal
	 * (architect B1: allows() had zero production callers).
	 */
	public static function currentUserAllows(string $action): bool
	{
		if (!function_exists('current_user_can')) {
			return false;
		}
		$named = ['manage_options'];
		foreach (self::matrix() as $row) {
			$named[] = $row['admin'];
			if (null !== $row['seller']) {
				$named[] = $row['seller'];
			}
		}
		$caps = [];
		foreach (array_unique($named) as $cap) {
			if (current_user_can($cap)) {
				$caps[] = $cap;
			}
		}
		return self::allows($caps, $action);
	}
}
