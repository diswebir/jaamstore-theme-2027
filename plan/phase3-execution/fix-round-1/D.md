# اصلاح D دور ۱ فاز ۳ — T29 URL کانونی/alias + سلامت پنل + برند

- مبنا: HEAD `2bf13b8`؛ بدون تست زنده، بدون کامیت/پوش؛ `refrence/`،
  BUILD-STATE و WATCHDOG دست نخورد. سازنده‌های موازی A/B/C در همان
  کلون روی Catalog/Security کار می‌کردند؛ فایل‌های آن‌ها دست نخورد.
- مالکیت اجرا شد: قالب (پنل/متاباکس/JS ابزارها)، ماژول تازه alias در
  هسته بیرون Catalog/Security (`src/Migration/`)، و الحاق‌های حداقلی
  لازم بیرون Catalog/Security: رجیستری متا (`src/Meta/MetaRegistry.php`
  فقط یک ردیف)، ابزارهای سیستم (`src/Support/SystemTools.php` ارقام
  فارسی + قرارداد فیلتر سلامت)، سیم‌کشی در فایل اصلی هسته
  (`jaamstore-core.php` فقط ثبت سه سرویس + flush فعال‌سازی + آپشن‌های
  uninstall).

## ۱) T29 کامل — URL کانونی + alias ۳۰۱ + rel=canonical

- `wp-content/plugins/jaamstore-core/src/Migration/CatalogCanonicalUrl.php:51`
  نرمال‌ساز پارامتر صفحه: ترتیب ثابت حاکم `00/03 §5`
  (`s, brand, attr_storage, attr_ram, attr_color`، بعد `attr_{slug}`
  ثبت‌شده تب ۵ صعودی، بعد `min_price, max_price, in_stock, inquiry,
  orderby, per_page, view`)؛ پیش‌فرض‌ها (`popularity/24/grid`/صفحه ۱)
  حذف؛ چندمقداری مرتب/یکتا (برند/رنگ الفبایی، حافظه/رم عددی)؛ قیمت
  عدد صحیح کانونی؛ پارامتر قدیمی/ناشناخته (`q` در URL صفحه، `storage`،
  `page`، `paged`، ردیابی، `attr_` ثبت‌نشده) بی‌صدا حذف؛
  `inquiry=1` بازه قیمت را می‌اندازد؛ `min>max` هر دو حذف.
  `build():133` صفحه‌بندی `/page/{n}/` روی همان مسیر.
- `canonicalTag():150` + `robots():175` + `printCanonical():347`
  (هوک `wp_head`، حذف `rel_canonical` هسته روی آرشیو فروشگاه/دسته تا
  دقیقاً یک تگ بماند) + فیلترهای `wp_robots` و `get_canonical_url`:
  جستجو canonical بدون `s` و `noindex,follow`؛ فیلتر facet canonical
  خودشِ نرمال‌شده؛ پارامتر نمایشی (`orderby/per_page/view`) از
  canonical حذف؛ پایه و صفحه‌بندی‌اش `index,follow`. زیرمجموعه
  canonical تصمیم مستند این دور است؛ ماتریس فاز ۸ می‌تواند ریزترش
  کند ولی ترتیب هرگز عوض نمی‌شود. فرود برند indexشونده نیازمند رکورد
  فرود+آستانه است که هنوز مالکی ندارد، پس فیلتر برند فعلاً صادقانه
  `noindex` است (remaining زیر).
- `wp-content/plugins/jaamstore-core/src/Migration/AliasRedirects.php:37`
  هر ۹ alias حاکم `00/03 §2` (وبلاگ، مقایسه، لیست-علاقه-مندی،
  سوالات-متداول، قوانین-و-مقررات، مجوز-ها، ارتباط-با-ما،
  `my-account`، `product-category`): rewrite rule + query var
  اختصاصی `jaam_alias` (`registerRules():275`، الگوی خام+percent-encoded
  فارسی)، حل مقصد در `template_redirect` اولویت ۱ (پیش از ریدایرکت
  کانونی وردپرس) در `handle():293`؛ فقط GET/HEAD، دقیقاً یک ۳۰۱،
  اسلش انتهایی در همان پرش، query سفیدلیست کانونی حفظ، گارد حلقه
  (مقصد=مسیر فعلی یا مقصد خودش alias ⇒ بدون ریدایرکت + لاگ).
  مقصد از نامک زنده برگه کانونی می‌آید، نه رشته ثابت: برگه انتسابی
  ووکامرس (حساب/قوانین) و `page_for_posts` (مجله) مقدم‌اند و جهت
  ریدایرکت از برگه واقعی تعیین می‌شود (برگه فارسی فروشنده canonical
  می‌شود و انگلیسی به آن ۳۰۱ می‌دهد؛ صفحه حساب وو با نامک
  `my-account` canonical است و `my_account` به آن می‌رود).
- برخورد نامک (`resolve():151`): برگه/نوشته/ترم موجود، نامک کانونی
  خودش، نامک رزروشده، alias دیگر ⇒ alias ثبت نمی‌شود، محتوای واقعی
  سایه نمی‌خورد، مورد در آپشن `jaam_alias_collisions` ثبت و در تب
  ابزارها نمایش داده می‌شود. ساخت برگه هم‌نام alias در
  `onSavePage():347` آن جهت را غیرفعال و گزارش می‌کند.
  `product-category` هرگز canonical نمی‌شود (پایه دسته است؛ فقط
  مسیر دقیق، نه `product-category/{slug}`).
- flush فقط فعال‌سازی هسته یا تغییر نسخه نقشه alias با گارد هش
  (`maybeFlush():133`، آپشن `jaam_alias_map_hash`؛ بررسی هش در
  `admin_init`، flush هرگز در هر درخواست/`init`).
- هیچ لینک داخلی قالب به alias اشاره نمی‌کند (grep درخت قالب: صفر).
- سیم‌کشی: `jaamstore-core.php` ثبت `AliasRedirects` +
  `CatalogCanonicalUrl` پس از گاردها و `maybeFlush` در فعال‌سازی.

## ۲) تب ابزارها — سلامت کاتالوگ فارسی

- متن کهنه «جدول ایندکس جستجو در فاز ۳ ساخته می‌شود و هنوز وجود
  ندارد» حذف شد (`Panel.php:976` متن تازه واقعیت بک‌فیل پس‌زمینه).
- `wp-content/themes/jaamstore/inc/Admin/CatalogHealth.php` بخش
  «سلامت کاتالوگ و ایندکس جستجو» در تب ابزارها (`Panel.php:961`):
  پیشرفت پایدار بک‌فیل «ایندکس کاتالوگ: ۱٬۲۴۰ از ۳٬۰۰۰ محصول
  (۴۱٪)» با ارقام فارسی و جداکننده هزارگان + نوار پیشرفت؛ گزارش
  آخرین رانش (گمشده/یتیم/کهنه + شمار بررسی‌شده + زمان، فارسی ساده)؛
  فهرست برند نامشخص/مبهم/دستیِ نامعتبر/متعارض با لینک ویرایش هر
  محصول و شمار باقی‌مانده؛ برخوردهای alias. قالب به دیتابیس دست
  نمی‌زند (لینت T09): ردیف‌های برند نامشخص از قرارداد فیلتر هسته
  `jaam_catalog_unknown_brand` می‌آید
  (`SystemTools::unknownBrandRows`، خواندن `brand_key IS NULL` از
  جدول ایندکس، fail-soft پیش از ساخت جدول).
- به‌روزرسانی زنده بدون کلیک مجدد: endpoint
  `jaam_panel_catalog_health` (`Panel.php:1495`، نانس + قابلیت
  ابزار سیستم) و پولینگ ۵ثانیه‌ای در
  `assets/js/admin-tools.js` فقط هنگام اجرای بک‌فیل؛ توقف در
  پایان/خطا/جدا شدن از DOM. رشد gzip چانک ابزارها +۲۸۲ بایت؛ سقف
  چانک و عدد دقیق session در تست‌های بودجه به‌روز شد
  (2600→2900، session ‏26900→27182، زیر سقف 27282).
- ارقام پیام‌های ابزارها فارسی شد (`SystemTools.php` پیام
  clear_cache/rebuild_index با جداکننده هزارگان)؛ دو تست قدیمی که
  ارقام لاتین را قفل کرده بودند به‌روز شدند
  (`FixRound2ETest`، `FixRound3DTest`).

### قرارداد A (هشدار برند/گزارش رانش) — سمت نمایش ساخته شد

نمایش این قراردادها را می‌خواند؛ نویسنده‌شان سازنده A است:

- آپشن `jaam_catalog_backfill_state`
  `{done,total,finished,started_at,index_version,cursor_id,lock_token,lock_expires}`
  (شکل `BackfillRunner::status` موجود).
- آپشن `jaam_catalog_reconcile_report`
  `{missing,orphan,stale,checked,started_at,duration}`
  (شکل `SelfHealReconciler` موجود).
- آپشن `jaam_catalog_brand_warnings`: فهرست
  `{product_id, code, message?, updated_at?}` با
  `code ∈ manual_brand_invalid|manual_brand_conflict|ambiguous|unknown`
  (شکل نگاشت `product_id => [codes]` هم پذیرفته می‌شود تا نمایش به
  یک شکل دقیق گره نخورد). تا وقتی A این آپشن را ننویسد، فهرست برند
  نامشخص از خواندن زنده جدول ایندکس (`brand_key IS NULL`) کامل است؛
  فقط هشدارهای دستیِ نامعتبر/متعارض منتظر نویسنده A می‌مانند.
- آپشن `jaam_alias_collisions` را خود D می‌نویسد و نمایش می‌دهد.

## ۳) متاباکس برند — منبع حاکم واحد

- بخش «برند محصول» در متاباکس کلاسیک محصول
  (`inc/Admin/Metabox/Product.php:65`): انتخاب از ترم‌های زنده
  `product_brand` (داینامیک، از `Metaboxes.php` تزریق می‌شود) و
  نوشتن فقط `_jaam_brand_term_id`؛ «خودکار» یعنی حذف متا و تشخیص
  از taxonomy/ویژگی/عنوان. ردیف رجیستری متا اضافه شد
  (`MetaRegistry.php:35`، int ‏۰..2147483647؛ مقدار نامعتبر/منفی
  رد ذخیره) و طبقه‌بندی اسکیما در `FixRound2CTest` ثبت شد.
- دو منبع دستی تمام شد: `_jaam_brand_key` دیگر هیچ ورودی‌ای ندارد و
  هرگز نوشته نمی‌شود؛ اگر روی محصولی مانده باشد فقط خوانده می‌شود
  (fallback موجود ایندکس در Catalog دست نخورد) و متاباکس هشدار
  فارسی «برند قدیمی … فقط خوانده می‌شود؛ برای تثبیت از فهرست انتخاب
  کنید» نشان می‌دهد. برند دستی نامعتبر (ترم حذف‌شده) با برچسب روشن
  در فهرست دیده می‌شود تا فروشنده اصلاحش کند.

## ۴) T16 — نمایش سلامت + WP-CLI

- نمایش سلامت تب ابزارها در بند ۲ بسته شد.
- `wp-content/plugins/jaamstore-core/src/Support/CatalogCliCommand.php`
  دستورهای `wp jaam catalog status|reindex|reconcile` با خروجی
  شمرده فارسی (همان اعداد تب ابزارها)؛ فقط سطح عمومی سرویس A
  (`backfill()/reconciler()/config()`) را می‌راند و منطق ایندکس دوم
  نمی‌سازد؛ ثبت فقط زیر WP-CLI در فایل اصلی هسته. `reindex` تکه‌ها
  را هم‌زمان تا پایان می‌راند. `--batch/--from-id` پذیرفته ولی
  صادقانه «پشتیبانی نمی‌شود» گزارش می‌شود تا `BackfillRunner`
  آن‌ها را بگیرد (remaining).

## تست‌ها

- تازه: `tests/php/Phase3FixDTest.php` — ۲۱ تست / ۹۰ assertion سبز:
  ترتیب/حذف پیش‌فرض/ویژگی افزوده/inquiry/canonical جستجو و robots؛
  هر ۹ alias با ۳۰۱ یک‌پرشی، حفظ query سفیدلیست، فقط GET/HEAD،
  برگه فارسی canonical، نامک انتسابی وو، برخورد بدون سایه، غیرفعال
  شدن با ساخت برگه، flush فقط با تغییر هش، الگوی rewrite خام و
  encoded؛ سلامت پنل (پیشرفت فارسی، رانش، فهرست برند+لینک ویرایش،
  برخورد alias، حالت سالم/تمام‌شده)؛ متاباکس برند (فقط
  `_jaam_brand_term_id`، legacy فقط هشدار، اعتبارسنجی رجیستری)؛
  CLI سه دستور با خروجی فارسی.
- تازه: `tests/js/phase3-fix-d.test.mjs` — ۲ تست سبز: پولینگ هنگام
  اجرا، به‌روزرسانی پیشرفت، توقف در پایان؛ بدون پولینگ در حالت
  غیرفعال.
- سوئیت PHP کامل روی درخت مشترک با سازنده‌های موازی: ۸۲۴ تست /
  ۱۲۱۳۸ assertion با تنها ۱ شکست، آن هم در فایل Catalog سازنده
  موازی (`Phase2AutoloadTest`: ‏`IndexDb.php` دو تایپ اعلام می‌کند؛
  بیرون مالکیت D). با تست‌های در حال ساخت A/B/C/E شکست‌های بیشتری
  از کار ناتمام موازی دیده شد؛ هیچ‌کدام در فایل‌های D نیست.
- Vitest مرتبط (phase3-fix-d + بودجه‌های ابزارها): ۸ فایل / ۱۰۷ تست
  سبز. Vitest کامل: شکست‌های باقی‌مانده گیت رشد ADR-027 روی
  فایل‌های Catalog/Security سازنده‌های موازی و بازشماری مخرج پوشش
  (165 در برابر 155؛ شامل ۴ فایل تازه D) است — بازشماری یکپارچه‌ساز.

## remaining دقیق

1. نویسنده هشدار برند A: نوشتن آپشن `jaam_catalog_brand_warnings`
   با قرارداد بند ۲ (تا آن روز هشدار دستی نامعتبر/متعارض در پنل
   دیده نمی‌شود؛ برند نامشخص از جدول ایندکس زنده دیده می‌شود).
2. فرود برند indexشونده (رکورد `jaam_landings` + آستانه ۴ محصول +
   متن معرفی) مالک ندارد؛ تا ساخته شود فیلتر برند `noindex` می‌ماند
   و برند ناشناخته ۴۰۴ نمی‌گیرد (بخش T06/T29 فرود).
3. `--batch/--from-id` در CLI تا پشتیبانی `BackfillRunner`.
4. اثبات زنده alias/canonical/سلامت روی WP واقعی و اسکرین‌شات تب
   ابزارها (این دور تست زنده ممنوع بود)؛ بازشماری مخرج پوشش و
   گیت رشد برای فایل‌های تازه در یکپارچه‌سازی.
5. مهاجرت داده `_jaam_brand_key` قدیمی به `_jaam_brand_term_id`
   (فعلاً fallback خواندن + هشدار متاباکس؛ حذف fallback پس از
   مهاجرت، در Catalog مالک A).
