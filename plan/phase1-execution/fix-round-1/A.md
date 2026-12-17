# فاز ۱ — اصلاح دور ۱ — ایجنت A (WP/core/Enqueue/classic)

تاریخ: 2026-12-17. دامنه: قالب `inc/Setup` + `Bootstrap` + `functions.php`،
گارد core، سیم‌کشی `WooCompat`/قالب‌ها. بدون کامیت/پوش. میانگین دور ۱:
9.12 < 9.5. مبنا: `audit-round-1/{wp-woo,architect,security,merchant}.md`
+ سنتز + BUILD-STATE + پلن `01/01`.

## چه چیزی بسته شد

### ۱. سبد/تسویه کلاسیک روی صفحات بلوکی پیش‌فرض وو (wp-woo −0.18، merchant D2)
- `WooCompat::register()` حالا `template_include` (اولویت ۹۹) ثبت می‌کند:
  روی مسیرهای پویای `is_cart()/is_checkout()` (شامل order-pay/order-received)
  قالب `woo-classic.php` سرو می‌شود که `render_cart()/render_checkout()` را
  صریح صدا می‌زند؛ محتوای برگه (بلوک پیش‌فرض وو یا شورت‌کد) هرگز رندر
  نمی‌شود و هیچ شناسه برگه‌ای هاردکد نیست. قالب فاز ۶ جای این پوسته
  موقت را می‌گیرد، قرارداد `render_*` می‌ماند.
- `Enqueue::strip_block_resource_hints()` روی `wp_resource_hints` (۹۹۹):
  hintهای prefetch/prerender بلوکی وو حذف می‌شوند، از جمله وابستگی‌های
  گسترش‌یافته آن‌ها (`wp-includes/js/dist/*` و `woocommerce/assets/client/*`)؛
  hintهای قالب/غیربلوکی می‌مانند.
- وضعیت خالی `WooCompat` و `index.php` لینک بازگشت دارد (بن‌بست نیست).

### ۲. `should_load_separate_core_block_assets` + sweep (wp-woo −0.12)
- مقدار درست پین WP 7.2: **true** (on-demand؛ false یعنی لود همه assetهای
  بلوک هسته) + `should_load_block_assets_on_demand=true`، هر دو اولویت ۱۰۰.
- sweep حالا **deregister** است نه dequeue-only، برای استایل و اسکریپت،
  با سه لایه تصمیم و بدون جاروی پیشوندی: فهرست صریح
  `DEQUEUE_STYLES/DEQUEUE_SCRIPTS` (هندل‌های پین WP 7.2/Woo 11.3.2) +
  هندل‌های اعلام‌شده رجیستری بلوک (per-block مثل `wp-block-paragraph`) +
  provenance مبدأ (`wp-includes/blocks/`، `css/dist/block-library/`،
  `woocommerce/assets/client/blocks/`). هندل درگاه با پیشوند `wc-blocks-`
  از افزونه خودش زنده می‌ماند؛ `NEVER_DEQUEUE` همیشه برنده است.
- sweep اسکریپت هد هم دارد: `wp_print_scripts:9999` + `wp_print_styles:9999`
  + فوتر ۱۹.

### ۳. ترتیب گارد core (wp-woo −0.10، architect −0.15، security S-7/S-9)
- فایل اصلی core هنگام لود فقط فیلتر هدر، هوک فعال‌سازی و کال‌بک
  `plugins_loaded` ثبت می‌کند. ترتیب گارد داخل کال‌بک: multisite ← نسخه
  PHP/WP ← نبود وو ← ناسازگاری قالب؛ **پیش از** autoloader، هوک اعلام HPOS
  و ثابت `JAAMSTORE_CORE_VERSION`. در هر شکست: هیچ سرویس/اعلام/ثابتی نیست
  و قالب degrade را می‌بیند. نحو PHP 7.4 حفظ شد؛ اعلام HPOS دقیقاً دو مورد
  و فقط در فایل اصلی core ماند (`before_woocommerce_init` روی init:0 است،
  پس ثبت در plugins_loaded به‌موقع است).
- خودغیرفعال‌سازی multisite تبدیل‌شده: بررسی قابلیت
  (`activate_plugins`/`manage_network_plugins`) + دامنه درست
  (`is_plugin_active_for_network`)؛ admin-ajax ناشناس ماشه نمی‌زند.
- autoloader هر دو سمت: اعتبارسنجی نام کلاس PSR-4 + مهار realpath داخل
  `inc/`/`src/`.

### ۴. degrade قالب و ریزهای قرارداد (architect −0.05/−0.10، wp-woo −0.04/−0.05، merchant D4)
- قرارداد نوشته+تست‌شده در `Bootstrap`: سرویس‌های ارائه‌ای همیشه ثبت
  می‌شوند (کاتالوگ پایه)؛ هر سرویس وابسته به core باید از
  `register_core_dependent_service()` بگذرد و در degrade اصلاً صدا زده
  نمی‌شود (`gated_services()`). فرم استعلامی حالت ۱ هم به
  `core_available()` گیت شد.
- `extra_theme_headers`/`extra_plugin_headers` ثبت شدند و خواندن هدر با
  context ‏`theme`/`plugin` انجام می‌شود.
- `languages/` در قالب و core ساخته شد (کاتالوگ ترجمه هنوز نیست؛ رشته‌ها
  فارسی مبدأند).
- برش تصویر مقاله 16:9 شد (`460x260`/`820x461` با crop=true؛ محصول بدون برش).
- آرشیو نویسنده/تاریخ/عمومی مسیر `content` است.
- ویرایش `wp_block` از `post.php?action=edit` هم مسدود است (۴۰۳ فارسی).
- TinyMCE: دکمه+پلاگین جدول (`assets/js/tinymce-table.js`، چون WP 7.2
  پلاگین جدول ندارد) + لیست‌ها در ردیف دوم؛ RTL و ردیف باز حفظ شد.
- پیام Site Editor دیگر وعده پنل فاز ۲ نمی‌دهد.
- دیده‌شدن هشدار degrade یکدست شد: `activate_plugins` /
  `manage_woocommerce` / `jaam_manage_storefront` در قالب و core یکسان.

### ۵. قرارداد Enqueue (architect −0.15، security S-8)
- رجیستری ورودی ماژول `MODULE_ENTRIES` + فیلتر `jaamstore_module_entries`
  اعتبارسنجی‌شده + ورودی صریح `['handle','path','module'=>true,'deps']`
  در فیلتر اسکریپت‌ها؛ `module_tag` فقط هندل‌های رجیستری/ثبت‌شده را
  تگ می‌کند و `type` موجود را جایگزین می‌کند (تکراری نمی‌سازد).
- هندل پیش‌فرض از مسیر کامل ساخته می‌شود (هم‌نامی در دو پوشه تصادم نمی‌دهد)؛
  هندل تکراری حذف می‌شود.
- فیلترهای stylesheet/script/route اعتبارسنجی می‌شوند: مسیر مهارشده داخل
  قالب (بدون `../`/URL)، پسوند درست، هندل معتبر، route فقط از وایت‌لیست
  ماتریس. مسیر favicon و modulepreload هم مهار شدند.
- کار ایجنت B در همین فایل (باندل CSS مسیر، گارد فونت، modulepreload،
  مسیر search) حفظ شد؛ فقط قرارداد هندل/ماژول/حذف سخت شد.

### ۶. شواهد HPOS-off/multisite/منوی ادمین + T09 + T13 (wp-woo −0.08)
- تست‌های واحد تازه: `tests/php/FixRound1ATest.php` (۱۶ تست) شامل قانون
  لینت JS-P1-T09 (قالب: صفر دسترسی سفارش/اعلام/‏`$wpdb`؛ core src: صفر
  کوئری مستقیم جدول سفارش) و سهم خودکارسازی ماتریس JS-P1-T13 (ردیف‌های
  ۱ تا ۹ در سطح واحد) و به‌روزرسانی برش تصویر در `Step1ScaffoldTest`.
- شواهد زنده پایین.

## شواهد

### واحد
- `FixRound1ATest`: **16/16، 260 assertion** OK.
- کل PHPUnit در پایان کار: **93/93، 950 assertion** OK (شامل کار B/C).
- `php -l` هر ۲۳ فایل PHP ‏`wp-content` سبز؛ `node --check tinymce-table.js` سبز.

### زنده (مارکر `/tmp/jaam-live-owner` اتمیک + بکاپ DB + بازگردانی)
بکاپ: `~/workspace/wordpress-test/jaam-fix1-a-backup.sql` (456,294 بایت).
محتوای برگه‌های سبد/تسویه عمداً به بلوک پیش‌فرض وو برگردانده شد
(`<!-- wp:woocommerce/cart /-->` و checkout) تا نصب تمیز شبیه‌سازی شود؛
سبد با محصول قابل‌خرید پر شد.

- پروب CLI: WP 7.2 / Woo 11.3.2، قالب jaamstore،
  `JAAMSTORE_CORE_VERSION=1.0.0`، `core_available=true`،
  `separate_block_assets=true`، ویرایشگر بلوکی post/product/wp_block و
  ابزارک هر چهار false، هر دو هدر سفارشی `>=1.0 <2.0` خوانده شدند،
  ۴ موقعیت فهرست، برش مقاله `crop:true` زنده، FeaturesController:
  HPOS compatible و cart_checkout_blocks incompatible هر دو با نسبت
  `jaamstore-core/jaamstore-core.php`.
- HTTP سبد پر: ۲۰۰، فرم کلاسیک `woocommerce-cart-form` حاضر، `wc-cart-js`
  حاضر، `type="module"` حاضر، باندل `jaamstore-bundle-orders`؛
  `wp-block-woocommerce=0`، `wc-blocks=0`، `wp-block-library=0`،
  `global-styles=0`، **prefetch=0** (پیش از گسترش provenance، ۳۵ hint
  وابستگی `js/dist` بود و با اصلاح صفر شد).
- تسویه حالت ۱ (پیش‌فرض): ۲۰۰، وضعیت خالی صادقانه + لینک بازگشت، صفر
  بلوک/prefetch. تسویه حالت ۲ (فیلتر موقت gateway): ۲۰۰، فرم کلاسیک
  `woocommerce-checkout` + `wc-checkout-js`، صفر بلوک/prefetch.
- order-pay سفارش آزمایشی: ۲۰۰، `order_review` + `wc-checkout-js`، صفر بلوک/prefetch.
- HPOS: `wc hpos compatibility-info` ‏core را سازگار نشان داد؛ sync دو
  سفارش، `wc hpos disable` موفق، وضعیت `HPOS فعال؟: no`؛ ساخت/خواندن
  سفارش در HPOS خاموش موفق (pending) و order-pay/سبد در HPOS خاموش ۲۰۰
  کلاسیک با صفر بلوک.
- منوی ادمین (ورود واقعی HTTP): داشبورد ۲۰۰، `site-editor=0`،
  `wp_block=0`، `wp_template=0`، themes/plugins/nav-menus حاضر.
  (widgets.php در منو نبود چون قالب هنوز سایدبار ثبت نمی‌کند؛ ادعای
  ابزارک کلاسیک فقط در سطح فیلتر است.)
- دسترسی مستقیم: `site-editor.php` و `post.php?action=edit` برای
  `wp_block` هر دو **۴۰۳** با پیام فارسی بدون وعده پنل.
- degrade زنده: core خاموش ← خانه/سبد/ادمین ۲۰۰، سبد کلاسیک ماند، هشدار
  degrade در ادمین دیده شد؛ وو خاموش ← خانه/سبد ۲۰۰ بدون fatal.
- multisite ایزوله (DB جدا `jaam_ms_test`، نصب شبکه واقعی با wp-cli،
  بعد حذف شد): فعال‌سازی شبکه‌ای و فعال‌سازی زیرسایت هر دو با پیام فارسی
  متوقف شدند؛ `active_site=false`، `active_network=false`، آپشن‌های
  `jaam%` صفر. با فعال‌سازی اجباری (شبیه تبدیل پس از فعال‌سازی):
  `core_const=false`، هوک HPOS غایب، autoloader کلاس
  `SvgSanitizer` را لود نمی‌کند؛ `admin_init` ناشناس افزونه را غیرفعال
  نکرد، `admin_init` مدیر آن را غیرفعال کرد.
- بازگردانی: DB از بکاپ برگشت، سیم‌لینک قالب قبلی برگشت، سیم‌لینک core
  حذف شد، خانه پس از بازگردانی **۲۰۰**، مارکر حذف شد، DB چندسایته و
  فایل‌های موقت پاک شدند.

## فایل‌های تغییرکرده (برش A)
- قالب: `functions.php`، `inc/Bootstrap.php`،
  `inc/Setup/{ClassicMode,Enqueue,ThemeSetup,WooCompat}.php`،
  `index.php`، `woo-classic.php` (تازه)،
  `assets/js/tinymce-table.js` (تازه)، `languages/README.md` (تازه).
- core: `jaamstore-core.php`، `languages/README.md` (تازه).
- تست: `tests/php/FixRound1ATest.php` (تازه)،
  `tests/php/Step1ScaffoldTest.php` (برش تصویر).

## مانده/تحویل به دیگران
- یکپارچه‌ساز: `woo-classic.php` و `assets/js/tinymce-table.js` و
  `languages/` باید در بسته انتشار باشند (بررسی packager).
- B: کامنت `admin-panel.css` و سند 01/02 §6.2 هنوز `fonts+admin-panel`
  می‌گویند ولی تحویل واقعی باندل admin است (wp-woo ‏6a)؛ `@import`
  فونت در `editor-style.css` سمت CSS است.
- D: دفتر ۴۲ تسک/G1 با شواهد این گزارش به‌روز شود (T05/T06/T08/T09/T10/
  T11/T13 سهم A)؛ اسکرین‌شات ادمین و axe سهم D است، این‌جا فقط شواهد
  HTTP/CLI منو و ماتریس آمده است.
- فرم استعلامی تسویه حالت ۱ همچنان فاز ۶ است؛ در فاز ۱ وضعیت خالی
  صادقانه + گیت core است، نه فرم.
- کاتالوگ ترجمه `languages/*.mo` هنوز نیست (پوشه هست).
- هیچ کامیت/پوش انجام نشد.
