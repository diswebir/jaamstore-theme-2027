# اصلاح دور ۱ فاز ۳ — سازنده C (نگهبان قیمت/امنیت)

- مبنا: HEAD `2bf13b8`، بدون تست زنده، بدون کامیت/پوش، `refrence/` و
  BUILD-STATE/WATCHDOG دست‌نخورده (تغییر WATCHDOG-LOG از قبل در درخت بود).
- مالکیت رعایت شد: فقط
  `wp-content/plugins/jaamstore-core/src/Security/StoreApiPriceGuard.php`،
  بخش ثبت نگهبان در `wp-content/plugins/jaamstore-core/jaamstore-core.php`
  (همان فایل هم‌زمان هانک‌های سازنده D را هم دارد؛ آن‌ها مال C نیستند)،
  تست جدید `tests/php/Phase3FixCTest.php` و همین گزارش.
  فایل‌های A/B/D/E دست نخوردند؛ از جمله `RestCatalogEndpoint::guardPrice`
  (مال B) — نشت آن از داخل نگهبان بسته شد (بند ۳).

## اصلاح‌ها (فایل:خط)

1. **degrade (wp-woo #3):** `jaamstore-core.php:160-175` تابع
   `jaamstore_core_register_price_guard()` (require مستقیم کلاس نگهبان،
   گارد PHP>=8.1 چون کلاس سینتکس 8.1+ دارد) و فراخوانی در
   `jaamstore-core.php:492-495` بلافاصله بعد از گارد SVG و **پیش از**
   گاردهای multisite/نسخه/Woo/قالب. تعویض قالب، ناسازگاری نسخه قالب و
   تبدیل به multisite دیگر نگهبان را خاموش نمی‌کنند؛ ترتیب و معنای
   گاردهای دیگر عوض نشد (ثابت نسخه/HPOS/autoloader همچنان پس از گاردها).
   روی PHP 8.1–8.3 یا WP قدیمی هم نگهبان ثبت می‌شود؛ فقط PHP<8.1
   (که کلاس اصلاً parse نمی‌شود) بیرون می‌ماند. ثبت idempotent است
   (`StoreApiPriceGuard.php:178+`) تا ثبت دوباره CatalogWiring در
   مسیر سالم no-op باشد. متن noticeهای degrade به‌روز شد.
2. **S1 متای سفارشی wc/v3:** `StoreApiPriceGuard.php:1232-1268`
   `isPriceKey()/isPriceMetaKey()` — بی‌حساسیت به بزرگی حروف، بدون
   الزام `_` آغازین، خانواده مترادف
   price/amount/total/cost/msrp/rrp/mrp/charge/discount/value/fee/
   tariff/subtotal (ریشه‌های متمایز substring، ریشه‌های عام توکن کامل
   تا `costume_size` سالم بماند)؛ تنها keeper ‏`_jaam_price_mode`.
   اعمال در `guardWcPrepare` ‏(`:1425+`): ‏`supplier_price`،
   `_SUPPLIER_PRICE`، `_supplier_cost`، `cost` و هر کلید قیمت‌مانند
   از `meta_data` حذف و مقدار عددی‌شان برای پاک‌سازی متنی جمع می‌شود.
   پروب `probeUnknownMetaKeys` ‏(`:1919+`) همان الگو را می‌بیند.
3. **S2 مترادف extensions + متن توضیحات + REST خودمان:**
   - Store API: `neutraliseProduct` ‏(`:926+`) همه کلیدهای قیمت‌مانند
     در `extensions`/گره را null می‌کند (cost/msrp/value/charge/rrp/
     supplierCost/discount_percent)، `price_range` گره را null می‌کند
     و هر شکل متنی قیمت ذخیره‌شده/کلیددار را از همه رشته‌های گره
     (name/description/short_description/رشته بی‌گناه extensions) و
     عددِ خودِ قیمت زیر کلید بی‌گناه را حذف می‌کند
     (`collectKeyedValues`/`stripNodeStrings`).
   - wc/v3: همان در `guardWcPrepare` (extensions، price_range،
     discount_percent سطح بالا، متن description/name/meta).
   - REST کاتالوگ خودمان: `scrubCatalogData` ‏(`:513+`) روی
     `rest_post_dispatch` برای مسیر `^/jaamstore/v\d+/catalog` —
     DTO استعلامی با فیلد اضافه (`discount_percent`/`price_range`/
     `min_price_toman`/`cost`/`value` در price یا سطح آیتم یا
     extensions) خنثی، بلوک قیمت canonical، متن قیمت‌دار پاک،
     آیتم عمومی byte-identical، و ETag پیش از scrub حذف می‌شود.
     این دفاع پشت `guardPrice` مال B است، بدون دست‌زدن به فایل B.
4. **S3 دورزدن امضا + اولویت:** `nodeId/nodeKind` ‏(`:1099-1165`):
   id رشته‌ای عددی پذیرفته؛ هر گره id‌دار با prices/price_html/
   regular_price/sale_price محصول است (بدون sku/permalink)؛ سبد با
   items + totals هرشکل یا اثاث سبد شناخته می‌شود (بدون الزام
   `total_price`، پس `totals.total_items` هم خنثی می‌شود) و قلم بد
   داخل سبد با id حذف می‌شود حتی بدون امضای cart_item؛ collection
   هر گره بی-id با `price_range` بدون خواهرهای قیمتی است
   (`min_amount/max_amount` تنها هم کافی است). همه بازنویسی‌ها در
   manifest ‏(`:126+`) اولویت `PHP_INT_MAX` دارند.
5. **S4/S5 خوراک و hidden:**
   - `comment_text_rss` و `the_title_rss` به manifest اضافه شد؛
     `guardCommentFeedContent` ‏(`:1720+`) قیمت را از متن دیدگاه
     محصول استعلامی پاک و متن دیدگاه محصول غیرعمومی را خالی می‌کند؛
     عنوان RSS از همان `guardFeedContent` می‌گذرد. کوئری فید
     `post_type=any` را هم می‌گیرد.
   - S5: `guardWcQuery` ‏(`:1562+`) برای بدون `edit_products` علاوه
     بر publish، hidden را با tax_query ‏(NOT IN هر دو ترم
     exclude) و meta_query ‏(`_visibility` hidden) حذف می‌کند
     (کوئری موجود wrap می‌شود، جایگزین نه)؛ و `guardWcPrepare`
     قیمت محصول غیرعمومی را برای مهمان/مشتری scrub می‌کند، پس
     خواندن تکی hidden هم قیمت نمی‌دهد. ویرایشگر (`edit_products`)
     هر دو را مثل قبل می‌بیند؛ استعلامی برای همه نقش‌ها scrub است.
6. **دیگر نقص‌های مرتبط نگهبان (wp-woo #11 و پروب):**
   `stateFromPost` ‏(`:319+`) پست غیرمحصولی را fail-closed می‌کند؛
   memo وضعیت با `transition_post_status`/متای
   `_jaam_price_mode`/`_visibility`/`set_object_terms`
   ‏(`:203-232`) باطل می‌شود تا زیر‌درخواست batch روی وضعیت کهنه
   scrub نکند؛ `collectPriceValues` کلیدهای min/max variation
   regular/sale را هم می‌خواند؛ پروب T34
   (`probeUnknownPriceKeys`) خانواده مترادف را پرچم می‌زند
   (`discount_type`/`total_sales`/`fees` ساختاری امن‌اند).
   S6 (نرخ/session/IPv6/پاک‌سازی جدول) و S7 (سقف page/فهرست فیلتر)
   در فایل‌های B هستند و دست نخوردند.

## تست

پروب خصمانه ممیز (قیمت 987654321) تست دائمی شد:
`tests/php/Phase3FixCTest.php` — ۹ تست: extensions+متن Store،
id رشته‌ای/بدون امضا، سبد بدون total_price + collection min_amount،
متای wc/v3، hidden مهمان (کوئری+prepare+ویرایشگر)، egress کاتالوگ،
خوراک دیدگاه/عنوان + اولویت‌ها، ثبت degrade + وضعیت، پروب مترادف‌ها.

- `Phase3FixC|Phase3C`: **OK (29 tests, 382 assertions)**
- زیرمجموعه مرتبط `Phase3|FixRound2B|IntegrationWiring|Step1Scaffold`:
  **OK (146 tests, 3527 assertions)**
- سوئیت کامل PHP در یک اجرای میانی: 819 tests / 13231 assertions با
  ۵ شکست، هر پنج بیرون مالکیت C و از کار موازی سازنده‌های دیگر
  (`FixRound1ATest::testOrderAccessLintT09`،
  `FixRound2CTest::testEverySchemaAndMetaKeyClassifiedAgainstPlan32`،
  `FixRound2ETest::testClearCacheAndRebuildIndexReportExactlyWhatRan`،
  `FixRound3DTest::testClearCacheAndRebuildWithoutWordPressStayHonest`،
  `Phase2AutoloadTest::testOneClassPerFileMatchingBasename` روی
  `CacheStore.php` مال B). اجراهای بعدی حین ویرایش موازی A/B/D/E
  نوسان داشتند؛ داوری سوئیت کامل با یکپارچه‌ساز پس از اتمام همه است.

## Remaining

- **ماتریس زنده با یکپارچه‌ساز:** سبد تک/چندقلمی، GET cart/checkout،
  خطای دارای سبد، POST checkout ‏409 و تلاش دوم، batch،
  collection-data دسته تک‌محصولی استعلامی، wc/v3 با نقش
  مهمان/مشتری/فروشنده/ویرایشگر روی محصول hidden و استعلامی،
  خوراک دیدگاه و RSS عنوان، و degrade زنده (قالب دیگر/multisite)
  روی Store API — هیچ‌کدام در این دور زنده اجرا نشد (دستور مأموریت).
- PHP<8.1 نگهبان parse نمی‌شود و ثبت نمی‌شود (degrade نسخه)؛
  محیط حاکم PHP 8.4 است.
- فیلتر افزونه با همان `PHP_INT_MAX` که بعد از نگهبان ثبت شود هنوز
  می‌تواند بعد از scrub بنویسد؛ سقف ممکن وردپرس همین است.
- `guardFeedQuery` همچنان NOT IN هر دو ترم است: محصول
  catalog-only/search-only هم از RSS می‌افتد (fail-closed عمدی،
  تست Phase3C موجود همین را قفل کرده)؛ اگر مالک RSS را سطح
  عمومیِ جداگانه بداند، تصمیم با اوست.
- S6/S7 (نرخ و سقف‌های کوئری) مال B؛ این گزارش پاس هیچ گیتی نیست.
