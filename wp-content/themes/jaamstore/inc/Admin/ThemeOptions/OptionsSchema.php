<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

/** Describe editor controls and defaults for each settings tab. */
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
    /**
     * @return array<string,string>
     */
    public static function tabs(): array
    {
        return [
        'brand' => __( 'هویت و تنظیمات عمومی', 'jaamstore' ),
        'contact' => __( 'تماس و شبکه‌ها', 'jaamstore' ),
        'header' => __( 'هدر و مگامنو', 'jaamstore' ),
        'home' => __( 'صفحه اصلی', 'jaamstore' ),
        'shop' => __( 'فروشگاه و ویژگی‌ها', 'jaamstore' ),
        'orders' => __( 'ثبت و پیگیری سفارش', 'jaamstore' ),
        'tools' => __( 'ابزارها و پشتیبان‌گیری', 'jaamstore' ),
    ];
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
    /**
     * @return array<string,string>
     */
    public static function orbs(): array
    {
        return [
        'orange' => __( 'نارنجی موبایل', 'jaamstore' ),
        'air' => __( 'آبی مک‌بوک', 'jaamstore' ),
        'graphite' => __( 'تیره ساعت', 'jaamstore' ),
        'buds' => __( 'کرم هندزفری', 'jaamstore' ),
        'speaker' => __( 'اسپیکر', 'jaamstore' ),
        'battery' => __( 'پاوربانک', 'jaamstore' ),
        'plug' => __( 'شارژر', 'jaamstore' ),
        'blue' => __( 'آبی', 'jaamstore' ),
        'sage' => __( 'سبز', 'jaamstore' ),
        'lilac' => __( 'یاسی', 'jaamstore' ),
    ];
    }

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
    /**
     * @return array<string,string>
     */
    public static function colors(): array
    {
        return [
        __( 'مشکی', 'jaamstore' ) => '#242630',
        __( 'سرمه‌ای', 'jaamstore' ) => '#253c60',
        __( 'تیره', 'jaamstore' ) => '#455269',
        __( 'آبی', 'jaamstore' ) => '#89bde5',
        __( 'نقره‌ای', 'jaamstore' ) => '#c5c8cd',
        __( 'طوسی', 'jaamstore' ) => '#9e9e9d',
        __( 'خاکستری', 'jaamstore' ) => '#777e84',
        __( 'گرافیت', 'jaamstore' ) => '#494a4d',
        __( 'مدادی', 'jaamstore' ) => '#4a4a4d',
        __( 'بنفش', 'jaamstore' ) => '#b6a4e1',
        __( 'یاسی', 'jaamstore' ) => '#d3bbee',
        __( 'صورتی', 'jaamstore' ) => '#f9adbf',
        __( 'سبز', 'jaamstore' ) => '#80c4a7',
        __( 'زیتونی', 'jaamstore' ) => '#909979',
        __( 'طلایی', 'jaamstore' ) => '#ddbf83',
        __( 'نارنجی', 'jaamstore' ) => '#ee782d',
        __( 'قرمز', 'jaamstore' ) => '#c13645',
        __( 'زرد', 'jaamstore' ) => '#fbdd62',
        __( 'سفید', 'jaamstore' ) => '#f6f6f6',
        __( 'تیتانیوم', 'jaamstore' ) => '#b6aa9c',
    ];
    }


    // Rules are choices on selects and nested field definitions on containers.
    /**
     * @return array<string,mixed>
     */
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
        $mapping = ['auto' => __( 'تشخیص خودکار', 'jaamstore' )] + $attributes;
        $groups = [__( 'صفحه‌نمایش و طراحی', 'jaamstore' ), __( 'سخت‌افزار و حافظه', 'jaamstore' ), __( 'دوربین', 'jaamstore' ), __( 'باتری و شارژ', 'jaamstore' ), __( 'ارتباطات و امکانات', 'jaamstore' )];
        return $schema = [
            'brand' => [
                'journal_subtitle' => ['label'=>__('زیرعنوان مجله','jaamstore'),'type'=>'area'],
                'name' => ['label' => __('نام برند', 'jaamstore'), 'type' => 'text', 'initial' => __( 'جم استور', 'jaamstore' )],
                'logo' => ['label' => __('لوگو • خالی برای لوگوی پیش‌فرض', 'jaamstore'), 'type' => 'image'],
                'favicon' => ['label' => __('نماد سایت', 'jaamstore'), 'type' => 'image'],
                'about' => ['label' => __('درباره فروشگاه', 'jaamstore'), 'type' => 'area'],
                'copyright' => [
                    'label' => __('کپی‌رایت', 'jaamstore'),
                    'type' => 'area',
                    'initial' => __( 'تمامی حقوق برای جم استور محفوظ است.', 'jaamstore' ),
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
                    'initial' => __( 'برای اطلاع از قیمت روز و موجودی کالا با فروشگاه تماس بگیرید.', 'jaamstore' ),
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
                    'rules' => $mapping + ['category' => __( 'دسته‌بندی', 'jaamstore' )],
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
                    'initial' => __( 'لیست قیمت روز موبایل', 'jaamstore' ),
                ],
            ],
            'orders' => [
                'mode' => [
                    'label' => __('روش ثبت سفارش', 'jaamstore'),
                    'type' => 'select',
                    'initial' => 'inquiry',
                    'rules' => [
                        'inquiry' => __( 'درخواست استعلام و تأیید تلفنی', 'jaamstore' ),
                        'online' => __( 'پرداخت آنلاین ووکامرس', 'jaamstore' ),
                    ],
                ],
                'guide' => [
                    'label' => __('راهنمای خرید', 'jaamstore'),
                    'type' => 'area',
                    'initial' => __( 'قبل از ثبت سفارش قیمت و موجودی را استعلام کنید.', 'jaamstore' ),
                ],
                'shipping' => [
                    'label' => __('هزینه ارسال', 'jaamstore'),
                    'type' => 'area',
                    'initial' => __( 'هزینه ارسال هنگام تأیید سفارش اعلام می‌شود.', 'jaamstore' ),
                ],
                'success' => [
                    'label' => __('پیام موفقیت', 'jaamstore'),
                    'type' => 'area',
                    'initial' => __( 'درخواست شما با موفقیت ثبت شد.', 'jaamstore' ),
                ],
                'tracking' => [
                    'label' => __('راهنمای پیگیری', 'jaamstore'),
                    'type' => 'area',
                    'initial' => __( 'کد پیگیری و شماره موبایل خود را وارد کنید.', 'jaamstore' ),
                ],
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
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
            ['title' => __( 'محصولات', 'jaamstore' ), 'icon' => 'layout-grid', 'mode' => 'roots'],
            ['title' => __( 'مجله جم', 'jaamstore' ), 'icon' => 'book-open', 'mode' => 'journal', 'style' => 'promo-journal'],
        ];
        $routes = [
            'categories' => __( 'دسته‌بندی کالاها', 'jaamstore' ),
            'shop' => __( 'فروشگاه', 'jaamstore' ),
            'daily-price' => __( 'لیست قیمت', 'jaamstore' ),
            'compare' => __( 'مقایسه محصولات', 'jaamstore' ),
            'blog' => __( 'مجله جم', 'jaamstore' ),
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
                    'rules' => ['' => __( 'سفارشی', 'jaamstore' )] + $routes,
                ],
            ] + $link;
        return [
            'placeholder' => [
                'label' => __('متن جستجو', 'jaamstore'),
                'type' => 'text',
                'initial' => __( 'جستجو در محصولات، برندها و دسته‌بندی‌ها…', 'jaamstore' ),
            ],
            'suggestions' => [
                'label' => __('جستجوهای پیشنهادی', 'jaamstore'),
                'type' => 'rows',
                'initial' => array_map(fn($t) => ['title' => $t, 'query' => $t], [
                    __( 'آیفون ۱۷', 'jaamstore' ),
                    __( 'سامسونگ A56', 'jaamstore' ),
                    __( 'ردمی نوت', 'jaamstore' ),
                    __( 'مک‌بوک ایر', 'jaamstore' ),
                    __( 'ایرپاد', 'jaamstore' ),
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
                            'roots' => __( 'دسته‌های اصلی', 'jaamstore' ),
                            'auto' => __( 'از زیردسته‌ها', 'jaamstore' ),
                            'manual' => __( 'ستون‌های دستی', 'jaamstore' ),
                            'journal' => __( 'تازه‌های مجله', 'jaamstore' ),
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
                            'promo-phones' => __( 'موبایل', 'jaamstore' ),
                            'promo-gear' => __( 'لوازم جانبی', 'jaamstore' ),
                            'promo-mac' => __( 'مک', 'jaamstore' ),
                            'promo-used' => __( 'کارکرده', 'jaamstore' ),
                            'promo-journal' => __( 'مجله', 'jaamstore' ),
                        ],
                    ],
                    'target' => ['label' => __('مقصد پرومو', 'jaamstore'), 'type' => 'url'],
                ],
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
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
                    'manual' => __( 'انتخاب دستی', 'jaamstore' ),
                    'featured' => __( 'ویژه', 'jaamstore' ),
                    'sale' => __( 'تخفیف‌دار', 'jaamstore' ),
                    'latest' => __( 'تازه‌ترین موجودی دسته', 'jaamstore' ),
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
            'rules' => ['auto' => __( 'خودکار', 'jaamstore' ), 'manual' => __( 'دستی', 'jaamstore' )],
        ];
        $sections = [
            'hero' => [
                __( 'اسلایدر اصلی', 'jaamstore' ),
                [
                    'slides' => [
                        'label' => __('اسلایدها', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [
                            [
                                'title' => __( 'آیفون ۱۷ پرو مکس', 'jaamstore' ),
                                'subtitle' => __( 'دوربین ۴۸ مگاپیکسلی، نمایشگر ۶٫۹ اینچی', 'jaamstore' ),
                                'button' => __( 'مشاهده مدل‌ها', 'jaamstore' ),
                                'image' => 'store/studio.webp',
                                'icon' => 'apple-mark',
                            ],
                            [
                                'title' => __( 'مک‌بوک ایر', 'jaamstore' ),
                                'subtitle' => __( 'مدل‌ها را بر اساس حافظه و تراشه بررسی کنید', 'jaamstore' ),
                                'button' => __( 'مشاهده مک‌بوک‌ها', 'jaamstore' ),
                                'image' => 'store/air.webp',
                                'icon' => 'apple-mark',
                            ],
                            [
                                'title' => __( 'گوشی‌های سامسونگ', 'jaamstore' ),
                                'subtitle' => __( 'از سری اقتصادی تا پرچم‌داران گلکسی', 'jaamstore' ),
                                'button' => __( 'مشاهده گوشی‌ها', 'jaamstore' ),
                                'image' => 'store/galaxy.webp',
                            ],
                            [
                                'title' => __( 'مقایسه هوشمند', 'jaamstore' ),
                                'subtitle' => __( 'قیمت و مشخصات چهار محصول در یک نگاه', 'jaamstore' ),
                                'button' => __( 'شروع مقایسه', 'jaamstore' ),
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
                __( 'بنرهای کناری', 'jaamstore' ),
                [
                    'top' => [
                        'label' => __('بنر بالا', 'jaamstore'),
                        'type' => 'group',
                        'initial' => [
                            'title' => __( 'هدفون و هندزفری', 'jaamstore' ),
                            'mobile' => __( 'ایرپاد', 'jaamstore' ),
                            'image' => 'store/max.webp',
                        ],
                        'rules' => $banner,
                    ],
                    'bottom' => [
                        'label' => __('بنر پایین', 'jaamstore'),
                        'type' => 'group',
                        'initial' => ['title' => __( 'ساعت هوشمند', 'jaamstore' ), 'image' => 'store/ultra.webp'],
                        'rules' => $banner,
                    ],
                ],
            ],
            'orbs' => [
                __( 'دسته‌های سریع', 'jaamstore' ),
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
                                'rules' => self::orbs(),
                            ],
                            'cord' => ['label' => __('کابل مکمل', 'jaamstore'), 'type' => 'toggle'],
                        ],
                    ],
                ],
            ],
            'first' => [__( 'ریل اول', 'jaamstore' ), $rail(__( 'پیشنهادهای ویژه جم', 'jaamstore' ), 'zap')],
            'decisions' => [
                __( 'بنرهای تصمیم‌گیری', 'jaamstore' ),
                [
                    'compare' => [
                        'label' => __('مقایسه', 'jaamstore'),
                        'type' => 'group',
                        'initial' => ['title' => __( 'مقایسه محصولات', 'jaamstore' ), 'image' => 'store/lilac.webp','pair'=>'store/sage.webp'],
                        'rules' => $card + ['pair'=>['type'=>'image','label'=>__('تصویر دوم','jaamstore')]],
                    ],
                    'daily' => [
                        'label' => __('قیمت روز', 'jaamstore'),
                        'type' => 'group',
                        'initial' => ['title' => __( 'لیست قیمت موبایل', 'jaamstore' ), 'image' => 'store/galaxy.webp'],
                        'rules' => $card,
                    ],
                ],
            ],
            'brands' => [
                __( 'خرید بر اساس برند', 'jaamstore' ),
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
            'second' => [__( 'ریل دوم', 'jaamstore' ), $rail(__( 'لوازم جانبی منتخب', 'jaamstore' ), 'headphones')],
            'magazine' => [
                __( 'مجله جم', 'jaamstore' ),
                [
                    'title' => [
                        'label' => __('عنوان', 'jaamstore'),
                        'type' => 'text',
                        'initial' => __( 'تازه‌های مجله جم', 'jaamstore' ),
                    ],
                    'count' => ['label' => __('تعداد', 'jaamstore'), 'type' => 'count', 'initial' => 3],
                    'category' => ['label' => __('دسته نوشته‌ها', 'jaamstore'), 'type' => 'category'],
                ],
            ],
            'benefits' => [
                __( 'مزایای فروشگاه', 'jaamstore' ),
                [
                    'items' => [
                        'label' => __('مزایا', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [
                            [
                                'title' => __( 'ارسال به سراسر ایران', 'jaamstore' ),
                                'description' => __( 'پست یا تیپاکس', 'jaamstore' ),
                                'icon' => 'truck',
                            ],
                            [
                                'title' => __( 'ضمانت اصالت کالا', 'jaamstore' ),
                                'description' => __( 'شرایط گارانتی و بازگشت', 'jaamstore' ),
                                'icon' => 'shield-check',
                            ],
                            [
                                'title' => __( 'مشاوره تخصصی', 'jaamstore' ),
                                'description' => __( 'راهنمایی قبل از خرید', 'jaamstore' ),
                                'icon' => 'headset',
                            ],
                            [
                                'title' => __( 'پیگیری سفارش', 'jaamstore' ),
                                'description' => __( 'بررسی وضعیت درخواست', 'jaamstore' ),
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
