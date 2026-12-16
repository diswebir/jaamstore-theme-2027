# بازبینی سراسری جم استور — مبنا 1f0bb5a

هدف `plan/README.md`: پوسته فروشگاهی پویا، مدیریت کلاسیک و تطابق ظاهری و تعاملی با رفرنس. دو اصل اول با fixture و آزمون کد پشتیبانی شده‌اند. ۳۳ تصویر همسان بایتی‌اند؛ این به معنی همسانی تمام صفحه‌ها نیست. هیچ تغییر یا داده آزمایشی در پلن، رفرنس یا نصب مشتری لازم نیست.

## روش و نمره

این گزارش ۲۸ سند را به ترتیب شماره پوشه و فایل فهرست می‌کند. شاهدها نقطه شروع بررسی هستند، نه ادعای اثبات تک‌تک جملات. نمره فنی اجرای هماهنگ‌کننده = ۱۰ × تعداد کارگر موفق تقسیم بر کل کارگران اجراشده؛ خرابی هر کارگر، اجرای کل را ناموفق می‌کند. شش کارگر اصلی اولیه شامل دارایی، ناوبری، ویترین، سفارش، مجله و تنوع؛ دو کارگر یکپارچگی سند و دو کارگر مرورگر برای دو وضعیت کاتالوگ. در دور نهایی پنل کلاسیک نیز جداگانه اضافه شد. این‌ها فرایندهای مستقل تست با نقش تخصصی‌اند، نه مدل‌های زبانی مستقل.

- دور اول: ۶ از ۱۰؛ لینک بی‌نام فوتر در هر دو مجموعه و دیالوگ‌های بی‌نام در فیلتر، انتخابگر و گالری.
- دور دوم: ۸ از ۱۰؛ ساختار اصلاح شد، اما axe هنگام ورود دکمه بنر موبایل نسبت ۳٫۸۷ را ثبت کرد. انیمیشن شفافیت متن با حرکت بدون محوشدن جایگزین شد، بدون غیرفعال‌کردن قاعده کنتراست.
- دور سوم: ۱۰ از ۱۰ روی همان کارگران. دور نهایی بعد از گسترش تست‌ها و تولید دوباره HTML: ۱۱ از ۱۱. نمره فنی ۱۰/۱۰؛ نه نمره تضمین کل محصول.

برای نمره شواهد هر سند: ۴ امتیاز پیاده‌سازی اصلی، ۳ آزمون رفتاری مسیر اصلی، ۲ آزمون حالت مرزی، ۱ تأیید مستقل معیار نهایی (مثل مقایسه فایل اصلی، بررسی مرورگری مرتبط، یا تأیید سرویس خارجی). هر معیار کامل، نیمه یا فاقد شاهد است. نمره بازبینی مهندسی تخمینی است، مستقل از نرخ عبور تست. ۹ یعنی معیار نهایی هنوز باز است. وزن سندها برابر است. آزمون ظاهری بدون مقایسه تصویر برای اثبات تطابق بصری کافی نیست.

|سند|نتیجه و شاهد کد نسبت به پوسته|آزمون اصلی و محدودیت|از ۱۰|
|---|---|---|---:|
|00.01|دارایی و حذف دمو؛ assets/images، footer.php:1|audit.cjs:8، تطبیق ۲۳+۱۰ فایل|10|
|00.02|راه‌اندازی پویا؛ inc/Bootstrap.php:6، functions.php:5|smoke و رندر دو کاتالوگ؛ ساختار فایل‌ها عین درخت پیشنهادی نیست|9.5|
|00.03|۱۴ برگه و مسیرهای جایگزین؛ inc/Setup/Permalinks.php:58,109|wordpress-integration.php:16، اجرای تکراری؛ همه redirectهای فارسی در HTTP مستقل تست نشده|9|
|00.04|نصب؛ inc/Setup/Permalinks.php:99|فعال‌سازی در CI؛ تنظیم پیوند یکتا و خانه ثابت با مدیر است|9|
|01.01|قالب کلاسیک؛ style.css:8، inc/Setup/ClassicMode.php:7|wordpress-quality، نسخه فعلی ۱٫۱٫۰ به جای ۱٫۰٫۰ سند؛ نسخه عقب نرفت|9.5|
|01.02|فونت و خروجی CSS؛ assets/css/fonts.css:1، tools/build-css.mjs|بازسازی و Chromium؛ همه توکن‌ها و پیکسل‌ها مقایسه نشده|9|
|01.03|SVG و اجزای مشترک؛ inc/UI/Icons.php:32، template-parts/ui/crumbs.php:1|admin و بررسی سند؛ همه حالت‌های آیکون دستی بررسی نشده|9|
|02.01|۷ تب و تنظیمات؛ inc/Admin/ThemeOptions/OptionsPage.php:19|admin.cjs و wordpress-admin.php:72؛ رسانه و sortable شبیه‌سازی شده‌اند|9|
|02.02|محصول و دسته؛ inc/Admin/MetaBoxes/Manager.php:26,42|wordpress-admin.php:90، nonce نامعتبر، ایجاد و ویرایش؛ بدون مرورگر واقعی پیشخوان|9|
|02.03|مقاله و خدمات؛ inc/Admin/MetaBoxes/ServicePagesMetaBox.php:50|wordpress-admin.php:105، خاموشی TOC و حفظ داده بین قالب‌ها|9|
|02.04|پذیرش پنل؛ inc/Admin/ThemeOptions/AjaxHandlers.php:24|wordpress-admin.php:43، ذخیره و بازیابی، رد نسخه ناقص؛ آپلود واقعی باز است|9|
|03.01|اتصال داده و ایندکس؛ inc/Catalog/ProductIndex.php:11|wordpress-integration و متغیر ناموجود در قیمت ساختاریافته|10|
|03.02|جستجوی فارسی، لاتین و فیلتر؛ inc/Catalog/Normalizer.php:1|catalog.php:16 و یکپارچگی Woo و REST|10|
|03.03|قرارداد کاتالوگ؛ inc/Catalog/CollectionQuery.php:1|catalog و integration؛ تطابق قیمت تنوع و موجودی|10|
|04.01|جستجوی زنده؛ assets/js/navigation.js:17|navigation.cjs، تأخیر، لغو و تکرار؛ شبکه شبیه‌سازی شده|9|
|04.02|مگامنو؛ inc/Navigation/MegaMenuResolver.php:57|wordpress-navigation و navigation.cjs، کش و پیمایش؛ مقایسه بصری حالت باز مانده|9|
|04.03|موبایل و فوتر؛ footer.php:9، template-parts/navigation/mobile-drawer.php:5|navigation و axe؛ آزمون لمس دستگاه واقعی باز است|9|
|05.01|خانه پویا؛ front-page.php:12، assets/css/storefront.css:50|storefront و پنل، چیدمان و بنر؛ تطابق تصویری باز|9|
|05.02|کارت و ریل؛ template-parts/catalog/product-card.php:12|storefront.cjs، swipe و حلقه؛ تأیید بصری باز|9|
|05.03|آرشیو و فیلتر؛ woocommerce/archive-product.php:31|storefront و بررسی دیالوگ در audit؛ ظاهر باز فیلتر دستی|9|
|05.04|محصول و قیمت روز؛ woocommerce/single-product.php:30، page-templates/template-daily-price.php:11|quality و storefront؛ AJAX تنوع پرتعداد واقعی باز|9|
|06.01|نشست و REST؛ inc/Commerce/Sessions.php:77|wordpress-commerce و commerce؛ انقضای زمان واقعی و هم‌زمانی باز|9|
|06.02|مقایسه چهارتایی؛ assets/js/compare.js:70|commerce.cjs:76، فیلتر، انتخابگر و سقف چهار؛ ظاهر پرشده باز|9|
|06.03|سفارش و پیگیری؛ inc/Setup/ClassicMode.php:53، assets/js/orders.js:96|wordpress-commerce.php:112، commerce.cjs؛ دارایی پرداخت و رویداد تأیید شد، بانک واقعی نه|9|
|07.01|مجله و مطالعه؛ inc/Magazine/ContentParser.php:8|wordpress-journal و journal.cjs؛ ویدیو و ارسال دیدگاه واقعی باز|9|
|07.02|خدمات و ۴۰۴؛ template-parts/service/page.php:8، 404.php:2|wordpress-journal و HTTP؛ نشان و نقشه بیرونی باز|9|
|08.01|سئو و دسترسی؛ inc/Setup/Seo.php:61، tests/responsive.cjs در ریشه|quality، integration، axe و JSON-LD؛ افزونه‌های واقعی و صفحه‌خوان باز|9|
|08.02|امنیت، کارایی و QA؛ inc/Commerce/Orders.php:85، inc/Setup/ClassicMode.php:30|quality و مرورگر؛ LCP/INP/CLS واقعی و مقایسه کامل رفرنس هنوز نداریم|9|

میانگین شواهد: ۲۵۷ از ۲۸۰ = **۹٫۱۸ از ۱۰**. این امتیاز با تکرار همان تست‌های سبز بالا نمی‌رود. برای گذر از ۹٫۵ حداقل ۱۰ امتیاز دیگر در ستون شواهد لازم است. اولویت بعدی: مقایسه تصویری با داده همسان، آزمون تعامل واقعی پنل و پرداخت آزمایشی.

## اجرای مجدد

پس از ساخت fixture یک‌بارمصرف طبق `.github/workflows/theme.yml` و نصب jsdom@26.1.0 از ریشه:

```sh
node tests/audit.cjs "$JAAM_NAV_HTML"
```

برای کارگران مرورگر، `playwright-core@1.50` و `axe-core@4.10.3` نیز نصب شوند. دو پوشه HTML طبق tests/phase-8.md تهیه شوند؛ Html حاوی داده مشتری استفاده نشود. خروجی مرورگر آفلاین است، scriptهای صفحه حذف می‌شوند؛ فقط اسکنر محلی با قواعد WCAG A/AA تا ۲٫۱ اجرا می‌شود. نتایج incomplete و وضعیت‌های تعاملی، تأیید دستی می‌خواهند. CI فقط کارگران بدون نیاز به پوشه صفحات را اجرا می‌کند.

```sh
JAAM_AXE=1 CHROMIUM_PATH=/path/to/chromium node tests/audit.cjs "$JAAM_NAV_HTML" /path/to/full /path/to/empty
```
