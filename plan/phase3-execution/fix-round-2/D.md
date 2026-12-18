# فاز ۳ — اصلاح دور ۲، سازنده D (معماری/اسناد/CI)

- مبنا: HEAD `af93a88`؛ خوانده شد audit-round-2:
  `software-architect`، `pm-atomic`، `qa-test`، `ux-ui`.
- تست زنده/کامیت/پوش نشد؛ `refrence/`، BUILD-STATE، WATCHDOG
  دست نخورد (تغییر `plan/WATCHDOG-LOG.md` از قبل در درخت بود).
- **شکستن نگهبان انجام نشد — تداخل با A:** هم‌زمان با این کار
  سازنده A روی `StoreApiPriceGuard.php` ویرایش رفتاری فعال دارد
  (درخت مشترک؛ فایل در میانه کار تغییر کرد و یک تست Phase3C به
  همین دلیل لحظه‌ای خطا داد). شکستن ساختاری هم‌زمان روی همان
  فایل، تعارض و ریسک رفتار داشت؛ طبق دستور مأموریت بخش
  اسناد/CI/مرز تایپ‌دار کامل شد و شکستن نگهبان (۰٫۵۰ در دفتر)
  مانده هماهنگی با A/یکپارچه‌ساز است، نه انجام‌شده.

## ۱. مرز تایپ‌دار سه درز + خانواده کش تک‌منبع

- فایل‌های تازه `src/Catalog/`: `ProductSource` (readonly،
  round-trip بی‌تلفات با حفظ کلید ناشناخته در `extra`)،
  `TypedIndexSource`، `CatalogFilters`، `CatalogQuery`،
  `CollectionResult`، `SearchResult`، `DtoCategory`،
  `TypedRestDtoProvider`.
- مصرف تولیدی تایپ‌دار شد: `IndexWooSource` ‏`TypedIndexSource`
  است (`productSource`/`productsBatchTyped`)؛
  `IndexWriter`/`SelfHealService`/`SelfHealReconciler`/
  `DtoCatalogProvider` از `ProductSource::fromSource` می‌خوانند؛
  `QueryCollection::catalogTyped/searchTyped/searchValidatorTyped`
  و endpoint از `CatalogQuery → CollectionResult/SearchResult →
  DTO object` می‌رود و سریال‌سازی فقط در لبه egress است
  (نگهبان قیمت آرایه‌ای دفاع دوم می‌ماند).
  `DtoCatalogProvider` خروجی آبجکتی دارد
  (`summariesTyped/cardsTyped/categorySuggestionsTyped/
  brandSuggestionsTyped`؛ شمار برند با بازسازی DTO readonly).
- شکل آرایه‌ای قدیمی فقط آداپتر سازگاری تست/لبه داخلی است
  (فیک‌های تست موجود بدون تغییر کار می‌کنند)؛ قرارداد مصرف
  فاز ۴/۵ آبجکت‌هاست و در `00/04 §۱` و ADR-031 ثبت شد.
- `onChangeSignal(IndexChange $change)` تایپ‌دار شد
  (تست `Phase3FixBTest::testOnChangeSignalObjectShape` پیامد
  مستقیمش بود و حداقلی به ساخت `IndexChange` اصلاح شد).
- **یک منبع حقیقت خانواده کش:** نگاشت فقط
  `IndexChange::FIELD_FAMILIES` +
  `familiesForChangedFields()` است؛ `$families` در سازنده از
  `changedFields` مشتق می‌شود (دیگر ورودی مستقل نیست) و
  `CacheCatalog` به همان نگاشت delegate می‌کند. تست قفل:
  دقیقاً یک تعریف `FIELD_FAMILIES` در تولید.

## ۲. بلع خطای کانفیگ

- `CatalogWiring::configProvider()` دیگر `Throwable` را به
  `[]` بلع نمی‌کند؛ خطا به صاحب لاگ می‌رسد:
  `IndexService::config()` لاگ `config_provider_failed`
  (حلقه+error_log) می‌زند.
- `DtoCatalogProvider::config()` و `CatalogWiring::endpoint()`
  خطا را با `error_log` واقعی (با پیام) ثبت و فقط به‌عنوان
  مقدار degrade از کانفیگ خالی استفاده می‌کنند — سکوت نیست.
  تست با provider پرتاب‌کننده، وجود لاگ را assert می‌کند.

## ۳. وابستگی تولید به oracle حذف شد

- `CatalogFilters::withoutGroup()` پیاده‌سازی یگانه
  exclude-own است؛ `QuerySqlIndex` و `CacheCatalog` از آن
  استفاده می‌کنند و `QueryInMemoryIndex::withoutGroup` به آن
  delegate می‌کند. grep کد تولیدی (بدون کامنت، با توکنایزر در
  تست): صفر ارجاع به `QueryInMemoryIndex` بیرون خود فایلش.
- خود کلاس هنوز در `src/` است؛ جابه‌جایی فیزیکی به درخت تست
  ۰٫۰۵ در دفتر ماند (مخرج پوشش/لود تست‌ها مال یکپارچه‌ساز).

## ۴. سند حاکم 00/04

- بند تازه `§۵.۰.۱ قرارداد مصرف‌کننده T32 و پروکسی معتمد`:
  جریمه OR ‏۱۰۰/توکن، `meta.degraded` جستجو (۲۰۰ +
  `retry_after=1` + `message_fa`، هرگز «نتیجه‌ای نیست»)،
  degrade کاتالوگ ۵۰۳، ۴۲۹ با `error.retry_after` + هدر،
  حذف چیپ برای همه کلیدها + تفاوت دسته REST (پارامتر) با URL
  صفحه (مسیر آرشیو)، معنای شمار سراسری پیشنهاد در برابر
  شمار exclude-own فست، و `JAAMSTORE_TRUSTED_PROXIES`
  (فقط wp-config، فقط وقتی `REMOTE_ADDR` معتمد است هدر
  خوانده می‌شود).
- تصمیم گروه فست خالی و جمع‌پذیری نشان‌ها (UX دور ۲) در این
  مأموریت نبود و در سند جعل نشد؛ مانده تصمیم/سازنده مربوط.

## ۵. route args + جمله بازنده + نگاشت ADR

- `RestBootstrap::catalogArgs(array $extraAttrSlugs = [])`:
  هر arg ‏`type:string` + `maxLength` سقف + `sanitize_callback`
  (`sanitizeArg`: trim + حذف null-byte، بدون برش خاموش) دارد؛
  سقف‌ها بالای بیشینه مشروع QueryParams‌اند تا شکل خطای حاکم
  عوض نشود. `attr_{slug}` پویا از رجیستری زنده تب ۵ می‌آید
  (`CatalogWiring::endpoint(..., $extraAttrSlugs)` →
  `registerCatalog($endpoint, $slugs)`) با گرامر slug و رد
  رزروشده‌ها. `s`/`view` (فقط URL صفحه) دیگر در args نیستند.
- `00/02 §3`: جمله بازنده «ایندکس فقط در `src/Index/` و
  ProductCardDTO فقط در `src/Contracts/DTO/`» حذف و به بند
  ADR-031 ارجاع شد؛ نگاشت `Migration/AliasRedirects` +
  `Migration/CatalogCanonicalUrl` + `Support/CatalogCliCommand`
  و فایل‌های تایپ‌دار تازه صریح شد. ADR-031 در `00/08` هم
  همین نگاشت و تحویل مرز تایپ‌دار را گرفت.

## ۶. دفترها

- فاز ۳: جمع واقعی ۲۱ جزئی **۲٫۶۵** (نه ۲٫۴۰) و حیاتی
  **۳٫۲۵** با پروب‌ها؛ T18 remaining ‏«—»؛ bump ‏**۲۵→۳۹**؛
  p50 ‏MySQL ‏**۴٫۶۵–۱۵٫۲۲ms**؛ جمله T47 به «همچنان جزئی»
  اصلاح شد؛ ردیف مهاجرت `_jaam_brand_key` (۰٫۱۰) و collate
  باینری `source_hash`/checksum (۰٫۱۰) اضافه شد؛ بدهی
  ADR-031 پس از تحویل D ‏**۱٫۰۰** و جمع کل مانده ثبت‌شده
  **۴٫۲۵** روز-نفر (ارتقای وضعیت‌ها با یکپارچه‌ساز).
- `fix-round-1/E-integration.md`: اصلاحیه اعداد/T47 ضمیمه شد
  (تاریخچه پاک نشد).
- فاز ۲: بازشماری ردیف‌به‌ردیف ۶۲ ردیف = **۲۸/۳۳/۱** و جمع
  remaining دقیقاً **۶٫۷۵** (جزئی ۵٫۷۵ + باز ۱٫۰۰)؛ هیچ
  ارتقایی داده نشد و T47 جزئی ۰٫۱۰ ماند.

## ۷. CI e2e partials + ترتیب لود Phase3C

- job تازه `e2e-partials` در
  `.github/workflows/plan-consistency.yml`: MariaDB 11.4.5
  سرویس + دانلود WordPress 7.2 و WooCommerce 11.3.2 pinned
  (نسخه‌ها در نصب assert می‌شوند) + قالب/core ریپو + نصب واقعی
  با کاربر ادمین و داده حداقلی (ویژگی سراسری، دسته، محصول
  منتشرشده قیمت‌دار) + `JAAM_E2E_BASE_URL/USER/PASS` + اجرای
  سریالی هر سه اسپک partials + **شکست روی هر skip**
  (آمار JSON پلی‌wright: expected>0 و skipped=0 و
  unexpected=0 و flaky=0). YAML با js-yaml ریپو parse شد.
  اجرای واقعی CI در این مأموریت انجام نشد (تست زنده ممنوع)؛
  تا سبز واقعی، T47 بسته ادعا نمی‌شود.
- وابستگی ترتیب لود Phase3C رفع شد: استاب
  `_prime_post_caches` در هر دو گلوبال می‌نویسد و تست هر دو
  را ریست/می‌خواند و همیشه assert می‌کند (شرطی نیست).
  شاهد: فایل تکی و کل سوئیت هر دو ۲۴۳ assertion در اجرای
  میانه کار (خطای لحظه‌ای نگهبان از ویرایش هم‌زمان A بود).

## تست‌ها (اجرای خودم)

- `tests/php/Phase3Fix2DTest.php`: **OK ‏14 tests, 174 assertions**.
- سوئیت کامل PHPUnit: **919 tests, 15457 assertions، ۱ شکست**
  — تنها شکست `Phase3FixATest::testPendingQueueClaimBackoffDeadLetterAndCap`
  (`retry` در برابر `not_owner`) از تغییر هم‌زمان مالکیت claim
  سازنده A است، نه این مأموریت؛ یکپارچه‌ساز باید با تست A
  همگامش کند.
- `node scripts/check-architecture.mjs`: clean.
- `plan-consistency.py`: قرمز با ۸ شکست «budget» در اسناد
  audit-round-2 و E-integration قدیمی؛ هیچ‌کدام از فایل‌های
  این مأموریت نیست.
- growth-cap: سهم این مأموریت در RestBootstrap زیر سقف ماند
  (۹۸ خط)؛ فایل‌های مشترک دیگر با ویرایش هم‌زمان سازنده‌ها
  از سقف گذشته‌اند و تعیین تکلیف baseline/معافیت مال
  یکپارچه‌ساز است، نه ratchet خاموش اینجا.

## مانده صادقانه

شکستن نگهبان (تداخل A)، جابه‌جایی فیزیکی oracle به تست
(۰٫۰۵)، SchemaSetup به رجیستری (۰٫۲۵)، مهاجرت
`_jaam_brand_key` (۰٫۱۰)، collate هش (۰٫۱۰)، اجرای سبز واقعی
CI برای T47، و همه جزئی‌های حیاتی دفتر (۳٫۲۵) که مال
سازنده‌های دیگر/یکپارچه‌ساز است. پاس هیچ گیتی ادعا نمی‌شود.
