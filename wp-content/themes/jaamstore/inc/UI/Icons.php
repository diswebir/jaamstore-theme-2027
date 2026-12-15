<?php
namespace JaamStore\UI;
use JaamStore\Bootstrap;
final class Icons
{
    private static function paths()
    {
        static $data;
        return $data ??= json_decode(file_get_contents(__DIR__ . '/icons.json'), true);
    }
    static function get(string $name, int $size = 20, array $attrs = []): string
    {
        $name = strtolower(preg_replace('/([a-z])([A-Z0-9])/', '$1-$2', $name));
        $body = self::paths()[$name] ?? '';
        if (!$body) {
            return '';
        }
        $extra = '';
        foreach ($attrs as $key => $value) {
            if (preg_match('/^(class|id|role|aria-[a-z-]+|data-[a-z-]+)$/D', $key)) {
                $extra .= ' ' . $key . '="' . esc_attr($value) . '"';
            }
        }
        if ($name === 'brand' && ($logo = Bootstrap::settings('identity')['logo'] ?? '')) {
            return '<img alt="" width="' . $size . '" src="' . esc_url($logo) . '"' . $extra . '>';
        }
        $view = match ($name) {
            'brand' => '54 48',
            'apple-mark' => '36 42',
            default => '24 24',
        };
        $fill = $name === 'apple-mark' ? 'currentColor' : 'none';
        $stroke = $view === '24 24' ? 'currentColor' : 'none';
        if (!isset($attrs['aria-hidden']) && !isset($attrs['aria-label'])) {
            $extra .= ' aria-hidden="true"';
        }
        return "<svg width=\"$size\" height=\"$size\" viewBox=\"0 0 $view\" fill=\"$fill\" stroke=\"$stroke\" stroke-width=\"1.85\" stroke-linecap=\"round\" stroke-linejoin=\"round\"$extra>$body</svg>";
    }
    static function all_choices(): array
    {
        $labels = explode(
            '|',
            'هشدار|چپ|راست|تبادل|بالا|مرتب‌سازی|بالا چپ|تأیید|کتاب|تقویم|تیک|پایین|قبلی|بعدی|بالا|مقایسه|موفق|کلیپ‌بورد|ساعت|کپی|بازگشت|دانلود|بزرگنمایی|پیوند|دیدن|پنهان|گواهی|پوشه|شبکه|شناسه|هدفون|هدست|علاقه|خانه|اطلاعات|کلید|لپتاپ|لایه|چیدمان|فهرست|فیلتر|انتظار|ایمیل|نشانی|منو|کاهش|بسته|تلفن|افزودن|تازه‌سازی|بروزرسانی|چرخش|جستجو|بدون نتیجه|ارسال|ضمانت|کیف خرید|سبد|تنظیمات|موبایل|درخشش|حذف|رشد|حمل|متن|کاربر|کیف پول|وای‌فای|بستن|ویژه|الماس|اپل',
        );
        $out = [];
        foreach (array_keys(self::paths()) as $i => $name) {
            $out[$name] = ['label' => $labels[$i] ?? $name, 'svg' => self::get($name)];
        }
        return $out;
    }
}
