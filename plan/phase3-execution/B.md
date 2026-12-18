# فاز ۳ — گزارش سازنده B (موتور جستجو/کوئری کاتالوگ + REST)

> **بنر وضعیت (اصلاح دور ۱، 2026-12-18):** این گزارش وضعیت زمان
> نوشتن خودش است؛ گزاره‌های «بدون کامیت/پوش» و «سیم‌کشی لازم» و
> «اثبات زنده انجام نشده» در آن تاریخی‌اند. وضعیت جاری در
> `task-ledger.md` و گزارش یکپارچه‌سازی اصلاح دور ۱
> (`fix-round-1/E-integration.md`) است.

> تصمیم رضا 2026-12-18 10:21 تهران (`plan/reza-decisions-2026-12-18.md`): کد فاز ۳ فوراً شروع، موارد باز گیت موازی، بدون جلسه/امضا. این گزارش ادعای پاس گیت ندارد. پوش/کامیت انجام نشد. `refrence/` دست نخورد. بوت‌استرپ و فایل‌های A و C دست نخوردند.

## چه ساخته شد (فقط مالکیت B)

همه در `wp-content/plugins/jaamstore-core/src/Catalog/` با الگوی `Search*/Query*/Rest*/Normalize*/RateLimit*/Cache*`:

| فایل | نقش |
|---|---|
| `NormalizeAliases.php` | جدول alias دوزبانه §۳.۱ بند ۵ + عبارت‌های چندتوکنی + حروف سری |
| `Normalizer.php` | خط لوله واحد نرمال‌ساز (`VERSION=1`): NFC، حذف اعراب/کشیدگی، ی/ک/ة/آ، ارقام فارسی/عربی، ZWNJ/فاصله/خط‌تیره جداکننده، جداسازی چسبندگی حرف/عدد، alias روی توکن کامل، سقف ۸ توکن کوئری، `fa()`، `skuNorm()`، `shortName()`، `detailsSummary()` |
| `SearchScoring.php` | جدول امتیاز oracle §۳.۲ (SKU دقیق ۱۰۰۰، پیشوند SKU ‏۴۰۰، عبارت ۳۰۰، عنوان ۱۰۰، برند ۸۰، alias ‏۶۰، ویژگی ۳۰، دسته ۲۰، پیشوند عنوان نصف) + tie-breaker قطعی |
| `QueryParams.php` | اعتبارسنجی سخت REST (حاکم `00/04 §5.0`) و پارس نرم URL صفحه (§۳.۳) |
| `QueryIndexReader.php` | قرارداد خواندن سه جدول تایپ‌دار A (§۳.۲ گام ۱) — تنها اینترفیس ایندکسی B |
| `QuerySqlIndex.php` | خواننده تولیدی روی `$wpdb`: prepared، EXISTS روی facets، امتیاز SQL از همان ثابت‌های `SearchScoring`، چهار مرتب‌سازی + tie-breaker، فست exclude-own، پیشنهادها |
| `QueryInMemoryIndex.php` | همان معنا در حافظه برای تست واحد (الگوی `InMemory*Store` فاز ۲) |
| `QueryCollection.php` | موتور کوئری: AND + fallback ‏OR با جریمه، فیلتر ORدرون/ANDبین فست‌ها، فست exclude-own با گزینه صفرشمارش انتخابی، چیپ، چهار مرتب‌سازی (NULL قیمت انتها هر دو جهت)، صفحه‌بندی، حالت `ids` با `missing`، پیشنهاد هدر |
| `CacheCatalog.php` + `CacheStore/CacheWpStore/CacheInMemoryStore` + `CacheGenerations/CacheSqlGenerations/CacheInMemoryGenerations` + `CacheDegraded` | کش نتیجه/فست با نسل دامنه‌دار دقیق §۳.۴ (دامنه مؤثر، exclude-own، خانواده‌های count/price/search در کلید)، TTL سقف ۶۰۰ ثانیه، payload فقط شناسه/فست/چیپ، قفل single-flight (add اتمیک، توکن تصادفی، ۵ ثانیه)، منتظر ۱۰۰/۱۵۰ms با polling ‏۱۰ms، degrade سقف ۴ هم‌زمان و ۲۰/دقیقه به ازای هر کلید، پاسخ degrade دوم از مسیر REST |
| `RateLimit.php` + `RateLimitStore/RateLimitSqlStore/RateLimitInMemoryStore` | نرخ حاکم §۵.۴: search ‏۶۰/IP+۲۰/session، catalog ‏۱۲۰/IP+۶۰/session؛ شمارنده فقط `jaam_rate_limits` با upsert اتمیک و کلید هش‌شده؛ مبنای IP فقط `REMOTE_ADDR` مگر پروکسی معتمد صریح؛ XFF جعلی بی‌اثر؛ خرابی شمارنده fail-closed با 429 |
| `RestDtoProvider.php` | درز تأمین DTO حاکم `00/04 §4` از `ProductAdapter` سازنده A |
| `RestCatalogEndpoint.php` | `GET /jaamstore/v1/catalog` عین §۵.۰: context صریح، پارامتر ناشناخته/نامناسب حالت 400 با `fields`، `per_page` فقط 24/60، `limit` ‏۱–۱۲، `attr_` ثبت‌نشده 400، پوشش `{data,meta{schema,request_id}}` / `{error{code,message_fa,fields,request_id}}`، کش search ‏`public, s-maxage=60`+ETag (304)، catalog ‏`private, no-store`، نگهبان نشت قیمت استعلامی روی خروجی |
| `tests/php/Phase3BTest.php` | ۲۳ تست واحد |

انحراف نام از پلن به‌علت مالکیت فایل B (یکپارچه‌ساز می‌تواند جابه‌جا کند، قرارداد عوض نمی‌شود): `CollectionQuery` ← `QueryCollection.php`، `src/Api/CatalogEndpoint` ← `Catalog/RestCatalogEndpoint.php`، `src/Support/CatalogCache` ← `Catalog/CacheCatalog.php`، `data/search-aliases.php` ← `NormalizeAliases.php`.

## سیم‌کشی لازم (یکپارچه‌ساز)

1. **نرمال‌ساز واحد ایندکس/کوئری (حیاتی):** هنگام ساخت `IndexService`/`IndexBuilder` سازنده A، توکن‌ساز `Normalizer::tokens(...)` و نسخه `Normalizer::VERSION` تزریق شود؛ وگرنه توکن ایندکس فارسی و توکن کوئری کانونی لاتین به هم نمی‌رسند (مثلاً «گلکسی» در ایندکس، `galaxy` در کوئری) و پروب‌ها روی دیتابیس واقعی می‌شکنند. `title_norm` هم از همین توکن‌ها ساخته می‌شود (A همین کار را با توکن‌ساز تزریقی می‌کند).
2. **ثبت REST:** روی `rest_api_init` در RestBootstrap: `(new RestCatalogEndpoint($params, $query, $dtoProvider, $rateLimit, $schemaVersion))->register();` — `permission_callback` نام‌دار `RestCatalogEndpoint::canReadCatalog` داخل `register()` هست. هیچ نگاشت نانسی ساخته نشد (مالک فاز ۶).
3. **ساخت اشیا:** `QueryParams($extraAttrs, $categorySlugs)` از رجیستری تب ۵ (`filter_attributes` آپشن‌ها: slug ← مقادیر ترم) و نگاشت نامک دسته ← term_id؛ `QueryCollection(new QuerySqlIndex($wpdb), $cache, $extraAttrLabels)`؛ `CacheCatalog(new CacheWpStore($wpdb), new CacheSqlGenerations($wpdb))`؛ `RateLimit(new RateLimitSqlStore($wpdb), $trustedProxies)` که `$trustedProxies` از تعریف صریح wp-config خوانده می‌شود (نام ثابت در پلن نیامده؛ یکپارچه‌ساز انتخاب و ثبت کند). `$schemaVersion` از آپشن `jaam_schema_version`.
4. **DTO:** پیاده‌سازی `RestDtoProvider` روی `DtoProductAdapter` سازنده A (batch روی شناسه‌های صفحه، `toArray()` هر DTO) + پیشنهاد دسته/برند به شکل `CategoryDTO`/`BrandDTO` حاکم. خروجی هر DTO در endpoint دوباره با ناوردای استعلامی سنجیده می‌شود.
5. **جدول‌های لازم از رجیستری مهاجرت:** سه جدول ایندکس A + `{$prefix}jaam_rate_limits` و `{$prefix}jaam_cache_generations` (اسکیمای حاکم `00/04 §8`)؛ تا ساخته نشوند شمارنده نرخ fail-closed ‏429 می‌دهد و نسل‌ها صفر می‌مانند. دفتر حجم transient (`jaam_transient_ledger`) و پاک‌سازی زمان‌بندی‌شده §۳.۴ هم سیم‌کشی یکپارچه‌ساز/A است؛ در B فقط سقف حجم هر مدخل (۶۴KB) اعمال می‌شود.
6. **ابطال کش:** روی هر نوشتن واقعی ایندکس، A باید `CacheCatalog::bumpCoalesced($scopes, $families)` را صدا بزند: دامنه‌ها `all` + `brand:{key}` + `category:{term_id}` محصول و اجدادش؛ خانواده‌ها فقط واقعاً عوض‌شده (قیمت/فروش/امتیاز ← `price`، عنوان/توکن ← `search`، بقیه ← `count`). dedupe بدون تغییر هیچ نسلی را بالا نمی‌برد.
7. **URL صفحه:** قالب/فاز ۵ پارامترهای URL را با `QueryParams::parsePage($_GET, $categorySlug)` می‌خواند (`s` صفحه ← `q` داخلی، همان حالت catalog) و همان `QueryCollection` را مصرف می‌کند تا برابری شناسه/ترتیب/total/چیپ/فست با REST برقرار بماند.

## تست واقعی

```
vendor/bin/phpunit --filter Phase3B
OK (23 tests, 265 assertions)
```
(با PHP پین‌شده 8.4.23 محیط تست؛ پروب‌های استاندارد `iphone17`، «ایفون ۱۷»، «گلکسی»، `samsung`، «پوکو»، «مک بوک» هرکدام دقیقاً ۱ نتیجه در فیکسچر دادند؛ hidden ردیف ندارد و پیدا نمی‌شود؛ catalog-only/search-only در هر دو حالت جدا؛ `attr_` ثبت‌نشده 400؛ XFF جعلی بی‌اثر؛ خرابی شمارنده 429؛ قیمت استعلامی حتی با DTO نشت‌دهنده در پاسخ نیست.)

## وضعیت تسک‌ها (صادقانه)

| تسک | وضعیت |
|---|---|
| `JS-P3-T17` نرمال‌ساز + alias + نسخه | انجام‌شده در B (تست جدولی هر دو جهت)؛ اتصال به ایندکس A با سیم‌کشی بند ۱ |
| `JS-P3-T18` short_name/details_summary | انجام‌شده در B |
| `JS-P3-T19` توکن‌سازی ایندکس | مال A؛ B توکن کانونی+alias را از `Normalizer::indexTokens()` می‌دهد |
| `JS-P3-T20` AND + fallback OR | انجام‌شده در B (تست) |
| `JS-P3-T21` رتبه‌بندی + tie-breaker | انجام‌شده در B (تست) |
| `JS-P3-T22` پروب‌های oracle قفل‌شده | پروب‌های B در `Phase3BTest` سبز؛ فیکسچر ۷۵۲تایی و CI مال QA/گیت |
| `JS-P3-T23` فیلترها روی facets | انجام‌شده در B روی قرارداد جدول A؛ اثبات روی DB واقعی با یکپارچه‌سازی |
| `JS-P3-T24` فست exclude-own | انجام‌شده در B (تست سناریو + صفرشمارش) |
| `JS-P3-T25` چهار مرتب‌سازی | انجام‌شده در B (تست NULL انتها)؛ EXPLAIN مال T30 |
| `JS-P3-T26` اعتبارسنجی ورودی | انجام‌شده در B (ماتریس خصمانه REST + URL نرم) |
| `JS-P3-T27` کش نسل دامنه‌دار + stampede | هسته انجام‌شده در B (کلید/دامنه/قفل/منتظر/degrade با تست واحد)؛ دفتر حجم transient، پاک‌سازی زمان‌بندی‌شده، تست هم‌زمانی واقعی ۱۰۰تایی روی هر دو حالت object cache و نمونه p95 انجام نشده — مال یکپارچه‌سازی/گیت |
| `JS-P3-T28` ‏GET /catalog حاکم | انجام‌شده در B (تست قرارداد هر دو حالت)؛ ثبت route و برابری با رندر سرور با سیم‌کشی |
| `JS-P3-T29` URL کانونی + alias ۳۰۱ | خارج مالکیت B (Migration)؛ فقط پارس نرم URL در B هست |
| `JS-P3-T30` کارایی/EXPLAIN روی ۷۵۲ | انجام نشده (QA/گیت)؛ کوئری‌ها prepared و join فست روی `facet_lookup` طراحی شده‌اند ولی سنجش واقعی نشده |
| `JS-P3-T31` self-heal در کوئری | مال A/یکپارچه‌ساز؛ B فقط از ایندکس می‌خواند |
| `JS-P3-T32` قرارداد مصرف‌کننده فاز ۴/۵ | همین گزارش + کامنت قرارداد کد؛ بازبینی با فاز ۴/۵ مانده |
| `JS-P3-T33/T34` نگهبان نشت Store API | مال C؛ در B فقط نگهبان خروجی REST خودمان هست |

## تصمیم‌های پیاده‌سازی که پلن عددش را نداده بود

- جریمه OR: ‏۱۰۰ امتیاز به ازای هر توکن بی‌تطابق (`SearchScoring::OR_PENALTY_PER_MISSING`)؛ پلن وجود جریمه را قفل کرده، اندازه را نه.
- توکن SKU هم‌تطابق در سطح توکن امتیاز پیشوند SKU (۴۰۰) می‌گیرد؛ برابری کامل کوئری با `sku_norm` همان ۱۰۰۰ حاکم است.
- بدون کوکی `jaam_session` فقط سطل IP شمرده می‌شود و session ساخته نمی‌شود (ساخت session مال فاز ۶ است).
- پاسخ degrade دوم در search پرچم `meta.degraded=true` دارد (پلن «پرچم degrade در meta» را خواسته، نام فیلد را نه) و کش نمی‌شود.
