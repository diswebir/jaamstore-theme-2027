<?php
declare(strict_types=1);
namespace JaamStore;

/** Wire theme subsystems into the WordPress lifecycle. */
final class Bootstrap {
	/** Connect theme services to their WordPress lifecycle hooks. */
	public static function boot(): void {
		add_action( 'after_setup_theme', array( Setup\ThemeSetup::class, 'register' ) );
		Setup\ClassicMode::register();
		Setup\LostPasswordGuard::register();
		Staff\Audit::register();
		add_action( 'after_switch_theme', array( Setup\Permalinks::class, 'activate' ) );
		Setup\Seo::register();
		Navigation\MegaMenuResolver::register();
		Magazine\Journal::register();
		Commerce\Sessions::register();
		Commerce\PersianDate::register();
		Commerce\Orders::register();
		Wallet\Wallet::register();
		Sms\Sms::register();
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
