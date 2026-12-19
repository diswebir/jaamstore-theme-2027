<?php
declare(strict_types=1);

namespace JaamStore\Admin;

/**
 * Schema-driven field rendering for the classic panel (phase 2 step 1,
 * §5–§6). Every field comes from OptionsSchema via CoreOptions — this
 * class hard-codes no field, label or default (C1); it only knows how
 * to present each schema TYPE. All output is escaped; values are data,
 * never markup. Sensitive fields (schema capability the user lacks)
 * render read-only here and are ignored server-side in core (§7.1
 * field-level capability) — hiding is never the only guard.
 *
 * Accessibility contract (audit UX §4): a real <label for> only ever
 * points at a labelable control; radio/repeater/image groups are
 * <fieldset>+<legend>; aria-describedby references only elements that
 * exist (hint when present, error slot always); read-only text stays
 * in the Tab order (readonly, not disabled).
 */
final class FieldRenderer
{
    /**
     * Studio gallery presets (T62): 23 store images + 10
     * fallbacks, stated honestly — 22 store originals ship in
     * the theme tree; the 23rd (studio, refrence/public/store/
     * studio.webp) ships only as derivatives, so its 640px
     * derivative is the selectable preset, like the 10 fallback
     * 640px derivatives. Derivatives are build output (release
     * packager injects them; dev clones run npm run setup:dev);
     * when one is absent the gallery renders an honest
     * placeholder instead of a broken thumbnail.
     *
     * @var list<string> paths relative to assets/images/
     */
    public const STUDIO_PRESETS = [
        'store/orange.webp', 'store/air.webp', 'store/max.webp',
        'store/blue.webp', 'store/galaxy.webp', 'store/graphite.webp',
        'store/buds.webp', 'store/a57.webp', 'store/battery.webp',
        'store/cord.webp', 'store/gear.webp', 'store/lilac.webp',
        'store/midnight.webp', 'store/note.webp', 'store/phones.webp',
        'store/plug.webp', 'store/redmi.webp', 'store/sage.webp',
        'store/sky.webp', 'store/speaker.webp', 'store/tower.webp',
        'store/ultra.webp', 'store/studio-640.webp',
        'fallbacks/category-tech-640.webp', 'fallbacks/hero-phones-640.webp',
        'fallbacks/pro-studio-640.webp', 'fallbacks/product-buds-640.webp',
        'fallbacks/product-iphone-640.webp', 'fallbacks/product-laptop-640.webp',
        'fallbacks/product-powerbank-640.webp', 'fallbacks/product-samsung-640.webp',
        'fallbacks/product-watch-640.webp', 'fallbacks/product-xiaomi-640.webp',
    ];

    /** Simple Persian names for studio presets (fix round 4):
     * raw English file names never reach the merchant. */
    public static function presetLabel(string $file): string
    {
        $base = preg_replace('/\.[a-z0-9]+$/i', '', basename($file));
        return [
            'orange' => 'گوشی نارنجی', 'air' => 'گوشی سبک', 'max' => 'گوشی بزرگ',
            'blue' => 'گوشی آبی', 'galaxy' => 'گوشی گلکسی', 'graphite' => 'گوشی گرافیتی',
            'buds' => 'ایربادز', 'a57' => 'گوشی ای ۵۷', 'battery' => 'باتری',
            'cord' => 'کابل شارژ', 'gear' => 'لوازم جانبی', 'lilac' => 'گوشی یاسی',
            'midnight' => 'گوشی مشکی', 'note' => 'گوشی نوت', 'phones' => 'چند گوشی',
            'plug' => 'شارژر دیواری', 'redmi' => 'گوشی ردمی', 'sage' => 'گوشی سبز ملایم',
            'sky' => 'گوشی آبی روشن', 'speaker' => 'اسپیکر', 'tower' => 'کیس کامپیوتر',
            'ultra' => 'گوشی اولترا', 'studio-640' => 'استودیو جم استور',
            'category-tech-640' => 'دسته فناوری',
            'hero-phones-640' => 'گوشی‌های هیرو', 'pro-studio-640' => 'استودیو حرفه‌ای',
            'product-buds-640' => 'ایربادز محصول', 'product-iphone-640' => 'آیفون محصول',
            'product-laptop-640' => 'لپ‌تاپ محصول', 'product-powerbank-640' => 'پاوربانک محصول',
            'product-samsung-640' => 'سامسونگ محصول', 'product-watch-640' => 'ساعت محصول',
            'product-xiaomi-640' => 'شیائومی محصول',
        ][$base] ?? 'تصویر آماده';
    }

    /** Plain-language label (fix round 4): schema jargon gets a
     * simple Persian equivalent at presentation time. */
    public static function plainLabel(string $label): string
    {
        return [
            'نامک ویژگی' => 'ویژگی',
            'فاوآیکون' => 'آیکون کنار عنوان مرورگر',
            'کپسول‌های جستجوی پیشنهادی' => 'پیشنهادهای زیر کادر جستجو',
            'ریل‌های محصولات صفحه اصلی' => 'ردیف‌های محصولات صفحه اصلی',
            'عنوان ریل' => 'عنوان ردیف',
            'ریل اول محصولات' => 'ردیف اول محصولات',
            'ریل دوم محصولات' => 'ردیف دوم محصولات',
            'برچسب پرومو' => 'برچسب کارت ویژه مگامنو',
            'عنوان پرومو' => 'عنوان کارت ویژه مگامنو',
            'زیرعنوان پرومو' => 'زیرعنوان کارت ویژه مگامنو',
            'تصویر پرومو' => 'تصویر کارت ویژه مگامنو',
            'استایل پرومو' => 'ظاهر کارت ویژه مگامنو',
            'لینک پرومو' => 'لینک کارت ویژه مگامنو',
        ][$label] ?? $label;
    }

    /**
     * Render one field wrapper (label/legend, control, hint, error slot).
     *
     * @param array<string,mixed> $field normalised schema field
     * @param mixed $value current value (schema default already applied)
     */
    public static function render(array $field, $value): string
    {
        $key = (string) $field['key'];
        $id = self::fieldId($key);
        $readonly = !empty($field['readonly']) || !self::canEdit($field);
        $search = trim((string) $field['label'] . ' ' . $key . ' ' . (string) ($field['description'] ?? ''));

        // Fields the user's capability cannot touch stay out of the
        // settings-search results too (§5.1).
        $searchHidden = !empty($field['capability']) && !self::canEdit($field);
        $group = in_array((string) $field['type'], ['radio', 'repeater', 'image', 'media'], true);
        $tag = $group ? 'fieldset' : 'div';
        // Group fields (image/repeater/radio): hint+error are
        // described on the fieldset itself (fix round 4) so AT
        // hears them once, not repeated on every inner control.
        $html = '<' . $tag . ' class="jaam-field" data-jaam-field="' . esc_attr($key) . '"'
            . ' data-jaam-search="' . esc_attr($search) . '"'
            . ($group ? self::describedBy($field, $id, $readonly) : '')
            . ($searchHidden ? ' data-jaam-search-hidden="1"' : '') . '>';
        $label = self::plainLabel((string) $field['label']);
        $html .= $group
            ? '<legend>' . esc_html($label) . '</legend>'
            : '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
        $html .= self::control($field, $value, 'fields[' . $key . ']', $id, $readonly);
        $html .= self::hintError($field, $id, $readonly);
        return $html . '</' . $tag . '>';
    }

    /**
     * Hint (when the schema/presentation provides one) + the
     * manager-only note + the always-present error slot JS fills.
     *
     * @param array<string,mixed> $field
     */
    private static function hintError(array $field, string $id, bool $readonly): string
    {
        $html = '';
        if ('' !== (string) ($field['description'] ?? '')) {
            $html .= '<p class="jaam-hint" id="' . esc_attr($id) . '-hint">'
                . esc_html((string) $field['description']) . '</p>';
        }
        if ($readonly && !empty($field['capability'])) {
            $html .= '<p class="jaam-hint" id="' . esc_attr($id) . '-readonly">'
                . 'این فیلد فقط توسط مدیر کل قابل تغییر است.</p>';
        }
        $html .= '<p class="jaam-error" id="' . esc_attr($id) . '-error" hidden></p>';
        return $html;
    }

    /** aria-describedby referencing only ids that are rendered. */
    private static function describedBy(array $field, string $id, bool $readonly): string
    {
        $ids = [];
        if ('' !== (string) ($field['description'] ?? '')) {
            $ids[] = $id . '-hint';
        }
        if ($readonly && !empty($field['capability'])) {
            $ids[] = $id . '-readonly';
        }
        if (isset($field['max_length']) && is_int($field['max_length'])) {
            $ids[] = $id . '-counter';
        }
        $ids[] = $id . '-error';
        return ' aria-describedby="' . esc_attr(implode(' ', $ids)) . '"';
    }

    public static function fieldId(string $key): string
    {
        return 'jaam-field-' . preg_replace('/[^a-zA-Z0-9_-]+/', '-', $key);
    }

    /** @param array<string,mixed> $field */
    public static function canEdit(array $field): bool
    {
        $capability = $field['capability'] ?? null;
        if (!is_string($capability) || '' === $capability) {
            return true;
        }
        return function_exists('current_user_can')
            && (current_user_can($capability) || current_user_can('manage_options'));
    }

    /**
     * Current picker selection title (r6) so the picker can
     * name what is already chosen, not just a raw id.
     *
     * @param mixed $value
     */
    private static function itemTitle(string $type, $value): string
    {
        $id = is_scalar($value) ? (int) $value : 0;
        if ($id <= 0) {
            return '';
        }
        $title = '';
        if (('category' === $type || 'magazine' === $type)
            && function_exists('get_term')) {
            // Magazine picker reads article categories, product
            // picker product categories (phase-4 fix round 2, m5).
            $term = get_term($id, 'magazine' === $type ? 'category' : 'product_cat');
            if (is_object($term) && isset($term->name)) {
                $title = (string) $term->name;
            }
        } elseif ('product' === $type && function_exists('get_the_title')) {
            $title = (string) get_the_title($id);
        }
        return trim($title);
    }

    /** @param mixed $value */
    private static function currentItemTitle(string $type, $value): string
    {
        $title = self::itemTitle($type, $value);
        return '' === $title ? ''
            : ' data-jaam-current-title="' . esc_attr($title) . '"';
    }

    /**
     * Read-only picker fields get no editable picker (r6) but
     * still name the current selection (r7): a plain hint,
     * never a live region, so page load announces nothing.
     *
     * @param mixed $value
     */
    private static function readonlyItemName(string $type, $value): string
    {
        $id = is_scalar($value) ? (int) $value : 0;
        if ($id <= 0 || '' === $type) {
            return '';
        }
        $title = self::itemTitle($type, $value);
        $name = '' !== $title ? $title
            : 'شناسه ' . CoreOptions::faDigits((string) $id);
        return '<p class="jaam-hint">انتخاب فعلی: '
            . esc_html($name) . '</p>';
    }

    /**
     * @param array<string,mixed> $field
     * @param mixed $value
     */
    private static function control(array $field, $value, string $name, string $id, bool $readonly, string $path = ''): string
    {
        $type = (string) $field['type'];
        // Text-like controls stay focusable/readable when read-only;
        // select/checkbox/radio have no readonly, so they disable.
        $disabled = $readonly ? ' disabled' : '';
        $ro = $readonly ? ' readonly' : '';
        $describedBy = self::describedBy($field, $id, $readonly);
        $maxLength = isset($field['max_length']) && is_int($field['max_length'])
            ? ' data-jaam-max-length="' . $field['max_length'] . '"' : '';

        switch ($type) {
            case 'bool':
            case 'boolean':
            case 'checkbox':
            case 'switch':
                // Hidden 0 first so an unchecked box still submits.
                // One label only (the wrapper's), pointing at the box.
                return '<input type="hidden" name="' . esc_attr($name) . '" value="0">'
                    . '<label class="jaam-switch" for="' . esc_attr($id) . '">'
                    . '<input type="checkbox" id="' . esc_attr($id) . '"'
                    . ' name="' . esc_attr($name) . '" value="1"'
                    . (!empty($value) ? ' checked' : '') . $disabled . $describedBy . '>'
                    . '<span aria-hidden="true"></span></label>';

            case 'enum':
            case 'select':
                $html = '<select id="' . esc_attr($id) . '" name="' . esc_attr($name) . '"'
                    . $disabled . $describedBy . '>';
                foreach ((array) $field['options'] as $optionValue => $optionLabel) {
                    $html .= '<option value="' . esc_attr((string) $optionValue) . '"'
                        . ((string) $value === (string) $optionValue ? ' selected' : '')
                        . '>' . esc_html(self::plainLabel((string) $optionLabel)) . '</option>';
                }
                return $html . '</select>';

            case 'radio':
                // fieldset+legend already names the group (fix
                // round 4): no duplicate radiogroup aria-label.
                $html = '<div class="jaam-radio-group">';
                $first = true;
                foreach ((array) $field['options'] as $optionValue => $optionLabel) {
                    $optionId = $id . '-' . preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) $optionValue);
                    $html .= '<label class="jaam-radio"><input type="radio" id="' . esc_attr($optionId) . '"'
                        . ($first ? ' data-jaam-error-target' : '')
                        . ' name="' . esc_attr($name) . '" value="' . esc_attr((string) $optionValue) . '"'
                        . ((string) $value === (string) $optionValue ? ' checked' : '')
                        . $disabled . '>' . esc_html(self::plainLabel((string) $optionLabel)) . '</label>';
                    $first = false;
                }
                return $html . '</div>';

            case 'text':
            case 'textarea':
                return self::textarea($field, $value, $name, $id, $readonly, $describedBy, $maxLength);

            case 'int':
            case 'integer':
            case 'number':
                $min = isset($field['min']) && is_numeric($field['min']) ? ' min="' . esc_attr((string) $field['min']) . '"' : '';
                $max = isset($field['max_value']) && is_numeric($field['max_value'])
                    ? ' max="' . esc_attr((string) $field['max_value']) . '"' : '';
                // JS-P2-T12: category/product id fields get the
                // Persian AJAX picker hook; the numeric input stays
                // the submitted value and manual entry still works.
                $fieldKey = (string) ($field['key'] ?? '');
                // Read-only fields get no editable picker (r6):
                // choosing would dirty a value save then rejects.
                $itemType = str_ends_with($fieldKey, 'magazine_category_id') ? 'magazine'
                    : (str_ends_with($fieldKey, 'category_id') ? 'category'
                    : (str_ends_with($fieldKey, 'product_id') ? 'product' : ''));
                $picker = $readonly || '' === $itemType ? ''
                    : ' data-jaam-item-search="' . $itemType . '"'
                        . self::currentItemTitle($itemType, $value);
                return '<input type="number" inputmode="numeric" id="' . esc_attr($id) . '"'
                    . ' name="' . esc_attr($name) . '" value="'
                    . esc_attr(is_scalar($value) ? (string) $value : '') . '"'
                    . $min . $max . $ro . $describedBy . $picker . '>'
                    . ($readonly ? self::readonlyItemName($itemType, $value) : '');

            case 'color':
                // The submitted value is the hex text (empty stays
                // empty = default); the picker is a nameless helper
                // JS syncs both ways — never a forced #000000.
                $hex = is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : '';
                // Empty colour must not look like chosen black
                // (fix round 4): faded/hatched swatch + explicit
                // «پیش‌فرض» placeholder; JS syncs the class.
                return '<span class="jaam-color-field' . ('' === $hex ? ' is-empty' : '') . '">'
                    . '<input type="color" data-jaam-color-picker aria-label="'
                    . esc_attr('انتخاب رنگ ' . self::plainLabel((string) $field['label'])) . '"'
                    . ' value="' . esc_attr('' !== $hex ? $hex : '#000000') . '"' . $disabled . '>'
                    . '<input type="text" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '"'
                    . ' value="' . esc_attr($hex) . '" placeholder="پیش‌فرض (خالی)"'
                    . ' pattern="#[0-9a-fA-F]{6}" data-jaam-color-text' . $ro . $describedBy . '>'
                    . '</span>';

            case 'image':
            case 'media':
                return self::imageControl($field, $value, $name, $id, $readonly);

            case 'repeater':
                return self::repeaterControl($field, $value, $name, $id, $readonly, $path);

            case 'url':
            case 'phone':
            case 'email':
            case 'string':
            default:
                // Pickers (fix round 2): attribute slugs and icon
                // names are chosen, never typed from memory.
                $picker = self::pickerSelect($field, $value, $name, $id, $disabled, $describedBy);
                if (null !== $picker) {
                    return $picker;
                }
                // Long merchant text (email template, about, success
                // message) is a textarea, never a one-line input.
                if ('string' === $type && isset($field['max_length'])
                    && is_int($field['max_length']) && $field['max_length'] >= 200) {
                    return self::textarea($field, $value, $name, $id, $readonly, $describedBy, $maxLength);
                }
                $inputType = match ($type) {
                    'url' => 'url',
                    'email' => 'email',
                    'phone' => 'tel',
                    default => 'text',
                };
                $dir = in_array($type, ['url', 'email', 'phone'], true) ? ' dir="ltr"' : '';
                return '<input type="' . $inputType . '" id="' . esc_attr($id) . '"'
                    . ' name="' . esc_attr($name) . '" value="'
                    . esc_attr(is_scalar($value) ? (string) $value : '') . '"' . $dir
                    . $maxLength . self::maxLengthAttr($field) . $ro . $describedBy
                    . ' placeholder="' . esc_attr((string) ($field['placeholder'] ?? '')) . '">'
                    . self::counter($field, $id, $value);
        }
    }

    /**
     * Attribute/icon picker select, or null when the field is
     * neither. Empty option carries the documented semantics
     * (attr_* empty = auto-detect; icon empty = none); an unknown
     * stored value is preserved as its own selected option so a
     * save never silently drops it.
     *
     * @param array<string,mixed> $field
     * @param mixed $value
     */
    private static function pickerSelect(array $field, $value, string $name, string $id, string $disabled, string $describedBy): ?string
    {
        $key = (string) ($field['key'] ?? '');
        $format = (string) ($field['format'] ?? '');
        $current = is_scalar($value) ? (string) $value : '';
        $options = null;
        $emptyLabel = '';
        if (in_array($format, ['attr_slug', 'filter_slug'], true)
            || str_starts_with($key, 'attr_') || 'slug' === $key) {
            $emptyLabel = str_starts_with($key, 'attr_')
                ? 'تشخیص خودکار (خالی)' : 'بدون ویژگی (خالی)';
            $options = [];
            if (function_exists('wc_get_attribute_taxonomies')) {
                foreach ((array) wc_get_attribute_taxonomies() as $attr) {
                    $slug = 'pa_' . (string) ($attr->attribute_name ?? '');
                    if ('pa_' === $slug) {
                        continue;
                    }
                    $options[$slug] = (string) ($attr->attribute_label ?? 'ویژگی');
                }
            }
        } elseif ('icon' === $key) {
            $emptyLabel = 'بدون آیکون (خالی)';
            $options = [];
            if (class_exists('JaamStore\\UI\\Icons')) {
                foreach (\JaamStore\UI\Icons::all_choices() as $iconName => $choice) {
                    $options[(string) $iconName] = (string) ($choice['label'] ?? 'آیکون');
                }
            }
        }
        if (null === $options) {
            return null;
        }
        if ('' !== $current && !isset($options[$current])) {
            $options = [$current => 'مقدار فعلی (انتخاب قبلی)'] + $options;
        }
        $isIcon = 'icon' === $key;
        $html = '<select id="' . esc_attr($id) . '" name="' . esc_attr($name) . '"'
            . ($isIcon ? ' data-jaam-icon-select' : '')
            . $disabled . $describedBy . '>'
            . '<option value=""' . ('' === $current ? ' selected' : '') . '>'
            . esc_html($emptyLabel) . '</option>';
        foreach ($options as $optionValue => $optionLabel) {
            $html .= '<option value="' . esc_attr((string) $optionValue) . '"'
                . ($current === (string) $optionValue ? ' selected' : '')
                . '>' . esc_html(self::plainLabel((string) $optionLabel)) . '</option>';
        }
        $html .= '</select>';
        if ($isIcon) {
            // Visual preview (fix round 3, merchant §2): the
            // current icon's real SVG beside the select; JS swaps
            // it from the once-per-panel icon template on change.
            $svg = '' !== $current && class_exists('JaamStore\\UI\\Icons')
                ? \JaamStore\UI\Icons::get($current, 24) : '';
            $html .= '<span class="jaam-icon-preview" data-jaam-icon-preview'
                . ' aria-hidden="true">' . $svg . '</span>';
        } elseif ([] === $options) {
            // No Woo attributes defined yet: direct link to the
            // WooCommerce attribute-creation screen (fix round
            // 5, merchant §3) instead of a dead empty select.
            $attrUrl = function_exists('admin_url')
                ? admin_url('edit.php?post_type=product&page=product_attributes')
                : 'edit.php?post_type=product&page=product_attributes';
            $html .= '<span class="jaam-hint">هنوز ویژگی‌ای در ووکامرس تعریف نشده است؛ '
                . '<a href="' . esc_url($attrUrl) . '">ساخت ویژگی در ووکامرس</a>'
                . ' را بزنید و ویژگی بسازید تا اینجا انتخاب شود. '
                . 'خالی ماندن یعنی تشخیص خودکار.</span>';
        }
        return $html;
    }

    /** @param array<string,mixed> $field @param mixed $value */
    private static function textarea(array $field, $value, string $name, string $id, bool $readonly, string $describedBy, string $maxLength): string
    {
        $rows = isset($field['rows']) && is_int($field['rows']) ? $field['rows']
            : (isset($field['max_length']) && is_int($field['max_length']) && $field['max_length'] >= 1000 ? 8 : 4);
        return '<textarea id="' . esc_attr($id) . '" name="' . esc_attr($name) . '"'
            . ' rows="' . $rows . '"' . $maxLength . self::maxLengthAttr($field)
            . ($readonly ? ' readonly' : '') . $describedBy
            . ' placeholder="' . esc_attr((string) ($field['placeholder'] ?? '')) . '">'
            . esc_html(is_scalar($value) ? (string) $value : '') . '</textarea>'
            . self::counter($field, $id, $value);
    }

    /** Real maxlength so typing stops at the cap (fix round 4). */
    private static function maxLengthAttr(array $field): string
    {
        return isset($field['max_length']) && is_int($field['max_length'])
            ? ' maxlength="' . $field['max_length'] . '"' : '';
    }

    /**
     * Character counter for capped text fields (§3.2): visible
     * to AT via aria-describedby (fix round 4, was aria-hidden),
     * server-rendered initial count in Persian digits.
     *
     * @param mixed $value
     */
    private static function counter(array $field, string $id, $value): string
    {
        if (!isset($field['max_length']) || !is_int($field['max_length'])) {
            return '';
        }
        $length = is_scalar($value)
            ? (function_exists('mb_strlen') ? mb_strlen((string) $value) : strlen((string) $value))
            : 0;
        return '<span class="jaam-counter" data-jaam-counter id="' . esc_attr($id) . '-counter">'
            . esc_html(CoreOptions::faDigits($length . ' از ' . $field['max_length']))
            . '</span>';
    }

    /**
     * Image field: wp.media picker (JS), preview, alt + decorative
     * flag and focal point x/y 0..100 (§5.1). Value shape is either a
     * scalar attachment id/url or {id,url,alt,focal_x,focal_y,
     * decorative}; both render, core validates on save (animated/SVG
     * rules live in core, §5.1).
     *
     * @param array<string,mixed> $field
     * @param mixed $value
     */
    private static function imageControl(array $field, $value, string $name, string $id, bool $readonly): string
    {
        $image = is_array($value) ? $value : ['id' => is_scalar($value) ? $value : ''];
        $attachmentId = is_scalar($image['id'] ?? null) ? (string) $image['id'] : '';
        // Precedence (fix round 2): attachment beats preset.
        $preset = ('' !== $attachmentId && '0' !== $attachmentId)
            ? '' : (is_string($image['preset'] ?? null) ? $image['preset'] : '');
        $themeUri = function_exists('get_template_directory_uri')
            ? (string) get_template_directory_uri() : '';
        $url = is_string($image['url'] ?? null) ? $image['url']
            : (is_string($value) && preg_match('#^https?://#', $value) ? $value : '');
        if ('' === $url && '' !== $attachmentId && is_numeric($attachmentId) && 0 !== (int) $attachmentId
            && function_exists('wp_get_attachment_image_url')) {
            $resolved = wp_get_attachment_image_url((int) $attachmentId, 'medium');
            $url = is_string($resolved) ? $resolved : '';
        }
        if ('' === $url && '' !== $preset && '' !== $themeUri) {
            $url = $themeUri . '/assets/images/' . $preset;
        }
        $disabled = $readonly ? ' disabled' : '';
        $ro = $readonly ? ' readonly' : '';
        $hasImage = '' !== $url || '' !== $preset
            || ('' !== $attachmentId && '0' !== $attachmentId);
        $html = '<div class="jaam-image-field" data-jaam-image-field>';
        if ('' !== (string) ($field['aspect'] ?? '')) {
            $html .= '<p class="jaam-hint">نسبت برش مقصد: ' . esc_html((string) $field['aspect']) . '</p>';
        }
        $focalX = isset($image['focal_x']) && is_numeric($image['focal_x']) ? (int) $image['focal_x'] : 50;
        $focalY = isset($image['focal_y']) && is_numeric($image['focal_y']) ? (int) $image['focal_y'] : 50;
        // Visual focal picker (fix round 4): click/tap on the
        // preview sets focal_x/y; marker shows the point. The
        // numeric inputs below stay for precise entry.
        $html .= '<span class="jaam-focal-wrap" data-jaam-focal-wrap>'
            . '<img class="jaam-image-preview" data-jaam-image-preview alt=""'
            . ('' !== $url ? ' src="' . esc_url($url) . '"' : ' hidden') . '>'
            . '<span class="jaam-focal-marker" data-jaam-focal-marker aria-hidden="true"'
            . ('' !== $url ? '' : ' hidden')
            . ' style="left:' . max(0, min(100, $focalX)) . '%;top:'
            . max(0, min(100, $focalY)) . '%"></span></span>';
        $html .= '<p class="jaam-hint" data-jaam-image-empty' . ($hasImage ? ' hidden' : '')
            . '>تصویری انتخاب نشده است.</p>';
        $html .= '<input type="hidden" name="' . esc_attr($name) . '[id]"'
            . ' value="' . esc_attr($attachmentId) . '" data-jaam-image-id>';
        $html .= '<button type="button" class="button jaam-touch" data-jaam-media-pick data-jaam-error-target'
            . $disabled . '>انتخاب از رسانه وردپرس</button>';
        $html .= '<button type="button" class="button jaam-touch" data-jaam-media-clear'
            . ($readonly || !$hasImage ? ' disabled' : '') . '>حذف تصویر</button>';
        $html .= self::studioGallery($field, $name, $preset, $themeUri, $disabled);
        $html .= '<label for="' . esc_attr($id) . '-alt">متن جایگزین تصویر</label>'
            . '<input type="text" id="' . esc_attr($id) . '-alt" name="' . esc_attr($name) . '[alt]"'
            . ' value="' . esc_attr(is_string($image['alt'] ?? null) ? $image['alt'] : '') . '"' . $ro
            . self::describedBy($field, $id, $readonly) . '>';
        $html .= '<label class="jaam-check"><input type="checkbox" name="' . esc_attr($name) . '[decorative]"'
            . ' value="1"' . (!empty($image['decorative']) ? ' checked' : '') . $disabled
            . '> تصویر تزئینی است</label>';
        // Focal controls hide with no image (fix round 5): no
        // hint/inputs cluttering an empty field; inputs still
        // submit their values while hidden. RTL anchor stated:
        // 0 is the LEFT edge, against Persian reading direction.
        $html .= '<div data-jaam-focal-controls' . ($hasImage ? '' : ' hidden') . '>'
            . '<p class="jaam-hint" id="' . esc_attr($id) . '-focal-hint">'
            . 'نقطه کانونی یعنی مهم‌ترین جای تصویر هنگام برش؛ روی تصویر بزنید تا جابه‌جا شود، '
            . 'یا عددهای زیر را عوض کنید. عدد افقی: ۰ یعنی لبه چپ تصویر و ۱۰۰ یعنی لبه راست '
            . '(برخلاف جهت خواندن فارسی)؛ عدد عمودی: ۰ یعنی بالا و ۱۰۰ یعنی پایین.</p>';
        foreach (['focal_x' => 'نقطه کانونی افقی (۰ تا ۱۰۰)', 'focal_y' => 'نقطه کانونی عمودی (۰ تا ۱۰۰)'] as $axis => $axisLabel) {
            $axisValue = isset($image[$axis]) && is_numeric($image[$axis]) ? (string) $image[$axis] : '50';
            $html .= '<label for="' . esc_attr($id) . '-' . $axis . '">' . esc_html($axisLabel) . '</label>'
                . '<input type="number" min="0" max="100" id="' . esc_attr($id) . '-' . $axis . '"'
                . ' name="' . esc_attr($name) . '[' . $axis . ']" value="' . esc_attr($axisValue) . '"' . $ro
                . ' data-jaam-focal-axis="' . $axis . '"'
                . ' aria-describedby="' . esc_attr($id) . '-focal-hint">';
        }
        return $html . '</div></div>';
    }

    /**
     * Studio gallery (T62): one-click radio thumbnails of shipped
     * images. Logo/favicon never get it (brand identity comes from
     * the media library / sanitised SVG upload). Selecting a
     * preset clears the attachment id in JS and vice versa; the
     * server keeps attachment-over-preset precedence regardless.
     *
     * @param array<string,mixed> $field
     */
    private static function studioGallery(
        array $field, string $name, string $preset, string $themeUri, string $disabled
    ): string {
        if (in_array((string) ($field['key'] ?? ''), ['logo_image', 'favicon_image'], true)) {
            return '<input type="hidden" name="' . esc_attr($name) . '[preset]" value="">';
        }
        // Lazy gallery DOM (fix round 3, panel weight): 33 radio
        // thumbs per image field no longer ship in the initial
        // DOM. The hidden input carries the current preset so a
        // save without opening the gallery keeps it; JS clones
        // the once-per-panel template into the slot on first
        // click, rewrites the radio name, and checks the
        // current preset (radios after the hidden input win on
        // submit, the hidden value wins until then).
        return '<input type="hidden" name="' . esc_attr($name) . '[preset]"'
            . ' value="' . esc_attr($preset) . '" data-jaam-preset-current>'
            . '<button type="button" class="button jaam-touch" data-jaam-studio-open'
            . ' data-jaam-preset-name="' . esc_attr($name) . '[preset]"'
            . ' aria-expanded="false"' . $disabled . '>'
            . 'انتخاب از گالری استودیویی جم استور</button>'
            . '<div data-jaam-studio-slot></div>';
    }

    /**
     * The studio gallery markup, rendered ONCE per panel inside
     * a <template> (Panel::renderHtml) and cloned per field by
     * JS. Radio names carry the __PRESET_NAME__ placeholder JS
     * rewrites to the field's preset name.
     */
    public static function studioGalleryTemplate(): string
    {
        $themeUri = function_exists('get_template_directory_uri')
            ? (string) get_template_directory_uri() : '';
        $themeDir = function_exists('get_template_directory')
            ? (string) get_template_directory() : '';
        $missingDerivative = false;
        $html = '<template data-jaam-studio-template>'
            . '<fieldset class="jaam-studio-gallery"><legend>'
            . 'یا از گالری استودیویی جم استور انتخاب کنید (تصویرهای آماده همراه قالب)'
            . '</legend><p class="jaam-hint">فقط یکی از تصویر رسانه و تصویر آماده می‌ماند: '
            . 'انتخاب هرکدام، دیگری را پاک می‌کند.</p><div class="jaam-studio-grid">';
        $html .= '<label class="jaam-studio-item"><input type="radio" name="__PRESET_NAME__"'
            . ' value="" data-jaam-preset> بدون تصویر آماده</label>';
        foreach (self::STUDIO_PRESETS as $file) {
            $label = self::presetLabel($file);
            $exists = '' === $themeDir
                || is_file($themeDir . '/assets/images/' . $file);
            if (!$exists) {
                $missingDerivative = true;
            }
            $html .= '<label class="jaam-studio-item"><input type="radio" name="__PRESET_NAME__"'
                . ' value="' . esc_attr($file) . '" data-jaam-preset>'
                . ('' !== $themeUri && $exists
                    ? '<img src="' . esc_url($themeUri . '/assets/images/' . $file)
                        . '" alt="" loading="lazy" width="72" height="72">'
                    : '<span class="jaam-studio-missing">پیش‌نمایش این تصویر '
                        . 'در این محیط ساخته نشده است</span>')
                . '<span>' . esc_html((string) $label) . '</span></label>';
        }
        if ($missingDerivative) {
            $html .= '<p class="jaam-hint">بعضی تصویرهای آماده مشتق '
                . 'ساخته‌شده‌اند و در این محیط هنوز ساخته نشده‌اند؛ در '
                . 'نسخه نهایی قالب همراه‌اند و در محیط توسعه با '
                . 'npm run setup:dev ساخته می‌شوند.</p>';
        }
        return $html . '</div></fieldset></template>';
    }

    /**
     * Every picker icon's SVG once per panel (fix round 3):
     * JS clones the matching one into the field's preview span
     * when the icon select changes.
     */
    public static function iconTemplate(): string
    {
        if (!class_exists('JaamStore\\UI\\Icons')) {
            return '';
        }
        $html = '<template data-jaam-icon-template>';
        foreach (\JaamStore\UI\Icons::all_choices() as $name => $choice) {
            $html .= '<span data-jaam-icon-svg="' . esc_attr((string) $name) . '">'
                . \JaamStore\UI\Icons::get((string) $name, 24) . '</span>';
        }
        return $html . '</template>';
    }

    /**
     * Sortable repeater (§5.1): add/remove/collapse, drag handle plus
     * keyboard up/down buttons (never drag-only), schema item cap
     * with counter, explicit empty state. A <template> carries the
     * blank item JS clones. Nested repeaters render recursively;
     * JS reindex is depth-aware (group vs column vs link).
     *
     * @param array<string,mixed> $field
     * @param mixed $value
     */
    private static function repeaterControl(array $field, $value, string $name, string $id, bool $readonly, string $path = ''): string
    {
        $items = is_array($value) ? array_values($value) : [];
        $maxItems = isset($field['max_items']) && is_int($field['max_items']) ? $field['max_items'] : null;
        $disabled = $readonly ? ' disabled' : '';
        // data-jaam-readonly is the JS guard contract (fix
        // round 3, UX regression): reindex must never re-enable
        // add/up/down of a read-only repeater (e.g. notification
        // recipients for the seller).
        $html = '<div class="jaam-repeater" data-jaam-repeater'
            . ($readonly ? ' data-jaam-readonly="1"' : '')
            . ' data-jaam-repeater-label="' . esc_attr(self::plainLabel((string) $field['label'])) . '"'
            . (null !== $maxItems ? ' data-jaam-max-items="' . $maxItems . '"' : '') . '>';
        $html .= '<p class="jaam-hint" data-jaam-repeater-empty' . ([] !== $items ? ' hidden' : '')
            . '>هنوز موردی نیست؛ با «افزودن مورد» شروع کنید. خالی ماندن یعنی این بخش در سایت نشان داده نمی‌شود.</p>';
        $html .= '<div class="jaam-repeater-items" data-jaam-repeater-items>';
        foreach ($items as $index => $item) {
            $html .= self::repeaterItem($field, is_array($item) ? $item : ['value' => $item], $name, $id, $index, $readonly, $path);
        }
        $html .= '</div>';
        $html .= '<template data-jaam-repeater-template>'
            . self::repeaterItem($field, [], $name, $id, '__INDEX__', $readonly, $path) . '</template>';
        $addDisabled = $readonly
            || (null !== $maxItems && count($items) >= $maxItems);
        $html .= '<button type="button" class="button jaam-touch" data-jaam-repeater-add data-jaam-error-target'
            . ($readonly ? ' data-jaam-readonly="1"' : '')
            . ($addDisabled ? ' disabled' : '')
            . '>افزودن مورد</button>';
        if (null !== $maxItems) {
            $html .= '<span class="jaam-counter" data-jaam-repeater-counter>'
                . esc_html(CoreOptions::faDigits(count($items) . ' از ' . $maxItems)) . '</span>';
        }
        return $html . '</div>';
    }

    /**
     * @param array<string,mixed> $field
     * @param array<string,mixed> $item
     * @param int|string $index
     */
    private static function repeaterItem(array $field, array $item, string $name, string $id, $index, bool $readonly, string $path = ''): string
    {
        $disabled = $readonly ? ' disabled' : '';
        $label = self::plainLabel((string) $field['label']);
        $number = is_int($index) ? ' ' . CoreOptions::faDigits((string) ($index + 1)) : '';
        $bodyId = $id . '-' . $index . '-body';
        $html = '<fieldset class="jaam-repeater-item" data-jaam-repeater-item>';
        $html .= '<legend class="jaam-repeater-legend" data-jaam-repeater-legend>'
            . esc_html($label . $number) . '</legend>';
        $roAttr = $readonly ? ' data-jaam-readonly="1"' : '';
        $html .= '<div class="jaam-repeater-tools">'
            . '<button type="button" class="button jaam-touch" data-jaam-repeater-drag' . $roAttr . $disabled
            . ' aria-label="' . esc_attr('کشیدن برای جابه‌جایی ' . $label . $number) . '">کشیدن</button>'
            . '<button type="button" class="button jaam-touch" data-jaam-repeater-up' . $roAttr . $disabled
            . ' aria-label="' . esc_attr('انتقال ' . $label . $number . ' به بالا') . '">بالا</button>'
            . '<button type="button" class="button jaam-touch" data-jaam-repeater-down' . $roAttr . $disabled
            . ' aria-label="' . esc_attr('انتقال ' . $label . $number . ' به پایین') . '">پایین</button>'
            . '<button type="button" class="button jaam-touch" data-jaam-repeater-collapse'
            . ' aria-expanded="true" aria-controls="' . esc_attr($bodyId) . '">جمع‌کردن</button>'
            . '<button type="button" class="button jaam-touch" data-jaam-repeater-remove' . $roAttr . $disabled
            . ' aria-label="' . esc_attr('حذف ' . $label . $number) . '">حذف مورد</button></div>';
        $html .= '<div class="jaam-repeater-body" data-jaam-repeater-body id="' . esc_attr($bodyId) . '">';
        $subfields = (array) ($field['subfields'] ?? []);
        if ([] === $subfields) {
            // Scalar repeater (e.g. search capsules): one text input.
            $html .= '<label class="screen-reader-text" for="' . esc_attr($id) . '-' . esc_attr((string) $index)
                . '">' . esc_html($label . $number) . '</label>'
                . '<input type="text" id="' . esc_attr($id) . '-' . esc_attr((string) $index) . '"'
                . ' name="' . esc_attr($name) . '[' . esc_attr((string) $index) . ']"'
                . ' value="' . esc_attr(is_scalar($item['value'] ?? null) ? (string) $item['value'] : '') . '"'
                . ($readonly ? ' readonly' : '') . '>';
        } else {
            foreach ($subfields as $sub) {
                $subKey = (string) $sub['key'];
                $subId = $id . '-' . $index . '-' . preg_replace('/[^a-zA-Z0-9_-]+/', '-', $subKey);
                $subGroup = in_array((string) $sub['type'], ['radio', 'repeater', 'image', 'media'], true);
                $tag = $subGroup ? 'fieldset' : 'div';
                // Unique subfield key (fix round 4): parent path
                // + subkey, so error/search lookup never lands
                // on a same-named subfield of another repeater.
                $subPath = ('' !== $path ? $path : (string) ($field['key'] ?? 'field'))
                    . '.' . $subKey;
                $subLabel = self::plainLabel((string) $sub['label']);
                $html .= '<' . $tag . ' class="jaam-field jaam-field--sub" data-jaam-field="'
                    . esc_attr($subPath) . '"'
                    . ($subGroup ? self::describedBy($sub, $subId, $readonly) : '') . '>'
                    . ($subGroup
                        ? '<legend>' . esc_html($subLabel) . '</legend>'
                        : '<label for="' . esc_attr($subId) . '">' . esc_html($subLabel) . '</label>')
                    . self::control($sub, $item[$subKey] ?? ($sub['default'] ?? null),
                        $name . '[' . $index . '][' . $subKey . ']', $subId, $readonly, $subPath)
                    . self::hintError($sub, $subId, $readonly)
                    . '</' . $tag . '>';
            }
        }
        return $html . '</div></fieldset>';
    }
}
