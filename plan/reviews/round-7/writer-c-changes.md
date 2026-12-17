# نویسنده C — تغییرات دور ۸ (فاز ۳ و ۴)

فقط پنج سند فاز ۳ و ۴ ویرایش شد؛ متن بازنده حذف شد، نه حاشیه. مبنا: سنتز دور ۷ و گزارش‌های wp-woo-senior، seo-performance، security-appsec، ux-ui، pm-atomic، qa-test و software-architect.

## حکم‌های الزامی

- **توالی canonical:** چاپ توالی در `03/02 §3.8` و شمارش پارامتر گیت همان سند حذف شد؛ فقط ارجاع به توالی حاکم `00/03 §5` مانده است.
- **خطای سقف مجموع کوپن:** در اسناد فاز ۳ و ۴ هیچ ذکر کوپن و هیچ‌یک از دو شکل بازنده نیست (grep صفر)؛ شکل حاکم `coupon_invalid` با `details.reason=aggregate_cap` در این فازها متن دومی ندارد.
- **برند ناشناخته:** تعریف یگانه در `03/01 §3.4.1` صفر محصول `visible+catalog` = ۴۰۴ است و قید اضافه‌ای ندارد؛ برند دارای محصول `visible+catalog` که همه ناموجود/استعلامی‌اند ۲۰۰ با `noindex,follow` می‌گیرد و همین مثال وارد گیت گام ۱ شد.
- **پنجره self-heal:** سمت فاز ۳ در `03/01 §3.9` صریح شد: فهرست‌های مبتنی بر ایندکس فقط از ردیف ایندکس می‌خوانند؛ محصول با DTO زنده در آرشیو/جستجو دیده می‌شود ولی تا دوباره‌ایندکس‌شدن در سایت‌مپ و `ItemList` نیست. نویسنده E همین را در فاز ۸ آینه می‌کند.
- **انتظار stampede زیر بودجه:** منتظر `context=search` حداکثر ۱۰۰ms و `context=catalog` حداکثر ۱۵۰ms (هر دو زیر بودجه p95 همان حالت در README §۷، با ذخیره degrade) و منتظر مگامنو حداکثر ۱۰۰ms؛ عدد ۳۵۰ms از هر دو فاز حذف شد.

## یافته‌های اعمال‌شده

- **نگهبان نشت قیمت (`03/01 §3.11`):** برای Store API (محصول/فهرست/واریانت/قلم سبد/batch)، `wc/v3` (محصول/واریانت)، oEmbed و RSS مکانیزم نام‌دار نوشته شد، نه فقط تست منفی. فهرست فیلد قیمت (قیمت، عادی، فروش، بازه و معادل واحد خرد، به‌علاوه پرچم فروش ویژه و قابلیت خرید) قفل شد؛ تست ساخت‌یافته فیلدبه‌فیلد است و جستجوی عددی دوم هر سه شکل خام و واحد خرد و قالب‌بندی‌شده را می‌گردد. تنش `wc/v3` فروشنده حل شد: خصوصی/پیش‌نویس فقط برای ویرایشگر مجاز طبق ماتریس فاز ۲، قیمت استعلامی برای همه نقش‌ها حذف.
- **امضای `rest_authentication_errors`:** در `03/02 §3.6` صریح شد این فیلتر آرگومان درخواست/مسیر ندارد، دامنه‌بندی namespace و رفتار ویژه `GET /state` از داخلش ممکن نیست و نگاشت نانس فاز ۶ فقط در نقطه معلوم‌بودن مسیر (`rest_pre_dispatch` یا `determine_current_user`) با ثبت در چک‌لیست پروب آن فاز انجام می‌شود؛ فاز ۳ و ۴ نگاشت دومی نمی‌سازند.
- **کش فست (`03/02 §3.4`):** دامنه مؤثر کلید ترکیبی دقیق شد (برند+دسته هر دو، چندبرندی هر برند، بدون برند/دسته فقط `all`، exclude-own هر گروه از فیلتر غیرخود) و خانواده ابطال تغییر برچسب ترم، رجیستری تب ۵، فروش/امتیاز و رکورد فرود نام گرفت. قفل بدون object cache پایدار اتمیک شد: `add_option` شرطی با توکن و CAS روی ردیف آپشن و حذف شرطی؛ خواندن و نوشتن transient قفل نیست. قیمت و موجودی گروه `FacetDTO` نیستند و فقط کنترل UI هستند.
- **نرمال‌سازی و `in_stock`:** مرتب‌سازی و یکتایی مقادیر `attr_{slug}`، مقدار خالی، کوچک‌سازی نامک، صفر پیش‌رو قیمت، مقدار نامعتبر slug و پارامتر تکراری حکم گرفت؛ `in_stock` نامعتبر در URL نادیده و حذف از canonical و در REST خطای ۴۰۰ است.
- **نگاشت بصری فاز ۴:** جدول نگاشت سناریو به شناسه در `04/01 §3.6` و `04/02 §3.6` و گیت `04/03` آمد. موجودها: بسته `V-A06`/`V-A07`، پیشنهاد/نتیجه دسکتاپ `V-D06`، مگامنو باز `V-D01` تا `V-D05` (hover و کیبورد روش رسیدن به همان سلول‌ها با assert تایمر و فوکوس، نه سلول جدا)، دراور `V-M01` و فوتر `V-A06`/`V-A07`؛ بارگذاری پنل assert عملکردی `JS-P4-T09` است نه سلول. **شناسه‌های تازه برای ثبت در فهرست حاکم و بازشماری نویسنده A:** خطا و خالی دسکتاپ `V-D07` و `V-D08` و پیشنهاد و خطا و خالی موبایل `V-M03` و `V-M04` و `V-M05` (۲ دسکتاپی و ۳ موبایلی؛ با عرض‌های فعلی ماتریس اثرشان ۲×۳ + ۳×۶ = ۲۴ سلول است و شمارش رسمی را نویسنده A به‌روز می‌کند). تا ثبت در حاکم گیت آن حالت‌ها بسته اعلام نشده است.
- **مالکیت timing:** عدد و مالکیت دوم از فاز ۴ حذف شد؛ debounce جستجو و چهار تایمر hover مگامنو فقط ثابت `timings.js` با مالک فاز ۱ گام ۲ بند ۴.۴ هستند. مقدارهای قبلی متن فاز ۴ برای مقابله نویسنده B با استخراج رفرنس: debounce جستجو 180ms و hover ورود 165ms و سوییچ نوار 115ms و تعویض ریل 140ms و خروج 220ms. **debounce مجله در اسناد فاز ۳ و ۴ نیست**؛ مقدار دقیق پیشنهادی برای نویسنده E مقدار تصمیمی ۳۰۰ms است (نه «حداکثر ۳۰۰») تا در سند مالک فاز ۷ و ثابت فاز ۱ یک عدد بنشیند.
- **Given/When واقعی:** پیشوند قالبی هر ۶۶ تسک فاز ۳ و ۴ با Given وضعیت مشخص و When کنش مشخص همان تسک بازنویسی شد؛ Thenها حفظ شدند.
- **تریاژ اولویت:** `JS-P3-T32` حیاتی لانچ شد و پیش‌نیاز `JS-P4-T07` قرار گرفت. دو پیش‌نیاز قابل‌تعویق تسک حیاتی باز شدند: `JS-P4-T04` از وابستگی `JS-P4-T12` و `JS-P4-T30` از وابستگی `JS-P4-T32` حذف شدند. قابل‌تعویق‌های باقی‌مانده فاز ۳ و ۴ فقط `JS-P3-T16` و `JS-P4-T04` و `JS-P4-T30` هستند و هیچ‌کدام پیش‌نیاز تسک حیاتی نیستند.
- **شناسه چک‌لیست:** هر ۵۲ مورد چک‌لیست گیت پنج سند شناسه تسک گرفت.

## تسک تازه و دلتای برآورد (برای نویسنده A)

- تسک تازه پیوسته: `JS-P3-T34` پروب هوک و فیلد نگهبان نشت روی نسخه پین‌شده، ۰٫۲۵ روز-نفر، حیاتی لانچ، مالک امنیت، وابسته به `JS-P3-T05` و پیش‌نیاز `JS-P3-T33`.
- `JS-P3-T27` از ۰٫۷۵ به ۱ روز-نفر و `JS-P3-T33` از ۰٫۵ به ۰٫۷۵ روز-نفر رسید.
- دلتای فاز ۳: ‎+۱ تسک و ‎+۰٫۷۵ روز-نفر (جمع گام ۲: ۱۸ تسک و ۱۱٫۵ روز-نفر؛ جمع فاز ۳: ۳۴ تسک و ۲۳٫۲۵ روز-نفر). دلتای فاز ۴: صفر تسک و صفر روز-نفر (۳۲ تسک و ۱۶ روز-نفر). شناسه‌های فاز ۳ و ۴ یکتا و پیوسته‌اند.

## فایل‌های نام‌برده فاز ۳ و ۴ برای درخت نویسنده A

- JS قالب: `theme/assets/js/navigation.js` و ثابت importشده `theme/assets/js/timings.js` (مالک فاز ۱).
- CSS قالب: `theme/assets/css/navigation.css` (توکن‌ها فقط مصرف فاز ۱؛ `tokens.css` از فایل‌های تسک فاز ۴ حذف شد).
- قالب و template-parts: `theme/header.php`، `theme/footer.php`، `theme/template-parts/navigation/brand.php`، `theme/template-parts/navigation/header-actions.php`، `theme/template-parts/navigation/search-bar.php`، `theme/template-parts/navigation/desktop-megamenu.php`، `theme/template-parts/navigation/mobile-drawer.php`، `theme/template-parts/navigation/mobile-bottom.php` (wildcard فوتر حذف و فقط `theme/footer.php` ماند).
- تست قالب: `theme/tests/a11y/header.spec.*` و `theme/tests/navigation/ShellMobileTest.*`.
- هسته و تست هسته نام‌برده در جدول‌های تسک: `jaamstore-core/src/Index/{IndexSchema,IndexBuilder,IndexWriter,IndexQueue,Backfill,IndexHooks,IndexReader,Reconciler,CatalogCommand}.php`، `jaamstore-core/src/Catalog/{AttributeMapper,CapacityParser,ProductAdapter,BrandResolver,Normalizer,CollectionQuery,MegaMenuResolver}.php` و داده‌های `jaamstore-core/src/Catalog/data/{brand-aliases,search-aliases}.php`، `jaamstore-core/src/Options/MetaDecoder.php`، `jaamstore-core/src/Support/{CatalogCache,MegaMenuCache}.php`، `jaamstore-core/src/Api/CatalogEndpoint.php`، `jaamstore-core/src/Security/StoreApiPriceGuard.php`، `jaamstore-core/src/Migration/AliasRedirects.php`، `jaamstore-core/tests/Catalog/{SearchProbesTest,PerformanceTest,MegaMenuPerformanceTest}.php` و `jaamstore-core/tests/Security/StoreApiGuardProbeTest.php`.

## راستی‌آزمایی

grep روی پنج سند: صفر `۳۵۰ms` و عدد timing محلی و مالکیت دوم timing، صفر دو شکل بازنده خطای کوپن، صفر Given قالبی، صفر توالی canonical چاپ‌شده، صفر wildcard فوتر و `tokens.css` در تسک فاز ۴. جمع هر سند و پیوستگی شناسه و نبود پیش‌نیاز قابل‌تعویق برای تسک حیاتی با اسکریپت مقابله شد و هر ۵۲ چک‌لیست شناسه تسک دارد.
