# ممیزی امنیت فاز ۵ — دور ۲ (HEAD `a4dc9c7`)

**نمره: 9.4/10 — رأی تکمیل فاز ۵: NO** (یک نقص اثبات‌شدهٔ نشت، لبه‌ای ولی واقعی، باقی است؛ بار >9.5 و «بدون نقص اثبات‌شده» برآورده نیست)

## نقص اثبات‌شده

1. **[کم-متوسط] دیوار استعلام بازگشتی نیست: گروهیِ تودرتو نشت می‌کند.**
   `InquiryWall::isInquiryProduct` (`Catalog/InquiryWall.php:17-43`) برای هر
   فرزند فقط `priceModeInquiry(child)` و `childListable(child)` را چک می‌کند؛
   اگر فرزند خودش grouped باشد و نوه‌اش استعلامی/hidden/search-only، والد
   بیرونی استعلامی نمی‌شود. اثبات با اسکریپت مستقل روی خود کلاس (PHP
   قابل‌حمل): فرزند گروهی ۳۲ با نوهٔ استعلامی ۳۱ ⇒ `true`، والد ۳۰ با
   فرزند ۳۲ ⇒ `false`. پیامد در همهٔ سطح‌ها چون همه از همین دیوار می‌گذرند:
   تک‌محصول فرزند گروهی را با `get_price` (کمینهٔ sync‌شده شامل نوهٔ
   استعلامی) فهرست می‌کند (`single-product.php:84-110`)، روزانه ردیف
   قیمت‌دار می‌سازد (`DailyPriceQueryService.php:236`)، ایندکس/کارت/REST
   `price_min` والد را نگه می‌دارد (`IndexWooSource.php:128,132`) و
   structured data هم `offers` را نگه می‌دارد
   (`PriceGuardClassicArchive.php:90-109,128-140`؛ حالت فرزند گروهی
   public/غیراستعلامی است و دیوار والد هم false). رسیدن به این پیکربندی:
   UI وو معمولاً فرزند گروهی پیشنهاد نمی‌دهد، ولی `prepare_children` وو
   هیچ فیلتر نوعی ندارد و import/REST/POST مدیر فروشگاه می‌تواند بسازدش؛
   ادعای STATUS و docblock دیوار «هر سطح، فرزند بد ⇒ والد استعلامی» است.
   اصلاح کوچک: بازگشت روی فرزند grouped با مجموعهٔ visited (ضد چرخه
   A↔B) + تست واحد تودرتو و چرخه‌ای.

## نکته‌های کم (مسدودکننده نیستند)

- کش روزانه روی `updated_post_meta` گوش نمی‌دهد
  (`DailyPriceCache.php:17-27`): تغییر مستقیم متای `_jaam_price_mode`/`_price`
  بیرون از مسیرهای محصول (ابزار خارجی) تا سقف TTL=۳۰۰ ثانیه در جدول روزانه
  کهنه می‌ماند؛ مسیرهای داخلی (ذخیرهٔ محصول، بچ قیمت با `save()`) ابطال
  می‌کنند. افزودن هوک متا ارزان است.
- اسکراب `reviews.js:10-25` طرح `java\tscript:` (تب/خط‌جدید داخل scheme،
  که مرورگر حذفش می‌کند) و `srcset`/`xlink:href` را نمی‌گیرد؛ منبع فعلی
  صفحهٔ هم‌مبدأ با `wp_kses_post` است، پس فقط دفاع عمقی ناقص است.
- تک‌محصول بدون core به متای والد تنها برمی‌گردد و دیوار گروهی ندارد
  (`single-product.php:41-44`)؛ روزانه در همان حالت fail-closed است
  (ردیف خالی). غیرفعال‌کردن core تصمیم ادمین است، ولی fallback تک‌محصول
  fail-open است.

## سالم تأیید شد (دور ۱ بسته شد)

- دیوار واحد در همهٔ سطح‌های غیرتودرتو: تک‌محصول والد دیوارخورده فهرست
  فرزند/قیمت min-max رندر نمی‌کند (`single-product.php:41-44,77-83`) و
  فرزند hidden/search-only در حالت عادی هم فهرست نمی‌شود (`:88-92`)؛
  روزانه همان دیوار + حذف search-only/hidden در کوئری و `buildRows`
  (`DailyPriceQueryService.php:55-61,185-196,221-236`)؛ مشابه‌ها
  hidden/search-only را حذف و کارت را از `cardsForIds`+`guardPrice`
  می‌گیرند (`single-product.php:233-246`، `CatalogWiring.php:305-321`)؛
  REST/کارت `guardPrice` روی خروجی (`RestCatalogEndpoint.php:260,332,364-386`)؛
  structured data/قیمت کلاسیک/خریدپذیری از `classicBadProduct` که
  فرزند گمشده/غیرعمومی را fail-closed و search-only را با دیوار می‌گیرد
  (`PriceGuardClassicArchive.php:90-140`؛ `stateFromPost` آیدی ناشناخته را
  بد می‌داند، `StoreApiPriceGuard.php:305-313`). تغییر فرزند، والدهای
  گروهی را دوباره ایندکس می‌کند (`IndexHooks.php:114-128`) و سقف قیمت
  آرشیو فقط از ردیف‌های قیمت‌دار ایندکس است
  (`ArchiveQueryService.php:152-177`). پروب زندهٔ 29/29 سند پذیرفته شد
  (اجرا نشد، سریالی).
- ReviewGuard ادمین/REST/برنامه‌ای را نمی‌شکند و فرم فروشگاه را هنوز
  نانس‌خواهی می‌کند: معافیت `is_admin`/REST/`moderate_comments`، الزام فقط
  برای `wp-comments-post.php` یا POST فرم‌مانند
  (`ReviewPolicy.php:13-35`، `ReviewGuard.php:40-71`)؛ دورزدن تازه پیدا
  نشد (REST ناشناس در WP پیش‌فرض بسته است؛ جعل URI فقط fail-closed
  می‌کند).
- JS: `reviews.js` دیگر innerHTML ندارد (adopt گره + اسکراب، `:35-42`)؛
  `daily-price.js:55-61,106-117` با `safeUrl` هم‌تراز آرشیو (کنترل/بک‌اسلش/
  protocol-relative رد، فقط مسیر داخلی و http/https).
- سقف روزانه: `MAX_ROWS=500`، کوئری cap+1 با پرچم صادقانهٔ capped،
  `posts_per_page=-1` حذف، کش transient با ابطال رویدادی
  (`DailyPriceQueryService.php:21-27,205-220`، `DailyPriceCache.php`).
- بازاجرای خودم: PHPUnit فیلتر `Phase5Fix1Test|Phase5DTest`
  **21/21، 205 assertion** سبز (PHP قابل‌حمل)؛ Vitest
  `phase5-fix1.test.mjs` **8/8** سبز. ولی هیچ تستی گروهی تودرتو را
  نمی‌پوشاند، برای همین نقص ۱ از سوئیت رد شده است.

## شرط رأی YES

بازگشتی‌شدن دیوار (visited ضدچرخه) + تست تودرتو/چرخه، و ترجیحاً هوک
متای کش روزانه؛ بعد بازبینی نقطه‌ای همین دو مورد کافی است.
