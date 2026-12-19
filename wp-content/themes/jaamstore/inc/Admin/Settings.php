<?php
namespace JaamStore\Admin;

use InvalidArgumentException;

/** Validate the complete backup before writing any of the six independent options. */
final class Settings
{
    public static function tabs(): array
    {
        return array_values(array_diff(array_keys(Schema::TABS), ['tools']));
    }

    public static function revision(string $tab): string
    {
        return hash('sha256', serialize(get_option('jaam_' . $tab, null)));
    }

    public static function backup(): array
    {
        $settings = [];
        foreach (self::tabs() as $tab) {
            $stored = get_option('jaam_' . $tab, []);
            $values = (is_array($stored) ? $stored : []) + Schema::defaults($tab);
            $settings[$tab] = self::prepare($tab, $values);
        }
        return ['format' => 'jaamstore', 'version' => 2, 'created' => gmdate('c'), 'settings' => $settings];
    }

    public static function decode(array $file): array
    {
        $complete = false;
        if (isset($file['format']) || isset($file['settings'])) {
            if (
                ($file['format'] ?? '') !== 'jaamstore' ||
                !in_array($file['version'] ?? null, [1,2], true) ||
                !is_array($file['settings'] ?? null)
            ) {
                throw new InvalidArgumentException('نسخه یا ساختار فایل پشتیبان پشتیبانی نمی‌شود.');
            }
            $complete = $file['version'] === 2;
            $file = $file['settings'];
        }
        if ($complete && is_array($file['shop'] ?? null)) {
            $file['shop'] += ['per_page'=>24,'facets'=>[]];
            foreach ((array)($file['home']['decisions'] ?? []) as $i=>$row) {
                if (is_array($row)) $file['home']['decisions'][$i] += ['pair'=>''];
            }
        }
        $all = [];
        foreach (self::tabs() as $tab) {
            if (
                empty($file[$tab]) ||
                !is_array($file[$tab]) ||
                array_diff_key($complete ? Schema::fields($tab) : Schema::defaults($tab), $file[$tab])
            ) {
                throw new InvalidArgumentException('بخش ناقص: ' . Schema::TABS[$tab]);
            }
            if ($complete) self::requireFields(Schema::fields($tab), $file[$tab]);
            $all[$tab] = self::prepare($tab, $file[$tab]);
        }
        return $all;
    }

    private static function requireFields(array $fields, array $data): void
    {
        if (array_diff_key($fields, $data)) throw new InvalidArgumentException('فیلد یا ردیف ناقص در نسخهٔ پشتیبان.');
        foreach ($fields as $key => $field) {
            if (!is_array($field) || !is_array($data[$key])) continue;
            if ($field[1] === 'group') self::requireFields($field[2], $data[$key]);
            if ($field[1] === 'rows') {
                foreach ($data[$key] as $row) if (is_array($row)) self::requireFields($field[2], $row);
            }
        }
    }

    private static function validate(array $fields, array $data): void
    {
        if (array_diff_key($data, $fields)) {
            throw new InvalidArgumentException('فیلد ناشناخته در تنظیمات.');
        }
        foreach ($data as $key => $value) {
            $field = $fields[$key];
            [$label, $type] = is_array($field) ? $field : [$field, 'text'];
            $valid = match ($type) {
                'rows' => is_array($value) && array_is_list($value),
                'group' => is_array($value) && !array_is_list($value),
                'select' => is_string($value) && array_key_exists($value, $field[2]),
                'check' => in_array($value, [true, false, 0, 1, '0', '1', ''], true),
                'email' => is_string($value) && ($value === '' || is_email($value)),
                'number', 'product', 'category', 'product_cat', 'page' => is_scalar($value) &&
                    ($value === '' || ctype_digit(\JaamStore\Catalog\Normalizer::digits($value))),
                'color' => is_string($value) && ($value === '' || sanitize_hex_color($value)),
                'image', 'url' => is_string($value) &&
                    ($value === '' || esc_url_raw($value, ['https', 'http']) !== ''),
                default => is_string($value),
            };
            if (!$valid) {
                throw new InvalidArgumentException('مقدار نامعتبر: ' . $label);
            }
            if ($type === 'group') {
                self::validate($field[2], $value);
            }
            if ($type === 'rows') {
                foreach ($value as $item) {
                    if (!is_array($item) || !$item) {
                        throw new InvalidArgumentException('ردیف نامعتبر: ' . $label);
                    }
                    self::validate($field[2], $item);
                }
            }
        }
    }

    public static function prepare(string $tab, array $data): array
    {
        if ($tab === 'shop') $data += ['per_page'=>24];
        $fields = Schema::fields($tab);
        self::validate($fields, $data);
        $clean = Schema::clean($fields, $data);
        if ($tab === 'home') {
            $keys = array_column($clean['sections'], 'key');
            if (count($keys) !== count(Schema::SECTIONS) || array_diff(array_keys(Schema::SECTIONS), $keys)) {
                throw new InvalidArgumentException('هر هشت بخش صفحهٔ اصلی باید دقیقاً یک‌بار تعریف شوند.');
            }
            foreach (['first', 'second', 'journal'] as $group) {
                if ($clean[$group]['count'] < 1 || $clean[$group]['count'] > 100) {
                    throw new InvalidArgumentException('تعداد نمایش باید بین ۱ تا ۱۰۰ باشد.');
                }
            }
        }
        if ($tab === 'shop' && ($clean['per_page'] < 1 || $clean['per_page'] > 100)) throw new InvalidArgumentException('تعداد محصولات باید بین ۱ و ۱۰۰ باشد.');
        if ($tab === 'shop' && ($clean['limit'] < 1 || $clean['limit'] > 250)) {
            throw new InvalidArgumentException('تعداد ردیف قیمت روز باید بین ۱ تا ۲۵۰ باشد.');
        }
        return $clean;
    }

    public static function store(array $changes): void
    {
        $previous = [];
        foreach ($changes as $tab => $values) {
            $key = 'jaam_' . $tab;
            $previous[$key] = get_option($key, null);
            if ($values === null) {
                delete_option($key);
            } else {
                update_option($key, $values, false);
            }
            if (get_option($key, null) !== $values) {
                foreach ($previous as $name => $old) {
                    if ($old === null) {
                        delete_option($name);
                    } else {
                        update_option($name, $old, false);
                    }
                }
                throw new InvalidArgumentException('ذخیره کامل نشد؛ تنظیمات قبلی را بررسی کنید.');
            }
        }
    }
}
