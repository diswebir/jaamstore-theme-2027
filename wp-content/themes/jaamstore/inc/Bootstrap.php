<?php
declare(strict_types=1);
namespace JaamStore;
final class Bootstrap
{
    private static array $cache = [];

    public static function reset(): void
    {
        self::$cache = [];
        Setup\Permalinks::reset();
    }

    public static function boot(): void
    {
        foreach (['added_option','updated_option','deleted_option'] as $hook) {
            add_action($hook, static function (string $key): void {
                if (str_starts_with($key, 'jaam_') || str_starts_with($key, 'woocommerce_') || $key === 'page_for_posts') self::reset();
            });
        }
        add_action('clean_post_cache', static function (int $id, $post = null): void {
            if ($post instanceof \WP_Post && $post->post_type === 'page') self::reset();
        }, 10, 2);
        add_action('switch_blog', [self::class,'reset']);
        add_action('template_redirect', [Setup\Permalinks::class, 'redirect'], 1);
        Setup\ClassicMode::boot();
        Setup\ThemeSetup::boot();
        UI\Breadcrumbs::boot();
        UI\Preview::boot();
        Catalog\ProductAdapter::boot();
        Catalog\Presentation::boot();
        Catalog\ProductImage::boot();
        Catalog\CollectionQuery::boot();
        Store\Session::boot();
        Store\Rest::boot();
        Navigation\MegaMenuResolver::boot();
        Seo\Seo::boot();
        // Statuses must register on the front too — the tracing page reads them.
        Admin\MetaBoxes\OrderAdminColumns::boot();
        add_action('jaam_retire_logo', static function (int $id): void {
            if (get_post_meta($id, '_jaam_owned_logo', true) &&
                (int) attachment_url_to_postid(self::settings('identity')['logo'] ?? '') !== $id) {
                wp_delete_attachment($id, true);
            }
        });
        if (is_admin()) {
            Admin\Panel::boot();
            Admin\LogoUpload::boot();
            Admin\MetaBoxes::boot();
        }
    }
    public static function settings(string $tab): array
    {
        if (isset(self::$cache[$tab])) return self::$cache[$tab];
        $stored = get_option('jaam_' . $tab, []);
        $values = (is_array($stored) ? $stored : []) + Admin\Schema::defaults($tab);
        if ($tab === 'shop') $values += ['per_page'=>24,'facets'=>[]];
        return self::$cache[$tab] = !is_admin() && in_array($tab, ['header','home'], true)
            ? Setup\Permalinks::links($values) : $values;
    }
}
