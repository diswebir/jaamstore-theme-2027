<?php
namespace JaamStore\Admin;
use JaamStore\{Bootstrap, UI\Icons, Catalog\ProductAdapter};
final class Panel
{
    const PAGES = [
        'shop' => 'فروشگاه',
        'categories' => 'همه دسته‌بندی‌ها',
        'daily-price' => 'لیست قیمت موبایل',
        'compare' => 'مقایسه محصولات',
        'wishlist' => 'علاقه‌مندی‌ها',
        'cart' => 'سبد خرید',
        'checkout' => 'ثبت سفارش',
        'tracing' => 'پیگیری سفارش',
        'my_account' => 'حساب کاربری',
        'blog' => 'مجله جم',
        'faq' => 'سوالات متداول',
        'terms' => 'قوانین و مقررات',
        'licenses' => 'مجوزهای فروشگاه',
        'contact' => 'ارتباط با ما',
    ];
    static function boot()
    {
        add_action(
            'admin_menu',
            fn() => add_menu_page(
                'داشبورد جم استور',
                'جم استور',
                'manage_options',
                'jaamstore',
                [self::class, 'screen'],
                get_theme_file_uri('assets/images/favicon.svg'),
                58,
            ),
        );
        add_action('admin_enqueue_scripts', function ($hook) {
            $screen = get_current_screen();
            if (
                $hook !== 'toplevel_page_jaamstore' &&
                !($screen->base === 'post' && in_array($screen->post_type, ['product', 'post', 'page'])) &&
                $screen->taxonomy !== 'product_cat'
            ) {
                return;
            }
            wp_enqueue_media();
            wp_enqueue_editor();
            wp_enqueue_style('jaam-font', get_theme_file_uri('assets/css/fonts.css'));
            wp_enqueue_style(
                'jaam-panel',
                get_theme_file_uri('assets/css/admin-panel.css'),
                ['wp-color-picker', 'jaam-font'],
                '1.0.0',
            );
            wp_enqueue_script(
                'jaam-panel',
                get_theme_file_uri('assets/js/admin-panel.js'),
                ['jquery-ui-sortable', 'wp-color-picker'],
                '1.0.0',
                true,
            );
            $images = [];
            foreach (['store', 'fallbacks'] as $dir) {
                foreach (glob(get_theme_file_path("assets/images/$dir/*")) as $file) {
                    $images[] = get_theme_file_uri("assets/images/$dir/" . basename($file));
                }
            }
            wp_localize_script('jaam-panel', 'JaamAdmin', [
                'nonce' => wp_create_nonce('jaam_panel'),
                'images' => $images,
                'icons' => Icons::all_choices(),
                'palette' => Schema::PALETTE,
            ]);
        });
        add_action('wp_ajax_jaam_panel', [self::class, 'request']);
    }
    static function mount($tab, $values)
    {
        $config = ['fields' => Schema::fields($tab), 'values' => $values];
        echo '<div class="jaam-fields" data-tab="',
            esc_attr($tab),
            '" data-config="',
            esc_attr(wp_json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_AMP)),
            '"></div>';
    }
    static function screen()
    {
        echo '<div class="wrap jaam-panel"><h1>داشبورد جم استور</h1><nav>';
        foreach (Schema::TABS as $id => $name) {
            echo '<a href="#', $id, '">', $name, '</a>';
        }
        echo '</nav><main><div role="status"></div>';
        foreach (Schema::TABS as $id => $name) {
            echo '<section hidden id="jaam-', $id, '"><h2>', $name, '</h2>';
            if ($id === 'tools') {
                foreach (
                    [
                        'pages' => 'ساخت برگه‌های سیستمی',
                        'index' => 'پاک‌سازی شمارنده‌ها و بازسازی ایندکس',
                        'export' => 'برون‌بری JSON',
                    ]
                    as $op => $title
                ) {
                    echo '<button class="button" data-op="', $op, '">', $title, '</button>';
                }
                echo '<p>درون‌ریزی JSON <input type="file" accept=".json"></p>';
            } else {
                self::mount($id, Bootstrap::settings($id));
                echo '<button class="button button-primary" data-op="save">ذخیره تغییرات</button> <button class="button" data-op="reset">بازنشانی بخش</button>';
            }
            echo '</section>';
        }
        echo '</main></div>';
    }
    static function request()
    {
        check_ajax_referer('jaam_panel', 'nonce');
        $op = sanitize_key($_POST['op'] ?? '');
        $tab = sanitize_key($_POST['tab'] ?? '');
        if ($op === 'lookup') {
            self::lookup($tab);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }
        $tabs = array_diff(array_keys(Schema::TABS), ['tools']);
        $data = json_decode(wp_unslash((string) ($_POST['data'] ?? '')), true);
        switch ($op) {
            case 'pages':
                self::pages();
                break;
            case 'index':
                if (!function_exists('wc_get_product')) {
                    wp_send_json_error();
                }
                $page = max(1, absint($_POST['page'] ?? 1));
                if ($page === 1) {
                    delete_transient('jaam_counts');
                    wc_delete_product_transients();
                }
                $ids = get_posts([
                    'post_type' => 'product',
                    'fields' => 'ids',
                    'orderby' => 'ID',
                    'order' => 'ASC',
                    'posts_per_page' => 30,
                    'paged' => $page,
                ]);
                foreach ($ids as $id) {
                    ProductAdapter::index($id);
                }
                wp_send_json_success(['more' => count($ids) === 30]);
            case 'export':
                $settings = [];
                foreach ($tabs as $key) {
                    $settings[$key] = Bootstrap::settings($key);
                }
                wp_send_json_success($settings);
            case 'import':
                if (!is_array($data) || array_diff($tabs, array_keys(array_filter($data, 'is_array')))) {
                    wp_send_json_error();
                }
                foreach ($tabs as $key) {
                    update_option('jaam_' . $key, Schema::clean(Schema::fields($key), $data[$key]), false);
                }
                break;
            case 'reset':
            case 'save':
                if (!in_array($tab, $tabs, true) || !is_array($data)) {
                    wp_send_json_error();
                }
                if ($op === 'reset') {
                    delete_option('jaam_' . $tab);
                } else {
                    update_option('jaam_' . $tab, Schema::clean(Schema::fields($tab), $data), false);
                }
                wp_send_json_success(Bootstrap::settings($tab));
            default:
                wp_send_json_error();
        }
        wp_send_json_success();
    }
    static function lookup($type)
    {
        if (
            !current_user_can('edit_posts') &&
            !current_user_can('edit_products') &&
            !current_user_can('manage_options')
        ) {
            wp_send_json_error(null, 403);
        }
        $q = sanitize_text_field(wp_unslash($_POST['q'] ?? ''));
        $id = absint($_POST['id'] ?? 0);
        $out = [];
        if (in_array($type, ['product_cat', 'category'], true)) {
            $terms = get_terms([
                'taxonomy' => $type,
                'search' => $q,
                'include' => $id ? [$id] : [],
                'hide_empty' => false,
                'number' => 20,
            ]);
            if (!is_wp_error($terms)) {
                foreach ($terms as $t) {
                    $out[$t->term_id] = $t->name;
                }
            }
        } elseif (in_array($type, ['product', 'page'], true)) {
            foreach (
                get_posts([
                    'post_type' => $type,
                    's' => $q,
                    'post__in' => $id ? [$id] : [],
                    'posts_per_page' => 20,
                ])
                as $p
            ) {
                $out[$p->ID] = $p->post_title;
            }
        }
        wp_send_json_success($out);
    }
    static function pages()
    {
        if (!current_user_can('publish_pages')) {
            wp_send_json_error(null, 403);
        }
        foreach (self::PAGES as $slug => $title) {
            $option = match ($slug) {
                'blog' => 'page_for_posts',
                'shop', 'checkout', 'cart' => 'woocommerce_' . $slug . '_page_id',
                'my_account' => 'woocommerce_myaccount_page_id',
                default => 'jaam_page_' . $slug,
            };
            $id = (int) get_option($option);
            $existing =
                $id > 0 && get_post_type($id) === 'page' && get_post_status($id) !== 'trash'
                    ? get_post($id)
                    : get_page_by_path($slug);
            if (!$existing && $slug === 'my_account') {
                $existing = get_page_by_path('my-account');
            }
            $id = $existing
                ? $existing->ID
                : wp_insert_post(
                    [
                        'post_type' => 'page',
                        'post_title' => $title,
                        'post_name' => $slug,
                        'post_status' => 'publish',
                    ],
                    true,
                );
            if (is_wp_error($id) || !current_user_can('edit_post', $id)) {
                wp_send_json_error();
            }
            if (!in_array($slug, ['blog', 'shop']) && !get_page_template_slug($id)) {
                update_post_meta(
                    $id,
                    '_wp_page_template',
                    'page-templates/template-' . ($slug === 'my_account' ? 'account' : $slug) . '.php',
                );
            }
            update_option($option, $id);
        }
    }
}
