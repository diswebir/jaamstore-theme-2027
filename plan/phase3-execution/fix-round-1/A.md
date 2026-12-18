# فاز ۳ — اصلاح دور ۱، سازنده A (هسته ایندکس/بک‌فیل/رجیستری)

- مبنا: کلون `~/workspace/jaamstore-muse-edite`، برنچ muse-edite، HEAD `2bf13b8`
  (کار موازی B/C/D/E در همان درخت؛ فایل‌های آن‌ها دست نخورد).
- دامنه: `Catalog/{Index*,Backfill*,SelfHeal*,Brand*,Attribute*,DtoMetaDecoder*}`،
  `src/Migration/Registry.php`، bootstrap/uninstall هسته، تست جدید
  `tests/php/Phase3FixATest.php`. تست زنده وردپرس اجرا نشد (یکپارچه‌ساز سریالی
  می‌کند)؛ پوش/کامیت نشد؛ `refrence/` و BUILD-STATE/WATCHDOG دست نخورد.
- اثبات نقص پیش از اصلاح: `Phase3FixATest` روی کد قبلی ۲۰ تست، ۱۵ خطا
  (کلاس/متد غایب) + ۵ شکست رفتاری. پس از اصلاح: **۲۱ تست، ۲۱۴ assertion، سبز**.
- سوئیت کامل PHP: **۸۸۱ تست، ۱۴۶۷۷ assertion، ۱ شکست** — تنها شکست
  `Phase3FixETest::testIndexHooksRegisterManifest` روی `update_option` args
  (قرارداد تازه A: ‏[20,3] به‌جای [20,1]؛ مانیفست E باید به‌روز شود، بند
  قراردادها). پایه پیش از کار A هم به‌علت ویرایش موازی C سبز نبود.

## ۱۰ اصلاح الزامی

### ۱. بک‌فیل AS بعد از چانک اول نمی‌ایستد + retry تکی گم نمی‌شود (wp-woo ۱)

- `BackfillScheduler.php:56,72`: ادامه بک‌فیل با args متمایز `[cursor_id]`،
  شروع تازه `[]`، ایندکس تکی `[product_id]` و drain ادامه `[0]`؛ گروه همان
  `jaamstore-catalog`. dedupe فقط اکشن **pending** هم‌hook/args/گروه را
  «از قبل صف‌شده» می‌داند (`asHasStatus` با `as_get_scheduled_actions`
  وضعیت `pending`/`in-progress` جدا، `:254`) — اکشن در حال اجرا دیگر
  جانشین خودش را نمی‌بلعد. زمان‌بندی ناموفق `false` برمی‌گرداند.
- `IndexService.php:182` احیای گیرکرده روی `init`: بک‌فیل ناتمام بدون اکشن
  pending و pending تکی بدون اکشن، دوباره زمان‌بندی می‌شوند
  (`BackfillRunner::revive` ‏`:215` با throttle ‏۶۰ ثانیه).
- تست: `testBackfillContinuationSurvivesRunningDedupe` (۲۵۰ محصول، فیک AS با
  معنای پین‌شده Woo 11.3.2: unique روی pending+running؛ args دیده‌شده
  `[[],[100],[200]]`، تمام‌شدن و ۲۵۰ ردیف)،
  `testSingleRetryNotLostWhileHandlerRunning` (خطای نوشتن حین اجرای هندلر:
  تلاش مجدد با backoff می‌ماند، drain زمان‌بندی می‌شود، بعد ایندکس می‌شود)،
  `testStuckBackfillRevivedOnInit`.

### ۲. تغییر نگاشت تب ۵/ویژگی سراسری = بک‌فیل کامل با ریست کرسر (wp-woo ۲)

- `IndexService.php:170` ‏`restartBackfill()` به‌جای زمان‌بندی یک چانک،
  `BackfillRunner::start()` (ریست کرسر) را صدا می‌زند؛ صف هوک‌ها به همین
  وصل شد. `IndexHooks::onOption` ‏(`:210`) فقط با تغییر کلیدهای نگاشت
  (`attr_brand/storage/ram/color/filter_attributes/spec_groups`) و با
  old/new واقعی (`update_option` با ۳ آرگومان + هوک `add_option` ‏`:100`)
  ری‌استارت می‌کند؛ ذخیره نامرتبط پنل بک‌فیل نمی‌سازد. هوک‌های ویژگی
  سراسری از همان مسیر ری‌استارت کامل می‌گیرند.
- ری‌استارت حین قفل چانک گم نمی‌شود: `restart_requested` در وضعیت ثبت و
  چانک پایانی اتمیک به پاس تازه برمی‌گردد (`BackfillRunner.php:80,161`).
- تست: `testMappingChangeRestartsFullBackfill` (پس از بک‌فیل تمام‌شده؛ تغییر
  نامرتبط بی‌اثر)، `testRestartRequestedWhileChunkLockedIsNotLost`.

### ۳. تغییر وضعیت متغیر ردیف والد را حذف نمی‌کند (wp-woo ۴)

- `IndexHooks::onStatusChange` ‏(`:137`): متغیر (parent ≠ id) در هر وضعیتی
  والد را enqueue می‌کند؛ removal فقط برای خود والد غیرpublish.
- تست: `testVariationStatusChangeReindexesParentNotRemoval`.

### ۴. rename ترم >۵۰۰ محصول کامل (wp-woo ۵)

- `IndexHooks::onTermChanged` ‏(`:178`) با پروب `501` سرریز را تشخیص می‌دهد:
  بیش از ۵۰۰ محصول = بک‌فیل کامل با ریست کرسر، نه برش خاموش ۵۰۰تایی.
  `IndexWooSource::productIdsForTerm` سقف را صادقانه اعمال می‌کند
  (`limit>0` دقیقاً همان سقف، `limit<=0` همه). ترم تازه بدون محصول هیچ
  بک‌فیلی نمی‌سازد؛ با محصول، همان‌ها enqueue می‌شوند.
- تست: `testTermRenameOver500TriggersFullBackfill`،
  `testWooSourceTermLimitIsHonestOverflowSignal`.

### ۵. قفل بک‌فیل اتمیک + شکست زمان‌بندی آشکار/قابل احیا (wp-woo ۶)

- `IndexOptionStore.php` (تازه): جهش CAS باینری روی ردیف آپشن
  (SELECT → mutate → UPDATE با مقایسه مقدار قبلی؛ INSERT IGNORE برای ردیف
  غایب؛ تلاش مجدد روی تعارض). `BackfillWpState` + `BackfillStateAtomic`
  قفل/ریست/اتمام چانک را اتمیک می‌کنند؛ توکن دزدیده‌شده نوشتن کرسر را
  abort می‌کند (`stolen`).
- شکست `schedule()` در `start`/ادامه/احیا در وضعیت ثبت
  (`schedule_error`+`schedule_failed_at`) و در خروجی گزارش می‌شود؛ احیای
  init آن را دوباره زمان‌بندی می‌کند.
- تست: `testOptionStoreCasSurvivesInterleavedWriter` (نویسنده هم‌زمان وسط
  CAS گم نمی‌شود)، `testScheduleFailureIsVisibleAndRevivable`.

### ۶. رجیستری: قفل ارتقا، خودترمیم، mismatch، backoff (معمار A3، wp-woo ۷)

- `Registry.php:445` قفل ارتقای اتمیک `jaam_upgrade_lock`
  (INSERT IGNORE + تصاحب CAS قفل منقضی؛ اجرای هم‌زمان دوم `locked=true`
  و صفر DDL). `:207` ‏`ensureIfNeeded`: جدول حذف‌شده با stamp سالم با یک
  کوئری `SHOW TABLES` (`missingTables` ‏`:362`) تشخیص و خودترمیم می‌شود؛
  گام اعمال‌شده با جدول موجود DDL نمی‌زند.
- checksumها ثابت پین‌شده‌اند (`Registry.php:55`،
  `IndexSchema::CHECKSUM`) نه مشتق از بدنه جاری؛ mismatch توقف +
  `jaam_migration_health` + هشدار ادمین + `isDegraded()`/`health()`
  (`:146,158`) و هرگز بازنویسی خاموش checksum ذخیره‌شده نیست (ثبت گام با
  `ON DUPLICATE KEY UPDATE applied_at = applied_at`). شکست DDL با
  attempts/next_retry backoff می‌شود و در هر درخواست تکرار نمی‌شود؛
  mismatch تا تعمیر checksum ذخیره‌شده DDL نمی‌زند. نسخه صریح
  `SCHEMA_VERSION=4` (`:46`)؛ داون‌گرید (stamp بزرگ‌تر) توقف+degrade.
- تست: `testRegistryLockSelfHealMismatchAndBackoff`،
  `testRegistryDdlFailureBacksOffAndDowngradeStops`،
  `testRegistryChecksumsArePinnedToStepBodies` (ویرایش بدنه بدون گام تازه
  سوئیت را می‌شکند).

### ۷. صف pending بدون race/دورریختن خاموش/تلاش بی‌سقف + لاگر واقعی (معمار A6)

- `IndexPendingQueue.php` (تازه): وضعیت CAS در همان آپشن
  `jaam_catalog_pending_single` (شکل قدیمی list مهاجرت می‌شود)؛
  claim اتمیک با ماندن ورودی تا complete/fail (کرش = ادعای منقضی قابل
  برداشت، `CLAIM_TTL=300`)؛ سقف ۵۰۰ بدون اخراج قدیمی‌ترین‌ها — سرریز در
  `overflow()` ثبت و در `IndexService::scheduleSingle` ‏(`:250`) با
  ری‌استارت بک‌فیل کامل جبران می‌شود؛ تلاش حداکثر ۵ با backoff
  ‏۶۰/۳۰۰/۹۰۰/۳۶۰۰ و بعد dead-letter ثبت‌شده (`:139`).
- لاگر پیش‌فرض واقعی (`IndexService.php:390`): حلقه آپشن
  `jaam_catalog_index_log` (۵۰ ورودی، `indexLog()` برای پنل) + `error_log`؛
  خطای provider کانفیگ هم لاگ می‌شود، نه نگاشت خالی خاموش.
- تست: `testPendingQueueClaimBackoffDeadLetterAndCap`،
  `testPendingQueueLegacyOptionMigrates`،
  `testPendingOverflowCompensatesWithFullBackfill`،
  `testDefaultLoggerRecordsIndexErrors`.

### ۸. uninstall بدون پس‌مانده (wp-woo ۹)

- `IndexService::uninstallCleanup` ‏(`:339`) + فراخوانی از bootstrap
  (`jaamstore-core.php:367`): لغو هر دو گروه AS
  (`jaamstore-catalog`/`jaamstore-orders`) حتی اگر غیرفعال‌سازی با وو
  خاموش انجام شده باشد، `wp_unschedule_hook` برای هر سه هوک (همه واریانت‌های
  args ادامه)، حذف آپشن‌های کاتالوگ/سلامت/قفل، transientهای `jaam_cat_`
  و ردیف‌های آپشن `jaam_lock_`/`jaam_deg_` (پیشوندهای شمارش‌شده، همان
  انضباط namespace موجود). آپشن‌های تازه هم به فهرست bootstrap اضافه شدند
  (`jaam_catalog_brand_warnings_overflow`، `jaam_catalog_index_log`،
  `jaam_migration_health`، `jaam_upgrade_lock`؛ `:336`).
- تست: `testUninstallCleanupLeavesNoCatalogResidue`.

### ۹. هشدار برند ذخیره قابل نمایش برای پنل (حامی فروشنده م۱)

- `BrandWarningStore.php` (تازه) + سیم‌کشی در `IndexWriter`: کدهای
  `manual_brand_invalid|manual_brand_conflict|ambiguous|unknown` دیگر دور
  ریخته نمی‌شوند. قرارداد خواندن D (مطابق `CatalogHealth` ساخته‌شده):
  آپشن `jaam_catalog_brand_warnings` = فهرست
  `{product_id, codes[], title, brand_key, brand_source, updated_at}`،
  یک ردیف به‌ازای محصول؛ برند اصلاح‌شده ردیف را پاک می‌کند؛ سقف ۵۰۰ با
  شمارش سرریز در آپشن `jaam_catalog_brand_warnings_overflow`
  `{count,last_at}`. دسترسی کدی: `IndexService::brandWarnings()`
  ‏(`all()/count()/overflow()`).
- تست: `testBrandWarningsStoredInPanelShapeAndCleared`.

### ۱۰. سیگنال changed-fields + ردیف قدیم/جدید برای ابطال کش B (معمار A2)

- `IndexChange.php` (تازه، `:47`): ‏`{productId, action: written|deleted,
  changedFields[], oldRow, newRow, families[], scopes[]}`؛ اسنپ‌شات ردیف
  شامل `brand_key/brand_source/category_ids` (با اجداد)/قیمت/visibility/
  stock/عنوان/SKU/تصویر/فروش/امتیاز/ظرفیت‌ها/امضای فست. دامنه‌ها اجتماع
  قدیم∪جدید (`all` + `brand:{key}` + `category:{id}`) تا دامنه قدیم در
  جابه‌جایی/حذف/hidden باطل شود. خانواده‌ها با نگاشت حاکم §۳.۴ سازنده B
  (`CacheCatalog::FIELD_FAMILIES`) یکی است: قیمت/فروش/امتیاز/تصویر=`[price]`،
  عنوان/SKU/توکن=`[search]`، موجودی=`[count]`، برند/دسته/فست/ظرفیت=
  `[count,search]`، visibility/نوع/ساخت/حذف=هر سه. dedupe و حذف ردیف
  ناموجود هیچ سیگنالی نمی‌فرستند.
- امضای `onChange`: ‏`callable(IndexChange):void` قرارداد تازه؛
  `callable(int):void` قدیمی (سیم‌کشی فعلی CatalogWiring) تا مهاجرت B
  همچنان صدا زده می‌شود (`IndexWriter` با reflection تشخیص می‌دهد).
  اسنپ‌شات قدیم از `IndexDbSnapshot` (`IndexWpdb`/`IndexInMemoryDb`).
- تست: `testIndexChangeSignalFamiliesScopesAndLegacy` (ساخت، dedupe،
  قیمت‌تنها=`[price]`، جابه‌جایی برند/دسته با هر دو دامنه، hidden با دامنه
  قدیم، حذف ناموجود بی‌بامپ، callback قدیمی int).

## قراردادهای بین‌حوزه‌ای (دقیق، برای یکپارچه‌ساز/B/D/E)

1. **B/CatalogWiring:** ‏`onChange` را از `callable(int)` به
   `callable(IndexChange)` مهاجرت دهد و به
   `$cache->onChangeSignal($change)` وصل کند (آماده مصرف در B). تا آن روز
   مسیر زنده با callback قدیمی int هر سه خانواده را bump می‌کند ولی
   خراب نمی‌شود. `families` سیگنال با نگاشت B یکی شده؛ مصرف مستقیم یا
   مشتق از `changedFields` نتیجه یکسان می‌دهد.
2. **B/endpoint:** ‏`Registry::isDegraded()` + `Registry::health()`
   ‏`{status,step,attempts,last_attempt,next_retry,message}` برای
   degrade پاسخ کاتالوگ در دسترس است؛ هشدار ادمین را خود رجیستری ثبت
   می‌کند. تغییر نگاشت تب ۵ از سمت A بک‌فیل کامل می‌سازد؛ bump خانواده
   count همه دامنه‌ها (`bumpFamilyAllScopes('count')` در B) هنوز کار
   یکپارچه‌ساز/D است.
3. **D/پنل:** قرارداد هشدار برند بند ۹؛ وضعیت بک‌فیل همان آپشن
   `jaam_catalog_backfill_state` با کلیدهای اضافه
   `restart_requested/schedule_error/last_chunk_errors`؛ لاگ ایندکس
   `jaam_catalog_index_log`؛ صف pending/dead/overflow از
   `IndexService::pendingQueue()` ‏(`entries()/deadLetters()/overflow()`).
4. **E/تست‌ها:** مانیفست هوک باید `update_option` را `[20,3]` و
   `add_option` تازه را `[20,2]` ثبت کند (تنها شکست فعلی سوئیت کامل).
   فایل‌های تازه تولیدی A (همه تک‌تایپ، نام=basename):
   `IndexOptionStore, IndexChange, IndexPendingQueue, BrandWarningStore,
   IndexDbSnapshot, BackfillStateAtomic` — وارد مخرج پوشش می‌شوند.
5. **یکپارچه‌ساز/زنده:** اثبات زنده لازم: بک‌فیل >۱۰۰ محصول زیر AS واقعی تا
   اتمام (و قطع وسط چانک دوم)، تغییر نگاشت تب ۵ پس از اتمام، rename دسته
   >۵۰۰، حذف جدول نرخ با stamp سالم و خودترمیم، uninstall بدون پس‌مانده
   AS/آپشن. هیچ‌کدام در این دور اجرا نشد (دستور مأموریت).

## remaining صادقانه

- درخت ماژولی حاکم پلن (معمار A1) و مرزهای آرایه جادویی (A5) در این دور
  دست نخورد — بیرون ۱۰ اصلاح الزامی A و نیازمند ADR/جابه‌جایی یکپارچه‌ساز.
- انتقال DDL فاز ۲ (`Options\SchemaSetup`) به رجیستری یگانه هنوز بدهی
  معماری است؛ رجیستری فقط جدول‌های فاز ۳+ را مالک است.
- `source_hash` کولیشن باینری ندارد (بدنه گام ۰۰۱ عمداً دست نخورد تا
  checksum پین‌شده با نصب‌های موجود نخواند؛ مقایسه هش در PHP است، نه SQL).
- احیای init در هر درخواست وضعیت بک‌فیل/pending را می‌خواند و
  `ensureIfNeeded` در حالت پایدار یک کوئری `SHOW TABLES` می‌زند؛ هزینه
  آگاهانه خودترمیم است و روی فیکسچر ۷۵۲ باید سنجیده شود.
- drain صف pending اگر زودتر از موعد بیدار شود و چیزی due نباشد،
  زمان‌بندی مجددش با twin در حال اجراش dedupe می‌شود؛ احیای init پوشش
  پشتیبان است.
- شاهد زنده هیچ‌کدام از اصلاح‌ها گرفته نشده؛ همه اثبات‌ها واحد با فیک
  معنای AS/CAS/رجیستری‌اند.
