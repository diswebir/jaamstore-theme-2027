<?php
namespace JaamStore\Admin;
use JaamStore\UI\Icons;
final class Schema
{
    const TABS = [
        'identity' => 'هویت و فوتر',
        'contact' => 'ارتباط با ما',
        'header' => 'هدر و مگامنو',
        'home' => 'صفحه اصلی',
        'shop' => 'فروشگاه',
        'order' => 'ثبت سفارش',
        'tools' => 'ابزارها',
    ];
    const PALETTE = [
        'مشکی' => '#242630',
        'سرمه‌ای' => '#253c60',
        'تیره' => '#455269',
        'آبی' => '#89bde5',
        'نقره‌ای' => '#c5c8cd',
        'طوسی' => '#9e9e9d',
        'خاکستری' => '#777e84',
        'گرافیت' => '#494a4d',
        'مدادی' => '#4a4a4d',
        'بنفش' => '#b6a4e1',
        'یاسی' => '#d3bbee',
        'صورتی' => '#f9adbf',
        'سبز' => '#80c4a7',
        'زیتونی' => '#909979',
        'طلایی' => '#ddbf83',
        'نارنجی' => '#ee782d',
        'قرمز' => '#c13645',
        'زرد' => '#fbdd62',
        'سفید' => '#f6f6f6',
        'تیتانیوم' => '#b6aa9c',
    ];
    const SECTIONS = [
        'slides' => 'اسلایدر',
        'banners' => 'بنرهای کنار',
        'orbs' => 'دسته‌های سریع',
        'first' => 'ریل اول',
        'decisions' => 'کارت‌های تصمیم',
        'brands' => 'برندها',
        'second' => 'ریل دوم',
        'journal' => 'مجله و مزایا',
    ];
    // Each field is a label, optionally followed by a type and its choices or child schema.
    static function fields($tab)
    {
        $link = ['title' => 'عنوان', 'url' => ['نشانی', 'url']];
        $art = $link + [
            'image' => ['تصویر', 'image'],
            'subtitle' => 'زیرعنوان',
            'button' => 'متن دکمه',
            'icon' => ['نماد', 'icon'],
            'background' => ['پس‌زمینه', 'color'],
        ];
        $cat = ['دسته محصول', 'product_cat'];
        $auto = ['حالت', 'select', ['auto' => 'خودکار', 'manual' => 'دستی']];
        $orb = [
            'استایل گوی',
            'select',
            [
                'orange' => 'نارنجی',
                'air' => 'آبی مک‌بوک',
                'graphite' => 'تیره ساعت',
                'buds' => 'کرم هندزفری',
                'speaker' => 'اسپیکر',
                'battery' => 'باتری',
                'plug' => 'شارژر',
                'blue' => 'آبی',
                'sage' => 'سبز',
                'lilac' => 'یاسی',
            ],
        ];
        $nav = ['پیو‌ندها', 'rows', $link + ['enabled' => ['نمایش', 'check']]];
        $rail = [
            'title' => 'عنوان',
            'icon' => ['نماد', 'icon'],
            'url' => ['مشاهده همه', 'url'],
            'count' => ['تعداد', 'number'],
            'source' => [
                'منبع',
                'select',
                ['featured' => 'ویژه', 'sale' => 'تخفیف', 'latest' => 'جدیدترین موجود', 'manual' => 'دستی'],
            ],
            'category' => $cat,
            'products' => ['کالاهای منتخب', 'rows', ['id' => ['محصول', 'product']]],
        ];
        $map = ['' => 'تشخیص خودکار'];
        if ($tab === 'shop' && function_exists('wc_get_attribute_taxonomies')) {
            foreach (wc_get_attribute_taxonomies() as $a) {
                $map[wc_attribute_taxonomy_name($a->attribute_name)] = $a->attribute_label;
            }
        }
        return match ($tab) {
            'identity' => [
                'name' => 'نام برند',
                'logo' => ['لوگو', 'image'],
                'favicon' => ['فاوآیکون', 'image'],
                'about' => ['درباره فروشگاه', 'area'],
                'copyright' => 'حق نشر',
                'top' => ['بازگشت به بالا', 'check'],
                'show_note' => ['نمایش یادداشت', 'check'],
                'note' => 'یادداشت کاتالوگ',
            ],
            'contact' => [
                'mobile' => 'مشاوره خرید',
                'phone' => 'تلفن ثابت',
                'email' => ['ایمیل', 'email'],
                'address' => 'نشانی',
                'postal' => 'کد پستی',
                'map' => ['مسیریابی', 'url'],
                'social' => ['شبکه‌های اجتماعی', 'rows', $link],
            ],
            'header' => [
                'placeholder' => 'متن جستجو',
                'suggestions' => ['جستجوهای پیشنهادی', 'rows', $link + ['q' => 'عبارت']],
                'desktop' => ['منوی دسکتاپ', 'rows', $nav[2]],
                'mobile' => ['میانبر موبایل', 'rows', $nav[2]],
                'mega' => [
                    'گروه‌های مگامنو',
                    'rows',
                    $link + [
                        'icon' => ['نماد', 'icon'],
                        'mode' => ['چیدمان ستون‌ها', 'select', $auto[2]],
                        'parent' => ['دستهٔ مادر', 'product_cat'],
                        'columns' => [
                            'ستون‌ها',
                            'rows',
                            [
                                'title' => 'عنوان ستون',
                                'links' => [
                                    'لینک‌ها',
                                    'rows',
                                    $link + ['category' => $cat, 'page' => ['برگه', 'page']],
                                ],
                            ],
                        ],
                        'badge' => 'برچسب کارت',
                        'promo' => 'عنوان کارت',
                        'image' => ['تصویر کارت', 'image'],
                        'style' => [
                            'طرح کارت',
                            'select',
                            [
                                'promo-phones' => 'موبایل',
                                'promo-gear' => 'جانبی',
                                'promo-mac' => 'مک',
                                'promo-used' => 'کارکرده',
                                'promo-journal' => 'مجله',
                            ],
                        ],
                        'destination' => ['مقصد کارت', 'url'],
                    ],
                ],
            ],
            'home' => [
                'sections' => [
                    'ترتیب و نمایش',
                    'rows',
                    ['key' => ['بخش', 'select', self::SECTIONS], 'enabled' => ['فعال', 'check']],
                ],
                'slides' => ['اسلایدها', 'rows', $art],
                'banners' => ['بنرهای بالا و پایین', 'rows', $art + ['mobile' => 'عنوان موبایل']],
                'orb_mode' => ['منبع گوی‌ها', 'select', $auto[2]],
                'orbs' => [
                    'گوی‌ها',
                    'rows',
                    $art + ['category' => $cat, 'style' => $orb, 'cord' => ['کابل', 'check']],
                ],
                'first' => ['ریل اول', 'group', $rail],
                'decisions' => ['کارت‌های تصمیم', 'rows', $art],
                'parent' => ['دسته مادر برندها', 'product_cat'],
                'brands' => ['برندهای دستی', 'rows', ['category' => $cat]],
                'second' => ['ریل دوم', 'group', $rail],
                'journal' => [
                    'مجله',
                    'group',
                    ['title' => 'عنوان', 'count' => ['تعداد', 'number'], 'category' => ['موضوع', 'category']],
                ],
                'benefits' => ['مزایا', 'rows', $art],
            ],
            'shop' => [
                'brand' => ['برند', 'select', $map + ['category' => 'دسته‌بندی']],
                'storage' => ['حافظه', 'select', $map],
                'ram' => ['رم', 'select', $map],
                'color' => ['رنگ', 'select', $map],
                'groups' => [
                    'گروه‌های مشخصات',
                    'rows',
                    ['title' => 'عنوان', 'keys' => 'نام یا نامک ویژگی‌ها با ویرگول'],
                ],
                'category' => $cat,
                'limit' => ['ردیف در صفحه', 'number'],
                'banner' => 'بنر قیمت روز',
            ],
            'order' => [
                'mode' => ['روش سفارش', 'select', ['request' => 'درخواست تماس', 'online' => 'درگاه ووکامرس']],
                'help' => 'راهنمای خرید',
                'shipping' => 'هزینه ارسال',
                'success' => 'پیام موفقیت',
            ],
            'product' => [
                'short_name' => 'نام کوتاه کارت',
                'caption' => 'زیرعنوان',
                'price_mode' => ['قیمت', 'select', ['auto' => 'خودکار', 'call' => 'استعلام تلفنی']],
                'colors' => ['رنگ‌ها', 'rows', ['name' => 'نام رنگ', 'hex' => ['رنگ', 'color']]],
                'warranty' => 'گارانتی',
                'in_box' => 'اقلام همراه',
                'custom_specs' => [
                    'مشخصات فنی',
                    'rows',
                    ['group' => 'گروه', 'key' => 'ویژگی', 'value' => 'مقدار'],
                ],
            ],
            'product_cat' => [
                'cat_art' => ['تصویر گوی', 'image'],
                'orb_style' => $orb,
                'cord' => ['کابل مکمل', 'check'],
                'fallback_img' => ['عکس جایگزین', 'image'],
                'short_label' => 'عنوان کوتاه',
                'quick' => ['گوی صفحه اصلی', 'check'],
                'position' => ['ترتیب', 'number'],
            ],
            'post' => [
                'is_featured_post' => ['مقاله ویژه', 'check'],
                'menu_short_title' => 'عنوان مگامنو',
                'reading_time' => ['دقیقه مطالعه', 'number'],
                'enable_toc' => ['فهرست مطالب', 'check'],
            ],
            'faq' => [
                'faq' => [
                    'بخش‌ها',
                    'rows',
                    [
                        'title' => 'عنوان بخش',
                        'questions' => ['پرسش‌ها', 'rows', ['title' => 'پرسش', 'answer' => ['پاسخ', 'rich']]],
                    ],
                ],
            ],
            'terms' => [
                'notice' => 'هشدار',
                'clauses' => ['بندها', 'rows', ['title' => 'سرفصل', 'body' => ['متن', 'rich']]],
            ],
            'licenses' => [
                'license_title' => 'عنوان کارت',
                'description' => ['توضیح', 'area'],
                'licenses' => [
                    'مجوزها',
                    'rows',
                    [
                        'title' => 'عنوان',
                        'html' => ['کد نشان (لینک و تصویر)', 'badge'],
                        'image' => ['تصویر', 'image'],
                    ],
                ],
            ],
            'contact_page' => [
                'store_image' => ['تصویر فروشگاه', 'image'],
                'iframe' => ['کد نقشه HTTPS', 'frame'],
                'channels' => ['راه‌های ارتباطی', 'rows', $link + ['text' => 'توضیح']],
            ],
            default => [],
        };
    }
    static function defaults($tab)
    {
        $art = fn($file) => get_theme_file_uri("assets/images/store/$file.webp");
        switch ($tab) {
            case 'identity':
                return [
                    'name' => 'جم استور',
                    'top' => true,
                    'about' => 'فروشگاه آنلاین و حضوری تلفن همراه و لوازم جانبی در اصفهان.',
                    'copyright' => 'تمام حقوق برای جم استور محفوظ است.',
                    'show_note' => true,
                    'note' => 'برای تأیید قیمت روز و موجودی تماس بگیرید.',
                ];
            case 'contact':
                return [
                    'mobile' => '09138008763',
                    'phone' => '03132245500',
                    'email' => 'hamrahjaam@gmail.com',
                    'address' => 'اصفهان، خیابان فردوسی، جنب بانک صادرات، فروشگاه همراه جم، پلاک ۷۷',
                    'social' => [['title' => 'اینستاگرام', 'url' => 'https://instagram.com/jaamstore.ir']],
                ];
            case 'header':
                $d = ['placeholder' => 'جستجو در جم استور'];
                foreach (['آیفون ۱۷', 'سامسونگ A56', 'ردمی نوت', 'مک‌بوک ایر', 'ایرپاد'] as $q) {
                    $d['suggestions'][] = ['title' => $q, 'q' => $q];
                }
                foreach (
                    [
                        'categories' => 'دسته‌بندی کالاها',
                        'shop' => 'فروشگاه',
                        'daily-price' => 'لیست قیمت',
                        'compare' => 'مقایسه محصولات',
                    ]
                    as $slug => $title
                ) {
                    $d['desktop'][] = ['title' => $title, 'url' => '/' . $slug, 'enabled' => true];
                }
                $d['mobile'] = $d['desktop'];
                foreach (
                    [
                        ['گوشی موبایل', 'smartphone', 'phones', 'phones'],
                        ['لوازم جانبی', 'headphones', 'gear', 'gear'],
                        ['مک‌بوک اپل', 'laptop', 'mac', 'air'],
                        ['گوشی کارکرده', 'refresh-cw', 'used', 'blue'],
                        ['مجله جم', 'book-open', 'journal', 'studio'],
                    ]
                    as [$title, $icon, $style, $file]
                ) {
                    $d['mega'][] = compact('title', 'icon') + [
                        'style' => 'promo-' . $style,
                        'image' => $art($file),
                        'promo' => $title,
                        'mode' => 'auto',
                        'url' => $style === 'journal' ? '/blog' : '/shop',
                    ];
                }
                return $d;
            case 'home':
                $d = ['orb_mode' => 'auto', 'journal' => ['title' => 'تازه‌های مجله جم', 'count' => 3]];
                foreach (self::SECTIONS as $key => $label) {
                    $d['sections'][] = ['key' => $key, 'enabled' => true];
                }
                foreach (
                    [
                        [
                            'آیفون ۱۷ پرو مکس',
                            'دوربین ۴۸ مگاپیکسلی، نمایشگر ۶٫۹ اینچی',
                            'studio',
                            'apple-mark',
                            '/shop?q=iphone17',
                        ],
                        [
                            'مک‌بوک ایر',
                            'مدل‌ها را بر اساس حافظه و تراشه بررسی کنید',
                            'air',
                            'apple-mark',
                            '/shop?q=macbook',
                        ],
                        [
                            'گوشی‌های سامسونگ',
                            'از سری اقتصادی تا پرچم‌داران گلکسی',
                            'galaxy',
                            'smartphone',
                            '/shop?q=samsung',
                        ],
                        [
                            'مقایسه هوشمند',
                            'قیمت و مشخصات چهار محصول در یک نگاه',
                            'phones',
                            'arrow-right-left',
                            '/compare',
                        ],
                    ]
                    as [$title, $subtitle, $file, $icon, $url]
                ) {
                    $d['slides'][] = compact('title', 'subtitle', 'icon', 'url') + [
                        'image' => $art($file),
                        'button' => $file === 'phones' ? 'شروع مقایسه' : 'مشاهده مدل‌ها',
                    ];
                }
                $d['banners'] = [
                    [
                        'title' => 'هدفون و هندزفری',
                        'mobile' => 'ایرپاد',
                        'image' => $art('max'),
                        'url' => '/shop?q=هدفون',
                    ],
                    [
                        'title' => 'ساعت هوشمند',
                        'mobile' => 'ساعت',
                        'image' => $art('ultra'),
                        'url' => '/shop?q=watch',
                    ],
                ];
                $d['decisions'] = [
                    ['title' => 'مقایسه محصولات', 'image' => $art('phones'), 'url' => '/compare'],
                    ['title' => 'لیست قیمت موبایل', 'image' => $art('orange'), 'url' => '/daily-price'],
                ];
                foreach (
                    ['first' => 'پیشنهادهای ویژه جم', 'second' => 'لوازم جانبی منتخب']
                    as $key => $title
                ) {
                    $d[$key] = [
                        'title' => $title,
                        'icon' => $key === 'first' ? 'zap' : 'headphones',
                        'source' => 'featured',
                        'count' => 10,
                        'url' => '/shop',
                    ];
                }
                foreach (
                    [
                        ['truck', 'ارسال به سراسر ایران', 'پست یا تیپاکس', '/faq'],
                        ['shield-check', 'ضمانت اصالت کالا', 'شرایط گارانتی و بازگشت', '/terms'],
                        ['headset', 'مشاوره تخصصی', 'راهنمایی قبل از خرید', '/contact'],
                        ['wallet-cards', 'پیگیری سفارش', 'بررسی وضعیت درخواست', '/tracing'],
                    ]
                    as [$icon, $title, $subtitle, $url]
                ) {
                    $d['benefits'][] = compact('icon', 'title', 'subtitle', 'url');
                }
                return $d;
            case 'shop':
                $d = ['limit' => 100, 'banner' => 'لیست قیمت روز موبایل'];
                foreach (
                    [
                        'صفحه‌نمایش و طراحی' => 'نمایشگر،صفحه نمایش،ابعاد،وزن،رنگ',
                        'سخت‌افزار و حافظه' => 'رم،حافظه،ظرفیت،تراشه،پردازنده،ram،storage',
                        'دوربین' => 'دوربین،camera',
                        'باتری و شارژ' => 'باتری،شارژ',
                        'ارتباطات و امکانات' => 'شبکه،وای فای،بلوتوث،سیم کارت',
                    ]
                    as $title => $keys
                ) {
                    $d['groups'][] = compact('title', 'keys');
                }
                return $d;
            case 'order':
                return [
                    'mode' => 'request',
                    'help' => 'برای مشاوره خرید تماس بگیرید.',
                    'shipping' => 'هماهنگی هنگام تأیید سفارش',
                    'success' => 'درخواست شما ثبت شد.',
                ];
            case 'post':
                return ['enable_toc' => true];
            case 'licenses':
                return ['license_title' => 'مجوزهای شرکت همراه جم اسپادانا'];
            case 'contact_page':
                return ['store_image' => $art('gear')];
            default:
                return [];
        }
    }
    static function clean(array $fields, array $data)
    {
        $out = [];
        foreach ($fields as $key => $field) {
            $type = is_array($field) ? $field[1] : 'text';
            $v = $data[$key] ?? '';
            if ($type === 'rows' || $type === 'group') {
                $rows = is_array($v) ? $v : [];
                $out[$key] =
                    $type === 'rows'
                        ? array_map(
                            fn($r) => self::clean($field[2], $r),
                            array_values(array_filter($rows, 'is_array')),
                        )
                        : self::clean($field[2], $rows);
                continue;
            }
            $v = is_scalar($v) ? (string) $v : '';
            $out[$key] = match ($type) {
                'select' => array_key_exists($v, $field[2]) ? $v : array_key_first($field[2]),
                'icon' => Icons::get($v) !== '' ? $v : '',
                'check' => (bool) $v,
                'product', 'product_cat', 'category', 'page', 'number' => absint(\JaamStore\Catalog\Normalizer::digits($v)),
                'email' => sanitize_email($v),
                'color' => sanitize_hex_color($v) ?: '',
                'url', 'image' => esc_url_raw($v, ['http', 'https']),
                'area' => sanitize_textarea_field($v),
                'rich' => wp_kses_post($v),
                'badge' => wp_kses(
                    $v,
                    [
                        'a' => ['href' => true, 'referrerpolicy' => true, 'target' => true],
                        'img' => ['src' => true, 'alt' => true, 'referrerpolicy' => true, 'id' => true],
                    ],
                    ['https'],
                ),
                'frame' => self::frame($v),
                default => sanitize_text_field($v),
            };
        }
        return $out;
    }
    static function frame($html)
    {
        $tag = new \WP_HTML_Tag_Processor($html);
        if (!$tag->next_tag('iframe')) {
            return '';
        }
        $url = (string) $tag->get_attribute('src');
        if (!preg_match('~^https://(?:[a-z0-9-]+\.)*(?:google\.com|neshan\.org|balad\.ir)/~i', $url)) {
            return '';
        }
        return '<iframe sandbox="allow-scripts allow-same-origin" loading="lazy" src="' .
            esc_url($url) .
            '" title="نقشه"></iframe>';
    }
}
