<?php
declare(strict_types=1);

namespace JaamStore\Admin\Metabox;

/**
 * Product-category term fields (JS-P2-T33, T34): orb artwork/style,
 * fallback image, short label, homepage orb toggle/order + preview.
 * Rendered in both add and edit term forms; core stores the meta.
 */
final class Category
{
    /** Studio artwork presets shipped with the theme (assets/images/store). */
    public const ART_PRESETS = [
        'orange.webp', 'air.webp', 'max.webp', 'blue.webp', 'galaxy.webp',
        'graphite.webp', 'buds.webp', 'a57.webp', 'battery.webp',
        'cord.webp', 'gear.webp', 'lilac.webp', 'midnight.webp',
        'note.webp', 'phones.webp', 'plug.webp', 'redmi.webp',
        'sage.webp', 'sky.webp', 'speaker.webp', 'tower.webp', 'ultra.webp',
        // 23rd refrence store image: derivative only (T62).
        'studio-640.webp',
    ];

    public const ORB_STYLES = [
        'default' => 'پیش‌فرض', 'orange' => 'نارنجی موبایل',
        'blue' => 'آبی مک‌بوک', 'dark' => 'تیره ساعت',
        'cream' => 'کرم هندزفری', 'green' => 'سبز', 'lilac' => 'یاسی',
    ];

    /**
     * @param array<string,mixed> $values decoded values by meta key
     * @param array<string,string[]> $errors
     * @param string[] $warnings
     */
    public static function render(array $values, array $errors = [], array $warnings = []): string
    {
        $err = static fn (string $key): array => $errors[$key] ?? [];
        $style = (string) ($values['_jaam_orb_style'] ?? 'default');
        $art = is_array($values['_jaam_cat_art'] ?? null) ? $values['_jaam_cat_art'] : null;

        $html = '<div class="jaam-metabox">' . Fields::nonce() . Fields::summary($errors, $warnings);
        $html .= Fields::image('_jaam_cat_art', 'تصویر گرافیکی دسته (گوی)', $art, [
            'presets' => self::ART_PRESETS, 'errors' => $err('_jaam_cat_art'),
            'hint' => 'از رسانه انتخاب کنید یا یکی از آرت‌ورک‌های آماده را برگزینید.',
        ]);
        $html .= Fields::select('_jaam_orb_style', 'استایل پس‌زمینه گوی', $style, self::ORB_STYLES, [
            'errors' => $err('_jaam_orb_style'),
        ]);
        $html .= Fields::checkbox('_jaam_orb_cord', 'سیم مکمل شارژر روی گوی باشد',
            !empty($values['_jaam_orb_cord']), ['errors' => $err('_jaam_orb_cord')]);
        $html .= Fields::image(
            '_jaam_fallback_img',
            'تصویر پیش‌فرض محصولات بدون عکس',
            is_array($values['_jaam_fallback_img'] ?? null) ? $values['_jaam_fallback_img'] : null,
            [
                'errors' => $err('_jaam_fallback_img'),
                'hint' => 'اگر دسته فرزند خالی باشد، از دسته مادر به ارث می‌رسد.',
            ]
        );
        $html .= Fields::text('_jaam_short_label', 'عنوان کوتاه', (string) ($values['_jaam_short_label'] ?? ''), [
            'max' => 32, 'errors' => $err('_jaam_short_label'),
            'hint' => 'اختیاری؛ خالی یعنی حذف خودکار پیشوند «گوشی ».',
        ]);
        $html .= Fields::checkbox('_jaam_show_in_orbs', 'نمایش در گوی‌های صفحه اصلی',
            !empty($values['_jaam_show_in_orbs']), ['errors' => $err('_jaam_show_in_orbs')]);
        $order = $values['_jaam_orb_order'] ?? null;
        $html .= Fields::text('_jaam_orb_order', 'ترتیب نمایش گوی',
            null === $order ? '' : (string) $order, [
                'type' => 'number', 'errors' => $err('_jaam_orb_order'),
                'hint' => 'عدد کوچک‌تر جلوتر است؛ ترتیب مساوی با نام دسته حل می‌شود.',
            ]);
        // Orb preview (JS-P2-T34): style class + label + the
        // chosen artwork file name (preset, else attachment URL
        // basename, else an honest empty label).
        $artId = (int) ($art['id'] ?? 0);
        $fileName = '' !== (string) ($art['preset'] ?? '')
            ? basename((string) $art['preset'])
            : ($artId > 0 && function_exists('wp_get_attachment_url')
                ? basename((string) (wp_get_attachment_url($artId) ?: '')) : '');
        $html .= '<div class="jaam-orb-preview jaam-orb--' . esc_attr($style)
            . '" data-jaam-orb-preview aria-hidden="true"><span>'
            . esc_html((string) (($values['_jaam_short_label'] ?? '') ?: 'گوی دسته')) . '</span></div>'
            . '<p class="description" data-jaam-orb-filename>نام فایل گوی: '
            . '<span dir="ltr">' . esc_html('' !== $fileName ? $fileName : 'بدون تصویر')
            . '</span></p>';
        return $html . '</div>';
    }
}
