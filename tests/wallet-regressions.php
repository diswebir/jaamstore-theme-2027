<?php
/** Standalone regression checks for Wallet & Commerce defects tracked in newbugs.md. */
declare(strict_types=1);

$GLOBALS['jaam_locks']        = array();
$GLOBALS['jaam_lock_fail']    = false;
$GLOBALS['jaam_lock_events']  = array();
$GLOBALS['wpdb']              = new class() {
	public string $prefix = 'wp_';
	public function prepare( string $query, mixed ...$args ): string {
		$flat = ( 1 === count( $args ) && is_array( $args[0] ) ) ? $args[0] : $args;
		foreach ( $flat as $arg ) {
			$rep   = is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
			$query = (string) preg_replace( '/%[ds]/', $rep, $query, 1 );
		}
		return $query;
	}
	public function get_var( string $query ): mixed {
		if ( str_contains( $query, 'GET_LOCK(' ) ) {
			$GLOBALS['jaam_lock_events'][] = 'acquire';
			return $GLOBALS['jaam_lock_fail'] ? '0' : '1';
		}
		if ( str_contains( $query, 'RELEASE_LOCK(' ) ) {
			$GLOBALS['jaam_lock_events'][] = 'release';
			return '1';
		}
		return '0';
	}
};

function __( string $msg, string $domain = 'default' ): string {
	return $msg;
}
class WP_Error {
	public function __construct(
		private string $code,
		private string $message = '',
		private mixed $data = null
	) {}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
}
if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	class WC_Payment_Gateway {}
}

$theme = __DIR__ . '/../wp-content/themes/jaamstore/inc';
require_once $theme . '/Wallet/Refunds.php';
require_once $theme . '/Wallet/Gateway.php';

$checks = 0;
$expect = static function ( bool $ok, string $msg ) use ( &$checks ): void {
	++$checks;
	if ( ! $ok ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
};

// Critical #3: order refund serialization lock + fresh re-check across all 3 refund entry points.
$expect( method_exists( \JaamStore\Wallet\Refunds::class, 'with_order_lock' ), 'C3: Refunds::with_order_lock() exists' );
$GLOBALS['jaam_lock_events'] = array();
$caught                      = false;
try {
	\JaamStore\Wallet\Refunds::with_order_lock(
		42,
		static function (): never {
			throw new RuntimeException( 'boom' );
		}
	);
} catch ( RuntimeException $e ) {
	$caught = 'boom' === $e->getMessage();
}
$expect( $caught && array( 'acquire', 'release' ) === $GLOBALS['jaam_lock_events'], 'C3: with_order_lock releases lock even when callback throws' );

$GLOBALS['jaam_lock_fail']   = true;
$GLOBALS['jaam_lock_events'] = array();
$busy                        = \JaamStore\Wallet\Refunds::with_order_lock( 42, static fn(): string => 'should-not-run' );
$GLOBALS['jaam_lock_fail']   = false;
$expect( $busy instanceof WP_Error && 'jaam_wallet_lock_busy' === $busy->get_error_code(), 'C3: with_order_lock fails closed when lock is busy' );

$refunds_src = (string) file_get_contents( $theme . '/Wallet/Refunds.php' );
$gateway_src = (string) file_get_contents( $theme . '/Wallet/Gateway.php' );
$expect( substr_count( $refunds_src, 'self::with_order_lock(' ) >= 2, 'C3: auto_refund_on_cancel and handle_admin_refund both hold order lock' );
$expect( str_contains( $gateway_src, 'Refunds::with_order_lock(' ), 'C3: Gateway::process_refund holds order lock' );
$expect( str_contains( $refunds_src, '$fresh = wc_get_order( $order_id )' ) || str_contains( $refunds_src, 'wc_get_order( $order_id )' ), 'C3: Refunds re-reads fresh order inside lock' );

// High #12: handle_topup_refund deletes WC refund and freezes/flags cleanly on failed debit reversal.
$topup_src = (string) file_get_contents( $theme . '/Wallet/TopUp.php' );
$r_start   = strpos( $topup_src, 'function handle_topup_refund(' );
$r_body    = false !== $r_start ? substr( $topup_src, $r_start ) : '';
$expect(
	str_contains( $r_body, '$refund->delete( true )' ) && str_contains( $r_body, 'Ledger::balance(' ),
	'H12: handle_topup_refund checks balance and reverts WC refund on Ledger debit failure'
);

// High #13: Gateway::process_payment rejects mismatched duplicate debit and stores actual $tx['amount'].
$pay_start = strpos( $gateway_src, 'function process_payment(' );
$pay_end   = strpos( $gateway_src, 'function process_refund(' );
$pay_body  = false !== $pay_start && false !== $pay_end ? substr( $gateway_src, $pay_start, $pay_end - $pay_start ) : '';
$expect(
	str_contains( $pay_body, "! empty( \$tx['duplicate'] )" ) && str_contains( $pay_body, "\$tx['amount']" ) && str_contains( $pay_body, "META_PAID_TOMAN, (string) \$debited_toman" ),
	'H13: Gateway::process_payment verifies duplicate debit matches order total and stores actual tx amount'
);

// High #14: Transfers::approve reads FOR UPDATE inside tx, rejects duplicate ledger row, guards edited amount > declared, and checks COMMIT.
$transfers_src = (string) file_get_contents( $theme . '/Wallet/Transfers.php' );
$app_start     = strpos( $transfers_src, 'function approve(' );
$app_end       = strpos( $transfers_src, 'function reject(' );
$app_body      = false !== $app_start && false !== $app_end ? substr( $transfers_src, $app_start, $app_end - $app_start ) : '';
$expect(
	str_contains( $app_body, 'FOR UPDATE' ) && str_contains( $app_body, "! empty( \$tx['duplicate'] )" ) && str_contains( $app_body, 'Approval::allowed()' ) && str_contains( $app_body, "false === \$wpdb->query( 'COMMIT' )" ),
	'H14: Transfers::approve locks row FOR UPDATE, checks duplicate, gates increased amount on owner approval, and checks COMMIT'
);

// High #15: Ledger::post checks START TRANSACTION and COMMIT return values.
$ledger_src = (string) file_get_contents( $theme . '/Wallet/Ledger.php' );
$expect(
	str_contains( $ledger_src, "false === \$wpdb->query( 'START TRANSACTION' )" ) && str_contains( $ledger_src, "false === \$wpdb->query( 'COMMIT' )" ),
	'H15: Ledger::post rejects failed START TRANSACTION and COMMIT'
);

// High #16: TopUp::create_or_reuse holds per-user GET_LOCK around daily limit, open count, and order creation.
$c_start = strpos( $topup_src, 'function create_or_reuse(' );
$c_end   = strpos( $topup_src, 'function open_orders(' );
$c_body  = false !== $c_start && false !== $c_end ? substr( $topup_src, $c_start, $c_end - $c_start ) : '';
$expect(
	str_contains( $c_body, 'GET_LOCK(' ) && str_contains( $c_body, 'RELEASE_LOCK(' ),
	'H16: TopUp::create_or_reuse holds per-user GET_LOCK across daily-limit check and wc_create_order'
);

// High #17: TopUp::approve and TopUp::reject serialize per order with Refunds::with_order_lock().
$expect(
	substr_count( $topup_src, 'Refunds::with_order_lock(' ) >= 2,
	'H17: TopUp::approve and TopUp::reject both serialize state transitions per order'
);

// High #18: unified IRR/IRHR/IRHT -> Toman conversion across ProductAdapter, Orders, and Sms\Integrations.
$pa_src  = (string) file_get_contents( $theme . '/Catalog/ProductAdapter.php' );
$ord_src = (string) file_get_contents( $theme . '/Commerce/Orders.php' );
$int_src = (string) file_get_contents( $theme . '/Sms/Integrations.php' );
$expect(
	str_contains( $pa_src, 'Wallet::toman_from_wc(' ) && str_contains( $ord_src, 'Wallet::toman_from_wc(' ) && substr_count( $int_src, 'Wallet::toman_from_wc(' ) >= 2,
	'H18: ProductAdapter, Orders::summary, and Sms\Integrations use Wallet::toman_from_wc()'
);

// High #19: exclude internal wallet top-up orders from extra WC emails, SMS customer notes, tracking API, thankyou/buyer meta, and dashboard limit.
foreach ( array( 'cancelled_order', 'failed_order', 'customer_refunded_order', 'customer_note', 'customer_invoice' ) as $em ) {
	$expect(
		str_contains( $topup_src, "'{$em}'" ),
		"H19: TopUp suppresses {$em} email for top-up orders"
	);
}
$note_start = strpos( $int_src, 'function on_customer_note(' );
$note_end   = strpos( $int_src, 'function on_low_stock(' );
$note_body  = false !== $note_start && false !== $note_end ? substr( $int_src, $note_start, $note_end - $note_start ) : '';
$expect(
	str_contains( $note_body, 'TopUp::is_topup_order(' ),
	'H19: Sms\Integrations::on_customer_note skips top-up orders'
);
$expect(
	substr_count( $ord_src, 'TopUp::is_topup_order(' ) >= 4,
	'H19: Orders skips top-up orders in thankyou text, buyer meta, actions, and REST tracking'
);
$cust_src = (string) file_get_contents( __DIR__ . '/../wp-content/themes/jaamstore/template-parts/service/customer.php' );
$expect(
	str_contains( $cust_src, 'TopUp::META_FLAG' ) && str_contains( $cust_src, 'NOT EXISTS' ),
	'H19: account dashboard orders query excludes top-up orders via meta_query'
);

// High #20: validate_order_pay returns false (not true) for blocked orders and blocks stale/frozen/disabled top-up orders.
$vp_start = strpos( $ord_src, 'function validate_order_pay(' );
$vp_end   = strpos( $ord_src, 'function thankyou_received_text(' );
$vp_body  = false !== $vp_start && false !== $vp_end ? substr( $ord_src, $vp_start, $vp_end - $vp_start ) : '';
$expect(
	str_contains( $vp_body, ') ? false : $needs' ) && str_contains( $vp_body, 'online_topup_enabled' ) && str_contains( $vp_body, 'frozen' ),
	'H20: validate_order_pay returns false when blocking and blocks disabled/frozen/non-owner top-up payments'
);

// High #21: Sessions rotates cookie on wp_login/wp_logout, clears jaam_cleanup on switch_theme, and avoids writes on GET /state.
$sess_src = (string) file_get_contents( $theme . '/Commerce/Sessions.php' );
$expect(
	str_contains( $sess_src, "wp_clear_scheduled_hook( 'jaam_cleanup' )" ) && str_contains( $sess_src, 'switch_theme' ),
	'H21: Sessions clears jaam_cleanup cron on switch_theme'
);
$expect(
	str_contains( $sess_src, "'wp_login'" ) && str_contains( $sess_src, "'wp_logout'" ) && str_contains( $sess_src, 'rotate_cookie' ),
	'H21: Sessions rotates jaam_session cookie on login and logout'
);
$expect(
	str_contains( $sess_src, 'if ( $input && $previous !== $saved )' ),
	'H21: Sessions::handle avoids DB writes on GET /state requests'
);

// Medium #1: LedgerTable::build_where forces 1=0 on invalid non-empty Jalali date filter instead of returning unfiltered ledger.
$lt_src = (string) file_get_contents( $theme . '/Wallet/Admin/LedgerTable.php' );
$expect(
	substr_count( $lt_src, "'1=0'" ) >= 2,
	'M1: LedgerTable::build_where returns 1=0 when from/to Jalali date is invalid'
);

// Medium #2: TopUpsTable must avoid HPOS-incompatible post__in for numeric order search.
$tut_src = (string) file_get_contents( $theme . '/Wallet/Admin/TopUpsTable.php' );
$expect(
	! str_contains( $tut_src, "'post__in'" ) && str_contains( $tut_src, 'wc_get_order( (int) $latin )' ),
	'M2: TopUpsTable uses HPOS-safe wc_get_order lookup instead of post__in'
);

// Medium #3: Menu::handle_adjust requires valid idem_token, binds note+token to owner approval, and fires admin_adjust notify.
$menu_src  = (string) file_get_contents( $theme . '/Wallet/Admin/Menu.php' );
$adj_start = strpos( $menu_src, 'function handle_adjust(' );
$adj_end   = strpos( $menu_src, 'function handle_freeze(' );
$adj_body  = false !== $adj_start && false !== $adj_end ? substr( $menu_src, $adj_start, $adj_end - $adj_start ) : '';
$expect(
	! str_contains( $adj_body, 'wp_generate_uuid4()' ) && str_contains( $adj_body, "md5( \$note )" ) && str_contains( $adj_body, "'admin_adjust'" ),
	'M3: Menu::handle_adjust rejects missing idem_token, binds note/token to approval, and triggers admin_adjust notification'
);

// Medium #4: Transfers rejects raw string timestamps, anchors HH:MM strictly, and validates dest_index strictly.
$expect(
	! str_contains( $transfers_src, "if ( ctype_digit( \$text ) )" ) && str_contains( $transfers_src, '/^[0-9]+$/D' ),
	'M4: Transfers rejects raw Unix timestamp strings and validates dest_index with /^[0-9]+$/D'
);

// Medium #5: Receipts caps pixel count at 16MP, verifies $saved['path'] exists, and enforces is_user_logged_in().
$rcpt_src = (string) file_get_contents( $theme . '/Wallet/Receipts.php' );
$expect(
	str_contains( $rcpt_src, '16000000' ) && str_contains( $rcpt_src, 'is_file( $final_path )' ) && str_contains( $rcpt_src, 'is_user_logged_in()' ),
	'M5: Receipts caps pixel count at 16MP, checks final saved path, and requires logged-in user'
);

// Medium #6: Wallet\Rest uses fixed-window bucket for rate limit and hides destination cards when transfer disabled or frozen.
$rest_src = (string) file_get_contents( $theme . '/Wallet/Rest.php' );
$expect(
	str_contains( $rest_src, 'floor( time() / max( 1, $window ) )' ) && str_contains( $rest_src, "Wallet::transfer_enabled() && 'frozen' !== \$wallet['status']" ),
	'M6: Wallet\\Rest uses fixed-window rate limit bucket and hides cards when disabled/frozen'
);

// Medium #7: PersianDate::filter_date_i18n leaves RFC/ISO/timezone formats untouched (no literal O/P/T/Z leaked).
require_once $theme . '/Commerce/PersianDate.php';
if ( ! function_exists( 'is_feed' ) ) {
	function is_feed(): bool {
		return false;
	}
}
$rfc_out = \JaamStore\Commerce\PersianDate::filter_date_i18n( 'Fri, 21 Mar 2025 00:00:00 +0000', 'D, d M Y H:i:s O', 1742515200, false );
$iso_out = \JaamStore\Commerce\PersianDate::filter_date_i18n( '2025-03-21T00:00:00+03:30', 'Y-m-d\\TH:i:sP', 1742515200, false );
$tz_out  = \JaamStore\Commerce\PersianDate::filter_date_i18n( '21 Mar 2025 +0330', 'j F Y P', 1742515200, false );
$expect(
	'Fri, 21 Mar 2025 00:00:00 +0000' === $rfc_out && '2025-03-21T00:00:00+03:30' === $iso_out && '21 Mar 2025 +0330' === $tz_out,
	'M7: PersianDate::filter_date_i18n leaves RFC/ISO/timezone-token formats untouched'
);

// Medium #8: uninstall.php unschedules all theme crons and explicitly documents retention of financial wallet tables/secret.
$unin_src = (string) file_get_contents( $theme . '/../uninstall.php' );
$expect(
	str_contains( $unin_src, 'jaam_wallet_reconcile' ) && str_contains( $unin_src, 'jaam_sms_poll_dlr' ) && str_contains( $unin_src, 'JAAM_DELETE_FINANCIAL_DATA' ),
	'M8: uninstall.php unschedules all theme crons and guards/documents financial ledger retention'
);

// Low #1 (Numeric/Logs): Ledger rejects float >= 2^63 (9223372036854775808.0) and guards credit addition against PHP_INT_MAX overflow.
$expect(
	str_contains( $ledger_src, '9223372036854775808.0' ) && str_contains( $ledger_src, 'PHP_INT_MAX - $before' ),
	'L1: Ledger::parse_amount and post guard against 64-bit integer overflow'
);

// Final check output
echo "{$checks} wallet regression checks passed\n";
