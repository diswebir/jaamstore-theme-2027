<?php
namespace JaamStore;
final class Bootstrap
{
    static function boot()
    {
        Setup\ClassicMode::boot();
        Setup\ThemeSetup::boot();
        Catalog\ProductAdapter::boot();
        Catalog\CollectionQuery::boot();
        if (is_admin()) {
            Admin\Panel::boot();
            Admin\LogoUpload::boot();
            Admin\MetaBoxes::boot();
        }
    }
    static function settings($tab)
    {
        return get_option('jaam_' . $tab, []) + Admin\Schema::defaults($tab);
    }
}
