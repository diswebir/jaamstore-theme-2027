<?php
defined('ABSPATH') || exit;

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'JaamStore\\')) {
        return;
    }
    $file = __DIR__ . '/inc/' . str_replace('\\', '/', substr($class, 10)) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

function jaam_page_url(string $key): string {
    $id = JaamStore\Setup\Permalinks::find($key);
    return $id && get_post_status($id) === 'publish' ? (string) get_permalink($id) : '';
}

JaamStore\Bootstrap::boot();

function jaam_settings(string $section): array {
    $options = get_option(JaamStore\Admin\ThemeOptions\OptionsSchema::KEY, []);
    if (isset($options[$section])) {
        return $options[$section];
    }
    static $schema;
    $schema ??= JaamStore\Admin\ThemeOptions\OptionsSchema::fields();
    return JaamStore\Admin\Fields::clean($schema[$section] ?? []);
}
