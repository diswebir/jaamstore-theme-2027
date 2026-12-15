<?php
namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Admin\Fields;
use JaamStore\Setup\Permalinks;
use JaamStore\UI\Icons;

final class OptionsPage {
    public static function register(): void {
        add_action('admin_menu',static function () {
            $icon = 'data:image/svg+xml;base64,'.base64_encode(Icons::get('brand'));
            add_menu_page('داشبورد جم استور','جم استور','manage_options','jaamstore',[self::class,'render'],$icon,58);
        });
        add_action('admin_enqueue_scripts',[self::class,'assets']);
        AjaxHandlers::register();
    }

    public static function assets(string $hook): void {
        $screen = get_current_screen();
        $panel = $hook === 'toplevel_page_jaamstore';
        if (!$panel && !($screen->base === 'post' && in_array($screen->post_type,['product','post','page'],true))
            && $screen->taxonomy !== 'product_cat') { return; }
        wp_enqueue_media();
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_style('jaam-fonts',get_theme_file_uri('assets/css/fonts.css'),[],'1.0.0');
        wp_enqueue_style('jaam-panel',get_theme_file_uri('assets/css/admin-panel.css'),['jaam-fonts'],filemtime(get_theme_file_path('assets/css/admin-panel.css')));
        wp_enqueue_script('jaam-panel',get_theme_file_uri('assets/js/admin-panel.js'),['jquery-ui-sortable','wp-color-picker'],filemtime(get_theme_file_path('assets/js/admin-panel.js')),true);
        $groups = jaam_settings('shop')['groups'];
        wp_localize_script('jaam-panel','JaamAdmin',[
            'nonce'=>wp_create_nonce('jaam_admin'), 'icons'=>Icons::all_choices(), 'images'=>StudioPresets::all(),
            'colors'=>OptionsSchema::COLORS, 'groups'=>array_column($groups,'title'),
        ]);
    }

    public static function render(): void {
        $saved = get_option(OptionsSchema::KEY,[]);
        $schema = OptionsSchema::fields();
        ?>
        <div class="wrap jaam-panel" dir="rtl">
            <h1><?php echo Icons::get('brand',42); ?> داشبورد جم استور</h1>
            <div class="j-layout">
                <nav aria-label="تنظیمات جم استور">
                    <?php foreach (OptionsSchema::TABS as $key=>$label) : ?>
                        <a href="#<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></a>
                    <?php endforeach; ?>
                </nav>
                <div>
                <?php foreach (OptionsSchema::TABS as $key=>$label) : ?>
                    <section data-tab="<?php echo esc_attr($key); ?>" hidden>
                        <h2><?php echo esc_html($label); ?></h2>
                        <?php if ($key === 'tools') : ?>
                            <div class="j-tools">
                                <button type="button" class="button" data-tool="export">دانلود پشتیبان JSON</button>
                                <label class="button">درون‌ریزی JSON<input type="file" accept=".json" hidden></label>
                                <button type="button" class="button" data-tool="index">پاک‌سازی شمارنده‌ها و بازسازی ایندکس فارسی</button>
                            </div>
                            <?php Permalinks::tools(); ?>
                        <?php else : ?>
                            <?php Fields::render($key,$schema[$key],Fields::clean($schema[$key],$saved[$key] ?? [])); ?>
                            <div class="j-bar">
                                <button type="button" data-tool="save">ذخیره تغییرات</button>
                                <button type="button" data-tool="reset">بازنشانی این بخش</button>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
                </div>
            </div>
            <div role="status" class="j-status" hidden></div>
        </div>
        <?php
    }
}
