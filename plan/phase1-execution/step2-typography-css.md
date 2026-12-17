# فاز ۱ گام ۲ — تایپوگرافی/توکن/CSS (Builder B) — شواهد تسک‌به‌تسک

> مبنا: `plan/01-…/02-typography-tokens-and-css-pipeline.md` کامل، بودجه فقط README §۷،
> تخصیص‌ها `plan/00/css-inventory.md` ‏(320/640/1024/1792=3776). بدون WP زنده (مالک نشانگر زنده A است)؛
> تست‌ها واحد/استاتیک. بدون کامیت/پوش. انتقال با اسکریپت بازتولیدپذیر
> `plan/phase1-execution/step2-transfer.py` از `refrence/` (دست‌نخورده).

## خروجی‌ها
- `wp-content/themes/jaamstore/assets/css/`: ‏`fonts.css`، `tokens.css`، `reset.css`،
  `globals.css`، `navigation.css`، `storefront.css`، `shop.css`، `compare.css`،
  `content.css`، `orders.css`، `admin-panel.css`، `editor-style.css`
- `assets/fonts/vazirmatn/README` (رکورد فونت + مانع)، `assets/images/store/` ‏(22 اصل + 4 مشتق studio)،
  `assets/images/fallbacks/` ‏(30 مشتق)
- `inc/Setup/Enqueue.php`: کلاس را Builder A ساخته بود (dequeue بلوکی + favicon)؛ دست‌نخورده ماند و
  ماتریس مسیر/ادمین/preload/defer گام ۲ به همان کلاس اضافه شد (پلن همین کلاس را مشخص می‌کند، نه Assets.php).
- تست: `tests/js/step2-css.test.mjs` — **21/21 سبز** (`npx vitest run tests/js/step2-css.test.mjs`).
  مسیر `tests/a11y/` پلن با include فعلی vitest ‏(`tests/js/**`) خوانده نمی‌شود؛ تست آنجاست تا واقعاً اجرا شود.
- `functions.php`/`style.css` (A) و `inc/UI`/template-parts ‏(C) دست نخورده‌اند.

## تسک‌به‌تسک
| تسک | وضعیت | شاهد |
|---|---|---|
| JS-P1-T15 فونت واحد | ⚠️ جزئی/مانع | یک `@font-face` در `fonts.css`: Variable، `400 900`، swap، unicode-range قفل‌شده §۳ عیناً؛ وزن 950→900 در همه ماژول‌ها (grep=0)؛ preload فرانت فقط با وجود فایل. **فایل woff2 موجود نیست** (زیر). |
| JS-P1-T41 اسپایک فونت | 🔴 مانع، G1 قرمز | شاهد قابل انتقال: 94 اعلام وزن (93 عددی+inherit)، 34 میانی (450:1، 550:4، 650:12، 750:11، 850:6)؛ `@fontsource/vazirmatn` ‏^5.3.1 در `refrence/package.json`، lockfile نسخه 5.3.1 مجوز OFL-1.1، شش وزن استاتیک در layout. جست‌وجوی محلی 2026-12-17: **صفر فایل فونت** در `refrence/`+`wp-content/`+`assets-src/`، بدون `refrence/node_modules`، بدون `@fontsource` در node_modules ریشه. پس حجم واقعی Variable، محور fvar و cmap **سنجیده نشده** و عددی ساخته نشد؛ سقف موقت README §۷ موقت می‌ماند و طبق §۳/§۳.۱ **G1 قرمز** تا فایل OFL برسد و اسپایک (diff دو رندر + حجم + CLS + subset تک‌فایل + assert گلیف) اجرا شود. جزئیات: `assets/fonts/vazirmatn/README`. |
| JS-P1-T16 tokens.css | ✅ با یک تخلف تخصیص | رنگ‌های هسته عین رفرنس + `--focus/--gold-text: #8a6400` + انتخاب متن؛ هر 256 رنگ دیگر قابل انتقال توکن `--c-<hex>` شد تا هیچ هگز هاردکدی در ماژول‌ها نماند (تست). فاصله 4..32، شعاع/gap/wrap، حرکت/easing کانن §۴.۴ (نگاشت مدت‌ها طبق جدول؛ 1000ms لودر `--motion-loader`، `--motion-none` (اصلاح دور ۱: مقدار کانن `0.01ms` شد، نه `0ms`؛ گزارش اولیه «صفر» را اشتباه گفته بود))، جدول یگانه z §۴.۵ بدون alias ممنوع، `--scroll-pad-top/bottom`. **تخصیص توکن 640 رد شد: gzip واقعی 2507** چون نمونه تخصیص فقط بلوک 16متغیره رفرنس بود و توکن‌سازی کامل 256 رنگ در آن نبود؛ سقف مسیرها همه پاس‌اند (پایین). کوچک‌کردن یعنی نام‌های ترتیبی ناخوانا یا ADR؛ تصمیم با ارکستراتور/مالک است، بی‌صدا شل نشد. |
| JS-P1-T17 گیت a11y | ⚠️ استاتیک سبز، axe باز | کنتراست از توکن‌ها بازمحاسبه و تست شد: فوکوس ≥3:1 روی هر 6 پس‌زمینه مجاز؛ متن‌های اصلی ≥4.5:1؛ `color: var(--gray)` ‏6 مورد → `--secondary`؛ placeholder ‏`#828793` → `--secondary`؛ فوکوس 3px/offset 3px؛ هدف لمسی 44px برای دکمه/آیکون‌دکمه/نوار پایین/دراور/صفحه‌بندی/چک‌باکس+برچسب و اصلاح 5 کنترل زیر 44 رفرنس (search-submit، category-trigger، tray)؛ reduced-motion کامل؛ scroll-padding. شواهد رنگ‌های متنی: `step2-color-contrast.md` ‏(96 توکن متنی؛ 5 توکن زیر 4.5 روی سفید و ink هر دو: `--c-737882`، `--c-747985`، `--c-797e88`، `--c-97730a`، `--c-e04458` — جفت واقعی‌شان در گیت بصری/a11y باید بررسی شود، تأیید خاموش نشده). **axe و فاصله‌گذاری متن تحمیلی و Toast روی فوکوس نیازمند رندر زنده‌اند (A/C) و اینجا ادعا نمی‌شوند.** |
| JS-P1-T18 reset.css | ✅ | معادل Preflight بدون Tailwind؛ gzip ‏911 ≤ تخصیص 1792. |
| JS-P1-T19 globals+navigation | ✅ | انتقال وفادار؛ بخش دموی ناوبری (download-bar/footer-download) با پارسر ساختاری حذف شد ولی `.footer-head-actions` واقعی ماند؛ grep دمو/telegram=0. شمار براکت: globals ‏161−root+کارت+a11y، navigation ‏286→252. |
| JS-P1-T20 ماژول‌های مسیر | ✅ | storefront/shop/compare/content/orders منتقل؛ کارت محصول (`.product-card/.card-*/.money`) از storefront به globals منتقل شد تا مسیر فروشگاه storefront نکشد (§۶.۲)؛ بخش کارت gzip ‏1010 ≤ تخصیص 1024. |
| JS-P1-T21 نقاط شکست | ✅ استاتیک | هر 27 عرض کانن در ماژول‌ها حاضر (تست)؛ `max-width:960px` ‏=0، مرز 959/960 هر دو حاضر. پل مرزی §۵.۲ عملکردی نیازمند رندر زنده است (باز). |
| JS-P1-T22 Enqueue ماتریس | ✅ استاتیک | `cssModulesForRoute`: پایه fonts+tokens+reset+globals+navigation + حداکثر یک ماژول صفحه؛ shop هرگز storefront؛ تشخیص مسیر با `is_front_page/is_shop/is_product*/is_cart/is_checkout/is_account_page` + قالب برگه‌ها + فیلتر `jaamstore_css_route`؛ نسخه filemtime؛ JS با defer (فقط فایل موجود)؛ ادمین fonts+tokens+admin-panel فقط صفحات خود قالب (`jaamstore_is_own_admin_screen`)؛ preload فونت فرانت با گارد وجود فایل. `php -l` سبز (PHP ‏8.4.23 تستی). بررسی سورس/شبکه 7 مسیر روی WP زنده با A است. |
| JS-P1-T23 بودجه خودکار | ✅ | تست gzip مسیرها در vitest با سقف‌های README §۷ (خوانش 1024). اندازه واقعی پایین. |
| JS-P1-T24 line-clamp | ✅ استاتیک | کارت 2 (globals)، نمای لیستی 4 (shop)، مقایسه 2، خلاصه مقاله 2 و عنوان موبایل 3 (content)، مگامنو 2 (navigation) — تست. تزریق متن بلند روی رندر زنده باز است. |
| JS-P1-T25 حرکت/فوکوس | ⚠️ استاتیک | reduced-motion ‏(0.01ms، اسکرول خودکار خاموش)، فوکوس 3px، scroll-padding، هدف 44. مکث هیرو/timings.js و fallback ‏transitionend و جابه‌جایی Toast مالک JS ‏(C/گام ۳) است؛ اینجا فقط توکن‌های حرکت و CSS. |
| JS-P1-T26 admin-bar | ⚠️ استاتیک | `body.admin-bar .mega-shade` با 32px/46px (≤782px)؛ dialog top-layer استثنای نام‌دار §۴.۵ و جابه‌جا نمی‌شود. تست لاگین زنده با A. |
| JS-P1-T27 گرافیک UI | ✅ | 22 اصل استودیویی کپی + sha256 برابر مانیفست (تست)؛ سازنده مشتق رسمی اجرا شد: 34 مشتق (30 fallback + 4 studio) همه q82 زیر سقف LCP ‏README §۷، بزرگ‌ترین مشتق 28174 (`step2-derivatives.txt`)؛ هیچ اصل `served_original:false` داخل قالب نیست (تست). قرارداد تحویل §۸ ‏(srcset/sizes/fetchpriority/ابعاد رزروشده) در مارکاپ C اعمال می‌شود؛ CSS ابعاد ذاتی را بزرگ نمی‌کند. |
| JS-P1-T28 CLS/LCP | 🔴 باز | بدون فونت و بدون WP زنده قابل اندازه‌گیری نیست؛ عددی ادعا نمی‌شود. پس از T41 + نشانگر A. |

> یکپارچه‌سازی فاز ۱: جدول زیر اندازه پیش از CSS اجزای پایه است؛ اندازه تحویلی نهایی و تخصیص توکن ADR-026 در `plan/00/css-inventory.md` و `integration.md` است.

## اندازه gzip واقعی (سطح 9، الحاق باندل مسیر) در برابر سقف README §۷
| مسیر | gzip بایت | سقف | حاشیه |
|---|---:|---:|---:|
| خانه (پایه+storefront) | 16848 | 19456 | 2608 |
| فروشگاه/تک‌محصول (پایه+shop) | 15592 | 17408 | 1816 |
| مقایسه | 13665 | 15360 | 1695 |
| مجله/مقاله/خدمات/404 | 14130 | 15360 | 1230 |
| سبد/تسویه/حساب | 13781 | 15360 | 1579 |
| پنل کلاسیک (fonts+tokens+admin-panel) | 3446 | 10240 | 6794 |

ماژول‌ها (بایت/gzip): fonts ‏448/303 ‏(تخصیص 320 ✅)، tokens ‏7864/2507 ‏(تخصیص 640 ❌ بالا)،
reset ‏2061/911 ‏(1792 ✅)، globals ‏17765/4525، navigation ‏22852/5103، storefront ‏27920/5832،
shop ‏22123/4599، compare ‏10338/2518، content ‏13628/2963، orders ‏11055/2573،
admin-panel ‏1823/747، editor-style ‏670/367. جمع تخصیص افزوده‌ها 3776 با توکن‌سازی کامل رد می‌شود
(303+2507+1010+911=4731) ولی هر سقف مسیر README §۷ با حاشیه پاس است؛ حکم بودجه سقف مسیر است.

## نیازهای یکپارچه‌سازی (wiring)
1. **A**: ‏`Bootstrap` باید `Enqueue::register()` را صدا بزند (اگر هنوز نزده) و `add_editor_style('assets/css/editor-style.css')` در ThemeSetup؛ نشانگر زنده: بررسی 7 مسیر ماتریس + admin-bar لاگین + axe ‏(T17/T21/T22/T26).
2. **C**: مارکاپ با همان کلاس‌های رفرنس؛ مگامنو داخل هدر است و هدر `--z-header` ‏(80) زیر scrim ‏(90) است — پنل مگامنو `--z-megamenu` ‏(100) فقط وقتی بالای پرده می‌نشیند که کانتینرش بیرون stacking-context هدر باشد یا هدر هنگام بازبودن مگامنو بالا بیاید؛ قرارداد top-layer ‏§۴.۵.۱ ‏(dialog/popover Toast/گالری) و هم‌نشینی نوارها §۴.۵.۲ با متغیرهای `--jaam-*-h` در JS/مارکاپ C؛ ‏`timings.js` و مکث هیرو و fallback گذار و جابه‌جایی Toast ‏(T25)؛ ‏srcset/sizes/fetchpriority تصاویر §۸.
3. **مالک/ارکستراتور**: آوردن فایل Variable OFL ‏(T41، شرط G1) و تصمیم تخصیص توکن (ADR یا پذیرش با سقف مسیر سبز).
