# ممیزی امنیت فاز ۵ — دور ۳ (HEAD `036231a`)

**نمره: 9.5/10 — رأی تکمیل فاز ۵: NO** (بار >9.5 و «بدون نقص
اثبات‌شده» برآورده نیست؛ یک نشت اثبات‌شدهٔ هم‌خانواده با نقص دور ۲
در سطح‌هایی که از دیوار بازگشتی نمی‌گذرند باقی است)

## نقص اثبات‌شده

1. **[کم-متوسط] بازگشت فقط در `InquiryWall` است؛ Store API و اوراکل
   SQL هنوز فقط فرزند مستقیم را می‌بینند.** پیکربندی دور ۲
   (والد ۳۰ ← فرزند grouped ‏۳۲ ← نوهٔ inquiry ‏۳۱) حالا روی
   تک‌محصول/روزانه/ایندکس/REST کاتالوگ/HTML کلاسیک بسته است، ولی:
   - `groupedChildState` (`PriceGuardStoreTransform.php:72-86`)
     فقط حالت فرزندهای مستقیم را از `resolveStates` می‌گیرد و
     `stateFromPost` (`StoreApiPriceGuard.php:288-322`) حالت هر
     محصول را فقط از متای خودش می‌سازد؛ نوه هرگز پرسیده نمی‌شود.
     اثبات با اسکریپت مستقل روی خود کلاس (PHP قابل‌حمل، resolver
     هم‌رفتار با `resolveStates`): دیوار والد `true` و چرخه
     A↔B هم `true`، ولی `scrubStoreData` نود والد با
     `grouped_items=[32]` فقط `[30,32]` را resolve کرد و
     sentinel ‏`987654321` در `prices.price/regular/sale/
     price_range.min/max` و `price_html` ماند (`STORE_LEAK`).
     همان تابع مستقیم‌تنها در سبد/checkout
     (`PriceGuardStoreTransform.php:258`،
     `PriceGuardCartWc.php:217-226`) و حذف on-sale کلاسیک
     (`PriceGuardClassicArchive.php:353-372`) هم استفاده می‌شود.
   - اوراکل SQL کلاسیک/REST و کران‌های ویجت قیمت:
     `groupedBadChildExclusion`
     (`PriceGuardClassicArchive.php:64-81`، مصرف در
     `oracleExclusion:47-60` و `guardPriceFilterSql:320`) فقط
     `_children` مستقیم و بدبودن همان فرزند را چک می‌کند؛ والد
     بیرونی از کوئری قیمت‌محور حذف نمی‌شود و حضور/عدم‌حضورش در
     فیلتر/مرتب‌سازی قیمت و کران min/max ویجت، اوراکل قیمت
     تجمیعی شامل نوهٔ inquiry می‌ماند (HTML قیمتش برچسب
     استعلامی است، ولی اوراکل سر جاست).
   - هم‌خانوادهٔ کم: تغییر نوه فقط والد grouped مستقیم را دوباره
     ایندکس می‌کند (`IndexHooks.php:117-125` یک سطح)، نه جدّ
     بیرونی؛ ردیف ایندکس جدّ تا رویداد بعدی کهنه می‌ماند (C6).
   اصلاح: یک منبع واحد بازگشتی برای «بدبودن تجمیعی» — یا
   `groupedChildState` روی `_children` بازگشت کند (visited
   ضدچرخه، سقف عمق، fail-closed روی گمشده) و SQL یک سطح join
   دوم بگیرد/والدهای تودرتو را هم حذف کند، یا حالت resolveشدهٔ
   grouped از دیوار بیاید؛ + تست تودرتو برای Store/سبد/on-sale/
   اوراکل SQL (تست فعلی `Phase5Fix2Test.php:188-245` فقط دیوار و
   روزانه را می‌پوشاند، برای همین از سوئیت رد شده است).

## سالم تأیید شد (دور ۲ بسته شد)

- دیوار بازگشتی درست است: `InquiryWall.php:34-67` بازگشت روی
  فرزند grouped، visited به‌صورت مقدار (الماس DAG اشتباهاً
  دیوار نمی‌خورد)، چرخه و خودچرخه fail-closed، فرزند
  گمشده/غیرعمومی/hidden/search-only در هر عمق والد را
  استعلامی می‌کند؛ بدون `wc_get_product` هم grouped دارای
  فرزند fail-closed است (`:40-45`). پروب مستقل: والد تودرتو و
  چرخه هر دو `true`؛ `guardWcPrepare` والد تودرتو قیمت‌ها را
  خالی و `purchasable/on_sale=false` کرد. کلاسیک/structured/
  purchasable از همین دیوار + فرزند گمشده fail-closed
  (`PriceGuardClassicArchive.php:86-115`).
- کش روزانه روی متا: هوک‌های added/updated/deleted_post_meta با
  ۴ آرگومان (`DailyPriceCache.php:36-51`)، فقط کلیدهای
  قیمت‌مرتبط (`_price/_regular/_sale/_stock_status/
  _jaam_price_mode/_jaam_price_updated_at/_children/
  _visibility/_thumbnail_id`)، سیم‌کشی تولیدی از
  `jaamstore-core.php:719`. نکتهٔ کم: `_stock`/`_manage_stock`/
  `_default_attributes` مستقیم‌نویسی تا TTL=۳۰۰ث کهنه می‌ماند
  (فقط موجودی/پیش‌فرض، نه قیمت/استعلام).
- اسکراب نظرات: حذف همهٔ `\x00-\x20\x7f` پیش از قضاوت طرح
  (`reviews.js:18-27`)، `java\tscript:` و هم‌خانواده‌ها گرفته
  می‌شوند، `srcset` کاندیدبه‌کاندید و `xlink:href` پوشش دارد،
  `on*` و تگ‌های خطرناک حذف؛ دورزدن تازه پیدا نشد (منبع
  هم‌مبدأ + `wp_kses_post`، دفاع عمقی حالا کامل‌تر است).
- fallback تک‌محصول بدون core fail-closed شد
  (`single-product.php:45-52`): grouped دارای فرزند بدون دیوار
  قابل‌راستی‌آزمایی استعلامی رندر می‌شود.
- معافیت نانس moderator از فروشگاه برداشته شد
  (`ReviewPolicy.php:13-35`؛ معافیت فقط کانال wp-admin/REST).
- پروب زندهٔ 19/19 (`fix-round-2/live-probe.txt`) سند پذیرفته
  شد، اجرا نشد؛ ادعای ایندکس‌نشدن پروب (`probe_index: []`)
  صادقانه ثبت است (C6) و sentinel در همهٔ سطح‌های پروب صفر بود
  — ولی پروب سطح Store API/اوراکل SQL را نمی‌سنجد.
- بازاجرای خودم: PHPUnit فیلتر `Phase5Fix2Test` ‏**7/7، 76
  assertion** سبز (PHP قابل‌حمل) + پروب مستقل بالا.

## شرط رأی YES

بازگشتی‌شدن `groupedChildState` (visited/سقف عمق/fail-closed) و
حذف تودرتو در اوراکل SQL/کران ویجت + تست تودرتوی Store و SQL؛
ترجیحاً ایندکس مجدد جدّها در `enqueueGroupedParents`. بعد
بازبینی نقطه‌ای همین موارد کافی است. C1–C9 طبق STATUS باز و
نه PASS؛ G5 قرمز می‌ماند.
