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
 * - Guard order (fix round 1; SVG deny gate fix round 2 S2-9): at
 *   file load NOTHING is registered except the inert extra-header
 *   filter, the activation guard and the plugins_loaded guard
 *   callback. Inside that callback the SVG deny gate registers
 *   FIRST — deny hooks only, no domain service — so even a degraded
 *   core (multisite/version/no-Woo/theme mismatch) still refuses SVG
 *   uploads if another plugin enabled them. The multisite, version,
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
 *   rejection, image meta/option guards) and no domain service, no
 *   constant, no HPOS declaration. Its one UI-shaped hook,
 *   customize_register custom_logo removal, is scoped to when the
 *   jaamstore theme itself is active, so a foreign theme on a
 *   degraded/multisite install sees no side effect. The governing
 *   plan text 00/02 §2.1 now carries the same exception sentence
 *   (fix round 3, completed in micro-fix round 4); this comment is
 *   the code-side record of that contract.
 * - Activation creates no tables, roles or options in this step;
 *   domain schema arrives through the migration registry in later
 *   phases. The multisite guard runs before anything is created.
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

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'jaamstore-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

		// SVG deny gate first (S2-9): deny hooks only, registered even
		// when a guard below degrades core, so an SVG-enabling plugin
		// cannot use our degrade as an opening. Guard order for the
		// autoloader/HPOS/version constant/services is unchanged.
		jaamstore_core_register_svg_deny_gate();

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
				__( 'سایت به چندسایته (Multisite) تبدیل شده است؛ افزونه جم استور کور از چندسایته پشتیبانی نمی‌کند و به‌جز گارد رد آپلود SVG هیچ سرویسی ثبت نکرده است.', 'jaamstore-core' ),
				'notice-error'
			);
			return;
		}

		// Guard 2 — version: degrade with a notice, never a fatal, and
		// the PHP 8 domain layer stays unreachable (no autoloader).
		$wp_version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '0';
		if ( version_compare( PHP_VERSION, '8.4', '<' ) || version_compare( $wp_version, '7.2', '<' ) ) {
			jaamstore_core_admin_notice(
				__( 'افزونه جم استور کور برای اجرا به PHP نسخه 8.4 یا بالاتر و وردپرس نسخه 7.2 یا بالاتر نیاز دارد. به‌جز گارد رد آپلود SVG سرویس‌های افزونه ثبت نشده‌اند؛ لطفاً محیط را به‌روز کنید.', 'jaamstore-core' ),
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

		/**
		 * PSR-4 autoloader for the domain layer: JaamStoreCore\ -> src/
		 * (first consumer is Media\SvgSanitizer, JS-P1-T32). Class-name
		 * containment (security S-9): only a plain PSR-4 name may
		 * become a path inside src/.
		 */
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
