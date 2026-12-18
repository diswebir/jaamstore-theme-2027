# فاز ۴ — یکپارچه‌ساز E (HEAD 78ae11f + A/B/C، بدون کامیت، refrence دست‌نخورده)

## سیم‌کشی انجام‌شده
- `header.php`: مگامنوی دسکتاپ مستقیم زیر masthead (`desktop-megamenu` با `nav_links` از منوی کلاسیک `desktop_bar` via `ShellNav::desktopNavLinks()`، مشاوره `consult_mobile` پنل، مقایسه با `ShellNav::pageUrl('compare')`+فیلتر شمار، DTO از MegaMenuCache داخل part)؛ همبرگری `data-modal-open="jaam-mobile-drawer" data-drawer-opener`؛ `viewport-fit=cover`.
- هر ۸ قالب فرانت (index/woo-classic/archive/single/۴ قالب خدماتی): سربرگ تکراری حذف، `get_header()` قبل از `#main` و `get_footer()` درست قبل از `wp_footer()` — پوسته فاز۴ (هدر/مگامنو/دراور/فوتر/نوار پایین) حالا واقعاً رندر می‌شود؛ قرارداد skip-link تست‌ها به همین قرارداد جدید به‌روز شد (fix-round1-b/2-a/3-a/4-b + هارنس e2e که header/footer واقعی را رندر می‌کند).
- `main.js`: `initDesktopNavigation` از megamenu.js + `window.jaamUi.desktopNav`؛ Enqueue MODULE_PRELOAD += megamenu.js.
- هم‌نشینی جستجو/مگامنو: header-search هنگام بازشدن `jaam:search-open` می‌فرستد (فقط گذار بسته→باز) و با `jaam:megamenu-open` بسته می‌شود؛ تست JS اضافه شد.
- `jaam_page_url()` در core پیاده شد: `JaamStoreCore\Migration\PageUrl` (وو → page_for_posts → برگه زنده اسلاگ کانونی/alias → home+اسلاگ؛ کلید ناشناخته `''`) + تابع سراسری پیش‌گارد در بوت‌استرپ که در degrade رشته خالی می‌دهد تا fallback مستند `ShellNav::pageUrl()` قالب فعال شود.
- بودجه JS: ADR-032 (`00/08` + یادداشت §7 README) — **سقف‌ها عوض نشدند**؛ مبنای سنجش بایت تحویلی مینیفای بسته انتشار شد (مینیفایر موجود+parse-gate). گراف منبع 20409 gzip (3001 بالای تنگ‌ترین سقف 17408)، تحویلی 13421 (3987 زیر سقف). `npm run build:js` مانیفست `assets/js/js-manifest.json` می‌نویسد و Enqueue شارژ runtime را از همان (با تطابق bytes+sha256 منبع؛ در بسته انتشار فایل مینیفای خودش gzip می‌شود) می‌خواند. تست‌های بودجه fix-round1-b/2-a مبنای تحویلی گرفتند؛ سقف نشست پنل ادمین طبق §7 مبنای منبع ماند.
- denominator پوشش: 189/202 (۱۱→۱۳ پوسته با header/footer) در phpunit.xml + fix-round4-b.
- بیلد: `build:css` (۱۸ باندل، بدون drift)، `build:js`، `sync:version` → `1.0.0+1d373c7d`، check:architecture/version/css سبز.

## اعداد
- هدفمند: PHP فاز۴ ۲۶ تست/۱۸۱ assertion؛ JS فاز۴ ۲۴/۲۴.
- سوئیت کامل PHPUnit: **1041/1041 پاس** (16551 assertion).
- سوئیت کامل Vitest: **560/562** — ۲ شکست فقط growth-cap ازپیش‌موجود HEAD: `StoreApiPriceGuard.php` ‏582 خط = baseline ‏530 ‏+52 (سقف ADR-027 ‏+50)؛ فایل و baseline در درخت A/B/C/E دست‌نخورده‌اند، شکست فاز۳ است نه فاز۴؛ baseline را خودسرانه بالا نبردم.
- پروب زنده سریالی (مارکر `/tmp/jaam-live-owner` اتمیک، بکاپ DB ‏2895557 بایت `jaam-phase4e-backup.sql`، تعویض سیم‌لینک قالب+core و ری‌استارت وب‌سرور برای کش realpath، بازگردانی کامل DB+سیم‌لینک+ری‌استارت، مارکر حذف): **20/20 PASS** — خانه/فروشگاه ۲۰۰، هدر/ردیف مگامنو/کمبوباکس جستجو/همبرگری/دراور/فوتر/نوار پایین/viewport-fit/preloadها در HTML، ۶ محصول، `jaam_page_url` زنده (compare/wishlist/my-account درست، ناشناخته خالی)، REST جستجو ۲۰۰ با نتیجه؛ بعد از بازگردانی خانه ۲۰۰ و ۶ محصول.

## مانده صادقانه
- پنل مگامنو در DB تمیز زنده بخش نداشت (گروه‌های پنل خالی ⇒ DTO خالی ⇒ ردیف بدون دکمه دسته‌بندی/پنل؛ رفتار دینامیک درست) — اثبات زنده مگامنوی پیکربندی‌شده و ماتریس بصری/axe (T12/T32، V-D/V-M) انجام نشده؛ گیت فاز.
- گپ‌های B سر جایشان: toggle «بدون محصول» و دسته مجله در اسکیمای تب۳ نیست؛ قفل transient کش اتمیک کامل نیست.
- growth-cap فاز۳ (بالا) برای گیت/اصلاح جدا.
- کامیت نشده (دستور ارکستراتور)؛ `plan/WATCHDOG-LOG.md` تغییر واچ‌داگ است، مال E نیست.
