# فاز ۸ — سئو، دسترس‌پذیری، امنیت و تحویل

هدف: خروجی قابل نمایه‌سازی بدون تداخل افزونه، پیمایش کیبورد، کاهش وابستگی و کنترل رگرسیون روی فروشگاه خالی و دارای کالا. مسیرها نسبت به پوسته‌اند. Q = `tests/wordpress-quality.php`، V = `tests/quality.cjs`، R = `tests/responsive.cjs`؛ نام‌های دیگر به مجموعه‌های قبلی tests اشاره دارند. «دستی» یعنی پذیرش نهایی آن بخش هنوز نیازمند بررسی انسانی است.

|تسک و هدف|اقلام و شرط پذیرش|شاهد و کنترل|
|---|---|---|
|۸.۰۱ مالکیت سئو|توقف خروجی داخلی هنگام شناسایی Yoast یا Rank Math|inc/Setup/Seo.php:10، Q شبیه‌سازی Yoast؛ دستی هر دو افزونه واقعی|
|۸.۰۲ عنوان|جداکننده و نام از پنل، حفظ عنوان صفحه|inc/Setup/Seo.php:25، بررسی head|
|۸.۰۳ توضیحات|چکیده یا مشخصات بدون تگ و محدود به ۱۶۰ نویسه|inc/Setup/Seo.php:181، Q metadata|
|۸.۰۴ canonical|یک نشانی بدون پارامترهای رهگیری شناخته‌شده؛ عدم افشای متن رمزدار|inc/Setup/Seo.php:109، Q canonical و HTTP|
|۸.۰۵ اشتراک|نوع، عنوان، توضیح، نشانی، تصویر موجود و fa_IR|inc/Setup/Seo.php:213، Q metadata|
|۸.۰۶ تقویم|Intl فارسی یا تبدیل جایگزین، بدون تغییر تاریخ ذخیره‌شده|inc/Magazine/Journal.php:97، wordpress-journal مرز کبیسه|
|۸.۰۷ فروشگاه|Store در خانه از اطلاعات واقعی پنل|inc/Setup/Seo.php:140، HTTP خانه|
|۸.۰۸ مسیر|BreadcrumbList از همان آرایه لینک‌ها و عنوان‌ها|inc/Setup/Seo.php:48، Q schemas|
|۸.۰۹ کالا|نام، برند، شناسه و تصاویر در صورت وجود|inc/Setup/Seo.php:61، Q offer|
|۸.۱۰ پیشنهاد|قیمت ریالی، موجودی، بازه متغیر؛ عدم درج قیمت استعلامی|inc/Setup/Seo.php:77، Q IRT، stock، inquiry|
|۸.۱۱ مقاله|Article شامل نویسنده، تاریخ استاندارد و تصویر موجود|inc/Setup/Seo.php:160، Q schemas|
|۸.۱۲ پرسش|FAQPage فقط با سؤال معتبر و بدون مالک بیرونی|template-parts/service/faq.php:27، wordpress-journal|
|۸.۱۳ پرش و فوکوس|مقصد main، حلقه طلایی و بهبود کنتراست|header.php:10، assets/css/globals.css:101، R؛ دستی ممیزی WCAG|
|۸.۱۴ جستجو|combobox با پنجره نتایج، وضعیت و حرکت کلیدی|template-parts/navigation/search-bar.php:9، navigation.cjs|
|۸.۱۵ منو و مودال|expanded و controls، عنوان دیالوگ و قفل پیمایش|template-parts/navigation/desktop-megamenu.php:9، navigation.cjs|
|۸.۱۶ کنترل‌ها|سوییچ موجودی و انتخاب دوحالته با وضعیت خوانا|woocommerce/archive-product.php:36، V و storefront.cjs|
|۸.۱۷ متن دوزبانه|جداسازی کد، تماس و مشخصات|template-parts/service/customer.php:47، template-parts/ui/specs.php:9، دستی متن ترکیبی|
|۸.۱۸ اختیارات|manage_options، edit_post و manage_product_terms همراه edit_term|inc/Admin/MetaBoxes/Manager.php:27 و 42، wordpress-admin|
|۸.۱۹ فرم|nonce، پالایش فیلد و فراردهی JSON|inc/Admin/ThemeOptions/AjaxHandlers.php:24، inc/Admin/MetaBoxes/Manager.php:63، Q safe JSON و wordpress-admin|
|۸.۲۰ نشست|کوکی HttpOnly و Lax، مالکیت و مبدأ درخواست|inc/Commerce/Sessions.php:81، wordpress-commerce|
|۸.۲۱ ثبت|پس از ۱۰ تلاش POST پاسخ ۴۲۹|inc/Commerce/Orders.php:85، Q rate POST|
|۸.۲۲ پیگیری|پس از ۳۰ تلاش GET پاسخ ۴۲۹ مستقل|inc/Commerce/Orders.php:85، Q rate GET|
|۸.۲۳ دارایی عمومی|عدم درج jQuery و CSS بلاک در خروجی عادی؛ حفظ وابستگی درگاه‌های بیرونی|inc/Setup/ClassicMode.php:30، R و Q|
|۸.۲۴ خرید|افزودن از کارت با API ووکامرس و تازه‌سازی نشست|assets/js/store.js:152، commerce و storefront؛ دستی خرید واقعی|
|۸.۲۵ تنوع|انتخاب Vanilla، همگامی فرم، قیمت، تعداد، موجودی و بازنشانی|assets/js/variations.js:1، V؛ دستی مسیر AJAX تنوع زیاد|
|۸.۲۶ دارایی ادمین|بارگذاری مشروط پنل، رسانه و ادیتور|inc/Admin/ThemeOptions/OptionsPage.php:21، بررسی کد؛ دستی شبکه پیشخوان|
|۸.۲۷ کش منو|تطابق ورودی و زبان، بازسازی بعد از تغییر|inc/Navigation/MegaMenuResolver.php:74، Q و wordpress-navigation|
|۸.۲۸ شمارنده|کش شمارش سلسله‌مراتبی و پاک‌سازی روی محصول، دسته یا تنظیمات|inc/Navigation/MegaMenuResolver.php:57، Q counts و invalidation|
|۸.۲۹ کلاسیک|غیرفعال بودن بلوک نوشته، برگه، محصول و ابزارک|inc/Setup/ClassicMode.php:7، Q classic؛ دستی فونت ویرایشگر|
|۸.۳۰ پنل|۷ تب، ذخیره، رسانه، ۲۳ تصویر، گروه، چیدمان، نگاشت و ساخت برگه خالی|inc/Admin/ThemeOptions/OptionsPage.php:21، Q art و wordpress-admin؛ دستی گردش کامل تب‌ها|
|۸.۳۱ فروشگاه خالی|عدم خطای صفحه و سرریز بدون محصول|R، ۱۷ مسیر در سه عرض؛ نصب آزمایشی با حذف محصولات|
|۸.۳۲ فروشگاه دارای کالا|اتصال داده‌ها به فروشگاه، مقایسه، سفارش، مقاله و خدمات|wordpress-integration تا wordpress-journal، R روی ۱۸ مسیر؛ دستی ورود کالا از پیشخوان|
|۸.۳۳ تطابق بصری|۳۷۵، ۹۰۰ و ۱۴۴۰؛ ساختار و عرض خودکار، تطابق پیکسلی دستی|tests/responsive.cjs:1، نیازمند تأیید بصری|

## اجرا و حدود آزمون

- فقط پایگاه دورریختنی: ترتیب `wp eval-file` و DOM در `.github/workflows/theme.yml`. آزمون Q در فرایند مستقل و بعد از سایر تست‌ها اجرا شود؛ برای شبیه‌سازی افزونه ثابت تعریف می‌کند.
- برای R ابتدا HTML خروجی درخواست‌های عمومی WordPress را در یک پوشه خارج مخزن ذخیره کنید؛ یک فایل `.html` برای هر مسیر با URL مطلق دارایی‌های قالب. `playwright-core` و Chromium لازم است. از ریشه مخزن `node tests/responsive.cjs /path/to/html /path/to/chromium` را اجرا کنید. این مرحله محلی است، نه CI. با سبد خالی، برای ثبت HTML تسویه‌حساب فقط در محیط تست فیلتر `woocommerce_checkout_redirect_empty_cart` را موقتاً false کنید.
- مسیرها: خانه، فروشگاه، دسته‌ها، قیمت روز، تک‌کالا (فقط مجموعه دارای کالا)، مقایسه، علاقه‌مندی، سبد، تسویه، پیگیری، حساب، مجله، مقاله، FAQ، قوانین، مجوزها، تماس و ۴۰۴. تست آفلاین با JS خاموش، جهت، main، استایل، نبود دارایی‌های زائد و سرریز افقی را می‌سنجد. تعامل‌ها در jsdom جداگانه اجرا می‌شوند.
- پذیرش دستی باقی‌مانده: مقایسه تصاویر با رفرنس در هر سه عرض، منوی باز، دراور و نوار موبایل، مقایسه چهار کالا، کد JM، فهرست و اندازه متن، صفحه‌خوان و کنتراست همه حالت‌ها، اندازه‌گیری LCP/INP/CLS روی میزبان واقعی. عبور R به معنی برابری پیکسلی یا صدور گواهی AA نیست.
