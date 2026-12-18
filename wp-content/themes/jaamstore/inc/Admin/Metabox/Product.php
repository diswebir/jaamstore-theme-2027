<?php
declare(strict_types=1);

namespace JaamStore\Admin\Metabox;

/**
 * Product classic metabox (JS-P2-T28..T32): 4 sections — card title /
 * inquiry mode + live card preview, colors repeater, warranty/in-box,
 * grouped specs repeater. Presentation only; core MetaSaver stores.
 *
 * @phpstan-type Values array<string,mixed>
 */
final class Product
{
    /** Registry caps (MetaRegistry max_items), mirrored in markup. */
    public const MAX_COLORS = 12;
    public const MAX_SPECS = 60;

    /** Ready palette (name => hex) offered next to the color picker. */
    public const PALETTE = [
        'مشکی' => '#111111', 'تیتانیوم' => '#8a8378', 'سرمه‌ای' => '#1d2a52',
        'نقره‌ای' => '#c0c4cc', 'یاسی' => '#c9b8e8', 'زیتونی' => '#6b7248',
        'طلایی' => '#c9a227', 'سفید' => '#f5f5f5', 'آبی' => '#2f6fed',
        'قرمز' => '#c62828', 'سبز' => '#2e7d32', 'صورتی' => '#e8a2bf',
    ];

    /**
     * @param array<string,mixed> $values decoded values by meta key
     * @param array<string,string[]> $errors
     * @param string[] $warnings decoder + save warnings
     */
    public static function render(array $values, array $errors = [], array $warnings = []): string
    {
        $err = static fn (string $key): array => $errors[$key] ?? [];
        $shortName = (string) ($values['_jaam_short_name'] ?? '');
        $caption = (string) ($values['_jaam_caption'] ?? '');
        $mode = (string) ($values['_jaam_price_mode'] ?? 'auto');
        $colors = is_array($values['_jaam_colors'] ?? null) ? $values['_jaam_colors'] : [];
        $specs = is_array($values['_jaam_custom_specs'] ?? null) ? $values['_jaam_custom_specs'] : [];

        $html = '<div class="jaam-metabox">' . Fields::nonce() . Fields::summary($errors, $warnings);

        // Section 1: card title + price mode + preview.
        $html .= '<fieldset class="jaam-metabox-section"><legend>'
            . esc_html__('عنوان کارت و وضعیت فروش', 'jaamstore') . '</legend>';
        $html .= Fields::text('_jaam_short_name', 'نام کوتاه نمایشی', $shortName, [
            'max' => 80, 'errors' => $err('_jaam_short_name'),
            'hint' => 'اختیاری؛ خالی یعنی ساخت خودکار از عنوان کامل محصول.',
        ]);
        $html .= Fields::text('_jaam_caption', 'زیرعنوان کارت', $caption, [
            'max' => 80, 'errors' => $err('_jaam_caption'),
            'hint' => 'اختیاری؛ خالی یعنی تولید خودکار از حافظه و رم.',
        ]);
        $html .= Fields::select('_jaam_price_mode', 'حالت قیمت و خرید', $mode, [
            'auto' => 'خودکار (قیمت و موجودی ووکامرس)',
            'inquiry' => 'استعلام تلفنی (حتی با قیمت داخلی)',
        ], ['errors' => $err('_jaam_price_mode')]);
        $html .= '<div class="jaam-card-preview" data-jaam-card-preview aria-hidden="true">'
            . '<strong>' . esc_html('' !== $shortName ? $shortName : 'نام محصول') . '</strong>'
            . '<span>' . esc_html($caption) . '</span>'
            . '<span>' . esc_html('inquiry' === $mode ? 'استعلام از فروشگاه' : 'قابل خرید / خودکار') . '</span>'
            . '</div></fieldset>';

        // Section 1b: governing manual brand (JS-P3-T06). The
        // select writes ONLY _jaam_brand_term_id (product_brand
        // term id); the legacy _jaam_brand_key is shown read-only
        // with a warning and is never submitted again, so there is
        // exactly one manual-brand writer.
        $brandTermId = (int) ($values['_jaam_brand_term_id'] ?? 0);
        $brandOptions = ['' => 'خودکار (از برند ثبت‌شده یا عنوان محصول)'];
        foreach ((array) ($values['_brand_term_options'] ?? []) as $termId => $termName) {
            $brandOptions[(string) (int) $termId] = (string) $termName;
        }
        if ($brandTermId > 0 && !isset($brandOptions[(string) $brandTermId])) {
            $brandOptions[(string) $brandTermId] =
                'برند نامعتبر (شناسه ' . Fields::faDigits((string) $brandTermId) . ') — برند درست را انتخاب کنید';
        }
        $html .= '<fieldset class="jaam-metabox-section"><legend>'
            . esc_html__('برند محصول', 'jaamstore') . '</legend>'
            . Fields::select('_jaam_brand_term_id', 'برند دستی محصول',
                $brandTermId > 0 ? (string) $brandTermId : '', $brandOptions, [
                    'errors' => $err('_jaam_brand_term_id'),
                    'hint' => 'اگر اینجا برند انتخاب کنید، همین برند در جستجو و فیلتر ملاک است و بر تشخیص خودکار مقدم است؛ «خودکار» یعنی تشخیص از برند ثبت‌شده محصول یا عنوان آن.',
                ]);
        $legacyBrandKey = trim((string) ($values['_jaam_brand_key'] ?? ''));
        if ('' !== $legacyBrandKey && $brandTermId <= 0) {
            $html .= '<p class="jaam-metabox-warning" role="status">'
                . esc_html__('برای این محصول برند قدیمی «', 'jaamstore')
                . esc_html($legacyBrandKey)
                . esc_html__('» ثبت شده است و فعلاً فقط خوانده می‌شود؛ برای تثبیت، همان برند را از فهرست بالا انتخاب و محصول را ذخیره کنید تا فقط یک منبع برند دستی بماند.', 'jaamstore')
                . '</p>';
        }
        $html .= '</fieldset>';

        // Section 2: colors.
        $html .= '<fieldset class="jaam-metabox-section"><legend>'
            . esc_html__('رنگ‌بندی محصول', 'jaamstore') . '</legend>'
            . '<p class="description">' . esc_html__('اگر اینجا رنگ بگذارید، همین رنگ‌ها نمایش داده می‌شوند و بر رنگ خودکار ویژگی ووکامرس مقدم‌اند؛ خالی‌کردن یعنی بازگشت به خودکار. حداکثر ۱۲ رنگ.', 'jaamstore') . '</p>'
            . Fields::repeaterOpen('colors', 'jaam-field-_jaam_colors',
                self::MAX_COLORS, count($colors),
                'هنوز رنگی ثبت نشده است؛ ردیف خالی زیر را پر کنید یا «افزودن رنگ» را بزنید. خالی ماندن یعنی رنگ خودکار ویژگی ووکامرس.');
        // Blank slot only below the cap (fix round 3): at the cap
        // no extra empty row is rendered or submittable.
        $colorRows = count($colors) < self::MAX_COLORS
            ? array_merge($colors, [['name' => '', 'hex' => '#111111']]) : $colors;
        foreach ($colorRows as $i => $row) {
            $html .= self::colorRow((int) $i, (array) $row);
        }
        $html .= '</div>' . Fields::addButton('افزودن رنگ', self::MAX_COLORS, count($colorRows));
        if ([] !== $err('_jaam_colors')) {
            $html .= '<p class="jaam-field-error" id="jaam-field-_jaam_colors-error">'
                . esc_html(implode(' ', $err('_jaam_colors'))) . '</p>';
        }
        $html .= '<datalist id="jaam-color-palette">';
        foreach (self::PALETTE as $name => $hex) {
            $html .= '<option value="' . esc_attr($hex) . '">' . esc_html($name) . '</option>';
        }
        $html .= '</datalist></fieldset>';

        // Section 3: warranty / in box.
        $html .= '<fieldset class="jaam-metabox-section"><legend>'
            . esc_html__('گارانتی و اقلام همراه', 'jaamstore') . '</legend>';
        $html .= Fields::text('_jaam_warranty', 'گارانتی', (string) ($values['_jaam_warranty'] ?? ''), [
            'max' => 160, 'errors' => $err('_jaam_warranty'),
            'hint' => 'متن ساده؛ خالی یعنی این ردیف در سایت نشان داده نمی‌شود.',
        ]);
        $html .= Fields::text('_jaam_in_box', 'اقلام همراه', (string) ($values['_jaam_in_box'] ?? ''), [
            'max' => 240, 'errors' => $err('_jaam_in_box'),
        ]);
        $html .= '</fieldset>';

        // Section 4: grouped specs.
        $html .= '<fieldset class="jaam-metabox-section"><legend>'
            . esc_html__('مشخصات فنی گروه‌بندی‌شده', 'jaamstore') . '</legend>'
            . '<p class="description">' . esc_html__('با ویژگی‌های ووکامرس ادغام می‌شود؛ کلید تکراری یعنی مقدار همین جدول نمایش داده می‌شود. ردیف بدون گروه در «سایر مشخصات» می‌نشیند. حداکثر ۶۰ ردیف.', 'jaamstore') . '</p>'
            . Fields::repeaterOpen('specs', 'jaam-field-_jaam_custom_specs',
                self::MAX_SPECS, count($specs),
                'هنوز مشخصه دستی ثبت نشده است؛ ردیف خالی زیر را پر کنید یا «افزودن مشخصه» را بزنید.');
        $specRows = count($specs) < self::MAX_SPECS
            ? array_merge($specs, [['group' => '', 'key' => '', 'value' => '']]) : $specs;
        foreach ($specRows as $i => $row) {
            $html .= self::specRow((int) $i, (array) $row);
        }
        $html .= '</div>' . Fields::addButton('افزودن مشخصه', self::MAX_SPECS, count($specRows));
        if ([] !== $err('_jaam_custom_specs')) {
            $html .= '<p class="jaam-field-error" id="jaam-field-_jaam_custom_specs-error">'
                . esc_html(implode(' ', $err('_jaam_custom_specs'))) . '</p>';
        }
        return $html . '</fieldset></div>';
    }

    /** @param array{name?:string,hex?:string} $row */
    private static function colorRow(int $i, array $row): string
    {
        $nameId = 'jaam-color-name-' . $i;
        $hexId = 'jaam-color-hex-' . $i;
        $num = Fields::faDigits((string) ($i + 1));
        return '<div class="jaam-repeater-row" data-jaam-row>'
            . '<label for="' . esc_attr($nameId) . '">'
            . esc_html(sprintf(__('نام رنگ %s', 'jaamstore'), $num)) . '</label>'
            . '<input id="' . esc_attr($nameId) . '" name="jaam_meta[_jaam_colors][' . $i . '][name]"'
            . ' type="text" value="' . esc_attr((string) ($row['name'] ?? '')) . '">'
            . '<label for="' . esc_attr($hexId) . '">'
            . esc_html(sprintf(__('کد رنگ %s', 'jaamstore'), $num)) . '</label>'
            . '<input id="' . esc_attr($hexId) . '" name="jaam_meta[_jaam_colors][' . $i . '][hex]"'
            . ' type="color" list="jaam-color-palette" value="'
            . esc_attr((string) ($row['hex'] ?? '#111111')) . '">'
            . Fields::rowControls('رنگ ' . ($i + 1)) . '</div>';
    }

    /** @param array{group?:string,key?:string,value?:string} $row */
    private static function specRow(int $i, array $row): string
    {
        $html = '<div class="jaam-repeater-row" data-jaam-row>';
        $num = Fields::faDigits((string) ($i + 1));
        foreach (['group' => 'گروه', 'key' => 'کلید', 'value' => 'مقدار'] as $sub => $label) {
            $id = 'jaam-spec-' . $sub . '-' . $i;
            $html .= '<label for="' . esc_attr($id) . '">'
                . esc_html($label . ' مشخصه ' . $num) . '</label>'
                . '<input id="' . esc_attr($id) . '" name="jaam_meta[_jaam_custom_specs]['
                . $i . '][' . $sub . ']" type="text" value="'
                . esc_attr((string) ($row[$sub] ?? '')) . '">';
        }
        return $html . Fields::rowControls('مشخصه ' . ($i + 1)) . '</div>';
    }
}
