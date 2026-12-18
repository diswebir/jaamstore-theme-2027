<?php
/**
 * jaam_shop_manager role lifecycle (plan 02/01 §7.1): idempotent
 * creation + versioned cap sync on core upgrade (not only
 * activation), deactivation removes only core-granted caps (role
 * stays with read; manually granted caps survive and are reported),
 * uninstall strips jaam_* everywhere and removes the role only when
 * it has no users. Meta-cap guards/refund gates: MetaCapGuard (JS-P2-T55, fix round 1).
 */

declare(strict_types=1);

namespace JaamStoreCore\Roles;

final class ShopManagerRole
{
	public const ROLE_VERSION      = 1;
	public const GRANTED_OPTION    = 'jaam_role_granted_caps';
	public const DISPLAY_NAME      = 'مدیر فروشگاه جم استور';

	/**
	 * Create/sync the role and grant administrator every jaam_* cap.
	 * Idempotent: running twice changes nothing the second time.
	 *
	 * @return array{created: bool, added: string[], removed: string[]}
	 */
	public static function ensure(): array
	{
		$wanted  = CapabilityMatrix::seller_caps();
		$role    = function_exists('get_role') ? get_role(CapabilityMatrix::ROLE) : null;
		$created = false;
		if (null === $role && function_exists('add_role')) {
			$role = add_role(CapabilityMatrix::ROLE, self::DISPLAY_NAME,
				array_fill_keys($wanted, true));
			$created = true;
		}
		$added = [];
		$removed = [];
		if (null !== $role) {
			$current = array_keys(array_filter((array) ($role->capabilities ?? [])));
			foreach ($wanted as $cap) {
				if (!in_array($cap, $current, true)) {
					$role->add_cap($cap);
					$added[] = $cap;
				}
			}
			// Remove only caps core previously granted that left the
			// closed list; manual grants are not ours to revoke here.
			foreach (self::previously_granted() as $cap) {
				if (!in_array($cap, $wanted, true) && in_array($cap, $current, true)) {
					$role->remove_cap($cap);
					$removed[] = $cap;
				}
			}
		}
		$admin = function_exists('get_role') ? get_role('administrator') : null;
		if (null !== $admin) {
			$admin_caps = array_keys(array_filter((array) ($admin->capabilities ?? [])));
			foreach (CapabilityMatrix::ALL_JAAM_CAPS as $cap) {
				if (!in_array($cap, $admin_caps, true)) {
					$admin->add_cap($cap);
				}
			}
		}
		if (function_exists('update_option')) {
			update_option(self::GRANTED_OPTION, [
				'version' => self::ROLE_VERSION, 'caps' => $wanted,
			], false);
		}
		return ['created' => $created, 'added' => $added, 'removed' => $removed];
	}

	/**
	 * Deactivation (§7.1): strip core-granted caps from the seller
	 * (role remains with read), keep manual grants and report them;
	 * administrator jaam_* caps stay (inert without core handlers).
	 *
	 * @return array{removed: string[], manual_kept: string[]}
	 */
	public static function deactivate(): array
	{
		$role = function_exists('get_role') ? get_role(CapabilityMatrix::ROLE) : null;
		if (null === $role) {
			return ['removed' => [], 'manual_kept' => []];
		}
		$granted = self::previously_granted();
		if ([] === $granted) {
			$granted = CapabilityMatrix::seller_caps();
		}
		$removed = [];
		foreach ($granted as $cap) {
			if ('read' !== $cap && !empty($role->capabilities[$cap])) {
				$role->remove_cap($cap);
				$removed[] = $cap;
			}
		}
		$manual = array_values(array_diff(
			array_keys(array_filter((array) ($role->capabilities ?? []))),
			['read']
		));
		return ['removed' => $removed, 'manual_kept' => $manual];
	}

	/**
	 * Uninstall (§7.1): remove every jaam_* cap from every role
	 * (administrator included); delete the seller role only when no
	 * user holds it, otherwise demote it to read and report.
	 *
	 * @return array{role_removed: bool, role_demoted: bool}
	 */
	public static function uninstall(): array
	{
		global $wp_roles;
		$roles = [];
		if (isset($wp_roles) && is_object($wp_roles) && method_exists($wp_roles, 'get_names')) {
			$roles = array_keys((array) $wp_roles->get_names());
		}
		foreach (array_unique(array_merge($roles, ['administrator', CapabilityMatrix::ROLE])) as $slug) {
			$role = function_exists('get_role') ? get_role($slug) : null;
			if (null === $role) {
				continue;
			}
			foreach (CapabilityMatrix::ALL_JAAM_CAPS as $cap) {
				if (!empty($role->capabilities[$cap])) {
					$role->remove_cap($cap);
				}
			}
		}
		$users = function_exists('get_users')
			? get_users(['role' => CapabilityMatrix::ROLE, 'fields' => 'ids']) : [];
		$removed = false;
		$demoted = false;
		if ([] === (array) $users && function_exists('remove_role')) {
			remove_role(CapabilityMatrix::ROLE);
			$removed = true;
		} else {
			$role = function_exists('get_role') ? get_role(CapabilityMatrix::ROLE) : null;
			if (null !== $role) {
				foreach (array_keys(array_filter((array) ($role->capabilities ?? []))) as $cap) {
					if ('read' !== $cap) {
						$role->remove_cap($cap);
					}
				}
				$demoted = true;
			}
		}
		if (function_exists('delete_option')) {
			delete_option(self::GRANTED_OPTION);
		}
		return ['role_removed' => $removed, 'role_demoted' => $demoted];
	}

	/** Hook registration: versioned sync on init (upgrade-safe). */
	/**
	 * Self-healing (fix round 1, wp-woo #12): role/cap drift is
	 * detected on init from the already-loaded role registry and
	 * repaired immediately — no waiting for a version bump, and no
	 * DB write when everything is already correct.
	 */
	public static function register(): void
	{
		if (!function_exists('add_action')) {
			return;
		}
		add_action('init', [self::class, 'syncIfDrifted'], 5);
		// Onboarding context fillers live in core (fix round 2,
		// merchant §3 / architect B5): seller_user, test_order
		// and sku_health stayed null forever because nothing
		// registered this filter.
		if (function_exists('add_filter')) {
			add_filter('jaam_panel_onboarding_context',
				[self::class, 'fillOnboardingContext'], 10, 2);
		}
		// Onboarding stamp writer (fix-round-2 integration): the
		// panel reads jaam_test_order_done; an order reaching a
		// paid/fulfilment status stamps it (same statuses the
		// context filler observes).
		add_action('woocommerce_order_status_changed',
			[self::class, 'stampTestOrder'], 10, 3);
	}

	/** Stamp the test-order onboarding flag on a real order flow. */
	public static function stampTestOrder(mixed $orderId = null, mixed $from = null, mixed $to = null): void
	{
		if (!in_array((string) $to, ['processing', 'completed', 'on-hold'], true)
			|| !function_exists('update_option')) {
			return;
		}
		update_option('jaam_test_order_done', 1, false);
		update_option('jaam_test_order_at', time(), false);
	}

	/**
	 * Pure onboarding derivation from gathered data, so the
	 * truthfulness rules are unit-testable without WordPress.
	 * null = cannot observe (item stays open-unchecked, never a
	 * fake tick); false = observed and not done.
	 *
	 * @param array{seller_exists:?bool,seller_secure:?bool,
	 *              order_flow_done:?bool,sku_stamp:?bool} $data
	 * @return array{seller_user:?bool,test_order:?bool,sku_health:?bool}
	 */
	public static function onboardingFromData(array $data): array
	{
		$seller = null;
		if (false === ($data['seller_exists'] ?? null)) {
			$seller = false;
		} elseif (true === ($data['seller_exists'] ?? null)
			&& null !== ($data['seller_secure'] ?? null)) {
			$seller = (bool) $data['seller_secure'];
		}
		// No early tick (fix round 3, merchant §1): SKU health
		// counts only from the report-run stamp
		// (jaam_sku_health_ok, written by handle_sku_report),
		// never from a live catalog scan the merchant never ran.
		$sku = null === ($data['sku_stamp'] ?? null)
			? null : (bool) $data['sku_stamp'];
		return [
			'seller_user' => $seller,
			'test_order' => $data['order_flow_done'] ?? null,
			'sku_health' => $sku,
		];
	}

	/**
	 * Fill seller_user / test_order / sku_health from real data.
	 *
	 * @param array<string,mixed> $ctx
	 * @param array<string,mixed> $values
	 * @return array<string,mixed>
	 */
	public static function fillOnboardingContext(array $ctx, array $values = []): array
	{
		$data = [
			'seller_exists' => null, 'seller_secure' => null,
			'order_flow_done' => null, 'sku_stamp' => null,
		];
		if (function_exists('get_users')) {
			$sellers = get_users(['role' => CapabilityMatrix::ROLE,
				'number' => 1, 'fields' => 'ID']);
			$data['seller_exists'] = is_array($sellers) && [] !== $sellers;
			if ($data['seller_exists']) {
				$sellerId = (int) $sellers[0];
				$user = function_exists('get_userdata') ? get_userdata($sellerId) : null;
				$roles = is_object($user) ? (array) ($user->roles ?? []) : [];
				$appPasswords = function_exists('apply_filters')
					? apply_filters('wp_is_application_passwords_available_for_user', true, $user)
					: null;
				$xmlrpc = function_exists('apply_filters')
					? apply_filters('xmlrpc_enabled', true) : null;
				$data['seller_secure'] = !in_array('administrator', $roles, true)
					&& false === $appPasswords && false === $xmlrpc;
			}
		}
		if (function_exists('wc_get_orders')) {
			// A real order that reached a paid/fulfilment status
			// (or carries a tracking code) proves the order flow;
			// a checkout-draft/pending shell does not.
			$orders = wc_get_orders(['limit' => 1, 'return' => 'ids',
				'status' => ['processing', 'completed', 'on-hold']]);
			$data['order_flow_done'] = is_array($orders) && [] !== $orders;
		}
		if (function_exists('get_option')) {
			$stamp = get_option('jaam_sku_health_ok', null);
			$data['sku_stamp'] = null === $stamp ? null : (bool) $stamp;
		}
		return array_merge($ctx, self::onboardingFromData($data));
	}

	/** True when the live role/admin caps differ from the matrix. */
	public static function drifted(): bool
	{
		if (!function_exists('get_role')) {
			return false;
		}
		$role = get_role(CapabilityMatrix::ROLE);
		if (null === $role) {
			return true;
		}
		$current = array_keys(array_filter((array) ($role->capabilities ?? [])));
		foreach (CapabilityMatrix::seller_caps() as $cap) {
			if (!in_array($cap, $current, true)) {
				return true;
			}
		}
		$admin = get_role('administrator');
		if (null !== $admin) {
			$adminCaps = array_keys(array_filter((array) ($admin->capabilities ?? [])));
			foreach (CapabilityMatrix::ALL_JAAM_CAPS as $cap) {
				if (!in_array($cap, $adminCaps, true)) {
					return true;
				}
			}
		}
		$granted = function_exists('get_option')
			? get_option(self::GRANTED_OPTION, []) : [];
		return !is_array($granted)
			|| (int) ($granted['version'] ?? 0) !== self::ROLE_VERSION;
	}

	public static function syncIfDrifted(): void
	{
		if (!self::drifted()) {
			return;
		}
		$result = self::ensure();
		if (!AuditLog::record('role_caps_synced', 0, $result, 'role')) {
			// Audit fail-closed: forget the granted-caps stamp so
			// the next init re-syncs and retries the audit row
			// instead of sealing an unaudited capability change.
			if (function_exists('delete_option')) {
				delete_option(self::GRANTED_OPTION);
			}
		}
	}


	/** @return string[] caps core granted at last sync */
	private static function previously_granted(): array
	{
		$stored = function_exists('get_option') ? get_option(self::GRANTED_OPTION) : false;
		return is_array($stored) && is_array($stored['caps'] ?? null)
			? array_values(array_map('strval', $stored['caps'])) : [];
	}
}
