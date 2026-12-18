# فاز ۳ — یکپارچه‌سازی E (گزارش میانی، 2026-12-18)

دستور فوری رضا 11:02 تهران: «تا همینجاشو کامیت و پوش کن روی گیت هاب».
این گزارش در اولین نقطه امن نوشته شد؛ کار تازه‌ای شروع نشد، کامیت و
پوش با ارکستراتور است. مبنای شروع کد: تصمیم رضا 10:21 تهران
(`plan/reza-decisions-2026-12-18.md`)؛ پاس هیچ گیتی ادعا نمی‌شود،
G0/G1/G2 قرمزند. `refrence/` دست نخورده، عدد/اسم/امضا جعل نشده.

## چه سیم‌کشی شد

- `src/Migration/Registry.php` (تازه): رجیستری مهاجرت حاکم 00/04 §8 —
  گام‌های مرتب idempotent با checksum و ثبت در `jaam_migrations`،
  نسخه فقط `jaam_schema_version`؛ گام‌ها: `IndexSchema::step()`
  (سه جدول ایندکس A) + `jaam_rate_limits` + `jaam_cache_generations`
  + `jaam_transient_ledger` (شکل‌های §8 عیناً، collate باینری هش از
  `$wpdb->charset`). ناهم‌خوانی checksum گام اعمال‌شده = توقف.
- `src/Catalog/CatalogWiring.php` (تازه): نقطه اتصال A/B/C —
  `IndexService` با نرمال‌ساز حاکم B (`Normalizer::tokens`؛ توجه:
  گزارش A تزریق `indexTokens` را گفته بود ولی شکل خروجی‌اش با
  `IndexBuilder` نمی‌خواند، تزریق درست `tokens` است و تست قفل دارد)،
  کانفیگ تب ۵ از پنل (`OptionsStore`)، bump نسل کش روی نوشتن واقعی
  ایندکس (دامنه all/برند/دسته از ردیف‌های ایندکس؛ dedupe هیچ bumpی
  نمی‌زند)، ثبت `GET /jaamstore/v1/catalog` روی `rest_api_init`
  (رجیستری ویژگی افزوده و دسته‌ها از ترم‌های زنده، شمارنده برند از
  ایندکس، self-heal تزریق‌شده به DTO provider، پروکسی معتمد فقط از
  ثابت صریح `JAAMSTORE_TRUSTED_PROXIES`)، ثبت
  `StoreApiPriceGuard::register()`، و روی init: اجرای رجیستری در
  صورت drift + زمان‌بندی reconcile روزانه + محرک بک‌فیل جدول خالی/
  ارتقای نسخه ایندکس.
- bootstrap افزونه: الگوی فاز ۲ حفظ شد و گاردهای
  degrade/multisite/version دست نخورده‌اند (اتولودر به تابع مشترک
  منتقل و تعریفش به انتهای فایل رفت تا قرارداد «ثبت بعد از گاردها»
  و تست‌های قفل آن عیناً بمانند). فعال‌سازی: رجیستری مهاجرت +
  `scheduleDailyReconcile` + `maybeStartBackfill(true)` (با وو فعال).
  غیرفعال‌سازی: `BackfillScheduler::unscheduleAll()` (داده می‌ماند).
  uninstall: جدول‌های رجیستری + آپشن‌های
  `jaam_schema_version`/`jaam_catalog_*` + هوک‌های زمان‌بند +
  متای `_jaam_brand_term_id` به فهرست صریح اضافه شدند.
- `DtoCatalogProvider implements RestDtoProvider` (+ require صریح
  اینترفیس برای لودرهای glob).
- دفتر حجم transient در `CacheWpStore`: هر transient کاتالوگ در
  `jaam_transient_ledger` (scope=catalog) با سقف ۱۰۰۰ مدخل/۶۴MB
  ثبت می‌شود؛ رزرو ردشده یا نبود دفتر = کش نشدن، نه transient
  بی‌ثبت. `clear_cache` نسل all را bump و ردیف‌های منقضی دفتر را
  پاک می‌کند؛ `rebuild_index` تب ابزارها بک‌فیل واقعی را شروع و
  done/total گزارش می‌کند (بدون سرویس سیم‌کشی‌شده صادقانه می‌گوید
  شروع نشد). دو تست قدیمی پیام فاز ۲ به رفتار تازه به‌روز شدند.
- رشد/پوشش: ۵۸ فایل تازه Catalog/Security/Migration در خط مبنای
  growth-cap با اندازه یکپارچه‌سازی ثبت شدند (نگهبان قیمت ۱۴۴۹)؛
  مخرج پوشش بازشماری شد: ۱۴۸ از ۱۵۵ فایل تولیدی
  (`phpunit.xml.dist` + قفل JS).
- `plan/phase3-execution/A.md`: دو عبارت ناقض plan-consistency
  («visible و catalog و search» و «سقف ۲۰ ثانیه») بدون تغییر معنا
  اصلاح شدند تا مقابله سبز شود.
- دفتر تسک: `plan/phase3-execution/task-ledger.md`
  (JS-P3-T01..T34 صادقانه: ساخته/جزئی/باز + شاهد + remaining).

## تست‌های اجراشده و نتیجه واقعی

- `tests/php/Phase3ETest.php` (تازه، یکپارچه): **OK ‏6 tests, 78
  assertions** — توکن فارسی ایندکس ↔ کوئری لاتین (شش پروب هرکدام
  دقیقاً ۱)، DTO از ایندکس تا REST، نگهبان قیمت استعلامی روی خروجی
  REST کاتالوگ (حتی DTO نشت‌دهنده)، نرخ fail-closed تا ساخت جدول و
  شمارش بعدش (سقف ۶۰/دقیقه جستجو)، رجیستری idempotent و توقف روی
  checksum drift، bump کش فقط روی نوشتن واقعی نه dedupe، حضور
  سیم‌کشی bootstrap و هم‌گامی نسخه نرمال‌ساز/ایندکس.
- سوئیت کامل PHP: **OK ‏794 tests, 12022 assertions**
  (شامل Phase3A ‏12/129، Phase3B ‏23/265، Phase3C ‏20/249).
- Vitest: **527/527 سبز** (۳۲ فایل).
- `check-growth-cap`: سبز (۷۰ فایل، دلتای فایل‌های تازه صفر).
- `package:theme`: ساخته شد — ۱۳۴ ورودی، ۳۴ مشتق، ۴۱ ورودی runtime.
- `plan-consistency`: **سبز** (۰ شکست، ۱ هشدار manifest بصری قدیمی).

## چه مانده است

- **تست زنده روی وردپرس قابل‌حمل اجرا نشد**: مارکر
  `/tmp/jaam-live-owner` از 07:04 UTC در دست ارکستراتور موازی
  فاز ۲ (`phase2-partials`) بود و تا لحظه دستور توقف آزاد نشد؛
  طبق پروتکل موازی اجرا نشد و مارکر دست نخورد. اسکریپت آماده
  پروب‌ها (بکاپ DB، پاک‌سازی متای ارثی و جدول‌های ایندکس،
  فعال‌سازی، بک‌فیل ۶ محصول، شش پروب جستجو، REST و نرخ
  fail-closed زنده، نگهبان قیمت روی محصول استعلامی آزمایشی در
  Store API/wc/v3، بازگردانی DB و سیم‌لینک و خانه ۲۰۰ و ۶ محصول)
  در `/tmp/jaam-phase3e-live.py` است و با آزادشدن مارکر قابل
  اجراست. تا آن شاهد، ادعای زنده‌ای برای بک‌فیل/REST/نگهبان روی
  WP واقعی وجود ندارد.
- remaining تسک‌ها در `task-ledger.md`: جزئی T10–T13 (ماتریس زنده
  هوک‌ها)، T22 (فیکسچر ۷۵۲)، T27 (دقت خانواده قیمت‌تنها نیازمند
  سیگنال changed-fields از IndexWriter + تست هم‌زمانی ۱۰۰تایی +
  پاک‌سازی زمان‌بندی‌شده روزانه)، T31، T32، T34؛ باز T16
  (WP-CLI)، T29 (URL کانونی/۳۰۱)، T30 (کارایی/EXPLAIN).
- درخت در نقطه سازگار آماده کامیت WIP است؛ هیچ فایل نیمه‌کاره‌ای
  نیست و تست‌های بالا روی همین درخت سبزند.
