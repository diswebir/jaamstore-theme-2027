<?php
defined('ABSPATH') || exit();
spl_autoload_register(static function ($class) {
    if (str_starts_with($class, 'JaamStore\\')) {
        $file = __DIR__ . '/inc/' . str_replace('\\', '/', substr($class, 10)) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});
JaamStore\Bootstrap::boot();

function jaam_page_url(string $role): string
{
    return JaamStore\Setup\Permalinks::url($role);
}
