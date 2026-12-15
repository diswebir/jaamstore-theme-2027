<?php
namespace JaamStore\Admin\ThemeOptions;

final class OptionsSchema {
    public const KEY = 'jaamstore_options';
    public const TABS = [
        'brand'=>'هویت و تنظیمات عمومی', 'contact'=>'تماس و شبکه‌ها', 'header'=>'هدر و مگامنو',
        'home'=>'صفحه اصلی', 'shop'=>'فروشگاه و ویژگی‌ها', 'orders'=>'ثبت و پیگیری سفارش', 'tools'=>'ابزارها و پشتیبان‌گیری',
    ];
    public const ORBS = ['orange'=>'نارنجی موبایل','air'=>'آبی مک‌بوک','graphite'=>'تیره ساعت','buds'=>'کرم هندزفری',
        'speaker'=>'اسپیکر','battery'=>'پاوربانک','plug'=>'شارژر','blue'=>'آبی','sage'=>'سبز','lilac'=>'یاسی'];
    public const COLORS = [
        'مشکی'=>'#242630','سرمه‌ای'=>'#253c60','تیره'=>'#455269','آبی'=>'#89bde5','نقره‌ای'=>'#c5c8cd',
        'طوسی'=>'#9e9e9d','خاکستری'=>'#777e84','گرافیت'=>'#494a4d','مدادی'=>'#4a4a4d','بنفش'=>'#b6a4e1',
        'یاسی'=>'#d3bbee','صورتی'=>'#f9adbf','سبز'=>'#80c4a7','زیتونی'=>'#909979','طلایی'=>'#ddbf83',
        'نارنجی'=>'#ee782d','قرمز'=>'#c13645','زرد'=>'#fbdd62','سفید'=>'#f6f6f6','تیتانیوم'=>'#b6aa9c',
    ];

    // Field tuple: label, control, initial value, choices or nested schema.
    public static function fields(): array {
        $attributes = [];
        if (function_exists('wc_get_attribute_taxonomies')) {
            foreach (wc_get_attribute_taxonomies() as $attr) {
                $attributes[wc_attribute_taxonomy_name($attr->attribute_name)] = $attr->attribute_label ?: $attr->attribute_name;
            }
        }
        $mapping = ['auto'=>'تشخیص خودکار'] + $attributes;
        $groups = ['صفحه‌نمایش و طراحی','سخت‌افزار و حافظه','دوربین','باتری و شارژ','ارتباطات و امکانات'];
        return [
            'brand'=>[
                'name'=>['نام برند','text','جم استور'], 'logo'=>['لوگو • خالی برای لوگوی پیش‌فرض','image'],
                'favicon'=>['نماد سایت','image'], 'about'=>['درباره فروشگاه','area'], 'copyright'=>['کپی‌رایت','area','تمامی حقوق برای جم استور محفوظ است.'],
                'back_top'=>['بازگشت به بالا','toggle',true], 'show_note'=>['نمایش یادداشت کاتالوگ','toggle',true],
                'note'=>['یادداشت کاتالوگ','area','برای اطلاع از قیمت روز و موجودی کالا با فروشگاه تماس بگیرید.'],
            ],
            'contact'=>[
                'mobile'=>['موبایل مشاوره','tel'], 'phone'=>['تلفن دفتر فروش','tel'], 'email'=>['ایمیل','email'],
                'address'=>['نشانی','area'], 'postal'=>['کد پستی','tel'], 'map'=>['مسیریابی گوگل','url'],
                'instagram'=>['اینستاگرام','url'], 'telegram'=>['تلگرام','url'], 'whatsapp'=>['واتساپ','url'],
                'eitaa'=>['ایتا','url'], 'rubika'=>['روبیکا','url'],
            ],
            'header'=>self::header(), 'home'=>self::home(),
            'shop'=>[
                'brand'=>['برند','select','auto',$mapping + ['category'=>'دسته‌بندی']],
                'storage'=>['حافظه داخلی','select','auto',$mapping], 'ram'=>['رم','select','auto',$mapping],
                'color'=>['رنگ‌بندی','select','auto',$mapping],
                'groups'=>['گروه‌های مشخصات فنی','rows',array_map(fn($title)=>compact('title'),$groups),[
                    'title'=>['عنوان گروه'], 'attributes'=>['ویژگی‌های گروه','multi',[],$attributes],
                ]],
                'daily_category'=>['دسته لیست قیمت','product_cat'], 'daily_count'=>['ردیف در صفحه','count',100],
                'daily_banner'=>['بنر لیست قیمت','area','لیست قیمت روز موبایل'],
            ],
            'orders'=>[
                'mode'=>['روش ثبت سفارش','select','inquiry',['inquiry'=>'درخواست استعلام و تأیید تلفنی','online'=>'پرداخت آنلاین ووکامرس']],
                'guide'=>['راهنمای خرید','area','قبل از ثبت سفارش قیمت و موجودی را استعلام کنید.'],
                'shipping'=>['هزینه ارسال','area','هزینه ارسال هنگام تأیید سفارش اعلام می‌شود.'],
                'success'=>['پیام موفقیت','area','درخواست شما با موفقیت ثبت شد.'], 'tracking'=>['راهنمای پیگیری','area','کد پیگیری و شماره موبایل خود را وارد کنید.'],
            ],
        ];
    }

    private static function header(): array {
        $link = ['title'=>['عنوان'], 'category'=>['دسته','product_cat'], 'page'=>['برگه','page'], 'url'=>['لینک یا فیلتر سفارشی','url']];
        $groups = [];
        foreach ([
            ['phones','گوشی موبایل','smartphone','خانواده اپل','سری آیفون ۱۷','orange'],
            ['gear','لوازم جانبی','headphones','گجت‌های پوشیدنی','ساعت هوشمند','ultra'],
            ['mac','مک‌بوک اپل','laptop','سبک و قدرتمند','مک‌بوک ایر','air'],
            ['used','گوشی کارکرده','refresh-cw','خرید اقتصادی','آیفون کارکرده','blue'],
            ['journal','مجله جم','book-open','از مجله جم','بررسی ایرپاد پرو ۲','buds'],
        ] as [$style,$title,$icon,$badge,$promo,$art]) {
            $groups[] = compact('title','icon','badge','promo') + ['style'=>'promo-'.$style,'image'=>"store/$art.webp"];
        }
        $nav = array_map(fn($title)=>compact('title'), ['دسته‌بندی کالاها','فروشگاه','لیست قیمت','مقایسه محصولات','مجله جم']);
        $navFields = ['enabled'=>['نمایش','toggle',true]] + $link;
        return [
            'placeholder'=>['متن جستجو','text','جستجو در محصولات، برندها و دسته‌بندی‌ها…'],
            'suggestions'=>['جستجوهای پیشنهادی','rows',array_map(fn($t)=>['title'=>$t,'query'=>$t],['آیفون ۱۷','سامسونگ A56','ردمی نوت','مک‌بوک ایر','ایرپاد']),[
                'title'=>['عنوان'], 'query'=>['عبارت جستجو'], 'url'=>['لینک جایگزین','url'],
            ]],
            'desktop'=>['منوی دسکتاپ','rows',$nav,$navFields], 'mobile'=>['میانبرهای موبایل','rows',array_slice($nav,0,4),$navFields],
            'mega'=>['گروه‌های مگامنو','rows',$groups,[
                'title'=>['عنوان گروه'], 'icon'=>['آیکون','icon'], 'url'=>['مشاهده همه','url'],
                'mode'=>['چیدمان','select','auto',['auto'=>'از زیردسته‌ها','manual'=>'ستون‌های دستی']], 'parent'=>['دسته مادر','product_cat'],
                'columns'=>['ستون‌های دستی','rows',[],['title'=>['عنوان ستون'],'links'=>['پیوندها','rows',[],$link]]],
                'badge'=>['برچسب پرومو'], 'promo'=>['عنوان پرومو'], 'image'=>['تصویر پرومو','image'],
                'style'=>['رنگ پرومو','select','promo-phones',['promo-phones'=>'موبایل','promo-gear'=>'لوازم جانبی','promo-mac'=>'مک','promo-used'=>'کارکرده','promo-journal'=>'مجله']],
                'target'=>['مقصد پرومو','url'],
            ]],
        ];
    }

    private static function home(): array {
        $banner = ['title'=>['عنوان'], 'mobile'=>['عنوان موبایل'], 'image'=>['تصویر','image'], 'color'=>['پس‌زمینه','color','#fff8d7'], 'url'=>['مقصد','url']];
        $card = ['title'=>['عنوان'], 'subtitle'=>['زیرعنوان'], 'button'=>['متن لینک'], 'image'=>['تصویر','image'], 'url'=>['مقصد','url']];
        $rail = static fn($title,$icon)=>[
            'title'=>['عنوان','text',$title], 'icon'=>['آیکون','icon',$icon], 'url'=>['مشاهده همه','url'], 'count'=>['تعداد','count',10],
            'source'=>['منبع محصولات','select','featured',['manual'=>'انتخاب دستی','featured'=>'ویژه','sale'=>'تخفیف‌دار','latest'=>'تازه‌ترین موجودی دسته']],
            'category'=>['دسته','product_cat'], 'products'=>['کالاهای منتخب','rows',[],['product'=>['محصول','product']]],
        ];
        $mode = ['روش نمایش','select','auto',['auto'=>'خودکار','manual'=>'دستی']];
        $sections = [
            'hero'=>['اسلایدر اصلی',['slides'=>['اسلایدها','rows',[
                ['title'=>'آیفون ۱۷ پرو مکس','subtitle'=>'دوربین ۴۸ مگاپیکسلی، نمایشگر ۶٫۹ اینچی','button'=>'مشاهده مدل‌ها','image'=>'store/studio.webp','icon'=>'apple-mark'],
                ['title'=>'مک‌بوک ایر','subtitle'=>'مدل‌ها را بر اساس حافظه و تراشه بررسی کنید','button'=>'مشاهده مک‌بوک‌ها','image'=>'store/air.webp','icon'=>'apple-mark'],
                ['title'=>'گوشی‌های سامسونگ','subtitle'=>'از سری اقتصادی تا پرچم‌داران گلکسی','button'=>'مشاهده گوشی‌ها','image'=>'store/galaxy.webp'],
                ['title'=>'مقایسه هوشمند','subtitle'=>'قیمت و مشخصات چهار محصول در یک نگاه','button'=>'شروع مقایسه','image'=>'store/phones.webp','icon'=>'arrow-right-left'],
            ],$card + ['icon'=>['آیکون','icon'],'color'=>['پس‌زمینه','color','#fff8d7']]]]],
            'banners'=>['بنرهای کناری',[
                'top'=>['بنر بالا','group',['title'=>'هدفون و هندزفری','mobile'=>'ایرپاد','image'=>'store/max.webp'],$banner],
                'bottom'=>['بنر پایین','group',['title'=>'ساعت هوشمند','image'=>'store/ultra.webp'],$banner],
            ]],
            'orbs'=>['دسته‌های سریع',['mode'=>$mode,'items'=>['گوی‌ها','rows',[],[
                'title'=>['عنوان'],'category'=>['دسته','product_cat'],'url'=>['لینک','url'],'image'=>['تصویر','image'],
                'style'=>['استایل','select','orange',self::ORBS],'cord'=>['کابل مکمل','toggle'],
            ]]]],
            'first'=>['ریل اول',$rail('پیشنهادهای ویژه جم','zap')],
            'decisions'=>['بنرهای تصمیم‌گیری',[
                'compare'=>['مقایسه','group',['title'=>'مقایسه محصولات','image'=>'store/phones.webp'],$card],
                'daily'=>['قیمت روز','group',['title'=>'لیست قیمت موبایل','image'=>'store/orange.webp'],$card],
            ]],
            'brands'=>['خرید بر اساس برند',['mode'=>$mode,'parent'=>['دسته مادر','product_cat'],'items'=>['برندها','rows',[],['category'=>['دسته','product_cat']]]]],
            'second'=>['ریل دوم',$rail('لوازم جانبی منتخب','headphones')],
            'magazine'=>['مجله جم',['title'=>['عنوان','text','تازه‌های مجله جم'],'count'=>['تعداد','count',4],'category'=>['دسته نوشته‌ها','category']]],
            'benefits'=>['مزایای فروشگاه',['items'=>['مزایا','rows',[
                ['title'=>'ارسال به سراسر ایران','description'=>'پست یا تیپاکس','icon'=>'truck'],
                ['title'=>'ضمانت اصالت کالا','description'=>'شرایط گارانتی و بازگشت','icon'=>'shield-check'],
                ['title'=>'مشاوره تخصصی','description'=>'راهنمایی قبل از خرید','icon'=>'headset'],
                ['title'=>'پیگیری سفارش','description'=>'بررسی وضعیت درخواست','icon'=>'wallet-cards'],
            ],['icon'=>['آیکون','icon'],'title'=>['عنوان'],'description'=>['توضیح'],'url'=>['لینک','url']]]]],
        ];
        $fields = [];
        foreach ($sections as $key=>[$title,$children]) {
            $fields[$key] = [$title,'section',[],['enabled'=>['فعال','toggle',true]] + $children];
        }
        return $fields;
    }
}
