# فاز ۴ — سازنده A: هدر + جستجوی زنده AJAX (04/01، T01–T11)

HEAD مبنا: 78ae11f. کامیت نشده (دستور ارکستراتور).

## فایل‌های من (جدا از مگامنو/موبایل)
- `wp-content/themes/jaamstore/header.php` — مستهد: همبرگری (`data-modal-open="jaam-mobile-drawer"`، aria-expanded/controls)، برند، جستجو، اکشن‌ها؛ هوک `jaamstore_header_after_masthead` برای ردیف مگامنوی B. بدون نوار دموی رفرنس.
- `template-parts/navigation/brand.php` — لوگو/نام از پنل تب۱ (`logo_image`/`brand_name`)، fallback نشان الماس + نام سایت؛ ابعاد ثابت (Icons::brand).
- `template-parts/navigation/header-actions.php` — حساب/علاقه‌مندی/سبد، بج فارسی فقط >۰، aria-label متنی، `data-jaam-badge`؛ URL کانونی: `jaam_page_url()` اگر باشد وگرنه `ShellNav::pageUrl()`؛ شمار سبد از Woo، علاقه‌مندی فیلتر `jaamstore_wishlist_count` (فاز۶).
- `template-parts/navigation/search-bar.php` — مارکاپ دقیق §۳.۲؛ فرم بدون JS: GET فروشگاه با `s` (هرگز `q`)؛ کپسول‌های تب۳ لینک عادی؛ placeholder تب۳؛ REST از `rest_url('jaamstore/v1/catalog')`.
- `assets/js/header-search.js` — ماژول جدا (navigation.js مال موبایل C بود): کامبوباکس activedescendant، کیبورد کامل جدول §۳.۳ (چرخشی/Home/End/Enter/Escape دولایه/Tab خطا-خالی-۴۲۹/Space کپسول)، `/` با گارد، debounce تزریقی از timings.js (`HEADER_SEARCH_DEBOUNCE_MS`)، Abort+sequence، `context=search&limit=5&q=` از نویسهٔ ۲، سقف ۳ دسته/۵ محصول/همه‌نتایج، رندر فقط textContent، استعلامی بدون نشت عدد، حالت‌های loading/error/429(Retry-After)/empty/degraded، اعلام role=status.
- `assets/css/navigation.css` — بخش مجزای انتهایی: sticky، پنل `--z-search` (فقط توکن فاز۱)، گزینه‌ها ≥44px، ellipsis، موبایل تمام‌عرض؛ باندل‌ها بازسازی و check سبز.
- سیم‌کشی مشترک (حداقلی): `main.js` ایمپورت+init؛ `Enqueue.php` افزودن header-search.js و navigation.js به MODULE_PRELOAD.
- تست‌ها: `tests/js/phase4-header-search.test.mjs`، `tests/php/Phase4HeaderSearchTest.php`.

## اعداد
- JS: 16/16 پاس. PHP: 4 تست / 29 assertion پاس. php -l ×4 سبز. check:architecture سبز. css bundles: 18 فایل، بدون drift.
- header-search.js gzip ≈ 5281 بایت.

## باز / برای یکپارچه‌سازی
- بودجهٔ JS گراف (fix-round1-b): 18116 > سقف 17408 (پیش از فشرده‌سازی کامنت؛ حالا کمتر ولی هنوز بالای سقف) — پوستهٔ فاز۴ (جستجو+موبایل+مگامنوی در راه) سقف README §7 را رد می‌کند؛ بازمبنایی سقف/ADR کار گیت یکپارچه‌سازی است، سقف را خودسرانه بالا نبردم. تست modulepreload با افزودن navigation.js همگام شد.
- `jaam_page_url()` در core هنوز نیست؛ fallback ShellNav فعال است.
- T12 (axe/اسکرین‌ریدر/ماتریس بصری V-A06/V-A07/V-D06..V-M05) و پروب زندهٔ هدر روی WP واقعی: انجام نشده (محیط تست به قالب دیگری لینک است) — گیت فاز.
- aria-expanded همبرگری را modal.js همگام می‌کند؛ دراور مال C.
