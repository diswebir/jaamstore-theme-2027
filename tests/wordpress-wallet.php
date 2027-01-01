<?php
/** Disposable site only, after wordpress-integration.php. */
use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Commerce\PersianDate;
use JaamStore\Staff\Bale;
use JaamStore\Wallet\{Gateway, Ledger, Notifications, Receipts, Refunds, Schema, TopUp, Transfers, Wallet};

if ( ! defined( 'ABSPATH' ) || getenv( 'JAAM_DISPOSABLE' ) !== '1' || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Disposable site required' );
}

$checks = 0;
$expect = static function ( bool $ok, string $name ) use ( &$checks ): void {
	++$checks;
	if ( ! $ok ) {
		throw new RuntimeException( 'Wallet check failed: ' . $name );
	}
};

global $wpdb;
Schema::install( true );

// 1. Tables & capabilities (G1).
foreach ( array( 'jaam_wallets', 'jaam_wallet_tx', 'jaam_wallet_transfers' ) as $suffix ) {
	$table = $wpdb->prefix . $suffix;
	$expect( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table, 'table exists: ' . $suffix );
}
$admin_role = get_role( 'administrator' );
$mgr_role   = get_role( 'shop_manager' );
$expect(
	$admin_role instanceof WP_Role &&
	$admin_role->has_cap( Schema::CAP_VIEW ) &&
	$admin_role->has_cap( Schema::CAP_REVIEW ) &&
	$admin_role->has_cap( Schema::CAP_MANAGE ),
	'admin role has all wallet caps'
);
$expect(
	$mgr_role instanceof WP_Role &&
	$mgr_role->has_cap( Schema::CAP_VIEW ) &&
	$mgr_role->has_cap( Schema::CAP_REVIEW ) &&
	! $mgr_role->has_cap( Schema::CAP_MANAGE ),
	'shop_manager can review but not manage wallet'
);

// Owner-protected options include both gateway settings and HMAC secret (G12, Bug #9).
$protected_opts = (array) apply_filters( 'jaam_protected_payment_options', array() );
$expect( in_array( 'woocommerce_jaam_wallet_settings', $protected_opts, true ), 'wallet gateway settings protected' );
$expect( in_array( Schema::SECRET_OPTION, $protected_opts, true ), 'wallet HMAC secret option protected' );

// Configure wallet with valid test destination card.
$orig_opts              = get_option( OptionsSchema::KEY, array() );
$opts                   = is_array( $orig_opts ) ? $orig_opts : array();
$opts['orders']['mode'] = 'online';
$opts['wallet']         = array(
	'enabled'                  => true,
	'online_topup'             => true,
	'gateway_enabled'          => true,
	'auto_refund_on_cancel'    => true,
	'min_topup'                => '50000',
	'max_topup'                => '50000000',
	'daily_limit'              => '50000000',
	'presets'                  => '500000,1000000,2500000',
	'transfer_enabled'         => true,
	'transfer_guide'           => 'راهنمای تست',
	'max_receipt_mb'           => 5,
	'cards'                    => array(
		array(
			'bank'    => 'بانک ملی',
			'holder'  => 'فروشگاه جم استور',
			'card'    => '6037991199512843',
			'iban'    => 'IR820540102680020817909002',
			'enabled' => true,
		),
		array(
			'bank'    => 'بانک ملت',
			'holder'  => 'فروشگاه جم استور',
			'card'    => '6037991199512843',
			'iban'    => 'IR000000000000000000000000',
			'enabled' => true,
		),
	),
	'owner_approval_threshold' => '10000000',
	'bale_notify'              => false,
	'email_notify'             => false,
);
update_option( OptionsSchema::KEY, $opts );

// Invalid IBAN stripped from customer display while flagged valid_iban=false (G7, Bug #14).
$cust_cards = Wallet::destination_cards( true );
$expect( count( $cust_cards ) === 2 && '' === $cust_cards[1]['iban'] && '' === $cust_cards[1]['iban_formatted'] && false === $cust_cards[1]['valid_iban'], 'invalid IBAN stripped for customers' );

$admin_id   = get_current_user_id();
$buyer_id   = wp_insert_user(
	array(
		'user_login' => 'jaam-wallet-buyer-' . wp_generate_password( 6, false ),
		'user_email' => 'wallet-' . wp_generate_password( 6, false ) . '@example.test',
		'user_pass'  => wp_generate_password(),
		'role'       => 'customer',
	)
);
$manager_id = wp_insert_user(
	array(
		'user_login' => 'jaam-wallet-mgr-' . wp_generate_password( 6, false ),
		'user_email' => 'wallet-mgr-' . wp_generate_password( 6, false ) . '@example.test',
		'user_pass'  => wp_generate_password(),
		'role'       => 'shop_manager',
	)
);
$expect( is_int( $buyer_id ) && $buyer_id > 0 && is_int( $manager_id ) && $manager_id > 0, 'create wallet test users' );
$buyer_user = get_userdata( $buyer_id );
$buyer_mail = $buyer_user instanceof WP_User ? $buyer_user->user_email : '';

// 2. Atomic ledger credit, idempotency, debit, insufficient, frozen (G2).
$c1 = Ledger::post( $buyer_id, 'credit', 200000, 'admin_credit', 'user', $buyer_id, 'wtest:c1', 'شارژ اولیه', $admin_id );
$c2 = Ledger::post( $buyer_id, 'credit', 200000, 'admin_credit', 'user', $buyer_id, 'wtest:c1', 'تکرار', $admin_id );
$expect( ! is_wp_error( $c1 ) && empty( $c1['duplicate'] ) && 200000 === $c1['balance_after'], 'ledger credit updates balance' );
$expect( ! is_wp_error( $c2 ) && ! empty( $c2['duplicate'] ) && 200000 === Ledger::balance( $buyer_id ), 'idempotent credit never double-credits' );

$over = Ledger::post( $buyer_id, 'debit', 250000, 'order_payment', 'order', 999, 'wtest:over', 'بیش از موجودی', $buyer_id );
$expect( is_wp_error( $over ) && 'jaam_wallet_insufficient' === $over->get_error_code(), 'insufficient debit rejected' );

Ledger::freeze( $buyer_id, true, 'تست مسدودی', $admin_id );
$froz = Ledger::post( $buyer_id, 'debit', 10000, 'order_payment', 'order', 998, 'wtest:froz', 'مسدود', $buyer_id );
$expect( is_wp_error( $froz ) && 'jaam_wallet_frozen' === $froz->get_error_code(), 'frozen wallet blocks debit' );
Ledger::freeze( $buyer_id, false, 'رفع تست', $admin_id );

$expect( Ledger::verify_user( $buyer_id )['ok'] === true, 'HMAC chain verifies cleanly' );

// 3. Online top-up gated in inquiry mode (G4, Decision 6).
$opts['orders']['mode'] = 'inquiry';
update_option( OptionsSchema::KEY, $opts );
$expect( ! Wallet::online_topup_enabled(), 'online topup disabled in inquiry mode' );
$expect( is_wp_error( TopUp::create_or_reuse( $buyer_id, 100000 ) ), 'topup order rejected in inquiry mode' );
$opts['orders']['mode'] = 'online';
update_option( OptionsSchema::KEY, $opts );

// Mock enabled gateway whose is_available() returns false on empty REST cart (Bug #4).
$test_gw_filter = static function ( array $gws ): array {
	$gws['jaam_test_online'] = new class() extends WC_Payment_Gateway {
		public function __construct() {
			$this->id      = 'jaam_test_online';
			$this->enabled = 'yes';
			$this->title   = 'درگاه آزمایشی';
		}
		public function is_available(): bool {
			return false;
		}
	};
	return $gws;
};
add_filter( 'woocommerce_payment_gateways', static function ( array $list ): array {
	$list[] = new class() extends WC_Payment_Gateway {
		public function __construct() {
			$this->id      = 'jaam_test_empty_cart_gw';
			$this->enabled = 'yes';
			$this->title   = 'درگاه خالی';
		}
		public function is_available(): bool {
			return false;
		}
	};
	return $list;
} );
if ( WC()->payment_gateways() ) {
	WC()->payment_gateways()->init();
}
$expect( array_key_exists( 'jaam_test_empty_cart_gw', TopUp::eligible_gateways() ), 'eligible_gateways includes enabled gateway even when is_available()=false on empty cart' );
add_filter( 'jaam_wallet_eligible_topup_gateways', $test_gw_filter, 5 );

// Anti-mutation top-up order exploit test (G4, Bug #1).
$top1      = TopUp::create_or_reuse( $buyer_id, 100000 );
$top1_same = TopUp::create_or_reuse( $buyer_id, 100000 );
$top2      = TopUp::create_or_reuse( $buyer_id, 150000 );
// Round 2: daily limit must include open pending top-up orders (no 5x pending bypass).
$opts['wallet']['daily_limit'] = '300000';
update_option( OptionsSchema::KEY, $opts );
$over_daily = TopUp::create_or_reuse( $buyer_id, 60000 );
$expect( is_wp_error( $over_daily ) && 'jaam_wallet_daily_limit' === $over_daily->get_error_code(), 'daily limit counts open pending top-up orders' );
$opts['wallet']['daily_limit'] = '50000000';
update_option( OptionsSchema::KEY, $opts );
remove_filter( 'jaam_wallet_eligible_topup_gateways', $test_gw_filter, 5 );
$expect( ! is_wp_error( $top1 ) && ! is_wp_error( $top1_same ) && $top1['order_id'] === $top1_same['order_id'], 'topup reuses pending order for identical amount' );
$expect( ! is_wp_error( $top2 ) && $top1['order_id'] !== $top2['order_id'], 'topup creates NEW order when amount differs (anti-mutation)' );
$top1_order_check = wc_get_order( (int) $top1['order_id'] );
$expect( 100000 === (int) $top1_order_check->get_meta( TopUp::META_TOMAN ) && 100000 === Wallet::toman_from_wc( (float) $top1_order_check->get_total(), $top1_order_check->get_currency() ), 'original pending topup order amount stays immutable' );

// Mandatory admin-approval defense-in-depth at the Ledger layer.
$bypass_gw = Ledger::post( $buyer_id, 'credit', 50000, 'topup_gateway', 'order', 777771, 'wtest:bypass-gw', 'تلاش دورزدن', $buyer_id, true );
$bypass_0  = Ledger::post( $buyer_id, 'credit', 50000, 'topup_transfer', 'transfer', 777772, 'wtest:bypass-trf', 'تلاش بدون مدیر', 0, true );
$expect( is_wp_error( $bypass_gw ) && 'jaam_wallet_approval_required' === $bypass_gw->get_error_code() && 200000 === Ledger::balance( $buyer_id ), 'ledger blocks customer topup_gateway credit' );
$expect( is_wp_error( $bypass_0 ) && 'jaam_wallet_approval_required' === $bypass_0->get_error_code() && 200000 === Ledger::balance( $buyer_id ), 'ledger blocks actor=0 topup_transfer credit' );

// Unpaid pending top-up MUST NOT queue or credit wallet (Bug #22).
$top_order_id = (int) $top2['order_id'];
TopUp::queue_for_approval( $top_order_id );
$expect( 200000 === Ledger::balance( $buyer_id ) && '' === (string) wc_get_order( $top_order_id )->get_meta( TopUp::META_APPROVAL ), 'unpaid pending topup order refused queue and credit' );

// Late callback on previously cancelled top-up order MUST queue for admin approval WITHOUT auto-crediting.
$top_order = wc_get_order( $top_order_id );
$top_order->update_status( 'cancelled' );
$top_order->payment_complete( 'late-bank-tx-1' );
TopUp::queue_for_approval( $top_order_id );
$top_order = wc_get_order( $top_order_id );
$expect(
	200000 === Ledger::balance( $buyer_id ) &&
	$top_order->has_status( 'on-hold' ) &&
	'pending' === (string) $top_order->get_meta( TopUp::META_APPROVAL ) &&
	'1' !== (string) $top_order->get_meta( TopUp::META_CREDITED ),
	'paid online topup moves to on-hold pending admin approval WITHOUT auto-crediting'
);
$expect( '' === (string) $top_order->get_meta( JaamStore\Commerce\Orders::META ), 'topup order does not receive JM tracking code' );
$expect( 1 <= TopUp::pending_count() && count( TopUp::pending_for_user( $buyer_id ) ) === 1, 'pending online topup helpers report queued order' );
$expect( str_contains( Notifications::bale_message( 'topup:' . $top_order_id ), (string) $top_order_id ), 'Bale message formatted for pending online topup' );

// Queued on-hold online top-up MUST still count toward daily_limit.
$opts['wallet']['daily_limit'] = '300000';
update_option( OptionsSchema::KEY, $opts );
add_filter( 'jaam_wallet_eligible_topup_gateways', $test_gw_filter, 5 );
$over_daily_queued = TopUp::create_or_reuse( $buyer_id, 60000 );
remove_filter( 'jaam_wallet_eligible_topup_gateways', $test_gw_filter, 5 );
$opts['wallet']['daily_limit'] = '50000000';
update_option( OptionsSchema::KEY, $opts );
$expect( is_wp_error( $over_daily_queued ) && 'jaam_wallet_daily_limit' === $over_daily_queued->get_error_code(), 'daily limit counts pending-approval on-hold online topups' );

// Thank-you page shows pending notice (NOT success) while awaiting admin approval.
$_GET['key'] = $top_order->get_order_key();
wp_set_current_user( $buyer_id );
ob_start();
TopUp::render_topup_thankyou( $top_order_id );
$pending_ty = (string) ob_get_clean();
unset( $_GET['key'] );
wp_set_current_user( $admin_id );
$expect( str_contains( $pending_ty, 'در انتظار تأیید مدیر' ) && ! str_contains( $pending_ty, 'با موفقیت شارژ شد' ), 'thankyou shows pending approval notice before admin approves' );

// Customer and anonymous actors cannot approve or reject online top-ups.
$cust_top_app = TopUp::approve( $top_order_id, $buyer_id, 'خودتأیید غیرمجاز' );
$anon_top_app = TopUp::approve( $top_order_id, 0, 'ناشناس' );
$cust_top_rej = TopUp::reject( $top_order_id, $buyer_id, 'غیرمجاز' );
$expect( is_wp_error( $cust_top_app ) && 'jaam_wallet_forbidden' === $cust_top_app->get_error_code(), 'customer cannot approve online topup' );
$expect( is_wp_error( $anon_top_app ) && 'jaam_wallet_forbidden' === $anon_top_app->get_error_code(), 'actor=0 cannot approve online topup' );
$expect( is_wp_error( $cust_top_rej ) && 'jaam_wallet_forbidden' === $cust_top_rej->get_error_code(), 'customer cannot reject online topup' );

// Shop manager approval credits ONCE atomically and completes order; repeat returns 409.
$top_approved = TopUp::approve( $top_order_id, $manager_id, 'تأیید فیش بانکی' );
$top_repeat   = TopUp::approve( $top_order_id, $admin_id, 'تکرار' );
$top_order    = wc_get_order( $top_order_id );
$expect(
	! is_wp_error( $top_approved ) &&
	350000 === Ledger::balance( $buyer_id ) &&
	$top_order->has_status( 'completed' ) &&
	'approved' === (string) $top_order->get_meta( TopUp::META_APPROVAL ) &&
	'1' === (string) $top_order->get_meta( TopUp::META_CREDITED ),
	'shop_manager approve credits online topup once (200k + 150k)'
);
$expect( is_wp_error( $top_repeat ) && 'jaam_wallet_already_reviewed' === $top_repeat->get_error_code() && 350000 === Ledger::balance( $buyer_id ), 'repeat online topup approve blocked with 409' );
$expect( '' === Notifications::bale_message( 'topup:' . $top_order_id ), 'Bale message empty after online topup approved' );

// Tampered META_TOMAN > WC total is queued WITHOUT credit, then capped at actual WC total on admin approval.
$tamper_order = wc_create_order( array( 'customer_id' => $buyer_id, 'created_via' => 'jaam_wallet', 'status' => 'processing' ) );
$tfee         = new WC_Order_Item_Fee();
$tfee->set_name( 'شارژ کیف پول' );
$tfee->set_tax_status( 'none' );
$tfee->set_amount( (string) Wallet::wc_from_toman( 50000, $tamper_order->get_currency() ) );
$tfee->set_total( (string) Wallet::wc_from_toman( 50000, $tamper_order->get_currency() ) );
$tamper_order->add_item( $tfee );
$tamper_order->update_meta_data( TopUp::META_FLAG, '1' );
$tamper_order->update_meta_data( TopUp::META_TOMAN, '500000' );
$tamper_order->calculate_totals( false );
$tamper_order->save();
TopUp::queue_for_approval( $tamper_order->get_id() );
$expect( 350000 === Ledger::balance( $buyer_id ), 'tampered online topup waits for approval before crediting' );
$tamper_app = TopUp::approve( $tamper_order->get_id(), $admin_id, 'بررسی مبلغ واقعی' );
$expect( ! is_wp_error( $tamper_app ) && 400000 === Ledger::balance( $buyer_id ), 'tampered META_TOMAN capped at actual WC order total on approval (350k + 50k)' );

// Rejected online top-up requires reason, cancels order without crediting, and cannot be approved afterwards.
$reject_order = wc_create_order( array( 'customer_id' => $buyer_id, 'created_via' => 'jaam_wallet', 'status' => 'processing' ) );
$rfee         = new WC_Order_Item_Fee();
$rfee->set_name( 'شارژ کیف پول' );
$rfee->set_tax_status( 'none' );
$rfee->set_amount( (string) Wallet::wc_from_toman( 75000, $reject_order->get_currency() ) );
$rfee->set_total( (string) Wallet::wc_from_toman( 75000, $reject_order->get_currency() ) );
$reject_order->add_item( $rfee );
$reject_order->update_meta_data( TopUp::META_FLAG, '1' );
$reject_order->update_meta_data( TopUp::META_TOMAN, '75000' );
$reject_order->calculate_totals( false );
$reject_order->save();
TopUp::queue_for_approval( $reject_order->get_id() );
$no_reason = TopUp::reject( $reject_order->get_id(), $manager_id, '   ' );
$expect( is_wp_error( $no_reason ) && 'jaam_wallet_reason_required' === $no_reason->get_error_code(), 'online topup reject requires mandatory reason' );
$rejected = TopUp::reject( $reject_order->get_id(), $manager_id, 'مغایرت واریز بانکی' );
$reject_order = wc_get_order( $reject_order->get_id() );
$expect( ! is_wp_error( $rejected ) && 'rejected' === (string) $reject_order->get_meta( TopUp::META_APPROVAL ) && $reject_order->has_status( 'cancelled' ) && 400000 === Ledger::balance( $buyer_id ), 'rejected online topup cancels without crediting' );
$after_rej = TopUp::approve( $reject_order->get_id(), $admin_id, 'تلاش پس از رد' );
$expect( is_wp_error( $after_rej ) && 'jaam_wallet_already_reviewed' === $after_rej->get_error_code() && 400000 === Ledger::balance( $buyer_id ), 'approved blocked after online topup rejection' );

// My Account orders query filter excludes top-up orders (Bug #11).
$filtered_q = apply_filters( 'woocommerce_my_account_my_orders_query', array( 'customer' => $buyer_id ) );
$expect( isset( $filtered_q['meta_query'] ) && is_array( $filtered_q['meta_query'] ), 'My Account orders query adds top-up exclusion meta_query' );

// Top-up thankyou privacy check (Bug #8).
$_GET['key'] = $top_order->get_order_key();
wp_set_current_user( 0 );
ob_start();
TopUp::render_topup_thankyou( $top_order_id );
$guest_ty = (string) ob_get_clean();
wp_set_current_user( $buyer_id );
ob_start();
TopUp::render_topup_thankyou( $top_order_id );
$owner_ty = (string) ob_get_clean();
unset( $_GET['key'] );
$expect( ! str_contains( $guest_ty, 'موجودی فعلی' ) && str_contains( $owner_ty, 'موجودی فعلی' ), 'thankyou hides wallet balance from guests and shows to owner' );
wp_set_current_user( $admin_id );

// Top-up refund reversal.
$top_order  = wc_get_order( $top_order_id );
$top_refund = wc_create_refund(
	array(
		'order_id'       => $top_order_id,
		'amount'         => Wallet::wc_from_toman( 50000, $top_order->get_currency() ),
		'reason'         => 'تست برگشت شارژ',
		'refund_payment' => false,
	)
);
$expect( ! is_wp_error( $top_refund ) && 350000 === Ledger::balance( $buyer_id ), 'topup refund debits wallet once' );

// 4. Full-wallet-only payment gateway (G5, Decision 1) + inquiry & cancelled-order guards (Bug #7).
$prod = new WC_Product_Simple();
$prod->set_name( 'کالای تست کیف پول' );
$prod->set_status( 'publish' );
$prod->set_regular_price( (string) Wallet::wc_from_toman( 120000 ) );
$prod->set_manage_stock( true );
$prod->set_stock_quantity( 5 );
$prod_id = $prod->save();

$order = wc_create_order( array( 'customer_id' => $buyer_id ) );
$order->add_product( wc_get_product( $prod_id ), 1 );
$order->set_payment_method( Gateway::ID );
$order->calculate_totals();
$order->save();

$opts['orders']['mode'] = 'inquiry';
update_option( OptionsSchema::KEY, $opts );
wp_set_current_user( $buyer_id );
$gw = new Gateway();
$expect( ! $gw->is_available(), 'wallet gateway unavailable in inquiry mode' );
$expect( 'fail' === $gw->process_payment( $order->get_id() )['result'], 'wallet gateway process_payment fails in inquiry mode' );
$opts['orders']['mode'] = 'online';
update_option( OptionsSchema::KEY, $opts );

$cancelled_unpaid = wc_create_order( array( 'customer_id' => $buyer_id, 'status' => 'cancelled' ) );
$cancelled_unpaid->add_product( wc_get_product( $prod_id ), 1 );
$cancelled_unpaid->calculate_totals();
$cancelled_unpaid->save();
$expect( 'fail' === $gw->process_payment( $cancelled_unpaid->get_id() )['result'], 'wallet gateway rejects cancelled order' );

$pay = $gw->process_payment( $order->get_id() );
$expect( 'success' === $pay['result'] && 230000 === Ledger::balance( $buyer_id ), 'wallet gateway debits full total (350k - 120k)' );
$expect( 4 === (int) wc_get_product( $prod_id )->get_stock_quantity(), 'wallet payment reduces stock by 1' );

// 5. Double-refund exploit prevention (G6, Bug #2).
wp_set_current_user( $admin_id );
$order = wc_get_order( $order->get_id() );
$order->update_status( 'cancelled' );
Refunds::auto_refund_on_cancel( $order->get_id() );
$expect( 350000 === Ledger::balance( $buyer_id ), 'cancelled wallet order auto-refunds once' );
$expect( 0 === Refunds::refundable_toman( wc_get_order( $order->get_id() ) ), 'refundable_toman is 0 after full cancel auto-refund' );
$dbl_ref = $gw->process_refund( $order->get_id(), Wallet::wc_from_toman( 120000, $order->get_currency() ), 'exploit' );
$expect( is_wp_error( $dbl_ref ) && 'jaam_wallet_refund_exceeded' === $dbl_ref->get_error_code() && 350000 === Ledger::balance( $buyer_id ), 'double refund after cancel auto-refund blocked' );

// Partial refund + cancel credits only the exact remainder.
$order_b = wc_create_order( array( 'customer_id' => $buyer_id ) );
$order_b->add_product( wc_get_product( $prod_id ), 1 );
$order_b->set_payment_method( Gateway::ID );
$order_b->calculate_totals();
$order_b->save();
wp_set_current_user( $buyer_id );
$pay_b = $gw->process_payment( $order_b->get_id() );
$expect( 'success' === $pay_b['result'] && 230000 === Ledger::balance( $buyer_id ), 'order B paid via wallet' );
wp_set_current_user( $admin_id );
$part_ref = wc_create_refund(
	array(
		'order_id'       => $order_b->get_id(),
		'amount'         => Wallet::wc_from_toman( 40000, $order_b->get_currency() ),
		'reason'         => 'بازگشت جزئی',
		'refund_payment' => true,
	)
);
$expect( ! is_wp_error( $part_ref ) && 270000 === Ledger::balance( $buyer_id ), 'partial WC wallet refund credits 40k' );
$order_b = wc_get_order( $order_b->get_id() );
$order_b->update_status( 'cancelled' );
$expect( 350000 === Ledger::balance( $buyer_id ), 'cancel after partial refund credits only exact 80k remainder' );
$expect( 0 === Refunds::refundable_toman( wc_get_order( $order_b->get_id() ) ), 'no refundable balance remains on order B' );

// 6. Secure receipts + card-to-card transfers + DB unique pending_lock (G7, G8).
$bad_tmp = wp_tempnam( 'evil.php' );
file_put_contents( $bad_tmp, "<?php echo 'hack'; ?>" );
$bad_res = Receipts::store(
	array(
		'name'     => 'receipt.jpg',
		'tmp_name' => $bad_tmp,
		'size'     => filesize( $bad_tmp ),
		'error'    => UPLOAD_ERR_OK,
	),
	true
);
@unlink( $bad_tmp );
$expect( is_wp_error( $bad_res ), 'fake PHP receipt rejected' );

$png_tmp = wp_tempnam( 'good.png' );
$img     = imagecreatetruecolor( 120, 120 );
imagefilledrectangle( $img, 0, 0, 120, 120, imagecolorallocate( $img, 255, 218, 32 ) );
imagepng( $img, $png_tmp );
imagedestroy( $img );
$file_arr = array(
	'name'     => 'receipt.png',
	'tmp_name' => $png_tmp,
	'size'     => filesize( $png_tmp ),
	'error'    => UPLOAD_ERR_OK,
);

// Strict paid_at validation (Bug #15).
$bad_date_empty = Transfers::create(
	$buyer_id,
	array( 'dest_index' => 0, 'amount' => '100000', 'reference_no' => 'REF0001', 'paid_at' => '' ),
	$file_arr,
	true
);
$expect( is_wp_error( $bad_date_empty ) && 'jaam_wallet_paid_at' === $bad_date_empty->get_error_code(), 'empty paid_at rejected' );
$today_jalali  = PersianDate::format_timestamp( 'Y/m/d', time(), false );
$bad_date_time = Transfers::create(
	$buyer_id,
	array( 'dest_index' => 0, 'amount' => '100000', 'reference_no' => 'REF0002', 'paid_at' => $today_jalali . ' 25:99' ),
	$file_arr,
	true
);
$expect( is_wp_error( $bad_date_time ) && 'jaam_wallet_paid_at' === $bad_date_time->get_error_code(), 'invalid HH:MM paid_at rejected' );

$t1 = Transfers::create(
	$buyer_id,
	array(
		'dest_index'        => 0,
		'amount'            => '100000',
		'reference_no'      => 'REF123456',
		'paid_at'           => $today_jalali . ' — 12:30',
		'sender_card_last4' => '2840',
	),
	$file_arr,
	true
);
$expect( ! is_wp_error( $t1 ) && 'pending' === $t1['status'], 'first transfer created in pending state with valid Jalali paid_at' );

// Second pending transfer must fail with 409 (DB pending_lock).
$png_tmp2 = wp_tempnam( 'good2.png' );
copy( $png_tmp, $png_tmp2 );
$t2 = Transfers::create(
	$buyer_id,
	array(
		'dest_index'   => 0,
		'amount'       => '100000',
		'reference_no' => 'REF654321',
		'paid_at'      => time(),
	),
	array(
		'name'     => 'receipt2.png',
		'tmp_name' => $png_tmp2,
		'size'     => filesize( $png_tmp2 ),
		'error'    => UPLOAD_ERR_OK,
	),
	true
);
$expect( is_wp_error( $t2 ) && 'jaam_wallet_pending_exists' === $t2->get_error_code(), 'second pending transfer blocked' );

// Cancel releases lock so a new transfer succeeds.
$cancelled = Transfers::cancel( (int) $t1['id'], $buyer_id );
$expect( ! is_wp_error( $cancelled ) && 'cancelled' === $cancelled['status'], 'user cancel releases pending lock' );

$t3 = Transfers::create(
	$buyer_id,
	array(
		'dest_index'   => 0,
		'amount'       => '100000',
		'reference_no' => 'REF999888',
		'paid_at'      => time(),
	),
	array(
		'name'     => 'receipt3.png',
		'tmp_name' => $png_tmp2,
		'size'     => filesize( $png_tmp2 ),
		'error'    => UPLOAD_ERR_OK,
	),
	true
);
@unlink( $png_tmp );
@unlink( $png_tmp2 );
$expect( ! is_wp_error( $t3 ) && 'pending' === $t3['status'], 'new transfer allowed after cancel' );

// Capability check: customer cannot approve/reject; shop_manager can approve.
$cust_approve = Transfers::approve( (int) $t3['id'], $buyer_id, 95000, 'غیرمجاز' );
$cust_reject  = Transfers::reject( (int) $t3['id'], $buyer_id, 'غیرمجاز' );
$expect( is_wp_error( $cust_approve ) && 'jaam_wallet_forbidden' === $cust_approve->get_error_code(), 'customer cannot approve transfer' );
$expect( is_wp_error( $cust_reject ) && 'jaam_wallet_forbidden' === $cust_reject->get_error_code(), 'customer cannot reject transfer' );

// Approve with override amount credits once atomically (shop_manager permitted).
$approved = Transfers::approve( (int) $t3['id'], $manager_id, 95000, 'مبلغ واقعی دریافتی' );
$again    = Transfers::approve( (int) $t3['id'], $admin_id, 95000, 'تکرار' );
$expect( ! is_wp_error( $approved ) && 'approved' === $approved['status'] && 445000 === Ledger::balance( $buyer_id ), 'shop_manager approve credits override amount atomically' );
$expect( is_wp_error( $again ) && 445000 === Ledger::balance( $buyer_id ), 'repeat approve rejected without double credit' );

// 7. Privacy exporter includes wallet, ledger tx, and transfers (G12, Bug #16).
$exported = Notifications::export_personal_data( $buyer_mail, 1 );
$groups   = array_column( $exported['data'], 'group_id' );
$expect( in_array( 'jaamstore-wallet', $groups, true ) && in_array( 'jaamstore-wallet-tx', $groups, true ) && in_array( 'jaamstore-wallet-transfers', $groups, true ), 'privacy exporter exports wallet, tx, and transfers' );

// 8. Integrity tamper detection (balance + blanked last_hash) & auto-freeze (G3, Bug #19).
$orig_hash = Ledger::wallet( $buyer_id )['last_hash'];
$wpdb->update( $wpdb->prefix . 'jaam_wallets', array( 'last_hash' => '' ), array( 'user_id' => $buyer_id ) );
$expect( false === Ledger::verify_user( $buyer_id )['ok'], 'verify_user catches blanked last_hash' );
$wpdb->update( $wpdb->prefix . 'jaam_wallets', array( 'last_hash' => $orig_hash, 'balance' => 999999 ), array( 'user_id' => $buyer_id ) );
$reconcile = Ledger::reconcile_all();
$expect( in_array( $buyer_id, $reconcile['anomalies'], true ) && 'frozen' === Ledger::wallet( $buyer_id )['status'], 'reconcile catches balance tampering and auto-freezes' );

// Bale anomaly alert bypasses bale_notify=false while transfer alert does not (Bug #27).
$orig_staff = get_option( 'jaam_staff_settings', array() );
$orig_token = get_option( 'jaam_bale_secret', '' );
update_option( 'jaam_staff_settings', array( 'ids' => array( '123456789' ) ) );
update_option( 'jaam_bale_secret', 'test-token-1234567890' );
$wpdb->delete( $wpdb->prefix . 'jaam_delivery', array( 'ref' => 'wallet:anomaly:' . $buyer_id ) );
$wpdb->delete( $wpdb->prefix . 'jaam_delivery', array( 'ref' => 'wallet:transfer:999999' ) );
Bale::queue( 'wallet:anomaly:' . $buyer_id );
Bale::queue( 'wallet:transfer:999999' );
$anom_queued = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_delivery WHERE ref = %s", 'wallet:anomaly:' . $buyer_id ) );
$trf_queued  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_delivery WHERE ref = %s", 'wallet:transfer:999999' ) );
$wpdb->delete( $wpdb->prefix . 'jaam_delivery', array( 'ref' => 'wallet:anomaly:' . $buyer_id ) );
$wpdb->delete( $wpdb->prefix . 'jaam_delivery', array( 'ref' => 'wallet:transfer:999999' ) );
update_option( 'jaam_staff_settings', $orig_staff );
update_option( 'jaam_bale_secret', $orig_token );
$expect( 1 === $anom_queued && 0 === $trf_queued, 'Bale anomaly alert bypasses bale_notify=false while transfer alert respects it' );

// 9. REST permissions (guest 401, invalid nonce 403, logged-in 200) (G9).
$bad_req = new WP_REST_Request( 'GET', '/jaamstore/v1/wallet' );
$expect( rest_do_request( $bad_req )->get_status() === 403, 'REST rejects missing nonce with 403' );
wp_set_current_user( 0 );
$guest_req = new WP_REST_Request( 'GET', '/jaamstore/v1/wallet' );
$guest_req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
$expect( rest_do_request( $guest_req )->get_status() === 401, 'REST rejects guest with 401' );
wp_set_current_user( $buyer_id );
$ok_req = new WP_REST_Request( 'GET', '/jaamstore/v1/wallet' );
$ok_req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
$ok_res = rest_do_request( $ok_req );
$expect( 200 === $ok_res->get_status() && 999999 === $ok_res->get_data()['balance'], 'REST returns authenticated wallet state' );

// Clean up disposable test fixtures.
wp_set_current_user( $admin_id );
Receipts::delete( (string) $t1['receipt_file'] );
Receipts::delete( (string) $t3['receipt_file'] );
$wpdb->delete( $wpdb->prefix . 'jaam_wallet_transfers', array( 'user_id' => $buyer_id ) );
$wpdb->delete( $wpdb->prefix . 'jaam_wallet_tx', array( 'user_id' => $buyer_id ) );
$wpdb->delete( $wpdb->prefix . 'jaam_wallets', array( 'user_id' => $buyer_id ) );
$top1_order_check->delete( true );
$top_order->delete( true );
$tamper_order->delete( true );
$reject_order->delete( true );
$order->delete( true );
$order_b->delete( true );
$cancelled_unpaid->delete( true );
wp_delete_post( $prod_id, true );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $buyer_id );
wp_delete_user( $manager_id );
delete_option( Schema::ALERTS_OPTION );
update_option( OptionsSchema::KEY, $orig_opts );

echo "{$checks} wordpress wallet checks passed\n";
