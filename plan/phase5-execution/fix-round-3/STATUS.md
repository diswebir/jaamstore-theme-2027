# فاز ۵ — اصلاح دور ۳ (ممیزی 9.5625/10) — وضعیت

فقط ۳ بند سنتز دور ۳؛ گیت G5 پاس ادعا نمی‌شود و تکمیل فاز ۵
ادعا نمی‌شود؛ کامیت/پوش با ارکستراتور. خروجی خام شمرده‌شده
همین پوشه: `phpunit-full.txt`، `vitest-coverage.txt`،
`live-probe.txt`؛ یادداشت روش: `NOTES.md`.

| # | چه شد | فایل:خط | تست هدفمند |
|---|---|---|---|
| ۱ | بازگشت در همهٔ سطوح: حالت resolve‌شدهٔ grouped تجمیع همهٔ نواده‌هاست (نوهٔ inquiry/hidden/search-only/draft/گمشده/چرخه ⇒ جدّ inquiry، public خودش می‌ماند)؛ `groupedChildState` روی `_children` بازگشت می‌کند (visited مسیری، الماس سالم، چرخه/عمق>۳۲/بودجه fail-closed) و همهٔ شناسهٔ نواده‌ها را برای جمع‌آوری مقادیر قیمت برمی‌گرداند؛ `collectIds` ترانزیتیو گسترش می‌یابد تا resolver سفارشی هم نوه را ببیند؛ مسیر آبجکت (validate سبد/wc prepare) هم تجمیعی است؛ اوراکل SQL بدِ عمق ۱ تا ۴ را حذف می‌کند و زنجیرهٔ عمق ۵ را fail-closed حذف می‌کند؛ تغییر نوه همهٔ جدّها را دوباره ایندکس می‌کند (BFS). جستجوی سطح دیگر: `get_children` باقی‌مانده فقط variable (WooPriceRepository/VariationState/IndexWooSource/DailyPrice) یا دیوار بازگشتی تک‌محصول است | `PriceGuardGroupedState.php:1` (seam تازه، سقف تولد ۲۵۶)؛ `StoreApiPriceGuard.php:309` stateFromPost؛ `PriceGuardStoreTransform.php:73`؛ `IndexHooks.php:120` | `Phase5Fix3Test` ‏۶ تست: resolve/Store (sentinel صفر در prices/price_html، شکل `_fields`، resolver مستقیم، چرخه، تمیز سالم)/سبد+checkout+add-to-cart+wc prepare/on-sale کلاسیک+SQL/ایندکس جدّ/baseline |
| ۲ | سه فایل archive-product ‏(۷۹۴)/single-product ‏(۴۰۵)/Enqueue ‏(۱۶۶۴) با اندازهٔ فعلی و دلتای صفر به growth-cap baseline اضافه شدند، بدون تضعیف هیچ سقف موجود (CatalogWiring ‏۶۲۸ با دلتای +۳۵)؛ ردیف C8 دفتر با واقعیت یکی شد (هر چهار فایل سقف دارند، تفکیک درز هنوز نه PASS)؛ شمارش مخرج پوشش ۲۱۸/۲۳۴ و baseline ‏۱۱۸ فایل در تست‌های شمارشی به‌روز شد | `scripts/growth-cap-baseline.json`؛ `fix-round-2/LEDGER.md` ردیف C8 | `testGrowthCapBaselineThreeFiles`؛ `check:growth-cap` سبز |
| ۳ | `restoreFocus` هدف دارای جدّ `[hidden]` را رد می‌کند و زنجیرهٔ fallback تا شمارش نتایج ادامه می‌یابد (هر سه لبهٔ ممیز: لیبل پنهان، گروه خالی پنهان، جستجوی گروه پنهان؛ به‌علاوهٔ show-more و چیپ/صفحه‌بندی) | `archive-render.js:180` | `tests/js/phase5-fix3.test.mjs` ‏۵ تست لبهٔ پنهان |

## شواهد نهایی (سریالی، نه موازی)

- تست هدفمند PHP هم‌خانوادهٔ گارد: 66/66، 823 assertion.
- سوئیت کامل PHP: **1119/1119** (17703 assertion) سبز
  (`phpunit-full.txt`).
- سوئیت کامل JS + پوشش: **48/48 فایل، 629/629 تست** سبز
  (`vitest-coverage.txt`)؛ `daily-price.js` خطوط 97.65٪.
  اجرای اول پوشش ۳ قرمز داشت: ۲ شمارش مخرج/baseline (اصلاح
  شد) و ۱ فلکی phase5-e زیر بار موازی (تنها سبز، اجرای دوم
  کامل سبز).
- بررسی‌ها سبز: `check:version`، `check:architecture`،
  `check:growth-cap`، `check:css-bundles`.
- بودجهٔ JS مسیرها (minified gzip، مبنای fix2) دست‌نخورده:
  خانه 17989/20480، آرشیو 22341/22528، تک‌محصول
  22516/22528، روزانه 16167/22528؛ `archive-render.js`
  (import پویا، خارج از بودجهٔ اولیهٔ آرشیو) 2651→2738.
- پروب زندهٔ سریالی (`tests/live/phase5-fix3-live-probe.py`،
  مارکر `/tmp/jaam-live-owner`، بکاپ DB، پاک‌سازی `_jaam_*`،
  بازگردانی DB+symlink، حذف مارکر): **26/26**
  (`live-probe.txt`) — شامل sentinel تودرتو در Store API
  تک‌محصول و لیست (صفر)، رد افزودن والد تودرتو به سبد
  Store ‏(400)، حذف والد تودرتو از کوئری مرتب‌سازی قیمت و
  کران ویجت SQL و لیست on-sale کلاسیک، و ایندکس مجدد جدّ
  بیرونی پس از flip نوهٔ تمیز به inquiry
  (price_min از sentinel به null، بدون دست‌زدن به جدّ).
  پس از بازگردانی خانه ۲۰۰ و ۶ محصول. یک اجرای میانی
  pa-archive ‏404 فلکی داشت؛ اجرای نهایی 26/26.

## باز صادقانه (نه PASS)

- جزئی UX ‏applyState نشانهٔ سبد: **بسته نشد**. پیاده‌سازی و
  تست شد ولی +77B minified gzip بودجهٔ تک‌محصول را
  (حاشیه ۱۲B) می‌شکست و آفست امن پیدا نشد؛ برگردانده شد و
  قرارداد فاز ۶ می‌ماند.
- اوراکل SQL: شناسهٔ `_children` بدون ردیف post اصلاً
  join نمی‌شود؛ همهٔ سطوح PHP روی فرزند گمشده fail-closed
  هستند ولی SQL به‌تنهایی آن را نمی‌بیند (باقی‌ماندهٔ
  صریح، در کد هم ثبت است). زنجیرهٔ grouped عمیق‌تر از ۴
  سطح از کوئری‌های قیمت‌محور حذف می‌شود (fail-closed، حتی
  اگر تمیز باشد).
- جزئی‌های غیرمسدود سنتز (یادداشت/هشدار برند/C3/h1/gzip
  drift/alt/بنر/is_tax/مرتب‌سازی tag/facet اجباری/رندر
  capped/برابری DTO) دست نخوردند.
- C1–C9 طبق دفتر باز و نه PASS؛ گیت G5 قرمز است؛ پاس گیت
  یا تکمیل فاز ۵ ادعا نمی‌شود.
