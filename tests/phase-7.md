# فاز ۷ — مجله و خدمات کلاسیک
هدف: انتشار و خواندن مقاله و مدیریت خدمات بدون بلوک، واردکردن داده یا وابستگی به محتوای نمونه.
شاهدها نسبت به ریشه پوسته‌اند. W = tests/wordpress-journal.php، D = tests/journal.cjs. بازبینی بصری دستی جدا از آزمون خودکار است.

|شناسه و هدف|اقلام و معیار پذیرش|شاهد و آزمون|
|---|---|---|
|۷.۱ مسیر مجله|صفحه نوشته‌ها و حالت آخرین نوشته‌ها، بدون جایگزینی خانه فروشگاه|home.php:2، page.php:3، W editable subtitle|
|۷.۲ مدیریت سربرگ|عنوان برگه و زیرعنوان پنل برند، بدون محتوای نمایشی|template-parts/magazine/archive.php:19، W editable subtitle|
|۷.۳ مرور موضوع|همه مقاله‌ها، دسته‌های وردپرس و آرشیو جاری|archive.php:2، template-parts/magazine/archive.php:32، W topic strip و category archive|
|۷.۴ جستجوی عمومی|فقط نوشته منتشرشده بدون رمز، جستجوی کل مجموعه|inc/Magazine/Journal.php:63، W query و protected|
|۷.۵ جستجوی زنده|تأخیر ۱۸۰، لغو قبلی، رد پاسخ دیرهنگام و تلاش مجدد|assets/js/journal.js:28، D abort و retry|
|۷.۶ ویژه|جدیدترین انتخاب، فقط صفحه اول، بدون تکرار یا تزریق در جستجو|inc/Magazine/Journal.php:73، W feature not duplicated|
|۷.۷ کارت|تصویر، دسته، تاریخ، عنوان، خلاصه و لینک؛ شبکه سه‌ستونی و ویژه طلایی|template-parts/magazine/card.php:8، W featured card؛ دستی نسبت تصویر و شکست ستون|
|۷.۸ تقویم|تاریخ محلی با ارقام فارسی و مرز کبیسه|inc/Magazine/Journal.php:89، W Nowruz و leap day|
|۷.۹ صفحه‌بندی|شماره فارسی و عدم تکرار ویژه در صفحه دوم|template-parts/magazine/archive.php:42، W pagination|
|۷.۱۰ پردازش متن|فقط H2/H3 خروجی فیلترشده، حفظ متن درونی و شناسه معتبر، رفع برخورد|inc/Magazine/ContentParser.php:8، W unique IDs و idempotent parsing|
|۷.۱۱ دسترسی به بخش‌ها|فهرست دسکتاپ و details موبایل با مقصد معتبر، حذف در حالت خاموش یا خالی|single.php:20، W two TOCs و disabled و empty، D مقصدها|
|۷.۱۲ اندازه خواندن|کم و زیاد کردن و ماندگاری ۱۵ تا ۲۲ پیکسل|assets/js/journal.js:1، D persisted size|
|۷.۱۳ زمان مطالعه|زمان محاسباتی یا جایگزین دستی همراه تاریخ و دسته|single.php:34، W automatic و manual minutes|
|۷.۱۴ متن کلاسیک|حفظ نقل قول، جدول، فهرست، تصویر ترازدار، کپشن، ویدیو و iframe|assets/css/content.css:746، W classic HTML؛ دستی پخش و تراز|
|۷.۱۵ دیدگاه|فهرست، فرم در وضعیت باز و پاسخ تودرتو|comments.php:2، W comments؛ دستی ثبت پاسخ|
|۷.۱۶ مرتبط|حداکثر سه هم‌دسته عمومی به جز خود مقاله|single.php:45، W related cap|
|۷.۱۷ خدمات مشترک|منوی راست، محتوای چپ، دعوت تماس، رعایت رمز|template-parts/service/page.php:8، W shared layout؛ دستی RTL|
|۷.۱۸ پرسش‌ها|اولویت گروه معتبر، بازگشت به ویرایشگر و جستجوی سؤال و پاسخ|template-parts/service/faq.php:2، W FAQ precedence و fallback، D FAQ|
|۷.۱۹ قوانین|هشدار، اولویت بند دستی و تبدیل سرتیترهای ویرایشگر|template-parts/service/terms.php:2، W terms headings و manual terms precedence|
|۷.۲۰ مجوزها|کارت مرکزی، آیکون، عنوان، شرح، کد امن نماد و تصویر|template-parts/service/licenses.php:2، W badge safety؛ دستی نماد زنده|
|۷.۲۱ مکان|عنوان، نشانی، کد پستی، مسیر، تصویر جایگزین و نقشه مجاز|template-parts/service/contact.php:6، W contact data و map allowlist|
|۷.۲۲ کانال‌ها|لینک تلفن، موبایل، ایمیل و شبکه‌های تنظیم‌شده؛ حذف خالی‌ها|template-parts/service/contact.php:17، W contact data؛ دستی مقصدها|
|۷.۲۳ برگه عادی|مسیر، عنوان، جعبه متن کلاسیک و صفحات داخلی|page.php:9، W ordinary page|
|۷.۲۴ خطای آدرس|وضعیت ۴۰۴، نماد جستجو، پیام و بازگشت به خانه|404.php:2، W 404؛ دستی رنگ و نماد|

اجرا فقط روی نصب دورریختنی پس از تست‌های قبلی با JAAM_DISPOSABLE=1 و JAAM_NAV_HTML در محیط؛ ترتیب دقیق در .github/workflows/theme.yml. آزمون DOM خروجی واقعی قالب و پاسخ شبکه شبیه‌سازی‌شده دارد. برای بازبینی دستی عرض‌های ۳۶۰، ۷۶۸ و ۱۲۸۰ را بررسی کنید.
