<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

use JaamStore\Catalog\Normalizer;

/** Coordinate wallet settings, currency conversion, feature gates, and WordPress hook registration. */
final class Wallet {

	/** Register all wallet services and lifecycle hooks. */
	public static function register(): void {
		add_action( 'after_switch_theme', array( Schema::class, 'install' ) );
		add_action( 'init', static fn() => Schema::install( false ), 2 );
		add_action( 'switch_theme', array( Schema::class, 'deactivate' ) );
		add_action( 'jaam_wallet_reconcile', array( Ledger::class, 'reconcile_all' ) );
		add_action( 'jaam_wallet_cleanup', array( TopUp::class, 'cleanup_abandoned' ) );
		add_filter(
			'jaam_protected_payment_options',
			static function ( mixed $keys ): array {
				$list = is_array( $keys ) ? $keys : array();
				foreach ( array( 'woocommerce_jaam_wallet_settings', Schema::SECRET_OPTION ) as $protected ) {
					if ( ! in_array( $protected, $list, true ) ) {
						$list[] = $protected;
					}
				}
				return $list;
			}
		);
		add_filter(
			'pre_update_option_' . \JaamStore\Admin\ThemeOptions\OptionsSchema::KEY,
			static function ( mixed $value, mixed $old ): mixed {
				if ( \JaamStore\Staff\Approval::owner() > 0 && is_array( $value ) && is_array( $old ) ) {
					$old_wallet   = is_array( $old['wallet'] ?? null ) ? $old['wallet'] : array();
					$new_wallet   = is_array( $value['wallet'] ?? null ) ? $value['wallet'] : array();
					$guarded_keys = array( 'cards', 'owner_approval_threshold', 'enabled', 'online_topup', 'transfer_enabled', 'bale_notify', 'max_topup', 'daily_limit' );
					$changed      = false;
					$snapshot     = array();
					foreach ( $guarded_keys as $gk ) {
						if ( ( $new_wallet[ $gk ] ?? null ) !== ( $old_wallet[ $gk ] ?? null ) ) {
							$changed = true;
						}
						$snapshot[ $gk ] = array( $old_wallet[ $gk ] ?? null, $new_wallet[ $gk ] ?? null );
					}
					if ( $changed ) {
						\JaamStore\Staff\Approval::check(
							'تغییر تنظیمات حساس یا کارت‌های بانکی کیف پول',
							serialize( $snapshot )
						);
					}
				}
				return $value;
			},
			PHP_INT_MAX,
			2
		);
		add_filter(
			'woocommerce_payment_gateways',
			static function ( mixed $gateways ): array {
				$list = is_array( $gateways ) ? $gateways : array();
				if ( class_exists( '\WC_Payment_Gateway' ) ) {
					$list[] = Gateway::class;
				}
				return $list;
			}
		);
		add_action( 'woocommerce_review_order_before_payment', array( self::class, 'render_checkout_deficit_notice' ) );
		add_action( 'woocommerce_pay_order_before_submit', array( self::class, 'render_order_pay_deficit_notice' ) );
		TopUp::register();
		Transfers::register();
		Receipts::register();
		Refunds::register();
		Rest::register();
		Account::register();
		Notifications::register();
		if ( is_admin() ) {
			Admin\Menu::register();
			Admin\UserProfile::register();
		}
	}

	/**
	 * Read sanitized wallet settings from Theme Options.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		return function_exists( 'jaam_settings' ) ? jaam_settings( 'wallet' ) : array();
	}

	/** Whether WooCommerce currency can be mapped cleanly to integer Toman amounts. */
	public static function currency_supported(): bool {
		if ( ! function_exists( 'get_woocommerce_currency' ) ) {
			return false;
		}
		$currency = get_woocommerce_currency();
		if ( in_array( $currency, array( 'IRT', 'IRHR', 'IRHT', 'IRR' ), true ) ) {
			return true;
		}
		return function_exists( 'wc_get_price_decimals' ) && 0 === wc_get_price_decimals();
	}

	/** Whether the wallet subsystem is globally enabled and compatible with store currency. */
	public static function enabled(): bool {
		if ( ! function_exists( 'WC' ) || ! self::currency_supported() ) {
			return false;
		}
		return ! empty( self::settings()['enabled'] );
	}

	/** Whether online gateway top-up is enabled (strictly disabled in inquiry mode). */
	public static function online_topup_enabled(): bool {
		if ( ! self::enabled() ) {
			return false;
		}
		$orders_mode = (string) ( jaam_settings( 'orders' )['mode'] ?? 'online' );
		return 'online' === $orders_mode && ! empty( self::settings()['online_topup'] );
	}

	/** Whether card-to-card transfer top-up is enabled with at least one active destination card. */
	public static function transfer_enabled(): bool {
		return self::enabled() && ! empty( self::settings()['transfer_enabled'] ) && ! empty( self::destination_cards( true ) );
	}

	/** Minimum allowed top-up amount in integer Toman. */
	public static function min_topup(): int {
		$val = Ledger::parse_amount( self::settings()['min_topup'] ?? 50000 );
		return $val > 0 ? $val : 50000;
	}

	/** Maximum allowed single top-up amount in integer Toman. */
	public static function max_topup(): int {
		$val = Ledger::parse_amount( self::settings()['max_topup'] ?? 50000000 );
		return $val >= self::min_topup() ? $val : max( self::min_topup(), 50000000 );
	}

	/** Daily cumulative top-up limit in Toman (0 = unlimited). */
	public static function daily_limit(): int {
		return max( 0, Ledger::parse_amount( self::settings()['daily_limit'] ?? 50000000 ) );
	}

	/** Threshold above which manual admin adjustments require Bale owner approval when configured. */
	public static function owner_approval_threshold(): int {
		return max( 0, Ledger::parse_amount( self::settings()['owner_approval_threshold'] ?? 10000000 ) );
	}

	/** Maximum receipt upload size in megabytes. */
	public static function max_receipt_mb(): int {
		$raw = (int) ( self::settings()['max_receipt_mb'] ?? 5 );
		return max( 1, min( 10, $raw ) );
	}

	/**
	 * Parse preset top-up chips from comma-separated settings text.
	 *
	 * @return list<int>
	 */
	public static function presets(): array {
		$raw   = (string) ( self::settings()['presets'] ?? '500000,1000000,2500000,5000000,10000000' );
		$min   = self::min_topup();
		$max   = self::max_topup();
		$items = array();
		foreach ( explode( ',', $raw ) as $part ) {
			$num = Ledger::parse_amount( $part );
			if ( $num >= $min && $num <= $max ) {
				$items[ $num ] = $num;
			}
		}
		if ( ! $items ) {
			foreach ( array( 500000, 1000000, 2500000, 5000000, 10000000 ) as $fallback ) {
				if ( $fallback >= $min && $fallback <= $max ) {
					$items[ $fallback ] = $fallback;
				}
			}
		}
		sort( $items, SORT_NUMERIC );
		return array_slice( $items, 0, 8 );
	}

	/**
	 * Return configured destination bank cards for card-to-card transfers.
	 *
	 * @return list<array{index:int,bank:string,holder:string,card:string,card_formatted:string,card_masked:string,iban:string,iban_formatted:string,enabled:bool,valid_card:bool,valid_iban:bool}>
	 */
	public static function destination_cards( bool $only_enabled = true ): array {
		$rows = self::settings()['cards'] ?? array();
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $idx => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$enabled    = ! empty( $row['enabled'] );
			$card       = (string) preg_replace( '/[^0-9]/', '', Normalizer::latin( (string) ( $row['card'] ?? '' ) ) );
			$iban       = strtoupper( (string) preg_replace( '/\s+/', '', Normalizer::latin( (string) ( $row['iban'] ?? '' ) ) ) );
			$valid_card = Ledger::valid_card( $card );
			$valid_iban = '' === $iban || Ledger::valid_iban( $iban );
			if ( $only_enabled && ( ! $enabled || ! $valid_card || '' === trim( (string) ( $row['holder'] ?? '' ) ) ) ) {
				continue;
			}
			$safe_iban = ( $only_enabled && ! $valid_iban ) ? '' : $iban;
			$out[]     = array(
				'index'          => (int) $idx,
				'bank'           => trim( (string) ( $row['bank'] ?? '' ) ),
				'holder'         => trim( (string) ( $row['holder'] ?? '' ) ),
				'card'           => $card,
				'card_formatted' => Ledger::format_card( $card ),
				'card_masked'    => Ledger::mask_card( $card ),
				'iban'           => $safe_iban,
				'iban_formatted' => '' !== $safe_iban ? Ledger::format_iban( $safe_iban ) : '',
				'enabled'        => $enabled,
				'valid_card'     => $valid_card,
				'valid_iban'     => $valid_iban,
			);
		}
		return $out;
	}

	/** Convert a WooCommerce monetary amount into whole integer Toman. */
	public static function toman_from_wc( float $amount, ?string $currency = null ): int {
		$cur = $currency ?? ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRT' );
		if ( 'IRR' === $cur ) {
			return max( 0, (int) round( $amount / 10 ) );
		}
		if ( 'IRHR' === $cur ) {
			return max( 0, (int) round( $amount * 100 ) );
		}
		if ( 'IRHT' === $cur ) {
			return max( 0, (int) round( $amount * 1000 ) );
		}
		return max( 0, (int) round( $amount ) );
	}

	/** Convert whole integer Toman back to WooCommerce currency units. */
	public static function wc_from_toman( int $toman, ?string $currency = null ): float {
		$cur = $currency ?? ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRT' );
		if ( 'IRR' === $cur ) {
			return (float) ( max( 0, $toman ) * 10 );
		}
		if ( 'IRHR' === $cur ) {
			return (float) max( 0, $toman ) / 100;
		}
		if ( 'IRHT' === $cur ) {
			return (float) max( 0, $toman ) / 1000;
		}
		return (float) max( 0, $toman );
	}

	/** Format an integer Toman amount with Persian digits and thousand separators. */
	public static function format_toman( int $toman ): string {
		return Normalizer::fa( number_format( max( 0, $toman ), 0, '', '٬' ) ) . ' ' . __( 'تومان', 'jaamstore' );
	}

	/** Return the customer wallet endpoint URL inside My Account. */
	public static function endpoint_url(): string {
		if ( function_exists( 'wc_get_account_endpoint_url' ) ) {
			return (string) wc_get_account_endpoint_url( 'wallet' );
		}
		return home_url( '/my_account/wallet/' );
	}

	/** Render an informational insufficient-balance card on classic checkout (no partial payment). */
	public static function render_checkout_deficit_notice(): void {
		$orders_mode = (string) ( jaam_settings( 'orders' )['mode'] ?? 'online' );
		$cart        = \JaamStore\Commerce\Sessions::cart();
		if ( ! self::enabled() || empty( self::settings()['gateway_enabled'] ) || 'online' !== $orders_mode || ! is_user_logged_in() || null === $cart ) {
			return;
		}
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
			return;
		}
		$required = self::toman_from_wc( (float) $cart->get_total( 'edit' ) );
		if ( $required <= 0 ) {
			return;
		}
		self::render_deficit_card( get_current_user_id(), $required );
	}

	/** Render an informational insufficient-balance card on the order-pay screen. */
	public static function render_order_pay_deficit_notice(): void {
		$orders_mode = (string) ( jaam_settings( 'orders' )['mode'] ?? 'online' );
		if ( ! self::enabled() || empty( self::settings()['gateway_enabled'] ) || 'online' !== $orders_mode || ! is_user_logged_in() ) {
			return;
		}
		$order_id = absint( get_query_var( 'order-pay' ) );
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! ( $order instanceof \WC_Order ) || TopUp::is_topup_order( $order ) || $order->get_customer_id() !== get_current_user_id() ) {
			return;
		}
		$required = self::toman_from_wc( (float) $order->get_total(), $order->get_currency() );
		if ( $required <= 0 ) {
			return;
		}
		self::render_deficit_card( get_current_user_id(), $required );
	}

	/** Render the shared Design A insufficient-balance card when wallet balance cannot cover full total. */
	private static function render_deficit_card( int $user_id, int $required ): void {
		$wallet = Ledger::wallet( $user_id );
		if ( 'frozen' === $wallet['status'] || $wallet['balance'] >= $required ) {
			return;
		}
		$deficit = $required - $wallet['balance'];
		?>
		<div class="jaam-wallet-gw is-low" role="region" aria-label="<?php esc_attr_e( 'وضعیت کیف پول جم', 'jaamstore' ); ?>">
			<div class="jaam-wallet-gw-head">
				<span class="jaam-wallet-gw-title"><?php esc_html_e( 'پرداخت با کیف پول جم', 'jaamstore' ); ?></span>
				<span class="jaam-wallet-gw-badge is-low"><?php esc_html_e( 'موجودی ناکافی', 'jaamstore' ); ?></span>
			</div>
			<div class="jaam-wallet-gw-lines">
				<div><span><?php esc_html_e( 'مبلغ سفارش:', 'jaamstore' ); ?></span><b><?php echo esc_html( self::format_toman( $required ) ); ?></b></div>
				<div><span><?php esc_html_e( 'موجودی فعلی:', 'jaamstore' ); ?></span><b><?php echo esc_html( self::format_toman( $wallet['balance'] ) ); ?></b></div>
				<div><span><?php esc_html_e( 'کسری موجودی:', 'jaamstore' ); ?></span><b class="is-short"><?php echo esc_html( self::format_toman( $deficit ) ); ?></b></div>
			</div>
			<p class="jaam-wallet-gw-note"><?php esc_html_e( 'پرداخت فقط به‌صورت کامل از کیف پول یا از طریق درگاه بانکی امکان‌پذیر است.', 'jaamstore' ); ?></p>
			<a class="jaam-wallet-gw-cta" href="<?php echo esc_url( add_query_arg( 'tab', 'topup', self::endpoint_url() ) ); ?>"><?php esc_html_e( 'شارژ کیف پول (یا انتخاب درگاه بانکی)', 'jaamstore' ); ?></a>
		</div>
		<?php
	}
}
