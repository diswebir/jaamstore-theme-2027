# بستن فاز ۱ — ایجنت G: e2e/axe/کیبورد/SR + ماتریس SVG + پروب‌ها (2026-12-17)

مبنای رضا 20:47 تهران: تکمیل موارد باز فاز ۱. شاخه muse-edite، HEAD
aea1316 + درخت کامیت‌نشده فاز ۲. بدون کامیت/پوش. F (فونت/تصمیم/G1)
موازی بود؛ این گزارش فقط پارتیشن G است (tests/e2e + اسناد شاهد).

## Chromium

`PLAYWRIGHT_BROWSERS_PATH=~/workspace/.cache/ms-playwright npx playwright
install chromium`: کرومیوم کامل 160.0.8195.19 (chromium-1259، ‏424MB) و
ffmpeg نصب شد؛ دانلود chrome-headless-shell با تایم‌اوت 30s شکست خورد.
اجرا با کانال `chromium` (همان باینری کامل، headless) از کانفیگ موقت
`/tmp/jaam-pw-closure.config.mjs` (testDir/outputDir مطلق + channel) انجام
شد؛ کانفیگ مخزن دست نخورد. CI باید `npx playwright install --with-deps
chromium` را اجرا کند و همان `test:e2e:gate` را بدون کانال خاص بدود؛
اگر headless-shell در CI هم نیاید، channel:'chromium' معادل اثبات‌شده است.

## پروتکل WP زنده

مارکر `/tmp/jaam-live-owner` اتمیک (`closure-G 2026-12-17T17:42:03Z`،
بدون مارکر کهنه)، بکاپ DB پیش از جهش: `jaam-closure-g-backup.sql`
525027 بایت / 65 جدول، سیم‌لینک قالب+core کلون و فعال‌سازی
(jaamstore + jaamstore-core + woocommerce)، خانه 200. پایان: DB از همان
بکاپ بازگردانده شد، سیم‌لینک قالب به `~/workspace/jaamstore-theme`
برگشت، سیم‌لینک core حذف، آپلودهای closure-g پاک، سرور restart، خانه
200، فقط woocommerce فعال، مارکر حذف. رمز ادمین فقط از `.env` خوانده شد.

## e2e واقعی (66 تست / 5 فایل، env زنده JAAM_E2E_*)

اجرای نهایی: **63 پاس، 2 شکست، 1 اجرا‌نشده** (allowlist سریال axe پس از
شکست موبایل؛ جداگانه اجرا و پاس شد) = عملاً 64/66 سبز، 2 قرمز واقعی.
پوشش: axe روی فیکسچر UI و قالب‌های index/woo-classic/archive-product/
single-product در دسکتاپ+موبایل (serious/critical=0)، کیبورد مودال/گالری/
Toast (live region = شاهد SR-oriented؛ صفحه‌خوان واقعی اجرا نشد و ادعا
نمی‌شود)، boundary bridge روی مسیرهای زنده، 44px، پنل+متاباکس زنده فاز ۲،
کارت قیمت 390/364/320 و مرز 782/783، axe ویرایشگر قیمت.

شکست‌های اجرای اول و تعیین تکلیف:

1. axe `document-title` روی index.php — نقص هارنس: ThemeSetup
   ‏`title-tag` دارد و wp_head واقعی title می‌دهد؛ stub هارنس نمی‌داد.
   اصلاح در `tests/e2e/fixture-harness.mjs`.
2. فیکسچر PriceEditor fatal (`Panel`/`CoreOptions` require نشده بود) —
   اصلاح در `tests/e2e/phase2-admin.spec.mjs`.
3. thead جدول قیمت `display:none` نیست — قرارداد fix-r4 عمداً
   visually-hidden (absolute/1px/clip) برای AT است؛ spec کهنه به همان
   قرارداد به‌روز شد (فیکسچر + زنده).
4. **قرمز واقعی (یافته، اصلاح نشد — باندل/CSS پارتیشن F):** WCAG 1.4.12
   موبایل: متن `A.crumbs-item` ×2 و یک `SPAN` زیر فاصله‌گذاری تحمیلی
   بریده می‌شود (`.crumbs a,.crumbs-item{overflow:hidden}` در globals.css).
   شدت: متوسط (دسترس‌پذیری). اصلاح پیشنهادی: حذف overflow:hidden از
   crumbs-item یا اجازه wrap در فاصله تحمیلی + بازسازی باندل.
5. **قرمز واقعی (یافته):** Tab تا انتهای صفحه موبایل: لینک انتهایی زیر
   نوار sticky-buy می‌ماند. ریشه: `body{padding-bottom:var(--nav-height)}`
   (66px) ولی پشته نوارها 168px است و هماهنگ‌کننده
   `--scroll-pad-bottom` را ست می‌کند؛ scroll-padding فضای اسکرول
   نمی‌سازد. شدت: متوسط (T42). اصلاح پیشنهادی یک‌خطی:
   `padding-bottom: var(--scroll-pad-bottom)` در globals.css ‏≤959px +
   بازسازی باندل + همین تست رگرسیون آماده است.

اسکرین‌شات‌ها: `closure-evidence/` — admin-panel-1440/390، home-1440/390،
shop-1440/390/959/960 (8 فایل). ماتریس بصری 567 سلولی کامل اجرا نشد؛
boundary bridge + این نمونه‌ها شاهد جزئی‌اند و بسته ادعا نمی‌شود.
TinyMCE بصری (T07)، تزریق متن بلند T24 و Tab لاگین admin-bar (T26)
همچنان بازند.

## ماتریس SVG زنده (3 مسیر × 2 نقش)

نقش‌ها: مدیر (reza) و فروشنده (`jaam_shop_manager`، کاربر موقت
closure_seller؛ با بازگردانی DB حذف شد). پیوست SVG ساختگی id=41.

| مسیر | مدیر | فروشنده |
|---|---|---|
| آپلود رسانه (`wp_handle_upload`) | مسدود + پیام فارسی کاتالوگ | مسدود + همان پیام |
| متا/بندانگشتی (`_thumbnail_id` محصول) | مسدود، مقدار قبلی 34 ماند | مسدود، 34 ماند |
| آپشن/لوگو مستقیم (`site_icon` + `custom_logo` theme_mod) | هر دو مسدود | هر دو مسدود |
| فیلد لوگوی پنل، SVG معتبر (`handle_logo_upload`) | پذیرفته ok=true | پذیرفته ok=true |
| فیلد لوگوی پنل، SVG مخرب (script/onload) | رد `element_forbidden:script` + پیام فارسی | همان رد |

هر 6 سلول اصلی + 4 سلول فیلد لوگو مطابق طراحی. T32 از این جهت بسته است؛
لبه‌های S5 ردیف 17 G1 همچنان بازند.

## پروب‌ها T19/T20/T23/T24 (فاز ۰)

تعریف دفتر: T19 برگه سیستمی/permalink نصب تازه، T20 alias تک‌پرش 301،
T23 degrade برگه سیستمی گمشده، T24 نبود زنجیره alias. (یادداشت: اشاره
تسک به «حجم قیمت روزانه از داده واقعی فروشگاه» در دفتر فاز ۱ تعریف T24
نیست؛ هیچ عدد فروشنده‌ای ساخته نشد.)

- **T19 (شاهد مکانیزم، نه نصب تازه):** روی DB تبدیل‌شده، سبد/تسویه/حساب
  ترش+از انتساب خارج و ابزار `SystemTools::runSystemPages` اجرا شد:
  هر سه با شورت‌کد کلاسیک و صفر بلوک ساخته شدند. نقص واقعی پیدا و اصلاح
  شد: اسلاگ حساب `myaccount` ساخته می‌شد و `/my-account/` ‏404 بود؛
  کلید وو از اسلاگ عمومی جدا شد (`my-account`) + رگرسیون در
  `FixRound2ETest` (1 تست/10 assertion سبز) و بازپروب زنده:
  `/my-account/` ‏200. permalink و برگه فروشگاه دست نخورد. نصب واقعاً
  تازه (DB خالی) اجرا نشد؛ بستن کامل T19 به آن یا امضای G1 نیاز دارد.
- **T20/T24 (باز، صادقانه):** مدیر alias/redirect هنوز پیاده نشده
  (فقط cap ‏`jaam_manage_redirects` هست). درخواست alias قدیمی
  `/old-alias-probe/` ‏404 با صفر redirect؛ زنجیره‌ای برای سنجش نیست.
  این دو پروب تا فاز redirect بسته نمی‌شوند و T02/T03 همچنان مشروط‌اند.
- **T23 (شاهد):** برگه سبد حذف دائمی و آپشن آویزان ماند: `/cart/` ‏404
  خوانای قالب (7465 بایت، عنوان «برگه پیدا نشد»)، صفر redirect/حلقه،
  بدون fatal؛ `/shop/` ‏200. degrade خواناست ولی پیام اختصاصی «برگه
  سیستمی گمشده» ندارد — همان مانده ردیف 17(الف) G1.

## فایل‌های تغییریافته G

- `tests/e2e/fixture-harness.mjs`، `tests/e2e/phase2-admin.spec.mjs`
- `wp-content/plugins/jaamstore-core/src/Support/SystemTools.php` (اسلاگ)
- `tests/php/FixRound2ETest.php` (رگرسیون اسلاگ)
- این گزارش + `closure-evidence/` (8 اسکرین‌شات) + ردیف‌های دفتر/G1/BUILD-STATE

Checker: بازسازی خروجی ذخیره‌شده با ارکستراتور/نهایی است (موازی F بود).
خط‌های تازه‌ای که ممکن است به allowlist بودجه بخورند: اعداد این گزارش
(63/66، 525027، 168px و مانند آن) و کامنت‌های closure G در سه فایل کد/تست.
