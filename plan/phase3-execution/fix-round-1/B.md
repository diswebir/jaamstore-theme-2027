# اصلاح دور ۱ فاز ۳ — سازنده B (کش/کوئری/DTO/کارایی)

- مبنا: HEAD `2bf13b8`، کلون `~/workspace/jaamstore-muse-edite`. تست زنده اجرا
  نشد، کامیت/پوش نشد، `refrence/` و BUILD-STATE/WATCHDOG دست نخورد.
- مالکیت رعایت شد: فقط `src/Catalog/{Query*,Cache*,RateLimit*,Normalizer*,
  SearchScoring*,DtoCatalogProvider*,RestCatalogEndpoint*,RestDtoProvider*,
  SelfHealService*}` + تست جدید `tests/php/Phase3FixBTest.php`. فایل A/C/D
  دست نخورد (سیم‌کشی‌های لازم برای یکپارچه‌ساز پایین آمده).
- مسیر پایه فایل‌ها: `wp-content/plugins/jaamstore-core/src/Catalog/`.

## نتایج تست (دقیق)

- `phpunit tests/php/Phase3FixBTest.php` → **OK ‏20 tests, 180 assertions**
  (شامل شمار کوئری قفل‌شده per_page=60).
- `phpunit tests/php/Phase3FixBTest.php tests/php/Phase3BTest.php` →
  **OK ‏43 tests, 446 assertions**.
- سوئیت کامل هنگام نوشتن گزارش (سازنده‌های A/E هم‌زمان در همان درخت در حال
  کار بودند): 880 تست / 14421 assertion، ‏5 error + 11 failure + 4 warning —
  **هیچ‌کدام از B نیست**؛ همه در `Phase3FixATest`/`Phase3FixETest` (کار
  ناتمام موازی A/E) و `Phase2AutoloadTest` روی `IndexDb.php` (تایپ دوم A).
  یکپارچه‌ساز پس از اتمام A/E باید سوئیت کامل را دوباره بگیرد.

## ۹ اصلاح الزامی

### ۱. ابطال دقیق کش
- `CacheCatalog.php:242` `onIndexChange(?array $oldRow, ?array $newRow,
  array $changedFields)`: فقط خانواده عوض‌شده (نگاشت فیلد→خانواده در
  `FIELD_FAMILIES`؛ قیمت‌تنها=`[price]`، عنوان=`[search]`، فروش/امتیاز=
  `[price]` مرتب‌سازی، برند/دسته/ویژگی=`[count,search]`، فیلد ناشناخته=هر
  سه)، دامنه = اجتماع قدیم+جدید (`all` + برند قدیم/جدید + دسته‌های
  قدیم/جدید با اجداد)، حذف/hidden با ردیف قدیم، dedupe با
  `changedFields=[]` هیچ bump نمی‌زند، ساخت/حذف هر سه خانواده.
- `CacheCatalog.php:267` `onChangeSignal(object $change)` یک‌خطی برای
  سیگنال A (`IndexChange` با پراپ‌های عمومی oldRow/newRow/changedFields).
- `CacheCatalog.php:332` `clearAll()`: bump همه دامنه‌ها × هر سه خانواده.
  دامنه‌ها از `CacheGenerations::scopes()` می‌آیند؛ پیاده‌سازی SQL
  (`CacheSqlGenerations.php`) یک UNION است: `all` + دامنه‌های جدول نسل +
  برندهای ایندکس + دسته‌های فست — دامنه‌ای که هرگز bump نشده ولی کلید
  کش‌شده دارد هم باطل می‌شود. `bumpFamilyAllScopes('count')` ‏(:346) برای
  تغییر رجیستری تب ۵.
- تست: قیمت‌تنها فست شمارشی بدون بازه و کش سامسونگ را نمی‌سوزاند، فست
  دارای بازه تازه می‌شود؛ جابه‌جایی برند/دسته هر چهار دامنه قدیم+جدید؛
  حذف دامنه قدیم؛ clearAll هر سه نوع دامنه.

### ۲. حذف N+1 DTO (شمار کوئری per_page=60 قفل شد)
- `SelfHealService.php:45` `needsHealMany()` یک `rowMetaMany` برای کل
  صفحه؛ `:74` `liveCards()` / `liveSummaries()` دسته‌ای.
- `DtoCatalogProvider.php:65,79` کارت/خلاصه دسته‌ای؛ سازنده سه callable
  دسته‌ای تازه می‌گیرد: `$productsBatch(list<int>)` (prime دسته‌ای
  پست/متا/ترم/تصویر، منبع سبک کارت)، `$brandCountsBatch(list<string>)`
  یک کوئری تجمیعی شمار برند همه برندهای متمایز صفحه،
  `$categoryCountsBatch(list<int>)`. شمارنده تکی برند فقط fallback است و
  per برند متمایز memoize می‌شود، نه per کارت. خلاصه دیگر کارت کامل
  نمی‌سازد (`adapter->summary`).
- `QueryCollection.php:214` برچسب گزینه صفرشمارش با یک `facetLabels`
  دسته‌ای (SQL: یک کوئری tuple-IN ‏`QuerySqlIndex.php:109`؛ حافظه‌ای
  `:98`)، نه کوئری per گزینه.
- تست قفل شمار: صفحه ۶۰ کارت = ‏1 batch محصول + 1 ‏rowMetaMany + 1 تجمیع
  برند؛ `product()` تکی = 0، `rowMeta` تکی = 0، شمارنده تکی برند هرگز
  صدا زده نمی‌شود (در تست throw می‌کند).

### ۳. Stampede هر دو حالت + بودجه تو‌در‌تو
- `CacheFreshStore.php` (فایل جدا) درز خواندن تازه؛
  `CacheWpStore.php:60` `getFresh()` در حالت transient کش آپشن
  `_transient_{key}`/`_transient_timeout_{key}`/`notoptions`/`alloptions`
  را باطل می‌کند تا poll منتظر نوشته پروسه دیگر را ببیند (قبلاً miss اول
  در notoptions برای همه pollها تکرار می‌شد)؛ object cache همان خواندن
  تازه است. منتظر و stale و double-check زیر قفل همه fresh می‌خوانند.
- `CacheCatalog.php:177` `remember()` مهلت انتظار را در کل درخت درخواست
  به اشتراک می‌گذارد: نتیجه + ۶–۱۴ گروه فست تو‌در‌تو یک بودجه
  100/150ms دارند، نه چند برابر (تست با ساعت/خواب تزریقی: outer+3 فست
  قفل‌شده ≤160ms مجازی).
- نرخ degrade فقط پس از گرفتن اسلات مصرف می‌شود (`:375`)؛ بی‌اسلات سهمیه
  ۲۰/دقیقه را نمی‌سوزاند (تست دارد). مدخل بزرگ‌تر از 64KB دیگر بی‌صدا
  نیست: لاگ می‌شود (بدون payload).

### ۴. دفتر transient اتمیک + پاک‌سازی روزانه + سقف‌ها
- `CacheWpStore.php:98` رزرو دفتر زیر قفل نام‌دار MySQL
  ‏`GET_LOCK('jaam_ledger_catalog',2)` + `RELEASE_LOCK` در finally؛
  شمارش/حجم و INSERT اتمیک‌اند، سقف ۱۰۰۰/64MB زیر هم‌زمانی رد نمی‌شود؛
  شکست قفل = کش نمی‌شود. تست ترتیب GET_LOCK<INSERT<RELEASE و رد در
  قفل‌نگرفتن.
- `CacheCleanup.php:84` `run()`: حذف ردیف منقضی دفتر + ردیف آپشن
  transientش، ردیف قفل/اسلات منقضی، ردیف نرخ degrade منقضی (پسوند
  دقیقه)، ردیف منقضی `jaam_rate_limits`، و گزارش شمارش/حجم دفتر +
  شمار دامنه نسل (ردیف نسل حذف نمی‌شود؛ حذفش نسل را صفر و کلید کهنه را
  زنده می‌کند). `:43` `scheduleDaily()` روزانه با Action Scheduler گروه
  `jaamstore-catalog` و args ثابت `[]` (fallback WP-Cron)، `:35`
  `register()`، `unschedule()` برای غیرفعال‌سازی.
- سقف قفل (`CacheWpStore.php:215`): رسیدن به ۵۰۰ اول ردیف‌های منقضی را
  پاک و دوباره می‌شمارد (دیگر برای همیشه قفل تازه بسته نمی‌شود) و درج با
  شرط سقف در همان statement است. `delete()` برای کلید قفل دیگر کوئری
  دفتر نمی‌زند. `RateLimitSqlStore.php:50` `cleanupExpired()` و
  `LAST_INSERT_ID()=0` = ‏null ‏(fail-closed، دیگر با max(1) ماسک نمی‌شود).

### ۵. کلید کش نرمال
- `CacheCatalog.php:492` `canonicalParams()`: `q` خام و `view` هرگز در
  کلید نیستند (فقط توکن نرمال) — «ایفون ۱۷» = `iphone17` = `IPHONE 17`
  یک کلید (تست). کلید فست (`:153`) مستقل از page/per_page/orderby/q خام
  و از انتخاب گروه خودش است (exclude-own واقعی در کلید هم).

### ۶. ETag + سقف ورودی
- `RestCatalogEndpoint.php:141`: شاخه q کوتاه ETag + `public, s-maxage=60`
  دارد و 304 می‌دهد؛ validator از توکن نرمال+limit+نسل دامنه‌دار
  (`QueryCollection.php:115` `searchValidator()`) پیش از کوئری/DTO چک
  می‌شود؛ مقایسه weak/list/`*` ‏(`:210` `etagMatches()`).
- `QueryParams.php:29,31`: `MAX_PAGE=1000` و `MAX_FILTER_VALUES=20` برای
  هر فهرست فیلتر (storage/ram/color/ویژگی افزوده؛ برند سقف ۱۰ قبلی)؛
  REST = ‏400 با fields، URL صفحه = حذف/برش نرم. سرریز عددی
  (`page=99999999999999999999999` و مانندش در قیمت/ids/ظرفیت) 400 تمیز
  است، هرگز float/TypeError/500 ‏(`:399`).

### ۷. چیپ خودکفا + پیشنهاد واقعی
- `QueryCollection.php:295` چیپ‌ها: چیپ `q` ساخته می‌شود؛ مقدار چیپ
  دسته slug است نه شناسه ترم؛ چیپ قیمت `min-max` با حذف هر دو کران؛
  قرارداد حذف در `:133` `chipRemovalParams()` (نگاشت facet_key→پارامتر:
  brand/category/attr_storage/attr_ram/attr_color/attr_{slug}/
  min+max_price/in_stock/inquiry/q+s). برچسب هرگز slug خام لاتین یا
  شناسه عددی نیست (`:367`): برچسب فارسی فست، alias فارسی برند، وگرنه
  «{گروه} انتخاب‌شده» فارسی. شکل چیپ همان سه کلید حاکم ماند.
- پیشنهاد (`QuerySqlIndex.php:153` / `QueryInMemoryIndex.php:128`):
  انتخاب/ترتیب با شمار منطبق، ولی `count` شمار سراسری حاکم
  visible+catalog است (یک کوئری تجمیعی برند + یک دسته) و `source` برند
  منبع واقعی ایندکس (`brand_source` غالب آن برند) است.
  `DtoCatalogProvider.php:194` منبع ناشناخته را جعل نمی‌کند — پیشنهاد
  حذف می‌شود؛ شمار سراسری batch هم بر matched غلبه می‌کند.

### ۸. قرارداد degrade/429 در بدنه (برای T32)
در docblock ‏`RestCatalogEndpoint.php:23` و بدنه‌ها قفل شد:
- 429: `error.retry_after` (ثانیه، int) + هدر `Retry-After` + ثانیه با
  ارقام فارسی در `message_fa`.
- degrade جستجو (200): `data.meta.degraded=true` +
  `data.meta.retry_after=1` + `data.meta.message_fa` («جستجو موقتاً در
  دسترس نیست…») — مصرف‌کننده فاز ۴ نباید «نتیجه‌ای نیست» اعلام کند
  (صفحه‌خوان هم message_fa را بخواند).
- degrade کاتالوگ (503): `error.retry_after=1` + `Retry-After: 1`.
- چیپ: حذف چیپ = حذف پارامترهای `chipRemovalParams` (در فهرست کامایی
  حذف مقدار چیپ؛ خالی‌شدن یعنی حذف پارامتر). شمار پیشنهاد سراسری است،
  نه منطبق با جستجو. ETag جستجو validator توکن+نسل است.

### ۹. چرخش کوکی session
- `RateLimit.php:61`: سه سطل — IP (سقف پلن)، session، و ترکیبی
  IP+session با سقف session (session به IP بسته می‌شود). کلید IP برای
  IPv6 شبکه /64 است (`:108` `bucketIp()`) تا چرخش نشانی در یک /64 سطل
  را دور نزند. چرخش/حذف کوکی با سقف IP پلن کران دارد (تست: ۷۰ درخواست
  با session چرخان = دقیقاً ۶۰ مجاز؛ حذف کوکی هم reset نمی‌کند).
  سفت‌تر از سقف IP پلن عمداً نشد: کاربران NAT با session مشروع خودشان
  می‌شکنند؛ این کرانِ «تا حد ممکن طبق پلن» است.

## قرارداد A و سیم‌کشی لازم یکپارچه‌ساز (خارج مالکیت B)

1. **A → B (آماده مصرف):** سیگنال A در حین کار آمد:
   `IndexChange{productId, action, changedFields, oldRow, newRow,
   families, scopes}` با ردیف‌های حامل `brand_key` و `category_ids`
   (با اجداد) — دقیقاً امضای مصرف B. یکپارچه‌ساز در `CatalogWiring`
   ‏onChange را به `$cache->onChangeSignal($change)` وصل کند (یا
   `onIndexChange($change->oldRow, $change->newRow,
   $change->changedFields)`). **خانواده از changedFields در B مشتق
   می‌شود، نه از `change->families`**: نگاشت A قیمت‌تنها را
   `[price,search]` و فروش/امتیاز/تصویر را `[search]` می‌داند، ولی §۳.۴
   فروش/امتیاز را نسل `price` (مرتب‌سازی) گفته و قیمت‌تنها نباید فست
   q را بسوزاند؛ یا A نگاشتش را اصلاح کند یا همین مسیر B حاکم بماند.
   تا سیم‌کشی، مسیر زنده هنوز onChange(int) قدیم و هر سه خانواده است.
2. **clear_cache (D/SystemTools):** به‌جای bump فقط `all`،
   `CacheCatalog::clearAll()` صدا زده شود (و تغییر رجیستری تب ۵:
   `bumpFamilyAllScopes('count')` + بک‌فیل). تا آن روز کش دامنه‌دار با
   clear_cache فعلی کهنه می‌ماند.
3. **پاک‌سازی روزانه:** یکپارچه‌ساز در bootstrap پس از گارد
   `(new CacheCleanup($wpdb))->register()` و
   `CacheCleanup::scheduleDaily()` را صدا بزند و در deactivation
   ‏`CacheCleanup::unschedule()`. نمایش گزارش run() در تب ابزارها با D.
4. **DTO دسته‌ای تولید:** `CatalogWiring::endpoint()` سه callable تازه
   را پاس دهد: productsBatch (prime دسته‌ای پست/متا/ترم/بندانگشتی +
   منبع سبک کارت؛ خواندن کامل گالری/واریانت برای کارت ممنوع)،
   brandCountsBatch (یک `GROUP BY brand_key` روی ایندکس
   visible+catalog)، categoryCountsBatch (یک تجمیع فست دسته). تا آن
   روز fallback تکیِ memoize‌شده کار می‌کند ولی N+1 تولید کامل بسته
   نشده است. شمار کوئری زنده per_page=60 و T30 با E است.
5. **route args تایپ‌دار** (معمار A1) در RestBootstrap یکپارچه‌ساز؛
   handler فعلی اعتبارسنجی سخت‌گیرانه خودش را دارد.

## remaining صادقانه

- سیم‌کشی‌های بند بالا (۱ تا ۴) بیرون مالکیت B و انجام‌نشده‌اند؛ بدون
  آن‌ها ابطال دقیق/clearAll/پاک‌سازی/DTO دسته‌ای در تولید فعال نیستند،
  هرچند سمت مصرف و تستشان کامل است.
- سقف زمانی خود کوئری degrade (بودجه p95 منهای انتظار) قابل preempt
  نیست؛ بودجه انتظار تو‌در‌تو بسته شد ولی compute کند degrade سقف
  اجرایی ندارد — remaining گیت کارایی T30.
- تست هم‌زمانی واقعی ۱۰۰تایی روی هر دو حالت object cache و سنجش
  ۷۵۲/EXPLAIN/p95 (T27/T30) کار E است؛ این‌جا رفتار منتظر/بودجه/نرخ با
  ساعت تزریقی و استاب transient قفل شد، نه با پروسه واقعی.
- چرخش session تا سقف IP پلن ممکن است (ذاتی قرارداد نرخ)؛ کوکی
  امضاشده در این فاز نیست.
- گروه فست خالی هنوز حذف می‌شود و نشان‌ها جمع‌پذیر نیستند (تصمیم UX
  ثبت‌نشده ممیزی) — بیرون ۹ اصلاح الزامی B ماند.
