# سازنده C فاز ۴ — گام ۳: ناوبری موبایل + فوتر (JS-P4-T23..T30، سمت پوسته T31)

HEAD شروع: `78ae11f` — کامیت نشده (دستور). فقط سند `04/03` خوانده شد؛ `refrence/` دست‌نخورده.

## فایل‌ها
- جدید: `inc/Navigation/ShellNav.php` (مونتاژ داده؛ قالب‌ها فقط نمایش)،
  `template-parts/navigation/mobile-drawer.php`، `template-parts/navigation/mobile-bottom.php`،
  `footer.php`، `assets/js/navigation.js`،
  `tests/php/Phase4ShellNavTest.php`، `tests/js/phase4-shell-nav.test.mjs`
- ویرایش کوچک: `assets/css/tokens.css` (+۴ توکن `--jaam-safe-*`)،
  `assets/css/navigation.css` (مصرف توکن safe + append قواعد T26/T28)،
  `assets/css/globals.css` (۱ خط: `--nav-height` با توکن)،
  `assets/js/main.js` (+import/init ناوبری)

## پیاده‌سازی
- دراور: `<dialog class="modal phone-drawer">` + `aria-labelledby`؛ باز/بسته/فوکوس/قفل اسکرول از
  `ui/modal.js` (`data-modal-open="jaam-mobile-drawer"` — همبرگری هدر A باید همین را بزند).
  میانبرها: منوی کلاسیک `mobile_shortcuts` ← ریپیتر پنل ← پیش‌فرض کانونی (فروشگاه/دسته‌ها/لیست قیمت/مقایسه).
  گروه‌ها: DTO گام ۲ از فیلتر `jaamstore_megamenu_groups` (شکل در docblock ShellNav)؛ تا وصل‌شدن B،
  ردیف‌های پنل `megamenu_groups` (ستون دستی + view_all_url) — کوئری دسته در قالب نیست.
  آکاردئون تک‌باز + `aria-expanded/controls`، «همه محصولات این دسته»، «بدون محصول»،
  خدمات مشتریان از `footer_service`، دکمه تماس `consult_mobile` (tel لاتین/نمایش فارسی).
- نوار پایین: ۵ تب کانونی (`jaam_page_url()` اگر هسته بدهد، وگرنه Woo permalink/اسلاگ زنده/PAIRS هسته)،
  `aria-current` فقط تطابق دقیق کانونی (محصول/فروشگاه هیچ تبی؛ زیرصفحه حساب = حساب)،
  بج فارسی فقط >۰ + `aria-label` متنی، بج زنده با رویداد `jaam:badge {key,count}`،
  `data-jaam-bar="nav"` برای bars coordinator، مخفی هنگام کیبورد مجازی (visualViewport).
  بج سبد از Woo cart؛ مقایسه از فیلتر `jaamstore_compare_count` (فاز ۶).
- فوتر: ۴ ستون از پنل تب ۱/۲ + منوهای `footer_quick`/`footer_service` با fallback کانونی؛
  ستون خالی رندر نمی‌شود (`data-cols`)؛ لوگو/برند پنل (fallback نشان قالب+نام سایت)؛
  `tel:`/`mailto:` واقعی با نمایش فارسی؛ شبکه‌های اجتماعی تب ۲؛ کپی‌رایت پنل با `{year}` خودکار؛
  بازگشت‌به‌بالا طبق `back_to_top_enabled` + reduced-motion آنی. المان دانلود دمو نیست.
- safe-area/z: توکن‌های `--jaam-safe-*` در tokens.css؛ هیچ `env(safe-area…)` پراکنده در
  navigation/globals نماند؛ هیچ z عددی خام اضافه نشد؛ dialog باز top-layer بدون z.
- alias (T31 سمت پوسته): لینک منو/پنلِ اشاره‌کننده به alias در خروجی به کانونی بازنویسی می‌شود
  (`ShellNav::canonicalize` با نقشه `AliasRedirects::PAIRS`؛ خارجی/کوئری حفظ).

## قرارداد یکپارچه‌سازی (ارکستراتور)
1. `footer.php` فقط fragment است (فوتر+دراور+نوار پایین)؛ `wp_footer()`/بستن body ندارد —
   قالب‌ها `get_footer()` را درست قبل از `wp_footer()` صدا بزنند (الان هیچ قالبی صدا نمی‌زند).
2. `viewport-fit=cover` هنوز در هیچ قالبی نیست — مالک هدر (A)؛ بدون آن safe-area صفر است.
3. باندل CSS باید بازسازی شود (`npm run build:css`) تا توکن‌ها/قواعد جدید وارد bundle شوند.
4. `footer.php` ریشه قالب در denominator پوشش نیست و در فهرست ۱۱ shell هم نیست —
   تست denominator (fix-round4-b) و phpunit.xml هنگام ادغام باید تعیین‌تکلیف شود.
5. B: DTO را از فیلتر `jaamstore_megamenu_groups` بدهد (شکل دقیق در docblock ShellNav)؛
   A: همبرگری با `data-modal-open="jaam-mobile-drawer"` + `data-drawer-opener` برای همگام aria.

## تست (هدفمند اول: قرمز → سبز)
- `php vendor/bin/phpunit tests/php/Phase4ShellNavTest.php` → OK (11 tests, 64 assertions)
  (PHP از wordpress-test runtime؛ اجرای کل سوئیت فعلاً به‌خاطر تست B موازی با src ناتمام می‌شکند)
- `npx vitest run tests/js/phase4-shell-nav.test.mjs` → 3 passed
- `php -l` فایل‌های C سالم؛ grep: z خام/env پراکنده/دانلود دمو در فایل‌های C = صفر.
- نشده: تست زنده WP/شبیه‌ساز ناچ/axe/ماتریس بصری (T32) — بعد از سیم‌کشی قالب‌ها و ادغام A/B.
