<?php
declare(strict_types=1);
// CLI-only phase-4 harness: MegaMenuResolver, the masthead (brand, live search,
// desktop nav + mega), the mobile drawer, the bottom bar and the footer behind
// the same namespace-stub trick as phase7.php. No database, no live requests.
namespace JaamStore\Setup {
    if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit;

    /** Deterministic permalink rewrites: /shop?x → /p/shop?x. */
    final class Permalinks
    {
        public static function links(array $values): array
        {
            foreach ($values as $key => $value) {
                if (is_array($value)) {
                    $values[$key] = self::links($value);
                    continue;
                }
                if (in_array($key, ['url', 'destination'], true) && is_string($value)
                    && preg_match('~^/([^/?#]+)/?([?#].*)?$~u', $value, $parts)) {
                    $values[$key] = '/p/' . $parts[1] . ($parts[2] ?? '');
                }
            }
            return $values;
        }

        public static function url(string $role): string
        {
            return '/p/' . $role;
        }

        public static function option(string $role): string
        {
            return 'jaam_page_' . $role;
        }

        public static function reset(): void
        {
        }

        public static function redirect(): void
        {
        }

        public static function provision(): array
        {
            return [];
        }
    }
}
namespace {
    use JaamStore\Bootstrap;
    use JaamStore\Navigation\MegaMenuResolver;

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

    // ---------- WordPress stubs ----------
    function wp_unslash($value) { return is_string($value) ? stripslashes($value) : $value; }
    function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
    function get_option($name, $default = null) { return $GLOBALS['config'][$name] ?? $default; }
    function is_admin() { return false; }
    function absint($value) { return abs((int) $value); }
    function trailingslashit($value) { return rtrim((string) $value, '/') . '/'; }
    function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
    function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value)); }
    function sanitize_title($value) { return sanitize_key(str_replace(' ', '-', (string) $value)); }
    function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
    function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
    function esc_url($value) { return esc_html($value); }
    function esc_url_raw($value) { return (string) $value; }
    function home_url($path = '') { return '/' . ltrim((string) $path, '/'); }
    function jaam_page_url($key) { return '/p/' . $key; }
    function is_wp_error($value) { return false; }
    function apply_filters($tag, $value, ...$args) { return $value; }
    function add_filter($tag, $callback, $priority = 10, $accepted_args = 1) {}
    function add_action($tag, $callback, $priority = 10, $accepted_args = 1) {}
    function wp_parse_url($url, $component = -1) { return parse_url((string) $url, $component); }
    function get_theme_file_uri($path) { return '/' . ltrim((string) $path, '/'); }
    function get_template_part($name, $variant = null, $args = []) { require THEME . $name . '.php'; }
    function wp_head() {}
    function wp_footer() {}
    function wp_body_open() {}
    function body_class($class = '') { echo 'class="phase4"'; }
    function language_attributes() { echo 'dir="rtl" lang="fa"'; }
    function bloginfo($show) { echo $show === 'charset' ? 'UTF-8' : 'جم استور'; }
    function get_bloginfo($show = '') { return $show === 'url' ? '/' : 'جم استور'; }

    // ---------- transients (resolver cache) ----------
    if (!defined('WEEK_IN_SECONDS')) define('WEEK_IN_SECONDS', 604800);
    $GLOBALS['transients'] = [];
    function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
    function set_transient($key, $value, $expiration = 0) { $GLOBALS['transients'][$key] = $value; return true; }
    function delete_transient($key) { unset($GLOBALS['transients'][$key]); return true; }

    // ---------- terms ----------
    if (!class_exists('WP_Term')) {
        class WP_Term
        {
            public $term_id;
            public $name;
            public $slug;
            public $count;
            public $parent;
            public $taxonomy;
            public function __construct(array $data)
            {
                foreach ($data as $key => $value) $this->{$key} = $value;
            }
        }
    }
    function get_terms($args = [])
    {
        $out = [];
        foreach ($GLOBALS['tax_terms'] ?? [] as $term) {
            if (($args['taxonomy'] ?? '') !== '' && $term->taxonomy !== $args['taxonomy']) continue;
            if (isset($args['parent']) && (int) $term->parent !== (int) $args['parent']) continue;
            if (($args['search'] ?? '') !== '' && !str_contains($term->name, $args['search'])) continue;
            $out[] = $term;
            if (isset($args['number']) && count($out) >= (int) $args['number']) break;
        }
        return $out;
    }
    function get_term($id, $taxonomy = '')
    {
        foreach ($GLOBALS['tax_terms'] ?? [] as $term) {
            if ((int) $term->term_id === (int) $id) return $term;
        }
        return null;
    }
    function get_term_link($term)
    {
        return '/product-category/' . ($term->slug ?? 'x');
    }
    function get_categories($args = []) { return $GLOBALS['blog_topics'] ?? []; }
    function get_category_link($term) { return '/category/' . ($term->slug ?? 'x'); }

    // ---------- posts ----------
    function get_posts($args = [])
    {
        $limit = (int) ($args['numberposts'] ?? 5);
        $out = [];
        foreach ($GLOBALS['news_pool'] ?? [] as $post) {
            $out[] = $post;
            if (count($out) >= $limit) break;
        }
        return $out;
    }
    function get_post($id) { return $GLOBALS['posts'][(int) $id] ?? null; }
    function get_the_ID() { return (int) ($GLOBALS['the_id'] ?? 1); }
    function get_the_title($id = null)
    {
        if (is_object($id)) return (string) ($id->post_title ?? '');
        $post = get_post((int) ($id ?? get_the_ID()));
        return $post ? (string) $post->post_title : '';
    }
    function get_permalink($id = null)
    {
        if (is_object($id)) return '/?p=' . (int) ($id->ID ?? 0);
        return '/?p=' . (int) ($id ?? get_the_ID());
    }

    // ---------- routing / page state ----------
    function get_queried_object_id() { return (int) ($GLOBALS['queried_id'] ?? 0); }
    function is_front_page() { return (bool) ($GLOBALS['is_front'] ?? false); }
    function is_page() { return (bool) ($GLOBALS['is_page'] ?? false); }
    function is_shop() { return (bool) ($GLOBALS['is_shop'] ?? false); }
    function is_product_taxonomy() { return false; }

    // ---------- fixtures ----------
    $GLOBALS['config'] = [
        'jaam_header' => [],
        'jaam_identity' => [],
        'jaam_contact' => [
            'mobile' => '09138008763',
            'phone' => '03132245500',
            'email' => 'hamrahjaam@gmail.com',
            'address' => 'اصفهان، خیابان فردوسی، جنب بانک صادرات، فروشگاه همراه جم، پلاک ۷۷',
            'social' => [['title' => 'اینستاگرام', 'url' => 'https://instagram.com/jaamstore.ir']],
        ],
        'jaam_page_compare' => 31,
        'jaam_page_categories' => 32,
        'woocommerce_cart_page_id' => 33,
        'woocommerce_checkout_page_id' => 34,
        'woocommerce_myaccount_page_id' => 35,
    ];
    $mkTerm = static function (int $id, string $name, string $slug, int $count, int $parent): WP_Term {
        return new WP_Term([
            'taxonomy' => 'product_cat',
            'term_id' => $id,
            'name' => $name,
            'slug' => $slug,
            'count' => $count,
            'parent' => $parent,
        ]);
    };
    $GLOBALS['tax_terms'] = [
        $mkTerm(10, 'موبایل', 'mobile', 9, 0),
        $mkTerm(11, 'سامسونگ', 'samsung', 5, 10),
        $mkTerm(12, 'شیائومی', 'xiaomi', 0, 10),
        $mkTerm(13, 'گلکسی A56', 'a56', 3, 11),
        $mkTerm(14, 'گلکسی A55', 'a55', 0, 11),
    ];
    $GLOBALS['blog_topics'] = [
        (object) ['term_id' => 3, 'name' => 'نقد و بررسی', 'slug' => 'review', 'count' => 4],
        (object) ['term_id' => 5, 'name' => 'راهنمای خرید', 'slug' => 'guide', 'count' => 2],
    ];
    if (!class_exists('WP_Post')) {
        class WP_Post
        {
            public $ID;
            public $post_title;
            public $post_status;
            public $post_type;
            public $post_name;
            public function __construct(array $data)
            {
                foreach ($data as $key => $value) $this->{$key} = $value;
            }
        }
    }
    $mkPost = static function (int $id, string $title) {
        return new WP_Post([
            'ID' => $id,
            'post_title' => $title,
            'post_status' => 'publish',
            'post_type' => $id >= 70 ? 'page' : 'post',
        ]);
    };
    $GLOBALS['posts'] = [
        80 => $mkPost(80, 'درباره جم استور'),
        70 => $mkPost(70, 'سوالات متداول'),
    ];
    $GLOBALS['news_pool'] = [
        $mkPost(41, 'بررسی ایرپاد پرو ۲'),
        $mkPost(42, 'مقایسه گلکسی با آیفون'),
        $mkPost(43, 'راهنمای خرید رم'),
        $mkPost(44, 'اخبار فناوری هفته'),
    ];
    $GLOBALS['is_front'] = false;
    $GLOBALS['is_page'] = false;
    $GLOBALS['queried_id'] = 0;

    // ---------- section renderer ----------
    $fragments = [];
    $render = static function (string $name, string $file) use (&$fragments): void {
        // Footer templates assign $name internally — pin the key before require.
        $key = $name;
        ob_start();
        echo "<!-- section:$key -->";
        require $file;
        $fragments[$key] = ob_get_clean();
    };

    // ================= 1. resolver: panel defaults =================
    MegaMenuResolver::flush();
    $groups = MegaMenuResolver::groups();
    check(count($groups) === 5, 'five default mega groups');
    check(array_column($groups, 'id') === ['phones', 'gear', 'mac', 'used', 'journal'], 'group ids in panel order');
    check($groups[0]['title'] === 'گوشی موبایل' && $groups[0]['icon'] === 'smartphone', 'phones title/icon');
    check($groups[4]['blog'] === true && $groups[0]['blog'] === false, 'journal flagged as blog');
    check($groups[0]['url'] === '/p/shop' && $groups[4]['url'] === '/p/blog', 'group urls rewritten');
    check(count($groups[0]['columns']) === 3, 'phones has three columns');
    check($groups[0]['columns'][0]['title'] === 'چرا جم استور' && count($groups[0]['columns'][0]['links']) === 4, 'why-column with four links');
    check($groups[0]['columns'][1]['links'][0]['url'] === '/p/shop?ram=4', 'price-range link rewritten with suffix');
    check($groups[2]['columns'][1]['title'] === 'حافظه داخلی', 'mac storage column');
    check($groups[0]['promo']['label'] === 'جدیدترین' && $groups[0]['promo']['title'] === 'گوشی موبایل', 'promo label/title');
    check($groups[0]['promo']['href'] === '/p/shop?sort=new', 'promo destination rewritten');
    check(str_contains($groups[0]['promo']['image'], 'phones.webp'), 'promo art image');
    check($groups[4]['columns'][0]['title'] === 'موضوعات', 'journal columns resolve dynamically, not from config');

    // ================= 2. resolver: auto children + empty note =================
    $GLOBALS['config']['jaam_header'] = ['mega' => [[
        'title' => 'گوشی موبایل',
        'icon' => 'smartphone',
        'style' => 'promo-phones',
        'mode' => 'auto',
        'parent' => 10,
        'url' => '/shop',
        'columns' => [['title' => 'دستی', 'links' => [['title' => 'x', 'url' => '/shop']]]],
    ]]];
    Bootstrap::reset();
    MegaMenuResolver::flush();
    $groups = MegaMenuResolver::groups();
    $cols = $groups[0]['columns'];
    check(count($cols) === 2, 'auto mode renders one column per child');
    check($cols[0]['title'] === 'سامسونگ', 'first child column');
    check(count($cols[0]['links']) === 2 && $cols[0]['links'][0]['title'] === 'گلکسی A56', 'grandchildren links');
    check($cols[0]['links'][1]['empty'] === true, 'zero-count grandchild gets empty note');
    check(count($cols[1]['links']) === 1 && $cols[1]['links'][0]['empty'] === true, 'childless child links to itself with note');
    check(!str_contains(json_encode($cols, JSON_UNESCAPED_UNICODE), 'دستی'), 'parent beats configured columns in auto mode');

    $GLOBALS['config']['jaam_header']['empty_note'] = false;
    Bootstrap::reset();
    MegaMenuResolver::flush();
    $groups = MegaMenuResolver::groups();
    $flags = array_filter(array_map(static fn ($link) => !empty($link['empty']), $groups[0]['columns'][0]['links']));
    check($flags === [], 'empty_note off suppresses the badge');

    // ================= 3. resolver: journal columns =================
    $GLOBALS['config']['jaam_header'] = ['mega' => [[
        'title' => 'مجله جم',
        'icon' => 'book-open',
        'style' => 'promo-journal',
        'mode' => 'auto',
        'url' => '/blog',
    ]]];
    Bootstrap::reset();
    MegaMenuResolver::flush();
    $groups = MegaMenuResolver::groups();
    check($groups[0]['blog'] === true, 'blog url detected');
    check(count($groups[0]['columns']) === 2, 'journal dynamic columns');
    check($groups[0]['columns'][0]['title'] === 'موضوعات' && count($groups[0]['columns'][0]['links']) === 2, 'topics column');
    check($groups[0]['columns'][1]['title'] === 'آخرین مقالات' && count($groups[0]['columns'][1]['links']) === 4, 'latest posts column');
    check($groups[0]['columns'][1]['links'][0]['title'] === 'بررسی ایرپاد پرو ۲', 'post titles in journal column');

    // ================= 4. resolver: manual term/page links =================
    $GLOBALS['config']['jaam_header'] = ['mega' => [[
        'title' => 'راهنما',
        'mode' => 'manual',
        'url' => '/shop',
        'columns' => [[
            'title' => 'ستون دستی',
            'links' => [
                ['title' => '', 'url' => '', 'category' => 13],
                ['title' => '', 'url' => '', 'page' => 80],
                ['title' => '', 'url' => ''],
            ],
        ]],
    ]]];
    Bootstrap::reset();
    MegaMenuResolver::flush();
    $groups = MegaMenuResolver::groups();
    $links = $groups[0]['columns'][0]['links'];
    check(count($links) === 2, 'broken empty link dropped');
    check($links[0]['title'] === 'گلکسی A56' && $links[0]['url'] === '/product-category/a56', 'category link resolved from term');
    check($links[1]['title'] === 'درباره جم استور' && $links[1]['url'] === '/?p=80', 'page link resolved from page');

    // ================= 5. resolver: transient cache =================
    check(array_key_exists('jaam_mega_menu_v1', $GLOBALS['transients']), 'resolver result cached in a transient');
    $GLOBALS['config']['jaam_header']['mega'][0]['title'] = 'عنوان تازه';
    Bootstrap::reset();
    $groups = MegaMenuResolver::groups();
    check($groups[0]['title'] === 'راهنما', 'cache serves the previous model');
    MegaMenuResolver::flush();
    $groups = MegaMenuResolver::groups();
    check($groups[0]['title'] === 'عنوان تازه', 'flush picks up the new panel');

    // ================= reset to defaults for rendering =================
    $GLOBALS['config']['jaam_header'] = [];
    Bootstrap::reset();
    MegaMenuResolver::flush();

    // ================= 6. header shell =================
    $render('header', THEME . 'header.php');
    $html = $fragments['header'];
    check(str_contains($html, '<a href="#jaam-content" class="skip">پرش به محتوای اصلی</a>'), 'skip link');
    check(str_contains($html, 'data-mega-shade hidden'), 'mega shade hidden by default');
    check(str_contains($html, 'mobile-menu-button') && str_contains($html, 'aria-label="باز کردن منو"'), 'drawer opener in masthead');
    check(str_contains($html, '<strong>جم استور</strong>'), 'brand name from identity defaults');
    check(str_contains($html, 'aria-label="جم استور، صفحه اصلی"'), 'brand aria-label');
    check(str_contains($html, 'account-link') && str_contains($html, 'حساب کاربری'), 'account action');
    check(str_contains($html, 'action-divider'), 'action divider');
    check(str_contains($html, 'data-count="favorites" hidden'), 'favorites badge hidden at zero');
    check(str_contains($html, 'data-count="cart"'), 'cart badge present');
    check(str_contains($html, '<div id="jaam-content" tabindex="-1">'), 'content landmark opens');

    // ================= 7. search bar =================
    check(str_contains($html, 'role="combobox"'), 'combobox role');
    check(str_contains($html, 'aria-expanded="false"'), 'collapsed by default');
    check(str_contains($html, 'aria-controls="search-results"'), 'aria-controls points at the panel');
    check(str_contains($html, 'aria-haspopup="dialog"'), 'popup dialog semantics');
    check(str_contains($html, 'aria-label="جستجو در فروشگاه"'), 'combobox label');
    check(str_contains($html, 'placeholder="جستجو در جم استور"'), 'panel placeholder');
    check(str_contains($html, 'maxlength="100"'), 'maxLength guard');
    check(str_contains($html, 'enterkeyhint="search"'), 'mobile enter key hint');
    check(str_contains($html, 'role="search"') && str_contains($html, 'action="/p/shop"'), 'search form target');
    check(str_contains($html, 'data-shop="/p/shop"'), 'shop url for the live lookup');
    check(str_contains($html, '<kbd data-search-slash>/</kbd>'), 'slash hint');
    check(str_contains($html, 'data-search-clear hidden'), 'clear button hidden until open');
    check(str_contains($html, 'id="search-results" role="dialog"'), 'panel dialog semantics');
    check(str_contains($html, 'جستجوهای پیشنهادی'), 'suggestion heading');
    check(substr_count($html, '?q=') >= 5, 'suggestion pills link to the lookup');
    check(str_contains($html, 'همه محصولات فروشگاه'), 'shop-all entry');
    check(str_contains($html, 'در حال جستجو…') && str_contains($html, 'role="status"'), 'loading state with status role');
    check(str_contains($html, 'نتیجه‌ای پیدا نشد'), 'empty state copy');
    check(str_contains($html, 'تلاش دوباره'), 'retry state copy');
    check(str_contains($html, 'data-search-all hidden'), 'results-all hidden until a query');
    check(str_contains($html, 'مشاهده همه نتایج'), 'results-all label');

    // ================= 8. desktop nav row =================
    $seq = [
        'data-mega-trigger="all"',
        'class="store-nav"',
        'data-mega-trigger="phones"',
        'data-mega-trigger="gear"',
        'data-mega-trigger="used"',
        'class="price-nav"',
        'class="compare-nav"',
        'data-mega-trigger="journal"',
    ];
    $pos = -1;
    foreach ($seq as $needle) {
        $at = strpos($html, $needle);
        check($at !== false && $at > $pos, 'nav order: ' . $needle);
        $pos = $at;
    }
    $navRow = substr($html, strpos($html, '<div class="nav-row">'), strpos($html, 'class="support"') - strpos($html, '<div class="nav-row">'));
    check(!str_contains($navRow, 'data-mega-trigger="mac"'), 'mac stays out of the nav bar by default');
    check(str_contains($html, 'data-mega-rail-trigger="mac"'), 'mac remains in the mega rail');
    check(str_contains($html, 'class="nav-choice category-trigger"'), 'all trigger class');
    check(str_contains($html, 'دسته‌بندی کالاها'), 'trigger label');
    check(str_contains($html, 'aria-controls="mega-menu"'), 'trigger controls the mega region');
    check(str_contains($html, 'data-count="compare" hidden'), 'compare badge in nav');
    check(str_contains($html, 'class="support" href="tel:09138008763"'), 'support tel link');
    check(str_contains($html, 'مشاوره خرید'), 'support label');
    check(str_contains($html, '<b dir="ltr">۰۹۱۳ ۸۰۰ ۸۷۶۳</b>'), 'support number grouped in Persian digits');

    // ================= 9. mega panels =================
    check(str_contains($html, 'data-mega-container hidden'), 'mega container hidden server-side');
    check(str_contains($html, 'id="mega-menu" class="mega-menu" role="region" aria-label="دسته‌بندی فروشگاه"'), 'mega region landmark');
    check(str_contains($html, 'data-mega-rail-trigger="phones" aria-pressed="false"'), 'rail button semantics');
    check(str_contains($html, 'همه دسته‌بندی‌ها'), 'rail all-categories entry');
    check(str_contains($html, 'data-mega-section="phones" hidden'), 'section hidden until opened');
    check(str_contains($html, 'همه گوشی موبایل'), 'phones heading');
    check(str_contains($html, 'همه مقاله‌ها'), 'journal heading');
    check(str_contains($html, 'aria-label="بستن منو"'), 'mega close button');
    check(str_contains($html, '<h3>چرا جم استور</h3>'), 'column heading markup');
    check(str_contains($html, 'گارانتی ۱۸ ماهه'), 'column link content');
    check(!str_contains($html, 'بدون محصول'), 'no empty note with configured columns');
    check(str_contains($html, 'class="menu-promo promo-phones"'), 'promo card class');
    check(str_contains($html, 'مشاهده مدل‌ها'), 'promo call to action');
    check(str_contains($html, 'مشاهده مقاله'), 'journal promo call to action');
    check(str_contains($html, 'src="/assets/images/store/phones.webp"'), 'promo art url');

    // ================= 10. empty note render =================
    $GLOBALS['config']['jaam_header'] = ['mega' => [[
        'title' => 'گوشی موبایل',
        'icon' => 'smartphone',
        'style' => 'promo-phones',
        'mode' => 'auto',
        'parent' => 10,
        'url' => '/shop',
    ]]];
    Bootstrap::reset();
    MegaMenuResolver::flush();
    ob_start();
    echo '<!-- section:empty-note -->';
    require THEME . 'template-parts/navigation/desktop-megamenu.php';
    $fragments['empty-note'] = ob_get_clean();
    $noteHtml = $fragments['empty-note'];
    check(str_contains($noteHtml, '<small>بدون محصول</small>'), 'empty child renders the note');
    check(str_contains($noteHtml, 'گلکسی A55'), 'zero-count grandchild listed');
    $GLOBALS['config']['jaam_header'] = [];
    Bootstrap::reset();
    MegaMenuResolver::flush();

    // ================= 11. mobile drawer =================
    check(str_contains($html, '<dialog class="modal phone-drawer" id="jaam-drawer"'), 'drawer dialog shell');
    check(str_contains($html, 'aria-labelledby="jaam-drawer-title"'), 'drawer labelled by its title');
    check(str_contains($html, 'منوی جم استور'), 'drawer title');
    check(str_contains($html, 'data-close'), 'drawer close button');
    check(str_contains($html, 'بازگشت به خانه'), 'home row in shortcuts');
    foreach (['فروشگاه', 'مجله جم', 'مقایسه محصولات', 'لیست قیمت', 'سوالات متداول'] as $shortcut) {
        check(preg_match('~>\s*' . preg_quote($shortcut, '~') . '\s*</a>~u', $html) === 1, 'shortcut: ' . $shortcut);
    }
    check(str_contains($html, '<h3>دسته‌بندی کالاها</h3>'), 'drawer groups heading');
    check(str_contains($html, 'aria-expanded="false" data-drawer-group="phones"'), 'accordion semantics');
    check(str_contains($html, 'data-drawer-child="phones" hidden'), 'accordion panel hidden');
    check(str_contains($html, 'همه محصولات این دسته'), 'group see-all link');
    check(str_contains($html, 'تمام مقالات'), 'journal see-all link');
    check(str_contains($html, '<h3>خدمات مشتریان</h3>'), 'help heading');
    check(str_contains($html, 'class="drawer-info" href="/p/tracing"'), 'tracing help link');
    check(str_contains($html, 'مجوزهای فروشگاه'), 'licenses help link');
    check(str_contains($html, 'class="drawer-call" href="tel:09138008763"'), 'drawer call block');

    // ================= 12. bottom bar =================
    check(str_contains($html, '<nav class="mobile-bottom" aria-label="دسترسی سریع">'), 'bottom bar landmark');
    $bottom = substr($html, strpos($html, '<nav class="mobile-bottom"'));
    $bottom = substr($bottom, 0, strpos($bottom, '</nav>') + 6);
    check(str_contains($bottom, 'خانه') && str_contains($bottom, 'دسته‌بندی') && str_contains($bottom, 'مقایسه'), 'bottom labels');
    check(str_contains($bottom, 'سبد خرید') && str_contains($bottom, 'حساب من'), 'bottom cart/account labels');
    check(str_contains($bottom, 'data-drawer-open'), 'categories tab opens the drawer');
    check(str_contains($bottom, 'data-count="compare"'), 'bottom compare badge');
    check(str_contains($bottom, 'data-count="cart"'), 'bottom cart badge');
    check(!str_contains($bottom, 'aria-current'), 'no current tab on a plain page');
    $GLOBALS['is_front'] = true;
    ob_start();
    echo '<!-- section:bottom-home -->';
    require THEME . 'template-parts/navigation/mobile-bottom.php';
    $fragments['bottom-home'] = ob_get_clean();
    check(str_contains($fragments['bottom-home'], 'aria-current="page"'), 'home tab marked current');
    $GLOBALS['is_front'] = false;
    $GLOBALS['is_page'] = true;
    $GLOBALS['queried_id'] = 31;
    ob_start();
    echo '<!-- section:bottom-compare -->';
    require THEME . 'template-parts/navigation/mobile-bottom.php';
    $fragments['bottom-compare'] = ob_get_clean();
    $compareBottom = $fragments['bottom-compare'];
    $hrefAt = strpos($compareBottom, 'href="/p/compare"');
    check($hrefAt !== false && substr($compareBottom, $hrefAt, 120) !== false
        && preg_match('~href="/p/compare" aria-current="page"~', $compareBottom) === 1, 'compare tab marked current');
    $GLOBALS['is_page'] = false;
    $GLOBALS['queried_id'] = 0;

    // ================= 13. footer =================
    $render('footer', THEME . 'footer.php');
    $foot = $fragments['footer'];
    check(str_contains($foot, '<footer class="footer">'), 'footer landmark');
    check(str_contains($foot, '<h3>درباره جم استور</h3>'), 'about heading');
    check(str_contains($foot, 'فروشگاه آنلاین و حضوری تلفن همراه'), 'about copy');
    check(str_contains($foot, 'class="foot-address"'), 'footer address row');
    check(str_contains($foot, '<h3>دسترسی سریع</h3>'), 'quick links heading');
    check(str_contains($foot, '>مجله جم</a>'), 'magazine quick link');
    check(str_contains($foot, '>حساب کاربری</a>'), 'account quick link');
    check(str_contains($foot, '<h3>خدمات مشتریان</h3>'), 'service links heading');
    check(str_contains($foot, '>قوانین و مقررات</a>'), 'terms service link');
    check(str_contains($foot, '<h3>پشتیبانی و مشاوره</h3>'), 'support heading');
    check(str_contains($foot, '<bdi dir="ltr">۰۹۱۳ ۸۰۰ ۸۷۶۳</bdi>'), 'footer mobile in Persian grouped digits');
    check(str_contains($foot, '<bdi dir="ltr">۰۳۱ ۳۲۲۴ ۵۵۰۰</bdi>'), 'footer landline in Persian grouped digits');
    check(str_contains($foot, 'mailto:hamrahjaam@gmail.com'), 'footer email');
    check(str_contains($foot, '<bdi dir="ltr">hamrahjaam@gmail.com</bdi>'), 'email wrapped for bidi');
    check(str_contains($foot, 'target="_blank" rel="noreferrer"'), 'social opens in a new tab');
    check(str_contains($foot, 'instagram.com/jaamstore.ir'), 'social link');
    check(str_contains($foot, 'data-back-top') && str_contains($foot, 'بازگشت به بالا'), 'back to top action');
    check(str_contains($foot, 'تمام حقوق برای جم استور محفوظ است.'), 'copyright line');
    check(str_contains($foot, '</footer>') && str_contains($foot, '</body>'), 'footer closes the document');

    // ================= 14. static contracts =================
    $js = (string) file_get_contents(THEME . 'assets/js/navigation.js');
    foreach ([
        '165', '115', '140', '220', '180', "'/'", 'aria-expanded', 'Escape',
        'AbortController', 'data-drawer-open', 'dialog.modal[open]', 'lookup-item', 'search-results',
    ] as $needle) {
        check(str_contains($js, $needle), 'navigation.js ' . $needle);
    }
    check(str_contains($js, 'role="status"') === false, 'navigation.js leaves status roles to the server');
    $store = (string) file_get_contents(THEME . 'assets/js/store.js');
    check(str_contains($store, 'compare: state.compare.length'), 'store.js drives the compare badge');
    $enqueue = (string) file_get_contents(THEME . 'inc/Setup/Enqueue.php');
    check(str_contains($enqueue, 'assets/js/navigation.js') && str_contains($enqueue, 'jaam-navigation'), 'navigation.js enqueued on every page');
    $bootstrap = (string) file_get_contents(THEME . 'inc/Bootstrap.php');
    check(str_contains($bootstrap, 'Navigation\\MegaMenuResolver::boot'), 'resolver hooks registered');
    $schema = (string) file_get_contents(THEME . 'inc/Admin/Schema.php');
    check(str_contains($schema, "'empty_note'"), 'panel toggle for the empty note');
    $rest = (string) file_get_contents(THEME . 'inc/Store/Rest.php');
    check(str_contains($rest, "'limit'") && str_contains($rest, "'categories'"), 'catalog limit alias + category pills');
    $css = (string) file_get_contents(THEME . 'assets/css/navigation.css');
    foreach (['.menu-column a small', '.drawer-shortcuts a:first-child', '.mobile-bottom', '.mega-shade', '.search-panel', '.menu-promo'] as $needle) {
        check(str_contains($css, $needle), 'navigation.css ' . $needle);
    }
    $base = (string) file_get_contents(THEME . 'assets/css/base.bundle.css');
    check(str_contains($base, '[hidden]'), 'base bundle hides [hidden] nodes');
    $classic = (string) file_get_contents(THEME . 'assets/css/classic.bundle.css');
    check(str_contains($classic, '.lookup-item'), 'lookup styles ship in the classic bundle');
    $reset = (string) file_get_contents(THEME . 'assets/css/reset.css');
    check(str_contains($reset, "[hidden]:where(:not([hidden='until-found']))"), 'reset keeps hidden authoritative');

    echo in_array('--html', $argv ?? [], true)
        ? implode("\n", $fragments)
        : 'Phase 4 PHP: ' . $GLOBALS['checks'] . ' checks across resolver, masthead, drawer and footer OK.' . "\n";
}
