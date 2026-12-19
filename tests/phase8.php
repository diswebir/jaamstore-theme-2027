<?php
declare(strict_types=1);
// CLI-only phase-8 harness: SEO head tags and JSON-LD, Yoast/Rank Math
// takeover, rate limiting, the Jalali native/fallback path, frontend asset
// stripping, conditional admin assets and the security/a11y source contracts.
// No database, no live requests — WordPress is stubbed below.
namespace {
    if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit;

    use JaamStore\Admin\Panel;
    use JaamStore\Seo\JsonLd;
    use JaamStore\Seo\Seo;
    use JaamStore\Setup\ThemeSetup;
    use JaamStore\Store\RateLimit;
    use JaamStore\Store\Session;
    use JaamStore\UI\Jalali;

    const THEME = __DIR__ . '/../wp-content/themes/jaamstore/';
    spl_autoload_register(static function ($class) {
        if (str_starts_with($class, 'JaamStore\\')) {
            require THEME . 'inc/' . str_replace('\\', '/', substr($class, 10)) . '.php';
        }
    });

    $GLOBALS['checks'] = 0;
    function check($value, $label)
    {
        $GLOBALS['checks']++;
        if (!$value) {
            throw new RuntimeException('FAIL: ' . $label);
        }
    }

    // ---------- constants ----------
    foreach (
        [
            'MINUTE_IN_SECONDS' => 60,
            'HOUR_IN_SECONDS' => 3600,
            'DAY_IN_SECONDS' => 86400,
            'WEEK_IN_SECONDS' => 604800,
        ] as $name => $value
    ) {
        if (!defined($name)) {
            define($name, $value);
        }
    }

    // ---------- mini hook registry ----------
    $GLOBALS['hooks'] = ['action' => [], 'filter' => []];
    function add_action($tag, $callback, $priority = 10, $accepted_args = 1)
    {
        $GLOBALS['hooks']['action'][$tag][$priority][] = $callback;
    }
    function add_filter($tag, $callback, $priority = 10, $accepted_args = 1)
    {
        $GLOBALS['hooks']['filter'][$tag][$priority][] = $callback;
    }
    function apply_filters($tag, $value, ...$args)
    {
        foreach ($GLOBALS['hooks']['filter'][$tag] ?? [] as $priority => $callbacks) {
            ksort($GLOBALS['hooks']['filter'][$tag]);
            foreach ($callbacks as $callback) {
                $value = $callback($value, ...$args);
            }
        }
        return $value;
    }
    function do_action($tag, ...$args)
    {
        foreach ($GLOBALS['hooks']['action'][$tag] ?? [] as $priority => $callbacks) {
            ksort($GLOBALS['hooks']['action'][$tag]);
            foreach ($callbacks as $callback) {
                $callback(...$args);
            }
        }
    }

    // ---------- WordPress stubs ----------
    function wp_unslash($value) { return is_string($value) ? stripslashes($value) : $value; }
    function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
    function get_option($name, $default = null) { return $GLOBALS['config'][$name] ?? $default; }
    function is_admin() { return false; }
    function __return_empty_array() { return []; }
    function __return_true() { return true; }
    function __return_false() { return false; }
    function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
    function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
    function esc_url($value) { return esc_html($value); }
    function esc_url_raw($value) { return (string) $value; }
    function home_url($path = '') { return '/' . ltrim((string) $path, '/'); }
    function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
    function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value)); }
    function wp_strip_all_tags($value) { return trim(strip_tags((string) $value)); }
    function wp_trim_words($value, $count = 55, $more = '…')
    {
        $words = preg_split('/\s+/u', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) <= $count) {
            return implode(' ', $words);
        }
        return implode(' ', array_slice($words, 0, $count)) . $more;
    }
    function wp_get_document_title() { return $GLOBALS['document_title'] ?? 'عنوان صفحه | جم استور'; }
    function wp_timezone() { return new DateTimeZone('UTC'); }
    function wp_generate_uuid4() { return 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'; }
    function wp_create_nonce($action) { return 'nonce-' . $action; }
    function wp_nonce_field($action = -1, $name = '_wpnonce', $referer = true, $echo = true)
    {
        $field = '<input type="hidden" name="' . $name . '" value="x">';
        if ($echo) { echo $field; }
        return $field;
    }
    function get_theme_file_uri($path) { return '/' . ltrim((string) $path, '/'); }
    function get_theme_file_path($path) { return THEME . ltrim((string) $path, '/'); }
    function wp_get_theme() { return new class { public function get($key) { return '1.0.0'; } }; }
    function add_menu_page(...$args) { return 'jaamstore'; }
    function current_user_can($cap, ...$rest) { return (bool) ($GLOBALS['caps'][$cap] ?? false); }
    function check_ajax_referer($action, $query_arg = false)
    {
        $key = is_string($query_arg) ? $query_arg : '_wpnonce';
        if (($_POST[$key] ?? '') !== 'good') {
            throw new RuntimeException('NONCE-FAIL:' . $action);
        }
        return 1;
    }
    function wp_send_json_success($data = null) { throw new RuntimeException('JSON-OK:' . json_encode($data)); }
    function wp_send_json_error($data = null, $code = null) { throw new RuntimeException('JSON-ERR:' . ($code ?? 200)); }
    function wp_localize_script(...$args) {}
    function wp_enqueue_style($handle, ...$rest) { $GLOBALS['enqueued_styles'][$handle] = true; }
    function wp_enqueue_script($handle, ...$rest) { $GLOBALS['enqueued_scripts'][$handle] = true; }
    function wp_dequeue_style($handle) { unset($GLOBALS['enqueued_styles'][$handle]); }
    function wp_deregister_style($handle) { unset($GLOBALS['enqueued_styles'][$handle], $GLOBALS['registered_styles'][$handle]); }
    function wp_dequeue_script($handle) { unset($GLOBALS['enqueued_scripts'][$handle]); }
    function wp_deregister_script($handle) { unset($GLOBALS['enqueued_scripts'][$handle], $GLOBALS['registered_scripts'][$handle]); }
    function wp_enqueue_media() { $GLOBALS['media_loaded'] = true; }
    function wp_enqueue_editor() { $GLOBALS['editor_loaded'] = true; }
    function get_current_screen() { return $GLOBALS['screen']; }
    function wp_add_inline_style(...$args) {}
    function wp_register_style(...$args) {}
    function wp_register_script(...$args) {}
    function is_ssl() { return false; }
    function wp_next_scheduled($hook) { return false; }

    // ---------- query flags ----------
    function is_admin_flag_set(string $which): bool { return (bool) ($GLOBALS['query'][$which] ?? false); }
    function is_front_page() { return is_admin_flag_set('front'); }
    function is_home() { return false; }
    function is_archive() { return false; }
    function is_search() { return false; }
    function is_product() { return is_singular('product'); }
    function is_shop() { return false; }
    function is_singular($types = '')
    {
        if (!is_admin_flag_set('singular')) {
            return false;
        }
        if ($types === '' || $types === null) {
            return true;
        }
        return in_array($GLOBALS['query']['type'] ?? '', (array) $types, true);
    }
    function is_page($slug = '') { return is_singular('page'); }
    function is_singular_post() { return is_singular('post'); }
    function get_queried_object_id() { return (int) ($GLOBALS['query']['id'] ?? 0); }
    function get_queried_object() { return null; }
    function get_page_template_slug($id = 0) { return $GLOBALS['query']['template'] ?? ''; }
    function get_permalink($id = 0) { return $GLOBALS['permalinks'][(int) $id] ?? '/p/page'; }
    function get_post_status($id) { return 'publish'; }

    // ---------- posts & metadata ----------
    if (!class_exists('WP_Post')) {
        class WP_Post
        {
            public $ID;
            public $post_type;
            public $post_title;
            public $post_excerpt;
            public $post_content;
            public $post_author;
            public $post_date_gmt;
            public $post_modified_gmt;
            public function __construct(array $data)
            {
                foreach ($data as $key => $value) {
                    $this->{$key} = $value;
                }
            }
        }
    }
    function get_post($id = 0) { return $GLOBALS['posts'][(int) $id] ?? null; }
    function get_the_author_meta($key, $id = 0) { return 'نویسنده جم'; }
    function get_the_post_thumbnail_url($id = 0, $size = '') { return $GLOBALS['thumbnail_url'] ?? ''; }
    function wp_get_attachment_image_url($id, $size = '') { return false; }
    function get_post_meta($id, $key = '', $single = false)
    {
        return $GLOBALS['post_meta'][$id][$key] ?? '';
    }
    function metadata_exists($type, $id, $key) { return array_key_exists($key, $GLOBALS['post_meta'][$id] ?? []); }
    function get_metadata($type, $id, $key, $single = false) { return $GLOBALS['post_meta'][$id][$key] ?? ''; }
    function get_post_field($field, $id) { return ''; }
    function wp_kses_post($value) { return (string) $value; }

    // ---------- transients (rate limit) ----------
    $GLOBALS['transients'] = [];
    function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
    function set_transient($key, $value, $expiration = 0) { $GLOBALS['transients'][$key] = $value; return true; }
    function delete_transient($key) { unset($GLOBALS['transients'][$key]); return true; }

    if (!class_exists('WP_Error')) {
        class WP_Error
        {
            private $code;
            private $message;
            private $data;
            public function __construct($code = '', $message = '', $data = null)
            {
                $this->code = $code;
                $this->message = $message;
                $this->data = $data;
            }
            public function get_error_code() { return $this->code; }
            public function get_error_message() { return $this->message; }
            public function get_error_data() { return $this->data; }
        }
    }
    function is_wp_error($value) { return $value instanceof WP_Error; }

    // ---------- fixtures ----------
    $GLOBALS['config'] = [
        'jaam_identity' => [
            'name' => 'جم استور',
            'logo' => 'https://cdn.example/logo.png',
            'favicon' => 'https://cdn.example/favicon.svg',
            'about' => 'فروشگاه تخصصی محصولات دیجیتال با پشتیبانی حرفه‌ای و ارسال سریع به سراسر ایران و خدمات پس از فروش.',
            'copyright' => 'جم استور',
        ],
        'jaam_contact' => [
            'mobile' => '09138008763',
            'phone' => '03132123456',
            'email' => '',
            'address' => 'اصفهان، خیابان چهارباغ',
            'postal' => '8193345678',
            'social' => [
                ['label' => 'اینستاگرام', 'url' => 'https://instagram.com/jaamstore'],
                ['label' => 'واتساپ', 'url' => 'https://wa.me/989138008763'],
                ['label' => 'بدون آدرس', 'url' => ''],
            ],
        ],
    ];
    $GLOBALS['query'] = ['singular' => false, 'type' => '', 'id' => 0, 'front' => false, 'template' => ''];
    $GLOBALS['posts'] = [];
    $GLOBALS['post_meta'] = [];
    $GLOBALS['permalinks'] = [];
    $GLOBALS['caps'] = [];
    $GLOBALS['enqueued_styles'] = [];
    $GLOBALS['enqueued_scripts'] = [];
    $GLOBALS['registered_styles'] = [];
    $GLOBALS['registered_scripts'] = [];
    $GLOBALS['media_loaded'] = false;
    $GLOBALS['editor_loaded'] = false;
    $GLOBALS['thumbnail_url'] = '';
    $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
    $_SERVER['REQUEST_URI'] = '/';

    // =====================================================================
    // ۸٫۱ — سئوی تکنیکال: توضیح، Canonical و OpenGraph
    // =====================================================================
    check(Seo::pluginActive() === false, 'fresh install: no SEO plugin detected');

    $GLOBALS['query'] = ['singular' => true, 'type' => 'page', 'id' => 9, 'front' => false, 'template' => ''];
    $GLOBALS['posts'][9] = new WP_Post([
        'ID' => 9,
        'post_type' => 'page',
        'post_title' => 'درباره جم استور',
        'post_excerpt' => 'چکیده دستی صفحه درباره ما برای متاتگ توضیح.',
        'post_content' => '<p>بدنه صفحه</p>',
        'post_author' => 1,
        'post_date_gmt' => '2026-01-01 00:00:00',
        'post_modified_gmt' => '2026-01-02 00:00:00',
    ]);
    $GLOBALS['permalinks'][9] = '/p/about';
    check(Seo::description() === 'چکیده دستی صفحه درباره ما برای متاتگ توضیح.', 'meta description from the manual excerpt');

    $GLOBALS['posts'][9]->post_excerpt = '';
    $description = Seo::description();
    check(str_contains($description, 'بدنه صفحه'), 'meta description falls back to trimmed content');

    $GLOBALS['query'] = ['singular' => false, 'type' => '', 'id' => 0, 'front' => false, 'template' => ''];
    $description = Seo::description();
    check(str_contains($description, 'محصولات دیجیتال'), 'meta description falls back to the identity about');

    $GLOBALS['query'] = ['singular' => true, 'type' => 'page', 'id' => 9, 'front' => false, 'template' => ''];
    $GLOBALS['posts'][9]->post_excerpt = implode(' ', array_fill(0, 40, 'کلمه'));
    check(str_ends_with(Seo::description(), '…'), 'long excerpts trim to 30 words');
    $GLOBALS['posts'][9]->post_excerpt = 'چکیده دستی صفحه درباره ما برای متاتگ توضیح.';

    $GLOBALS['query'] = ['singular' => true, 'type' => 'page', 'id' => 9, 'front' => false, 'template' => ''];
    check(Seo::canonical() === '/p/about', 'canonical on a singular view is the permalink');

    $GLOBALS['query'] = ['singular' => false, 'type' => '', 'id' => 0, 'front' => true, 'template' => ''];
    check(Seo::canonical() === '/', 'canonical on the front page is the home URL');

    $GLOBALS['query'] = ['singular' => false, 'type' => '', 'id' => 0, 'front' => false, 'template' => ''];
    $_SERVER['REQUEST_URI'] = '/shop/page/2/?sort=new';
    check(Seo::canonical() === '/shop/', 'paginated archive canonicalises to the first page');
    $_SERVER['REQUEST_URI'] = '/';

    $GLOBALS['query'] = ['singular' => true, 'type' => 'post', 'id' => 9, 'front' => false, 'template' => ''];
    $og = Seo::og();
    check(($og['og:locale'] ?? '') === 'fa_IR', 'og:locale is fa_IR');
    check(($og['og:type'] ?? '') === 'article', 'og:type is article for magazine posts');
    check(($og['og:site_name'] ?? '') === 'جم استور', 'og:site_name comes from the identity panel');
    check(($og['og:url'] ?? '') === '/p/about', 'og:url mirrors the canonical URL');
    check(($og['og:image'] ?? '') === 'https://cdn.example/logo.png', 'og:image falls back to the brand logo');
    check(count(Seo::og()) >= 5, 'og set carries at least five entries');

    $GLOBALS['thumbnail_url'] = 'https://cdn.example/cover.jpg';
    check((Seo::og()['og:image'] ?? '') === 'https://cdn.example/cover.jpg', 'og:image prefers the post thumbnail');
    $GLOBALS['thumbnail_url'] = '';

    ob_start();
    Seo::meta();
    $head = ob_get_clean();
    check(str_contains($head, '<meta name="description"'), 'meta() prints the description tag');
    check(str_contains($head, '<link rel="canonical" href='), 'meta() prints the canonical link');
    check(str_contains($head, 'property="og:locale" content="fa_IR"'), 'meta() prints og:locale');

    // =====================================================================
    // ۸٫۲ — JSON-LD: Store، مسیر، مقاله، سؤالات و سکوت در برابر افزونه
    // =====================================================================
    $GLOBALS['query'] = ['singular' => false, 'type' => '', 'id' => 0, 'front' => true, 'template' => ''];
    ob_start();
    JsonLd::render();
    $ld = ob_get_clean();
    check(str_contains($ld, 'application/ld+json'), 'render() emits a JSON-LD script tag');
    check(str_contains($ld, '"@type":"Store"'), 'front page carries the Store graph');
    check(!str_contains($ld, 'https:\/\/'), 'JSON-LD keeps unescaped slashes');

    $store = JsonLd::store();
    check(($store['@type'] ?? '') === 'Store', 'store graph type');
    check(($store['name'] ?? '') === 'جم استور', 'store name from the identity panel');
    check(($store['telephone'] ?? '') === '09138008763', 'store telephone prefers the consultation mobile');
    check(($store['address'] ?? '') === 'اصفهان، خیابان چهارباغ', 'store address from the contact panel');
    check(($store['postalCode'] ?? '') === '8193345678', 'store postal code from the contact panel');
    check(!array_key_exists('email', $store), 'empty email is dropped from the store graph');
    check(count($store['sameAs'] ?? []) === 2, 'sameAs keeps only rows with a URL');

    $GLOBALS['query'] = ['singular' => false, 'type' => '', 'id' => 0, 'front' => false, 'template' => ''];
    $crumbs = JsonLd::breadcrumb();
    check($crumbs !== null && $crumbs['@type'] === 'BreadcrumbList', 'breadcrumb graph on inner views');
    $items = $crumbs['itemListElement'];
    check(count($items) === 2, 'breadcrumb has home and the current page');
    check($items[0]['position'] === 1 && $items[1]['position'] === 2, 'breadcrumb positions start at 1');
    check(($items[0]['name'] ?? '') === 'خانه', 'first crumb is the home label');
    check(($items[0]['item'] ?? '') === '/', 'first crumb carries the home URL');
    check(!array_key_exists('item', $items[1]), 'last crumb has no item URL');
    $GLOBALS['query']['front'] = true;
    check(JsonLd::breadcrumb() === null, 'front page has no breadcrumb graph');
    $GLOBALS['query']['front'] = false;

    $GLOBALS['query'] = ['singular' => true, 'type' => 'post', 'id' => 7, 'front' => false, 'template' => ''];
    $GLOBALS['posts'][7] = new WP_Post([
        'ID' => 7,
        'post_type' => 'post',
        'post_title' => 'راهنمای خرید گوشی',
        'post_excerpt' => '',
        'post_content' => '<p>متن مقاله</p>',
        'post_author' => 3,
        'post_date_gmt' => '2026-03-10 08:30:00',
        'post_modified_gmt' => '2026-03-11 09:00:00',
    ]);
    $GLOBALS['permalinks'][7] = '/p/guide';
    $article = JsonLd::article();
    check(($article['@type'] ?? '') === 'Article', 'article graph type');
    check(($article['headline'] ?? '') === 'راهنمای خرید گوشی', 'article headline');
    check(($article['datePublished'] ?? '') === '2026-03-10T08:30:00+00:00', 'article datePublished in ISO-8601');
    check(($article['dateModified'] ?? '') === '2026-03-11T09:00:00+00:00', 'article dateModified in ISO-8601');
    check(($article['author']['name'] ?? '') === 'نویسنده جم', 'article author display name');
    check(($article['mainEntityOfPage']['@id'] ?? '') === '/p/guide', 'article mainEntityOfPage');
    check(($article['publisher']['name'] ?? '') === 'جم استور', 'article publisher is the site identity');
    $GLOBALS['posts'][7]->post_type = 'page';
    check(JsonLd::article() === null, 'non-post content yields no article graph');
    $GLOBALS['posts'][7]->post_type = 'post';

    $GLOBALS['query'] = ['singular' => true, 'type' => 'page', 'id' => 4, 'front' => false, 'template' => 'page-templates/template-faq.php'];
    $GLOBALS['post_meta'][4] = [
        '_jaam_faq' => [
            [
                'title' => 'ارسال و تحویل',
                'questions' => [
                    ['title' => 'ارسال چند روز است؟', 'answer' => '<p>ارسال طی <b>۴۸ ساعت</b> انجام می‌شود.</p>'],
                    ['title' => 'هزینه ارسال چقدر است؟', 'answer' => 'رایگان برای سفارش بالای ۵ میلیون.'],
                    ['', 'بدون عنوان رد می‌شود'],
                ],
            ],
        ],
    ];
    $faq = JsonLd::faq();
    check($faq !== null && $faq['@type'] === 'FAQPage', 'FAQPage graph from the classic repeater');
    check(count($faq['mainEntity']) === 2, 'untitled questions are skipped');
    check(($faq['mainEntity'][0]['@type'] ?? '') === 'Question', 'each entry is a Question');
    check(
        ($faq['mainEntity'][0]['acceptedAnswer']['text'] ?? '') === 'ارسال طی ۴۸ ساعت انجام می‌شود.',
        'answers are stripped to plain text'
    );
    check(JsonLd::graphs()[0]['@type'] ?? '' !== '', 'graphs() aggregates for the FAQ page');
    $graphTypes = array_column(JsonLd::graphs(), '@type');
    check(in_array('FAQPage', $graphTypes, true), 'graphs() includes the FAQ page');
    check(in_array('BreadcrumbList', $graphTypes, true), 'graphs() includes breadcrumbs');
    check(!in_array('Product', $graphTypes, true), 'no product graph without a product');

    // Without WooCommerce the product graph degrades to null, never a fatal.
    $GLOBALS['query'] = ['singular' => true, 'type' => 'product', 'id' => 3, 'front' => false, 'template' => ''];
    check(JsonLd::product() === null, 'product graph is null while WooCommerce is absent');
    $productSource = file_get_contents(THEME . 'inc/Seo/JsonLd.php');
    check(str_contains($productSource, "'priceCurrency' => \$currency"), 'offers declare the store currency (IRR by default)');
    check(str_contains($productSource, '$toman * 10'), 'toman prices convert to rial for schema.org');
    check(str_contains($productSource, 'OutOfStock'), 'availability covers out-of-stock products');

    // =====================================================================
    // ۸٫۳ — تحویل خروجی به افزونه سئو (Yoast / Rank Math)
    // =====================================================================
    $GLOBALS['query'] = ['singular' => false, 'type' => '', 'id' => 0, 'front' => true, 'template' => ''];
    ob_start();
    Seo::meta();
    JsonLd::render();
    $before = ob_get_clean();
    check($before !== '', 'own tags render while no SEO plugin is active');

    // Simulate Rank Math first (function_exists branch), then Yoast (defined
    // branch). eval() keeps the function from being hoisted at compile time.
    eval('function rank_math(): bool { return true; }');
    check(Seo::pluginActive(), 'Rank Math detection flips pluginActive()');
    ob_start();
    Seo::meta();
    JsonLd::render();
    $after = ob_get_clean();
    check($after === '', 'all own head tags stop the moment an SEO plugin is active');
    define('WPSEO_VERSION', '24.0');
    check(Seo::pluginActive(), 'Yoast detection keeps pluginActive() true');

    // =====================================================================
    // ۸٫۴ — محدودیت نرخ REST ثبت و پیگیری سفارش
    // =====================================================================
    $_COOKIE[Session::COOKIE] = '11111111-2222-3333-4444-555555555555';
    $identity = RateLimit::identity();
    check(preg_match('/^[a-f0-9]{32}$/', $identity) === 1, 'rate-limit identity is a stable hash');
    check($identity === RateLimit::identity(), 'identity does not change between calls');

    for ($i = 0; $i < 5; $i++) {
        check(RateLimit::guard('order-create', $identity, 5, 600) === null, 'guard passes request ' . ($i + 1));
    }
    $blocked = RateLimit::guard('order-create', $identity, 5, 600);
    check(is_wp_error($blocked), 'sixth order request inside the window is blocked');
    check($blocked->get_error_code() === 'jaam_rate_limit', 'rate-limit error code');
    check(($blocked->get_error_data()['status'] ?? 0) === 429, 'rate-limit responds with HTTP 429');
    check(str_contains($blocked->get_error_message(), 'مجاز'), 'rate-limit message is Persian');
    check(RateLimit::guard('order-lookup:JM-1', $identity, 10, 300) === null, 'other buckets stay independent');

    for ($i = 0; $i < 10; $i++) {
        RateLimit::guard('order-lookup:JM-1', $identity, 10, 300);
    }
    check(
        is_wp_error(RateLimit::guard('order-lookup:JM-1', $identity, 10, 300)),
        'tracking lookup is throttled per code against guessing'
    );
    check(
        RateLimit::guard('order-lookup:JM-2', $identity, 10, 300) === null,
        'a different tracking code has its own counter'
    );
    $sessionSource = file_get_contents(THEME . 'inc/Store/Session.php');
    check(str_contains($sessionSource, "'httponly' => true"), 'jaam_session cookie is HttpOnly');
    check(str_contains($sessionSource, "'samesite' => 'Lax'"), 'jaam_session cookie is SameSite=Lax');
    $restSource = file_get_contents(THEME . 'inc/Store/Rest.php');
    check(substr_count($restSource, 'RateLimit::guard(') === 2, 'both order endpoints are rate limited');

    // =====================================================================
    // ۸٫۵ — تاریخ شمسی: IntlDateFormatter بومی با فالبک الگوریتمی
    // =====================================================================
    $stamp = (int) strtotime('2026-12-16 12:00:00 UTC');
    [$gy, $gm, $gd] = [2026, 12, 16];
    [$jy, $jm, $jd] = Jalali::convert($gy, $gm, $gd);
    $expected = \JaamStore\Catalog\Normalizer::fa(sprintf('%04d/%02d/%02d', $jy, $jm, $jd));
    $nativeIntl = class_exists('IntlDateFormatter');
    check(
        Jalali::date($stamp) === $expected,
        $nativeIntl
            ? 'ICU Persian calendar output matches the ported algorithm'
            : 'algorithmic fallback matches the expected Jalali date'
    );
    $jalaliSource = file_get_contents(THEME . 'inc/UI/Jalali.php');
    check(str_contains($jalaliSource, 'IntlDateFormatter'), 'native ICU path exists when intl is loaded');
    check(str_contains($jalaliSource, "IntlCalendar::createInstance") && str_contains($jalaliSource, "'persian'"), 'ICU path builds an explicit Persian calendar');
    check(str_contains($jalaliSource, '1100') && str_contains($jalaliSource, '1600'), 'ICU results are sanity-checked before use');
    check(str_contains($jalaliSource, 'wp-parsidate'), 'wp-parsidate compatibility is documented');

    // =====================================================================
    // ۸٫۶ — حذف گوتنبرگ/jQuery/اسکریپت‌های ووکامرس از فرانت‌اند
    // =====================================================================
    ThemeSetup::boot();
    check(
        isset($GLOBALS['hooks']['filter']['woocommerce_enqueue_scripts']),
        'WooCommerce script registration filter is attached'
    );
    check(
        apply_filters('woocommerce_enqueue_scripts', ['wc-add-to-cart' => []]) === [],
        'WooCommerce frontend scripts are emptied'
    );
    check(
        apply_filters('woocommerce_enqueue_styles', ['woocommerce' => []]) === [],
        'WooCommerce styles stay emptied'
    );
    $stripHook = null;
    foreach ($GLOBALS['hooks']['action']['wp_enqueue_scripts'] ?? [] as $priority => $callbacks) {
        foreach ($callbacks as $callback) {
            if (is_array($callback) && $callback[0] === ThemeSetup::class && $callback[1] === 'stripFrontend') {
                $stripHook = $priority;
            }
        }
    }
    check($stripHook === 100, 'stripFrontend runs late on wp_enqueue_scripts');

    $GLOBALS['enqueued_styles'] = ['wp-block-library' => true, 'wp-block-styles' => true, 'jaam-base' => true];
    $GLOBALS['enqueued_scripts'] = ['jquery' => true, 'jquery-core' => true, 'jquery-migrate' => true, 'jaam-ui' => true];
    ThemeSetup::stripFrontend();
    check(!isset($GLOBALS['enqueued_styles']['wp-block-library']), 'block library CSS is dequeued');
    check(!isset($GLOBALS['enqueued_styles']['wp-block-styles']), 'block styles CSS is dequeued');
    check(isset($GLOBALS['enqueued_styles']['jaam-base']), 'theme styles survive the strip');
    check(!isset($GLOBALS['enqueued_scripts']['jquery']), 'jQuery is dequeued from the frontend');
    check(!isset($GLOBALS['enqueued_scripts']['jquery-migrate']), 'jquery-migrate is dequeued');
    check(isset($GLOBALS['enqueued_scripts']['jaam-ui']), 'theme scripts survive the strip');

    // jQuery survives where the WooCommerce interaction stack needs it.
    $GLOBALS['enqueued_scripts'] = ['jquery' => true, 'jquery-core' => true, 'jquery-migrate' => true, 'jaam-ui' => true, 'wp-block-library' => true];
    $GLOBALS['query'] = ['singular' => true, 'type' => 'product', 'id' => 3, 'front' => false, 'template' => ''];
    ThemeSetup::stripFrontend();
    check(isset($GLOBALS['enqueued_scripts']['jquery']), 'jQuery survives on product pages for variations and gallery');
    check(isset($GLOBALS['enqueued_scripts']['jquery-core']), 'jquery-core survives on product pages');
    check(!isset($GLOBALS['enqueued_scripts']['wp-block-library']), 'block library still stripped on product pages');
    $GLOBALS['query'] = ['singular' => false, 'type' => '', 'id' => 0, 'front' => true, 'template' => ''];

    $parts = apply_filters('document_title_parts', ['title' => 'صفحه', 'site' => 'قدیمی']);
    check($parts['site'] === 'جم استور', 'document title site comes from the identity name');
    check(apply_filters('document_title_separator', ' ') === '|', 'title separator is the pipe');

    $classic = file_get_contents(THEME . 'inc/Setup/ClassicMode.php');
    check(str_contains($classic, 'use_block_editor_for_post'), 'classic mode disables the block editor');
    check(str_contains($classic, 'use_widgets_block_editor'), 'classic mode disables the block widget editor');
    check(str_contains($classic, 'woocommerce_feature_product_block_editor_enabled'), 'WC product block editor is off');
    $enqueueSource = file_get_contents(THEME . 'inc/Setup/Enqueue.php');
    check(str_contains($enqueueSource, 'get_theme_file_uri($file), [], self::version($file), true)'), 'theme scripts load in the footer with no dependencies');
    check(!str_contains($enqueueSource, "'jquery'"), 'no theme script depends on jQuery');

    // =====================================================================
    // ۸٫۷ — دارایی‌های ادمین فقط در صفحات مرتبط
    // =====================================================================
    Panel::boot();
    $adminHook = null;
    foreach ($GLOBALS['hooks']['action']['admin_enqueue_scripts'] ?? [] as $callbacks) {
        foreach ($callbacks as $callback) {
            $adminHook = $callback;
        }
    }
    check(is_callable($adminHook), 'panel registers its admin_enqueue_scripts callback');

    $GLOBALS['screen'] = (object) ['base' => 'dashboard', 'post_type' => '', 'taxonomy' => ''];
    $GLOBALS['enqueued_styles'] = [];
    $GLOBALS['enqueued_scripts'] = [];
    $GLOBALS['media_loaded'] = false;
    $adminHook('index.php');
    check(!isset($GLOBALS['enqueued_styles']['jaam-panel']), 'dashboard loads no panel CSS');
    check(!isset($GLOBALS['enqueued_scripts']['jaam-panel']), 'dashboard loads no panel JS');
    check($GLOBALS['media_loaded'] === false, 'dashboard does not load the media library');

    $GLOBALS['screen'] = (object) ['base' => 'toplevel_page_jaamstore', 'post_type' => '', 'taxonomy' => ''];
    $adminHook('toplevel_page_jaamstore');
    check(isset($GLOBALS['enqueued_styles']['jaam-panel']), 'panel page loads panel CSS');
    check(isset($GLOBALS['enqueued_scripts']['jaam-panel']), 'panel page loads panel JS');
    check($GLOBALS['media_loaded'] === true, 'panel page loads the media library');

    $GLOBALS['screen'] = (object) ['base' => 'post', 'post_type' => 'product', 'taxonomy' => ''];
    $GLOBALS['media_loaded'] = false;
    $adminHook('post.php');
    check(isset($GLOBALS['enqueued_styles']['jaam-panel']), 'product edit loads the panel styles');
    check($GLOBALS['media_loaded'] === false, 'product edit does not load the media library');

    $GLOBALS['screen'] = (object) ['base' => 'edit-tags', 'post_type' => '', 'taxonomy' => 'product_cat'];
    $adminHook('term.php');
    check(isset($GLOBALS['enqueued_styles']['jaam-panel']), 'product category screen loads panel styles');
    check($GLOBALS['media_loaded'] === true, 'category screen loads the media library for its image field');

    // =====================================================================
    // ۸٫۸ — قراردادهای امنیتی پنل کلاسیک (nonce + caps + sanitize)
    // =====================================================================
    $panel = file_get_contents(THEME . 'inc/Admin/Panel.php');
    check(str_contains($panel, "check_ajax_referer('jaam_panel', 'nonce')"), 'panel AJAX verifies its nonce');
    check(str_contains($panel, "current_user_can('manage_options')"), 'panel save requires manage_options');
    check(str_contains($panel, 'sanitize_key($_POST'), 'panel sanitizes op/tab inputs');
    check(str_contains($panel, 'Settings::prepare'), 'panel passes saves through the sanitizer');

    $logo = file_get_contents(THEME . 'inc/Admin/LogoUpload.php');
    check(str_contains($logo, "check_ajax_referer('jaam_panel', 'nonce')"), 'logo upload verifies its nonce');
    check(str_contains($logo, "current_user_can('upload_files')"), 'logo upload requires upload_files');

    $boxes = file_get_contents(THEME . 'inc/Admin/MetaBoxes.php');
    check(str_contains($boxes, 'wp_verify_nonce($_POST[\'jaam_nonce\'] ?? \'\', \'jaam_meta\')'), 'metabox save verifies the nonce');
    check(str_contains($boxes, 'current_user_can(\'edit_post\', $id)'), 'metabox save requires edit_post');
    check(str_contains($boxes, 'current_user_can(\'edit_term\', $id)'), 'term metabox save requires edit_term');

    $clean = file_get_contents(THEME . 'inc/Admin/SchemaClean.php');
    check(str_contains($clean, 'sanitize_text_field'), 'cleaner sanitizes plain text');
    check(str_contains($clean, 'sanitize_hex_color'), 'cleaner sanitizes colors');
    check(str_contains($clean, 'sanitize_email'), 'cleaner sanitizes emails');

    $settings = file_get_contents(THEME . 'inc/Admin/Settings.php');
    check(str_contains($settings, 'sanitize_hex_color'), 'settings prepare sanitizes colors');

    // Runtime: nonce failure and the capability gate both stop the request.
    $_POST = ['nonce' => 'bad', 'op' => 'save', 'tab' => 'identity', 'data' => '{}'];
    try {
        Panel::request();
        check(false, 'bad nonce must stop the panel request');
    } catch (RuntimeException $e) {
        check(str_starts_with($e->getMessage(), 'NONCE-FAIL'), 'bad nonce throws before any write');
    }
    $_POST = ['nonce' => 'good', 'op' => 'save', 'tab' => 'identity', 'data' => '{}'];
    $GLOBALS['caps'] = [];
    try {
        Panel::request();
        check(false, 'missing capability must stop the panel request');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'JSON-ERR:403', 'viewer role gets a 403 from the save path');
    }

    // Output escaping spot checks on the phase-4 shell.
    foreach (['header.php', 'footer.php', 'template-parts/navigation/search-bar.php', 'template-parts/navigation/desktop-megamenu.php'] as $file) {
        $source = file_get_contents(THEME . $file);
        $escapes = substr_count($source, 'esc_html(') + substr_count($source, 'esc_attr(') + substr_count($source, 'esc_url(');
        check($escapes > 0, "$file escapes its output");
    }
    check(str_contains($enqueueSource, 'esc_url_raw('), 'REST endpoints localize through esc_url_raw');

    // =====================================================================
    // ۸٫۹ — دسترس‌پذیری: skip، حلقه فوکوس، bdi و نقش‌های ARIA
    // =====================================================================
    $header = file_get_contents(THEME . 'header.php');
    check(str_contains($header, 'class="skip"'), 'skip link exists in the header');
    check(str_contains($header, '#jaam-content'), 'skip link targets the main content');

    $classicCss = file_get_contents(THEME . 'assets/css/classic.bundle.css');
    check(str_contains($classicCss, ':focus-visible{outline:3px solid'), 'golden focus ring is in the base CSS');
    check(str_contains($classicCss, '.skip{position:fixed'), 'skip link styles ship in the base bundle');

    $specs = file_get_contents(THEME . 'template-parts/catalog/specs.php');
    check(str_contains($specs, '<bdi>'), 'spec values isolate with bdi');
    $footer = file_get_contents(THEME . 'footer.php');
    check(str_contains($footer, '<bdi'), 'footer bilingual values isolate with bdi');
    $checkout = file_get_contents(THEME . 'page-templates/template-checkout.php');
    check(str_contains($checkout, '<bdi dir="ltr">'), 'tracking code isolates with bdi dir=ltr');
    $tracing = file_get_contents(THEME . 'page-templates/template-tracing.php');
    check(substr_count($tracing, 'dir="ltr"') >= 2, 'tracing code and phone inputs stay ltr');

    $compareJs = file_get_contents(THEME . 'assets/js/compare.js');
    check(str_contains($compareJs, 'role="switch"'), 'the diff filter is a role=switch input');
    check(str_contains($compareJs, 'role="status"'), 'loading states announce through role=status');
    $magazineJs = file_get_contents(THEME . 'assets/js/magazine.js');
    check(str_contains($magazineJs, 'role="status"') || str_contains($magazineJs, 'data-mag-empty'), 'magazine search states are announced');
    $specsCheck = file_get_contents(THEME . 'template-parts/catalog/specs.php');
    check(str_contains($specsCheck, 'aria-pressed="true"'), 'segmented tabs expose aria-pressed');
    $mega = file_get_contents(THEME . 'template-parts/navigation/desktop-megamenu.php');
    check(str_contains($mega, 'aria-controls="mega-menu"'), 'nav triggers point at the mega region');
    check(str_contains($mega, 'aria-expanded="false"'), 'mega triggers start collapsed');
    $searchBar = file_get_contents(THEME . 'template-parts/navigation/search-bar.php');
    check(str_contains($searchBar, 'role="combobox"'), 'search input is a combobox');
    check(str_contains($searchBar, 'aria-controls="search-results"'), 'combobox points at its listbox panel');

    // =====================================================================
    // ۸٫۱۰ — چک‌لیست QA: سقف‌های پنل و باطل‌سازی کش
    // =====================================================================
    $megaResolver = file_get_contents(THEME . 'inc/Navigation/MegaMenuResolver.php');
    check(str_contains($megaResolver, "'jaam_header'"), 'megamenu cache flushes on panel save');
    check(str_contains($megaResolver, "'save_post'"), 'megamenu cache flushes on post save');
    check(str_contains($megaResolver, "'edited_term'"), 'megamenu cache flushes on term changes');
    $collection = file_get_contents(THEME . 'inc/Catalog/CollectionQuery.php');
    check(str_contains($collection, "delete_transient('jaam_counts')"), 'category counters invalidate on changes');

    echo 'Phase 8 PHP: ' . $GLOBALS['checks'] . " checks across SEO, JSON-LD, rate limits, assets and QA contracts OK.\n";
}
