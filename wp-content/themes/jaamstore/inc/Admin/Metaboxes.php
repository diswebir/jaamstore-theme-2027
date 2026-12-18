<?php
declare(strict_types=1);

namespace JaamStore\Admin;

use JaamStore\Admin\Metabox\Article;
use JaamStore\Admin\Metabox\Category;
use JaamStore\Admin\Metabox\Product;
use JaamStore\Admin\Metabox\Service;

/**
 * Classic metabox registration (phase 2 steps 2/3). Presentation
 * only: forms render here, jaamstore-core owns registry/storage.
 * Registered through Bootstrap's core-dependent gate, so without
 * core no half-working metabox appears (degrade, README §6).
 * Zero Gutenberg: add_meta_box + term form fields only.
 */
final class Metaboxes
{
    public static function register(): void
    {
        add_action('add_meta_boxes', [self::class, 'addBoxes']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_filter('script_loader_tag', [Panel::class, 'moduleTag'], 10, 2);
        add_action('product_cat_add_form_fields', [self::class, 'renderTermAdd']);
        add_action('product_cat_edit_form_fields', [self::class, 'renderTermEdit']);
        // Single-price second confirm (fix round 2): core reads
        // jaam_price_second_confirm + jaam_price_change_reason from
        // POST on every price surface; without fields the 10-20%
        // seller band was a dead end. Transient fields, never meta.
        add_action('woocommerce_product_options_pricing', [self::class, 'renderPriceConfirm']);
        add_action('woocommerce_product_after_variable_attributes', [self::class, 'renderVariationPriceConfirm'], 10, 3);
        add_action('woocommerce_product_quick_edit_end', [self::class, 'renderPriceConfirm']);
        add_action('woocommerce_product_bulk_edit_end', [self::class, 'renderPriceConfirm']);
    }

    /** Post types that render a JaamStore classic metabox. */
    public const POST_TYPES = ['product', 'post', 'page'];

    /**
     * Is this admin screen one of ours (metabox post type or the
     * product_cat term screens)? Conditional enqueue (JS-P2-T07):
     * panel JS/CSS/media must not load on unrelated post types or
     * taxonomies (orders, tags, …). Screen object first, request
     * params as fallback (admin_enqueue_scripts runs before some
     * screens are fully built in tests/CLI).
     */
    public static function isOwnScreen(string $hookSuffix): bool
    {
        if (in_array($hookSuffix, ['post.php', 'post-new.php'], true)) {
            $postType = '';
            if (function_exists('get_current_screen')) {
                $screen = get_current_screen();
                $postType = (string) ($screen->post_type ?? '');
            }
            if ('' === $postType) {
                $postType = self::requestParam('post_type');
            }
            if ('' === $postType && 'post.php' === $hookSuffix) {
                $postId = (int) self::requestParam('post');
                if ($postId > 0 && function_exists('get_post_type')) {
                    $postType = (string) (get_post_type($postId) ?: '');
                }
            }
            if ('' === $postType) {
                // post-new.php without post_type is a plain post in WP.
                $postType = 'post-new.php' === $hookSuffix ? 'post' : '';
            }
            return in_array($postType, self::POST_TYPES, true);
        }
        if (in_array($hookSuffix, ['edit-tags.php', 'term.php'], true)) {
            $taxonomy = '';
            if (function_exists('get_current_screen')) {
                $screen = get_current_screen();
                $taxonomy = (string) ($screen->taxonomy ?? '');
            }
            if ('' === $taxonomy) {
                $taxonomy = self::requestParam('taxonomy');
            }
            return 'product_cat' === $taxonomy;
        }
        return false;
    }

    private static function requestParam(string $key): string
    {
        $raw = $_GET[$key] ?? $_POST[$key] ?? '';
        if (!is_scalar($raw)) {
            return '';
        }
        $value = function_exists('wp_unslash') ? wp_unslash((string) $raw) : (string) $raw;
        return function_exists('sanitize_key') ? sanitize_key($value) : $value;
    }

    /**
     * Second-confirm fields for guarded single-price changes
     * (product pricing / quick edit / bulk edit surfaces).
     */
    public static function renderPriceConfirm(): void
    {
        echo self::priceConfirmHtml('jaam_price_second_confirm', 'jaam_price_change_reason');
    }

    /**
     * Per-variation second confirm (fix round 3): each
     * variation row names its own pair
     * jaam_price_second_confirm_variation[<id>] so confirms and
     * reasons are per-variation, not last-pair-wins. New
     * (unsaved) variations key by new_<loop>, matching core
     * PricingHooks::variationConfirmSource.
     *
     * @param mixed $loop
     * @param mixed $variationData
     * @param mixed $variation WP_Post of the variation
     */
    public static function renderVariationPriceConfirm($loop = 0, $variationData = null, $variation = null): void
    {
        $variationId = is_object($variation) && isset($variation->ID)
            ? (int) $variation->ID : 0;
        $key = $variationId > 0 ? (string) $variationId : 'new_' . (int) $loop;
        $fa = static fn (int $n): string => strtr((string) $n, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
        echo self::priceConfirmHtml(
            'jaam_price_second_confirm_variation[' . $key . ']',
            'jaam_price_change_reason_variation[' . $key . ']',
            ' متغیر ' . $fa((int) $loop + 1)
        );
    }

    private static function priceConfirmHtml(string $confirmName, string $reasonName, string $suffix = ''): string
    {
        return '<div class="jaam-price-confirm">'
            . '<p class="jaam-hint">اگر فروشنده هستید و تغییر قیمت بین ۱۰ تا ۲۰ درصد است، '
            . 'تأیید دوم و دلیل تغییر لازم است؛ تغییر بیشتر از سقف فقط با مدیر کل ممکن است.</p>'
            . '<label class="jaam-check"><input type="checkbox"'
            . ' name="' . esc_attr($confirmName) . '" value="1">'
            . ' تغییر قیمت' . esc_html($suffix) . ' را دوباره بررسی و تأیید می‌کنم</label>'
            . '<label>دلیل تغییر قیمت' . esc_html($suffix)
            . '<input type="text" name="' . esc_attr($reasonName) . '" maxlength="200">'
            . '</label></div>';
    }

    /**
     * admin-metabox.js carries the metabox row behaviour
     * (data-jaam-move/remove/add, media picker, error focus, dirty
     * warning); load it + wp.media only on our own classic edit
     * screens (JS-P2-T32/T35/T47). The admin CSS bundle for these
     * screens is enqueued by Setup\Enqueue::admin() using the same
     * isOwnScreen() gate.
     */
    public static function enqueue(string $hookSuffix): void
    {
        if (!self::isOwnScreen($hookSuffix)) {
            return;
        }
        // Media stack only for users who can actually use the
        // picker (fix round 5, seo-perf \u00a72: metabox media was
        // enqueued on every own screen with no capability gate,
        // so a price/order-only seller opening a product paid
        // the full wp.media stack). upload_files is the cap the
        // media modal itself requires; manage_options covers
        // admins whose role sync has not run.
        $canUseMedia = !function_exists('current_user_can')
            || current_user_can('upload_files')
            || current_user_can('manage_options');
        if ($canUseMedia && function_exists('wp_enqueue_media')) {
            wp_enqueue_media(); // wp.media picker for image fields
        }
        $themeUri = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
        $themeDir = function_exists('get_template_directory') ? get_template_directory() : '';
        // Split entry (fix round 2 JS budget): metabox screens no
        // longer download the panel entry; version covers shared.
        $version = '1.0.0';
        foreach (['admin-metabox.js', 'admin-shared.js'] as $file) {
            $path = $themeDir . '/assets/js/' . $file;
            if (is_readable($path)) {
                $version = (string) max((int) $version, (int) filemtime($path));
            }
        }
        wp_enqueue_script(
            'jaamstore-admin-metabox',
            $themeUri . '/assets/js/admin-metabox.js',
            [],
            $version,
            true
        );
    }

    public static function addBoxes(): void
    {
        add_meta_box(
            'jaamstore-product',
            __('تنظیمات نمایشی و مشخصات جم استور', 'jaamstore'),
            [self::class, 'renderProduct'],
            'product',
            'normal',
            'default'
        );
        add_meta_box(
            'jaamstore-article',
            __('تنظیمات مقاله جم استور', 'jaamstore'),
            [self::class, 'renderArticle'],
            'post',
            'side',
            'default'
        );
        add_meta_box(
            'jaamstore-service',
            __('تنظیمات برگه خدماتی جم استور', 'jaamstore'),
            [self::class, 'renderService'],
            'page',
            'normal',
            'default'
        );
    }

    public static function renderProduct(object $post): void
    {
        [$values, $warnings] = self::postValues((int) $post->ID, 'product');
        // Governing manual brand (JS-P3-T06): live product_brand
        // terms for the select; legacy _jaam_brand_key read-only
        // for the warning (never rendered as an input again).
        $values['_brand_term_options'] = [];
        if (function_exists('get_terms')) {
            $terms = get_terms(['taxonomy' => 'product_brand',
                'hide_empty' => false]);
            if (is_array($terms)) {
                foreach ($terms as $term) {
                    if (is_object($term) && isset($term->term_id)) {
                        $values['_brand_term_options'][(int) $term->term_id] =
                            (string) ($term->name ?? $term->slug ?? '');
                    }
                }
            }
        }
        $values['_jaam_brand_key'] = function_exists('get_post_meta')
            ? (string) get_post_meta((int) $post->ID, '_jaam_brand_key', true) : '';
        $result = self::takeResult((int) $post->ID);
        echo Product::render($values, $result['errors'], array_merge($warnings, $result['warnings'])); // phpcs:ignore -- escaped in renderer
    }

    public static function renderArticle(object $post): void
    {
        [$values, $warnings] = self::postValues((int) $post->ID, 'post');
        $result = self::takeResult((int) $post->ID);
        $content = (string) ($post->post_content ?? '');
        echo Article::render($values, [
            'title' => (string) ($post->post_title ?? ''),
            'heading_count' => (int) preg_match_all('/<h2\b/i', $content),
            'other_featured_title' => self::otherFeaturedTitle((int) $post->ID),
        ], $result['errors'], array_merge($warnings, $result['warnings'])); // phpcs:ignore -- escaped in renderer
    }

    public static function renderService(object $post): void
    {
        [$values, $warnings] = self::postValues((int) $post->ID, 'page');
        $result = self::takeResult((int) $post->ID);
        $template = function_exists('get_page_template_slug')
            ? (string) get_page_template_slug((int) $post->ID) : '';
        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        echo Service::render($template, $values, $isAdmin,
            $result['errors'], array_merge($warnings, $result['warnings']),
            (string) ($post->post_content ?? '')); // phpcs:ignore -- escaped in renderer
    }

    public static function renderTermAdd(): void
    {
        echo Category::render([]); // phpcs:ignore -- escaped in renderer
    }

    public static function renderTermEdit(object $term): void
    {
        $values = [];
        $warnings = [];
        foreach (self::coreKeys('term') as $key) {
            $decoded = \JaamStoreCore\Meta\MetaSaver::readTerm((int) $term->term_id, $key);
            $values[$key] = $decoded['value'];
            $warnings = array_merge($warnings, $decoded['warnings']);
        }
        $result = self::takeResult((int) $term->term_id, 'term');
        echo '<tr class="form-field"><th scope="row">'
            . esc_html__('تنظیمات گوی جم استور', 'jaamstore') . '</th><td>'
            . Category::render($values, $result['errors'],
                array_merge($warnings, $result['warnings']))
            . '</td></tr>'; // phpcs:ignore -- escaped in renderer
    }

    /** @return array{0:array<string,mixed>,1:string[]} */
    private static function postValues(int $postId, string $context): array
    {
        $values = [];
        $warnings = [];
        foreach (self::coreKeys($context) as $key) {
            $decoded = \JaamStoreCore\Meta\MetaSaver::readPost($postId, $key);
            $values[$key] = $decoded['value'];
            $warnings = array_merge($warnings, $decoded['warnings']);
        }
        return [$values, $warnings];
    }

    /** @return string[] */
    private static function coreKeys(string $context): array
    {
        return class_exists('\\JaamStoreCore\\Meta\\MetaRegistry')
            ? \JaamStoreCore\Meta\MetaRegistry::keysFor($context) : [];
    }

    private static function takeResult(int $objectId, string $type = 'post'): array
    {
        return class_exists('\\JaamStoreCore\\Meta\\MetaService')
            ? \JaamStoreCore\Meta\MetaService::takeResult($objectId, $type)
            : ['errors' => [], 'warnings' => []];
    }

    /** Title of another featured article, for the mutual warning. */
    private static function otherFeaturedTitle(int $postId): string
    {
        if (!function_exists('get_posts')) {
            return '';
        }
        $posts = get_posts([
            'post_type' => 'post',
            'posts_per_page' => 2,
            'post__not_in' => [$postId],
            'meta_key' => '_jaam_is_featured_post', // phpcs:ignore -- registry key
            'meta_value' => '1',
            'fields' => 'ids',
        ]);
        if (!is_array($posts) || [] === $posts) {
            return '';
        }
        return function_exists('get_the_title')
            ? (string) get_the_title((int) $posts[0]) : '';
    }
}
