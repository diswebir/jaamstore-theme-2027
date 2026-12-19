<?php
/**
 * Plugin Name: جم استور کور
 * Plugin URI: https://jaamstore.ir/
 * Description: افزونه همراه قالب جم استور؛ مالک منطق دامنه (ایندکس، سفارش، REST، نقش‌ها و چرخه عمر داده). قالب فقط لایه ارائه است.
 * Version: 1.0.0
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Requires JaamStore Theme: >=1.0 <2.0
 * Text Domain: jaamstore-core
 * Domain Path: /languages
 * Network: false
 *
 * Contract notes (phase 1 step 1, sections 3.2 and 5.1):
 * - This file is PHP 7.4-syntax compatible so the version guard runs
 *   before any PHP 8 syntax is parsed.
 * - There is deliberately NO "Requires Plugins: woocommerce" header:
 *   with it WordPress would refuse activation without WooCommerce and
 *   the degrade contract would be meaningless. The dependency is a
 *   runtime check with a Persian admin notice instead.
 * - HPOS / Cart-Checkout Blocks compatibility is declared ONLY here,
 *   in the plugin main file, on before_woocommerce_init. The theme
 *   never declares compatibility.
 * - Guard order (fix round 1; SVG deny gate fix round 2 S2-9;
 *   price guard phase-3 fix round 1): at file load NOTHING is
 *   registered except the inert extra-header filter, the
 *   activation guard and the plugins_loaded guard callback.
 *   Inside that callback the SVG deny gate and the inquiry-price
 *   leak guard register FIRST — deny/scrub hooks only, no domain
 *   service — so even a degraded core (multisite/version/no-Woo/
 *   theme mismatch) still refuses SVG uploads if another plugin
 *   enabled them and still cannot leak a stored inquiry price
 *   through Store API/wc/v3/oEmbed/RSS while WooCommerce is live. The multisite, version,
 *   WooCommerce and theme guards then run BEFORE the autoloader, the
 *   HPOS declaration hook and the JAAMSTORE_CORE_VERSION "active"
 *   constant exist, in the same order as before. On any guard
 *   failure core registers no service beyond that deny gate and
 *   declares no compatibility, and the theme sees no version
 *   constant, so its degrade notice fires. before_woocommerce_init
 *   fires on init:0, after plugins_loaded, so registering the
 *   declaration there is in time.
 * - DOCUMENTED EXCEPTION (fix round 3, architect #2): the governing
 *   plan text (00/02 §2.1, 01/01) says a multisite-converted core
 *   "registers no service". The deny gate above is the single,
 *   deliberate exception to that sentence: it registers ONLY refusal
 *   hooks (upload_mimes strip, upload/sideload prefilters, filetype
 *   rejection, image meta/option guards) plus the price guard's
 *   scrub/refusal hooks, and no domain service, no constant, no
 *   HPOS declaration. Its one UI-shaped hook,
 *   customize_register custom_logo removal, is scoped to when the
 *   jaamstore theme itself is active, so a foreign theme on a
 *   degraded/multisite install sees no side effect. The governing
 *   plan text 00/02 §2.1 now carries the same exception sentence
 *   (fix round 3, completed in micro-fix round 4); this comment is
 *   the code-side record of that contract.
 * - Activation (phase 2 fix round 1) creates the core tables, the
 *   shop-manager role and the held-price escalation schedule — DDL
 *   runs on activation / schema-version mismatch only, never per
 *   request. The multisite guard runs before anything is created.
 *   Deactivation strips core-granted caps and unschedules (data
 *   kept); uninstall removes jaam options/tables/meta/caps.
 *
 * @package JaamStoreCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the custom compatibility header with WordPress (00/02
 * section 2) so get_file_data( ..., 'plugin' ) exposes it. Inert:
 * safe before every guard.
 */
add_filter(
	'extra_plugin_headers',
	static function ( $headers ) {
		$headers   = is_array( $headers ) ? $headers : array();
		$headers[] = 'Requires JaamStore Theme';
		return array_values( array_unique( $headers ) );
	}
);

/**
 * One consistent degrade-notice visibility rule, shared with the
 * theme (merchant D4): site admin, WooCommerce shop manager and the
 * future JaamStore operator capability may see the cause.
 *
 * @return bool
 */
if ( ! function_exists( 'jaamstore_core_can_see_notices' ) ) {
	function jaamstore_core_can_see_notices() {
		return current_user_can( 'activate_plugins' )
			|| current_user_can( 'manage_woocommerce' )
			|| current_user_can( 'jaam_manage_storefront' );
	}
}

/**
 * Queue a Persian admin notice, capability-gated at display time.
 *
 * @param string $message   Notice text (already translated).
 * @param string $css_class Notice level class.
 */
if ( ! function_exists( 'jaamstore_core_admin_notice' ) ) {
function jaamstore_core_admin_notice( $message, $css_class ) {
	// Degrade is otherwise silent outside wp-admin: a guard
	// refusal also unregisters every core REST route, which
	// surfaced live only as intermittent rest_no_route 404s
	// with no diagnosable reason. Log it (throttled to once
	// per hour per message so a standing degrade cannot flood
	// the log on every request).
	$log_key = 'jaam_degrade_logged_' . md5( (string) $message );
	if ( ! function_exists( 'get_transient' )
		|| false === get_transient( $log_key ) ) {
		error_log( '[jaamstore] core degraded: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $log_key, 1, HOUR_IN_SECONDS );
		}
	}
	add_action(
		'admin_notices',
		static function () use ( $message, $css_class ) {
			if ( ! jaamstore_core_can_see_notices() ) {
				return;
			}
			echo '<div class="notice ' . esc_attr( $css_class ) . '"><p>'
				. esc_html( $message )
				. '</p></div>';
		}
	);
}
}

/**
 * Canonical shell URL (phase-4 integration E, 00/03 §2): the theme
 * links account/wishlist/compare/... only through this, never an
 * alias. Defined pre-guard like the deny gates, but the resolver
 * class is a post-guard service: when core is degraded the class is
 * absent and this returns '' so the theme's documented fallback
 * (ShellNav::pageUrl) takes over — never a fatal, never a guess.
 */
if ( ! function_exists( 'jaam_page_url' ) ) {
	function jaam_page_url( $key ) {
		if ( ! class_exists( '\\JaamStoreCore\\Migration\\PageUrl' ) ) {
			return '';
		}
		return \JaamStoreCore\Migration\PageUrl::url( (string) $key );
	}
}

/**
 * Load and register ONLY the SVG deny gate (fix round 2, S2-9).
 * Called at plugins_loaded before every guard so degrade never means
 * "SVG uploads undefended if another plugin enabled them". The three
 * class files are required directly (the PSR-4 autoloader is a
 * post-guard service); their deny path is PHP 7.4-safe, so the
 * version-guard degrade can register it too. No version constant, no
 * HPOS declaration and no domain service come with it.
 */
if ( ! function_exists( 'jaamstore_core_register_svg_deny_gate' ) ) {
	function jaamstore_core_register_svg_deny_gate() {
		if ( ! class_exists( 'JaamStoreCore\\Support\\ErrorMessages', false ) ) {
			require_once __DIR__ . '/src/Support/ErrorMessages.php';
		}
		if ( ! class_exists( 'JaamStoreCore\\Media\\SvgSanitizer', false ) ) {
			require_once __DIR__ . '/src/Media/SvgSanitizer.php';
		}
		if ( ! class_exists( 'JaamStoreCore\\Media\\SvgUploadGate', false ) ) {
			require_once __DIR__ . '/src/Media/SvgUploadGate.php';
		}
		\JaamStoreCore\Media\SvgUploadGate::register();
	}
}

/**
 * Load and register ONLY the inquiry-price leak guard (phase-3
 * fix round 1, wp-woo #3 / security S-degrade). Called at
 * plugins_loaded before every guard, next to the SVG deny gate:
 * a theme swap, theme-version mismatch or multisite conversion
 * must never leave WooCommerce live with the stored inquiry
 * price readable/purchasable. Scrub/refusal hooks only; no
 * version constant, no HPOS declaration, no domain service.
 * The guard class uses PHP 8.1+ syntax, so on older PHP it is
 * not loaded (the version guard then degrades core as before);
 * on PHP >= 8.1 it registers even when the 8.4/WP 7.2 version
 * guard below will degrade the rest of core. Registration is
 * idempotent, so CatalogWiring re-registering on the healthy
 * path is a no-op.
 */
if ( ! function_exists( 'jaamstore_core_register_price_guard' ) ) {
	function jaamstore_core_register_price_guard() {
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			return;
		}
		if ( ! class_exists( 'JaamStoreCore\\Security\\StoreApiPriceGuard', false ) ) {
			require_once __DIR__ . '/src/Security/StoreApiPriceGuard.php';
		}
		\JaamStoreCore\Security\StoreApiPriceGuard::register();
	}
}

/**
 * Multisite activation guard (00/02 section 2.1). The network activation
 * hook fires once on the main site with $network_wide = true and the
 * plugin is already in the network-active list, so remove it from the
 * same scope first, then stop with a clear Persian message. Zero
 * tables, roles or options are created on any site.
 */
register_activation_hook(
	__FILE__,
	static function ( $network_wide ) {
		if ( ! is_multisite() ) {
			// Phase 2 schema + role + held escalation schedule.
			// Direct requires: the autoloader is a post-guard
			// service and activation precedes plugins_loaded.
			$src = __DIR__ . '/src/';
			foreach ( array(
				'Roles/CapabilityMatrix.php', 'Roles/AuditLog.php',
				'Roles/ShopManagerRole.php', 'Options/SchemaSetup.php',
				'Pricing/HeldPriceEscalation.php',
			) as $file ) {
				if ( is_readable( $src . $file ) ) {
					require_once $src . $file;
				}
			}
			if ( class_exists( 'JaamStoreCore\\Options\\SchemaSetup' ) ) {
				\JaamStoreCore\Options\SchemaSetup::createTables();
			}
			if ( class_exists( 'JaamStoreCore\\Roles\\ShopManagerRole' ) ) {
				\JaamStoreCore\Roles\ShopManagerRole::ensure();
			}
			if ( class_exists( 'JaamStoreCore\\Pricing\\HeldPriceEscalation' ) ) {
				\JaamStoreCore\Pricing\HeldPriceEscalation::schedule();
			}
			// Phase 3 (integration E): governing migration
			// registry (catalog index + rate limits + cache
			// generations + transient ledger), daily reconcile
			// schedule, and the automatic backfill on activation
			// (with WooCommerce active; without it the tables
			// exist and the init trigger starts the backfill
			// once WooCommerce and products are present).
			jaamstore_core_register_autoloader();
			if ( class_exists( 'JaamStoreCore\\Migration\\Registry' ) ) {
				\JaamStoreCore\Migration\Registry::run();
			}
			if ( class_exists( 'JaamStoreCore\\Catalog\\BackfillScheduler' ) ) {
				\JaamStoreCore\Catalog\BackfillScheduler::scheduleDailyReconcile();
			}
			// Phase 3 fix D (T29): alias rewrite flush on
			// activation only, hash-guarded (never per request).
			if ( class_exists( 'JaamStoreCore\\Migration\\AliasRedirects' ) ) {
				( new \JaamStoreCore\Migration\AliasRedirects() )->maybeFlush();
			}
			if ( class_exists( 'WooCommerce' )
				&& class_exists( 'JaamStoreCore\\Catalog\\CatalogWiring' ) ) {
				\JaamStoreCore\Catalog\CatalogWiring::makeService()
					->maybeStartBackfill( true );
			}
			return;
		}
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		deactivate_plugins( plugin_basename( __FILE__ ), false, (bool) $network_wide );
		wp_die(
			esc_html__( 'افزونه جم استور کور از چندسایته (Multisite) پشتیبانی نمی‌کند و فعال نشد. این افزونه فقط روی سایت تکی کار می‌کند.', 'jaamstore-core' ),
			esc_html__( 'فعال‌سازی متوقف شد', 'jaamstore-core' ),
			array( 'response' => 403 )
		);
	}
);

/**
 * Deactivation (phase 2 fix round 1): core-granted seller caps are
 * stripped (role stays with read, manual grants kept + reported),
 * the held escalation schedule stops; data is NOT deleted.
 */
register_deactivation_hook(
	__FILE__,
	static function () {
		$src = __DIR__ . '/src/';
		foreach ( array(
			'Roles/CapabilityMatrix.php', 'Roles/AuditLog.php',
			'Roles/ShopManagerRole.php', 'Pricing/HeldPriceEscalation.php',
		) as $file ) {
			if ( is_readable( $src . $file ) ) {
				require_once $src . $file;
			}
		}
		if ( class_exists( 'JaamStoreCore\\Roles\\ShopManagerRole' ) ) {
			\JaamStoreCore\Roles\ShopManagerRole::deactivate();
		}
		if ( class_exists( 'JaamStoreCore\\Pricing\\HeldPriceEscalation' ) ) {
			\JaamStoreCore\Pricing\HeldPriceEscalation::unschedule();
		}
		// Phase 3 (integration E): cancel catalog scheduler
		// groups (backfill/reconcile/single + orders group);
		// index data and tables stay (deactivation keeps data).
		jaamstore_core_register_autoloader();
		if ( class_exists( 'JaamStoreCore\\Catalog\\BackfillScheduler' ) ) {
			\JaamStoreCore\Catalog\BackfillScheduler::unscheduleAll();
		}
		// Phase 3 fix round 1: daily cache cleanup schedule
		// stops on deactivation too (data stays).
		if ( class_exists( 'JaamStoreCore\\Catalog\\CacheCleanup' ) ) {
			\JaamStoreCore\Catalog\CacheCleanup::unschedule();
		}
	}
);

/**
 * Uninstall (phase 2 fix round 1): jaam options, tables, transients,
 * user/post/term meta and caps are removed; the seller role is
 * removed only when it has no users (else demoted to read).
 */
register_uninstall_hook(
	__FILE__,
	'jaamstore_core_uninstall'
);

if ( ! function_exists( 'jaamstore_core_uninstall' ) ) {
function jaamstore_core_uninstall() {
	global $wpdb;
	$src = __DIR__ . '/src/';
	foreach ( array(
		'Roles/CapabilityMatrix.php', 'Roles/AuditLog.php',
		'Roles/ShopManagerRole.php', 'Options/SchemaSetup.php',
	) as $file ) {
		if ( is_readable( $src . $file ) ) {
			require_once $src . $file;
		}
	}
	if ( class_exists( 'JaamStoreCore\\Roles\\ShopManagerRole' ) ) {
		\JaamStoreCore\Roles\ShopManagerRole::uninstall();
	}
	// Fix round 5 (security 3.5 / wp-woo 6): EXACT
	// namespace. The old LIKE 'jaam_%' / 'jaamstore_%' /
	// '_jaam_%' sweeps deleted any other plugin/theme's
	// same-prefix data (namespace is a claim, not proof of
	// ownership) while HPOS order meta, commentmeta,
	// jaamstore_ transients and the uploaded logo file
	// survived. Everything below is an enumerated list of
	// keys this plugin/theme actually creates; the only
	// LIKE patterns left are enumerated dynamic prefixes
	// (per-user / per-hash transients, phase-1 coll_).
	$jaam_options = array(
		'jaamstore_options', 'jaam_last_export_at',
		'jaam_test_email_confirmation', 'jaam_test_email_confirmed_at',
		'jaam_role_granted_caps', 'jaam_core_schema_version',
		'jaam_held_price_alert', 'jaam_contact_change_alert',
		'jaam_audit_failure_alert',
		'jaam_sku_exempt_ids', 'jaam_sku_exemption_requests',
		'jaam_sku_health_ok', 'jaam_sku_health_at', 'jaam_attr_map_reviewed_at',
		'jaam_test_order_done', 'jaam_test_order_at',
		'jaam_search_index_rebuilt_at',
		// Phase-1 residue decision (fix round 4, recorded):
		// uninstall removes the WHOLE JaamStore footprint,
		// including phase-1 index options; deactivation
		// remains the data-keeping path.
		'jaamstore_index_version', 'jaamstore_rebuild_progress',
		// Phase 3 (integration E): migration registry version +
		// catalog backfill/pending/reconcile state.
		'jaam_schema_version', 'jaam_catalog_backfill_state',
		// Phase 3 fix D: alias map/collisions + brand warnings.
		'jaam_alias_map_hash', 'jaam_alias_collisions',
		'jaam_alias_disabled', 'jaam_catalog_brand_warnings',
		'jaam_catalog_pending_single', 'jaam_catalog_reconcile_report',
		// Phase 3 fix A: brand-warning overflow, index log,
		// migration health + upgrade lock.
		'jaam_catalog_brand_warnings_overflow',
		'jaam_catalog_index_log', 'jaam_migration_health',
		'jaam_upgrade_lock',
		// Phase 3 fix round 2: missing-index warning, cache
		// cleanup report, init/revive throttle stamps.
		'jaam_catalog_missing_index',
		'jaam_catalog_cache_cleanup_report',
		'jaam_catalog_init_checked_at',
		'jaam_catalog_revive_checked_at',
	);
	foreach ( $jaam_options as $option ) {
		delete_option( $option );
	}
	// Exact transients (incl. the theme's jaamstore_ one
	// the old _transient_jaam_ sweep never matched).
	foreach ( array(
		'jaam_batch_recovery_throttle', 'jaam_sku_health_cache',
		'jaam_schema_selfheal_ok', 'jaamstore_budget_drops',
	) as $transient ) {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $transient );
		}
	}
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( 'jaam_held_price_escalation_check' );
		wp_clear_scheduled_hook( 'jaam_price_batch_recovery_check' );
		// Phase 3 catalog scheduler hooks.
		wp_clear_scheduled_hook( 'jaam_catalog_backfill' );
		wp_clear_scheduled_hook( 'jaam_catalog_reconcile' );
		wp_clear_scheduled_hook( 'jaam_catalog_index_single' );
		wp_clear_scheduled_hook( 'jaam_catalog_cache_cleanup' );
	}
	// Phase 3 fix A (wp-woo 9): catalog residue the enumerated
	// lists cannot name — Action Scheduler groups (orphaned if
	// deactivation ran while WooCommerce was off), WP-Cron
	// continuation arg variants, jaam_cat_* transients and
	// jaam_lock_*/jaam_deg_* option rows.
	jaamstore_core_register_autoloader();
	if ( class_exists( 'JaamStoreCore\\Catalog\\IndexService' ) ) {
		\JaamStoreCore\Catalog\IndexService::uninstallCleanup(
			isset( $wpdb ) && is_object( $wpdb ) ? $wpdb : null
		);
	}
	if ( class_exists( 'JaamStoreCore\\Options\\SchemaSetup' ) ) {
		\JaamStoreCore\Options\SchemaSetup::dropTables();
	}
	// Uploaded sanitized logo: attachment record(s) stamped
	// _jaam_logo_sanitized + the exact file. Only that
	// path, never a directory sweep.
	if ( isset( $wpdb ) && is_object( $wpdb )
		&& method_exists( $wpdb, 'get_col' ) ) {
		$logo_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s",
			'_jaam_logo_sanitized'
		) );
		foreach ( (array) $logo_ids as $logo_id ) {
			if ( function_exists( 'wp_delete_attachment' ) ) {
				wp_delete_attachment( (int) $logo_id, true );
			}
		}
	}
	if ( function_exists( 'wp_upload_dir' ) ) {
		$uploads = wp_upload_dir();
		$logo_file = ( $uploads['basedir'] ?? '' ) . '/jaamstore/logo.svg';
		if ( '' !== ( $uploads['basedir'] ?? '' ) && is_file( $logo_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions -- uninstall of own file
			unlink( $logo_file );
		}
	}
	if ( isset( $wpdb ) && is_object( $wpdb ) ) {
		// phpcs:disable WordPress.DB -- uninstall cleanup of own data
		// Enumerated dynamic transient prefixes only.
		foreach ( array(
			'jaam_search_', 'jaam_price_result_', 'jaam_price_notice_',
			'jaam_coupon_notice_', 'jaam_notifications_result_',
			'jaam_logo_result_', 'jaam_meta_result_',
			'jaam_pwreset_u_', 'jaam_pwreset_i_',
		) as $prefix ) {
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $prefix ) . '%'
			) );
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
			) );
		}
		// Phase-1 collection options: the one enumerated
		// dynamic option prefix.
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'jaamstore_coll_' ) . '%'
		) );
		// Exact meta keys this plugin/theme creates.
		$jaam_meta_keys = array(
			'_jaam_brand_key', '_jaam_brand_term_id',
			'_jaam_caption', '_jaam_cat_art',
			'_jaam_colors', '_jaam_contact_channels',
			'_jaam_contact_hours', '_jaam_contact_map_iframe',
			'_jaam_contact_store_image', '_jaam_custom_specs',
			'_jaam_enable_toc', '_jaam_fallback_img',
			'_jaam_faq_sections', '_jaam_in_box',
			'_jaam_is_featured_post', '_jaam_license_images',
			'_jaam_licenses_desc', '_jaam_licenses_title',
			'_jaam_logo_sanitized', '_jaam_menu_short_title',
			'_jaam_migration_banner_dismissed', '_jaam_orb_cord',
			'_jaam_orb_order', '_jaam_orb_style', '_jaam_price_draft',
			'_jaam_price_mode', '_jaam_reading_time',
			'_jaam_seller_coupon', '_jaam_seller_coupon_at',
			'_jaam_short_label', '_jaam_short_name',
			'_jaam_show_in_orbs', '_jaam_terms_items',
			'_jaam_terms_notice', '_jaam_trust_badge_raw',
			'_jaam_trust_badges', '_jaam_warranty',
		);
		$placeholders = implode( ',', array_fill( 0, count( $jaam_meta_keys ), '%s' ) );
		foreach ( array( 'usermeta', 'postmeta', 'termmeta', 'commentmeta' ) as $table ) {
			if ( ! empty( $wpdb->$table ) ) {
				$wpdb->query( $wpdb->prepare(
					"DELETE FROM {$wpdb->$table} WHERE meta_key IN ({$placeholders})",
					$jaam_meta_keys
				) );
			}
		}
		// HPOS order meta + order-item meta, when those
		// tables exist (fix round 5 leftovers).
		foreach ( array( 'wc_orders_meta', 'woocommerce_order_itemmeta' ) as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			$exists = method_exists( $wpdb, 'get_var' )
				? $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) )
				: null;
			if ( $exists ) {
				$wpdb->query( $wpdb->prepare(
					"DELETE FROM {$table} WHERE meta_key IN ({$placeholders})",
					$jaam_meta_keys
				) );
			}
		}
		// Known phase-1 tables: DROP IF EXISTS is a no-op
		// where a phase never created them.
		foreach ( array(
			'jaam_catalog_index', 'jaam_catalog_facets',
			'jaam_offers', 'jaam_capacities', 'jaam_sessions',
			'jaam_catalog_tokens', 'jaam_tokens', 'jaam_landings',
			'jaam_rum_samples',
			// Phase 3 registry tables (integration E).
			'jaam_rate_limits', 'jaam_cache_generations',
			'jaam_transient_ledger', 'jaam_migrations',
		) as $suffix ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$suffix}" );
		}
		// phpcs:enable
	}
	// Direct-SQL deletes bypass the object cache: without
	// this, alloptions/transient/meta caches in a persistent
	// cache serve stale JaamStore data to a reinstall
	// (fix round 5, wp-woo 6). Uninstall is a rare admin
	// action; a flush is the honest invalidation.
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		foreach ( $jaam_options as $option ) {
			wp_cache_delete( $option, 'options' );
		}
	}
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
}
}

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'jaamstore-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

		// SVG deny gate first (S2-9): deny hooks only, registered even
		// when a guard below degrades core, so an SVG-enabling plugin
		// cannot use our degrade as an opening. Guard order for the
		// autoloader/HPOS/version constant/services is unchanged.
		jaamstore_core_register_svg_deny_gate();
		// Price-leak guard next (phase-3 fix round 1): scrub/refusal
		// hooks only, registered even when a guard below degrades
		// core, so degrade never means "inquiry price readable".
		jaamstore_core_register_price_guard();

		// Guard 1 — converted to multisite after activation: register
		// no service on any request (front stays up without core
		// logic, no fatal, no HPOS declaration, no version constant)
		// and self-deactivate on the first admin hit BY A USER WHO
		// MAY DEACTIVATE PLUGINS (security S-7: an unauthenticated
		// admin-ajax hit must not trigger it), in the same scope the
		// plugin is active in (network vs single site).
		if ( is_multisite() ) {
			add_action(
				'admin_init',
				static function () {
					if ( ! current_user_can( 'activate_plugins' )
						&& ! current_user_can( 'manage_network_plugins' ) ) {
						return;
					}
					if ( ! function_exists( 'deactivate_plugins' ) ) {
						require_once ABSPATH . 'wp-admin/includes/plugin.php';
					}
					$network_wide = function_exists( 'is_plugin_active_for_network' )
						&& is_plugin_active_for_network( plugin_basename( __FILE__ ) );
					deactivate_plugins( plugin_basename( __FILE__ ), false, $network_wide );
					jaamstore_core_admin_notice(
						__( 'سایت به چندسایته (Multisite) تبدیل شده و افزونه جم استور کور که از چندسایته پشتیبانی نمی‌کند، غیرفعال شد. هیچ جدول تازه‌ای روی شبکه ساخته نشده است.', 'jaamstore-core' ),
						'notice-error'
					);
				}
			);
			jaamstore_core_admin_notice(
				__( 'سایت به چندسایته (Multisite) تبدیل شده است؛ افزونه جم استور کور از چندسایته پشتیبانی نمی‌کند و به‌جز گارد رد آپلود SVG و نگهبان نشت قیمت هیچ سرویسی ثبت نکرده است.', 'jaamstore-core' ),
				'notice-error'
			);
			return;
		}

		// Guard 2 — version: degrade with a notice, never a fatal, and
		// the PHP 8 domain layer stays unreachable (no autoloader).
		$wp_version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '0';
		if ( version_compare( PHP_VERSION, '8.4', '<' ) || version_compare( $wp_version, '7.2', '<' ) ) {
			jaamstore_core_admin_notice(
				__( 'افزونه جم استور کور برای اجرا به PHP نسخه 8.4 یا بالاتر و وردپرس نسخه 7.2 یا بالاتر نیاز دارد. به‌جز گارد رد آپلود SVG و نگهبان نشت قیمت سرویس‌های افزونه ثبت نشده‌اند؛ لطفاً محیط را به‌روز کنید.', 'jaamstore-core' ),
				'notice-error'
			);
			return;
		}

		// Guard 3 — WooCommerce absent: stay active in degrade mode,
		// declare no HPOS compatibility and call no WC_* API.
		if ( ! class_exists( 'WooCommerce' ) ) {
			jaamstore_core_admin_notice(
				__( 'ووکامرس نصب یا فعال نیست؛ افزونه جم استور کور در حالت کاهش‌یافته است و بخش‌های فروشگاهی تا فعال‌شدن ووکامرس کار نمی‌کنند.', 'jaamstore-core' ),
				'notice-warning'
			);
			return;
		}

		// Guard 4 — theme compatibility, read from this file's own
		// "Requires JaamStore Theme" header via get_file_data() with
		// the 'plugin' context (00/02 section 2); mismatch degrades,
		// never white-screens.
		$theme = wp_get_theme();
		// A child theme of jaamstore is the same theme (S2-9): judge
		// the parent template + parent version, not the child's
		// stylesheet name, or every child theme degrades core.
		$parent        = method_exists( $theme, 'parent' ) ? $theme->parent() : false;
		$template      = method_exists( $theme, 'get_template' ) ? $theme->get_template() : $theme->get_stylesheet();
		$theme_version = $parent ? (string) $parent->get( 'Version' ) : (string) $theme->get( 'Version' );
		if ( 'jaamstore' !== $template || ! jaamstore_core_theme_compatible( $theme_version ) ) {
			// Log the judged values: this guard flapped live
			// (intermittent rest_no_route 404, 2026-12-18) when
			// a long-lived PHP worker's realpath cache still
			// resolved the theme symlink to the previous theme
			// (version 0.1.0) after a symlink swap.
			// Same hourly throttle as the degrade log above:
			// a standing incompatible theme must not write one
			// line per request (audit round 4, wp-woo/architect).
			$guard_log_key = 'jaam_theme_guard_logged_'
				. md5( $template . '|' . $theme_version );
			if ( ! function_exists( 'get_transient' )
				|| false === get_transient( $guard_log_key ) ) {
				error_log( '[jaamstore] theme guard: template=' // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					. $template . ' version=' . $theme_version );
				if ( function_exists( 'set_transient' ) ) {
					set_transient( $guard_log_key, 1, HOUR_IN_SECONDS );
				}
			}
			jaamstore_core_admin_notice(
				__( 'قالب فعال با افزونه جم استور کور سازگار نیست. برای کارکرد کامل فروشگاه، قالب «جم استور» نسخه سازگار را فعال کنید؛ داده‌های فروشگاه دست‌نخورده می‌مانند.', 'jaamstore-core' ),
				'notice-warning'
			);
			return;
		}

		// All guards passed: only now does core become "active".
		if ( ! defined( 'JAAMSTORE_CORE_VERSION' ) ) {
			define( 'JAAMSTORE_CORE_VERSION', '1.0.0' );
		}
		if ( ! defined( 'JAAMSTORE_CORE_FILE' ) ) {
			define( 'JAAMSTORE_CORE_FILE', __FILE__ );
		}

		// PSR-4 autoloader (containment S-9), post-guard only.
		jaamstore_core_register_autoloader();

		/**
		 * HPOS compatible, Cart/Checkout Blocks consciously
		 * incompatible (classic cart + two-mode checkout, step 1
		 * section 5.3). __FILE__ must stay this plugin main file so
		 * WooCommerce attributes compatibility to jaamstore-core, not
		 * to the theme.
		 */
		add_action(
			'before_woocommerce_init',
			static function () {
				if ( class_exists( 'Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, false );
				}
			}
		);

		// SVG upload gate: already registered before the guards as a
		// deny-only defence (S2-9, see jaamstore_core_register_svg_deny_gate);
		// not registered again here. The sole allowed path remains the
		// panel logo field calling SvgUploadGate::handle_logo_upload()
		// (phase 2 panel).

		// Domain services register here in later phases (index, REST,
		// orders, roles).
		// Phase 2 builder A: options schema/store + shop-manager role.
		\JaamStoreCore\Roles\ShopManagerRole::register();
		// Phase 2 builder C: typed meta registry + secure metabox saving.
		\JaamStoreCore\Meta\MetaService::register();
		// Phase 2 builder D: bulk pricing + order notifications.
		\JaamStoreCore\Pricing\PricingHooks::register();
		\JaamStoreCore\Notifications\NotificationHooks::register();
		// Phase 2 fix round 1: T55 meta-cap/refund/auth guards,
		// held-price escalation cron, logo SVG upload path, and
		// schema DDL only on version drift, checked on admin_init.
		\JaamStoreCore\Roles\MetaCapGuard::register();
		// Fix round 6: variation bulk-edit + download-access guards.
		\JaamStoreCore\Pricing\VariationBulkGuard::register();
		\JaamStoreCore\Roles\DownloadAccessGuard::register();
		\JaamStoreCore\Pricing\HeldPriceEscalation::register();
		\JaamStoreCore\Options\LogoUpload::register();
		// Fix round 2 integration: tab-7 system tools (system pages /
		// clear_cache / rebuild_index) — core handlers for the panel's
		// jaam_panel_tool_{tool} filters, honest failure shape.
		\JaamStoreCore\Support\SystemTools::register();
		// Phase 3 (integration E): catalog index hooks +
		// scheduler handlers, GET /jaamstore/v1/catalog on
		// rest_api_init, Store API price-leak guard, migration
		// registry drift + empty-index backfill trigger on init.
		\JaamStoreCore\Catalog\CatalogWiring::register();
	// Phase 6 doc 01 (builder A): state/cart REST, session
	// lifecycle, nonce mapping, cookie emission.
	\JaamStoreCore\Api\RestBootstrap::register();
	// Phase 6 doc 03 (builder C): wishlist/cart/checkout/orders.
	\JaamStoreCore\Api\RestBootstrap::registerOrders();
	\JaamStoreCore\Orders\OrderStatusRegistrar::register();
	\JaamStoreCore\Orders\CheckoutContract::register();
	\JaamStoreCore\Orders\PaymentReturnHandler::register();
	\JaamStoreCore\Orders\StockReservation::register();
	\JaamStoreCore\Orders\ReservationExpiry::register();
	\JaamStoreCore\Orders\PublishRecoverySweep::register();
	\JaamStoreCore\Orders\CouponUsageGuard::register();
	\JaamStoreCore\Orders\OrderAdminColumns::register();
	\JaamStoreCore\Orders\OrderGates::register();
	\JaamStoreCore\Notifications\MerchantNotifications::register();
	\JaamStoreCore\Security\AuthRateLimit::register();
		// Phase 4 step 2 (builder B): megamenu DTO cache invalidation
		// events + jaamstore_megamenu_groups/dto filters (04/02 §3.4).
		\JaamStoreCore\Support\MegaMenuCache::register();
		// Phase 3 fix D (T29/T16): alias 301 + canonical catalog
		// URL in core Migration, WP-CLI catalog health commands.
		\JaamStoreCore\Migration\AliasRedirects::register();
		\JaamStoreCore\Migration\CatalogCanonicalUrl::register();
	// Phase 5 builder D: daily-price freshness stamp + stale notice.
	\JaamStoreCore\Pricing\PriceFreshness::register();
	\JaamStoreCore\Catalog\ReviewGuard::register();
	\JaamStoreCore\Catalog\DailyPriceQueryService::register();
		\JaamStoreCore\Support\CatalogCliCommand::register();
		// Fix round 2 (architect B6): cheap version check on
		// every init (front-end REST/cron included), plus a
		// self-heal pass on admin_init that recreates a table
		// dropped behind a matching version stamp.
		add_action(
			'init',
			static function () {
				\JaamStoreCore\Options\SchemaSetup::ensureIfNeeded();
			},
			1
		);
		add_action(
			'admin_init',
			static function () {
				\JaamStoreCore\Options\SchemaSetup::ensureWithSelfHeal();
			},
			1
		);
	}
);

/**
 * Evaluate the ">=X <Y" constraint from the plugin header against the
 * active theme version. Unreadable header fails closed (degrade).
 *
 * @param string $theme_version Active theme version.
 * @return bool
 */
if ( ! function_exists( 'jaamstore_core_theme_compatible' ) ) {
function jaamstore_core_theme_compatible( $theme_version ) {
	$headers    = get_file_data( __FILE__, array( 'theme' => 'Requires JaamStore Theme' ), 'plugin' );
	$constraint = isset( $headers['theme'] ) ? trim( (string) $headers['theme'] ) : '';
	if ( ! preg_match( '/^>=\s*([0-9][0-9A-Za-z.\-]*)\s+<\s*([0-9][0-9A-Za-z.\-]*)$/', $constraint, $m ) ) {
		return false;
	}
	return version_compare( $theme_version, $m[1], '>=' )
		&& version_compare( $theme_version, $m[2], '<' );
}
}

/**
 * PSR-4 autoloader for the domain layer (JaamStoreCore\ -> src/),
 * with class-name containment (security S-9): only a plain PSR-4
 * name may become a path inside src/. Registered post-guard on
 * plugins_loaded, and inside the activation/deactivation hooks
 * only (phase-3 integration E: migration registry + catalog
 * wiring need the domain layer there; activation precedes
 * plugins_loaded). Never registered pre-guard per request.
 */
if ( ! function_exists( 'jaamstore_core_register_autoloader' ) ) {
	function jaamstore_core_register_autoloader() {
		static $registered = false;
		if ( $registered ) {
			return;
		}
		$registered = true;
		spl_autoload_register(
			static function ( $class ) {
				$prefix = 'JaamStoreCore\\';
				if ( 0 !== strpos( $class, $prefix ) ) {
					return;
				}
				$relative = substr( $class, strlen( $prefix ) );
				if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $relative ) ) {
					return;
				}
				$base = realpath( __DIR__ . '/src' );
				$file = __DIR__ . '/src/' . str_replace( '\\', '/', $relative ) . '.php';
				$real = is_readable( $file ) ? realpath( $file ) : false;
				if ( false !== $base && false !== $real
					&& 0 === strpos( $real, $base . DIRECTORY_SEPARATOR ) ) {
					require_once $real;
				}
			}
		);
	}
}

