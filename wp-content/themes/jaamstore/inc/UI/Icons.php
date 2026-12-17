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
        $name = isset(self::paths()[$name]) ? $name : strtolower(preg_replace('/(?<=[a-z])(?=[A-Z])|(?<![0-9]x)(?<=[a-z])(?=[0-9])/', '-', $name));
        $body = self::paths()[$name] ?? '';
        if (!$body) {
            return '';
        }
        $size = max(1, min(512, $size));
        $extra = '';
        foreach ($attrs as $key => $value) {
            if (is_scalar($value) && preg_match('/^(class|id|role|aria-[a-z-]+|data-[a-z-]+)$/D', $key)) {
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
    /** Raw SVG bodies for the browser (JaamIcons): the JS side wraps them itself. */
    static function bodies(array $names): array
    {
        $out = [];
        foreach ($names as $name) {
            $key = isset(self::paths()[$name])
                ? $name
                : strtolower(preg_replace('/(?<=[a-z])(?=[A-Z])|(?<![0-9]x)(?<=[a-z])(?=[0-9])/', '-', (string) $name));
            if (isset(self::paths()[$key])) {
                $out[$name] = self::paths()[$key];
            }
        }
        return $out;
    }

    static function all_choices(): array
    {
        $labels = [
            'alert-circle' => 'هشدار',
            'arrow-left' => 'چپ',
            'arrow-right' => 'راست',
            'arrow-right-left' => 'تبادل',
            'arrow-up' => 'بالا',
            'arrow-up-down' => 'مرتب‌سازی',
            'arrow-up-left' => 'بالا چپ',
            'badge-check' => 'تأیید',
            'book-open' => 'کتاب',
            'calendar-days' => 'تقویم',
            'check' => 'تیک',
            'chevron-down' => 'پایین',
            'chevron-left' => 'قبلی',
            'chevron-right' => 'بعدی',
            'chevron-up' => 'بالا',
            'chevrons-left-right' => 'مقایسه',
            'circle-check-big' => 'موفق',
            'clipboard' => 'کلیپ‌بورد',
            'clock-3' => 'ساعت',
            'copy' => 'کپی',
            'corner-down-left' => 'بازگشت',
            'download' => 'دانلود',
            'expand' => 'بزرگنمایی',
            'external-link' => 'پیوند',
            'eye' => 'دیدن',
            'eye-off' => 'پنهان',
            'file-badge' => 'گواهی',
            'folder-archive' => 'پوشه',
            'grid-2x2' => 'شبکه',
            'hash' => 'شناسه',
            'headphones' => 'هدفون',
            'headset' => 'هدست',
            'heart' => 'علاقه',
            'home' => 'خانه',
            'info' => 'اطلاعات',
            'key-round' => 'کلید',
            'laptop' => 'لپتاپ',
            'layers' => 'لایه',
            'layout-grid' => 'چیدمان',
            'list' => 'فهرست',
            'list-filter' => 'فیلتر',
            'loader-circle' => 'انتظار',
            'mail' => 'ایمیل',
            'map-pin' => 'نشانی',
            'menu' => 'منو',
            'minus' => 'کاهش',
            'package-check' => 'بسته',
            'phone' => 'تلفن',
            'plus' => 'افزودن',
            'refresh-ccw' => 'تازه‌سازی',
            'refresh-cw' => 'بروزرسانی',
            'rotate-ccw' => 'چرخش',
            'search' => 'جستجو',
            'search-x' => 'بدون نتیجه',
            'send' => 'ارسال',
            'shield-check' => 'ضمانت',
            'shopping-bag' => 'کیف خرید',
            'shopping-cart' => 'سبد',
            'sliders-horizontal' => 'تنظیمات',
            'smartphone' => 'موبایل',
            'sparkles' => 'درخشش',
            'trash-2' => 'حذف',
            'trending-up' => 'رشد',
            'truck' => 'حمل',
            'type' => 'متن',
            'user-round' => 'کاربر',
            'wallet-cards' => 'کیف پول',
            'wifi' => 'وای‌فای',
            'x' => 'بستن',
            'zap' => 'ویژه',
            'brand' => 'الماس',
            'apple-mark' => 'اپل',
        ];
        $out = [];
        foreach (array_keys(self::paths()) as $name) {
            $out[$name] = ['label' => $labels[$name] ?? $name, 'svg' => self::get($name)];
        }
        return $out;
    }
}
