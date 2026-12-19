<?php
declare(strict_types=1);
// CLI-only phase-7 harness: ContentParser, the magazine shell (card, listing,
// home, archive, single, comments) and the four service templates + 404 behind
// the same namespace-stub trick as phase6.php. No database, no live requests.
namespace JaamStore\UI {
    if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit;
    final class Breadcrumbs
    {
        static function trail($term = null, $title = '')
        {
            return [['خانه', '/'], [$title !== '' ? $title : 'صفحه', '']];
        }
    }
}
namespace {
    use JaamStore\UI\ContentParser;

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
    function jaam_page_url($key) { return '/' . $key; }
    if (!defined('OBJECT')) define('OBJECT', 'OBJECT');
    if (!defined('WEEK_IN_SECONDS')) define('WEEK_IN_SECONDS', 604800);
    $GLOBALS['transients'] = [];
    function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
    function set_transient($key, $value, $expiration = 0) { $GLOBALS['transients'][$key] = $value; return true; }
    function delete_transient($key) { unset($GLOBALS['transients'][$key]); return true; }
    function get_page_by_path($path, $output = OBJECT, $post_type = 'page') { return null; }
    function wp_parse_url($url, $component = -1) { return parse_url((string) $url, $component); }
    function get_term($id, $taxonomy = '') { return null; }
    function get_term_link($term) { return '/product-category/x'; }
    function is_shop() { return false; }
    function is_product_taxonomy() { return false; }
    function is_wp_error($value) { return false; }
    function wp_strip_all_tags($value, $remove_breaks = false)
    {
        $value = preg_replace('@<(script|style)[^>]*>.*?</\\1>@si', '', (string) $value);
        $value = strip_tags($value);
        return $remove_breaks ? str_replace(["\r", "\n"], ' ', $value) : $value;
    }
    function wp_trim_words($text, $num_words = 55, $more = null)
    {
        $text = trim(wp_strip_all_tags((string) $text));
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) > $num_words) {
            $words = array_slice($words, 0, (int) $num_words);
            return implode(' ', $words) . ($more ?? '…');
        }
        return implode(' ', $words);
    }
    function wp_kses_post($value) { return (string) $value; }
    function wp_kses($value, $allowed = null) { return (string) $value; }
    function wp_kses_allowed_html($context = 'post') { return []; }
    function wp_generate_uuid4() { return '00000000-0000-4000-8000-000000000001'; }
    function is_ssl() { return false; }
    function get_current_user_id() { return 0; }
    function is_user_logged_in() { return false; }
    function wp_login_url($redirect = '') { return '/wp-login.php'; }
    function wp_logout_url($redirect = '') { return '/wp-login.php?action=logout'; }
    function get_terms($args = []) { return []; }
    function get_query_var($key, $default = '') { return $default; }
    function _n_noop($single, $plural, $domain = null) { return [$single, $plural]; }
    function _prime_post_caches($ids, $update_term_cache = true, $update_meta_cache = true) {}
    function apply_filters($tag, $value, ...$args) { return $value; }
    function add_filter($tag, $callback, $priority = 10, $accepted_args = 1) {}
    function add_action($tag, $callback, $priority = 10, $accepted_args = 1) {}
    function metadata_exists($type, $id, $key)
    {
        return array_key_exists($key, $GLOBALS['meta'][$type][(int) $id] ?? []);
    }
    function get_metadata($type, $id, $key = '', $single = false)
    {
        $value = $GLOBALS['meta'][$type][(int) $id][$key] ?? '';
        return $single ? $value : [$value];
    }
    function get_post_meta($id, $key = '', $single = false) { return get_metadata('post', $id, $key, $single); }
    function get_post($id) { return $GLOBALS['posts'][(int) $id] ?? null; }
    function get_post_field($field, $id = null)
    {
        $post = get_post((int) ($id ?? get_the_ID()));
        return $post->{$field} ?? '';
    }
    function get_post_type($id = null) { return get_post((int) $id)->post_type ?? false; }
    function get_post_status($id = null) { return get_post((int) $id)->post_status ?? false; }
    function get_the_ID() { return (int) ($GLOBALS['the_id'] ?? 1); }
    function get_the_title($id = null)
    {
        $id = $id instanceof \WP_Post ? $id->ID : $id;
        if ($id) {
            $post = get_post((int) $id);
            return $post ? (string) $post->post_title : '';
        }
        return (string) (get_post(get_the_ID())->post_title ?? 'عنوان');
    }
    function the_title($before = '', $after = '', $post = 0, $display = true)
    {
        $title = get_the_title($post ?: null);
        echo $display ? $before . esc_html($title) . $after : $before . $title . $after;
    }
    function get_permalink($id = null)
    {
        $id = $id instanceof \WP_Post ? $id->ID : $id;
        return '/?p=' . (int) ($id ?? get_the_ID());
    }
    function get_the_date($format = '', $id = null)
    {
        $id = $id instanceof \WP_Post ? $id->ID : $id;
        $post = get_post((int) ($id ?? get_the_ID()));
        $date = $post->post_date ?? '2026-12-10 10:00:00';
        if ($format === 'c') {
            return str_replace(' ', 'T', $date) . '+00:00';
        }
        return $format !== '' ? date($format, strtotime($date)) : $date;
    }
    function get_post_time($format = '', $id = null)
    {
        $id = $id instanceof \WP_Post ? $id->ID : $id;
        $post = get_post((int) ($id ?? get_the_ID()));
        return strtotime($post->post_date ?? '2026-12-10 10:00:00');
    }
    function has_excerpt($id = null) { return !empty($GLOBALS['has_excerpt']); }
    function get_the_excerpt($id = null) { return (string) ($GLOBALS['excerpt'] ?? ''); }
    function get_the_category($id = null) { return $GLOBALS['categories'] ?? []; }
    function get_category_link($term) { return '/category/' . ($term->slug ?? 'x'); }
    function has_post_thumbnail($id = null) { return (bool) ($GLOBALS['has_thumb'] ?? true); }
    function get_the_post_thumbnail($id = null, $size = 'post-thumbnail', $attr = [])
    {
        if (!has_post_thumbnail($id)) {
            return '';
        }
        $loading = $attr['loading'] ?? 'lazy';
        $w = (int) ($attr['width'] ?? 460);
        $h = (int) ($attr['height'] ?? 260);
        $sizeSlug = is_string($size) ? $size : 'post-thumbnail';
        $class = trim(($attr['class'] ?? '') . " attachment-$sizeSlug size-$sizeSlug");
        return sprintf(
            '<img src="/wp-content/uploads/%d-cover.webp" class="%s" width="%d" height="%d" loading="%s" alt="">',
            (int) ($id ?? get_the_ID()),
            esc_attr($class),
            $w,
            $h,
            $loading
        );
    }
    function get_the_post_thumbnail_url($id = null, $size = 'post-thumbnail')
    {
        return has_post_thumbnail($id) ? '/wp-content/uploads/cover.webp' : '';
    }
    function the_post_thumbnail($size = 'post-thumbnail', $attr = [])
    {
        echo get_the_post_thumbnail(get_the_ID(), $size, $attr);
    }
    function get_categories($args = []) { return $GLOBALS['categories'] ?? []; }
    function term_description($term_id = 0) { return (string) ($GLOBALS['term_description'] ?? ''); }
    function get_the_archive_title() { return (string) ($GLOBALS['archive_title'] ?? 'بایگانی'); }
    function get_the_archive_description() { return (string) ($GLOBALS['archive_description'] ?? ''); }
    function get_posts($args = [])
    {
        if (($args['fields'] ?? '') === 'ids') {
            return $GLOBALS['featured_ids'] ?? [];
        }
        $limit = (int) ($args['numberposts'] ?? 5);
        $exclude = array_map('intval', (array) ($args['post__not_in'] ?? []));
        $out = [];
        foreach ($GLOBALS['related_pool'] ?? [] as $post) {
            if (in_array((int) $post->ID, $exclude, true)) {
                continue;
            }
            $out[] = $post;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
    function get_comments($args = []) { return $GLOBALS['comments_list'] ?? []; }
    function comments_open($id = null) { return (bool) ($GLOBALS['comments_open'] ?? false); }
    function comments_template() { $GLOBALS['comments_called'] = true; require THEME . 'comments.php'; }
    function comment_class($class = '', $comment = null) { echo 'class="' . esc_attr($class) . '"'; }
    function comment_form($args = [])
    {
        echo '<div id="respond" class="comment-respond">';
        echo '<h3 class="comment-reply-title">' . esc_html($args['title_reply'] ?? 'دیدگاه') . '</h3>';
        echo '<form id="commentform" class="comment-form">';
        echo '<button type="submit" class="button yellow">' . esc_html($args['label_submit'] ?? 'ارسال') . '</button>';
        echo '</form></div>';
    }
    function the_content() { echo $GLOBALS['post_content'] ?? ''; }
    function get_the_content(...$args) { return (string) ($GLOBALS['post_content'] ?? ''); }
    function wp_link_pages($args = []) { echo '<div class="page-links"></div>'; }
    function the_post() { $GLOBALS['the_post_called'] = true; }
    function have_posts() { return false; }
    function wp_reset_postdata() { $GLOBALS['reset_called'] = true; }
    function get_queried_object_id() { return (int) ($GLOBALS['queried_id'] ?? 0); }
    function get_queried_object() { return $GLOBALS['queried_object'] ?? null; }
    function get_page_template_slug($id = 0) { return (string) ($GLOBALS['template_slug'] ?? ''); }
    function is_category() { return (bool) ($GLOBALS['is_category'] ?? false); }
    function is_tag() { return false; }
    function is_paged() { return false; }
    function is_home() { return (bool) ($GLOBALS['is_home'] ?? false); }
    function is_archive() { return (bool) ($GLOBALS['is_archive'] ?? false); }
    function is_singular($types = '') { return false; }
    function is_front_page() { return false; }
    function is_page() { return false; }
    function is_search() { return false; }
    function paginate_links($args = [])
    {
        return $GLOBALS['paginate']
            ?? ('<a class="page-numbers" href="/page/1">' . ($args['prev_text'] ?? '1') . '</a>'
            . '<span class="page-numbers dots">…</span>'
            . '<span class="page-numbers current">2</span>'
            . '<a class="page-numbers" href="/page/3">' . ($args['next_text'] ?? '3') . '</a>');
    }
    function get_bloginfo($show = '') { return $show === 'url' ? '/' : 'جم استور'; }
    function bloginfo($show) { echo $show === 'charset' ? 'UTF-8' : 'جم استور'; }
    function language_attributes() { echo 'dir="rtl" lang="fa"'; }
    function wp_head() {}
    function wp_footer() {}
    function wp_body_open() {}
    function body_class($class = '') { echo 'class="phase7"'; }
    function post_class($class = '') { echo 'class="' . esc_attr($class) . '"'; }
    function post_password_required($id = null) { return false; }
    function get_header() { require THEME . 'header.php'; }
    function get_footer() { require THEME . 'footer.php'; }
    function get_template_part($name, $variant = null, $args = []) { require THEME . $name . '.php'; }
    function get_theme_file_uri($path) { return '/' . ltrim((string) $path, '/'); }

    // ---------- fixtures ----------
    if (!class_exists('WP_Post')) {
        class WP_Post
        {
            public $ID;
            public $post_title;
            public $post_name;
            public $post_content;
            public $post_excerpt;
            public $post_date;
            public $post_date_gmt;
            public $post_author;
            public $post_status;
            public $post_type;
            public function __construct(array $data)
            {
                foreach ($data as $key => $value) $this->{$key} = $value;
            }
        }
    }
    $mkPost = static function (int $id, string $title, string $content = '', string $date = '2026-12-10 10:00:00') {
        return new WP_Post([
            'ID' => $id,
            'post_title' => $title,
            'post_name' => 'post-' . $id,
            'post_content' => $content,
            'post_excerpt' => '',
            'post_date' => $date,
            'post_date_gmt' => $date,
            'post_author' => 1,
            'post_status' => 'publish',
            'post_type' => $id === 50 || $id >= 70 ? 'page' : 'post',
        ]);
    };
    $GLOBALS['config'] = [
        'page_for_posts' => 50,
        'jaam_contact' => [
            'mobile' => '09138008763',
            'phone' => '03132245500',
            'email' => 'hamrahjaam@gmail.com',
            'address' => 'اصفهان، خیابان فردوسی، جنب بانک صادرات، فروشگاه همراه جم، پلاک ۷۷',
            'postal' => '8178634567',
            'map' => 'https://maps.example.com/place',
            'social' => [['title' => 'اینستاگرام', 'url' => 'https://instagram.com/jaamstore.ir']],
        ],
        'jaam_identity' => [],
        'jaam_post' => [],
    ];
    $GLOBALS['meta'] = ['post' => []];
    $GLOBALS['posts'] = [];
    $articleBody = '<p>مقدمه</p><h2>بررسی دوربین</h2><p>متن دوربین.</p>'
        . '<h2>بررسی باتری</h2><p>متن باتری.</p><h3>نکته فنی</h3><p>متن نکته.</p>';
    foreach (range(1, 9) as $i) {
        $GLOBALS['posts'][$i] = $mkPost($i, 'مقاله شماره ' . $i, $articleBody);
    }
    $GLOBALS['posts'][50] = $mkPost(50, 'مجله جم', 'راهنمای خرید و بررسی تخصصی محصولات دیجیتال در مجله جم استور.', '2026-01-05 09:00:00');
    $GLOBALS['posts'][70] = $mkPost(70, 'سوالات متداول', '<p>محتوای کلاسیک سوالات متداول جم استور.</p>');
    $GLOBALS['posts'][71] = $mkPost(71, 'قوانین و مقررات', '<p>محتوای کلاسیک قوانین جم استور.</p>');
    $GLOBALS['posts'][72] = $mkPost(72, 'مجوزهای فروشگاه', '<p>محتوای کلاسیک مجوزها.</p>');
    $GLOBALS['posts'][73] = $mkPost(73, 'ارتباط با ما', '<p>محتوای کلاسیک ارتباط با ما.</p>');
    $GLOBALS['posts'][12] = $mkPost(12, 'بررسی کامل گوشی مدل X', $articleBody);
    $GLOBALS['related_pool'] = [
        $mkPost(20, 'مقاله مرتبط یک', '<p>متن</p>'),
        $mkPost(21, 'مقاله مرتبط دو', '<p>متن</p>'),
        $mkPost(22, 'مقاله مرتبط سه', '<p>متن</p>'),
    ];
    $GLOBALS['featured_ids'] = [9];
    $GLOBALS['categories'] = [
        (object) ['term_id' => 3, 'name' => 'راهنمای خرید', 'slug' => 'guide'],
        (object) ['term_id' => 5, 'name' => 'بررسی تخصصی', 'slug' => 'review'],
    ];
    $GLOBALS['excerpt'] = 'خلاصه مقاله تستی برای بررسی نمایش کارت در مجله جم.';
    $GLOBALS['has_excerpt'] = true;
    $GLOBALS['has_thumb'] = true;
    $GLOBALS['comments_open'] = true;
    $GLOBALS['comments_list'] = [(object) [
        'comment_ID' => 4,
        'comment_author' => 'سارا محمدی',
        'comment_content' => '<p>مقاله بسیار مفیدی بود.</p>',
        'comment_date' => '2026-12-10 10:00:00',
        'comment_date_gmt' => '2026-12-10 10:00:00',
    ]];
    $GLOBALS['the_id'] = 12;
    $GLOBALS['post_content'] = $articleBody;
    $GLOBALS['meta']['post'][12]['_jaam_reading_time'] = '7';
    $GLOBALS['comments_called'] = false;
    $GLOBALS['reset_called'] = false;

    $fragments = [];
    $render = static function (string $name, string $file) use (&$fragments): void {
        ob_start();
        echo "<!-- section:$name -->";
        require $file;
        $fragments[$name] = ob_get_clean();
    };

    // ---------- 1. ContentParser ----------
    $h = ContentParser::anchor('<h2>راهنمای خرید</h2>');
    check(str_contains($h, '<h2 id="jaam-section">'), 'anchor first id');
    $h = ContentParser::anchor('<h2 id="my-id">عنوان</h2>');
    check(str_contains($h, 'id="my-id"') && !str_contains($h, 'jaam-section'), 'anchor keeps existing id');
    $h = ContentParser::anchor('<h2>قیمت</h2><h2>قیمت</h2>');
    check(str_contains($h, 'id="jaam-section"') && str_contains($h, 'id="jaam-section-1"'), 'anchor unique ids');
    $h = ContentParser::anchor('<h3>ذخیره انرژی</h3>');
    check(str_contains($h, '<h3 id="jaam-section">'), 'anchor h3');
    $h = ContentParser::anchor('<h1>عنوان اصلی</h1><h2>بخش</h2>');
    check(!str_contains($h, '<h1 id='), 'anchor skips h1');
    $src = "<h2>عنوان\nچندخطی</h2>";
    check(str_contains(ContentParser::anchor($src), 'id="jaam-section"'), 'anchor multiline');
    $once = ContentParser::anchor($src);
    check(ContentParser::anchor($once) === $once, 'anchor idempotent');
    check(str_contains(ContentParser::anchor('<p>&lt;h2&gt;escaped&lt;/h2&gt;</p>'), '&lt;h2&gt;escaped&lt;/h2&gt;'), 'anchor leaves escaped markup');
    $anchored = ContentParser::anchor('<h2>الف</h2><h2>ب</h2><h2>الف</h2>');
    $toc = ContentParser::headings($anchored);
    check(count($toc) === 3, 'headings count');
    check($toc[0] === ['jaam-section', 'الف'] && $toc[2][0] === 'jaam-section-2', 'headings id pairs');
    check(ContentParser::headings('<h4>غیرفهرست</h4>') === [], 'headings ignores h4');
    check(ContentParser::headings('') === [], 'headings empty body');
    check(ContentParser::headings('<h2>بدون شناسه</h2>') === [], 'headings requires id');
    $decoded = ContentParser::headings('<h2 id="x">کنترل ویندوز &amp; لینوکس</h2>');
    check($decoded[0][1] === 'کنترل ویندوز & لینوکس', 'headings decodes entities');

    // ---------- 2. magazine card ----------
    $card = static function (array $args) {
        ob_start();
        require THEME . 'template-parts/magazine/card.php';
        return ob_get_clean();
    };
    $html = $card(['post' => $GLOBALS['posts'][1]]);
    check(str_contains($html, 'class="article-card"'), 'card base class');
    check(str_contains($html, 'jaam-article-card') && str_contains($html, 'loading="lazy"'), 'card size and lazy');
    check(str_contains($html, 'data-search='), 'card search index');
    check(str_contains($html, '۱۴۰۵/۰۹/۱۹'), 'card jalali date');
    check(str_contains($html, 'راهنمای خرید'), 'card category tag');
    check(str_contains($html, 'خواندن مقاله'), 'card read more');
    $feature = $card(['post' => $GLOBALS['posts'][9], 'featured' => true, 'eager' => true]);
    check(str_contains($feature, 'article-feature') && str_contains($feature, 'loading="eager"'), 'feature card wide eager');
    $GLOBALS['has_thumb'] = false;
    $noimg = $card(['post' => $GLOBALS['posts'][2]]);
    check(str_contains($noimg, 'category-tech.png') && str_contains($noimg, 'data-jaam-fallback'), 'card placeholder without thumb');
    $GLOBALS['has_thumb'] = true;

    // ---------- 3. magazine listing ----------
    $GLOBALS['is_category'] = false;
    $listing = static function (array $args) {
        ob_start();
        require THEME . 'template-parts/magazine/listing.php';
        return ob_get_clean();
    };
    $listingPosts = array_map(static fn($i) => $GLOBALS['posts'][$i], range(1, 6));
    $html = $listing([
        'title' => 'مجله جم',
        'description' => 'راهنمای خرید، مقایسه و بررسی تخصصی محصولات دیجیتال',
        'posts' => $listingPosts,
        'feature' => $GLOBALS['posts'][9],
        'blogUrl' => '/blog',
    ]);
    check(str_contains($html, 'class="wrap inner-page mag-page"'), 'listing shell');
    check(str_contains($html, '<h1>مجله جم</h1>'), 'listing title');
    check(str_contains($html, 'data-mag-search'), 'listing search box');
    check(str_contains($html, 'category-strip'), 'listing category strip');
    check(str_contains($html, 'همه مقاله‌ها') && str_contains($html, 'aria-current="page"'), 'listing strip current');
    check(str_contains($html, 'article-feature'), 'listing feature card');
    check(substr_count($html, 'class="article-card"') === 6, 'listing grid cards minus feature');
    check(str_contains($html, 'data-mag-empty'), 'listing client empty state');
    check(str_contains($html, 'class="pagination"') && str_contains($html, '>۲<'), 'listing persian pagination');
    check(str_contains($html, 'بعدی') && str_contains($html, 'قبلی'), 'listing pager labels');
    $emptyHtml = $listing(['title' => 'مجله جم', 'posts' => [], 'feature' => null, 'blogUrl' => '/blog']);
    check(str_contains($emptyHtml, 'مقاله‌ای منتشر نشده است') && str_contains($emptyHtml, 'بازگشت به خانه'), 'listing empty fallback');
    $GLOBALS['is_category'] = true;
    $GLOBALS['is_archive'] = true;
    $GLOBALS['queried_id'] = 5;
    $GLOBALS['queried_object'] = $GLOBALS['categories'][1];
    $GLOBALS['term_description'] = 'بررسی تخصصی گوشی‌ها و لوازم جانبی.';
    $archHtml = $listing([
        'title' => 'بررسی تخصصی',
        'description' => 'بررسی تخصصی گوشی‌ها و لوازم جانبی.',
        'posts' => $listingPosts,
        'feature' => null,
        'blogUrl' => '/blog',
    ]);
    check(str_contains($archHtml, '<a href="/category/review" aria-current="page">'), 'listing marks current category');
    $GLOBALS['is_category'] = false;
    $GLOBALS['is_archive'] = false;

    // ---------- 4. magazine home ----------
    $GLOBALS['is_home'] = true;
    $GLOBALS['wp_query'] = (object) ['posts' => array_map(static fn($i) => $GLOBALS['posts'][$i], range(1, 9))];
    $render('home', THEME . 'home.php');
    $html = $fragments['home'];
    check(str_contains($html, '<h1>مجله جم</h1>'), 'home title');
    check(str_contains($html, 'راهنمای خرید و بررسی تخصصی محصولات دیجیتال'), 'home subtitle from posts page');
    check(str_contains($html, 'article-feature'), 'home feature');
    check(str_contains($html, 'data-mag-search') && str_contains($html, 'category-strip'), 'home shell');
    check(substr_count($html, 'class="article-card"') === 8, 'home grid skips feature');
    $GLOBALS['posts'][50]->post_content = '';
    $render('home-fallback', THEME . 'home.php');
    check(str_contains($fragments['home-fallback'], 'راهنمای خرید، مقایسه و بررسی تخصصی محصولات دیجیتال'), 'home subtitle fallback');
    $GLOBALS['posts'][50]->post_content = 'راهنمای خرید و بررسی تخصصی محصولات دیجیتال در مجله جم استور.';
    $GLOBALS['is_home'] = false;

    // ---------- 5. archive ----------
    $GLOBALS['is_category'] = true;
    $render('archive', THEME . 'archive.php');
    check(str_contains($fragments['archive'], '<h1>بررسی تخصصی</h1>'), 'archive term title');
    check(str_contains($fragments['archive'], 'بررسی تخصصی گوشی‌ها و لوازم جانبی.'), 'archive term description');
    check(str_contains($fragments['archive'], 'category-strip'), 'archive shell');
    $GLOBALS['is_category'] = false;
    $GLOBALS['queried_object'] = null;
    $GLOBALS['queried_id'] = 0;

    // ---------- 6. single article ----------
    $render('single', THEME . 'single.php');
    $html = $fragments['single'];
    check(str_contains($html, 'read-layout') && str_contains($html, 'read-sidebar'), 'single layout');
    check(str_contains($html, 'data-size-value>۱۷<'), 'single type size');
    check(str_contains($html, 'فهرست مطالب'), 'single toc heading');
    check(str_contains($html, 'href="#jaam-section"') && str_contains($html, 'href="#jaam-section-1"'), 'single toc links');
    check(str_contains($html, 'id="jaam-section"') && str_contains($html, 'id="jaam-section-2"'), 'single anchored body');
    check(str_contains($html, '<h1>بررسی کامل گوشی مدل X</h1>'), 'single h1');
    check(str_contains($html, 'article-cover') && str_contains($html, 'attachment-jaam-article-cover'), 'single cover');
    check(str_contains($html, '۱۴۰۵/۰۹/۱۹'), 'single jalali date');
    check(str_contains($html, '۷ دقیقه مطالعه'), 'single reading time');
    check(str_contains($html, 'article-end') && str_contains($html, 'بازگشت به مجله'), 'single article end');
    check($GLOBALS['comments_called'], 'single comments template');
    check(str_contains($html, 'commentform'), 'single comments form');
    check(str_contains($html, 'مطالب مرتبط'), 'single related title');
    check(substr_count($html, 'class="article-card"') === 3, 'single related three cards');
    check($GLOBALS['reset_called'], 'single resets secondary loop');
    // enable_toc off hides both TOC variants
    $GLOBALS['meta']['post'][12]['_jaam_enable_toc'] = '0';
    $render('single-notoc', THEME . 'single.php');
    check(!str_contains($fragments['single-notoc'], 'class="toc"'), 'single toc disabled');
    check(!str_contains($fragments['single-notoc'], 'toc-mobile'), 'single mobile toc disabled');
    unset($GLOBALS['meta']['post'][12]['_jaam_enable_toc']);
    $GLOBALS['comments_open'] = false;
    $GLOBALS['comments_list'] = [];
    $render('single-nocomments', THEME . 'single.php');
    check(!str_contains($fragments['single-nocomments'], 'commentform'), 'single hides closed comments');
    $GLOBALS['comments_open'] = true;
    $GLOBALS['comments_list'] = [(object) [
        'comment_ID' => 4,
        'comment_author' => 'سارا محمدی',
        'comment_content' => '<p>مقاله بسیار مفیدی بود.</p>',
        'comment_date' => '2026-12-10 10:00:00',
        'comment_date_gmt' => '2026-12-10 10:00:00',
    ]];

    // ---------- 7. comments.php ----------
    $render('comments', THEME . 'comments.php');
    $html = $fragments['comments'];
    check(str_contains($html, 'comments-area') && str_contains($html, 'comment-list'), 'comments shell');
    check(str_contains($html, '۱ دیدگاه'), 'comments count persian');
    check(str_contains($html, 'سارا محمدی') && str_contains($html, 'مقاله بسیار مفیدی بود.'), 'comments body');
    check(str_contains($html, '۱۴۰۵/۰۹/۱۹') && str_contains($html, 'دیدگاه خود را بنویسید'), 'comments date and form');

    // ---------- 8. service shell + FAQ ----------
    $service = static function (string $slug, int $id, ?string $name = null) use (&$render): void {
        $GLOBALS['template_slug'] = $slug;
        $GLOBALS['queried_id'] = $id;
        $GLOBALS['the_id'] = $id;
        $GLOBALS['post_content'] = (string) ($GLOBALS['posts'][$id]->post_content ?? '');
        $render($name ?? 'service-' . $id, THEME . 'page-templates/' . basename($slug));
    };
    $GLOBALS['meta']['post'][70]['_jaam_faq'] = [
        ['title' => 'خرید از جم استور', 'questions' => [
            ['title' => 'آیا پرداخت امن است؟', 'answer' => '<p>بله، پرداخت کاملاً امن است.</p>'],
            ['title' => 'ارسال چند روزه است؟', 'answer' => '<p>ارسال طی ۲۴ ساعت انجام می‌شود.</p>'],
        ]],
        ['title' => 'گارانتی و خدمات', 'questions' => [
            ['title' => 'گارانتی شامل چه می‌شود؟', 'answer' => '<p>گارانتی ۱۸ ماهه تعویض.</p>'],
        ]],
    ];
    $service('page-templates/template-faq.php', 70, 'faq');
    $html = $fragments['faq'];
    check(str_contains($html, 'service-layout') && str_contains($html, 'service-navigation'), 'faq layout');
    check(str_contains($html, '<h2>خدمات مشتریان</h2>'), 'service nav title');
    check(str_contains($html, 'href="/faq" aria-current="page"'), 'faq nav current');
    check(str_contains($html, 'data-faq-search'), 'faq search box');
    check(str_contains($html, 'faq-group') && str_contains($html, 'خرید از جم استور'), 'faq sections');
    check(str_contains($html, '<details>') && str_contains($html, 'آیا پرداخت امن است؟'), 'faq questions');
    check(str_contains($html, 'پرداخت کاملاً امن است'), 'faq answers');
    check(str_contains($html, 'data-faq-empty'), 'faq empty state slot');
    check(str_contains($html, 'contact-line') && str_contains($html, 'نیاز به راهنمایی دارید؟'), 'faq contact cta');
    unset($GLOBALS['meta']['post'][70]['_jaam_faq']);
    $service('page-templates/template-faq.php', 70);
    check(str_contains($fragments['service-70'], 'jaam-rich') && str_contains($fragments['service-70'], 'محتوای کلاسیک سوالات متداول جم استور.'), 'faq content fallback');

    // ---------- 9. terms ----------
    $GLOBALS['meta']['post'][71]['_jaam_notice'] = 'متن هشدار ویژه قوانین جم استور.';
    $GLOBALS['meta']['post'][71]['_jaam_clauses'] = [
        ['title' => 'شرایط بازگشت کالا', 'body' => '<p>بازگشت طی ۷ روز ممکن است.</p>'],
        ['title' => 'پرداخت و صدور فاکتور', 'body' => '<p>فاکتور رسمی صادر می‌شود.</p>'],
    ];
    $service('page-templates/template-terms.php', 71);
    $html = $fragments['service-71'];
    check(str_contains($html, 'متن هشدار ویژه قوانین جم استور.'), 'terms notice');
    check(str_contains($html, 'شرایط بازگشت کالا') && str_contains($html, 'پرداخت و صدور فاکتور'), 'terms clauses');
    check(str_contains($html, '<details open>') && substr_count($html, '<details') === 2, 'terms first open');
    check(str_contains($html, 'بازگشت طی ۷ روز ممکن است'), 'terms clause body');
    unset($GLOBALS['meta']['post'][71]['_jaam_notice'], $GLOBALS['meta']['post'][71]['_jaam_clauses']);
    $service('page-templates/template-terms.php', 71);
    check(str_contains($fragments['service-71'], 'محتوای کلاسیک قوانین جم استور.'), 'terms content fallback');

    // ---------- 10. licenses ----------
    $GLOBALS['meta']['post'][72]['_jaam_license_title'] = 'نماد اعتماد الکترونیکی';
    $GLOBALS['meta']['post'][72]['_jaam_description'] = 'همه نشان‌های ثبت‌شده فروشگاه.';
    $GLOBALS['meta']['post'][72]['_jaam_licenses'] = [
        ['title' => 'نماد اعتماد', 'html' => '<a href="https://trustseal.eNamad.ir/">نشان اعتماد</a>', 'image' => '/assets/images/enamad.png'],
        ['title' => 'ساماندهی', 'html' => '<b>ساماندهی</b>', 'image' => ''],
    ];
    $service('page-templates/template-licenses.php', 72);
    $html = $fragments['service-72'];
    check(str_contains($html, 'licenses-card'), 'licenses card');
    check(str_contains($html, 'نماد اعتماد الکترونیکی'), 'licenses title');
    check(str_contains($html, 'trustseal.eNamad.ir'), 'licenses badge html');
    check(str_contains($html, '/assets/images/enamad.png') && str_contains($html, 'license-items'), 'licenses image items');
    check(str_contains($html, 'contact-line'), 'licenses contact cta');
    unset($GLOBALS['meta']['post'][72]['_jaam_license_title'], $GLOBALS['meta']['post'][72]['_jaam_description'], $GLOBALS['meta']['post'][72]['_jaam_licenses']);
    $service('page-templates/template-licenses.php', 72);
    check(str_contains($fragments['service-72'], 'مجوزهای شرکت همراه جم اسپادانا'), 'licenses schema default title');

    // ---------- 11. contact ----------
    $GLOBALS['meta']['post'][73]['_jaam_iframe'] = '<iframe src="https://maps.example.com/embed" width="600" height="320" sandbox="allow-scripts" loading="lazy"></iframe>';
    $GLOBALS['meta']['post'][73]['_jaam_channels'] = [
        ['title' => 'واتساپ فروشگاه', 'url' => 'https://wa.me/989138008763', 'text' => 'گفت‌وگوی سریع'],
    ];
    $service('page-templates/template-contact.php', 73);
    $html = $fragments['service-73'];
    check(str_contains($html, 'contact-location'), 'contact location card');
    check(str_contains($html, 'اصفهان، خیابان فردوسی'), 'contact address');
    check(str_contains($html, 'tel:03132245500') && str_contains($html, 'tel:09138008763'), 'contact phone cards');
    check(str_contains($html, 'mailto:hamrahjaam@gmail.com'), 'contact email card');
    check(str_contains($html, 'https://wa.me/989138008763'), 'contact page channel');
    check(str_contains($html, 'instagram.com/jaamstore.ir'), 'contact social');
    check(str_contains($html, 'gear.webp'), 'contact store image fallback');
    check(str_contains($html, 'contact-map') && str_contains($html, '<iframe'), 'contact map frame');
    check(str_contains($html, 'sandbox="allow-scripts"'), 'contact iframe sandbox preserved');
    check(!str_contains($html, 'contact-line'), 'contact has no self cta');
    check(str_contains($html, 'href="/contact" aria-current="page"'), 'contact nav current');
    unset($GLOBALS['meta']['post'][73]['_jaam_iframe'], $GLOBALS['meta']['post'][73]['_jaam_channels']);

    // ---------- 12. generic page + 404 ----------
    $GLOBALS['the_id'] = 80;
    $GLOBALS['posts'][80] = $mkPost(80, 'درباره جم استور', '<p>محتوای برگه درباره ما.</p>');
    $GLOBALS['post_content'] = '<p>محتوای برگه درباره ما.</p>';
    $render('page', THEME . 'page.php');
    check(str_contains($fragments['page'], '<h1>درباره جم استور</h1>'), 'generic page head');
    check(str_contains($fragments['page'], 'jaam-rich') && str_contains($fragments['page'], 'محتوای برگه درباره ما.'), 'generic page content');
    check(str_contains($fragments['page'], 'crumbs'), 'generic page crumbs');
    $render('notfound', THEME . '404.php');
    check(str_contains($fragments['notfound'], 'صفحه پیدا نشد'), '404 title');
    check(str_contains($fragments['notfound'], 'بازگشت به خانه'), '404 home button');
    check(str_contains($fragments['notfound'], 'empty-symbol') && str_contains($fragments['notfound'], 'empty-state'), '404 empty shell');

    // ---------- 13. static asset contracts ----------
    $js = (string) file_get_contents(THEME . 'assets/js/magazine.js');
    check(str_contains($js, 'jaam-article-size') && str_contains($js, 'data-size'), 'magazine.js type size');
    check(str_contains($js, 'data-mag-search') && str_contains($js, 'data-mag-reset'), 'magazine.js listing filter');
    check(str_contains($js, 'data-faq-search'), 'magazine.js faq filter');
    check(str_contains($js, '۰۱۲۳۴۵۶۷۸۹'), 'magazine.js persian digits');
    $enqueue = (string) file_get_contents(THEME . 'inc/Setup/Enqueue.php');
    check(str_contains($enqueue, 'is_home() || is_archive()'), 'enqueue strip on magazine pages');
    check(str_contains($enqueue, 'assets/js/magazine.js') && str_contains($enqueue, "'template-faq'"), 'enqueue magazine script');
    $css = (string) file_get_contents(THEME . 'assets/css/content.css');
    $min = (string) file_get_contents(THEME . 'assets/css/content.min.css');
    foreach (['.pagination', '.article-grid .article-card[hidden]', '.contact-map iframe', '.license-items', '.comments-area', '.faq-group'] as $needle) {
        check(str_contains($css, $needle), 'content.css ' . $needle);
        $flatMin = preg_replace('/\s+/', '', $min);
        check(str_contains($flatMin, preg_replace('/\s+/', '', $needle)), 'content.min.css ' . $needle);
    }

    echo in_array('--html', $argv ?? [], true)
        ? implode("\n", $fragments)
        : 'Phase 7 PHP: ' . $GLOBALS['checks'] . ' checks across parser, magazine and service templates OK.' . "\n";
}
