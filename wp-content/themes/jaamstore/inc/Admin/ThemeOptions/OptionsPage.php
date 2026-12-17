<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Admin\Fields;
use JaamStore\Setup\Permalinks;
use JaamStore\UI\Icons;

/** Register the settings dashboard and its screen-specific assets. */
final class OptionsPage {
    /** Register the hooks and filters for this service. */
    public static function register(): void {
        add_action(
            'admin_menu',
            static function () {
                $icon = 'data:image/svg+xml;base64,' . base64_encode( Icons::get( 'brand' ) );
                add_menu_page( __( 'داشبورد جم استور', 'jaamstore' ), __( 'جم استور', 'jaamstore' ), 'manage_options', 'jaamstore', array( self::class, 'render' ), $icon, 58 );
            }
        );
        add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
        AjaxHandlers::register();
    }

    /** Load editor dependencies only on supported admin screens. */
    public static function assets( string $hook ): void {
        $screen = get_current_screen();
        $panel  = $hook === 'toplevel_page_jaamstore';
        if ( ! $panel && ! ( $screen->base === 'post' && in_array( $screen->post_type, array( 'product', 'post', 'page' ), true ) )
            && $screen->taxonomy !== 'product_cat' ) {
            return;
        }
        $product = $screen->post_type === 'product' && $screen->base === 'post';
        $media   = $panel || $screen->taxonomy === 'product_cat' || $screen->post_type === 'page';
        $deps    = array( 'jquery-ui-sortable', 'wp-i18n' );
        if ( $media ) {
            wp_enqueue_media();
        }
        if ( $panel || $product ) {
            wp_enqueue_style( 'wp-color-picker' );
            $deps[] = 'wp-color-picker';
        }
        wp_enqueue_style( 'jaam-fonts', get_theme_file_uri( 'assets/css/fonts.css' ), array(), '1.0.0' );
        wp_enqueue_style( 'jaam-panel', get_theme_file_uri( 'assets/css/admin-panel.css' ), array( 'jaam-fonts' ), filemtime( get_theme_file_path( 'assets/css/admin-panel.css' ) ) );
        wp_enqueue_script( 'jaam-panel', get_theme_file_uri( 'assets/js/admin-panel.js' ), $deps, filemtime( get_theme_file_path( 'assets/js/admin-panel.js' ) ), true );
        wp_set_script_translations( 'jaam-panel', 'jaamstore', get_template_directory() . '/languages' );
        $groups = $product ? jaam_settings( 'shop' )['groups'] : array();
        wp_localize_script(
            'jaam-panel',
            'JaamAdmin',
            array(
                'nonce'    => wp_create_nonce( 'jaam_admin' ),
                'icons'    => ( $panel || $screen->post_type === 'page' ) ? Icons::all_choices() : array(),
                'images'   => $media ? StudioPresets::all() : array(),
                'revision' => $panel ? AjaxHandlers::revision() : '',
                'maxBytes' => AjaxHandlers::MAX_BYTES,
                'colors'   => $product ? OptionsSchema::colors() : array(),
                'groups'   => array_column( $groups, 'title' ),
            )
        );
    }

    /** Render the settings dashboard. */
    public static function render(): void {
        $schema = OptionsSchema::fields();
        ?>
        <div class="wrap jaam-panel" dir="rtl">
            <h1><?php echo Icons::get( 'brand', 42 ); ?> <?php esc_html_e( 'داشبورد جم استور', 'jaamstore' ); ?></h1>
            <div class="j-layout">
                <nav aria-label="<?php esc_attr_e( 'تنظیمات جم استور', 'jaamstore' ); ?>">
                    <?php foreach ( OptionsSchema::tabs() as $key => $label ) : ?>
                        <a href="#<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></a>
                    <?php endforeach; ?>
                </nav>
                <div>
                <?php foreach ( OptionsSchema::tabs() as $key => $label ) : ?>
                    <section data-tab="<?php echo esc_attr( $key ); ?>" hidden>
                        <h2><?php echo esc_html( $label ); ?></h2>
                        <?php if ( $key === 'tools' ) : ?>
                            <div class="j-tools">
                                <button type="button" class="button" data-tool="export"><?php esc_html_e( 'دانلود پشتیبان JSON', 'jaamstore' ); ?></button>
                                <label class="button"><?php esc_html_e( 'درون‌ریزی JSON', 'jaamstore' ); ?><input type="file" accept=".json" hidden></label>
                                <button type="button" class="button" data-tool="index"><?php esc_html_e( 'پاک‌سازی شمارنده‌ها و بازسازی ایندکس فارسی', 'jaamstore' ); ?></button>
                            </div>
                            <?php Permalinks::tools(); ?>
                        <?php else : ?>
                            <?php Fields::render( $key, $schema[ $key ], jaam_settings( $key ) ); ?>
                            <div class="j-bar">
                                <button type="button" data-tool="save"><?php esc_html_e( 'ذخیره تغییرات', 'jaamstore' ); ?></button>
                                <button type="button" data-tool="reset"><?php esc_html_e( 'بازنشانی این بخش', 'jaamstore' ); ?></button>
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
