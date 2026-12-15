<?php
namespace JaamStore\Catalog;
final class Normalizer
{
    const FA = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    const DICTIONARY = [
        'ای فون' => 'iphone',
        'ایفون' => 'iphone',
        'اپل' => 'apple',
        'سامسونگ' => 'samsung',
        'گلکسی' => 'galaxy',
        'شیائومی' => 'xiaomi',
        'شیایومی' => 'xiaomi',
        'شیاومی' => 'xiaomi',
        'ردمی' => 'redmi',
        'پوکو' => 'poco',
        'هانر' => 'honor',
        'انر' => 'honor',
        'هواوی' => 'huawei',
        'هواووی' => 'huawei',
        'موتورولا' => 'motorola',
        'مک بوک' => 'macbook',
        'مکبوک' => 'macbook',
        'ایر پاد' => 'airpod',
        'ایرپاد' => 'airpod',
        'واتچ' => 'watch',
        'واچ' => 'watch',
        'بادز' => 'buds',
        'پاور بانک' => 'powerbank',
        'پاوربانک' => 'powerbank',
        'هندزفری' => 'headphone',
        'هدفون' => 'headphone',
        'پرو' => 'pro',
        'مکس' => 'max',
        'اولترا' => 'ultra',
        'پلاس' => 'plus',
        'مینی' => 'mini',
        'لایت' => 'lite',
        'نوت' => 'note',
        'ایر' => 'air',
    ];
    static function digits($s)
    {
        return str_replace(
            [...self::FA, '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            [...range(0, 9), ...range(0, 9)],
            (string) $s,
        );
    }
    static function fa($s)
    {
        return str_replace(range(0, 9), self::FA, self::digits($s));
    }
    static function toman($price)
    {
        return (float) $price /
            (function_exists('get_woocommerce_currency') && get_woocommerce_currency() === 'IRR' ? 10 : 1);
    }
    static function normalize($s)
    {
        $s = strtr(strtolower(self::digits($s)), ['ى' => 'ی', 'ي' => 'ی', 'ك' => 'ک', 'آ' => 'ا', '‌' => '']);
        $s = preg_replace('/(?<=\pL)(?=\d)|(?<=\d)(?=\pL)/u', ' ', $s);
        $s = trim(preg_replace('/[^\pL\d]+/u', ' ', $s));
        $s = preg_replace_callback(
            '/(?<!\pL)(ایکس|اس|ای) (?=\d)/u',
            fn($m) => ['ایکس' => 'x', 'اس' => 's', 'ای' => 'a'][$m[1]] . ' ',
            $s,
        );
        $s = preg_replace_callback(
            '/(?<!\pL)(' . implode('|', array_keys(self::DICTIONARY)) . ')(?!\pL)/u',
            fn($m) => self::DICTIONARY[$m[0]],
            $s,
        );
        return strtr($s, [
            'power bank' => 'powerbank',
            'mac book' => 'macbook',
            'air pod' => 'airpod',
            'i phone' => 'iphone',
        ]);
    }
    static function capacity($s)
    {
        $s = self::normalize($s);
        if (!preg_match('/\d+/', $s, $m)) {
            return '';
        }
        return (string) ((int) $m[0] * (preg_match('/tb|ترا/u', $s) ? 1024 : 1));
    }
    static function short_name($name)
    {
        return self::fa(
            trim(
                preg_replace(
                    '/\s+/u',
                    ' ',
                    preg_replace(
                        '/^(?:گوشی(?: موبایل)?|تلفن همراه)\s+|دو سیم[ ‌]?کارت|\s+ظرفیت.*|\s+مدل\s+/u',
                        ' ',
                        $name,
                    ),
                ),
            ),
        );
    }
    static function details_summary(array $specs)
    {
        $short = array_filter($specs, fn($v) => $v !== '' && preg_match('/^.{1,55}$/u', $v));
        $out = [];
        foreach (
            [
                'حافظه داخلی|ظرفیت|storage',
                'رم|ram',
                'نمایشگر|صفحه[ ‌]?نمایش',
                'دوربین',
                'باتری',
                'تراشه|پردازنده',
            ]
            as $pattern
        ) {
            foreach ($short as $key => $value) {
                if (preg_match("/$pattern/iu", $key) && !isset($out[$key])) {
                    $out[$key] = $value;
                    break;
                }
            }
        }
        return array_slice($out + $short, 0, 6, true);
    }
}
