# فاز ۵ — یکپارچه‌سازی E (گزارش فشرده)

پایه: `aad480f` + خروجی کامیت‌نشده A/B/C/D. کامیت نشد. `refrence/` دست نخورد
(`git status -- refrence/` خالی). `plan/WATCHDOG-LOG.md` تغییر قبلیِ بیرون از E است.

## سیم‌کشی انجام‌شده

- **یک کارت B در همه‌جا**: خانه (ریل)، آرشیو و مشابه‌های تک‌محصول فقط
  `template-parts/catalog/product-card.php` را رندر می‌کنند؛ fallbackهای کارت
  در هر سه قالب حذف شد. خانه از `template-parts/catalog/product-rail` استفاده
  می‌کند؛ مشابه‌ها DTO را از فیلتر می‌گیرند و کارت قدیمی/دکمه مقایسه جدا حذف شد.
- **فیلترهای core** در `CatalogWiring::register()`:
  `jaamstore_homepage_cards` و `jaamstore_product_cards` →
  `CatalogWiring::cardsForIds()` (همان `DtoCatalogProvider` آرشیو/REST +
  `RestCatalogEndpoint::guardPrice()`؛ ترتیب ورودی حفظ، نامعتبر/گمشده حذف،
  سقف ۲۴، بدون backfill) و `jaamstore_homepage_brands` →
  `HomepageQueryService::wpBrandFacet()` (یک aggregate روی
  `jaam_catalog_index` فقط `visible+catalog`؛ کاشی فقط برند با برچسب فارسی
  شناخته‌شده از alias و منبع معتبر — ناشناخته/`ambiguous` با برچسب ساختگی
  نمایش داده نمی‌شود).
- **اسکیما**: زیرفیلد `brand_items.brand_key` (سقف ۶۴، توضیح فارسی) در
  `OptionsSchema.php`؛ سند پلن فاز ۲ هم‌خوان شد (`brand_key` سقف ۶۴،
  `daily_price_stale_hours` بازه ۱ تا ۷۲۰ پیش‌فرض ۲۴). شمار فیلد اسکیما ۵۵.
- **برگه روزانه سیستمی**: `SystemTools` برگه `daily-price` را اگر نیست
  منتشرشده و خالی می‌سازد، اگر منتشرشده هست فقط `_wp_page_template` را روی
  `page-templates/template-daily-price.php` تنظیم می‌کند (محتوا بازنویسی
  نمی‌شود)، و مالک draft/trashed تعارض صادقانه و خطا می‌دهد.
- **ادمین فرود در فاز ۵ ساخته نشد** — پلن آن را تسک فاز ۸ می‌داند
  (`JS-P8-T04`، پنل کلاسیک فرود facet)؛ فاز ۵ فقط جدول/خواندن/۳۰۱/SEO فرود است.
- **باگ‌های واقعی پیدا و اصلاح‌شده در E**:
  - `front-page.php` بدون `wp_footer()` و `</body></html>` بود؛ اضافه شد.
  - `Enqueue` نام قالب‌ها را بدون پیشوند `page-templates/` با
    `is_page_template()` می‌سنجید و هرگز match نمی‌شد (پروب زنده ثابت کرد:
    JS/CSS صفحه روزانه نمی‌آمد)؛ هر چهار نام (daily/categories/compare/
    tracing) و تست `FixRound3BTest` به slug ذخیره‌شده اصلاح شدند.
  - `sticky-buy.js` ایمپورت `timings.js?ver=…` کهنه داشت؛ ساده شد.
  - کارت/اسلایدر auto-init محافظ‌دار گرفتند؛ کارت Store آینده را از
    `window.jaamStore` و toast را lazy از `window.jaamUi.toast` می‌گیرد و
    خودش URL/نانس ندارد — بدون Store فاز ۶ کلیک پیام خطا می‌دهد، دکمه مرده نیست.
  - هارنس رندر e2e برای قالب‌های فاز ۵ استاب WP/Woo گرفت و `remove_action`
    را محترم می‌شمارد (آرشیو دقیقاً یک h1).

## باندل، بودجه، مانیفست، پوشش

- CSS: `product-card.css` داخل باندل‌های home/shop (نه globals، که تخصیص
  کارت ۱۰۲۴ بایت را می‌شکست؛ globals کارت ۱۰۱۲ ≤ ۱۰۲۴ ماند). اعلان‌های
  دقیقاً تکراری کارت از `storefront.css` حذف، ارتفاع تصویری رفرنس خانه حفظ.
  gzip: home ‏۱۶۴۱۱/۱۹۴۵۶، shop ‏۱۵۹۲۲/۱۷۴۰۸. CSS تک‌محصول/روزانه مشروط به
  context از مسیر بودجه‌دار Enqueue می‌آید (shop+single ‏≈۱۷۰۵۱،
  shop+daily ‏≈۱۶۲۹۳) تا آرشیو هزینه‌اش را ندهد.
- JS: ۱۰ entry در `Enqueue::MODULE_ENTRIES` (main، hero-slider،
  product-card، sliders، archive-filters، variation-picker، gallery،
  sticky-buy، reviews، daily-price)؛ قالب‌ها دیگر مستقیم enqueue نمی‌کنند؛
  اسلایدر ریل فقط خانه است (در آرشیو سقف JS فروشگاه را می‌شکست). گراف
  مانیفست از entryها و importهای dynamic بذر می‌گیرد (`js-manifest.json`
  بازتولید شد). بودجه مینیفای‌شده: main با dynamicها ۱۳۸۱۱؛ خانه
  ۱۷۷۰۲/۲۰۴۸۰؛ آرشیو ۲۱۹۲۸/۲۲۵۲۸؛ تک‌محصول ۲۱۵۹۷/۲۲۵۲۸؛ روزانه
  ۱۵۶۸۰/۲۲۵۲۸. حداکثر درخواست تم در تک‌محصول ۱۵ (سقف ۴۰).
  نسخه دارایی: `1.0.0+3a75809e` (`check:version` سبز، گراف ۱۷ فایل).
- پوشش JS: ۹۱٫۹٪ خط / ۷۴٫۲۸٪ شاخه (گیت ۸۰/۷۰ سبز) پس از
  `tests/js/phase5-e-coverage.test.mjs` (۹ تست رفتاری DOM جعلی برای
  hero/gallery/reviews/sticky/daily/archive/variation). کف per-file هر ۹
  ماژول تازه فاز ۵ در `vitest.config.mjs` ثبت شد (کف شاخه زیر ۷۰ برای
  gallery/reviews/sliders/product-card/variation رچت است، نه معافیت).
- پوشش PHP: مخرج ۲۱۳/۲۲۹ (۱۹۰/۲۰۳ قبلی + ۲۳ فایل A–D + ۳ پوسته) در
  `phpunit.xml.dist`؛ اندازه‌گیری محلی ممکن نشد — PHP تستی درایور پوشش
  (xdebug/pcov) ندارد و `test:coverage:php` با «No tests executed» می‌ایستد.
  گیت پوشش PHP باید در CI/محیط دارای درایور سنجیده شود.
- سقف رشد ADR-027 رچت شد: `CatalogWiring.php` ‏۵۷۴→۶۲۸ (دلتا +۵۴)،
  `Registry.php` ‏۵۵۰→۶۱۰ (دلتا +۶۰)، ۸ فایل تازه core فاز ۵ با اندازه
  تولد capped؛ فایل‌های capped ‏۱۰۶→۱۱۴. `check-growth-cap` سبز.

## شواهد تست

- هدفمند PHP فاز ۵ (با `Phase5IntegrationTest`): ۳۹/۳۹، ۳۶۵ assertion.
- هدفمند JS فاز ۵: ۲۶/۲۶. سوئیت کامل PHP: **۱۰۹۷/۱۰۹۷، ۱۷۴۸۹ assertion**.
  سوئیت کامل JS: **۶۰۴/۶۰۴ (۴۵ فایل)**.
- `check:architecture` تمیز؛ `check:css-bundles` بدون drift (۱۸ فایل)؛
  `check:version` سبز؛ growth-cap سبز.
- **پروب زنده E** (`tests/live/phase5-e-live-probe.py`، خروجی
  `plan/phase5-execution/E-live-probe.txt`): سریالی با مارکر اتمیک
  `/tmp/jaam-live-owner`، بکاپ DB، تعویض symlink تم/core، fixture
  (drain ایندکس، محصول استعلامی با قیمت ذخیره‌شده نگهبان `987654321`،
  ریل/برند خانه از مسیر واقعی OptionsStore، برگه روزانه از ابزار سیستمی):
  **۲۰/۲۰ PASS** — خانه (کارت B در ریل، لینک `?brand=`، JS مسیر)، فروشگاه
  (کارت B، برابری شناسه سرور/REST، کارت استعلامی با فیلتر `inquiry=1`)،
  REST استعلامی `price_toman=null`، تک‌محصول (باکس خرید، مشابه کارت B،
  JS مسیر)، تک‌استعلامی (برچسب استعلام، بدون دکمه سبد)، روزانه (۲۰۰،
  جدول، canonical پایه، بدون noindex، JS روزانه) و **نشت صفر** قیمت
  نگهبان در هر چهار سطح + REST. بازگردانی کامل: خانه ۲۰۰ و ۶ محصول.

## شکاف‌های صادقانه باقی‌مانده

- Store فاز ۶ هنوز نیست: افزودن به سبد/مقایسه از کارت تا آن فاز پیام خطا
  می‌دهد (دکمه مرده نیست، ولی خرید از کارت کار نمی‌کند).
- دیف بصری و fixtureهای T07/T12/T19/T33 و baseline انسانی انجام نشده؛
  برابری بصری با رفرنس اثبات نشده است.
- پوشش PHP اندازه‌گیری نشده (نبود درایور محلی)؛ فقط مخرج به‌روز است.
- ایندکس WP تستی ۷۵۹ ردیف کهنه دارد (total کاتالوگ ۷۵۹ با ۶ محصول واقعی) و
  صفحه محبوبیت را شلوغ می‌کند؛ رفتار فاز ۳ است، در E دست نخورد — برای
  اثبات استعلامی در آرشیو از فیلتر `inquiry=1` استفاده شد.
- ادمین فرود facet طبق پلن فاز ۸ است (`JS-P8-T04`)، نه شکاف فاز ۵.
