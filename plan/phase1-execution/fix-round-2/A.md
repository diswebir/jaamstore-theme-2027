# اصلاح دور ۲ فاز ۱ — عامل A (CSS/UX/perf) — 2026-12-17

مبنا: `audit-round-2/{ux-ui,seo-perf,qa}.md` + سنتز (میانگین ۹٫۴۹).
بدون کامیت/پوش/اجرای زنده. B=امنیت/اجزا و C=PM/اسناد هم‌زمان در
جریان بودند؛ این گزارش فقط سهم A است.

## ۱. جدول 44px واقعاً کامل + تست برنده cascade

همه ردیف‌های نام‌برده UX §۳ اصلاح شدند: چیپ‌ها
(`.category-strip a` ۴۱/۳۷، `.applied-filters button` ۳۶، لینک
پاک‌کردن بی‌حداقل)، صفحه‌بندی واقعی `.pages-links a/span`
۳۹/۳۵ ← ۴۴×۴۴، کنترل ریل/اسلاید (۳۴/۳۵/۳۰/۳۳/۲۶) و نقطه‌ها
(`.slide-dots button` ~۱۶×۲۴ ← ۴۴×۴۴)، آکاردئون/تب
(`.toc-mobile summary` ۲۸، `.filter-group summary` بی‌حداقل،
`.compare-group summary span` موبایل ۴۲، `.sort-choices button`،
`.segmented-tabs a/button`)، برچسب چک‌باکس
(`.filter-sheet .filter-options label` ۴۳ با specificity بالاتر)،
overrideهای `.button` در ماژول‌های بعد (hero در پنج نقطه شکست
۴۱/۳۵/۴۳/۳۶/۳۴، `.amount-inputs .button` ۳۹، `.tray-inner .button`
موبایل ۴۰) و کنترل‌های مستقل (`.quantity button`،
`.code-box button`، `.type-size button`، `.input-search button` ۴۲،
`.mobile-sort select` ۳۷، `.comparison-controls .input-search` ۴۰،
`.mega-rail > a`). برای toc/mobile-sort که فقط قاعده موبایل داشتند
قاعده پایه 44 هم اضافه شد تا در همه عرض‌ها برقرار باشد.

تست تازه `tests/js/fix-round2-a.test.mjs` وجود قاعده را assert
نمی‌کند: CSS هر مسیر را با ترتیب باندل پارس می‌کند، برای هر کنترل
(۴۵ هدف، شامل ردیف‌های دور ۱) برنده cascade را با specificity +
ترتیب + شرط رسانه در ۹ عرض (1440…320) حساب می‌کند و اندازه
محاسبه‌شده `max(min-*, *)` ارتفاع (و عرض در ردیف‌های ۴۴×۴۴) را
≥44 می‌سنجد. همین تست در اولین اجرا دو خلأ واقعی (toc و
mobile-sort در دسکتاپ) را گرفت و اصلاح شدند.

## ۲. حرکت: شش انیمیشن نامعتبر + reduced-motion

هر شش `var(--var(--ease-standard)-out)` در navigation/storefront به
`var(--ease-out)` و `banner-var(--ease-standard)` به `banner-ease`
اصلاح شد (pop/shade/بنر دوباره اجرا می‌شوند). بلوک تکراری
reduced-motion در globals حذف و `animation-iteration-count: 1` در
بلوک یگانه ادغام شد؛ مدت خام `0.01ms` در admin-panel به
`var(--motion-none)` رفت. تست: صفر `var(--var(` در ماژول‌ها و هر
۱۸ باندل، هر `var()` در اعلام `animation` توکن تعریف‌شده است،
`0.01ms` خام فقط در tokens.css.

## ۳. بازپایه‌سازی `url()` باندل + گیت JS

- `scripts/build-css-bundles.mjs`: تابع `rebaseCssUrls` هر `url()`
  نسبی را از پوشه ماژول (`assets/css/`) به پوشه باندل
  (`assets/css/bundles/`) بازپایه می‌کند؛ مطلق/data/پروتکل/فرگمنت
  دست‌نخورده، query/fragment حفظ. فونت حالا
  `../../fonts/vazirmatn/vazirmatn-variable.woff2` است و دقیقاً به
  همان فایلی می‌رسد که `Enqueue::fontPreload()` preload می‌کند؛
  نسخه با‌فونت با رسیدن فایل مالک بدون بازبیلد واقعاً لود می‌شود.
  تست هر `url()` هر ۱۸ باندل را نسبت به محل خودش حل می‌کند
  (موجود یا مسیر برنامه‌ریزی‌شده فونت) و برابری با `FONT_REL` را
  assert می‌کند.
- گیت JS سقف‌ها را از جدول README §۷ می‌خواند (ارقام فارسی پارس
  می‌شوند) و برابری ثابت‌های اسکریپت با جدول حاکم را assert
  می‌کند؛ drift آینده سقف، تست را قرمز می‌کند.
- regex گراف import کامل شد: `import…from`، جانبی
  `import './x'`، پویا `import('./x')` و `export…from`، با حذف
  query. ورودی‌های مسیری از رجیستری `MODULE_ENTRIES` در
  Enqueue.php خوانده می‌شوند (ورودی مشترک main با سخت‌ترین سقف
  فرانت، ورودی نام‌دارِ مسیر با سقف همان مسیر) و هر فایل JS قالب
  باید در گراف یک ورودی یا بودجه پنل باشد — فایل بی‌بودجه قرمز است.
- JS پنل (`tinymce-table.js`، gzip ‏647) با سقف ادمین §۷ سنجیده
  می‌شود.
- importهای main.js نسخه‌دار شدند (`?ver=1.0.0` = Version در
  style.css، تست برابری دارد) و `modulePreload()` همان URLهای
  نسخه‌دار را چاپ می‌کند (کش مشترک import/preload) و فقط وقتی
  ورودی main.js از فیلتر `jaamstore_front_scripts` جان سالم به در
  برده باشد — حذف ورودی یعنی صفر preload.

## ۴. fallback تحویل: bundle-only + ادیتور کامل

فرانت و ادمین bundle-only شدند: نبود باندل یعنی هیچ CSS قالبی
enqueue نمی‌شود (degrade صادقانه: صفحه بی‌استایل ولی کارا +
اکشن `jaamstore_missing_css_bundle` برای مشاهده‌پذیری)، به‌جای
fallback ماژولی که ۷۵۷ تا ۱۹۸۲ بایت بالای سقف هر مسیر بود.
packager انتشار هر ۱۸ باندل را assert می‌کند، پس این حالت فقط در
دیپلوی خراب رخ می‌دهد. `cssModulesForRoute()` به‌عنوان قرارداد
ماتریس ماند، نه fallback تحویل. ادیتور استثناست (سقف مسیری §۷
ندارد): fallback در هر دو حالت فونت کامل است — fonts.css فقط با
حضور فایل فونت (بدون 404)، بعد tokens.css و editor-style.css؛
پیش‌تر با فونت بی‌صدا بی‌فونت و بی‌فونت بی‌استایل بود.

## ۵. لبه‌های اجزا

- اسپک کیبورد Toast به API واقعی اصلاح شد
  (`{ type:'error', action:{ label, onClick } }`) با assert دیده‌شدن
  اکشن و بازگشت فوکوس به opener مشخص؛ تست نوارها Tab واقعی تا
  انتهای صفحه می‌زند (نه `focus()` مصنوعی).
- پل مرزی فراتر از overflow: در حالت هارنس، اعمال باندل تحویلی،
  قرارداد skip-link، `#main[tabindex=-1]`، عرض main، کنترل‌های
  مرئی ≥44px، هم‌پوشانی‌نبودن نوارها و جعبه رزروشده اسکلتون در هر
  دو عرض هر جفت assert می‌شود. هارنس حالا باندل تحویلی را سرو
  می‌کند نه CSS ماژولی (axe/کیبورد روی بایت‌های تحویلی).
- skip-link در `woo-classic.php` هم رندر می‌شود و `#main` در هر دو
  قالب `tabindex="-1"` دارد.
- تری: fallback «اولین دکمه» حذف شد؛ `aria-expanded` فقط روی
  `trayToggle` صریح یا `[data-tray-toggle]` می‌نشیند، وگرنه هیچ‌جا.
- مودال: `transitionend` فرزندها (bubble) و property غیر opacity
  دیگر finish زودرس نمی‌کنند؛ بستن دیالوگ داخلی وقتی دیالوگ دیگری
  باز است فوکوس را داخل دیالوگ بالایی نگه می‌دارد، نه opener پشت
  آن؛ fallback غیر-dialog کل پس‌زمینه (نه فقط skip-link) را inert
  و بعداً دقیقاً همان‌ها را restore می‌کند.
- Toast: متن پیش از present پاک و در raf نشانده می‌شود و relocate
  بعد از نشستن متن دوباره اندازه می‌گیرد؛ اگر `returnFocus`
  حذف/غیرفعال شده باشد فوکوس به `#main` می‌رود، نه body.
- کنتراست: `.button.dark:disabled`/`.button.yellow:disabled` جفت
  کانن secondary/light را می‌گیرند (specificityشان قاعده عمومی را
  می‌برد)؛ `opacity:.66` حالت `aria-busy` حذف شد (متن را به
  2.82:1 می‌رساند) و فقط cursor ماند.
- CLS: اسکلتون جعبه دقیق رزرو می‌کند (`--jaam-skeleton-rows` از
  skeleton.php، ردیف 24px + gap) و `.brand-logo` جعبه ثابت 52×47
  با `aspect-ratio` و object-fit دارد.

## باندل‌ها و gzip (بازبیلد، `check:css-bundles` بدون drift)

| باندل | با فونت | بی‌فونت | سقف §۷ |
|---|---:|---:|---:|
| home | 15181 | 15031 | 19456 |
| shop/search | 14157 | 14005 | 17408 |
| compare | 12310 | 12158 | 15360 |
| content | 12720 | 12570 | 15360 |
| orders | 12439 | 12287 | 15360 |
| base | 10740 | 10589 | 15360 |
| admin | 2808 | 2659 | 10240 |
| editor | 2297 | 2130 | — |

JS فرانت (گراف کامل main): 9544 gzip (سخت‌ترین سقف 17408)؛ پنل
647 (سقف 18432). افزایش CSS نسبت به دور ۲ فقط از حداقل‌های 44 و
جعبه‌های رزرو است و همه مسیرها حاشیه بزرگ دارند.

## تست‌ها

- Vitest کامل: **206/206 سبز در ۸ فایل** (دور ۲: 138؛ تست تازه A:
  ۶۸). تست‌های دور ۱ که قرارداد عوض‌شده را assert می‌کردند
  (fallback ماژولی، گراف import، نام keyframe در گیت حرکت) به
  قرارداد تازه به‌روز شدند، نه حذف.
- `npm run check:css-bundles`: ۱۸ فایل، بدون drift.
  `playwright test --list`: ۳۶ تست در ۳ فایل (اجرا نشد؛ Chromium
  محلی همچنان غایب است — همان وضعیت صادقانه G1).
- PHPUnit فیلترشده (Integration/FixRound1A/UiPrimitives): یک شکست
  در `strip_block_resource_hints` دیده شد که از تغییر هم‌زمان B در
  همان درخت است، نه از فایل‌های A؛ یکپارچه‌سازی نهایی باید آن را
  با تست به‌روز B دوباره بگیرد.

## مانده‌ها (بیرون سهم A)

- فایل Variable وزیرمتن مالک همچنان غایب است؛ مسیر با‌فونت حالا
  از نظر نشانی درست و تست‌شده است ولی T41/T28 و G1 تا رسیدن فایل
  قرمز می‌مانند.
- اجرای واقعی axe/کیبورد/پل مرزی در CI با Chromium پین‌شده و
  صفحه‌خوان دستی همچنان باز است؛ اسپک‌ها اصلاح و فهرست‌پذیرند.
