<?php
declare(strict_types=1);
namespace JaamStore;

use Automattic\WooCommerce\Utilities\FeaturesUtil;

/** Wire theme subsystems into the WordPress lifecycle. */
final class Bootstrap {
	/** WooCommerce validates plugin IDs, so never pass a theme path to its registry. */
	public static function declare_compatibility(): void {
		if ( ! class_exists( FeaturesUtil::class ) || ! defined( 'JaamStore\\OrderLookup\\PLUGIN_FILE' ) ) {
			return;
		}
		foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
			FeaturesUtil::declare_compatibility( $feature, constant( 'JaamStore\\OrderLookup\\PLUGIN_FILE' ), true );
		}
	}

	/** Connect theme services to their WordPress lifecycle hooks. */
	public static function boot(): void {
		add_action( 'before_woocommerce_init', array( self::class, 'declare_compatibility' ) );
		add_action( 'after_setup_theme', array( Setup\ThemeSetup::class, 'register' ) );
		Setup\ClassicMode::register();
		Staff\Audit::register();
		add_action( 'after_switch_theme', array( Setup\Permalinks::class, 'activate' ) );
		Setup\Seo::register();
		Navigation\MegaMenuResolver::register();
		Magazine\Journal::register();
		Commerce\Sessions::register();
		Commerce\Orders::register();
		Admin\MetaBoxes\OrderAdminColumns::register();
		add_filter( 'woocommerce_add_to_cart_fragments', array( Navigation\Shell::class, 'fragments' ) );
		Catalog\ProductAdapter::register();
		Catalog\ProductImages::register();
		Catalog\ProductIndex::register();
		Catalog\CollectionQuery::register();
		if ( is_admin() || wp_doing_cron() ) {
			Setup\ThemeUpdater::register();
		}
		if ( is_admin() ) {
			Setup\Permalinks::admin();
			Admin\ThemeOptions\OptionsPage::register();
			Admin\MetaBoxes\Manager::register();
			Admin\MetaBoxes\AttributeGroups::register();
		} else {
			add_action( 'parse_request', array( Setup\Permalinks::class, 'plain_alias' ) );
			add_action( 'template_redirect', array( Setup\Permalinks::class, 'redirect' ), 1 );
			Setup\Enqueue::register();
		}
	}
}
