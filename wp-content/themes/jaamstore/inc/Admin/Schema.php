<?php
declare(strict_types=1);
namespace JaamStore\Admin;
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
    public static function fields(string $tab): array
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
                'empty_note' => ['نمایش «بدون محصول»', 'check'],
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
                        'bar' => ['نمایش در نوار منو', 'check'],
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
                'decisions' => ['کارت‌های تصمیم', 'rows', $art + ['pair'=>['تصویر دوم','image']]],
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
                'per_page' => ['محصول در هر صفحه فروشگاه','number'],
                'facets' => ['فیلترهای ویژگی اضافی','rows',['attribute'=>['ویژگی ووکامرس','select',$map]]],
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
    use SchemaDefaults, SchemaClean, SchemaFrame;
}
