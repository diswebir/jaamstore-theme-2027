<?php
declare(strict_types=1);
// CLI-only phase-6 harness: real Session/Orders/Rest/Jalali classes behind the
// same namespace-stub trick as storefront.php. No database, no live requests.
namespace JaamStore\Catalog {
    if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit;
    final class ProductAdapter
    {
        static function read($item)
        {
            $id = $item->get_id();
            return [
                'id' => $id,
                'name' => 'گوشی مدل ' . $id,
                'url' => '/item/' . $id,
                'image' => '/assets/images/store/air.webp',
                'fallback' => '/assets/images/fallbacks/category-tech.png',
                'caption' => '۲۵۶ گیگابایت | رم ۸',
                'price' => 12340000 + $id * 1000,
                'regular' => $id === 3 ? 13500000 : 0,
                'available' => true,
                'canOrder' => $id !== 9,
                'status' => $id === 9 ? 'ناموجود' : 'قابل خرید',
                'brand' => 'اپل',
                'colors' => ['مشکی' => '#222222'],
                'specs' => [
                    'حافظه داخلی' => '۲۵۶ گیگابایت',
                    'رم' => '۸ گیگابایت',
                    'دوربین اصلی' => '۴۸ مگاپیکسل',
                    'باتری' => '۵۰۰۰ میلی‌آمپرساعت',
                ],
                'groups' => [
                    ['name' => 'صفحه نمایش', 'keys' => ['رم', 'دوربین اصلی']],
                    ['name' => 'باطری', 'keys' => ['باتری']],
                ],
                'gallery' => [2],
                'type' => 'simple',
            ];
        }
        static function price($product)
        {
            return 12340000;
        }
    }
    final class CollectionQuery
    {
        static function run(array $params = [], int $page = 1, int $limit = 24, bool $facets = true, bool $extra = false): array
        {
            return ['ids' => [1, 2, 3, 4, 5, 6, 7, 8], 'total' => 8, 'pages' => 1, 'facets' => []];
        }
    }
}
namespace JaamStore\UI {
    final class Breadcrumbs
    {
        static function trail($term = null, $title = '')
        {
            return [['خانه', '/'], [$title !== '' ? $title : 'صفحه', '']];
        }
    }
}
namespace {
    use JaamStore\Admin\MetaBoxes\OrderAdminColumns;
    use JaamStore\Bootstrap;
    use JaamStore\Catalog\Normalizer;
    use JaamStore\Store\Orders;
    use JaamStore\Store\Rest;
    use JaamStore\Store\Session;
    use JaamStore\UI\Icons;
    use JaamStore\UI\Jalali;

    const THEME = __DIR__ . '/../wp-content/themes/jaamstore/';
    spl_autoload_register(static function ($class) {
        if (str_starts_with($class, 'JaamStore\\')) {
            require THEME . 'inc/' . str_replace('\\', '/', substr($class, 10)) . '.php';
        }
    });

    function check($value, $label)
    {
        if (!$value) {
            throw new RuntimeException($label);
        }
    }

    // ---------- WordPress / WooCommerce stubs ----------
    define('ARRAY_A', 'ARRAY_A');
    function wp_unslash($value) { return is_string($value) ? stripslashes($value) : $value; }
    function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
    function wp_generate_uuid4() { return '00000000-0000-4000-8000-000000000001'; }
    function is_ssl() { return false; }
    function get_option($name, $default = null) { return $GLOBALS['config'][$name] ?? $default; }
    function is_admin() { return false; }
    function get_current_user_id() { return 0; }
    function is_user_logged_in() { return false; }
    function wp_login_url($redirect = '') { return '/wp-login.php'; }
    function wp_logout_url($redirect = '') { return '/wp-login.php?action=logout'; }
    function get_post_type($id) { return in_array((int) $id, $GLOBALS['known'], true) ? 'product' : false; }
    function get_post_status($id) { return in_array((int) $id, $GLOBALS['known'], true) ? 'publish' : false; }
    function get_posts($args) {
        $in = array_map('intval', (array) ($args['post__in'] ?? []));
        return array_values(array_intersect($in, $GLOBALS['known']));
    }
    function _prime_post_caches($ids, $update_term_cache = true, $update_meta_cache = true) {}
    function get_terms($args) {
        return [(object) ['slug' => 'mobile-phone', 'name' => 'گوشی موبایل'], (object) ['slug' => 'watch', 'name' => 'ساعت']];
    }
    function is_wp_error($value) { return false; }
    function absint($value) { return abs((int) $value); }
    function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
    function sanitize_hex_color($value) { return preg_match('/^#[0-9a-f]{6}$/i', (string) $value) ? $value : null; }
    function get_queried_object() { return null; }
    function sanitize_html_class($value, $fallback = '') { return $value !== '' ? $value : $fallback; }
    function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
    function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
    function esc_url($value) { return esc_html($value); }
    function home_url($path = '') { return '/' . ltrim((string) $path, '/'); }
    function jaam_page_url($key) { return '/' . $key; }
    if (!defined('OBJECT')) define('OBJECT', 'OBJECT');
    if (!defined('WEEK_IN_SECONDS')) define('WEEK_IN_SECONDS', 604800);
    function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value)); }
    function wp_parse_url($url, $component = -1) { return parse_url((string) $url, $component); }
    function get_queried_object_id() { return (int) ($GLOBALS['queried_id'] ?? 0); }
    function is_front_page() { return (bool) ($GLOBALS['is_front'] ?? false); }
    function is_page() { return (bool) ($GLOBALS['is_page'] ?? false); }
    function is_shop() { return false; }
    function is_product_taxonomy() { return false; }
    function get_post($id) { return $GLOBALS['posts'][(int) $id] ?? null; }
    function get_term($id, $taxonomy = '') { return null; }
    function get_term_link($term) { return '/product-category/x'; }
    function get_categories($args = []) { return []; }
    function get_category_link($term) { return '/category/x'; }
    function get_permalink($id = null) { return '/?p=' . (int) ($id ?? 0); }
    function wp_strip_all_tags($value, $remove_breaks = false) { return strip_tags((string) $value); }
    $GLOBALS['transients'] = [];
    function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
    function set_transient($key, $value, $expiration = 0) { $GLOBALS['transients'][$key] = $value; return true; }
    function delete_transient($key) { unset($GLOBALS['transients'][$key]); return true; }
    function get_page_by_path($path, $output = OBJECT, $post_type = 'page') { return null; }
    function get_query_var($key, $default = '') { return $default; }
    function _n_noop($single, $plural, $domain = null) { return [$single, $plural]; }
    function language_attributes() { echo 'dir="rtl" lang="fa"'; }
    function bloginfo($show) { echo $show === 'charset' ? 'UTF-8' : 'جم استور'; }
    function wp_head() {}
    function body_class() { echo 'class="phase6"'; }
    function wp_body_open() {}
    function wp_footer() {}
    function get_header() { require THEME . 'header.php'; }
    function get_footer() { require THEME . 'footer.php'; }
    function get_template_part($name, $variant = null, $args = []) { require THEME . $name . '.php'; }
    function get_theme_file_uri($path) { return '/' . $path; }
    function get_the_title() { return 'عنوان'; }
    function post_password_required($id = null) { return false; }
    function wc_get_product($id) {
        return in_array((int) $id, $GLOBALS['known'], true) ? new \JaamStoreTestItem((int) $id) : false;
    }
    function wc_get_shop_url() { return '/shop'; }
    function wc_get_orders($args) { return []; }

    final class JaamStoreTestItem
    {
        public function __construct(private int $id) {}
        function get_id() { return $this->id; }
        function get_status() { return 'publish'; }
        function get_type() { return 'simple'; }
        function is_type($type) { return $type === 'simple'; }
        function is_purchasable() { return true; }
        function add_to_cart_url() { return '/?add-to-cart=' . $this->id; }
        function get_parent_id() { return 0; }
    }

    final class FakeWpdb
    {
        public $prefix = 'wp_';
        public $insert_id = 1;
        public function prepare($query, ...$args) { return $query; }
        public function get_row($query, $output = null) { return $GLOBALS['config']['session_row'] ?? null; }
        public function get_results($query, $output = null) { return []; }
        public function get_var($query) { return null; }
        public function query($query) { return 1; }
        public function esc_like($value) { return $value; }
        public function get_charset_collate() { return 'ENGINE=InnoDB'; }
    }

    $GLOBALS['wpdb'] = new FakeWpdb();
    $GLOBALS['known'] = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];
    $GLOBALS['config'] = [
        'jaam_sessions_schema' => 1,
        'jaam_order' => ['mode' => 'request'],
        'jaam_contact' => ['mobile' => '09138008763', 'phone' => '03132245500'],
        'jaam_identity' => [],
        'session_row' => ['user_id' => 0, 'data' => json_encode([
            'favorites' => [['id' => 1, 'name' => 'گوشی مدل ۱']],
            'compare' => [['id' => 1, 'name' => 'گوشی مدل ۱']],
            'cart' => [['id' => 1, 'quantity' => 2]],
        ])],
    ];

    // ---------- unit checks ----------
    $nowruz1405 = Jalali::date(gmmktime(12, 0, 0, 3, 21, 2026));
    check($nowruz1405 === '۱۴۰۵/۰۱/۰۱', 'jalali nowruz 1405 got ' . $nowruz1405);
    $today1405 = Jalali::date(gmmktime(12, 0, 0, 12, 16, 2026));
    check($today1405 === '۱۴۰۵/۰۹/۲۵', 'jalali today got ' . $today1405);
    $nowruz1403 = Jalali::date(gmmktime(12, 0, 0, 3, 20, 2024));
    check($nowruz1403 === '۱۴۰۳/۰۱/۰۱', 'jalali nowruz 1403 got ' . $nowruz1403);

    check(Orders::phone('۰۹۱۲۱۲۳۴۵۶۷') === '09121234567', 'phone persian digits');
    check(Orders::phone('+98 912 123 4567') === '09121234567', 'phone +98');
    check(Orders::phone('989121234567') === '09121234567', 'phone 98 prefix');
    check(Orders::phone('9121234567') === '09121234567', 'phone bare 9');
    check(Orders::phone('abc') === '', 'phone garbage');

    $orderable = static fn(int $id) => $id !== 99;
    $good = Orders::validate([
        'name' => 'علی رضایی',
        'phone' => '۰۹۱۲۱۲۳۴۵۶۷',
        'address' => 'اصفهان، خیابان اصلی، پلاک ۱۲',
        'items' => [['id' => 1, 'quantity' => 2]],
    ], $orderable);
    check($good['ok'] === true, 'validate happy path');
    check($good['clean']['phone'] === '09121234567', 'validate normalizes phone');
    check(Orders::validate(['name' => 'ab', 'phone' => '09121234567', 'address' => 'نشانی کامل مثلاً', 'items' => [['id' => 1, 'quantity' => 1]]], $orderable)['field'] === 'name', 'validate name');
    check(Orders::validate(['name' => 'علی رضایی', 'phone' => '0812123456', 'address' => 'نشانی کامل مثلاً', 'items' => [['id' => 1, 'quantity' => 1]]], $orderable)['field'] === 'phone', 'validate phone');
    check(Orders::validate(['name' => 'علی رضایی', 'phone' => '09121234567', 'address' => 'کوتاه', 'items' => [['id' => 1, 'quantity' => 1]]], $orderable)['field'] === 'address', 'validate address');
    check(Orders::validate(['name' => 'علی رضایی', 'phone' => '09121234567', 'address' => 'نشانی کامل مثلاً', 'items' => []], $orderable)['field'] === 'items', 'validate empty cart');
    check(Orders::validate(['name' => 'علی رضایی', 'phone' => '09121234567', 'address' => 'نشانی کامل مثلاً', 'items' => [['id' => 1, 'quantity' => 25]]], $orderable)['ok'] === false, 'validate qty cap');
    check(Orders::validate(['name' => 'علی رضایی', 'phone' => '09121234567', 'address' => 'نشانی کامل مثلاً', 'items' => [['id' => 99, 'quantity' => 1]]], $orderable)['ok'] === false, 'validate orderable');
    $long = Orders::validate(['name' => str_repeat('ع', 150), 'phone' => '09121234567', 'address' => str_repeat('ن', 600), 'items' => [['id' => 1, 'quantity' => 1]]], $orderable);
    check(mb_strlen($long['clean']['name']) === 100 && mb_strlen($long['clean']['address']) === 500, 'validate truncation');

    $tries = 0;
    $code = Orders::code(static function (string $candidate) use (&$tries): bool {
        $tries += 1;
        return $tries === 1; // First guess collides, second wins.
    });
    check($tries === 2, 'code retries collision');
    check((bool) preg_match('/^JM\d{7}[0-9A-F]{4}$/', $code), 'code format');

    $statuses = OrderAdminColumns::statuses(['wc-pending' => 'در انتظار', 'wc-completed' => 'تکمیل']);
    check(array_search('در انتظار تماس و تأیید', $statuses, true) !== false, 'status label');
    check(array_keys($statuses)[1] === 'wc-jaam-pending', 'status after pending');
    check(count(OrderAdminColumns::statuses($statuses)) === count($statuses), 'status idempotent');
    $post = OrderAdminColumns::postStatuses([]);
    check(isset($post['wc-jaam-pending']) && $post['wc-jaam-pending']['show_in_admin_all_list'] === true, 'post status args');
    check(is_array($post['wc-jaam-pending']['label_count']), 'post status count noop');
    $columns = OrderAdminColumns::columns(['order_number' => 'شماره سفارش', 'date' => 'تاریخ']);
    $keys = array_keys($columns);
    check(array_search('jaam_code', $keys, true) - array_search('order_number', $keys, true) === 1, 'code column position');
    check($columns['jaam_code'] === 'کد پیگیری جم استور', 'code column label');
    check(isset($columns['jaam_phone']), 'phone column');
    check(count(OrderAdminColumns::columns($columns)) === count($columns), 'columns idempotent');
    check(OrderAdminColumns::searchKeys([]) === ['_jaam_track_code'], 'search keys');
    check(count(OrderAdminColumns::searchKeys(['_jaam_track_code'])) === 1, 'search keys idempotent');

    $shape = Rest::shape(['id' => 5, 'price' => 1000, 'regular' => 0, 'available' => false, 'canOrder' => false, 'colors' => ['قرمز']], true);
    check($shape['price_toman'] === 1000 && $shape['price'] === 1000, 'shape toman');
    check($shape['regular_toman'] === null && $shape['inStock'] === false, 'shape regular and stock');
    check(isset($shape['specs'], $shape['groups']) && isset($shape['brand']), 'shape full');
    check(!isset(Rest::shape(['id' => 5], false)['specs']), 'shape lite');

    $exists = static fn(int $id) => in_array($id, [1, 2, 3, 4], true);
    $orderable2 = static fn(int $id) => $id !== 3;
    $clean = Session::normalize([
        'favorites' => [1, 1, 'x', 2, ['id' => 3], ['id' => 99], ['id' => -4]],
        'compare' => [1, 2, ['id' => 3], ['product' => ['id' => 4]]],
        'cart' => [
            ['id' => 1, 'quantity' => 0],
            ['id' => 1, 'quantity' => 9],
            ['id' => 2, 'quantity' => 99],
            ['id' => 3, 'quantity' => 5],
            ['product' => ['id' => 4], 'quantity' => 2],
            'junk',
            4,
        ],
    ], $exists, $orderable2);
    check(array_column($clean['favorites'], 'id') === [1, 2, 3], 'normalize favorites filter and dedupe');
    check(count($clean['compare']) === 4, 'normalize compare cap');
    check($clean['compare'][3] === ['id' => 4, 'product' => ['id' => 4]], 'normalize product wrapper');
    check($clean['cart'] === [
        ['id' => 1, 'quantity' => 1],
        ['id' => 2, 'quantity' => 20],
        ['id' => 4, 'quantity' => 2],
    ], 'normalize cart clamp and orderable');
    $allExist = static fn(int $id) => $id >= 1 && $id <= 200;
    check(count(Session::normalize(['favorites' => range(1, 105), 'compare' => [], 'cart' => []], $allExist, $orderable2)['favorites']) === 100, 'normalize favorites cap');

    $merged = Session::merge(
        ['favorites' => [1, 2], 'compare' => [], 'cart' => [['id' => 1, 'quantity' => 7]]],
        ['favorites' => [2, 3], 'compare' => [1], 'cart' => [['id' => 1, 'quantity' => 2], ['id' => 2, 'quantity' => 3]]],
        $exists,
        $orderable2,
    );
    check(array_column($merged['favorites'], 'id') === [1, 2, 3], 'merge union first wins');
    check($merged['cart'][0]['quantity'] === 7, 'merge cart keeps first quantity');

    check(array_keys(Icons::bodies(['heart', 'missing-icon', 'shopping-cart'])) === ['heart', 'shopping-cart'], 'icon bodies subset');
    check(Bootstrap::settings('order')['mode'] === 'request', 'order mode request');
    $GLOBALS['config']['jaam_order']['mode'] = 'online';
    Bootstrap::reset();
    check(Orders::mode() === 'online', 'order mode online');
    $GLOBALS['config']['jaam_order']['mode'] = 'request';
    Bootstrap::reset();

    // ---------- session read through the fake row ----------
    $state = Session::read();
    check(array_column($state['favorites'], 'id') === [1], 'read favorites');
    check(array_column($state['cart'], 'id') === [1] && $state['cart'][0]['quantity'] === 2, 'read cart');

    // ---------- template sections ----------
    $sections = [];
    $render = static function (string $name, string $file) use (&$sections): void {
        ob_start();
        echo "<!-- section:$name -->";
        require $file;
        $sections[$name] = ob_get_clean();
    };
    ob_start();
    echo '<!-- section:home -->';
    require THEME . 'header.php';
    echo '<main class="wrap inner-page"></main>';
    require THEME . 'footer.php';
    $sections['home'] = ob_get_clean();

    $_GET = [];
    $render('compare', THEME . 'page-templates/template-compare.php');
    $render('wishlist', THEME . 'page-templates/template-wishlist.php');
    $render('account', THEME . 'page-templates/template-account.php');
    $render('cart', THEME . 'page-templates/template-cart.php');
    $render('checkout', THEME . 'page-templates/template-checkout.php');
    $_GET['code'] = 'JM1234567AB';
    $render('tracing', THEME . 'page-templates/template-tracing.php');
    $_GET = [];
    ob_start();
    echo '<!-- section:tray -->';
    require THEME . 'template-parts/navigation/compare-tray.php';
    $sections['tray'] = ob_get_clean();
    ob_start();
    echo '<!-- section:toast -->';
    require THEME . 'template-parts/ui/toast.php';
    $sections['toast'] = ob_get_clean();

    check(str_contains($sections['home'], 'data-count="favorites"') && str_contains($sections['home'], 'data-count="cart"'), 'header badges');
    check(str_contains($sections['home'], 'class="header-actions"'), 'header actions');
    check(str_contains($sections['tray'], 'data-tray') && str_contains($sections['tray'], 'data-tray-mini'), 'tray shell');
    check(str_contains($sections['tray'], 'از ۴ محصول') && str_contains($sections['tray'], 'مقایسه محصولات'), 'tray copy');
    check(str_contains($sections['compare'], 'data-comp-actions') && str_contains($sections['compare'], 'data-board'), 'compare board shell');
    check(str_contains($sections['compare'], 'id="jaam-picker"') && str_contains($sections['compare'], 'data-picker-search'), 'compare picker');
    check(str_contains($sections['compare'], 'پیشنهادهای مقایسه'), 'compare rail');
    check(str_contains($sections['wishlist'], 'data-wishlist-grid>') && !str_contains($sections['wishlist'], 'data-wishlist-grid hidden'), 'wishlist grid visible');
    check(str_contains($sections['wishlist'], 'data-wishlist-count') && str_contains($sections['wishlist'], 'پیشنهادهای جم'), 'wishlist count and rail');
    check(substr_count($sections['account'], '<a href=') >= 5, 'account cards and links');
    check(str_contains($sections['account'], 'data-detail="favorites"') && str_contains($sections['account'], 'wp-login.php'), 'account details');
    check(substr_count($sections['cart'], 'class="cart-item"') === 1, 'cart rows');
    check(str_contains($sections['cart'], 'data-summary-count') && str_contains($sections['cart'], '۲ عدد'), 'cart summary');
    check(str_contains($sections['cart'], 'aria-current="step"'), 'cart step current');
    check(str_contains($sections['checkout'], 'id="order"') && str_contains($sections['checkout'], 'data-order-submit'), 'checkout form');
    check(str_contains($sections['checkout'], 'پرداخت آنلاین انجام نمی‌شود'), 'checkout request notice');
    check(str_contains($sections['checkout'], 'data-checkout="1"'), 'checkout summary mode');
    check(str_contains($sections['tracing'], 'data-trace-form') && str_contains($sections['tracing'], 'value="JM1234567AB"'), 'tracing form prefill');
    check(str_contains($sections['tracing'], 'data-trace-result'), 'tracing result slot');
    check(str_contains($sections['toast'], 'jaam-toast'), 'toast');

    $html = implode("\n", $sections);
    echo in_array('--html', $argv ?? [], true)
        ? $html
        : "Phase 6 PHP: jalali, orders, session, icons and six templates OK.\n";
}
