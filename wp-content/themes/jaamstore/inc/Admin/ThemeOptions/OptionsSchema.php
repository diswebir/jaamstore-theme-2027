<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

/** Describe editor controls and defaults for each settings tab. */
final class OptionsSchema {

    public const KEY  = 'jaamstore_options';
    public const TABS = array(
        'brand'   => 'هویت و تنظیمات عمومی',
        'contact' => 'تماس و شبکه‌ها',
        'header'  => 'هدر و مگامنو',
        'home'    => 'صفحه اصلی',
        'shop'    => 'فروشگاه و ویژگی‌ها',
        'orders'  => 'ثبت و پیگیری سفارش',
        'tools'   => 'ابزارها و پشتیبان‌گیری',
    );
    /**
     * Return dashboard tabs in display order.
     *
     * @return array<string,string>
     */
    public static function tabs(): array {
        return array(
            'brand'   => __( 'هویت و تنظیمات عمومی', 'jaamstore' ),
            'contact' => __( 'تماس و شبکه‌ها', 'jaamstore' ),
            'header'  => __( 'هدر و مگامنو', 'jaamstore' ),
            'home'    => __( 'صفحه اصلی', 'jaamstore' ),
            'shop'    => __( 'فروشگاه و ویژگی‌ها', 'jaamstore' ),
            'orders'  => __( 'ثبت و پیگیری سفارش', 'jaamstore' ),
            'tools'   => __( 'ابزارها و پشتیبان‌گیری', 'jaamstore' ),
        );
    }
    public const ORBS = array(
        'orange'   => 'نارنجی موبایل',
        'air'      => 'آبی مک‌بوک',
        'graphite' => 'تیره ساعت',
        'buds'     => 'کرم هندزفری',
        'speaker'  => 'اسپیکر',
        'battery'  => 'پاوربانک',
        'plug'     => 'شارژر',
        'blue'     => 'آبی',
        'sage'     => 'سبز',
        'lilac'    => 'یاسی',
    );
    /**
     * Map category artwork variants to translated labels.
     *
     * @return array<string,string>
     */
    public static function orbs(): array {
        return array(
            'orange'   => __( 'نارنجی موبایل', 'jaamstore' ),
            'air'      => __( 'آبی مک‌بوک', 'jaamstore' ),
            'graphite' => __( 'تیره ساعت', 'jaamstore' ),
            'buds'     => __( 'کرم هندزفری', 'jaamstore' ),
            'speaker'  => __( 'اسپیکر', 'jaamstore' ),
            'battery'  => __( 'پاوربانک', 'jaamstore' ),
            'plug'     => __( 'شارژر', 'jaamstore' ),
            'blue'     => __( 'آبی', 'jaamstore' ),
            'sage'     => __( 'سبز', 'jaamstore' ),
            'lilac'    => __( 'یاسی', 'jaamstore' ),
        );
    }

    public const COLORS = array(
        'مشکی'     => '#242630',
        'سرمه‌ای'  => '#253c60',
        'تیره'     => '#455269',
        'آبی'      => '#89bde5',
        'نقره‌ای'  => '#c5c8cd',
        'طوسی'     => '#9e9e9d',
        'خاکستری'  => '#777e84',
        'گرافیت'   => '#494a4d',
        'مدادی'    => '#4a4a4d',
        'بنفش'     => '#b6a4e1',
        'یاسی'     => '#d3bbee',
        'صورتی'    => '#f9adbf',
        'سبز'      => '#80c4a7',
        'زیتونی'   => '#909979',
        'طلایی'    => '#ddbf83',
        'نارنجی'   => '#ee782d',
        'قرمز'     => '#c13645',
        'زرد'      => '#fbdd62',
        'سفید'     => '#f6f6f6',
        'تیتانیوم' => '#b6aa9c',
    );
    /**
     * Map translated palette names to hexadecimal color values.
     *
     * @return array<string,string>
     */
    public static function colors(): array {
        return array(
            __( 'مشکی', 'jaamstore' )     => '#242630',
            __( 'سرمه‌ای', 'jaamstore' )  => '#253c60',
            __( 'تیره', 'jaamstore' )     => '#455269',
            __( 'آبی', 'jaamstore' )      => '#89bde5',
            __( 'نقره‌ای', 'jaamstore' )  => '#c5c8cd',
            __( 'طوسی', 'jaamstore' )     => '#9e9e9d',
            __( 'خاکستری', 'jaamstore' )  => '#777e84',
            __( 'گرافیت', 'jaamstore' )   => '#494a4d',
            __( 'مدادی', 'jaamstore' )    => '#4a4a4d',
            __( 'بنفش', 'jaamstore' )     => '#b6a4e1',
            __( 'یاسی', 'jaamstore' )     => '#d3bbee',
            __( 'صورتی', 'jaamstore' )    => '#f9adbf',
            __( 'سبز', 'jaamstore' )      => '#80c4a7',
            __( 'زیتونی', 'jaamstore' )   => '#909979',
            __( 'طلایی', 'jaamstore' )    => '#ddbf83',
            __( 'نارنجی', 'jaamstore' )   => '#ee782d',
            __( 'قرمز', 'jaamstore' )     => '#c13645',
            __( 'زرد', 'jaamstore' )      => '#fbdd62',
            __( 'سفید', 'jaamstore' )     => '#f6f6f6',
            __( 'تیتانیوم', 'jaamstore' ) => '#b6aa9c',
        );
    }


    // Rules are choices on selects and nested field definitions on containers.
    /**
     * Describe editor fields, choices and defaults.
     *
     * @return array<string,mixed>
     */
    public static function fields(): array {
        static $schema;
        if ( isset( $schema ) ) {
            return $schema;
        }
        $attributes = array();
        if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
            foreach ( wc_get_attribute_taxonomies() as $attr ) {
                $attributes[ wc_attribute_taxonomy_name( $attr->attribute_name ) ] =
                    $attr->attribute_label ?: $attr->attribute_name;
                }
        }
        $mapping       = array( 'auto' => __( 'تشخیص خودکار', 'jaamstore' ) ) + $attributes;
        $groups        = array( __( 'صفحه‌نمایش و طراحی', 'jaamstore' ), __( 'سخت‌افزار و حافظه', 'jaamstore' ), __( 'دوربین', 'jaamstore' ), __( 'باتری و شارژ', 'jaamstore' ), __( 'ارتباطات و امکانات', 'jaamstore' ) );
        return $schema = array(
            'brand'   => array(
                'journal_subtitle' => array(
                    'label' => __( 'زیرعنوان مجله', 'jaamstore' ),
                    'type'  => 'area',
                ),
                'name'             => array(
                    'label'   => __( 'نام برند', 'jaamstore' ),
                    'type'    => 'text',
                    'initial' => __( 'جم استور', 'jaamstore' ),
                ),
                'logo'             => array(
                    'label' => __( 'لوگو • خالی برای لوگوی پیش‌فرض', 'jaamstore' ),
                    'type'  => 'image',
                ),
                'favicon'          => array(
                    'label' => __( 'نماد سایت', 'jaamstore' ),
                    'type'  => 'image',
                ),
                'about'            => array(
                    'label' => __( 'درباره فروشگاه', 'jaamstore' ),
                    'type'  => 'area',
                ),
                'copyright'        => array(
                    'label'   => __( 'کپی‌رایت', 'jaamstore' ),
                    'type'    => 'area',
                    'initial' => __( 'تمامی حقوق برای جم استور محفوظ است.', 'jaamstore' ),
                ),
                'back_top'         => array(
                    'label'   => __( 'بازگشت به بالا', 'jaamstore' ),
                    'type'    => 'toggle',
                    'initial' => true,
                ),
                'show_note'        => array(
                    'label'   => __( 'نمایش یادداشت کاتالوگ', 'jaamstore' ),
                    'type'    => 'toggle',
                    'initial' => true,
                ),
                'note'             => array(
                    'label'   => __( 'یادداشت کاتالوگ', 'jaamstore' ),
                    'type'    => 'area',
                    'initial' => __( 'برای اطلاع از قیمت روز و موجودی کالا با فروشگاه تماس بگیرید.', 'jaamstore' ),
                ),
            ),
            'contact' => array(
                'mobile'    => array(
                    'label' => __( 'موبایل مشاوره', 'jaamstore' ),
                    'type'  => 'tel',
                ),
                'phone'     => array(
                    'label' => __( 'تلفن دفتر فروش', 'jaamstore' ),
                    'type'  => 'tel',
                ),
                'email'     => array(
                    'label' => __( 'ایمیل', 'jaamstore' ),
                    'type'  => 'email',
                ),
                'address'   => array(
                    'label' => __( 'نشانی', 'jaamstore' ),
                    'type'  => 'area',
                ),
                'postal'    => array(
                    'label' => __( 'کد پستی', 'jaamstore' ),
                    'type'  => 'tel',
                ),
                'map'       => array(
                    'label' => __( 'مسیریابی گوگل', 'jaamstore' ),
                    'type'  => 'url',
                ),
                'instagram' => array(
                    'label' => __( 'اینستاگرام', 'jaamstore' ),
                    'type'  => 'url',
                ),
                'telegram'  => array(
                    'label' => __( 'تلگرام', 'jaamstore' ),
                    'type'  => 'url',
                ),
                'whatsapp'  => array(
                    'label' => __( 'واتساپ', 'jaamstore' ),
                    'type'  => 'url',
                ),
                'eitaa'     => array(
                    'label' => __( 'ایتا', 'jaamstore' ),
                    'type'  => 'url',
                ),
                'rubika'    => array(
                    'label' => __( 'روبیکا', 'jaamstore' ),
                    'type'  => 'url',
                ),
            ),
            'header'  => self::header(),
            'home'    => self::home(),
            'shop'    => array(
                'page_size'      => array(
                    'label'   => __( 'محصولات هر صفحه', 'jaamstore' ),
                    'type'    => 'count',
                    'initial' => 24,
                ),
                'filters'        => array(
                    'label'   => __( 'فیلترهای ویژگی', 'jaamstore' ),
                    'type'    => 'multi',
                    'initial' => array(),
                    'rules'   => $attributes,
                ),
                'brand'          => array(
                    'label'   => __( 'برند', 'jaamstore' ),
                    'type'    => 'select',
                    'initial' => 'auto',
                    'rules'   => $mapping + array( 'category' => __( 'دسته‌بندی', 'jaamstore' ) ),
                ),
                'storage'        => array(
                    'label'   => __( 'حافظه داخلی', 'jaamstore' ),
                    'type'    => 'select',
                    'initial' => 'auto',
                    'rules'   => $mapping,
                ),
                'ram'            => array(
                    'label'   => __( 'رم', 'jaamstore' ),
                    'type'    => 'select',
                    'initial' => 'auto',
                    'rules'   => $mapping,
                ),
                'color'          => array(
                    'label'   => __( 'رنگ‌بندی', 'jaamstore' ),
                    'type'    => 'select',
                    'initial' => 'auto',
                    'rules'   => $mapping,
                ),
                'groups'         => array(
                    'label'   => __( 'گروه‌های مشخصات فنی', 'jaamstore' ),
                    'type'    => 'rows',
                    'initial' => array_map( fn( $title ) => compact( 'title' ), $groups ),
                    'rules'   => array(
                        'title'      => array( 'label' => __( 'عنوان گروه', 'jaamstore' ) ),
                        'attributes' => array(
                            'label'   => __( 'ویژگی‌های گروه', 'jaamstore' ),
                            'type'    => 'multi',
                            'initial' => array(),
                            'rules'   => $attributes,
                        ),
                    ),
                ),
                'daily_category' => array(
                    'label' => __( 'دسته لیست قیمت', 'jaamstore' ),
                    'type'  => 'product_cat',
                ),
                'daily_count'    => array(
                    'label'   => __( 'ردیف در صفحه', 'jaamstore' ),
                    'type'    => 'count',
                    'initial' => 100,
                ),
                'daily_banner'   => array(
                    'label'   => __( 'بنر لیست قیمت', 'jaamstore' ),
                    'type'    => 'area',
                    'initial' => __( 'لیست قیمت روز موبایل', 'jaamstore' ),
                ),
            ),
            'orders'  => array(
                'mode'     => array(
                    'label'   => __( 'روش ثبت سفارش', 'jaamstore' ),
                    'type'    => 'select',
                    'initial' => 'inquiry',
                    'rules'   => array(
                        'inquiry' => __( 'درخواست استعلام و تأیید تلفنی', 'jaamstore' ),
                        'online'  => __( 'پرداخت آنلاین ووکامرس', 'jaamstore' ),
                    ),
                ),
                'guide'    => array(
                    'label'   => __( 'راهنمای خرید', 'jaamstore' ),
                    'type'    => 'area',
                    'initial' => __( 'قبل از ثبت سفارش قیمت و موجودی را استعلام کنید.', 'jaamstore' ),
                ),
                'shipping' => array(
                    'label'   => __( 'هزینه ارسال', 'jaamstore' ),
                    'type'    => 'area',
                    'initial' => __( 'هزینه ارسال هنگام تأیید سفارش اعلام می‌شود.', 'jaamstore' ),
                ),
                'success'  => array(
                    'label'   => __( 'پیام موفقیت', 'jaamstore' ),
                    'type'    => 'area',
                    'initial' => __( 'درخواست شما با موفقیت ثبت شد.', 'jaamstore' ),
                ),
                'tracking' => array(
                    'label'   => __( 'راهنمای پیگیری', 'jaamstore' ),
                    'type'    => 'area',
                    'initial' => __( 'کد پیگیری و شماره موبایل خود را وارد کنید.', 'jaamstore' ),
                ),
            ),
        );
    }

    /**
     * @return array<string,mixed>
     */
    private static function header(): array {
        $link      = array(
            'post'     => array(
                'label' => __( 'مقاله', 'jaamstore' ),
                'type'  => 'post',
            ),
            'title'    => array( 'label' => __( 'عنوان', 'jaamstore' ) ),
            'category' => array(
                'label' => __( 'دسته', 'jaamstore' ),
                'type'  => 'product_cat',
            ),
            'page'     => array(
                'label' => __( 'برگه', 'jaamstore' ),
                'type'  => 'page',
            ),
            'url'      => array(
                'label' => __( 'لینک یا فیلتر سفارشی', 'jaamstore' ),
                'type'  => 'url',
            ),
        );
        $groups    = array(
            array(
                'title' => __( 'محصولات', 'jaamstore' ),
                'icon'  => 'layout-grid',
                'mode'  => 'roots',
            ),
            array(
                'title' => __( 'مجله جم', 'jaamstore' ),
                'icon'  => 'book-open',
                'mode'  => 'journal',
                'style' => 'promo-journal',
            ),
        );
        $routes    = array(
            'categories'  => __( 'دسته‌بندی کالاها', 'jaamstore' ),
            'shop'        => __( 'فروشگاه', 'jaamstore' ),
            'daily-price' => __( 'لیست قیمت', 'jaamstore' ),
            'compare'     => __( 'مقایسه محصولات', 'jaamstore' ),
            'blog'        => __( 'مجله جم', 'jaamstore' ),
        );
        $nav       = array_map(
            fn( $route, $title ) => compact( 'route', 'title' ),
            array_keys( $routes ),
            array_values( $routes ),
        );
        $navFields =
            array(
                'enabled' => array(
                    'label'   => __( 'نمایش', 'jaamstore' ),
                    'type'    => 'toggle',
                    'initial' => true,
                ),
                'route'   => array(
                    'label'   => __( 'مسیر پیش‌فرض', 'jaamstore' ),
                    'type'    => 'select',
                    'initial' => '',
                    'rules'   => array( '' => __( 'سفارشی', 'jaamstore' ) ) + $routes,
                ),
            ) + $link;
        return array(
            'placeholder' => array(
                'label'   => __( 'متن جستجو', 'jaamstore' ),
                'type'    => 'text',
                'initial' => __( 'جستجو در محصولات، برندها و دسته‌بندی‌ها…', 'jaamstore' ),
            ),
            'suggestions' => array(
                'label'   => __( 'جستجوهای پیشنهادی', 'jaamstore' ),
                'type'    => 'rows',
                'initial' => array_map(
                    fn( $t ) => array(
                        'title' => $t,
                        'query' => $t,
                    ),
                    array(
                        __( 'آیفون ۱۷', 'jaamstore' ),
                        __( 'سامسونگ A56', 'jaamstore' ),
                        __( 'ردمی نوت', 'jaamstore' ),
                        __( 'مک‌بوک ایر', 'jaamstore' ),
                        __( 'ایرپاد', 'jaamstore' ),
                    )
                ),
                'rules'   => array(
                    'title' => array( 'label' => __( 'عنوان', 'jaamstore' ) ),
                    'query' => array( 'label' => __( 'عبارت جستجو', 'jaamstore' ) ),
                    'url'   => array(
                        'label' => __( 'لینک جایگزین', 'jaamstore' ),
                        'type'  => 'url',
                    ),
                ),
            ),
            'desktop'     => array(
                'label'   => __( 'منوی دسکتاپ', 'jaamstore' ),
                'type'    => 'rows',
                'initial' => $nav,
                'rules'   => $navFields,
            ),
            'mobile'      => array(
                'label'   => __( 'میانبرهای موبایل • چهار مقصد فعال نخست', 'jaamstore' ),
                'type'    => 'rows',
                'initial' => array_slice( $nav, 0, 4 ),
                'rules'   => $navFields,
            ),
            'show_empty'  => array(
                'label'   => __( 'برچسب بدون محصول', 'jaamstore' ),
                'type'    => 'toggle',
                'initial' => true,
            ),
            'mega'        => array(
                'label'   => __( 'گروه‌های مگامنو', 'jaamstore' ),
                'type'    => 'rows',
                'initial' => $groups,
                'rules'   => array(
                    'title'   => array( 'label' => __( 'عنوان گروه', 'jaamstore' ) ),
                    'icon'    => array(
                        'label' => __( 'آیکون', 'jaamstore' ),
                        'type'  => 'icon',
                    ),
                    'url'     => array(
                        'label' => __( 'مشاهده همه', 'jaamstore' ),
                        'type'  => 'url',
                    ),
                    'mode'    => array(
                        'label'   => __( 'چیدمان', 'jaamstore' ),
                        'type'    => 'select',
                        'initial' => 'auto',
                        'rules'   => array(
                            'roots'   => __( 'دسته‌های اصلی', 'jaamstore' ),
                            'auto'    => __( 'از زیردسته‌ها', 'jaamstore' ),
                            'manual'  => __( 'ستون‌های دستی', 'jaamstore' ),
                            'journal' => __( 'تازه‌های مجله', 'jaamstore' ),
                        ),
                    ),
                    'topic'   => array(
                        'label' => __( 'موضوع مقالات', 'jaamstore' ),
                        'type'  => 'category',
                    ),
                    'parent'  => array(
                        'label' => __( 'دسته مادر', 'jaamstore' ),
                        'type'  => 'product_cat',
                    ),
                    'columns' => array(
                        'label'   => __( 'ستون‌های دستی', 'jaamstore' ),
                        'type'    => 'rows',
                        'initial' => array(),
                        'rules'   => array(
                            'title' => array( 'label' => __( 'عنوان ستون', 'jaamstore' ) ),
                            'links' => array(
                                'label'   => __( 'پیوندها', 'jaamstore' ),
                                'type'    => 'rows',
                                'initial' => array(),
                                'rules'   => $link,
                            ),
                        ),
                    ),
                    'badge'   => array( 'label' => __( 'برچسب پرومو', 'jaamstore' ) ),
                    'promo'   => array( 'label' => __( 'عنوان پرومو', 'jaamstore' ) ),
                    'image'   => array(
                        'label' => __( 'تصویر پرومو', 'jaamstore' ),
                        'type'  => 'image',
                    ),
                    'style'   => array(
                        'label'   => __( 'رنگ پرومو', 'jaamstore' ),
                        'type'    => 'select',
                        'initial' => 'promo-phones',
                        'rules'   => array(
                            'promo-phones'  => __( 'موبایل', 'jaamstore' ),
                            'promo-gear'    => __( 'لوازم جانبی', 'jaamstore' ),
                            'promo-mac'     => __( 'مک', 'jaamstore' ),
                            'promo-used'    => __( 'کارکرده', 'jaamstore' ),
                            'promo-journal' => __( 'مجله', 'jaamstore' ),
                        ),
                    ),
                    'target'  => array(
                        'label' => __( 'مقصد پرومو', 'jaamstore' ),
                        'type'  => 'url',
                    ),
                ),
            ),
        );
    }

    /**
     * @return array<string,mixed>
     */
    private static function home(): array {
        $banner   = array(
            'title'  => array( 'label' => __( 'عنوان', 'jaamstore' ) ),
            'mobile' => array( 'label' => __( 'عنوان موبایل', 'jaamstore' ) ),
            'image'  => array(
                'label' => __( 'تصویر', 'jaamstore' ),
                'type'  => 'image',
            ),
            'color'  => array(
                'label'   => __( 'پس‌زمینه', 'jaamstore' ),
                'type'    => 'color',
                'initial' => '#fff8d7',
            ),
            'url'    => array(
                'label' => __( 'مقصد', 'jaamstore' ),
                'type'  => 'url',
            ),
        );
        $card     = array(
            'title'    => array( 'label' => __( 'عنوان', 'jaamstore' ) ),
            'subtitle' => array( 'label' => __( 'زیرعنوان', 'jaamstore' ) ),
            'button'   => array( 'label' => __( 'متن لینک', 'jaamstore' ) ),
            'image'    => array(
                'label' => __( 'تصویر', 'jaamstore' ),
                'type'  => 'image',
            ),
            'url'      => array(
                'label' => __( 'مقصد', 'jaamstore' ),
                'type'  => 'url',
            ),
        );
        $rail     = static fn( $title, $icon ) => array(
            'title'    => array(
                'label'   => __( 'عنوان', 'jaamstore' ),
                'type'    => 'text',
                'initial' => $title,
            ),
            'icon'     => array(
                'label'   => __( 'آیکون', 'jaamstore' ),
                'type'    => 'icon',
                'initial' => $icon,
            ),
            'url'      => array(
                'label' => __( 'مشاهده همه', 'jaamstore' ),
                'type'  => 'url',
            ),
            'count'    => array(
                'label'   => __( 'تعداد', 'jaamstore' ),
                'type'    => 'count',
                'initial' => 10,
            ),
            'source'   => array(
                'label'   => __( 'منبع محصولات', 'jaamstore' ),
                'type'    => 'select',
                'initial' => 'featured',
                'rules'   => array(
                    'manual'   => __( 'انتخاب دستی', 'jaamstore' ),
                    'featured' => __( 'ویژه', 'jaamstore' ),
                    'sale'     => __( 'تخفیف‌دار', 'jaamstore' ),
                    'latest'   => __( 'تازه‌ترین موجودی دسته', 'jaamstore' ),
                ),
            ),
            'category' => array(
                'label' => __( 'دسته', 'jaamstore' ),
                'type'  => 'product_cat',
            ),
            'products' => array(
                'label'   => __( 'کالاهای منتخب', 'jaamstore' ),
                'type'    => 'rows',
                'initial' => array(),
                'rules'   => array(
                    'product' => array(
                        'label' => __( 'محصول', 'jaamstore' ),
                        'type'  => 'product',
                    ),
                ),
            ),
        );
        $mode     = array(
            'label'   => __( 'روش نمایش', 'jaamstore' ),
            'type'    => 'select',
            'initial' => 'auto',
            'rules'   => array(
                'auto'   => __( 'خودکار', 'jaamstore' ),
                'manual' => __( 'دستی', 'jaamstore' ),
            ),
        );
        $sections = array(
            'hero'      => array(
                __( 'اسلایدر اصلی', 'jaamstore' ),
                array(
                    'slides' => array(
                        'label'   => __( 'اسلایدها', 'jaamstore' ),
                        'type'    => 'rows',
                        'initial' => array(
                            array(
                                'title'    => __( 'آیفون ۱۷ پرو مکس', 'jaamstore' ),
                                'subtitle' => __( 'دوربین ۴۸ مگاپیکسلی، نمایشگر ۶٫۹ اینچی', 'jaamstore' ),
                                'button'   => __( 'مشاهده مدل‌ها', 'jaamstore' ),
                                'image'    => 'store/studio.webp',
                                'icon'     => 'apple-mark',
                            ),
                            array(
                                'title'    => __( 'مک‌بوک ایر', 'jaamstore' ),
                                'subtitle' => __( 'مدل‌ها را بر اساس حافظه و تراشه بررسی کنید', 'jaamstore' ),
                                'button'   => __( 'مشاهده مک‌بوک‌ها', 'jaamstore' ),
                                'image'    => 'store/air.webp',
                                'icon'     => 'apple-mark',
                            ),
                            array(
                                'title'    => __( 'گوشی‌های سامسونگ', 'jaamstore' ),
                                'subtitle' => __( 'از سری اقتصادی تا پرچم‌داران گلکسی', 'jaamstore' ),
                                'button'   => __( 'مشاهده گوشی‌ها', 'jaamstore' ),
                                'image'    => 'store/galaxy.webp',
                            ),
                            array(
                                'title'    => __( 'مقایسه هوشمند', 'jaamstore' ),
                                'subtitle' => __( 'قیمت و مشخصات چهار محصول در یک نگاه', 'jaamstore' ),
                                'button'   => __( 'شروع مقایسه', 'jaamstore' ),
                                'image'    => 'store/phones.webp',
                                'icon'     => 'arrow-right-left',
                            ),
                        ),
                        'rules'   => $card + array(
                            'icon'  => array(
                                'label' => __( 'آیکون', 'jaamstore' ),
                                'type'  => 'icon',
                            ),
                            'color' => array(
                                'label'   => __( 'پس‌زمینه', 'jaamstore' ),
                                'type'    => 'color',
                                'initial' => '#fff8d7',
                            ),
                        ),
                    ),
                ),
            ),
            'banners'   => array(
                __( 'بنرهای کناری', 'jaamstore' ),
                array(
                    'top'    => array(
                        'label'   => __( 'بنر بالا', 'jaamstore' ),
                        'type'    => 'group',
                        'initial' => array(
                            'title'  => __( 'هدفون و هندزفری', 'jaamstore' ),
                            'mobile' => __( 'ایرپاد', 'jaamstore' ),
                            'image'  => 'store/max.webp',
                        ),
                        'rules'   => $banner,
                    ),
                    'bottom' => array(
                        'label'   => __( 'بنر پایین', 'jaamstore' ),
                        'type'    => 'group',
                        'initial' => array(
                            'title' => __( 'ساعت هوشمند', 'jaamstore' ),
                            'image' => 'store/ultra.webp',
                        ),
                        'rules'   => $banner,
                    ),
                ),
            ),
            'orbs'      => array(
                __( 'دسته‌های سریع', 'jaamstore' ),
                array(
                    'mode'  => $mode,
                    'items' => array(
                        'label'   => __( 'گوی‌ها', 'jaamstore' ),
                        'type'    => 'rows',
                        'initial' => array(),
                        'rules'   => array(
                            'title'    => array( 'label' => __( 'عنوان', 'jaamstore' ) ),
                            'category' => array(
                                'label' => __( 'دسته', 'jaamstore' ),
                                'type'  => 'product_cat',
                            ),
                            'url'      => array(
                                'label' => __( 'لینک', 'jaamstore' ),
                                'type'  => 'url',
                            ),
                            'image'    => array(
                                'label' => __( 'تصویر', 'jaamstore' ),
                                'type'  => 'image',
                            ),
                            'style'    => array(
                                'label'   => __( 'استایل', 'jaamstore' ),
                                'type'    => 'select',
                                'initial' => 'orange',
                                'rules'   => self::orbs(),
                            ),
                            'cord'     => array(
                                'label' => __( 'کابل مکمل', 'jaamstore' ),
                                'type'  => 'toggle',
                            ),
                        ),
                    ),
                ),
            ),
            'first'     => array( __( 'ریل اول', 'jaamstore' ), $rail( __( 'پیشنهادهای ویژه جم', 'jaamstore' ), 'zap' ) ),
            'decisions' => array(
                __( 'بنرهای تصمیم‌گیری', 'jaamstore' ),
                array(
                    'compare' => array(
                        'label'   => __( 'مقایسه', 'jaamstore' ),
                        'type'    => 'group',
                        'initial' => array(
                            'title' => __( 'مقایسه محصولات', 'jaamstore' ),
                            'image' => 'store/lilac.webp',
                            'pair'  => 'store/sage.webp',
                        ),
                        'rules'   => $card + array(
                            'pair' => array(
                                'type'  => 'image',
                                'label' => __( 'تصویر دوم', 'jaamstore' ),
                            ),
                        ),
                    ),
                    'daily'   => array(
                        'label'   => __( 'قیمت روز', 'jaamstore' ),
                        'type'    => 'group',
                        'initial' => array(
                            'title' => __( 'لیست قیمت موبایل', 'jaamstore' ),
                            'image' => 'store/galaxy.webp',
                        ),
                        'rules'   => $card,
                    ),
                ),
            ),
            'brands'    => array(
                __( 'خرید بر اساس برند', 'jaamstore' ),
                array(
                    'mode'   => $mode,
                    'topic'  => array(
                        'label' => __( 'موضوع مقالات', 'jaamstore' ),
                        'type'  => 'category',
                    ),
                    'parent' => array(
                        'label' => __( 'دسته مادر', 'jaamstore' ),
                        'type'  => 'product_cat',
                    ),
                    'items'  => array(
                        'label'   => __( 'برندها', 'jaamstore' ),
                        'type'    => 'rows',
                        'initial' => array(),
                        'rules'   => array(
                            'category' => array(
                                'label' => __( 'دسته', 'jaamstore' ),
                                'type'  => 'product_cat',
                            ),
                        ),
                    ),
                ),
            ),
            'second'    => array( __( 'ریل دوم', 'jaamstore' ), $rail( __( 'لوازم جانبی منتخب', 'jaamstore' ), 'headphones' ) ),
            'magazine'  => array(
                __( 'مجله جم', 'jaamstore' ),
                array(
                    'title'    => array(
                        'label'   => __( 'عنوان', 'jaamstore' ),
                        'type'    => 'text',
                        'initial' => __( 'تازه‌های مجله جم', 'jaamstore' ),
                    ),
                    'count'    => array(
                        'label'   => __( 'تعداد', 'jaamstore' ),
                        'type'    => 'count',
                        'initial' => 3,
                    ),
                    'category' => array(
                        'label' => __( 'دسته نوشته‌ها', 'jaamstore' ),
                        'type'  => 'category',
                    ),
                ),
            ),
            'benefits'  => array(
                __( 'مزایای فروشگاه', 'jaamstore' ),
                array(
                    'items' => array(
                        'label'   => __( 'مزایا', 'jaamstore' ),
                        'type'    => 'rows',
                        'initial' => array(
                            array(
                                'title'       => __( 'ارسال به سراسر ایران', 'jaamstore' ),
                                'description' => __( 'پست یا تیپاکس', 'jaamstore' ),
                                'icon'        => 'truck',
                            ),
                            array(
                                'title'       => __( 'ضمانت اصالت کالا', 'jaamstore' ),
                                'description' => __( 'شرایط گارانتی و بازگشت', 'jaamstore' ),
                                'icon'        => 'shield-check',
                            ),
                            array(
                                'title'       => __( 'مشاوره تخصصی', 'jaamstore' ),
                                'description' => __( 'راهنمایی قبل از خرید', 'jaamstore' ),
                                'icon'        => 'headset',
                            ),
                            array(
                                'title'       => __( 'پیگیری سفارش', 'jaamstore' ),
                                'description' => __( 'بررسی وضعیت درخواست', 'jaamstore' ),
                                'icon'        => 'wallet-cards',
                            ),
                        ),
                        'rules'   => array(
                            'icon'        => array(
                                'label' => __( 'آیکون', 'jaamstore' ),
                                'type'  => 'icon',
                            ),
                            'title'       => array( 'label' => __( 'عنوان', 'jaamstore' ) ),
                            'description' => array( 'label' => __( 'توضیح', 'jaamstore' ) ),
                            'url'         => array(
                                'label' => __( 'لینک', 'jaamstore' ),
                                'type'  => 'url',
                            ),
                        ),
                    ),
                ),
            ),
        );
        $fields   = array();
        foreach ( $sections as $key => [$title, $children] ) {
            $fields[ $key ] = array(
                'label'   => $title,
                'type'    => 'section',
                'initial' => array(),
                'rules'   =>
                    array(
                        'enabled' => array(
                            'label'   => __( 'فعال', 'jaamstore' ),
                            'type'    => 'toggle',
                            'initial' => true,
                        ),
                    ) + $children,
            );
        }
        return $fields;
    }
}
