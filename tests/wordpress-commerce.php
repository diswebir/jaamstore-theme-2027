<?php
use JaamStore\Commerce\{Orders, Sessions};
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Admin\ThemeOptions\OptionsSchema;
if (!defined('ABSPATH') || getenv('JAAM_DISPOSABLE') !== '1' || DB_NAME!=='jaam_tests' || !current_user_can('manage_options')) {
    throw new RuntimeException('Use only a disposable site');
}
$count = 0;
$expect = static function ($ok, $label) use (&$count) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    $count++;
};
global $wpdb;
$sessionTable = $wpdb->prefix.'jaam_sessions';
$expect(get_option('jaam_session_schema')==='1','session schema installed');
$expect(false!==$wpdb->query($wpdb->prepare('DROP TABLE %i',$sessionTable)), 'drop disposable session table');
$expect(get_option('jaam_session_schema')==='1', 'schema option survived DROP');
Sessions::install();
$expect(!$wpdb->last_error && $sessionTable===$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($sessionTable))), 'session table recovered');
$expect(did_action('before_woocommerce_init') > 0, 'WooCommerce initialization hook ran');
foreach (['woocommerce_shop_order_search_fields','woocommerce_order_table_search_query_meta_keys'] as $filter) {
    $keys = apply_filters($filter, []);
    $expect(count(array_keys($keys, Orders::META, true)) === 1, 'unique tracking key: '.$filter);
}
$search_filters = apply_filters('woocommerce_hpos_admin_search_filters', []);
$expect(isset($search_filters['jaam_tracking']), 'theme registers HPOS tracking search filter');
$call = static function ($path, $body = null, $params = [], $nonce = true) {
    $r = new WP_REST_Request($body === null ? 'GET' : 'POST', '/jaamstore/v1/' . $path);
    if ($nonce) {
        $r->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    }
    $r->set_query_params($params);
    if ($body !== null) {
        $r->set_header('Content-Type', 'application/json');
        $r->set_body(wp_json_encode($body));
    }
    return rest_do_request($r);
};
$expect(get_option('jaam_session_schema') === '1', 'schema');
$expect($call('state', null, [], false)->get_status() >= 400, 'nonce');
$foreign = new WP_REST_Request('GET','/jaamstore/v1/state');
$foreign->set_header('Origin','https://other.example');
$foreign->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
$expect(!Sessions::permit($foreign),'foreign origin');
$catalog = $call('catalog', null, ['limit' => 20])->get_data();
$expect(array_key_exists('specs', $catalog['products'][0]), 'catalog specs');
$ids = array_column($catalog['products'], 'id');
$fixture = CollectionQuery::run(['q' => 'samsung'])['products'][0]['id'];
$expect(
    $call('state', ['favorites' => array_fill(0, 101, $fixture)])->get_status() === 400,
    'favorites limit',
);
$expect($call('state', ['compare' => $ids])->get_status() === 400, 'compare limit');
$expect($call('state', ['compare' => [['id' => 2]]])->get_status() === 400, 'invalid payload');
$saved = $call('state', ['favorites' => [$fixture, $fixture], 'compare' => array_slice($ids, 0, 2)]);
$expect($saved->get_status() === 200, 'state save ' . wp_json_encode($saved->get_data()));
$read = $call('state')->get_data();
$expect(count($read['favorites']) === 1 && count($read['compare']) === 2, 'roundtrip');
$table = $wpdb->prefix.'jaam_sessions';
$accountKey = Sessions::key();
$wpdb->update($table, ['payload'=>wp_json_encode([
    'favorites'=>[null,$fixture,-1,$fixture], 'compare'=>array_slice($ids,0,2),
])], ['session_key'=>$accountKey]);
$recovered = $call('state');
$expect($recovered->get_status() === 200 && array_column($recovered->get_data()['favorites'],'id') === [$fixture] &&
    count($recovered->get_data()['compare']) === 2, 'repair one damaged list without losing its sibling');
$expect($call('state',['favorites'=>[null,$fixture]])->get_status() === 400, 'repair never relaxes incoming validation');
$originalCookie = $_COOKIE['jaam_session'];
$_COOKIE['jaam_session'] = bin2hex(random_bytes(32));
$expect(Sessions::key() === $accountKey && count($call('state')->get_data()['compare']) === 2, 'account follows user, not device');
$_COOKIE['jaam_session'] = $originalCookie;
$admin = get_current_user_id();
wp_set_current_user(0);
$expect(!$call('state')->get_data()['favorites'], 'guest isolation');
$call('state',['compare'=>[$fixture]]);
$cookie=$_COOKIE['jaam_session'];
unset($_COOKIE['jaam_session']);
$expect(!$call('state')->get_data()['compare'],'new guest session');
$_COOKIE['jaam_session']=$cookie;
$expect(array_column($call('state')->get_data()['compare'],'id')===[$fixture],'returning guest');
$guestKey = Sessions::key();
$wpdb->update($table, ['expires'=>time()-1], ['session_key'=>$guestKey]);
$expect(!$call('state')->get_data()['compare'], 'expired session not restored');
do_action('jaam_cleanup');
$expect(!$wpdb->get_var($wpdb->prepare("SELECT session_key FROM $table WHERE session_key=%s",$guestKey)), 'cleanup removes expired guest');
wp_set_current_user($admin);
$expect(count($call('state')->get_data()['compare']) === 2, 'cleanup preserves active user');
WC()->cart->empty_cart();
$expect(
    $call('state', ['cart' => [['id' => $fixture, 'quantity' => 1]]])->get_status() === 200 &&
        WC()->cart->get_cart_contents_count() === 1,
    'add by id',
);
WC()->cart->empty_cart();
$single = wc_get_product($fixture);
$single->set_sold_individually(true);
$single->save();
$expect($call('state', ['cart'=>[['id'=>$fixture,'quantity'=>2]]])->get_status() === 400 && WC()->cart->is_empty(),
    'reject multi-unit add rather than silently coercing sold-individually products');
$single->set_sold_individually(false);
$single->save();
$item = WC()->cart->add_to_cart($fixture, 1);
$expect((bool) $item, 'native add');
$expect($call('state', ['cart' => [['key' => $item, 'quantity' => 21]]])->get_status() === 400, 'quantity');
add_filter('woocommerce_update_cart_validation', '__return_false');
try {
    $blocked = $call('state', ['cart'=>[['key'=>$item,'quantity'=>2]]]);
    $expect($blocked->get_status() === 400 && WC()->cart->get_cart_contents_count() === 1, 'extension quantity veto');
} finally {
    remove_filter('woocommerce_update_cart_validation', '__return_false');
}
$changed = $call('state', ['cart' => [['key' => $item, 'quantity' => 2]]])->get_data();
$expect($changed['cart'][0]['quantity'] === 2 && WC()->cart->get_cart_contents_count() === 2, 'cart sync');
$product = wc_get_product($fixture);
$price = $product->get_regular_price();
$product->set_regular_price('890');
$product->save();
$expect($call('state')->get_data()['cart'][0]['product']['price'] === 89, 'live price');
$options = get_option(OptionsSchema::KEY, []);
$expect(jaam_settings('orders')['mode'] === 'online', 'default orders mode is online');
$normalizedPost = apply_filters('woocommerce_checkout_posted_data', [
    'billing__codemeli' => '۰۰۷۹۰۲۸۷۴۸',
    'billing_phone'     => '۰۹۱۲۳۴۵۶۷۸۹',
    'billing_postcode'  => '۸۱۶۵۴-۳۲۱۰۹',
    'shipping_postcode' => '۱۹۹۹۹ ۹۹۹۹۹',
]);
$expect($normalizedPost['billing__codemeli'] === '0079028748' && $normalizedPost['billing_phone'] === '09123456789' && $normalizedPost['billing_postcode'] === '8165432109' && $normalizedPost['shipping_postcode'] === '1999999999', 'normalize Persian digits in WC checkout posted data');
update_user_meta($admin, Orders::CODEMELI_USER_META, '۰۰۷۹۰۲۸۷۴۸');
$expect(apply_filters('woocommerce_checkout_get_value', '', Orders::CODEMELI_USER_META) === '0079028748', 'prefill national ID in WC checkout');
update_option(OptionsSchema::KEY, ['orders' => ['mode' => 'inquiry']] + $options);
$customer = [
    'first_name' => 'مشتری',
    'last_name' => 'آزمایشی',
    'national_code' => '۰۰۷۹۰۲۸۷۴۸',
    'mobile' => '۰۹۱۲۳۴۵۶۷۸۹',
    'email' => 'customer@example.test',
    'country' => 'IR',
    'state' => 'THR',
    'city' => 'تهران',
    'postcode' => '۱۹۹۹۹۹۹۹۹۹',
    'address_1' => 'تهران، خیابان آزمون، پلاک ۱۲',
];
foreach (['first_name' => '', 'national_code' => '1111111111', 'mobile' => '091', 'postcode' => '123', 'address_1' => 'x'] as $k => $v) {
    $expect($call('orders', [$k => $v] + $customer)->get_status() === 400, 'invalid ' . $k);
}
wp_set_current_user(0);
$expect($call('orders', $customer)->get_status() === 401, 'guest order submit requires login');
wp_set_current_user($admin);
$product->set_stock_status('outofstock');
$product->save();
$expect($call('orders', $customer)->get_status() === 400, 'unavailable');
$product->set_stock_status('instock');
$product->set_regular_price($price);
$product->save();
$lock = 'jaam_submit_' . md5(Sessions::key() . WC()->cart->get_cart_hash());
$oldOwner = time().':'.wp_generate_uuid4();
add_option($lock, $oldOwner, '', false);
$expect($call('orders',$customer)->get_status() === 409 && !WC()->cart->is_empty(), 'active submission rejected');
update_option($lock, (string)(time()-100));
$response = $call('orders', $customer);
$result = $response->get_data();
$expect($response->get_status() === 201, 'create ' . wp_json_encode($result));
$expect(str_starts_with($result['code'], 'JM') && ($result['national_code'] ?? '') === '0079028748' && WC()->cart->is_empty(), 'code, national id and clear');
$owner = get_option($lock);
$expect(is_string($owner) && str_contains($owner,':'), 'expired lease recovered without Cron');
do_action('jaam_order_unlock',$lock,$oldOwner);
do_action('jaam_order_unlock',$lock);
$expect(get_option($lock)===$owner,'late Cron callbacks preserve new lease');
do_action('jaam_order_unlock',$lock,$owner);
$expect(false===get_option($lock),'owner releases lease');
$expect($call('orders', $customer)->get_status() === 400, 'empty replay');
$query = ['code' => $result['code'], 'mobile' => $customer['mobile']];
$expect($call('orders', null, ['mobile' => '09120000000'] + $query)->get_status() === 404, 'wrong mobile');
$expect($call('orders', null, ['code' => 'JM000000000000000'] + $query)->get_status() === 404, 'wrong code');
$tracked = $call('orders', null, $query)->get_data();
$expect($tracked['status'] === 'در انتظار تماس و تأیید' && !isset($tracked['address']), 'tracking');
$order = wc_get_order((int) substr($result['code'], 2, -12));
$expect($order->get_customer_id() === $admin && $order->get_item_count() === 2, 'order ownership and items');
$order->update_status('completed');
$expect(
    $call('orders', null, ['code' => (string) $order->get_id()] + $query)->get_data()['status'] ===
        wc_get_order_status_name('completed'),
    'status update',
);
$expect(isset(apply_filters('manage_woocommerce_page_wc-orders_columns', [])['jaam_code']), 'HPOS column');
$expect(isset(apply_filters('manage_woocommerce_page_wc-orders_columns', [])['jaam_postal']), 'HPOS postal column');
$expect(
    in_array(Orders::META, apply_filters('woocommerce_shop_order_search_fields', []), true),
    'legacy search',
);
$expect(
    in_array(Orders::POSTAL_META, apply_filters('woocommerce_shop_order_search_fields', []), true),
    'legacy postal search',
);
$orderDate = $order->get_date_created();
$expect(
    $orderDate instanceof WC_DateTime &&
    date_i18n('Y-m-d', $orderDate->getOffsetTimestamp()) === $orderDate->date('Y-m-d') &&
    preg_match('/[۰-۹]{4}/u', wc_format_datetime($orderDate)) === 1 &&
    JaamStore\Commerce\PersianDate::parse_jalali_to_gregorian('۱۴۰۳/۱۲/۳۰') === '2025-03-20' &&
    JaamStore\Commerce\PersianDate::parse_jalali_to_gregorian('1404/12/30') === '',
    'Jalali order dates keep machine Y-m-d Gregorian and validate leap years',
);
$_POST = [
    'jaam_postal_tracking_nonce' => wp_create_nonce('jaam_postal_tracking_' . $order->get_id()),
    'jaam_postal_tracking'       => ' ۹۸۷۶۵۴۳۲۱۰ ',
    'jaam_postal_carrier'        => 'tipax',
    'jaam_postal_visible'        => '1',
];
JaamStore\Admin\MetaBoxes\OrderAdminColumns::save_postal_metabox($order->get_id(), $order);
$_POST = [];
$order = wc_get_order($order->get_id());
$expect(
    Orders::postal_tracking($order)['code'] === '9876543210' &&
    Orders::postal_tracking($order)['visible'] === true &&
    (Orders::summary($order)['postal_code'] ?? '') === '9876543210' &&
    isset(apply_filters('woocommerce_account_orders_columns', ['order-number' => '#', 'order-actions' => 'Actions'])['jaam-postal-tracking']),
    'postal tracking saves normalized digits and exposes customer column/summary',
);
delete_transient('jaam_rate_' . md5(($_SERVER['REMOTE_ADDR'] ?? '') . 'write'));
update_option(OptionsSchema::KEY, ['orders' => ['mode' => 'online']] + $options);
$expect($call('orders', $customer)->get_status() === 409, 'online guard');
$checkout = static fn() => true;
add_filter('woocommerce_is_checkout', $checkout);
wp_enqueue_script('wc-checkout', home_url('/fixture-checkout.js'));
do_action('wp_enqueue_scripts');
$expect(wp_script_is('wc-checkout','enqueued'), 'online mode preserves Woo checkout assets');
remove_filter('woocommerce_is_checkout', $checkout);
wp_dequeue_script('wc-checkout');
$paid=wc_create_order(['customer_id'=>$admin]);
$paid->add_product(wc_get_product($fixture),1);
$paid->calculate_totals();
$thankYou = static function ($order,$key) {
    $_GET['key']=$key;
    $_SERVER["QUERY_STRING"] = http_build_query($_GET);
    ob_start();
    do_action('woocommerce_thankyou',$order->get_id());
    unset($_GET['key']);
    $_SERVER["QUERY_STRING"] = http_build_query($_GET);
    return ob_get_clean();
};
$paid->update_status('failed');
$expect(!str_contains($thankYou($paid,$paid->get_order_key()),'code-box') && !wc_get_order($paid->get_id())->get_meta(Orders::META),'no tracking issued after failed payment');
$paid->payment_complete('fixture-payment');
$paid=wc_get_order($paid->get_id());
$expect(str_starts_with((string)$paid->get_meta(Orders::META),'JM'),'payment complete code');
$expect(Orders::code($paid)===$paid->get_meta(Orders::META),'stable payment code');
$expect(!str_contains($thankYou($paid,'wrong-key'),Orders::code($paid)),'wrong return key hides tracking');
$expect(str_contains($thankYou($paid,$paid->get_order_key()),Orders::code($paid)),'paid callback shows tracking');
$issued = Orders::code($paid);
$paid->payment_complete('fixture-payment');
$paid = wc_get_order($paid->get_id());
$expect($paid->get_transaction_id() === 'fixture-payment' && Orders::code($paid) === $issued,
    'repeated payment completion preserves transaction and tracking');
$expect(!str_contains($thankYou($paid,''),'code-box'), 'missing key hides paid order tracking');
// Exercise Woo CRUD, not a live gateway transfer.
$total = (float) $paid->get_total();
foreach ([1.0, $total - 1.0] as $index => $amount) {
    $refund = wc_create_refund(['order_id'=>$paid->get_id(), 'amount'=>$amount, 'refund_payment'=>false]);
    $expect($refund instanceof WC_Order_Refund, 'create refund '.$index);
    $paid = wc_get_order($paid->get_id());
    $expect(Orders::code($paid) === $issued, 'refund preserves tracking '.$index);
    $expect((float)$paid->get_total_refunded() === ($index ? $total : 1.0), 'refunded amount '.$index);
}
$expect($paid->has_status('refunded') && !str_contains($thankYou($paid,$paid->get_order_key()),'code-box'),
    'fully refunded order no longer renders a payment success code');
$paid->delete(true);
// Store API checkout bypass guards (403 logged-in, 401 guest, 409 inquiry).
update_option(OptionsSchema::KEY, ['orders' => ['mode' => 'online']] + $options);
$storeReq = new WP_REST_Request('POST', '/wc/store/v1/checkout');
$expect(rest_do_request($storeReq)->get_status() === 403, 'Store API checkout blocked for logged-in user');
wp_set_current_user(0);
$expect(rest_do_request($storeReq)->get_status() === 401, 'Store API checkout blocked for guest');
update_option(OptionsSchema::KEY, ['orders' => ['mode' => 'inquiry']] + $options);
$expect(rest_do_request($storeReq)->get_status() === 409, 'Store API checkout blocked in inquiry mode');
wp_set_current_user($admin);
update_option(OptionsSchema::KEY, ['orders' => ['mode' => 'online']] + $options);
// Zero-total / missing-gateway bypass blocked on classic checkout validation.
$wcErr = new WP_Error();
WC()->cart->empty_cart();
Orders::validate_wc_checkout([
    'billing_country' => 'IR',
    'billing_phone' => '09123456789',
    'billing_postcode' => '8165432109',
    'payment_method' => '',
], $wcErr);
$expect(in_array('jaam_payment_required', $wcErr->get_error_codes(), true), 'zero-total checkout rejected');
// Stock reduction idempotency & cancellation restore on a managed simple product.
$stockProduct = new WC_Product_Simple();
$stockProduct->set_name('آزمون موجودی');
$stockProduct->set_status('publish');
$stockProduct->set_regular_price('50000');
$stockProduct->set_manage_stock(true);
$stockProduct->set_stock_quantity(3);
$stockProduct->set_backorders('no');
$stockPid = $stockProduct->save();
try {
    $sOrder = wc_create_order(['customer_id' => $admin]);
    $sOrder->add_product(wc_get_product($stockPid), 2);
    $sOrder->calculate_totals();
    $sOrder->payment_complete('tx-stock-1');
    $expect((int) wc_get_product($stockPid)->get_stock_quantity() === 1, 'payment reduces stock by qty');
    $sOrder = wc_get_order($sOrder->get_id());
    $sOrder->payment_complete('tx-stock-1');
    $expect((int) wc_get_product($stockPid)->get_stock_quantity() === 1, 'repeated payment_complete never double reduces stock');
    $sOrder->update_status('cancelled');
    $expect((int) wc_get_product($stockPid)->get_stock_quantity() === 3, 'cancellation restores stock');
    $sOrder->delete(true);
} finally {
    wp_delete_post($stockPid, true);
}
update_option(OptionsSchema::KEY, ['orders' => ['mode' => 'inquiry']] + $options);
$markup = '';
foreach (['compare', 'wishlist', 'cart', 'checkout', 'tracing', 'account'] as $page) {
    ob_start();
    get_template_part('page-templates/template-' . $page);
    $markup .= ob_get_clean();
}
foreach (
    [
        'id="comparison"',
        'data-wishlist',
        'class="cart-items"',
        'id="inquiry"',
        'id="tracking"',
        'account-cards',
        'id="jaam-api"',
    ]
    as $marker
) {
    $expect(str_contains($markup, $marker), $marker);
}
if (getenv('JAAM_NAV_HTML')) {
    file_put_contents(getenv('JAAM_NAV_HTML') . '.commerce', $markup);
}
// Online checkout template checks (run after $markup so header/footer require_once emits id="jaam-api" into $markup).
update_option(OptionsSchema::KEY, ['orders' => ['mode' => 'online']] + $options);
WC()->cart->empty_cart();
WC()->cart->add_to_cart($fixture, 1);
ob_start();
get_template_part('page-templates/template-checkout');
$onlineLoggedIn = ob_get_clean();
WC()->cart->empty_cart();
$expect(
    str_contains($onlineLoggedIn, 'jaam-wc-checkout') &&
    str_contains($onlineLoggedIn, 'woocommerce-checkout') &&
    !str_contains($onlineLoggedIn, 'id="inquiry"') &&
    !str_contains($onlineLoggedIn, 'success-box'),
    'online logged-in checkout renders WC checkout without inquiry/success box',
);
wp_set_current_user(0);
ob_start();
get_template_part('page-templates/template-checkout');
$onlineGuest = ob_get_clean();
$expect(
    str_contains($onlineGuest, 'checkout-auth-card') &&
    !str_contains($onlineGuest, 'form class="checkout woocommerce-checkout"'),
    'online guest checkout enforces login gate',
);
ob_start();
get_template_part('page-templates/template-account');
$guestAccount = ob_get_clean();
$expect(!str_contains($guestAccount, 'account-cards'), 'guest account hides shortcut cards');
wp_set_current_user($admin);
update_option(OptionsSchema::KEY, $options);
$order->delete(true);
echo "$count commerce checks passed\n";
