<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

use JaamStore\UI\Icons;

/** Register the My Account /wallet/ endpoint, navigation entry, and dashboard card. */
final class Account {

	/** Register WordPress rewrite and WooCommerce My Account hooks. */
	public static function register(): void {
		add_action( 'init', array( self::class, 'add_endpoint' ), 5 );
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu_items' ), 25 );
		add_action( 'woocommerce_account_wallet_endpoint', array( self::class, 'render_endpoint' ) );
	}

	/** Register the wallet rewrite endpoint and flush rules once when added. */
	public static function add_endpoint(): void {
		add_rewrite_endpoint( 'wallet', EP_ROOT | EP_PAGES );
		if ( get_option( Schema::REWRITE_OPTION ) !== Schema::SCHEMA_VERSION ) {
			flush_rewrite_rules( false );
			update_option( Schema::REWRITE_OPTION, Schema::SCHEMA_VERSION );
		}
	}

	/**
	 * Expose wallet as a WooCommerce account query var.
	 *
	 * @param array<string,string>|mixed $vars
	 * @return array<string,string>
	 */
	public static function query_vars( mixed $vars ): array {
		$list           = is_array( $vars ) ? $vars : array();
		$list['wallet'] = 'wallet';
		return $list;
	}

	/**
	 * Insert the Wallet tab immediately after Orders when the wallet is enabled.
	 *
	 * @param array<string,string>|mixed $items
	 * @return array<string,string>
	 */
	public static function menu_items( mixed $items ): array {
		$list = is_array( $items ) ? $items : array();
		if ( ! Wallet::enabled() ) {
			return $list;
		}
		$out      = array();
		$inserted = false;
		foreach ( $list as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'orders' === $key ) {
				$out['wallet'] = __( 'کیف پول', 'jaamstore' );
				$inserted      = true;
			}
		}
		if ( ! $inserted ) {
			$out['wallet'] = __( 'کیف پول', 'jaamstore' );
		}
		return $out;
	}

	/** Render the Design A wallet panel inside /my_account/wallet/. */
	public static function render_endpoint(): void {
		if ( ! Wallet::enabled() ) {
			echo '<p class="jaam-wallet-disabled">' . esc_html__( 'کیف پول در حال حاضر غیرفعال است.', 'jaamstore' ) . '</p>';
			return;
		}
		if ( ! is_user_logged_in() ) {
			echo '<p class="jaam-wallet-disabled">' . esc_html__( 'برای مشاهده کیف پول ابتدا وارد حساب کاربری شوید.', 'jaamstore' ) . '</p>';
			return;
		}
		$user_id        = get_current_user_id();
		$wallet         = Ledger::wallet( $user_id );
		$stats          = Ledger::stats( $user_id );
		$pending        = Transfers::pending_for_user( $user_id );
		$pending_topups = array_map( array( TopUp::class, 'present' ), TopUp::pending_for_user( $user_id ) );
		$history        = Ledger::history( $user_id, 'all', 1, 10 );
		get_template_part(
			'template-parts/wallet/overview',
			null,
			array(
				'user_id'        => $user_id,
				'wallet'         => $wallet,
				'stats'          => $stats,
				'pending'        => $pending,
				'pending_topups' => $pending_topups,
				'history'        => $history,
			)
		);
	}

	/** Render the 5th Design A charcoal wallet card in My Account dashboard (.account-cards). */
	public static function render_dashboard_card( int $user_id ): void {
		if ( ! Wallet::enabled() || $user_id <= 0 ) {
			return;
		}
		$wallet = Ledger::wallet( $user_id );
		$url    = Wallet::endpoint_url();
		?>
		<a class="account-wallet-card" href="<?php echo esc_url( $url ); ?>">
			<span class="account-card-icon"><?php echo wp_kses( Icons::get( 'wallet-cards', 20 ), Icons::allowed() ); ?></span>
			<span class="account-card-copy">
				<strong><?php esc_html_e( 'کیف پول جم استور', 'jaamstore' ); ?></strong>
				<small class="tnum"><?php echo esc_html( Wallet::format_toman( $wallet['balance'] ) ); ?></small>
			</span>
			<?php if ( 'frozen' === $wallet['status'] ) : ?>
				<span class="account-wallet-pill is-frozen"><?php esc_html_e( 'مسدود', 'jaamstore' ); ?></span>
			<?php endif; ?>
			<span class="account-card-arrow"><?php echo wp_kses( Icons::get( 'chevron-left', 18 ), Icons::allowed() ); ?></span>
		</a>
		<?php
	}
}
