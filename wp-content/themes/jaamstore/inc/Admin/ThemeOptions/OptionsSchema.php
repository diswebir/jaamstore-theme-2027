<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

final class OptionsSchema
{
    public const KEY = 'jaamstore_options';
    public const TABS = [
        'brand' => 'هویت و تنظیمات عمومی',
        'contact' => 'تماس و شبکه‌ها',
        'header' => 'هدر و مگامنو',
        'home' => 'صفحه اصلی',
        'shop' => 'فروشگاه و ویژگی‌ها',
        'orders' => 'ثبت و پیگیری سفارش',
        'tools' => 'ابزارها و پشتیبان‌گیری',
    ];
    public static function tabs(): array
    {
        return array_map(static fn($label) => translate($label, 'jaamstore'), self::TABS);
    }
    public const ORBS = [
        'orange' => 'نارنجی موبایل',
        'air' => 'آبی مک‌بوک',
        'graphite' => 'تیره ساعت',
        'buds' => 'کرم هندزفری',
        'speaker' => 'اسپیکر',
        'battery' => 'پاوربانک',
        'plug' => 'شارژر',
        'blue' => 'آبی',
        'sage' => 'سبز',
        'lilac' => 'یاسی',
    ];
    public const COLORS = [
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

    // Rules are choices on selects and nested field definitions on containers.
    public static function fields(): array
    {
        static $schema;
        if (isset($schema)) {
            return $schema;
        }
        $attributes = [];
        if (function_exists('wc_get_attribute_taxonomies')) {
            foreach (wc_get_attribute_taxonomies() as $attr) {
                $attributes[wc_attribute_taxonomy_name($attr->attribute_name)] =
                    $attr->attribute_label ?: $attr->attribute_name;
            }
        }
        $mapping = ['auto' => 'تشخیص خودکار'] + $attributes;
        $groups = ['صفحه‌نمایش و طراحی', 'سخت‌افزار و حافظه', 'دوربین', 'باتری و شارژ', 'ارتباطات و امکانات'];
        return $schema = [
            'brand' => [
                'journal_subtitle' => ['label'=>__('زیرعنوان مجله','jaamstore'),'type'=>'area'],
                'name' => ['label' => __('نام برند', 'jaamstore'), 'type' => 'text', 'initial' => 'جم استور'],
                'logo' => ['label' => __('لوگو • خالی برای لوگوی پیش‌فرض', 'jaamstore'), 'type' => 'image'],
                'favicon' => ['label' => __('نماد سایت', 'jaamstore'), 'type' => 'image'],
                'about' => ['label' => __('درباره فروشگاه', 'jaamstore'), 'type' => 'area'],
                'copyright' => [
                    'label' => __('کپی‌رایت', 'jaamstore'),
                    'type' => 'area',
                    'initial' => 'تمامی حقوق برای جم استور محفوظ است.',
                ],
                'back_top' => [
                    'label' => __('بازگشت به بالا', 'jaamstore'),
                    'type' => 'toggle',
                    'initial' => true,
                ],
                'show_note' => [
                    'label' => __('نمایش یادداشت کاتالوگ', 'jaamstore'),
                    'type' => 'toggle',
                    'initial' => true,
                ],
                'note' => [
                    'label' => __('یادداشت کاتالوگ', 'jaamstore'),
                    'type' => 'area',
                    'initial' => 'برای اطلاع از قیمت روز و موجودی کالا با فروشگاه تماس بگیرید.',
                ],
            ],
            'contact' => [
                'mobile' => ['label' => __('موبایل مشاوره', 'jaamstore'), 'type' => 'tel'],
                'phone' => ['label' => __('تلفن دفتر فروش', 'jaamstore'), 'type' => 'tel'],
                'email' => ['label' => __('ایمیل', 'jaamstore'), 'type' => 'email'],
                'address' => ['label' => __('نشانی', 'jaamstore'), 'type' => 'area'],
                'postal' => ['label' => __('کد پستی', 'jaamstore'), 'type' => 'tel'],
                'map' => ['label' => __('مسیریابی گوگل', 'jaamstore'), 'type' => 'url'],
                'instagram' => ['label' => __('اینستاگرام', 'jaamstore'), 'type' => 'url'],
                'telegram' => ['label' => __('تلگرام', 'jaamstore'), 'type' => 'url'],
                'whatsapp' => ['label' => __('واتساپ', 'jaamstore'), 'type' => 'url'],
                'eitaa' => ['label' => __('ایتا', 'jaamstore'), 'type' => 'url'],
                'rubika' => ['label' => __('روبیکا', 'jaamstore'), 'type' => 'url'],
            ],
            'header' => self::header(),
            'home' => self::home(),
            'shop' => [
                'page_size'=>['label'=>__('محصولات هر صفحه','jaamstore'),'type'=>'count','initial'=>24],
                'filters'=>['label'=>__('فیلترهای ویژگی','jaamstore'),'type'=>'multi','initial'=>[],'rules'=>$attributes],
                'brand' => [
                    'label' => __('برند', 'jaamstore'),
                    'type' => 'select',
                    'initial' => 'auto',
                    'rules' => $mapping + ['category' => 'دسته‌بندی'],
                ],
                'storage' => [
                    'label' => __('حافظه داخلی', 'jaamstore'),
                    'type' => 'select',
                    'initial' => 'auto',
                    'rules' => $mapping,
                ],
                'ram' => [
                    'label' => __('رم', 'jaamstore'),
                    'type' => 'select',
                    'initial' => 'auto',
                    'rules' => $mapping,
                ],
                'color' => [
                    'label' => __('رنگ‌بندی', 'jaamstore'),
                    'type' => 'select',
                    'initial' => 'auto',
                    'rules' => $mapping,
                ],
                'groups' => [
                    'label' => __('گروه‌های مشخصات فنی', 'jaamstore'),
                    'type' => 'rows',
                    'initial' => array_map(fn($title) => compact('title'), $groups),
                    'rules' => [
                        'title' => ['label' => __('عنوان گروه', 'jaamstore')],
                        'attributes' => [
                            'label' => __('ویژگی‌های گروه', 'jaamstore'),
                            'type' => 'multi',
                            'initial' => [],
                            'rules' => $attributes,
                        ],
                    ],
                ],
                'daily_category' => ['label' => __('دسته لیست قیمت', 'jaamstore'), 'type' => 'product_cat'],
                'daily_count' => [
                    'label' => __('ردیف در صفحه', 'jaamstore'),
                    'type' => 'count',
                    'initial' => 100,
                ],
                'daily_banner' => [
                    'label' => __('بنر لیست قیمت', 'jaamstore'),
                    'type' => 'area',
                    'initial' => 'لیست قیمت روز موبایل',
                ],
            ],
            'orders' => [
                'mode' => [
                    'label' => __('روش ثبت سفارش', 'jaamstore'),
                    'type' => 'select',
                    'initial' => 'inquiry',
                    'rules' => [
                        'inquiry' => 'درخواست استعلام و تأیید تلفنی',
                        'online' => 'پرداخت آنلاین ووکامرس',
                    ],
                ],
                'guide' => [
                    'label' => __('راهنمای خرید', 'jaamstore'),
                    'type' => 'area',
                    'initial' => 'قبل از ثبت سفارش قیمت و موجودی را استعلام کنید.',
                ],
                'shipping' => [
                    'label' => __('هزینه ارسال', 'jaamstore'),
                    'type' => 'area',
                    'initial' => 'هزینه ارسال هنگام تأیید سفارش اعلام می‌شود.',
                ],
                'success' => [
                    'label' => __('پیام موفقیت', 'jaamstore'),
                    'type' => 'area',
                    'initial' => 'درخواست شما با موفقیت ثبت شد.',
                ],
                'tracking' => [
                    'label' => __('راهنمای پیگیری', 'jaamstore'),
                    'type' => 'area',
                    'initial' => 'کد پیگیری و شماره موبایل خود را وارد کنید.',
                ],
            ],
        ];
    }

    private static function header(): array
    {
        $link = [
            'post' => ['label' => __('مقاله', 'jaamstore'), 'type' => 'post'],
            'title' => ['label' => __('عنوان', 'jaamstore')],
            'category' => ['label' => __('دسته', 'jaamstore'), 'type' => 'product_cat'],
            'page' => ['label' => __('برگه', 'jaamstore'), 'type' => 'page'],
            'url' => ['label' => __('لینک یا فیلتر سفارشی', 'jaamstore'), 'type' => 'url'],
        ];
        $groups = [
            ['title' => 'محصولات', 'icon' => 'layout-grid', 'mode' => 'roots'],
            ['title' => 'مجله جم', 'icon' => 'book-open', 'mode' => 'journal', 'style' => 'promo-journal'],
        ];
        $routes = [
            'categories' => 'دسته‌بندی کالاها',
            'shop' => 'فروشگاه',
            'daily-price' => 'لیست قیمت',
            'compare' => 'مقایسه محصولات',
            'blog' => 'مجله جم',
        ];
        $nav = array_map(
            fn($route, $title) => compact('route', 'title'),
            array_keys($routes),
            array_values($routes),
        );
        $navFields =
            [
                'enabled' => ['label' => __('نمایش', 'jaamstore'), 'type' => 'toggle', 'initial' => true],
                'route' => [
                    'label' => __('مسیر پیش‌فرض', 'jaamstore'),
                    'type' => 'select',
                    'initial' => '',
                    'rules' => ['' => 'سفارشی'] + $routes,
                ],
            ] + $link;
        return [
            'placeholder' => [
                'label' => __('متن جستجو', 'jaamstore'),
                'type' => 'text',
                'initial' => 'جستجو در محصولات، برندها و دسته‌بندی‌ها…',
            ],
            'suggestions' => [
                'label' => __('جستجوهای پیشنهادی', 'jaamstore'),
                'type' => 'rows',
                'initial' => array_map(fn($t) => ['title' => $t, 'query' => $t], [
                    'آیفون ۱۷',
                    'سامسونگ A56',
                    'ردمی نوت',
                    'مک‌بوک ایر',
                    'ایرپاد',
                ]),
                'rules' => [
                    'title' => ['label' => __('عنوان', 'jaamstore')],
                    'query' => ['label' => __('عبارت جستجو', 'jaamstore')],
                    'url' => ['label' => __('لینک جایگزین', 'jaamstore'), 'type' => 'url'],
                ],
            ],
            'desktop' => [
                'label' => __('منوی دسکتاپ', 'jaamstore'),
                'type' => 'rows',
                'initial' => $nav,
                'rules' => $navFields,
            ],
            'mobile' => [
                'label' => __('میانبرهای موبایل • چهار مقصد فعال نخست', 'jaamstore'),
                'type' => 'rows',
                'initial' => array_slice($nav, 0, 4),
                'rules' => $navFields,
            ],
            'show_empty' => [
                'label' => __('برچسب بدون محصول', 'jaamstore'),
                'type' => 'toggle',
                'initial' => true,
            ],
            'mega' => [
                'label' => __('گروه‌های مگامنو', 'jaamstore'),
                'type' => 'rows',
                'initial' => $groups,
                'rules' => [
                    'title' => ['label' => __('عنوان گروه', 'jaamstore')],
                    'icon' => ['label' => __('آیکون', 'jaamstore'), 'type' => 'icon'],
                    'url' => ['label' => __('مشاهده همه', 'jaamstore'), 'type' => 'url'],
                    'mode' => [
                        'label' => __('چیدمان', 'jaamstore'),
                        'type' => 'select',
                        'initial' => 'auto',
                        'rules' => [
                            'roots' => 'دسته‌های اصلی',
                            'auto' => 'از زیردسته‌ها',
                            'manual' => 'ستون‌های دستی',
                            'journal' => 'تازه‌های مجله',
                        ],
                    ],
                    'topic' => ['label' => __('موضوع مقالات', 'jaamstore'), 'type' => 'category'],
                    'parent' => ['label' => __('دسته مادر', 'jaamstore'), 'type' => 'product_cat'],
                    'columns' => [
                        'label' => __('ستون‌های دستی', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [],
                        'rules' => [
                            'title' => ['label' => __('عنوان ستون', 'jaamstore')],
                            'links' => [
                                'label' => __('پیوندها', 'jaamstore'),
                                'type' => 'rows',
                                'initial' => [],
                                'rules' => $link,
                            ],
                        ],
                    ],
                    'badge' => ['label' => __('برچسب پرومو', 'jaamstore')],
                    'promo' => ['label' => __('عنوان پرومو', 'jaamstore')],
                    'image' => ['label' => __('تصویر پرومو', 'jaamstore'), 'type' => 'image'],
                    'style' => [
                        'label' => __('رنگ پرومو', 'jaamstore'),
                        'type' => 'select',
                        'initial' => 'promo-phones',
                        'rules' => [
                            'promo-phones' => 'موبایل',
                            'promo-gear' => 'لوازم جانبی',
                            'promo-mac' => 'مک',
                            'promo-used' => 'کارکرده',
                            'promo-journal' => 'مجله',
                        ],
                    ],
                    'target' => ['label' => __('مقصد پرومو', 'jaamstore'), 'type' => 'url'],
                ],
            ],
        ];
    }

    private static function home(): array
    {
        $banner = [
            'title' => ['label' => __('عنوان', 'jaamstore')],
            'mobile' => ['label' => __('عنوان موبایل', 'jaamstore')],
            'image' => ['label' => __('تصویر', 'jaamstore'), 'type' => 'image'],
            'color' => ['label' => __('پس‌زمینه', 'jaamstore'), 'type' => 'color', 'initial' => '#fff8d7'],
            'url' => ['label' => __('مقصد', 'jaamstore'), 'type' => 'url'],
        ];
        $card = [
            'title' => ['label' => __('عنوان', 'jaamstore')],
            'subtitle' => ['label' => __('زیرعنوان', 'jaamstore')],
            'button' => ['label' => __('متن لینک', 'jaamstore')],
            'image' => ['label' => __('تصویر', 'jaamstore'), 'type' => 'image'],
            'url' => ['label' => __('مقصد', 'jaamstore'), 'type' => 'url'],
        ];
        $rail = static fn($title, $icon) => [
            'title' => ['label' => __('عنوان', 'jaamstore'), 'type' => 'text', 'initial' => $title],
            'icon' => ['label' => __('آیکون', 'jaamstore'), 'type' => 'icon', 'initial' => $icon],
            'url' => ['label' => __('مشاهده همه', 'jaamstore'), 'type' => 'url'],
            'count' => ['label' => __('تعداد', 'jaamstore'), 'type' => 'count', 'initial' => 10],
            'source' => [
                'label' => __('منبع محصولات', 'jaamstore'),
                'type' => 'select',
                'initial' => 'featured',
                'rules' => [
                    'manual' => 'انتخاب دستی',
                    'featured' => 'ویژه',
                    'sale' => 'تخفیف‌دار',
                    'latest' => 'تازه‌ترین موجودی دسته',
                ],
            ],
            'category' => ['label' => __('دسته', 'jaamstore'), 'type' => 'product_cat'],
            'products' => [
                'label' => __('کالاهای منتخب', 'jaamstore'),
                'type' => 'rows',
                'initial' => [],
                'rules' => ['product' => ['label' => __('محصول', 'jaamstore'), 'type' => 'product']],
            ],
        ];
        $mode = [
            'label' => __('روش نمایش', 'jaamstore'),
            'type' => 'select',
            'initial' => 'auto',
            'rules' => ['auto' => 'خودکار', 'manual' => 'دستی'],
        ];
        $sections = [
            'hero' => [
                'اسلایدر اصلی',
                [
                    'slides' => [
                        'label' => __('اسلایدها', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [
                            [
                                'title' => 'آیفون ۱۷ پرو مکس',
                                'subtitle' => 'دوربین ۴۸ مگاپیکسلی، نمایشگر ۶٫۹ اینچی',
                                'button' => 'مشاهده مدل‌ها',
                                'image' => 'store/studio.webp',
                                'icon' => 'apple-mark',
                            ],
                            [
                                'title' => 'مک‌بوک ایر',
                                'subtitle' => 'مدل‌ها را بر اساس حافظه و تراشه بررسی کنید',
                                'button' => 'مشاهده مک‌بوک‌ها',
                                'image' => 'store/air.webp',
                                'icon' => 'apple-mark',
                            ],
                            [
                                'title' => 'گوشی‌های سامسونگ',
                                'subtitle' => 'از سری اقتصادی تا پرچم‌داران گلکسی',
                                'button' => 'مشاهده گوشی‌ها',
                                'image' => 'store/galaxy.webp',
                            ],
                            [
                                'title' => 'مقایسه هوشمند',
                                'subtitle' => 'قیمت و مشخصات چهار محصول در یک نگاه',
                                'button' => 'شروع مقایسه',
                                'image' => 'store/phones.webp',
                                'icon' => 'arrow-right-left',
                            ],
                        ],
                        'rules' => $card + [
                            'icon' => ['label' => __('آیکون', 'jaamstore'), 'type' => 'icon'],
                            'color' => [
                                'label' => __('پس‌زمینه', 'jaamstore'),
                                'type' => 'color',
                                'initial' => '#fff8d7',
                            ],
                        ],
                    ],
                ],
            ],
            'banners' => [
                'بنرهای کناری',
                [
                    'top' => [
                        'label' => __('بنر بالا', 'jaamstore'),
                        'type' => 'group',
                        'initial' => [
                            'title' => 'هدفون و هندزفری',
                            'mobile' => 'ایرپاد',
                            'image' => 'store/max.webp',
                        ],
                        'rules' => $banner,
                    ],
                    'bottom' => [
                        'label' => __('بنر پایین', 'jaamstore'),
                        'type' => 'group',
                        'initial' => ['title' => 'ساعت هوشمند', 'image' => 'store/ultra.webp'],
                        'rules' => $banner,
                    ],
                ],
            ],
            'orbs' => [
                'دسته‌های سریع',
                [
                    'mode' => $mode,
                    'items' => [
                        'label' => __('گوی‌ها', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [],
                        'rules' => [
                            'title' => ['label' => __('عنوان', 'jaamstore')],
                            'category' => ['label' => __('دسته', 'jaamstore'), 'type' => 'product_cat'],
                            'url' => ['label' => __('لینک', 'jaamstore'), 'type' => 'url'],
                            'image' => ['label' => __('تصویر', 'jaamstore'), 'type' => 'image'],
                            'style' => [
                                'label' => __('استایل', 'jaamstore'),
                                'type' => 'select',
                                'initial' => 'orange',
                                'rules' => self::ORBS,
                            ],
                            'cord' => ['label' => __('کابل مکمل', 'jaamstore'), 'type' => 'toggle'],
                        ],
                    ],
                ],
            ],
            'first' => ['ریل اول', $rail('پیشنهادهای ویژه جم', 'zap')],
            'decisions' => [
                'بنرهای تصمیم‌گیری',
                [
                    'compare' => [
                        'label' => __('مقایسه', 'jaamstore'),
                        'type' => 'group',
                        'initial' => ['title' => 'مقایسه محصولات', 'image' => 'store/lilac.webp','pair'=>'store/sage.webp'],
                        'rules' => $card + ['pair'=>['type'=>'image','label'=>__('تصویر دوم','jaamstore')]],
                    ],
                    'daily' => [
                        'label' => __('قیمت روز', 'jaamstore'),
                        'type' => 'group',
                        'initial' => ['title' => 'لیست قیمت موبایل', 'image' => 'store/galaxy.webp'],
                        'rules' => $card,
                    ],
                ],
            ],
            'brands' => [
                'خرید بر اساس برند',
                [
                    'mode' => $mode,
                    'topic' => ['label' => __('موضوع مقالات', 'jaamstore'), 'type' => 'category'],
                    'parent' => ['label' => __('دسته مادر', 'jaamstore'), 'type' => 'product_cat'],
                    'items' => [
                        'label' => __('برندها', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [],
                        'rules' => [
                            'category' => ['label' => __('دسته', 'jaamstore'), 'type' => 'product_cat'],
                        ],
                    ],
                ],
            ],
            'second' => ['ریل دوم', $rail('لوازم جانبی منتخب', 'headphones')],
            'magazine' => [
                'مجله جم',
                [
                    'title' => [
                        'label' => __('عنوان', 'jaamstore'),
                        'type' => 'text',
                        'initial' => 'تازه‌های مجله جم',
                    ],
                    'count' => ['label' => __('تعداد', 'jaamstore'), 'type' => 'count', 'initial' => 3],
                    'category' => ['label' => __('دسته نوشته‌ها', 'jaamstore'), 'type' => 'category'],
                ],
            ],
            'benefits' => [
                'مزایای فروشگاه',
                [
                    'items' => [
                        'label' => __('مزایا', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [
                            [
                                'title' => 'ارسال به سراسر ایران',
                                'description' => 'پست یا تیپاکس',
                                'icon' => 'truck',
                            ],
                            [
                                'title' => 'ضمانت اصالت کالا',
                                'description' => 'شرایط گارانتی و بازگشت',
                                'icon' => 'shield-check',
                            ],
                            [
                                'title' => 'مشاوره تخصصی',
                                'description' => 'راهنمایی قبل از خرید',
                                'icon' => 'headset',
                            ],
                            [
                                'title' => 'پیگیری سفارش',
                                'description' => 'بررسی وضعیت درخواست',
                                'icon' => 'wallet-cards',
                            ],
                        ],
                        'rules' => [
                            'icon' => ['label' => __('آیکون', 'jaamstore'), 'type' => 'icon'],
                            'title' => ['label' => __('عنوان', 'jaamstore')],
                            'description' => ['label' => __('توضیح', 'jaamstore')],
                            'url' => ['label' => __('لینک', 'jaamstore'), 'type' => 'url'],
                        ],
                    ],
                ],
            ],
        ];
        $fields = [];
        foreach ($sections as $key => [$title, $children]) {
            $fields[$key] = [
                'label' => $title,
                'type' => 'section',
                'initial' => [],
                'rules' =>
                    [
                        'enabled' => [
                            'label' => __('فعال', 'jaamstore'),
                            'type' => 'toggle',
                            'initial' => true,
                        ],
                    ] + $children,
            ];
        }
        return $fields;
    }
}
