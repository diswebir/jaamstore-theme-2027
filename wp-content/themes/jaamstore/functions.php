<?php
declare(strict_types=1);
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

/**
 * @return array<string,mixed>
 */
function jaam_settings(string $section): array {
    static $sections = [];
    $generation = did_action('update_option_jaamstore_options') + did_action('add_option_jaamstore_options')
        + did_action('delete_option_jaamstore_options') + did_action('deleted_post') + did_action('deleted_term');
    $key = get_current_blog_id().':'.$generation.':'.$section;
    if (isset($sections[$key])) { return $sections[$key]; }
    $schema = JaamStore\Admin\ThemeOptions\OptionsSchema::fields();
    $options = get_option(JaamStore\Admin\ThemeOptions\OptionsSchema::KEY, []);
    $raw = is_array($options[$section] ?? null) ? $options[$section] : [];
    return $sections[$key] = JaamStore\Admin\Fields::clean($schema[$section] ?? [], $raw);
}
