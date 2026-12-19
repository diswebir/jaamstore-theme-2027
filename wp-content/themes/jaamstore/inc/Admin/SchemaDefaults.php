<?php
declare(strict_types=1);
namespace JaamStore\Admin;
trait SchemaDefaults
{
    public static function defaults(string $tab): array
    {
        $art = fn(string $file): string => get_theme_file_uri("assets/images/store/$file.webp");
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
                $d = ['placeholder' => 'جستجو در جم استور', 'empty_note' => true];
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
                $d['mobile'] = [
                    ['title' => 'فروشگاه', 'url' => '/shop', 'enabled' => true],
                    ['title' => 'مجله جم', 'url' => '/blog', 'enabled' => true],
                    ['title' => 'مقایسه محصولات', 'url' => '/compare', 'enabled' => true],
                    ['title' => 'لیست قیمت', 'url' => '/daily-price', 'enabled' => true],
                    ['title' => 'سوالات متداول', 'url' => '/faq', 'enabled' => true],
                ];
                $why = [
                    ['title' => 'جدیدترین مدل‌ها', 'url' => '/shop?sort=new'],
                    ['title' => 'گارانتی ۱۸ ماهه', 'url' => '/terms'],
                    ['title' => 'تحویل سریع اصفهان', 'url' => '/contact'],
                    ['title' => 'بازگشت ۷ روزه', 'url' => '/terms'],
                ];
                $priceRange = [
                    ['title' => '۴ تا ۶ گیگابایت', 'url' => '/shop?ram=4'],
                    ['title' => '۶ تا ۸ گیگابایت', 'url' => '/shop?ram=6'],
                    ['title' => '۸ تا ۱۲ گیگابایت', 'url' => '/shop?ram=8'],
                ];
                $popular = [
                    ['title' => 'آیفون ۱۷', 'url' => '/shop?q=آیفون'],
                    ['title' => 'گلکسی A56', 'url' => '/shop?q=A56'],
                    ['title' => 'ردمی نوت', 'url' => '/shop?q=ردمی'],
                ];
                $megaCols = [
                    'phones' => [
                        ['title' => 'چرا جم استور', 'links' => $why],
                        ['title' => 'بازه قیمتی', 'links' => $priceRange],
                        ['title' => 'مدل‌های محبوب', 'links' => $popular],
                    ],
                    'gear' => [
                        ['title' => 'چرا جم استور', 'links' => $why],
                        ['title' => 'بازه قیمتی', 'links' => $priceRange],
                        ['title' => 'مدل‌های محبوب', 'links' => $popular],
                    ],
                    'mac' => [
                        ['title' => 'چرا جم استور', 'links' => $why],
                        [
                            'title' => 'حافظه داخلی',
                            'links' => [
                                ['title' => '۲۵۶ گیگابایت', 'url' => '/shop?storage=256'],
                                ['title' => '۵۱۲ گیگابایت', 'url' => '/shop?storage=512'],
                            ],
                        ],
                        [
                            'title' => 'حافظه رم',
                            'links' => [
                                ['title' => '۸ گیگابایت', 'url' => '/shop?ram=8'],
                                ['title' => '۱۶ گیگابایت', 'url' => '/shop?ram=16'],
                                ['title' => '۱۸ گیگابایت', 'url' => '/shop?ram=18'],
                            ],
                        ],
                    ],
                    'used' => [
                        [
                            'title' => 'انتخاب برند',
                            'links' => [
                                ['title' => 'آیفون کارکرده', 'url' => '/shop?category=used-iphone'],
                                ['title' => 'سامسونگ کارکرده', 'url' => '/shop?category=used-samsung'],
                                ['title' => 'شیائومی کارکرده', 'url' => '/shop?category=used-xiaomi'],
                            ],
                        ],
                        [
                            'title' => 'انتخاب حافظه',
                            'links' => [
                                ['title' => '۱۲۸ گیگابایت', 'url' => '/shop?storage=128'],
                                ['title' => '۲۵۶ گیگابایت', 'url' => '/shop?storage=256'],
                                ['title' => '۵۱۲ گیگابایت', 'url' => '/shop?storage=512'],
                            ],
                        ],
                        [
                            'title' => 'راهنمای خرید',
                            'links' => [
                                ['title' => 'مقایسه محصولات', 'url' => '/compare'],
                                ['title' => 'مشاوره با فروشگاه', 'url' => '/contact'],
                                ['title' => 'سوالات متداول', 'url' => '/faq'],
                            ],
                        ],
                    ],
                    // journal columns resolve dynamically (topics + latest posts).
                ];
                $megaBadge = [
                    'phones' => 'جدیدترین',
                    'gear' => 'پرفروش‌ترین',
                    'mac' => 'سبک و قدرتمند',
                    'used' => 'خرید اقتصادی',
                    'journal' => 'از مجله جم',
                ];
                $megaDest = [
                    'phones' => '/shop?sort=new',
                    'gear' => '/shop?sort=new',
                    'mac' => '/shop',
                    'used' => '/shop?category=used-iphone',
                    'journal' => '/blog',
                ];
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
                        'badge' => $megaBadge[$style],
                        'bar' => $style !== 'mac',
                        'mode' => 'auto',
                        'url' => $style === 'journal' ? '/blog' : '/shop',
                        'destination' => $megaDest[$style],
                        'columns' => $megaCols[$style] ?? [],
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
                    ['title' => 'مقایسه محصولات', 'image' => $art('lilac'), 'pair'=>$art('sage'), 'url' => '/compare'],
                    ['title' => 'لیست قیمت موبایل', 'image' => $art('galaxy'), 'url' => '/daily-price'],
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
}
