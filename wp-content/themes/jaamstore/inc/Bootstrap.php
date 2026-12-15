<?php
namespace JaamStore;
final class Bootstrap
{
    static function boot()
    {
        add_action('template_redirect', [Setup\Permalinks::class, 'redirect'], 1);
        Setup\ClassicMode::boot();
        Setup\ThemeSetup::boot();
        UI\Breadcrumbs::boot();
        UI\Preview::boot();
        Catalog\ProductAdapter::boot();
        Catalog\Presentation::boot();
        Catalog\ProductImage::boot();
        Catalog\CollectionQuery::boot();
        if (is_admin()) {
            Admin\Panel::boot();
            Admin\LogoUpload::boot();
            Admin\MetaBoxes::boot();
        }
    }
    static function settings($tab)
    {
        $stored = get_option('jaam_' . $tab, []);
        $values = (is_array($stored) ? $stored : []) + Admin\Schema::defaults($tab);
        return !is_admin() && in_array($tab, ['header','home'], true)
            ? Setup\Permalinks::links($values) : $values;
    }
}
