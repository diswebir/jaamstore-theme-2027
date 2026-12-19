# فاز ۵ — اصلاح دور ۲ (ممیزی 9.3625/10) — وضعیت

فقط ۸ بند سنتز دور ۲؛ گیت G5 پاس ادعا نمی‌شود و فاز ۵ کامل نیست؛
کامیت/پوش با ارکستراتور. دفتر تسک/carry: `LEDGER.md` همین پوشه.
خروجی خام پروب زنده شمرده‌شده: `live-probe.txt` همین پوشه.

| # | چه شد | فایل:خط | تست هدفمند |
|---|---|---|---|
| ۱ | دیوار بازگشتی با visited ضدچرخه (چرخه fail-closed، نوهٔ inquiry/hidden/search-only/draft والد بیرونی را استعلامی می‌کند)؛ کش روزانه روی هوک‌های متا؛ اسکراب طرح خطرناک پس از حذف whitespace/control + srcset/xlink:href؛ fallback تک‌محصول بدون core برای grouped fail-closed | `InquiryWall.php:34`؛ `DailyPriceCache.php:36`؛ `reviews.js:18`؛ `single-product.php:48` | `Phase5Fix2Test::testNestedGroupedWallCycleAndDraft`؛ `phase5-fix2.test.mjs` اسکراب |
| ۲ | صفحه‌بندی کلاسیک tag/pa_*؛ فیلتر اجباری انحصاری (جایگزینی نه merge، در PHP و JS)؛ فرزند گمشدهٔ grouped در کلاسیک/structured/purchasable fail-closed؛ معافیت نانس moderator فقط کانال wp-admin/REST/برنامه‌ای، نه POST فروشگاه | `archive-product.php:257`؛ `archive-filters.js:179` | `testModeratorStorefrontNonceAndClassicMissing`؛ JS forced |
| ۳ | فوکوس clear-all/صفحه‌بندی تک‌صفحه‌ای/checkbox حذف‌شده به survivor یا شمارش نتایج؛ مرتب‌سازی/نما دکمهٔ واقعی `<button>`؛ applyState برچسب افزودن/حذف را هم عوض می‌کند و پس از رندر AJAX با رویداد `jaam:archive-rendered` بازاعمال می‌شود | `archive-render.js:201`؛ `product-card.js:189` | `phase5-fix2.test.mjs` فوکوس/applyState |
| ۴ | ماتریس canonical/robots آرشیو تاکسونومی (term ساده index، فیلتر noindex، presentation تنها index، صفحه‌بندی حفظ)؛ دیالوگ گالری lazy + بندانگشتی thumbnail/srcset/sizes=64px؛ مانیفست بودجهٔ JS بازتولید + تست drift؛ بنر کناری بدون رندر دوتایی با hero خالی؛ alt معنادار دسته/مجله؛ تست واحد h1/eager/srcset | `CatalogCanonicalUrl.php:340`؛ `gallery.php`؛ `js-manifest.json` | `testTaxonomyCanonicalRobotsMatrix`؛ `testTemplateH1EagerSrcsetAltAndNote`؛ drift در `phase5-fix2.test.mjs` |
| ۵ | پوشش daily-price.js خطوط ۹۷٫۶۵٪ (گیت پوشش JS سبز)؛ تست capped با ۵۰۱ شناسه (۵۰۰ ردیف، capped=true)؛ برابری DTO برای simple حراج/variable/grouped/inquiry از مسیرهای واقعی کارت و REST با providerهای مستقل؛ p95: علت ریشه‌ای نمونهٔ ۱۰تایی (p95=max) بود — نمونه ۳۰ + warmup، بودجه‌های ۲۵۰/۳۵۰ms دست‌نخورده | `Phase5Fix2Test.php:247`؛ `Phase5Fix2Test.php:414`؛ `phase3-perf-harness.php` | سوئیت‌ها پایین |
| ۶ | T04 یادداشت کاتالوگ واقعاً در خانه رندر می‌شود (escape، فقط غیرخالی)؛ قید شاهد مرورگری C3 در دفتر برای T05/T06/T11/T18/T21/T22/T25؛ T30 سیم‌کشی ابطال تولیدی از هوک `updated_post_meta` + assert updated-at؛ تعارض مهلت C1 با جلسهٔ گیت G5 صریح در دفتر | `front-page.php:131`؛ `LEDGER.md` | `testDailyMetaHookCappedAndT30Wiring`؛ پروب خانه |
| ۷ | ردیف carry رچت اندازه C8 با مالک «توسعه‌دهنده قالب» و مهلت «حداکثر فاز ۸ / پیش از لانچ»؛ C9 حساسیت p95 به بار ماشین | `LEDGER.md:60` | `check:growth-cap` سبز |
| ۸ | هشدار پنل برای برند panel صفرمحصول با نام برند؛ با افزودن محصول خودش ظاهر می‌شود | `HomepageBrandTiles.php:76`؛ `Panel.php:471` | `testBrandPanelWarnings`؛ پروب زنده |

## شواهد نهایی (سریالی، نه موازی)

- تست هدفمند PHP ‏`Phase5Fix2Test|Phase5Fix1Test`: 16/16، 124 assertion.
- سوئیت کامل PHP: **1113/1113** (17645 assertion) سبز.
- سوئیت کامل JS + پوشش: **47/47 فایل، 624/624 تست** سبز؛
  `daily-price.js` خطوط 97.65٪، شاخه 85.34٪ (هدف خطوط ≥93٪ برآورده).
- بودجهٔ JS مسیرها (minified gzip): خانه 17989/20480، آرشیو
  22341/22528، تک‌محصول 22516/22528 (حاشیه فقط ۱۲ بایت — شکننده)،
  روزانه 16167/22528. سقف یا تست تضعیف نشد؛ کد واقعی کم شد.
- بررسی‌ها سبز: `check:version`، `check:architecture`،
  `check:growth-cap`، `check:css-bundles`.
- پروب زندهٔ سریالی (`tests/live/phase5-fix2-live-probe.py`، مارکر
  `/tmp/jaam-live-owner`، بکاپ DB، پاک‌سازی `_jaam_*`، بازگردانی
  DB+symlink، حذف مارکر): **19/19** — والد grouped تودرتو با نوهٔ
  inquiry و خواهر/برادر hidden/search-only: sentinel ‏987654321 در
  خانه/فروشگاه/REST/تک‌محصول/tag/pa_*/brand/روزانه صفر؛ یادداشت
  خانه رندر شد؛ tag ساده index و فیلترشده noindex و presentation
  تنها index؛ گالری lazy و بندانگشتی srcset/64px؛ هشدار برند
  صفرمحصول؛ خانه و تک‌محصول یک h1. پس از بازگردانی خانه ۲۰۰ و
  ۶ محصول. نکتهٔ صادقانه: ردیف ایندکس محصولات پروب در خروجی خام
  خالی بود (`probe_index: []`)؛ کارت/REST از مسیرهای موجود دیده
  شدند و ادعای ایندکس‌شدن نمی‌شود (C6).

## باز صادقانه (نه PASS)

- C1 دیف بصری/baseline انسانی: باز و بدهی گیت؛ تعارض مهلتش با
  جلسهٔ G5 در دفتر صریح است و G5 تا بستنش سبز نیست.
- C2 پوشش PHP، C3 axe/keyboard e2e و شاهد مرورگری/CLS، C4 CWV
  روی دادهٔ واقعی: باز.
- C5 تسک‌های T31/T32 طبق پلن تعویقی.
- C6 ایندکس کهنهٔ WP تستی: باز؛ شمارش واقعی برند روی دادهٔ
  ایندکس‌شده محدودیت شاهد دارد.
- C7 Store واقعی فاز ۶: باز؛ تا آن زمان پیام صادقانهٔ «این قابلیت
  هنوز فعال نشده است».
- C8 رچت اندازه و C9 بازسنجی p95 روی CI اختصاصی: carry ثبت‌شده.
- حاشیهٔ بودجهٔ JS تک‌محصول فقط ۱۲ بایت است؛ هر افزودن بعدی به
  آن مسیر باید هم‌زمان کد کم کند.
- گیت G5 قرمز است؛ پاس گیت یا تکمیل فاز ۵ ادعا نمی‌شود.
