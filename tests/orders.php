<?php
// Run only via wp eval-file on a disposable test site, between wordpress.php and upgrade.php.
use JaamStore\Admin\MetaBoxes\OrderAdminColumns;
use JaamStore\Catalog\ProductAdapter;
use JaamStore\Store\{Orders, Rest, Session};
if (!defined('WP_CLI') || !WP_CLI || getenv('JAAM_DISPOSABLE_SITE') !== 'yes') {
    return;
}
if (!class_exists(Orders::class) || !class_exists('WC_Product_Simple')) {
    WP_CLI::error('Activate JaamStore and WooCommerce first.');
}
$assert = function ($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$get = function (string $route, array $params = []) {
    $request = new WP_REST_Request('GET', $route);
    foreach ($params as $key => $value) {
        $request->set_param($key, $value);
    }
    return rest_do_request($request);
};
$post = function (string $route, $body) {
    $request = new WP_REST_Request('POST', $route);
    $request->set_header('Content-Type', 'application/json');
    $request->set_body(is_string($body) ? $body : wp_json_encode($body));
    return rest_do_request($request);
};
$products = [];
$orderIds = [];
try {
    // --- The custom status on both WooCommerce lists. ---
    $statuses = wc_get_order_statuses();
    $assert(($statuses['wc-' . Orders::STATUS] ?? '') === Orders::STATUS_LABEL, 'custom status label');
    $postStatuses = apply_filters('woocommerce_register_shop_order_post_statuses', []);
    $assert(isset($postStatuses['wc-' . Orders::STATUS]), 'post status registered');
    $assert($postStatuses['wc-' . Orders::STATUS]['public'] === false, 'post status stays out of the front end');
    $assert(!empty($postStatuses['wc-' . Orders::STATUS]['label_count']), 'localized count');
    $assert(OrderAdminColumns::statuses($statuses) === $statuses, 'status filter is idempotent');

    // --- The two admin columns and the JM search keys. ---
    $columns = ['order_number' => 'Order number', 'status' => 'Status'];
    foreach (['woocommerce_shop_order_list_table_columns', 'manage_shop_order_posts_columns'] as $hook) {
        $filtered = apply_filters($hook, $columns);
        $assert(($filtered['jaam_code'] ?? '') === 'کد پیگیری جم استور', $hook . ' code column');
        $assert(($filtered['jaam_phone'] ?? '') === 'موبایل مشتری', $hook . ' phone column');
        $assert(array_keys($filtered) === array_keys(OrderAdminColumns::columns($filtered)), $hook . ' idempotent');
    }
    $assert(in_array(Orders::META_CODE, apply_filters('woocommerce_order_table_search_query_meta_keys', []), true), 'HPOS search key');
    $assert(in_array(Orders::META_CODE, apply_filters('woocommerce_shop_order_search_fields', []), true), 'legacy search key');

    // --- Phone cleanup and the checkout rules. ---
    $assert(Orders::phone('۰۹۱۲ ۱۲۳ ۴۵۶۷') === '09121234567', 'Persian digits');
    $assert(Orders::phone('+98 912 123 4567') === '09121234567', 'international prefix');
    $assert(Orders::phone('00989121234567') === '09121234567', 'double zero prefix');
    $assert(Orders::phone('9121234567') === '09121234567', 'bare mobile');
    $payload = [
        'name' => 'علی رضایی',
        'phone' => '۰۹۱۲۱۲۳۴۵۶۷',
        'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
        'items' => [['id' => 1, 'quantity' => 1]],
    ];
    $checked = Orders::validate($payload, fn(int $id) => $id > 0);
    $assert($checked['ok'] && $checked['clean']['phone'] === '09121234567', 'valid request');
    foreach ([
        [array_replace($payload, ['name' => 'ک']), 'name'],
        [array_replace($payload, ['phone' => '123']), 'phone'],
        [array_replace($payload, ['address' => 'کوتاه']), 'address'],
        [array_replace($payload, ['items' => []]), 'items'],
        [array_replace($payload, ['items' => [['id' => 1, 'quantity' => 99]]]), 'items'],
        [array_replace($payload, ['items' => [['id' => 1, 'quantity' => 1], ['id' => 1, 'quantity' => 2]]]), 'duplicate item is fine'],
    ] as [$input, $field]) {
        $result = Orders::validate($input, fn(int $id) => $id > 0);
        if ($field === 'duplicate item is fine') {
            $assert($result['ok'] && count($result['clean']['items']) === 1, 'cart lines are deduped');
            continue;
        }
        $assert(!$result['ok'] && ($result['field'] ?? '') === $field, 'reject ' . $field);
    }

    // --- Session storage: schema, clamps and a real round trip. ---
    global $wpdb;
    $table = $wpdb->prefix . 'jaam_sessions';
    $assert(Session::install(), 'session schema installs');
    $assert((int) get_option('jaam_sessions_schema') === 1, 'schema option');
    $assert($wpdb->get_var('SHOW TABLES LIKE "' . $table . '"') === $table, 'session table exists');
    $assert((bool) preg_match('/^[a-f0-9-]{36}$/', Session::id()), 'session id shape');
    $always = fn(int $id) => $id > 0;
    $clamped = Session::normalize(['favorites' => range(1, 105)], $always, $always);
    $assert(count($clamped['favorites']) === Session::LIMITS['favorites'], 'favorites ceiling');
    $clamped = Session::normalize(['compare' => range(1, 6)], $always, $always);
    $assert(count($clamped['compare']) === Session::LIMITS['compare'], 'compare ceiling');
    $clamped = Session::normalize(['cart' => [
        ['id' => 1, 'quantity' => 99],
        ['id' => 1, 'quantity' => 5],
        ['id' => 2, 'quantity' => 0],
    ]], $always, $always);
    $assert($clamped['cart'] === [['id' => 1, 'quantity' => 20], ['id' => 2, 'quantity' => 1]], 'cart clamp and dedupe');
    $merged = Session::merge(['favorites' => [1, 2]], ['favorites' => [2, 3]], $always, $always);
    $assert(array_column($merged['favorites'], 'id') === [1, 2, 3], 'signed in merge');

    // --- Live fixtures: two orderable phones and one sold out. ---
    $makeProduct = static function (string $name, string $price, string $stock) use (&$products) {
        $product = new WC_Product_Simple();
        $product->set_name($name);
        $product->set_regular_price($price);
        $product->set_stock_status($stock);
        $product->set_manage_stock(false);
        $id = $product->save();
        $products[] = $id;
        ProductAdapter::index($id);
        return $id;
    };
    $first = $makeProduct('JaamStore Probe One', '1000000', 'instock');
    $second = $makeProduct('JaamStore Probe Two', '2000000', 'instock');
    $soldOut = $makeProduct('JaamStore Probe Sold Out', '3000000', 'outofstock');
    // The real request carries a live product id; $payload above only feeds the
    // pure validation checks with an injected orderable callback.
    $orderPayload = array_replace($payload, ['items' => [['id' => $first, 'quantity' => 2]]]);

    Session::write(['favorites' => [$first], 'compare' => [$second], 'cart' => [['id' => $first, 'quantity' => 3]]]);
    $read = Session::read();
    $assert(array_column($read['favorites'], 'id') === [$first], 'favorites round trip');
    $assert(array_column($read['compare'], 'id') === [$second], 'compare round trip');
    $assert($read['cart'] === [['id' => $first, 'quantity' => 3]], 'cart round trip');
    $row = $wpdb->get_row($wpdb->prepare("SELECT data FROM $table WHERE session_id = %s", Session::id()), ARRAY_A);
    $assert(is_array($row) && str_contains((string) $row['data'], (string) $first), 'row persisted');

    // --- One request order, its code, status and admin cells. ---
    $created = Orders::create($orderPayload);
    $assert(is_array($created) && (bool) preg_match('/^JM\d{7}[0-9A-F]{4,}$/', $created['code']), 'JM tracking code');
    $orderIds[] = $created['id'];
    $order = wc_get_order($created['id']);
    $assert($order->get_status() === Orders::STATUS, 'request status applied');
    $assert((string) $order->get_meta(Orders::META_CODE) === $created['code'], 'code stored');
    $assert((string) $order->get_meta(Orders::META_PHONE) === '09121234567', 'phone stored');
    $assert($order->get_billing_phone() === '09121234567', 'billing phone cleaned');
    $lines = array_values($order->get_items());
    $assert(count($lines) === 1 && (int) $lines[0]->get_quantity() === 2, 'line item added');
    ob_start();
    OrderAdminColumns::hposColumn('jaam_code', $order);
    $cell = ob_get_clean();
    $assert(str_contains($cell, '<bdi>' . $created['code'] . '</bdi>'), 'HPOS code cell');
    ob_start();
    OrderAdminColumns::legacyColumn('jaam_phone', $created['id']);
    $cell = ob_get_clean();
    $assert(str_contains($cell, 'href="tel:09121234567"') && str_contains($cell, '09121234567'), 'legacy phone cell with call link');
    ob_start();
    OrderAdminColumns::hposColumn('status', $order);
    $cell = ob_get_clean();
    $assert($cell === '', 'foreign column stays silent');
    $lookup = wc_get_orders(['meta_key' => Orders::META_CODE, 'meta_value' => $created['code'], 'limit' => 1, 'return' => 'ids']);
    $assert($lookup && (int) $lookup[0] === $created['id'], 'code query finds the order');

    // --- Lookup never exposes half a pair. ---
    $present = Orders::find($created['code'], '۰۹۱۲۱۲۳۴۵۶۷');
    $assert(is_array($present) && $present['code'] === $created['code'], 'code plus phone');
    $assert($present['status'] === Orders::STATUS && $present['label'] === Orders::STATUS_LABEL, 'live status label');
    $assert($present['created'] > 0 && $present['total_toman'] > 0, 'date and amount');
    $assert(Orders::find($created['code'], '09121234568') === null, 'wrong phone');
    $assert(Orders::find('JM0000000AAAA', '09121234567') === null, 'unknown code');
    $assert(Orders::find('99999999', '09121234567') === null, 'unknown number');
    $assert(Orders::find($created['code'], '0912') === null, 'malformed phone');
    $assert(is_array(Orders::find((string) $created['id'], '09121234567')), 'order number plus phone');
    $order->update_status('completed');
    $assert(Orders::find($created['code'], '09121234567')['status'] === 'completed', 'owner changed the status');
    $order->update_status(Orders::STATUS);

    // --- Rejections happen before an order exists. ---
    $assert(is_wp_error(Orders::create(['name' => 'ک', 'phone' => '1', 'address' => 'x', 'items' => []])), 'invalid request rejected');
    $assert(is_wp_error(Orders::create(array_replace($payload, ['items' => [['id' => $soldOut, 'quantity' => 1]]]))), 'sold out rejected');

    // --- The REST surface the browser calls. ---
    $missing = $get('/jaamstore/v1/orders');
    $assert($missing->get_status() === 400, 'lookup needs both halves');
    $notFound = $get('/jaamstore/v1/orders', ['code' => $created['code'], 'phone' => '09121234568']);
    $assert($notFound->get_status() === 404, 'lookup miss is 404');
    $found = $get('/jaamstore/v1/orders', ['code' => $created['code'], 'phone' => '09121234567']);
    $assert($found->get_status() === 200 && $found->get_data()['code'] === $created['code'], 'lookup hit is 200');
    $bad = $post('/jaamstore/v1/orders', 'not json');
    $assert($bad->get_status() === 400, 'malformed body');
    $rejected = $post('/jaamstore/v1/orders', array_replace($orderPayload, ['name' => 'ک']));
    // rest_do_request converts the route's WP_Error into a WP_REST_Response.
    $message = is_wp_error($rejected) ? $rejected->get_error_message() : (string) ($rejected->get_data()['message'] ?? '');
    $assert($rejected->get_status() === 400 && str_contains($message, 'نام'), 'validation message');
    $placed = $post('/jaamstore/v1/orders', $orderPayload);
    $data = $placed->get_data();
    $assert($placed->get_status() === 200 && (bool) preg_match('/^JM\d{7}[0-9A-F]{4,}$/', (string) ($data['code'] ?? '')), 'REST order placed');
    $orderIds[] = (int) $data['id'];
    $again = $get('/jaamstore/v1/orders', ['code' => $data['code'], 'phone' => '09121234567']);
    $assert($again->get_status() === 200 && $again->get_data()['label'] === Orders::STATUS_LABEL, 'new order is traceable');

    $state = $get('/jaamstore/v1/state');
    $shape = $state->get_data();
    $assert($state->get_status() === 200 && array_keys($shape) === ['favorites', 'compare', 'cart'], 'state keys');
    $assert(($shape['favorites'][0]['id'] ?? 0) === $first && ($shape['favorites'][0]['name'] ?? '') !== '', 'state re-reads products live');
    $posted = $post('/jaamstore/v1/state', [
        'favorites' => [$second],
        'compare' => [$first, $second],
        'cart' => [['id' => $first, 'quantity' => 2]],
    ]);
    $written = $posted->get_data();
    $assert(($posted->get_status() === 200) && array_column($written['compare'], 'id') === [$first, $second], 'state post echo');
    $assert($written['cart'][0]['quantity'] === 2, 'state cart echo');
    $catalog = $get('/jaamstore/v1/catalog', ['q' => 'Probe', 'per_page' => 8]);
    $items = $catalog->get_data()['items'] ?? [];
    $assert($catalog->get_status() === 200 && in_array($first, array_column($items, 'id'), true), 'catalog search');
    $assert(isset($items[0]['price_toman'], $items[0]['canOrder'], $items[0]['inStock']), 'catalog shape');

    // The badge counts in the header come from the same session row.
    $assert(count($get('/jaamstore/v1/state')->get_data()['compare']) === 2, 'compare cap visible through REST');
    Session::write(['favorites' => [], 'compare' => [], 'cart' => []]);
} finally {
    foreach (array_reverse($orderIds) as $id) {
        $order = wc_get_order($id);
        if ($order) {
            $order->delete(true);
        }
    }
    foreach (array_reverse($products) as $id) {
        wp_delete_post($id, true);
    }
    ProductAdapter::flush();
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE FROM ' . $wpdb->prefix . 'jaam_sessions WHERE session_id = %s', Session::id()));
}
WP_CLI::success('JaamStore order and session assertions completed.');
