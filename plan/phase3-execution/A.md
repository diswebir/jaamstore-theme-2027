# فاز ۳ — سازنده A: هسته ایندکس تایپ‌دار کاتالوگ

> **بنر وضعیت (اصلاح دور ۱، 2026-12-18):** این گزارش وضعیت زمان
> نوشتن خودش است؛ گزاره‌های «بدون کامیت/پوش» و «سیم‌کشی لازم» و
> «اثبات زنده انجام نشده» در آن تاریخی‌اند. وضعیت جاری در
> `task-ledger.md` و گزارش یکپارچه‌سازی اصلاح دور ۱
> (`fix-round-1/E-integration.md`) است.

کلون `~/workspace/jaamstore-muse-edite`، برنچ `muse-edite`. شروع کد طبق تصمیم
رضا 2026-12-18 10:21 تهران (`plan/reza-decisions-2026-12-18.md`)؛ این گزارش
ادعای پاس G2 یا تکمیل رسمی فاز نیست. بدون کامیت، بدون پوش، `refrence/` دست‌نخورده.

## چه ساخته شد

همه در `wp-content/plugins/jaamstore-core/src/Catalog/` (مالکیت اعلام‌شده سازنده A؛
bootstrap افزونه و فایل‌های B/C دست نخورده‌اند):

| فایل | نقش |
|---|---|
| `IndexSchema.php` | اسکیمای سه جدول `jaam_catalog_index/tokens/facets` (§3.2، همه ستون‌ها و ایندکس‌های مرکب)، ساخت idempotent با پیشوند واقعی و charset از `$wpdb->get_charset_collate()`، توصیف‌گر گام مهاجرت `step()` برای رجیستری حاکم |
| `IndexDb.php` / `IndexWpdb.php` / `IndexInMemoryDb.php` | درز ذخیره‌سازی؛ نوشتن هر محصول یک تراکنش (upsert + بازنویسی tokens/facets)، rollback روی خطا، prepared statement |
| `IndexBuilder.php` | ردیف catalog+tokens+facets+هش؛ فقط publish+visible و catalog و search ردیف دارد؛ استعلامی قیمت NULL + فست `inquiry`؛ ویژگی افزوده تب ۵ فست `attr:{slug}`؛ دسته با اجداد؛ سقف ۲۰۰ توکن با اولویت عنوان/برند/SKU؛ وزن‌ها طبق گام ۲ §3.2 |
| `IndexHash.php` | هش dedupe: sha256 روی JSON کانونی مرتب‌شده فیلدهای منبع |
| `IndexWriter.php` | هش برابر = صفر نوشتن؛ حذف ردیف hidden/پیش‌نویس/خصوصی/زباله؛ گارد بازگشت؛ خطا = لاگ + صف تلاش مجدد، ذخیره مدیر fail نمی‌شود |
| `IndexQueue.php` | هم‌ادغام درون‌درخواستی، flush در `shutdown` |
| `IndexHooks.php` | همه مسیرهای §3.8 + فهرست بسته 00/04 §2 (محصول/متغیر/وضعیت/زباله/حذف/بازگردانی/قیمت و موجودی از متا/bulk/ایمپورت CSV/REST/ترم/ویژگی سراسری/نگاشت تب ۵/متاباکس/امتیاز و فروش)؛ متغیر همیشه والد را ایندکس می‌کند |
| `IndexSource.php` / `IndexWooSource.php` | درز منبع محصول + خواندن فقط‌خواندنی ووکامرس (ویژگی‌ها، ترم برند/دسته+اجداد، متای خام، واریانت‌ها، تصویر، امتیاز/فروش)؛ بدون وو بی‌صدا غیرفعال |
| `DtoBrand/DtoPrice/DtoBadge/DtoImage/DtoProductCard/DtoProductSummary/DtoProductDetail.php` | DTOهای حاکم 00/04 §4 عیناً (readonly، `toArray()` با همان کلیدها)؛ ناوردای استعلامی داخل `DtoPrice` قفل است |
| `DtoProductAdapter.php` | ProductAdapter: کارت/خلاصه/جزئیات، قیمت متغیر از واریانت‌های موجود قیمت‌دار، `canOrder=purchasable`، رنگ والد تجمیعی، قیمت استعلامی در هیچ خروجی‌ای نیست |
| `DtoCatalogProvider.php` | تأمین دسته‌ای DTO برای درز `RestDtoProvider` سازنده B (همان شکل متدها) |
| `AttributeMapper.php` | نگاشت دستی تب ۵ برنده، تشخیص خودکار نام/نامک، `SpecGroups` (ناشناخته ← «سایر مشخصات»، گروه خالی حذف)، رنگ متاباکس+ویژگی، ویژگی افزوده ثبت‌شده (حداکثر ۸) |
| `AttributeCapacity.php` | پارسر کانونی حافظه/رم §3.5 (مگابایت صحیح، ارقام فارسی/عربی/لاتین، `8/256`، نامعتبر=NULL نه صفر، برچسب از عدد) |
| `BrandResolver.php` / `BrandAliases.php` | برند کانونی manual>taxonomy>attribute>title (00/04 §7)، سقوط دستی نامعتبر + هشدار سلامت، تعارض manual گزارش می‌شود، macbook→apple، galaxy→samsung، دو برند در عنوان=NULL+`ambiguous`، گارد لوازم جانبی، تطابق توکن کامل، **دسته هرگز برند نیست** (کلاس اصلاً دسته نمی‌گیرد)، جدول alias با فیلتر `jaam_brand_aliases` |
| `DtoMetaDecoder.php` | دیکودر امن متای خراب §3.10: JSON/سریالایز با `allowed_classes=false`، سقف ۲۵۶KB و عمق ۱۰، UTF-8 نامعتبر/بایت صفر/اسکالر، ردیف سالم حفظ می‌شود، هرگز exception/500، لاگ فقط شناسه+کلید |
| `BackfillRunner.php` / `BackfillState.php` / `BackfillWpState.php` / `BackfillScheduler.php` | بک‌فیل تکه‌ای (۱۰۰، فیلتر ۲۵..۵۰۰) + حد ۲۰ ثانیه، کرسر قابل‌ادامه در آپشن `jaam_catalog_backfill_state`، قفل توکن+انقضا، Action Scheduler گروه `jaamstore-catalog` با args ثابت `[]` و fallback WP-Cron، لغو هر دو گروه در غیرفعال‌سازی |
| `SelfHealService.php` / `SelfHealReconciler.php` | self-heal حاکم 00/04 §2 (DTO زنده همان پاسخ + زمان‌بندی ایندکس تکی)، تطبیق رانش تکه‌های ۵۰۰تایی گمشده/یتیم/کهنه + گزارش |
| `IndexService.php` | فاساد سیم‌کشی برای یکپارچه‌ساز (ساخت، `register()`، محرک بک‌فیل، لیست pending تکی در آپشن با args ثابت) |
| `IndexTokenizer.php` | توکن‌ساز پیش‌فرض هم‌قاعده با گام ۲ §3.1؛ نرمال‌ساز حاکم B تزریق می‌شود (پایین) |
| `tests/php/Phase3ATest.php` | ۱۲ تست واحد با فیک‌ها، بدون WP زنده |

## نتیجه تست واقعی

- `php vendor/bin/phpunit --filter Phase3A tests/php/Phase3ATest.php` → **OK (12 tests, 129 assertions)**
- کل سوئیت: `php vendor/bin/phpunit` → **OK (788 tests, 11928 assertions)** (شامل تست‌های B/C موجود در درخت)
- `node scripts/check-growth-cap.mjs` → سبز؛ بزرگ‌ترین فایل A ‏۳۷۲ خط (`IndexWooSource.php`)
- PHP از `~/workspace/wordpress-test/runtime/php/php` (8.4.23)؛ تست زنده WP توسط A اجرا نشد.

## وضعیت تسک‌ها (صادقانه)

| تسک | وضعیت | توضیح |
|---|---|---|
| JS-P3-T01 اسکیما سه جدول | ساخته (کد+تست واحد) | ثبت در رجیستری مهاجرت و اثبات زنده `SHOW CREATE TABLE`/multisite با یکپارچه‌ساز (bootstrap دست من نبود) |
| JS-P3-T02 MetaDecoder | ساخته | با نام `DtoMetaDecoder` در Catalog (مالکیت فایل) نه `src/Options/` |
| JS-P3-T03 AttributeMapper+SpecGroups | ساخته | |
| JS-P3-T04 پارسر ظرفیت | ساخته | با نام `AttributeCapacity` |
| JS-P3-T05 ProductAdapter+DTO | ساخته | با نام `DtoProductAdapter`؛ نشان‌های `new`/`bestseller` فقط با پرچم منبع (`is_new`/`is_bestseller`) چون آستانه‌ای در پلن خوانده‌شده نیست و عدد جعل نشد |
| JS-P3-T06 برند کانونی | ساخته | جدول alias داخل `BrandAliases.php` است نه `data/brand-aliases.php`؛ فرود برند (00/03 §5) بیرون از دامنه A |
| JS-P3-T07 سازنده ردیف ایندکس | ساخته | توکن‌ساز پیش‌فرض داخلی؛ تزریق نرمال‌ساز B در سیم‌کشی |
| JS-P3-T08 نوشتن تراکنشی+dedupe+صف | ساخته | rollback با تزریق خطا در فیک اثبات شد؛ اثبات روی MySQL واقعی با یکپارچه‌ساز |
| JS-P3-T09 بک‌فیل | ساخته (هسته) | نمایش پیشرفت در تب ابزارها و شروع خودکار هنگام فعال‌سازی = سیم‌کشی یکپارچه‌ساز؛ فیکسچر ۷۵۲ اجرا نشد |
| JS-P3-T10..T13 هوک‌ها | ساخته (ثبت+منطق) | ماتریس زنده روی WP واقعی اجرا نشد |
| JS-P3-T14 self-heal | ساخته | اتصال به مسیر خواندن (REST/آرشیو) با B/یکپارچه‌ساز |
| JS-P3-T15 تطبیق رانش | ساخته | زمان‌بندی روزانه و نمایش گزارش در تب ابزارها = سیم‌کشی |
| JS-P3-T16 WP-CLI | **باز** | ساخته نشد (قابل تعویق در پلن)؛ `BackfillRunner::status()` و `SelfHealReconciler::reconcile()` آماده‌اند تا دستورها رویشان بنشینند |
| JS-P3-T33/T34 نگهبان نشت قیمت | بیرون از دامنه A | سازنده C؛ سمت A قیمت استعلامی در DTO و ایندکس NULL است و تست دارد |

انحراف نام/جای فایل از درخت حاکم پلن (`src/Index/` و غیره) به دستور مالکیت فایل
همین مأموریت است تا با سازنده‌های موازی تعارض نشود؛ یکپارچه‌ساز اگر خواست
جابه‌جا کند، فقط namespace/مسیر عوض می‌شود.

## سیم‌کشی لازم توسط یکپارچه‌ساز (دقیق)

1. **bootstrap** (پس از گاردها، کنار ثبت سرویس‌های فاز ۲):
   ```php
   $jaamCatalog = \JaamStoreCore\Catalog\IndexService::make(
       static fn (): array => /* تب ۵ از OptionsStore: attr_brand/attr_storage/
           attr_ram/attr_color/filter_attributes/spec_groups */,
       \JaamStoreCore\Catalog\Normalizer::tokens(...) // اصلاح دور ۱: شکل درست tokens است، نه indexTokens, // نرمال‌ساز حاکم B
       $logger,        // callable(int $productId, string $event)
       $onChange       // callable(int $productId): ابطال نسل‌های کش B
   );
   $jaamCatalog->register(); // هوک‌های تغییر + هندلرهای زمان‌بند
   ```
   نسخه نرمال‌ساز B باید با `IndexSchema::INDEX_VERSION` هم‌گام شود؛ تغییر
   `Normalizer::VERSION` یعنی بالا بردن `INDEX_VERSION` و بک‌فیل خودکار.
2. **مهاجرت**: `IndexSchema::step()` در رجیستری مهاجرت حاکم ثبت شود
   (id/checksum/up آماده است)؛ تنها نسخه اسکیما `jaam_schema_version` می‌ماند و
   فعال‌سازی قالب هیچ جدولی نمی‌سازد. گارد multisite موجود در فایل اصلی پیش از
   ساخت جدول می‌ماند.
3. **فعال‌سازی هسته** (با وو فعال): پس از مهاجرت
   `$jaamCatalog->maybeStartBackfill(true)`؛ همچنین روی ارتقای `INDEX_VERSION`
   و محرک جدول خالی (`maybeStartBackfill()` بدون force خودش تشخیص می‌دهد).
4. **غیرفعال‌سازی**: `\JaamStoreCore\Catalog\BackfillScheduler::unscheduleAll()`
   (هر دو گروه `jaamstore-catalog` و `jaamstore-orders`؛ داده و جدول می‌ماند).
5. **حذف کامل (uninstall)**: سه جدول `IndexSchema::suffixes()` با پیشوند سایت +
   آپشن‌های `jaam_catalog_backfill_state`، `jaam_catalog_pending_single`،
   `jaam_catalog_reconcile_report` به فهرست صریح uninstall اضافه شوند.
6. **reconcile روزانه**: `BackfillScheduler::scheduleDailyReconcile()` یک بار
   (مثلاً هنگام فعال‌سازی/ارتقا) صدا زده شود؛ هندلرش در `register()` هست.
7. **تب ابزارها**: پیشرفت از `$jaamCatalog->backfill()->status()`
   («ایندکس کاتالوگ: done از total»)، گزارش رانش از آپشن
   `jaam_catalog_reconcile_report`، دکمه تعمیر دستی = `backfill()->start()`.
8. **REST سازنده B**: `DtoCatalogProvider` همان شکل متدهای `RestDtoProvider`
   را دارد؛ برای رضایت تایپ، یک خط `implements RestDtoProvider` به آن اضافه شود
   (عمداً گذاشته نشد تا لودرهای glob تست‌ها نشکنند). شمارنده برند
   (`brandCounter`) و حل‌کننده دسته (`categoryResolver`) تزریق شوند؛
   `brandSuggestions` فعلاً `source='taxonomy'` می‌گذارد چون درز B منبع را
   نمی‌رساند — اگر B منبع را اضافه کند، همان‌جا اصلاح شود.
9. **متای برند دستی**: منبع اول `_jaam_brand_term_id` (00/04 §7) خوانده می‌شود و
   متای موجود فاز ۲ `_jaam_brand_key` fallback دستی است؛ متاباکس باید یکی را
   بنویسد (ترجیحاً term_id) تا دو منبع دستی هم‌زمان نمانند.
10. **شمارش مخرج پوشش**: فایل‌های تازه `src/Catalog/` خودکار وارد مخرج
    `phpunit.xml.dist` می‌شوند؛ کامنت بازشماری و قفل denominator با یکپارچه‌ساز.

## نکته‌های صادقانه

- هیچ عدد/نام محصول یا دسته‌ای هاردکد نشده؛ نگاشت از پنل، برند از داده محصول،
  قیمت/موجودی از وو، نقش/کوپن/وضعیت سفارش دست نخورده‌اند.
- `BrandDTO.count` در آداپتور صفر است و لایه کوئری/شمارنده تزریقی آن را از
  ایندکس پر می‌کند (شمارش visible+catalog مال خواننده ایندکس است).
- اثبات‌های زنده (فیکسچر ۷۵۲، ماتریس هوک روی WP، EXPLAIN، multisite) در این
  مأموریت اجرا نشدند و برای گیت فاز لازم‌اند.
