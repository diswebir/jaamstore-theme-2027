<?php
declare(strict_types=1);
namespace JaamStore\Admin;
use JaamStore\{Bootstrap, UI\Icons, Catalog\Rebuild};
final class Panel
{
    const PAGES = \JaamStore\Setup\Permalinks::PAGES;
    public static function boot(): void
    {
        add_action(
            'admin_menu',
            fn(): string => add_menu_page(
                'داشبورد جم استور',
                'جم استور',
                'manage_options',
                'jaamstore',
                [self::class, 'screen'],
                get_theme_file_uri('assets/images/favicon.svg'),
                58,
            ),
        );
        add_action('admin_enqueue_scripts', function (string $hook): void {
            $screen = get_current_screen();
            if (
                $hook !== 'toplevel_page_jaamstore' &&
                !($screen->base === 'post' && in_array($screen->post_type, ['product', 'post', 'page'])) &&
                $screen->taxonomy !== 'product_cat'
            ) {
                return;
            }
            $page = $screen->base === 'post' && $screen->post_type === 'page';
            $media = $page || $hook === 'toplevel_page_jaamstore' || $screen->taxonomy === 'product_cat';
            if ($media) wp_enqueue_media();
            if ($page) wp_enqueue_editor();
            wp_enqueue_style(
                'jaam-font',
                get_theme_file_uri('assets/css/fonts.css'),
                [],
                \JaamStore\Setup\Enqueue::version('assets/css/fonts.css'),
            );
            wp_enqueue_style(
                'jaam-panel',
                get_theme_file_uri('assets/css/admin-panel.css'),
                ['wp-color-picker', 'jaam-font'],
                \JaamStore\Setup\Enqueue::version('assets/css/admin-panel.css'),
            );
            wp_enqueue_script(
                'jaam-panel',
                get_theme_file_uri('assets/js/admin-panel.js'),
                ['jquery-ui-sortable', 'wp-color-picker'],
                \JaamStore\Setup\Enqueue::version('assets/js/admin-panel.js'),
                true,
            );
            $images = $media ? get_transient('jaam_studio') : [];
            if (!is_array($images)) {
                $images = [];
                foreach (['store', 'fallbacks'] as $dir) {
                    foreach (glob(get_theme_file_path("assets/images/$dir/*")) ?: [] as $file) {
                        $images[] = "assets/images/$dir/" . basename($file);
                    }
                }
                set_transient('jaam_studio', $images, DAY_IN_SECONDS);
            }
            wp_localize_script('jaam-panel', 'JaamAdmin', [
                'nonce' => wp_create_nonce('jaam_panel'),
                'images' => array_map('get_theme_file_uri', $images),
                'icons' => Icons::all_choices(),
                'palette' => Schema::PALETTE,
                'groups' => array_column(Bootstrap::settings('shop')['groups'], 'title'),
                'manage' => current_user_can('manage_options'),
            ]);
        });
        add_action('wp_ajax_jaam_panel', [self::class, 'request']);
    }
    public static function mount(string $tab, array $values): void
    {
        $config = ['fields' => Schema::fields($tab), 'values' => $values];
        if (in_array($tab, Settings::tabs(), true)) {
            $config['revision'] = Settings::revision($tab);
        }
        echo '<div class="jaam-fields" data-tab="',
            esc_attr($tab),
            '" data-config="',
            esc_attr(wp_json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_AMP)),
            '"></div>';
    }
    public static function screen(): void
    {
        echo '<div class="wrap jaam-panel"><h1>داشبورد جم استور</h1><nav aria-label="بخش‌های تنظیمات">';
        foreach (Schema::TABS as $id => $name) {
            echo '<a href="#', esc_attr($id), '">', esc_html($name), '</a>';
        }
        echo '</nav><main><div role="status"></div>';
        foreach (Schema::TABS as $id => $name) {
            echo '<section hidden id="jaam-', esc_attr($id), '"><h2>', esc_html($name), '</h2>';
            if ($id === 'tools') {
                if (Rebuild::required()) {
                    $state = get_option('jaam_catalog_rebuild');
                    $label = $state ? 'در حال بازسازی خودکار ایندکس' :
                        (wp_next_scheduled(Rebuild::EVENT) ? 'بازسازی خودکار در صف است' : 'زمان‌بندی ایندکس نیاز به بررسی دارد');
                    echo '<p class="jaam-index-warning">', esc_html($label), '؛ تعداد پردازش‌شده: ',
                        esc_html((string) ($state['processed'] ?? 0)), '</p>';
                }
                echo '<form method="post" target="_blank" rel="noopener" action="', esc_url(home_url('/')), '">';
                wp_nonce_field('jaam_preview', 'jaam_preview', false);
                echo '<button type="submit" class="button">پیش‌نمایش سیستم طراحی ↗</button></form>';
                foreach (
                    [
                        'pages' => 'ساخت برگه‌های سیستمی',
                        'index' => 'پاک‌سازی شمارنده‌ها و بازسازی ایندکس',
                        'export' => 'برون‌بری JSON',
                    ]
                    as $op => $title
                ) {
                    echo '<button class="button" data-op="', esc_attr($op), '">', esc_html($title), '</button>';
                }
                echo '<p>درون‌ریزی JSON <input type="file" accept=".json"></p>';
            } else {
                self::mount($id, Bootstrap::settings($id));
                echo '<div class="jaam-actions"><button class="button button-primary" data-op="save">ذخیره تغییرات</button> <button class="button" data-op="reset">بازنشانی بخش</button><span class="jaam-state"></span></div>';
            }
            echo '</section>';
        }
        echo '</main></div>';
    }
    public static function request(): void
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
        $tabs = Settings::tabs();
        $data = json_decode(wp_unslash((string) ($_POST['data'] ?? '')), true);
        switch ($op) {
            case 'pages':
                if (!current_user_can('publish_pages')) {
                    wp_send_json_error(null, 403);
                }
                wp_send_json_success(\JaamStore\Setup\Permalinks::provision());
            case 'index':
                if (!function_exists('wc_get_product')) {
                    wp_send_json_error();
                }
                try {
                    wp_send_json_success(Rebuild::batch(sanitize_key($_POST['run'] ?? '')));
                } catch (\RuntimeException $e) {
                    wp_send_json_error($e->getMessage());
                }
            case 'export':
                try {
                    wp_send_json_success(Settings::backup());
                } catch (\InvalidArgumentException $e) {
                    wp_send_json_error($e->getMessage());
                }
            case 'import':
            case 'save':
            case 'reset':
                try {
                    if (!is_array($data)) {
                        throw new \InvalidArgumentException('ساختار JSON معتبر نیست.');
                    }
                    if ($op === 'import') {
                        $revisions = $_POST['revisions'] ?? [];
                        foreach ($tabs as $key) {
                            if (($revisions[$key] ?? '') !== Settings::revision($key)) {
                                throw new \InvalidArgumentException('تنظیمات از زمان باز شدن این صفحه تغییر کرده است؛ صفحه را تازه کنید.');
                            }
                        }
                        Settings::store(Settings::decode($data));
                        wp_send_json_success();
                    }
                    if (!in_array($tab, $tabs, true)) {
                        wp_send_json_error();
                    }
                    if (($_POST['revision'] ?? '') !== Settings::revision($tab)) {
                        throw new \InvalidArgumentException(
                            'این بخش در پنجره دیگری تغییر کرده است؛ پیش از ذخیره صفحه را تازه کنید.',
                        );
                    }
                    if ($op === 'save' && array_diff_key(Schema::fields($tab), $data)) {
                        throw new \InvalidArgumentException('اطلاعات بخش کامل ارسال نشده است.');
                    }
                    Settings::store([$tab => $op === 'reset' ? null : Settings::prepare($tab, $data)]);
                    wp_send_json_success([
                        'values' => Bootstrap::settings($tab),
                        'revision' => Settings::revision($tab),
                        'needsIndex' => Rebuild::required(),
                    ]);
                } catch (\InvalidArgumentException $e) {
                    wp_send_json_error($e->getMessage());
                }
            default:
                wp_send_json_error();
        }
        wp_send_json_success();
    }
    public static function lookup(string $type): void
    {
        if (
            !current_user_can('edit_products') &&
            !current_user_can('manage_woocommerce')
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
                    'post_status' => 'publish',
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
}
