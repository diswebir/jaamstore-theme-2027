<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

/** Resolve approved theme images and media library attachments. */
final class StudioPresets {
    /**
     * @return array<string,string>
     */
    public static function all(): array {
        static $items = [];
        if (!$items) {
            foreach (['store','fallbacks'] as $dir) {
                foreach (glob(get_template_directory()."/assets/images/$dir/*") ?: [] as $file) {
                    if (!in_array(pathinfo($file,PATHINFO_EXTENSION),["webp","png","jpg"],true)) { continue; }
                    $key = $dir.'/'.basename($file);
                    $items[$key] = get_theme_file_uri('assets/images/'.$key);
                }
            }
        }
        return $items;
    }

    public static function url(string $key): string {
        if (ctype_digit($key) && get_post_type((int)$key) === 'attachment' && str_starts_with((string)get_post_mime_type((int)$key),'image/')) {
            return (string)wp_get_attachment_url((int)$key);
        }
        return self::all()[$key] ?? '';
    }
}
