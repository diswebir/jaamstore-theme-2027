<?php
declare(strict_types=1);

namespace JaamStore\Admin\Metabox;

/**
 * Shared classic-metabox field rendering (presentation only).
 * Every control has a real <label for>, hint + error wired through
 * aria-describedby, Persian error next to the field, and repeater
 * rows carry up/down/remove buttons (keyboard reorder, JS-P2-T32/T47;
 * the admin script enhances data-jaam-* hooks, order is the submitted
 * array order either way). Zero Gutenberg: plain classic form fields.
 */
final class Fields
{
    public static function nonce(): string
    {
        $nonce = function_exists('wp_create_nonce')
            ? wp_create_nonce('jaamstore_meta_save') : '';
        return '<input type="hidden" name="jaam_meta_nonce" value="'
            . esc_attr((string) $nonce) . '">';
    }

    /**
     * Error summary with role="alert" and a link to each field
     * (01 §5.3 contract). Focus move is the admin script's job via
     * tabindex="-1" + data-jaam-error-summary.
     *
     * @param array<string,string[]> $errors key => messages
     * @param string[] $warnings
     * @param string[]|null $linkableKeys keys actually rendered
     *        on this screen; an error for any other key (other
     *        template, admin-only field) is plain text, never a
     *        dead anchor (T47). Null = every real key linkable.
     */
    public static function summary(array $errors, array $warnings = [], ?array $linkableKeys = null): string
    {
        $html = '';
        if ([] !== $errors) {
            $html .= '<div class="jaam-metabox-errors" role="alert" tabindex="-1" data-jaam-error-summary>'
                . '<p><strong>' . esc_html__('بعضی فیلدها ذخیره نشدند؛ مقدار قبلی‌شان ماند:', 'jaamstore') . '</strong></p><ul>';
            foreach ($errors as $key => $messages) {
                foreach ($messages as $message) {
                    // Pseudo-keys (_nonce/_capability) have no field to
                    // jump to: plain text, never a dead link. Every
                    // real key renders an element with this exact id
                    // (field, image fieldset, or repeater container).
                    $html .= in_array((string) $key, ['_nonce', '_capability'], true)
                        || (null !== $linkableKeys
                            && !in_array((string) $key, $linkableKeys, true))
                        ? '<li>' . esc_html((string) $message) . '</li>'
                        : '<li><a href="#jaam-field-' . esc_attr((string) $key) . '">'
                            . esc_html((string) $message) . '</a></li>';
                }
            }
            $html .= '</ul></div>';
        }
        foreach ($warnings as $warning) {
            $html .= '<p class="jaam-metabox-warning" role="status">'
                . esc_html((string) $warning) . '</p>';
        }
        return $html;
    }

    /**
     * @param array{hint?:string,errors?:string[],max?:int,type?:string,dir?:string} $opts
     */
    public static function text(string $key, string $label, string $value, array $opts = []): string
    {
        $id = 'jaam-field-' . $key;
        $described = self::describedBy($id, $opts);
        $html = '<p class="jaam-field"><label for="' . esc_attr($id) . '">'
            . esc_html($label) . '</label>'
            . '<input id="' . esc_attr($id) . '" name="jaam_meta[' . esc_attr($key) . ']"'
            . ' type="' . esc_attr($opts['type'] ?? 'text') . '" value="' . esc_attr($value) . '"'
            . (isset($opts['dir']) ? ' dir="' . esc_attr($opts['dir']) . '"' : '')
            . ('' !== $described ? ' aria-describedby="' . esc_attr($described) . '"' : '')
            . (!empty($opts['errors']) ? ' aria-invalid="true"' : '')
            . ' class="widefat">';
        return $html . self::hintAndErrors($id, $opts) . '</p>';
    }

    /** @param array{hint?:string,errors?:string[],rows?:int,dir?:string} $opts */
    public static function textarea(string $key, string $label, string $value, array $opts = []): string
    {
        $id = 'jaam-field-' . $key;
        $described = self::describedBy($id, $opts);
        $html = '<p class="jaam-field"><label for="' . esc_attr($id) . '">'
            . esc_html($label) . '</label>'
            . '<textarea id="' . esc_attr($id) . '" name="jaam_meta[' . esc_attr($key) . ']"'
            . ' rows="' . (int) ($opts['rows'] ?? 3) . '" class="widefat"'
            . (isset($opts['dir']) ? ' dir="' . esc_attr($opts['dir']) . '"' : '')
            . ('' !== $described ? ' aria-describedby="' . esc_attr($described) . '"' : '')
            . (!empty($opts['errors']) ? ' aria-invalid="true"' : '')
            . '>' . esc_html($value) . '</textarea>';
        return $html . self::hintAndErrors($id, $opts) . '</p>';
    }

    /**
     * @param array<string,string> $options value => Persian label
     * @param array{hint?:string,errors?:string[]} $opts
     */
    public static function select(string $key, string $label, string $value, array $options, array $opts = []): string
    {
        $id = 'jaam-field-' . $key;
        $described = self::describedBy($id, $opts);
        $html = '<p class="jaam-field"><label for="' . esc_attr($id) . '">'
            . esc_html($label) . '</label>'
            . '<select id="' . esc_attr($id) . '" name="jaam_meta[' . esc_attr($key) . ']"'
            . ('' !== $described ? ' aria-describedby="' . esc_attr($described) . '"' : '')
            . (!empty($opts['errors']) ? ' aria-invalid="true"' : '') . '>';
        foreach ($options as $optionValue => $optionLabel) {
            $html .= '<option value="' . esc_attr((string) $optionValue) . '"'
                . ((string) $optionValue === $value ? ' selected' : '') . '>'
                . esc_html((string) $optionLabel) . '</option>';
        }
        return $html . '</select>' . self::hintAndErrors($id, $opts) . '</p>';
    }

    /** @param array{hint?:string,errors?:string[]} $opts */
    public static function checkbox(string $key, string $label, bool $checked, array $opts = []): string
    {
        $id = 'jaam-field-' . $key;
        $described = self::describedBy($id, $opts);
        // Hidden 0 first so unchecking submits an explicit false.
        $html = '<p class="jaam-field"><input type="hidden" name="jaam_meta['
            . esc_attr($key) . ']" value="0">'
            . '<label for="' . esc_attr($id) . '"><input id="' . esc_attr($id)
            . '" name="jaam_meta[' . esc_attr($key) . ']" type="checkbox" value="1"'
            . ($checked ? ' checked' : '')
            . ('' !== $described ? ' aria-describedby="' . esc_attr($described) . '"' : '')
            . (!empty($opts['errors']) ? ' aria-invalid="true"' : '')
            . '> ' . esc_html($label) . '</label>';
        return $html . self::hintAndErrors($id, $opts) . '</p>';
    }

    /**
     * Image struct fields: attachment id / preset, alt or decorative
     * flag, focal point x/y 0..100 (01 §5.1).
     *
     * @param array{id?:int,preset?:string,alt?:string,decorative?:bool,focal_x?:int,focal_y?:int}|null $value
     * @param array{hint?:string,errors?:string[],presets?:string[]} $opts
     */
    public static function image(string $key, string $label, ?array $value, array $opts = []): string
    {
        $value = $value ?? [];
        $base = 'jaam-field-' . $key;
        $id = (int) ($value['id'] ?? 0);
        // Attachment beats preset (see below).
        $preset = $id > 0 ? '' : (string) ($value['preset'] ?? '');
        $themeUri = function_exists('get_template_directory_uri')
            ? (string) get_template_directory_uri() : '';
        $previewUrl = '';
        if ($id > 0 && function_exists('wp_get_attachment_image_url')) {
            $previewUrl = (string) (wp_get_attachment_image_url($id, 'medium') ?: '');
        } elseif ('' !== $preset && '' !== $themeUri) {
            $previewUrl = $themeUri . '/assets/images/store/' . $preset;
        }
        // A stored pair (legacy/tampered) renders as attachment
        // only, and the saver drops the preset on save.
        $hasImage = $id > 0 || '' !== $preset;
        // describedby/aria-invalid on the actual controls (fix
        // round 2, ux §2): hint + error + precedence note ids.
        $described = trim(self::describedBy($base, $opts) . ' ' . $base . '-precedence');
        $invalid = !empty($opts['errors']) ? ' aria-invalid="true"' : '';
        $html = '<fieldset class="jaam-field jaam-image-field" id="' . esc_attr($base)
            . '" tabindex="-1" data-jaam-image-field' . $invalid
            . ' aria-describedby="' . esc_attr($described) . '">'
            . '<legend>' . esc_html($label) . '</legend>'
            . '<p class="description" id="' . esc_attr($base . '-precedence') . '">'
            . esc_html__('فقط یکی از تصویر رسانه و تصویر آماده می‌ماند: انتخاب هرکدام، دیگری را پاک می‌کند.', 'jaamstore')
            . '</p>';
        // Attachment id is state, not a number the seller types: the
        // wp.media picker (admin script) fills this hidden input.
        $html .= '<input type="hidden" id="' . esc_attr($base . '-id')
            . '" name="jaam_meta[' . esc_attr($key) . '][id]" value="'
            . esc_attr($id > 0 ? (string) $id : '') . '" data-jaam-image-id>';
        $focalX = max(0, min(100, (int) ($value['focal_x'] ?? 50)));
        $focalY = max(0, min(100, (int) ($value['focal_y'] ?? 50)));
        $html .= '<span class="jaam-focal-wrap" data-jaam-focal-wrap>'
            . '<img class="jaam-image-preview" data-jaam-image-preview alt=""'
            . ('' !== $previewUrl ? ' src="' . esc_url($previewUrl) . '"' : ' hidden') . '>'
            . '<span class="jaam-focal-marker" data-jaam-focal-marker aria-hidden="true"'
            . ('' !== $previewUrl ? '' : ' hidden')
            . ' style="left:' . $focalX . '%;top:' . $focalY . '%"></span></span>';
        $html .= '<p class="jaam-image-empty" data-jaam-image-empty'
            . ($hasImage ? ' hidden' : '') . '>'
            . esc_html__('تصویری انتخاب نشده است.', 'jaamstore') . '</p>';
        // aria de-duplicated (fix round 4): describedby lives
        // on the fieldset once; aria-invalid never on a button.
        $html .= '<p class="jaam-image-actions">'
            . '<button type="button" class="button" data-jaam-media-pick>'
            . esc_html__('انتخاب از رسانه', 'jaamstore') . '</button> '
            . '<button type="button" class="button" data-jaam-media-clear'
            . ($hasImage ? '' : ' disabled') . '>'
            . esc_html__('حذف تصویر', 'jaamstore') . '</button></p>';
        if (!empty($opts['presets'])) {
            // Studio gallery (JS-P2-T62, shipped files only): one-click
            // radio thumbnails instead of a filename dropdown.
            $html .= '<fieldset class="jaam-studio-gallery"><legend>'
                . esc_html__('یا از گالری استودیویی جم استور انتخاب کنید', 'jaamstore')
                . '</legend><div class="jaam-studio-grid">';
            $html .= '<label class="jaam-studio-item"><input type="radio" name="jaam_meta['
                . esc_attr($key) . '][preset]" value=""'
                . ('' === $preset ? ' checked' : '') . '> '
                . esc_html__('بدون تصویر آماده', 'jaamstore') . '</label>';
            foreach ((array) $opts['presets'] as $file) {
                $file = (string) $file;
                $name = class_exists('JaamStore\\Admin\\FieldRenderer')
                    ? \JaamStore\Admin\FieldRenderer::presetLabel($file)
                    : 'تصویر آماده';
                $themeDir = function_exists('get_template_directory')
                    ? (string) get_template_directory() : '';
                $exists = '' === $themeDir
                    || is_file($themeDir . '/assets/images/store/' . $file);
                $html .= '<label class="jaam-studio-item"><input type="radio" name="jaam_meta['
                    . esc_attr($key) . '][preset]" value="' . esc_attr($file) . '"'
                    . ($file === $preset ? ' checked' : '') . '>'
                    . ('' !== $themeUri && $exists
                        ? '<img src="' . esc_url($themeUri . '/assets/images/store/' . $file)
                            . '" alt="" loading="lazy" width="72" height="72">'
                        : '<span class="jaam-studio-missing">'
                            . esc_html__('پیش‌نمایش این تصویر در این محیط ساخته نشده است', 'jaamstore')
                            . '</span>')
                    . '<span>' . esc_html((string) $name) . '</span></label>';
            }
            $html .= '</div></fieldset>';
        } else {
            $html .= '<input type="hidden" name="jaam_meta[' . esc_attr($key) . '][preset]" value="'
                . esc_attr($preset) . '">';
        }
        $html .= self::subText($key, 'alt', 'متن جایگزین تصویر', (string) ($value['alt'] ?? ''), 'text',
            !empty($opts['errors']) ? $base . '-error' : '', $invalid);
        $html .= '<p><input type="hidden" name="jaam_meta[' . esc_attr($key) . '][decorative]" value="0">'
            . '<label for="' . esc_attr($base . '-decorative') . '"><input id="'
            . esc_attr($base . '-decorative') . '" name="jaam_meta[' . esc_attr($key)
            . '][decorative]" type="checkbox" value="1"'
            . (!empty($value['decorative']) ? ' checked' : '')
            . '> ' . esc_html__('تصویر تزئینی است (alt نمی‌خواهد)', 'jaamstore') . '</label></p>';
        // Focal controls hide with no image (fix round 5);
        // RTL anchor stated (0 = left edge).
        $html .= '<div data-jaam-focal-controls' . ($hasImage ? '' : ' hidden') . '>'
            . '<p class="description" id="' . esc_attr($base . '-focal-hint') . '">'
            . esc_html__('نقطه کانونی یعنی مهم‌ترین جای تصویر هنگام برش؛ روی تصویر بزنید تا جابه‌جا شود، یا عددهای زیر را عوض کنید. عدد افقی: ۰ یعنی لبه چپ تصویر و ۱۰۰ یعنی لبه راست (برخلاف جهت خواندن فارسی)؛ عدد عمودی: ۰ یعنی بالا و ۱۰۰ یعنی پایین.', 'jaamstore')
            . '</p>';
        $html .= self::subText($key, 'focal_x', 'نقطه کانونی افقی (۰ تا ۱۰۰)', (string) ($value['focal_x'] ?? 50), 'number', $base . '-focal-hint', $invalid);
        $html .= self::subText($key, 'focal_y', 'نقطه کانونی عمودی (۰ تا ۱۰۰)', (string) ($value['focal_y'] ?? 50), 'number', $base . '-focal-hint', $invalid);
        $html .= '</div>';
        return $html . self::hintAndErrors($base, $opts) . '</fieldset>';
    }

    /** Row controls: move up / move down / remove (keyboard friendly). */
    public static function rowControls(string $rowLabel): string
    {
        $rowLabel = self::faDigits($rowLabel);
        return '<span class="jaam-row-controls">'
            . '<button type="button" class="button" data-jaam-move="up" aria-label="'
            . esc_attr(sprintf(__('انتقال %s به بالا', 'jaamstore'), $rowLabel)) . '">↑</button>'
            . '<button type="button" class="button" data-jaam-move="down" aria-label="'
            . esc_attr(sprintf(__('انتقال %s به پایین', 'jaamstore'), $rowLabel)) . '">↓</button>'
            . '<button type="button" class="button" data-jaam-remove aria-label="'
            . esc_attr(sprintf(__('حذف %s', 'jaamstore'), $rowLabel)) . '">'
            . esc_html__('حذف', 'jaamstore') . '</button></span>';
    }

    /**
     * Repeater container open tag + explicit empty state (fix
     * round 3, ux §metabox): the cap travels in markup
     * (data-jaam-max-items, mirroring the panel repeater) so the
     * script enforces the same cap the registry validates, and
     * the empty state is server-rendered (visible when nothing
     * is stored yet, even though one blank slot row follows).
     */
    public static function repeaterOpen(
        string $name, ?string $id, int $max, int $storedCount, string $emptyText
    ): string {
        return '<div data-jaam-repeater="' . esc_attr($name) . '"'
            . (null !== $id ? ' id="' . esc_attr($id) . '" tabindex="-1"' : '')
            . ' data-jaam-max-items="' . $max . '">'
            . '<p class="description" data-jaam-repeater-empty'
            . ($storedCount > 0 ? ' hidden' : '') . '>'
            . esc_html($emptyText) . '</p>';
    }

    /**
     * Add-row button with slot counter (fix round 3): disabled
     * at the cap from the first render, counter counts row
     * slots (stored rows + the blank slot below the cap), the
     * same semantics the script maintains on add/remove.
     */
    public static function addButton(string $label, ?int $max = null, int $slots = 0): string
    {
        $html = '<p><button type="button" class="button" data-jaam-add'
            . (null !== $max && $slots >= $max ? ' disabled' : '') . '>'
            . esc_html($label) . '</button>';
        if (null !== $max) {
            // «جای ردیف» label (fix round 4): the blank slot is
            // counted, so the counter never contradicts the
            // empty state beside it.
            $html .= ' <span class="jaam-counter" data-jaam-repeater-counter>'
                . esc_html('جای ردیف ' . self::faDigits($slots . ' از ' . $max)) . '</span>';
        }
        return $html . '</p>';
    }

    public static function faDigits(string $text): string
    {
        return strtr($text, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }

    // ---------- internals ----------

    private static function subText(
        string $key, string $sub, string $label, string $value,
        string $type = 'text', string $described = '', string $invalid = ''
    ): string {
        $id = 'jaam-field-' . $key . '-' . $sub;
        return '<p><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>'
            . '<input id="' . esc_attr($id) . '" name="jaam_meta[' . esc_attr($key) . ']['
            . esc_attr($sub) . ']" type="' . esc_attr($type) . '" value="'
            . esc_attr($value) . '" class="widefat"'
            . ('' !== $described ? ' aria-describedby="' . esc_attr($described) . '"' : '')
            . (str_starts_with($sub, 'focal_')
                ? ' data-jaam-focal-axis="' . esc_attr($sub) . '" min="0" max="100"' : '')
            . $invalid . '></p>';
    }

    private static function describedBy(string $id, array $opts): string
    {
        $ids = [];
        if (!empty($opts['hint']) || isset($opts['max'])) {
            $ids[] = $id . '-hint';
        }
        if (!empty($opts['errors'])) {
            $ids[] = $id . '-error';
        }
        return implode(' ', $ids);
    }

    private static function hintAndErrors(string $id, array $opts): string
    {
        $html = '';
        $hint = (string) ($opts['hint'] ?? '');
        if (isset($opts['max'])) {
            $hint = trim($hint . ' ' . sprintf(__('حداکثر %s نویسه.', 'jaamstore'), (string) $opts['max']));
        }
        if ('' !== $hint) {
            $html .= '<span class="description" id="' . esc_attr($id . '-hint') . '">'
                . esc_html($hint) . '</span>';
        }
        if (!empty($opts['errors'])) {
            $html .= '<span class="jaam-field-error" id="' . esc_attr($id . '-error') . '">'
                . esc_html(implode(' ', (array) $opts['errors'])) . '</span>';
        }
        return $html;
    }
}
