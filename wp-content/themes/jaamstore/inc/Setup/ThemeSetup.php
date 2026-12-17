<?php
declare(strict_types=1);

namespace JaamStore\Setup;

/**
 * Theme supports, classic menu locations and image sizes (step 1 §3.3),
 * plus the explicit wp_head cleanup list (JS-P1-T12).
 *
 * Deliberately NOT declared (each would invite block infrastructure in):
 * block-templates, block-template-parts, block editor-styles,
 * wp-block-styles, responsive-embeds, customize-selective-refresh-widgets,
 * and the WooCommerce product-gallery zoom/lightbox/slider supports
 * (the product gallery is the theme's own render; 00/02 §4).
 */
final class ThemeSetup
{
    /** Classic menu locations: slug => admin label. */
    public const MENUS = [
        'desktop_bar'      => 'نوار منوی هدر',
        'footer_quick'     => 'دسترسی سریع فوتر',
        'footer_service'   => 'خدمات مشتریان فوتر',
        'mobile_shortcuts' => 'میانبرهای دراور موبایل',
    ];

    /**
     * Image sizes: name => [width, height, crop]. Product card keeps
     * the product's own proportions (no destructive crop); article
     * sizes crop to the §3.3 16:9 ratio so cards/covers never render
     * off-ratio (fix round 1, wp-woo #6b).
     */
    public const IMAGE_SIZES = [
        'jaam-product-card'  => [300, 300, false],
        'jaam-article-card'  => [460, 260, true],
        'jaam-article-cover' => [820, 461, true],
        // Fallback-image derivatives (01/02 §8 delivery contract);
        // originals are never served directly.
        'jaam-fallback-320'  => [320, 0, false],
        'jaam-fallback-640'  => [640, 0, false],
        'jaam-fallback-960'  => [960, 0, false],
    ];

    /**
     * Classic widget area (Zero-Gutenberg matrix row 3). The plan's
     * sidebars are template-part sidebars (phase 7), not widget
     * areas, but the matrix promises a working classic
     * «نمایش ← ابزارک‌ها» screen — and with zero registered
     * sidebars widgets.php wp_die()s with a 500 (fix round 3,
     * WP-woo #1, proven live). One real widget area is registered
     * and rendered below the main content on the front shells
     * (index/woo-classic directly, shop/single through the
     * woocommerce_sidebar hook + sidebar-shop.php), so a widget
     * the operator assigns is visible on the site (fix round 4,
     * merchant M1: it previously rendered nowhere). No phase 4/5/7
     * plan document assigns this area a designed placement; phase
     * 7 template-part sidebars may relocate it.
     */
    public const SIDEBAR_ID = 'jaamstore-widgets';

    public static function register(): void
    {
        add_action('after_setup_theme', [self::class, 'setup']);
        add_action('widgets_init', [self::class, 'register_sidebar']);
        add_filter('document_title_separator', [self::class, 'title_separator']);
        add_action('init', [self::class, 'cleanup_head']);
    }

    public static function register_sidebar(): void
    {
        register_sidebar([
            'id' => self::SIDEBAR_ID,
            'name' => __('ناحیه ابزارک جم استور', 'jaamstore'),
            'description' => __('ابزارک‌های این ناحیه پایین محتوای اصلی صفحه‌های سایت نمایش داده می‌شوند.', 'jaamstore'),
            'before_widget' => '<section id="%1$s" class="widget %2$s">',
            'after_widget' => '</section>',
            'before_title' => '<h2 class="widget-title">',
            'after_title' => '</h2>',
        ]);
    }

    public static function setup(): void
    {
        load_theme_textdomain('jaamstore', get_template_directory() . '/languages');

        add_theme_support('title-tag');
        add_theme_support('post-thumbnails');
        add_theme_support('html5', [
            'search-form',
            'comment-form',
            'comment-list',
            'gallery',
            'caption',
            'style',
            'script',
        ]);
        // No custom-logo theme support (fix round 1, merchant D5):
        // the panel logo field is the sole logo source, so the
        // Customizer cannot become a second, unsanitized SVG path.
        // Core's SvgUploadGate also removes the custom_logo control.
        // Theme settings live in the classic JaamStore panel (phase 2).
        // Declared so the theme's woocommerce/ overrides are recognised.
        // Gallery supports are intentionally absent (see class docblock).
        add_theme_support('woocommerce');

        register_nav_menus(
            array_map(
                static fn (string $label): string => __($label, 'jaamstore'),
                self::MENUS
            )
        );

        foreach (self::IMAGE_SIZES as $name => [$width, $height, $crop]) {
            add_image_size($name, $width, $height, $crop);
        }
    }

    /** Title pattern is "%s | <site name>"; the name is dynamic. */
    public static function title_separator(string $separator): string
    {
        return '|';
    }

    /**
     * JS-P1-T12 explicit removal list only: emoji script/styles, oEmbed
     * discovery links and the generator tag. RSS feed links and the
     * canonical link are required capabilities and stay untouched.
     */
    public static function cleanup_head(): void
    {
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('admin_print_scripts', 'print_emoji_detection_script');
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('admin_print_styles', 'print_emoji_styles');
        remove_filter('the_content_feed', 'wp_staticize_emoji');
        remove_filter('comment_text_rss', 'wp_staticize_emoji');
        remove_filter('wp_mail', 'wp_staticize_emoji_for_email');

        remove_action('wp_head', 'wp_oembed_add_discovery_links');
        remove_action('wp_head', 'wp_oembed_add_host_js');

        remove_action('wp_head', 'wp_generator');
    }
}
