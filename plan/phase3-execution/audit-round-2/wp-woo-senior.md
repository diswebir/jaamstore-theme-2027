# ممیزی دور ۲ فاز ۳ — متخصص ارشد وردپرس/ووکامرس

- مبنا: کلون `~/workspace/jaamstore-muse-edite`، HEAD `9a0cd11`.
- خوانده شد: `audit-round-1/wp-woo-senior.md` (نمره ۶٫۳، رأی خیر)،
  `fix-round-1/{A,C,D,E-integration}.md`، کد اصلاح‌شده
  `Catalog/{BackfillScheduler,BackfillRunner,IndexService,IndexHooks,IndexQueue,IndexPendingQueue,IndexOptionStore,IndexWooSource,CatalogWiring}.php`،
  `Migration/Registry.php`، ثبت نگهبان و uninstall در `jaamstore-core.php`،
  و معنای unique در سورس پین‌شده Action Scheduler ووکامرس ۱۱٫۳٫۲ (فقط خواندن).
- تست زنده اجرا نشد (دستور مأموریت). PHPUnit هدفمند با PHP قابل‌حمل:
  `--filter 'Phase3Fix[ACDE]'` → OK (58 tests, 2321 assertions).
  شواهد تحویلی یکپارچه‌ساز: زنده 26/26، بک‌فیل 158/158 با قطع وسط چانک دوم و
  احیای init، تغییر نگاشت تب ۵ با restart و bump، alias هر سه 301،
  PHPUnit کامل 881/14760.
- گیت قرمز است؛ پاس هیچ گیتی ادعا نمی‌شود. `refrence/` و BUILD-STATE/WATCHDOG
  دست نخورد (تغییر WATCHDOG-LOG از قبل در درخت بود).

## نمره و رأی

**نمره: 9.1/10 — رأی تکمیل فاز: خیر (هنوز زیر میله >۹٫۵ و نقص اثبات‌شده دارد).**

دلیل کوتاه: هر ۹ نقص دور ۱ در کد واقعاً بسته شده‌اند و سه نقص بحرانی شاهد
زنده هم دارند؛ جهش از ۶٫۳ موجه است. اما هزینه per-request روی init/REST
(نقص ۱۰ دور ۱) سر جایش است و با احیای init بیشتر هم شده، مالکیت claim در
`fail()` صف بررسی نمی‌شود، و چند شاهد زنده کلیدی (degrade، rename بالای
۵۰۰، uninstall، بک‌فیل در مقیاس ۷۵۲ روی WP واقعی) هنوز گرفته نشده است.

## راستی‌آزمایی ۹ نقص دور ۱ (همه بسته)

1. **بک‌فیل AS بعد از چانک اول (بحرانی) — بسته.** ادامه با args متمایز
   `[cursor_id]`، شروع `[]`، تکی `[product_id]`، drain ‏`[0]`
   (`BackfillScheduler.php:56,72`) و dedupe فقط pending
   (`asHasStatus` ‏`:254-268`). مقابله با سورس پین‌شده: unique در
   `ActionScheduler_DBStore::build_where_clause_for_insert` روی
   hook+group+args و وضعیت‌های pending+in-progress است، پس args متمایز
   واقعاً از خودبلعی اکشن در حال اجرا رد می‌شود. احیای گیرکرده روی init
   (`IndexService.php:128,182` + `BackfillRunner::revive` ‏`:215`) و شاهد
   زنده 158/158 با قطع+احیا این را در عمل هم ثابت می‌کند. retry تکی هم
   ورودی pending پایدار دارد و drain ‏`[0]` آن را برمی‌دارد؛ گم نمی‌شود.
2. **نگاشت تب ۵ بک‌فیل کامل نمی‌ساخت (بحرانی) — بسته.**
   `IndexService::restartBackfill` ‏(`:170`) به `BackfillRunner::start()`
   (ریست کرسر) وصل است؛ `IndexHooks::onOption` ‏(`:210-231`) فقط با تغییر
   واقعی کلیدهای نگاشت و با old/new سه‌آرگومانی + `add_option` ری‌استارت
   می‌کند؛ ری‌استارت حین قفل چانک با `restart_requested` ثبت و در چانک
   پایانی اتمیک اعمال می‌شود (`BackfillRunner.php:80-88,161-167`).
   شاهد زنده restart+bump خانواده count هست.
3. **نگهبان در degrade خاموش بود (بحرانی) — بسته در کد، شاهد زنده ندارد.**
   `jaamstore_core_register_price_guard()` در `jaamstore-core.php:160-170`
   و فراخوانی `:517` بلافاصله بعد از گارد SVG و پیش از هر چهار گارد
   (multisite/نسخه/Woo/قالب)؛ ثبت idempotent
   (`StoreApiPriceGuard.php:180-192`) تا ثبت دوباره CatalogWiring no-op
   باشد. فقط PHP<8.1 بیرون می‌ماند (کلاس parse نمی‌شود؛ مستند و پذیرفته).
   در degrade هندلرهای AS کاتالوگ ثبت نمی‌شوند و اکشن‌های pending بی‌مصرف
   اجرا/تمام می‌شوند، ولی با بازگشت قالب احیای init بک‌فیل ناتمام را
   برمی‌گرداند؛ نشت قیمت دیگر به گارد قالب گره نخورده است.
4. **وضعیت متغیر والد را حذف می‌کرد — بسته.**
   `IndexHooks::onStatusChange` ‏(`:137-156`): متغیر در هر وضعیتی والد را
   enqueue می‌کند؛ removal فقط برای خود والد غیرpublish.
5. **rename ترم >۵۰۰ برش خاموش — بسته.** پروب ۵۰۱تایی در
   `IndexHooks::onTermChanged` ‏(`:178-201`) سرریز را به بک‌فیل کامل با
   ریست کرسر می‌برد؛ `IndexWooSource::productIdsForTerm` ‏(`:176-188`)
   سقف را صادقانه اعمال می‌کند. ترم تازه بی‌محصول بک‌فیل نمی‌سازد.
   (نکته کارایی: `get_objects_in_term` همه شناسه‌ها را لود می‌کند و بعد
   برش می‌خورد؛ درستی سالم، هزینه حافظه روی ترم خیلی بزرگ باز است.)
6. **قفل غیراتمیک + شکست زمان‌بندی خاموش — بسته.**
   `IndexOptionStore` ‏CAS باینری روی ردیف آپشن (SELECT→mutate→UPDATE با
   مقایسه مقدار قبلی، INSERT IGNORE برای ردیف غایب، تلاش مجدد روی تعارض)؛
   توکن دزدیده‌شده نوشتن کرسر را abort می‌کند
   (`BackfillRunner.php:157-160`)؛ شکست `schedule()` در وضعیت ثبت
   (`schedule_error`) و احیای init آن را دوباره زمان‌بندی می‌کند.
7. **رجیستری DDL هر درخواست / جدول حذف‌شده — بسته.**
   `Registry.php:207-238` ‏`ensureIfNeeded`: خودترمیم جدول حذف‌شده با stamp
   سالم (یک `SHOW TABLES`)، backoff نمایی شکست DDL (بدون تکرار per-request)،
   mismatch checksum پین‌شده بدون بازنویسی خاموش + health/degrade + هشدار
   ادمین، قفل ارتقای اتمیک `jaam_upgrade_lock` ‏(`:445+`)، داون‌گرید توقف.
   checksumها ثابت پین‌شده‌اند (`Registry.php:55-61`، `IndexSchema::CHECKSUM`).
8. **صف pending race/دورریختن — بسته.** `IndexPendingQueue` ‏CAS، claim
   اتمیک با ماندن ورودی تا complete/fail و TTL کرش ۳۰۰ ثانیه، سقف ۵۰۰ بدون
   اخراج قدیمی‌ترین‌ها (سرریز ثبت + جبران با بک‌فیل کامل در
   `IndexService.php:250-262`)، حداکثر ۵ تلاش با backoff و dead-letter.
   شکل قدیمی آپشن مهاجرت می‌شود.
9. **uninstall پس‌مانده — بسته در کد، شاهد زنده ندارد.**
   `IndexService::uninstallCleanup` ‏(`:339-385`) + فراخوانی bootstrap
   (`jaamstore-core.php:367-375`): لغو هر دو گروه AS حتی اگر غیرفعال‌سازی
   با وو خاموش بوده، `wp_unschedule_hook` برای هر سه هوک (همه واریانت‌های
   args ادامه)، حذف آپشن‌های تازه و پیشوندهای `jaam_cat_`/`jaam_lock_`/
   `jaam_deg_` (هر سه شکل transient و ردیف آپشن). گروه cleanup روزانه هم
   همان `jaamstore-catalog` است و با لغو گروهی می‌رود.

نقص‌های فرعی دور ۱: ‏#11 (کش وضعیت نگهبان + پست غیرمحصولی fail-open) بسته
شده (ابطال memo با تغییر وضعیت/متا/ترم `StoreApiPriceGuard.php:203-232`،
`stateFromPost` ‏`:319+` fail-closed)؛ ‏#13 عمدتاً بسته (META_KEYS کامل شد،
`created_term`/`add_option`/ذخیره نامرتبط پنل دیگر بک‌فیل نمی‌سازند)؛
#12 با ADR-031 رسماً ثبت شد. **#10 باز است** (زیر).

## نقص‌های اثبات‌شده باقی‌مانده (فایل:خط)

### مهم

1. **هزینه per-request روی init و هر درخواست REST (نقص ۱۰ دور ۱، بدتر شده).**
   روی هر `init`: ‏`Registry::ensureIfNeeded` یک `SHOW TABLES`
   (`CatalogWiring.php:154-156`، `Registry.php:231-235`)، احیای
   `reviveStuck` خواندن مستقیم DB وضعیت بک‌فیل + صف pending بدون کش آپشن
   (`IndexService.php:128,182-195`؛ `IndexOptionStore::read` کش را دور
   می‌زند)، و خواندن آپشن وضعیت در wiring. روی هر `rest_api_init` هم
   `endpoint()` بی‌قید ساخته می‌شود و `extraAttrRegistry` برای هر ویژگی
   افزوده + `categorySlugs` کوئری `get_terms` می‌زنند
   (`CatalogWiring.php:147-149,171-175,201,253-301`) — یعنی هر درخواست
   Store API/wc/v3 هم این هزینه را می‌پردازد. روی فیکسچر ۷۵۲ سنجیده نشده.
   اصلاح: ساخت تنبل endpoint فقط برای مسیر کاتالوگ (یا کش رجیستری با
   ابطال روی تغییر ترم/نگاشت) و throttle/کش کوتاه برای چک‌های init.

2. **`fail()` صف pending مالکیت claim را بررسی نمی‌کند.**
   `IndexPendingQueue::fail` ‏(`:139-145`) پارامتر `$worker` را اصلاً
   استفاده نمی‌کند (برخلاف `complete` ‏`:119-133`): کارگر کهنه‌ای که
   claimش منقضی و توسط کارگر دوم برداشته شده، می‌تواند attempts را بالا
   ببرد، claim کارگر دوم را پاک کند و حتی ورودی را dead-letter کند.
   پنجره‌اش باریک است (انقضای ۳۰۰ثانیه‌ای claim حین پردازش) ولی در کد
   اثبات‌پذیر است. اصلاح یک‌خطی: همان گارد مالکیت `complete`.

### متوسط

3. **ری‌استارتِ اعمال‌شده در چانک اول یک دور تأخیر می‌خورد.**
   وقتی چانک در حال اجرا args ‏`[]` دارد (چانک اول) و `restart_requested`
   در پایانش اعمال می‌شود، `schedule([])` ‏(`BackfillRunner.php:194-195`)
   با unique روی اکشن در حال اجرای هم‌args رد می‌شود، `has_pending([])`
   هم false است، پس شکست ثبت و ادامه به احیای init بعدی می‌افتد. گم
   نمی‌شود، ولی «restart فوری» در این مسیر نیست. همین برخورد برای
   `start()` حین اجرای چانک `[]` هم هست. اصلاح: args ادامه برای پاس
   تازه هم متمایز شود (مثلاً `[0]` مخصوص restart) یا زمان‌بندی با تأخیر.

4. **reconcile روزانه مسیر احیا ندارد.** `scheduleDailyReconcile` فقط در
   فعال‌سازی و وقتی `ensureIfNeeded` true برمی‌گرداند صدا زده می‌شود
   (`jaamstore-core.php:217`، `CatalogWiring.php:156`)؛ اگر اکشن تکرارشونده
   حذف/پاک شود (پاک‌سازی AS، لغو دستی گروه) تا drift بعدی اسکیما برنمی‌گردد
   و رانش روزانه بی‌صدا می‌خوابد. احیای init بک‌فیل/pending را پوشش می‌دهد،
   reconcile را نه.

5. **جزئی‌های کوچک‌تر:** فیلتر `jaam_catalog_backfill_chunk` در سازنده
   `BackfillRunner` خوانده می‌شود ولی سرویس در `plugins_loaded` ساخته
   می‌شود، پیش از لود قالب — فیلتر قالب هرگز اعمال نمی‌شود (ادعای
   «کاملاً داینامیک» این‌جا نمی‌خواند). `total` بک‌فیل بعد از شروع تازه
   نمی‌شود (`BackfillRunner.php:170-171` فقط `max(total,done)`)، پس
   درصد پنل با رشد کاتالوگ کهنه است. `revive` با `schedule_error` غیرخالی
   throttle را دور می‌زند و روی هر init دو نوشتن CAS می‌کند تا زمان‌بندی
   درست شود. flush صف درون‌درخواستی re-entrant نیست: enqueue حین flush
   تا reconcile بعدی می‌ماند (`IndexQueue.php:71-95`).

## remaining (شاهد/پذیرش، از دفتر تسک تأیید می‌شود)

- شاهد زنده گرفته‌نشده برای اصلاح‌های همین دور: degrade واقعی (قالب دیگر/
  multisite) روی Store API، rename ترم >۵۰۰، uninstall بدون پس‌مانده،
  حذف جدول با stamp سالم و خودترمیم روی WP واقعی.
- بک‌فیل زنده فقط ۱۵۸ محصول است؛ مقیاس ۷۵۲ فقط harness/SQLite+MySQL
  موقت است، نه WP واقعی با AS (T09 در دفتر «ساخته» است؛ از نظر این ممیز
  برای مقیاس حاکم هنوز شاهد کم دارد).
- ماتریس زنده bulk/CSV و همه راه‌های قیمت/موجودی (T10–T13)، نمونه‌برداری
  همه سطح‌های نگهبان در یک اجرای سبز واحد (T33/T34)، هم‌زمانی ۱۰۰تایی کش
  (T27)، ردیف گمشده در نتیجه جستجو (T31)، فرود برند (T06)، گیت CI
  harness/بودجه کارایی (T22/T30)، rollback MySQL با تزریق خطا (T08).
- بدهی ADR-031 (مرز تایپ‌دار، شکستن نگهبان ۱۹۴۱خطی، SchemaSetup،
  InMemory) صادقانه قیمت خورده و باز است.

## اصلاح لازم برای عبور از میله این ممیز

1. ساخت تنبل/کش‌شده endpoint و رجیستری‌هایش؛ throttle چک‌های init
   (SHOW TABLES + احیا) با سنجش روی فیکسچر بزرگ.
2. گارد مالکیت در `IndexPendingQueue::fail`.
3. args متمایز برای restart پاس تازه + احیای reconcile روزانه روی init.
4. شاهد زنده: degrade، rename >۵۰۰، uninstall، خودترمیم جدول، و بک‌فیل
   AS روی کاتالوگ ≥۷۵۲ در WP واقعی (یا دست‌کم >۵۰۰) تا اتمام.

تا بندهای ۱ و ۴ بسته نشوند، از نظر این ممیز فاز ۳ کامل نیست و نباید مبنای
فاز ۴/۵ قرار گیرد؛ ولی هیچ نقص بحرانی/نشتی/ازدست‌رفتن داده‌ای در کد فعلی
پیدا نشد.
