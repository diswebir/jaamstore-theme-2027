# اصلاح دور ۴ — عامل A (PHP/امنیت/قالب‌ها)

تاریخ: ۲۰۲۶-۱۲-۱۷. مبنا: `audit-round-4/{synthesis,wp-woo,security,architect,merchant}.md`.
دامنه فقط کسرهای دور ۴ در سهم A: PHP + قالب‌های وو + `tests/php`.
کامیت/پوش/اجرای زنده انجام نشد (با یکپارچه‌سازی است).

## نتیجه

PHPUnit کامل سبز: **146 تست، 1648 assertion** (پایه دور ۴: 129/1443؛
۱۷ تست خصمانه تازه در `tests/php/FixRound4ATest.php`). سه سلول دور ۳ که
رفتار قدیمی را قفل کرده بودند با قرارداد تازه هم‌متن شدند (پایین).

## ۱. گارد آپشن روی هوک‌های واقعی (WP-woo #1، S4-1)

در سورس WP 7.2 (`wp-includes/option.php`) راستی‌آزمایی شد:
`pre_add_option` وجود ندارد. `add_option()` به ترتیب
`sanitize_option_{$option}` (از `sanitize_option()`)، اکشن
`add_option` پیش از INSERT، و `add_option_{$option}` و
`added_option` پس از آن را آتش می‌کند؛ `update_option()` هم
`sanitize_option_{$option}` و بعد `pre_update_option_{$option}` و
`pre_update_option` عمومی را.

مکانیزم تازه در `SvgUploadGate::register()`:

- `pre_update_option` عمومی (همه املاها) با نرمال‌سازی نام آپشن
  عین کلید متا (trim + iconv fold + حذف غیر `[a-z0-9_]`):
  `síte_icon`، عرض کامل، NBSP، ترکیب‌یافته و ZWJ همگی `site_icon`
  می‌شوند و `theme_mods_jaamstoré` هم گرفته می‌شود.
- `sanitize_option_{site_icon,site_logo,custom_logo,header_image,header_image_data}`:
  در مسیر add نام دقیق، مقدار مسدود پیش از هر INSERT با مقدار
  ذخیره‌شده فعلی (یا false) جایگزین می‌شود؛ شناسه SVG حتی گذرا
  وارد DB نمی‌شود.
- اکشن عمومی `add_option` (پیش از INSERT، همه املاها از جمله
  لهجه‌دار که هیچ فیلتر نام‌دقیقی نمی‌بیند): افزودن مسدود،
  rollback با اولویت ‎-9999 روی `add_option_{$option}` (نخستین
  هوک پس از INSERT) زمان‌بندی می‌کند؛ ردیف حذف می‌شود
  (`theme_mods_*` بدون ورودی‌های مسدود بازنویسی می‌شود تا بقیه
  مادها بمانند). ذخیره نهایی: هیچ ردیف SVG نمی‌ماند و
  `add_option` مشروع بعدی کار می‌کند.
- `added_option` با اولویت ‎-9999 خط دوم است و
  `option_{site_icon,...}` ردیف SVG ازپیش‌موجود را در خواندن
  پنهان می‌کند. نشانگر pending بین sanitize و add در مسیر
  update پاک می‌شود تا به add نامرتبط بعدی نشت نکند (تست دارد).

تست‌ها توالی واقعی option.php را مدل می‌کنند (مینی-WP در
`FixRound4ATest`)، نه فراخوان مستقیم متد گارد.

## ۲. هویت دیسک fail-closed (S4-2)

`attachment_identity()` برای فایل خوانا فقط با بایت‌ها قضاوت
می‌کند: مجیک رستر (PNG/JPEG/GIF/WebP/AVIF-HEIF/BMP/ICO) یعنی
رستر؛ مجیک gzip یعنی unknown؛ اسکن کل فایل (سقف ۱۶MiB) برای
ریشه `<svg>` در UTF-8/UTF-16LE/BE/UTF-32 یعنی SVG؛ هر چیز دیگر
(HTML دور SVG، متن، کامنت ۵۰۰۰بایتی، ۱۲ کامنت/PI، BOM+پدینگ)
unknown و روی کلید تصویری رد می‌شود. مسیر شناخته‌شده با فایل
گمشده/ناخوانا هم unknown است (دیگر «راستی‌آزمایی با پسوند»
نیست). نام `.svg` یا mime SVG روی هر بایتی SVG است. فقط وقتی
هیچ شواهد فایلی نیست (آفلود بدون مسیر/guid) mime رستر مشخص
پذیرفته می‌شود، مثل قبل.

## ۳. انباشت پاک‌ساز (S4-3)

- مقیاس سایه‌ای: گراف ارجاع use/symbol/pattern/gradient/clip/
  mask/filter با تشخیص چرخه؛ مقیاس مؤثر هر سایت ارجاع =
  مقیاس عنصر ارجاع‌دهنده × بیشینه مقیاس زیر‌درخت مقصد، سقف
  ۱۰۰. `patternTransform`/`gradientTransform` هم در ضریب عنصر
  شمرده می‌شوند.
- فونت نسبی انباشته می‌شود: em/ex/ch/%/larger/smaller در مسیر
  نیاکان ضرب، rem نسبت به ریشه، کلمات اندازه و واحد viewport
  برآورد fail-safe؛ سقف اندازه مؤثر ۲۰۴۸px. stroke/letter-spacing
  با em نسبت به فونت انباشته سنجیده می‌شود. فونت سایه‌ای use هم
  با ارث‌بری از سایت ارجاع بررسی می‌شود.

## ۴. اسلات اسلش معکوس (S4-4)

در `SlotHtml::narrow()` مقدار href/src/action پس از decode
موجودیت، backslash به slash نرمال می‌شود: `https:/\evil.test`،
`https:\\evil.test`، شکل موجودیتی، `https:evil.test` و
`https:///evil.test` همگی src خارجی و حذف می‌شوند؛ src مطلق
فقط شکل canonical `scheme://host` روی میزبان خانه می‌ماند
(userinfo هم سنجیده می‌شود). `\/evil` در href و
`\wp-admin\admin-post.php` در action هم گرفته می‌شوند.

## ۵. provenance نویسه کنترلی (S4-5)

`normalizedPathSegments()` نویسه‌های کنترلی را پیش و پس از
percent-decode حذف می‌کند (همان کاری که esc_url هنگام چاپ
می‌کند) و پارامتر مسیر `;...` سگمنت را جدا می‌کند:
`/wp-includes\t/blocks/`، `%09`، `%00` و `blocks;` همگی
provenance می‌گیرند؛ تودرتوی درگاه همچنان نمی‌گیرد.

## ۶. متای کاربر/کامنت (S4-6)

همان ماتریس کلید تصویری (`_thumbnail_id`، `thumbnail_id`،
`_product_image_gallery`، `avatar_id`، `_avatar_id`) روی
add/update/by_mid هر چهار جدول post/term/user/comment، با
نرمال‌سازی collation و حل کلید ردیف در by_mid.

## ۷. قالب‌های وو (WP-woo #2/#11، معمار #6)

- `woocommerce/archive-product.php` با `@version 8.6.0` و
  `single-product.php` با `@version 1.6.4` (نسخه قالب‌های وو
  نصب‌شده 11.3.2 خوانده شد). هوک‌های استاندارد به ترتیب قالب
  پیش‌فرض وو آتش می‌شوند: `woocommerce_before_main_content`،
  `woocommerce_shop_loop_header` (فقط آرشیو)،
  before/after_shop_loop، `woocommerce_after_main_content`،
  `woocommerce_sidebar`. breadcrumb/عنوان/توضیحات دیگر مستقیم
  صدا زده نمی‌شوند؛ از هوک می‌آیند.
- `WooCompat::remove_default_wrappers()` روی `init/20`
  wrapperهای پیش‌فرض وو (main#main دوم) را برمی‌دارد؛
  breadcrumb و structured data می‌مانند.
- `woo-classic.php` فرزند با `locate_template()` سرو می‌شود.
- **برای B/یکپارچه‌سازی (بسته‌ساز JS است، در سهم A دست نخورد):**
  به `REQUIRED_PACKAGE_ENTRIES` در `scripts/package-theme.mjs`
  اضافه شود: `woocommerce/archive-product.php`،
  `woocommerce/single-product.php`، `sidebar-shop.php`،
  `index.php`، `functions.php`، `style.css`،
  `assets/js/main.js`. اسکریپت مقابله `@version` در CI و افزودن
  دو قالب به فهرست override پلن `01/01:117` هم سهم B/C است.

## ۸. سایدبار، وو خاموش، برچسب‌ها (M1/M2/M3، معمار #7)

- هیچ سند فاز ۴/۵/۷ جایگذاری `jaamstore-widgets` را تعیین
  نکرده است؛ ناحیه حالا پایین محتوای اصلی رندر می‌شود:
  `template-parts/ui/widget-area.php` در index/woo-classic و از
  راه `woocommerce_sidebar` + `sidebar-shop.php` در فروشگاه/
  تک‌محصول. وقتی خالی است هیچ چاپ نمی‌شود. توضیح ادمین جای
  واقعی را می‌گوید.
- سبد/تسویه در خاموشی وو: همان پیام صادقانه degrade با راه
  تماس (`jaamstore_order_contact_text` یا متن تماس عمومی) و
  دکمه بازگشت به صفحه اصلی، نه فروشگاه خاموش.
- `label_fa` بدون حرف فارسی/عربی رد و برچسب نگاشت/عمومی
  فارسی استفاده می‌شود؛ سرویس‌های ناشناخته شمرده می‌شوند
  («۳ سرویس جم استور») نه یکی. ثبت تکراری سرویس در حالت سالم
  هم یک‌بار اجرا می‌شود.

## ۹. هندل، transient بودجه، استخر واحد JS (معمار #3/#4)

- جداکننده سگمنت هندل `-s` شد: `a-/b.js` و `a/-b.js` متمایزند
  و کدگذاری روی الفبای خصمانه سگمنت (داش لبه، نقطه، حروف
  escape، سگمنت خالی) با brute-force در تست یک‌به‌یک اثبات شد.
  هندل‌ها خوانا می‌مانند (`jaamstore-assets-sjs-sui-smodal`).
- transient بودجه فقط هنگام تغییر رکورد نوشته می‌شود، نه هر
  درخواست.
- استخر واحد JS به ازای مسیر: ورودی + گراف import ایستا
  (کامنت‌ها import شمرده نمی‌شوند) + preloadها یک سقف مشترک
  دارند؛ فایل شمرده‌شده دوباره شارژ نمی‌شود. ورودی فیلتر
  بالای سقف اتمیک و با گزارش رد می‌شود؛ ورودی پیش‌فرض با
  گزارش تحویل می‌شود.

## سلول‌های تست دور ۳ که با قرارداد تازه هم‌متن شدند

1. هویت رستر با پسوند فایل ناموجود → مجیک JPEG واقعی
   (S4-2: پسوند به‌تنهایی راستی‌آزمایی نیست).
2. سلول‌های `guard_image_option_add(false,...)` روی هوک مرده
   `pre_add_option` → نبود آن هوک + ثبت هوک‌های واقعی؛ توالی
   کامل در تست دور ۴ است.
3. بودجه JS با شارژ تکراری هر ورودی/preload هم‌فایل → شارژ
   یک‌بار به ازای فایل تحویل‌شده در استخر واحد؛ رد سقف در
   تست دور ۴ با استخر بذرشده اثبات می‌شود (JS فعلی قالب به
   تنهایی به سقف مسیر نمی‌رسد).

مخرج پوشش PHP در `phpunit.xml.dist` هم‌متن شد: ۲۰ از ۲۷ فایل
تولیدی؛ پوسته‌های تازه (`sidebar-shop.php` و دو قالب وو) با
دلیل در فهرست استثنا آمدند.

## سلول‌های زنده برای یکپارچه‌سازی

1. `delete_option('site_icon'); add_option('site_icon', $svg)`
   → ردیف نیست، `get_site_icon_url` خالی؛ بعد
   `add_option('site_icon', $raster)` موفق.
2. `add_option('síte_icon', $svg)` و
   `update_option('síte_icon', $svg)` (با و بدون ردیف قبلی)
   → در درخواست تازه `site_icon` SVG نیست.
3. `add_option('theme_mods_jaamstore', ['custom_logo' => $svg])`
   پس از حذف ردیف → custom_logo در theme_mods نیست؛
   `set_theme_mod('custom_logo', $svg)` همچنان مسدود.
4. پیوست مبدل کامنت‌بلند/UTF-16/gzip پشت نام `.png` با mime
   جعلی روی `_thumbnail_id` محصول و `thumbnail_id` کاربر →
   هر دو رد، بندانگشتی قبلی دست‌نخورده.
5. فروشگاه و تک‌محصول: هر چهار هوک
   before_main_content/shop_loop_header/after_main_content/
   sidebar آتش شوند، دقیقاً یک `main#main` و یک h1، breadcrumb
   و عنوان حاضر، structured data حاضر.
6. ابزارک نسبت‌داده‌شده به `jaamstore-widgets` در خانه،
   فروشگاه، تک‌محصول و سبد دیده شود؛ ناحیه خالی هیچ چاپ نکند.
7. قالب فرزند با `woo-classic.php` خودش: سبد با قالب فرزند
   رندر شود.
8. وو خاموش: سبد و تسویه پیام تماس + بازگشت به صفحه اصلی.
9. اسلات زنده با wp_kses واقعی:
   `<img src="https:/\evil.test/x.png">` بی‌src بیرون بیاید.
10. provenance با src تب‌دار روی هندل ثبت‌شده بلوکی: sweep شود.

## مانده‌های بیرون سهم A

- `REQUIRED_PACKAGE_ENTRIES` و اسکریپت مقابله `@version` در
  CI (B)، فهرست override پلن و سلول‌های کهنه دفتر (C).
- پاک‌سازی transient بودجه پس از رفع علت (معمار #3الف، بخش
  دوم): فقط «نوشتن هنگام تغییر» در مأموریت A بود؛ رکورد کهنه
  تا انقضای یک‌روزه هشدار می‌سازد.
