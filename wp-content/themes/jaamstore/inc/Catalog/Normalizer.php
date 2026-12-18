<?php
namespace JaamStore\Catalog;
final class Normalizer
{
    const FA = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    const DICTIONARY = [
        'پرومکس' => 'pro max',
        'promax' => 'pro max',
        'airpods' => 'airpod',
        'air pods' => 'airpod',
        'ایرپادز' => 'airpod',
        'هندز فری' => 'headphone',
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
    /** Display grouping for phone numbers: ۰۹۱۳ ۸۰۰ ۸۷۶۳ (4-3-4 for 11 digits). */
    static function phone($s)
    {
        $digits = preg_replace('/\D+/', '', self::digits((string) $s)) ?? '';
        if ($digits === '') {
            return self::fa($s);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '09')) {
            $digits = substr($digits, 0, 4) . ' ' . substr($digits, 4, 3) . ' ' . substr($digits, 7, 4);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 0, 3) . ' ' . substr($digits, 3, 4) . ' ' . substr($digits, 7, 4);
        } else {
            $digits = trim(chunk_split($digits, 4, ' '));
        }
        return self::fa($digits);
    }
    /** Latin digits, whitespace removed — safe for tel: hrefs. */
    static function tel($s)
    {
        return str_replace(' ', '', self::digits((string) $s));
    }
    static function toman($price)
    {
        return (float) $price /
            (function_exists('get_woocommerce_currency') && get_woocommerce_currency() === 'IRR' ? 10 : 1);
    }
    static function normalize($s)
    {
        $s = strtr(strtolower(self::digits($s)), ['ى' => 'ی', 'ي' => 'ی', 'ك' => 'ک', 'آ' => 'ا', '‌' => ' ']);
        $s = preg_replace('/[\x{0640}\x{064B}-\x{065F}\x{200D}-\x{200F}]/u', '', $s);
        $s = preg_replace('/(?<=\pL)(?=[a-z])(?<![a-z])|(?<=[a-z])(?=\pL)(?![a-z])/u', ' ', $s);
        $s = preg_replace('/(?<=\pL)(?=\d)|(?<=\d)(?=\pL)/u', ' ', $s);
        $s = trim(preg_replace('/[^\pL\d]+/u', ' ', $s));
        $s = preg_replace_callback(
            '/(?<!\pL)(ایکس|اس|ای|ا) (?=\d)/u',
            fn($m) => ['ایکس' => 'x', 'اس' => 's', 'ای' => 'a', 'ا' => 'a'][$m[1]] . ' ',
            $s,
        );
        $s = preg_replace_callback(
            '/(?<!\pL)(' . implode('|', array_keys(self::DICTIONARY)) . ')(?!\pL)/u',
            fn($m) => self::DICTIONARY[$m[0]],
            $s,
        );
        $s = preg_replace(
            '/(iphone|samsung|galaxy|redmi|note|poco|xiaomi|airpod|macbook)(?=[a-z])/',
            '$1 ',
            $s,
        );
        return strtr($s, [
            'power bank' => 'powerbank',
            'mac book' => 'macbook',
            'air pod' => 'airpod',
            'i phone' => 'iphone',
        ]);
    }
    public static function brand(string $title, string $explicit, array $categories): string
    {
        $title = self::normalize($title);
        $explicit = self::normalize($explicit);
        if (preg_match('/\bmacbook\b/', $title)) return 'apple';
        if (preg_match('/\bmobo\b|(?:^| )موبو(?: |$)/u', $title)) return 'mobo';
        $known = '/\b(apple|iphone|macbook|mobo|samsung|galaxy|xiaomi|redmi|poco|honor|huawei|motorola)\b/';
        foreach ([$explicit, $title, self::normalize(implode(' ', $categories))] as $i => $source) {
            if (preg_match($known, $source, $m)) {
                return match ($m[1]) {
                    'iphone', 'macbook' => 'apple',
                    'galaxy' => 'samsung',
                    'redmi', 'poco' => 'xiaomi',
                    default => $m[1],
                };
            }
            if (!$i && $explicit !== '' && !in_array($explicit, ['ساعت هوشمند','گوشی','لپ تاپ','موبایل'], true)) return $explicit;
        }
        return '';
    }

    /** Keep series with their number: the letter in Samsung is not the A in A56. */
    public static function tokens(string $query): array
    {
        $text = preg_replace('/\b([asx]) (\d+)\b/', '$1_$2', self::normalize($query));
        $tokens = array_filter(explode(' ', $text), 'strlen');
        return array_values(array_unique(str_replace('_', ' ', $tokens)));
    }

    public static function amount($value): ?int
    {
        $value = trim(self::digits($value));
        if (!preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[٬, ][0-9]{3})+)$/uD', $value)) return null;
        $value = str_replace(['٬', ',', ' '], '', $value);
        return preg_match('/^[0-9]{1,15}$/D', $value) ? (int) $value : null;
    }

    static function capacity($s)
    {
        $s = self::normalize(str_replace(['٬', ','], '', self::digits($s)));
        if (!preg_match('/(\d+)\s*(tb|ترا)?/u', $s, $m)) {
            return '';
        }
        $number = (int) $m[1];
        if (!$number || $number > 1000000) {
            return '';
        }
        return (string) ($number * (empty($m[2]) ? 1 : 1024));
    }

    public static function capacities(array $values): array
    {
        $all = [];
        foreach ($values as $value) {
            foreach (preg_split('/[،|\/,]/u', $value) as $part) {
                $capacity = self::capacity($part);
                if ($capacity !== '') {
                    $all[$capacity] = $capacity;
                }
            }
        }
        return array_values($all);
    }

    static function short_name($name, bool $localize = false)
    {
        $title = preg_replace('/^(?:گوشی(?: موبایل)?|موبایل|تلفن همراه)\s+/u', '', trim($name));
        $title = preg_replace(
            '/(?:دو[‌ ]?سیم[ ‌]?کارت|سازگار با دستگاه|\s+(?:حافظه|ظرفیت|رم)\s*[:：]?\s*\d+.*|\s*\|.*|گلوبال.*)/u',
            ' ',
            $title,
        );
        $title = preg_replace('/\s*،?\s+مدل\s+|[“”″"]/u', ' ', $title);
        if ($localize) {
            $words = [
                'iphone' => 'آیفون',
                'galaxy' => 'گلکسی',
                'redmi' => 'ردمی',
                'poco' => 'پوکو',
                'note' => 'نوت',
                'pro' => 'پرو',
                'max' => 'مکس',
                'promax' => 'پرو مکس',
                'ultra' => 'اولترا',
                'plus' => 'پلاس',
                'mini' => 'مینی',
                'lite' => 'لایت',
                'watch' => 'واچ',
                'buds' => 'بادز',
                'air' => 'ایر',
                'macbook' => 'مک‌بوک',
            ];
            $title = preg_replace_callback(
                '/(?<![a-z])(' . implode('|', array_keys($words)) . ')(?![a-z])/i',
                fn($match) => ' ' . $words[strtolower($match[1])] . ' ',
                $title,
            );
            $title = preg_replace('/^(?:اپل|apple)\s+(?=آیفون)/iu', '', $title);
        }
        $title = trim(preg_replace('/\s+/u', ' ', $title));
        return self::fa($title !== '' ? $title : $name);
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
