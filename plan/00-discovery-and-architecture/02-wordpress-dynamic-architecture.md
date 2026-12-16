# معماری پویای قالب وردپرس جم استور (بدون گوتنبرگ و بدون هاردکد)

این سند معماری مهندسی قالب `jaamstore` را بر پایه **WordPress 7.2**، **PHP 8.4** و **WooCommerce** تعریف می‌کند. تمام بخش‌های قالب به گونه‌ای طراحی می‌شوند که به هیچ شناسه محصول یا نامک هاردکدشده‌ای وابسته نباشند و ۱۰۰٪ با محتوایی که شما در پیشخوان کلاسیک می‌سازید کار کنند.

---

## ۱. چهار اصل کلیدی معماری

1. **تجربه مدیریت ۱۰۰٪ کلاسیک (Pure Classic Admin Experience)**:
   - غیرفعال‌سازی کامل گوتنبرگ در پست‌ها، برگه‌ها، محصولات و ابزارک‌ها بدون نیاز به نصب افزونه اضافی `Classic Editor`.
   - ارائه **داشبورد تنظیمات کلاسیک اختصاصی** و **متاباکس‌های کلاسیک ساختاریافته** با رابط کاربری راست‌چین، فونت وزیرمتن، تکرارگرهای مرتب‌شونده (Sortable Repeaters) و اتصال به کتابخانه رسانه وردپرس (`wp.media`).
2. **اتصال پویا به ووکامرس (Dynamic WooCommerce Binding)**:
   - محصولات، قیمت‌ها، موجودی، تصاویر گالری، دسته‌بندی‌ها (`product_cat`) و ویژگی‌ها (`Attributes`) مستقیماً از جداول استاندارد ووکامرس خوانده می‌شوند.
   - استایل‌های پیش‌فرض فرانت‌اند ووکامرس و گوتنبرگ غیرفعال (`dequeue`) می‌شوند تا ظاهر سایت میلی‌متری مطابق رفرنس باشد.
3. **لایه تطبیق هوشمند و بدون خطا (Graceful Empty & Dynamic Fallbacks)**:
   - وقتی سایت تازه راه‌اندازی شده و هنوز محصول، دسته یا مقاله‌ای ثبت نکرده‌اید، هیچ خطای PHP یا لینک شکسته‌ای رخ نمی‌دهد؛ بخش‌ها به صورت هوشمند یا از مقادیر پیش‌فرض قابل ویرایش در پنل کلاسیک تغذیه می‌شوند یا وضعیت خالی شکیل (`.empty-state`) نمایش می‌دهند.
4. **فرانت‌اند فوق‌سریع بدون فریم‌ورک سنگین (SSR + Vanilla ES6 Modules)**:
   - مارکاپ اولیه توسط PHP در سرور رندر می‌شود (بهترین سئو و سرعت LCP) و تعاملات پویا (جستجوی زنده AJAX، مگامنو، اسلایدرها، سبد خرید، علاقه‌مندی، مقایسه ۴ محصولی و تغییر سایز فونت مقاله) با ماژول‌های سبک JavaScript اجرا می‌گردند.

---

## ۲. ساختار درختی کامل فایل‌ها و پوشه‌های قالب

```text
wp-content/themes/jaamstore/
├── style.css                               # هدر استاندارد معرفی قالب وردپرس
├── rtl.css                                 # فعال‌سازی جهت راست‌به‌چپ در هسته وردپرس
├── screenshot.png                          # تصویر پیش‌نمایش قالب در بخش نمایش ← پوسته‌ها
├── functions.php                           # نقطه ورود قالب و ثبت PSR-4 Autoloader برای فضای نام JaamStore\
├── index.php                               # قالب پشتیبان اصلی
├── front-page.php                          # صفحه اصلی فروشگاه (متصل به تنظیمات «صفحه اصلی ساز کلاسیک»)
├── header.php                              # skip-link، هدر، جستجوی زنده، مگامنو، دراور و نوار پایین موبایل
├── footer.php                              # فوتر ۴ ستونه، نوار شناور CompareTray، اعلان Toast و wp_footer()
├── home.php                                # آرشیو اصلی مجله جم (/blog)
├── archive.php                             # آرشیو دسته‌بندی‌ها و موضوعات مجله جم
├── single.php                              # صفحه مطالعه مقاله (با کنترل سایز فونت ۱۵–۲۲ و تولید خودکار TOC)
├── page.php                                # قالب پیش‌فرض برگه‌های عمومی کلاسیک
├── 404.php                                 # صفحه ۴۰۴ اختصاصی جم استور
│
├── page-templates/                         # قالب‌های اختصاصی برگه (قابل انتخاب از باکس کلاسیک «ویژگی‌های برگه»)
│   ├── template-categories.php             # همه دسته‌بندی‌ها (/categories)
│   ├── template-daily-price.php            # لیست قیمت روز (/daily-price)
│   ├── template-compare.php                # مقایسه پیشرفته محصولات (/compare)
│   ├── template-wishlist.php               # علاقه‌مندی‌ها (/wishlist)
│   ├── template-cart.php                   # سبد خرید (/cart)
│   ├── template-checkout.php               # ثبت درخواست سفارش (/checkout)
│   ├── template-tracing.php                # پیگیری سفارش (/tracing)
│   ├── template-account.php                # حساب کاربری (/my_account)
│   ├── template-faq.php                    # سوالات متداول (/faq — متصل به متاباکس کلاسیک سوالات)
│   ├── template-terms.php                  # قوانین و مقررات (/terms — متصل به متاباکس کلاسیک بندهای قوانین)
│   ├── template-licenses.php               # مجوزهای فروشگاه (/licenses — متصل به متاباکس کلاسیک مجوزها/اینماد)
│   └── template-contact.php                # ارتباط با ما (/contact — متصل به متاباکس کلاسیک تماس و نقشه)
│
├── woocommerce/                            # قالب‌های اختصاصی ووکامرس با مارکاپ ۱۰۰٪ مشابه رفرنس
│   ├── archive-product.php                 # صفحه فروشگاه (/shop) و آرشیو دسته‌بندی/برند (/product-category/*)
│   └── single-product.php                  # صفحه تک‌محصول ۳ ستونه (/shop/{slug})
│
├── template-parts/                         # اجزای ماژولار رابط کاربری فرانت‌اند
│   ├── ui/                                 # crumbs, page-head, section-title, empty-state, money
│   ├── navigation/                         # brand, search-bar, desktop-megamenu, mobile-drawer, mobile-bottom-nav, compare-tray
│   ├── home/                               # store-hero, category-row, decision-links, brand-choices, magazine-tease, benefits
│   ├── catalog/                            # product-card, product-rail, filter-form, category-strip, results-toolbar, price-table, pagination
│   └── magazine/                           # article-card
│
├── inc/                                    # معماری شیءگرای بک‌اند قالب (Namespace: JaamStore\)
│   ├── Bootstrap.php                       # راه‌انداز سرویس‌های فرانت‌اند و ادمین
│   ├── Setup/
│   │   ├── ThemeSetup.php                  # پشتیبانی‌های قالب، سایزهای تصویر، Nav Menus، پاک‌سازی هد
│   │   ├── ClassicMode.php                 # غیرفعال‌سازی کامل گوتنبرگ و پیکربندی ویرایشگر کلاسیک TinyMCE RTL
│   │   ├── Enqueue.php                     # بارگذاری فونت، CSS، ماژول‌های JS فرانت‌اند و استایل‌های پنل ادمین
│   │   └── Permalinks.php                  # مدیریت مسیرها، نامک‌های مستعار فارسی و برگه‌های سیستمی
│   ├── Admin/                              # لایه داشبورد ادمین حرفه‌ای کلاسیک
│   │   ├── ThemeOptions/
│   │   │   ├── OptionsPage.php             # رندر پنل تنظیمات کلاسیک ۷ تبی «جم استور» در پیشخوان
│   │   │   ├── OptionsSchema.php           # تعریف پیش‌فرض‌ها، Sanitization و ساختار ذخیره‌سازی jaamstore_options
│   │   │   ├── AjaxHandlers.php            # ذخیره AJAX تنظیمات، جستجوی AJAX محصول/دسته و ساخت برگه‌های سیستمی
│   │   │   └── StudioPresets.php           # کاتالوگ ۲۳ تصویر استودیویی و ۱۰ تصویر Fallback برای انتخابگر بصری ادمین
│   │   └── MetaBoxes/
│   │       ├── ProductMetaBox.php          # متاباکس کلاسیک محصول (نام کوتاه، استعلامی، رنگ‌بندی، گارانتی، مشخصات فنی)
│   │       ├── CategoryTermMeta.php        # فیلدهای کلاسیک دسته‌بندی محصول (تصویر گوی، استایل رنگ، Fallback، ترتیب)
│   │       ├── ArticleMetaBox.php          # متاباکس کلاسیک نوشته‌های مجله (موضوع، مقاله ویژه، زمان مطالعه)
│   │       ├── ServicePagesMetaBox.php     # متاباکس‌های تکرارگر کلاسیک برگه‌های FAQ، قوانین، مجوزها و تماس
│   │       └── OrderAdminColumns.php       # ستون و متاباکس کد پیگیری JM... در لیست سفارش‌های کلاسیک ووکامرس
│   ├── Catalog/
│   │   ├── Normalizer.php                  # تبدیل اعداد فارسی/لاتین، نرمال‌ساز جستجوی فارسی/انگلیسی و shortName هوشمند
│   │   ├── AttributeMapper.php             # نگاشت پویای ویژگی‌های ووکامرس ادمین به برند، رم، حافظه، رنگ و گروه‌های مشخصات
│   │   ├── ProductAdapter.php              # تبدیل WC_Product به DTO استاندارد قالب + ایندکس خودکار هنگام save_post
│   │   └── CollectionQuery.php             # موتور کوئری، جستجو، فیلترهای ترکیبی و ۴ حالت مرتب‌سازی روی ووکامرس
│   ├── Navigation/
│   │   └── MegaMenuResolver.php            # تولید ساختار مگامنو و دراور از تنظیمات «مگامنو ساز کلاسیک» و دسته‌های واقعی
│   ├── Api/
│   │   ├── RestController.php              # ثبت مسیرهای /wp-json/jaamstore/v1/*
│   │   ├── CatalogEndpoint.php             # GET /catalog (جستجوی زنده هدر و انتخابگر صفحه مقایسه)
│   │   ├── StateEndpoint.php               # GET & POST /state (همگام‌سازی سبد، علاقه‌مندی و مقایسه با کوکی jaam_session)
│   │   └── OrdersEndpoint.php              # POST & GET /orders (ثبت درخواست سفارش در ووکامرس و پیگیری با کد JM...)
│   ├── Magazine/
│   │   └── ContentParser.php               # استخراج خودکار فهرست مطالب (TOC) از H2/H3 ویرایشگر کلاسیک و زمان مطالعه
│   └── UI/
│       └── Icons.php                       # رندر SVG آیکون‌های Lucide در فرانت‌اند و انتخابگر آیکون پنل ادمین
│
└── assets/
    ├── fonts/vazirmatn/                    # فایل‌های woff2 وزیرمتن (مشترک بین سایت، ادیتور کلاسیک و پنل تنظیمات)
    ├── css/
    │   ├── reset.css, globals.css, navigation.css, storefront.css, shop.css, compare.css, content.css, orders.css
    │   ├── admin-panel.css                 # استایل اختصاصی، مدرن و RTL داشبورد کلاسیک و متاباکس‌های جم استور
    │   └── editor-style.css                # استایل داخل ویرایشگر کلاسیک TinyMCE با فونت وزیرمتن
    ├── js/
    │   ├── main.js, store.js, navigation.js, sliders.js, catalog.js, compare.js, orders.js, content.js
    │   └── admin-panel.js                  # منطق تب‌ها، تکرارگرهای Drag & Drop، آپلودر رسانه، انتخابگر رنگ و ذخیره AJAX پنل ادمین
    └── images/
        ├── store/                          # ۲۳ فایل WebP استودیویی کپی‌شده از refrence/public/store/
        └── fallbacks/                      # ۱۰ فایل PNG/JPG جایگزین کپی‌شده از refrence/public/images/
```
