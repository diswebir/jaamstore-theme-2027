# اصلاح دور ۲ فاز ۳ — سازنده B (کارایی/هسته)

- مبنا: HEAD `af93a88`، کلون `~/workspace/jaamstore-muse-edite`. تست زنده
  اجرا نشد، کامیت/پوش نشد، `refrence/` و BUILD-STATE/WATCHDOG دست نخورد.
- مالکیت رعایت شد: `src/Catalog/{Query*,Cache*,IndexPendingQueue,Backfill*,IndexService,CatalogWiring}`
  + `tests/tools/` + تست جدید `tests/php/Phase3Fix2BTest.php` + artifactهای
  همین پوشه. دو تست دور ۱ خود B در `Phase3FixBTest.php` با قرارداد تازه
  هماهنگ شد (خواندن مستقیم transient و سقف قفل)؛ فایل A/C/D/E دست نخورد.
- artifactها: `perf-results.json` (SQLite + سرتاسری + بک‌فیل + گیت)،
  `mysql-explain.json` (EXPLAIN خام MariaDB)، `stampede.json` (هم‌زمانی ۱۰۰تایی).
- تست: `Phase3Fix2BTest` → **OK ‏13 tests, 288 assertions**.
  سوئیت کامل: **932 tests, 15745 assertions, 1 failure** — تنها شکست
  `Phase3FixATest::testPendingQueueClaimBackoffDeadLetterAndCap:953` است که
  رفتار باگی قدیمی `fail()` را قفل کرده (کارگر `w` بدون claim مالک، روی
  ورودی claimشده توسط `worker-b`، انتظار `retry` دارد؛ حالا درستش
  `not_owner` است). اصلاح آن یک‌خطی و مال A/یکپارچه‌ساز است: در حلقه
  attempts یا با همان `worker-b` claim/fail شود یا ساعت از CLAIM_TTL
  جلو برود تا `w` واقعاً مالک شود. B طبق مالکیت آن فایل را دست نزد.

## ۱. مرتب‌سازی قیمت/تاریخ بدون اسکن کل جدول + EXPLAIN خام

`QuerySqlIndex::indexOrderedPage` (بدون توکن جستجو؛ با توکن ست کاندید
از ایندکس توکن می‌آید و مرتب‌سازی روی همان ست است): راه‌رفتن روی ایندکس
مرتب‌سازی در ترتیب خود ایندکس با `LIMIT need+1` (توقف زودهنگام)، سپس
فقط گروه مرزی (قیمت/تاریخ آخرین ردیف لازم، جایی که ترتیب ایندکس و
ترتیب معنایی §۳٫۵+tie-breaker می‌توانند فرق کنند) با واکشی سگمنتی
`(گروه، can_order، has_image)` در ترتیب معنایی حل می‌شود؛ دم NULL قیمت
(استعلامی) هم سگمنتی و سقف‌دار است، نه واکشی همه استعلامی‌ها. ترتیب
دقیق با oracle در تست قفل شد (هر سه مرتب‌سازی، صفحات ۱/۲/۳/۱۳، برند،
in_stock، دم NULL مصنوعی). در تولید `CatalogWiring` با
`FORCE INDEX` سیم‌کشی می‌کند تا بهینه‌ساز روی کاتالوگ کوچک به اسکن
visibility+filesort برنگردد.

EXPLAIN خام MariaDB 11.4.5 (`mysql-explain.json`، فیکسچر ۷۵۲،
per_page=60، ۵۰ اجرا؛ SQLite در `perf-results.json`):

| سناریو | walk | سگمنت مرزی | p50/p95 MySQL | کوئری |
|---|---|---|---:|---:|
| price-asc-60 | `range price_order` بدون filesort | `ref price_order` ردیف ۵۴/۵۴/۶۱۳ + filesort فقط سگمنت | 11.001/12.826ms | 11 |
| price-desc-60 | `range price_desc_order` بدون filesort | — (گروه مرزی کامل داخل walk) | 8.711/9.940ms | 8 |
| date-60 | `index created_order` rows=61 (LIMIT) | `ref created_order` rows=4 | 9.067/10.239ms | 9 |

هیچ `type=ALL` روی جدول پایه کاتالوگ در سناریوهای مرتب‌سازی نیست؛
`ALL` فقط روی derivedهای تجمیع توکن است. شمارش فست‌ها هنوز
`range visibility_order + Using temporary/filesort` است (تجمیع
GROUP BY روی ۷۵۲؛ در p95 کل کاتالوگ ~۱۳ms جا می‌شود، ولی ادعای
«صفر filesort» برای فست‌ها نمی‌شود). مرتب‌سازی پیش‌فرض popularity
هم `visibility_order + filesort` است — خارج از دامنه این بند، صادقانه
ثبت شد. SQLite: هر ۱۶ سناریو `agree=yes`، هیچ `SCAN c` لخت در پلن‌ها
نیست (گیت harness این را assert می‌کند).

## ۲. T30 سرتاسری + گیت CI بودجه

`tests/tools/phase3-perf-harness.php` بازنویسی شد: لایه موتور (۱۶
سناریو + EXPLAIN)، لایه سرتاسری درون‌پروسه‌ای (parse + کش سرد/گرم +
نتیجه و فست exclude-own + ساخت کارت DTO از بچ فیکسچر + دو شکل SQL
تجمیعی تولید + JSON)، بک‌فیل ۷۵۲. `--gate` بودجه‌های §۷ را گیت
می‌کند و `Phase3Fix2BTest::testBudgetGateHarnessPasses` آن را داخل
phpunit اجرا می‌کند — یعنی گیت بودجه در گام CI موجود phpunit اجرا
می‌شود، بدون ویرایش workflow. نتیجه نهایی: **gate PASS، ۴۰ چک**.

| سرتاسری (۵۰ اجرا) | سرد p50/p95 | گرم p95 | کوئری core سرد | بودجه |
|---|---:|---:|---:|---:|
| search iphone17 | 4.204/4.647ms | 0.225ms | 9 | p95≤250 |
| search گلکسی (281) | 14.186/15.846ms | 0.706ms | 9 | p95≤250 |
| catalog-60 فست کامل | 5.870/6.341ms | 1.564ms | 11 | p95≤350 |
| catalog-60 price-asc | 7.083/8.121ms | 2.400ms | 14 | p95≤350 |
| catalog-60 brand+storage | 7.061/7.896ms | 0.873ms | 11 | p95≤350 |

سهم core (≤۳۰ از سقف ۶۰ مسیر فروشگاه) در همه ≤۱۴ است. شمار کل مسیر
فروشگاه (سهم WP/Woo/قالب) فقط روی WP زنده قابل شمارش است و مال
یکپارچه‌ساز می‌ماند؛ harness سهم core را گیت می‌کند و این محدودیت در
خود گزارش چاپ شده. DTO از داده فیکسچر ساخته می‌شود و prime بچ
محصول +۱ مستند شمرده شده؛ کوئری‌های داخلی WP زنده نیستند.

بک‌فیل ۷۵۲ (چانک ۱۰۰، قطع بعد از چانک ۲ در done=200 و ادامه با
runner تازه): درون‌حافظه‌ای **145.0ms**، پاس دوم dedupe ‏126.2ms؛
روی MariaDB موقت با نوشتن SQL واقعی (`IndexWpdb`) **1236.4ms**،
۸ چانک، done=752/752، ردیف ایندکس 752 — بودجه ≤۵ دقیقه با حاشیه بزرگ.
منبع هر دو فیکسچرشکل است، نه ووکامرس زنده.

MySQL لایه کوئری (۵۰ اجرا): search ‏p95 ‏5.462–20.881ms،
catalog-60 ‏p95 ‏12.058ms، price-asc-60 ‏12.826ms — همه با حاشیه
بزرگ زیر بودجه §۷، بدون سربار WP/DTO/REST (سرتاسری SQLite بالا آن
سربار درون‌پروسه‌ای را دارد؛ سرتاسری زنده مال پروب یکپارچه‌ساز است).

## ۳. هم‌زمانی واقعی ۱۰۰تایی stampede + سقف degrade + قفل دفتر

`tests/tools/phase3-stampede.php`: ‏۱۰۰ پروسه واقعی PHP با barrier
شروع، هر دو حالت. object = قرارداد atomic-add کش پایدار روی SQLite
مشترک (شبیه‌ساز، نه Redis)؛ transient = خود `CacheWpStore` روی
MariaDB موقت با stub ترانزینت روی wp_options. compute دارنده 80ms با
نوشتن تو‌در‌توی نتیجه+۶ فست.

| حالت/سناریو | ok/degraded | compute | p50/p95 | قفل دفتر |
|---|---|---:|---:|---|
| object سرد ۱۰۰ | 100/0 | نتیجه ۱، فست ۶ | 94.4/128.7ms | — |
| object کرش دارنده | 7/93 | degrade ‏8 | 179.8/218.9ms | — |
| object سقف degrade (۲۰) | 0/20، دیرهنگام ۰ | — | 156.3/395.6ms | — |
| transient سرد ۱۰۰ | 100/0 | نتیجه ۱، فست ۶ | 126.0/299.9ms | acquired=7، waitMax=0.2ms |
| transient کرش دارنده | 4/96 | degrade ‏10 | 408.2/588.0ms | — |
| transient سقف degrade (۲۰) | 0/20، دیرهنگام ۰ | — | 162.8/357.3ms | — |

سقف compute degrade پیاده شد: بودجه p95 ‏§۷ (search ‏250/catalog ‏350)
از لحظه ورود منهای انتظار؛ `QueryCollection` بین زیرکوئری‌ها
`assertWithinDegradeDeadline` را چک می‌کند و payload دیرهنگام به‌جای
پاسخ، قرارداد degrade می‌گیرد. قفل دفتر: `GET_LOCK(...,2)` به انتظار
سقف‌دار ~100ms (try-lock + retry کوتاه) تبدیل شد؛ در موج سرد
transient انتظار قفل حداکثر 0.2ms و هیچ refusedای نبود. سه بهینه‌سازی
از شواهد همین ابزار آمد: خواندن مقدار transient در یک کوئری مستقیم
(به‌جای get_transient + پروب ردیف قفل در هر poll)، حذف DELETE منقضی
از هر نوشتن دفتر (حذف داخل aggregate)، و INSERT ساده قفل با COUNT
MVCC جدا (INSERT...SELECT شمارشی زیر رقابت قفل مشترک می‌ساخت و p50
کرش transient را بالای ۱٫۵ ثانیه می‌برد؛ بعد از اصلاح 408ms روی همین
VM ‏۱٫۵CPU با بار موازی سازنده‌ها — عدد کرش transient هنوز بالای
بودجه p95 است و پاسخ‌ها قرارداد degraded‌اند، نه payload؛ این را
نباید «داخل بودجه» خواند).

## ۴. هزینه per-request

- `SHOW TABLES` هر init حذف شد: چک init در `CatalogWiring` در حالت
  پایدار (stamp==نسخه و health ok، هر دو خواندن آپشن autoload) حداکثر
  هر ۶۰ ثانیه یک‌بار کامل اجرا می‌شود؛ هر سیگنال drift فوری اجراش
  می‌کند. جدول حذف‌شده زیر stamp سالم حداکثر ظرف ۶۰ ثانیه خودترمیم
  می‌شود.
- احیای init در `IndexService::reviveStuck` هم throttle ‏۶۰ثانیه‌ای
  بین‌درخواستی گرفت (timestamp autoload)؛ کار واقعی خودش را زمان‌بندی
  می‌کند و احیا فقط تور ایمنی است.
- endpoint فقط وقتی لازم: ساخت endpoint در `rest_api_init` دیگر هیچ
  `get_terms`ی نمی‌زند؛ slug/برچسب route-arg از کانفیگ تب ۵ می‌آید و
  مقادیر ترم + نگاشت دسته تنبل، فقط با پارامتر category/attr افزوده،
  از `registries()` کش‌شده (memo + object cache ‏۵ دقیقه، ابطال روی
  created/edited/delete_term و تغییر نگاشت) حل می‌شود. جستجو و
  کاتالوگ بدون آن پارامترها رجیستری را اصلاً حل نمی‌کنند (تست قفل).

## ۵. صف pending / restart / reconcile / total

- `IndexPendingQueue::fail` مالکیت claim را مثل `complete` چک می‌کند؛
  کارگر کهنه `not_owner` می‌گیرد و ورودی دست نمی‌خورد (attempts،
  claim مالک تازه و dead-letter همه محافظت‌شده؛ تست اختصاصی).
- restart چانک اول تأخیر نمی‌خورد: `scheduleFresh` اول `[]` (قرارداد
  قفل‌شده شروع idle) و اگر AS به‌خاطر twin در حال اجرا رد کرد، فوری
  با args متمایز `[-1]` زمان‌بندی می‌کند؛ احیای init دیگر مسیر
  لازم نیست.
- reconcile روزانه احیا دارد: `BackfillScheduler::reviveDailyReconcile`
  در چک throttleشده init صدا زده می‌شود؛ زنجیره حذف‌شده برمی‌گردد،
  زنجیره زنده دست نمی‌خورد.
- total بک‌فیل تازه است: هر چانک از شمارش زنده published می‌نویسد و
  `status()` هم total تازه گزارش می‌کند (رشد کاتالوگ وسط پاس در تست).

## باقی‌مانده صادقانه

- شمار کل کوئری مسیر فروشگاه و p95 سرتاسری REST روی WP/Woo زنده:
  مال پروب یکپارچه‌ساز (تست زنده برای B ممنوع بود).
- کرش دارنده در حالت transient روی این VM پاسخ degraded را با
  p95 ‏588ms می‌دهد؛ سقف‌ها (۴ هم‌زمان، ۲۰/دقیقه، سقف compute) همه
  نگه داشته شدند ولی زمان پاسخ degraded داخل بودجه p95 نیست.
- تست A در بند ۵ بالا باید با قرارداد مالکیت claim هماهنگ شود تا
  سوئیت کامل سبز شود.
