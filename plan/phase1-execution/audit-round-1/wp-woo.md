# ممیزی سخت‌گیرانه فاز ۱ — وردپرس/ووکامرس (دور ۱)

تاریخ: ۲۰۲۶-۱۲-۱۷. دامنه: اسکلت قالب و گاردها و degrade، `ThemeSetup`،
ماتریس Zero Gutenberg ‏(`ClassicMode`) در برابر سورس پین‌شده WordPress 7.2 /
WooCommerce 11.3.2، TinyMCE فارسی، `Enqueue` ‏(dequeue/sweep + ماتریس مسیر)،
`WooCompat` سبد/تسویه دوحالته، اعلام HPOS فقط در core، گارد multisite.
خوانده شد: `plan/BUILD-STATE.md`، سند گام ۱ فاز ۱
(`plan/01-phase-1-foundation-and-design-system/01-theme-scaffold-and-classic-mode.md`)،
`plan/phase1-execution/step1-scaffold.md` و `integration.md`؛ سپس کد مستقل
خوانده و با سورس پین‌شده `~/workspace/wordpress-test/wordpress` مقابله شد.
حد قبولی رضا: میانگین بالای ۹٫۵. این نمره حکم G1 نیست و تکمیل فاز اعلام نمی‌شود.

## حکم و نمره

**نمره برش WP/Woo: ۹٫۳۷ از ۱۰ — زیر حد ۹٫۵ است.**
بدون کسر مالک (فونت): **۹٫۴۳** — باز هم زیر حد. یعنی حتی با تحویل فونت،
این برش به‌تنهایی از حد رد نمی‌شود؛ سه نقص مکانیزمی غیرمالک (بندهای ۱ تا ۳
کسرها) باید بسته شوند. G1 همچنان قرمز است (فونت/T41 و موارد integration) و
G0 مالک هم قرمز و در این نمره شمرده نشده است (امضاها، دفتر فروشنده،
required check/PR، روز-نفر واقعی، مهاجرت — مالک، بیرون دامنه این برش).

## راستی‌آزمایی مستقل (شاهد، نه ادعای گزارش‌ها)

### ایستا
- grep قالب برای `declare_compatibility` = صفر؛ فایل اصلی core دقیقاً ۲ اعلام
  (`jaamstore-core.php:70-71`، `custom_order_tables=true` و
  `cart_checkout_blocks=false`، هر دو `__FILE__` روی `before_woocommerce_init`).
  دسترسی سفارش در قالب (`wc_get_order`/`WC_Order_Query`) = صفر. تنها فراخوانی
  وو قالب `is_wc_endpoint_url` گارددار است (`WooCompat.php:59-61`).
- هیچ `theme.json`/`templates/`/`parts/`/`.html` در قالب نیست؛ هیچ پشتیبانی
  بلوکی اعلام نشده (`ThemeSetup.php:49-65`: title-tag، post-thumbnails،
  html5 با script/style، custom-logo، woocommerce بدون گالری).
- هدرها درست‌اند: `style.css:2-13` (جم استور، 1.0.0، Requires 7.2/PHP 8.4،
  `Requires JaamStore Core: >=1.0 <2.0`، WC 11.3.2 هر دو، Text Domain) و
  core بدون `Requires Plugins` ‏(`jaamstore-core.php:3-12`، ADR-026) با
  `Network: false`. favicon هش‌برابر رفرنس (`79a1651a…` هر دو، خودم گرفتم)؛
  screenshot ‏1200×900. `rtl.css` فقط کامنت قرارداد است، استایل تکراری ندارد.
- `functions.php:19-48` فقط گارد نسخه (پیام فارسی، `return` بدون fatal) +
  PSR-4 ‏`JaamStore\`→`inc/` + `Bootstrap::boot()` است و نحو PHP 7.4 دارد؛
  سازگاری core از هدر با `get_file_data()` خوانده می‌شود
  (`Bootstrap.php:81-93`، fail-closed روی هدر ناخوانا).
- PHPUnit بازاجرا شد (PHP قابل‌حمل 8.4.23): **OK ‏(63 تست، 459 assertion)**
  عین ادعای integration. `php -l` هر ۱۹ فایل PHP ‏`wp-content` سبز.
  `cssModulesForRoute` برای هر ۶ مسیر + مسیر نامعتبر (fallback به base) درست است.
- مقابله سورس پین‌شده: ووکامرس 11.3.2 فیلتر جدا برای ویرایشگر محصول ندارد؛
  همان `use_block_editor_for_post_type` و `gutenberg_can_edit_post_type` را با
  اولویت ۱۰ می‌بندد و برای `product` ‏false برمی‌گرداند
  (`class-wc-post-types.php:45-46,807-809`)؛ فیلترهای قالب با اولویت ۱۰۰
  (`ClassicMode.php:27-33`) روی آن سوارند و نام حدسی ساخته نشده است.
  handleهای هرگزحذف‌نشود در سورس وو واقعی‌اند
  (`class-wc-frontend-scripts.php:233-375`) ولی حضورشان مشروط است:
  `wc-cart` فقط `is_cart()`، `wc-checkout` فقط `is_checkout()`،
  `wc-cart-fragments` فقط با ویجت سبد — پس «حضور فهرست روی هر سه مسیر»
  در پذیرش JS-P1-T06 باید مشروط خوانده شود، نه مطلق.

### زنده (با مارکر و بکاپ و بازگردانی)
مارکر `/tmp/jaam-live-owner` اتمیک گرفته شد (آزاد بود)، پیش از هر تغییر از DB
بکاپ گرفته شد (`~/workspace/wordpress-test/jaam-wpwoo-audit-backup.sql`،
۴۴۸۲۳۰ بایت)، قالب و core فاز ۱ فعال و سرویس ری‌استارت شد، و در پایان DB از
بکاپ برگشت، سیم‌لینک قالب قبلی برگشت و سیم‌لینک core حذف شد، خانه پس از
بازگردانی **۲۰۰** و مارکر حذف شد.
- پروب CLI: WP 7.2 ‏(db 64486)، Woo 11.3.2، core 1.0.0؛
  `use_block_editor_for_post_type` برای post/page/product/wp_block و
  `use_widgets_block_editor` هر پنج false؛ ۴ فهرست و ۶ سایز `jaam-*` ثبت؛
  پشتیبانی‌های بلوکی/گالری همه false؛ FeaturesController:
  HPOS ‏`compatible:["jaamstore-core/jaamstore-core.php"]` و
  `cart_checkout_blocks` ‏`incompatible:[همان]` — نسبت‌دهی درست به core است.
- مسیرها ۲۰۰: خانه، فروشگاه، سبد، حساب؛ order-pay سفارش آزمایشی (id 39،
  HPOS روشن) ۲۰۰ با `order_review` و `wc-checkout-js` و jquery حاضر و صفر
  asset بلوکی. ماتریس CSS مسیرها درست بود (خانه storefront، فروشگاه shop
  بدون storefront، سبد/حساب/order-pay ‏orders) و `jaamstore-main` با
  `type="module"` و defer حاضر بود.
- `WooCompat::render_checkout()` حالت ۱: empty-state صادقانه فارسی، بدون فرم؛
  حالت gateway با سبد خالی: خروجی شورت‌کد بدون فرم دوم؛ `render_cart()`:
  خروجی کلاسیک بدون ارجاع بلوکی. whitelist حالت نامعتبر→inquiry تست واحد دارد.
- مسدودسازی مستقیم: `site-editor.php` و `post-new.php?post_type=wp_block`
  هر دو wp_die فارسی ۴۰۳ (`ClassicMode.php:77-96`، شبیه‌سازی admin_init).
- degrade زنده: core خاموش→خانه ۲۰۰؛ ووکامرس خاموش→خانه ۲۰۰ بدون Fatal.
- **اما** سبد/تسویه با سبد پر روی محتوای پیش‌فرض وو (بلوک) — پایین، کسر ۱.

## کسرها (جمع ۰٫۶۳)

### غیرمالک (۰٫۵۷)

۱. **−۰٫۱۸ — سبد/تسویه کلاسیک روی نصب استاندارد وو اجرا نمی‌شود؛ قالب خودش
   آن را تحمیل نمی‌کند.** برگه‌های سبد/تسویه پیش‌فرض وو محتوای بلوکی دارند و
   قالب فعلی (`index.php:31` ‏`the_content()`) همان مارکاپ بلوک را رندر
   می‌کند، در حالی که sweep assetهایش را حذف کرده است: زنده با سبد پر،
   `/cart/` ‏۲۰۰ با ۱۹ ارجاع `wp-block-woocommerce-*` و صفر فرم کلاسیک
   (اسکلت `is-loading` مرده) و `/checkout/` ‏۲۰۰ با ۲۴ ارجاع بلوکی؛ به‌علاوه
   ۵ لینک `rel="prefetch"` برای `wc-blocks-data/registry/middleware/
   shared-hocs/shared-context.js` در head هر دو مسیر — فیلتر
   `wp_resource_hints` ووکامرس (`src/Blocks/AssetsController.php:42`) را
   هیچ‌جای `Enqueue` خنثی نمی‌کند و deregister فوتر برای head دیر است.
   `WooCompat::render_cart()/render_checkout()` را هیچ قالبی صدا نمی‌زند
   (grep کل `wp-content`: فقط `Bootstrap.php:34` ‏`register()` خالی)؛
   صفر ارجاع بلوکی integration فقط پس از تبدیل محتوای DB به شورت‌کد به دست
   آمد، یعنی شاهد قالب نیست، شاهد ویرایش داده است. پذیرش JS-P1-T06
   («در HTML سبد/تسویه/order-pay هیچ handle بلوکی نیست») و سطر ۸ ماتریس روی
   نصب تمیز وو پاس نیست؛ بازسازی برگه سیستمی فاز ۲ و قالب برگه فاز ۶ این را
   می‌بندند، ولی در فاز ۱ ادعای «سبد کلاسیک» هنوز مکانیزم اجرایی ندارد.
   اصلاح حداقلی فاز ۱: خنثی‌کردن prefetchهای بلوکی در `wp_resource_hints`
   و یا قالب برگه سبد/تسویه موقت که `WooCompat` را صدا بزند، یا ثبت صریح
   این بدهی در گیت با مالک فاز ۲/۶ — نه صفرِ مشروط به ویرایش DB.

۲. **−۰٫۱۲ — sweep نامتقارن و فیلتر وارونه `should_load_separate_core_block_assets`.**
   `ClassicMode.php:38` آن را false می‌کند با کامنت «no separate core block
   assets are ever loaded»؛ در سورس پین‌شده false یعنی پیش‌فرض هسته: «همه
   assetهای بلوک هسته لود شوند، چه رندر شوند چه نه»
   (`script-loader.php:3044-3051`) و همین false، مکانیزم on-demand قالب
   کلاسیک WP 7.2 را که خودش `__return_true` با اولویت ۰ می‌گذارد
   (`script-loader.php:4029-4062`) خنثی و hoisting استایل‌های دیرهنگام را
   خاموش می‌کند. امروز sweep نجات می‌دهد، ولی جفت‌شدن این دو شکننده است:
   استایل‌ها فقط dequeue می‌شوند نه deregister (`Enqueue.php:169-185`)، پس
   وابستگیِ یک استایل enqueueشده به `wp-block-library` در `all_deps` برمی‌گردد
   (همان دلیلی که برای اسکریپت‌ها deregister شد، `Enqueue.php:206-216`)؛
   خانواده‌های استایل (`Enqueue.php:92-96`) handleهای per-block ‏
   (`wp-block-paragraph` و مانندش) را نمی‌گیرند و فقط به‌خاطر همان فیلتر
   وارونه است که per-block لود نمی‌شود؛ اسکریپت بلوکیِ enqueueشده در head
   پیش از sweep فوتر (`wp_footer:19`) چاپ شده است. اصلاح: حذف/برعکس‌کردن
   فیلتر با تست، deregister استایل‌های خانواده بلوکی مثل اسکریپت‌ها، و
   افزودن خانواده `wp-block-` استایل با استثنای صریح handleهای محافظت‌شده.

۳. **−۰٫۱۰ — گارد core بعد از ثبت سرویس است، نه پیش از آن.**
   فایل اصلی core اول autoloader ‏(`jaamstore-core.php:46-58`) و اعلام HPOS
   ‏(`:66-74`) را در لحظه لود ثبت می‌کند و گارد نسخه/multisite تبدیل‌شده
   تازه در `plugins_loaded` ‏(`:101-157`) اجرا می‌شود. پیامد: روی PHP<8.4 یا
   WP<7.2، با وجود پیام «سرویس‌های افزونه ثبت نشده‌اند»، سازگاری HPOS همچنان
   به ووکامرس اعلام می‌شود و `src/` ‏(نحو PHP 8) از autoloader قابل لود است؛
   روی multisite تبدیل‌شده هم برخلاف حکم سند گام ۱ §3.2 («core هیچ سرویسی
   ثبت نمی‌کند») اعلام سازگاری ثبت می‌ماند. سمت قالب درست است
   (`functions.php` پیش از autoloader برمی‌گردد)؛ core باید همان الگو را
   بگیرد: گارد نسخه و multisite پیش از ثبت autoloader/HPOS، یا دست‌کم شرط
   داخل callback ‏`before_woocommerce_init`. گارد activation خودش درست است
   (`:83-99`: حذف از همان دامنه با `$network_wide`، بعد wp_die فارسی، صفر
   ساخت) و `Network: false` به‌تنهایی تکیه‌گاه نیست.

۴. **−۰٫۰۸ — شواهد قابل انجامِ انجام‌نشده و قراردادهای بی‌قانون.**
   HPOS خاموش تست نشده (پذیرش JS-P1-T08 هر دو حالت را می‌خواهد؛ تغییر حالت
   روی DB تستی با بکاپ ممکن بود)، multisite واقعی (شبکه و زیرسایت و شمارش
   جدول/نقش/آپشن) تست نشده، ناوبری/اسکرین‌شات منوهای ادمین (سطرهای ۴ و ۵)
   شاهد ندارد، قانون لینت دسترسی سفارش JS-P1-T09 هنوز نیست (فقط grep دستی و
   تست ایستا)، خودکارسازی ماتریس JS-P1-T13 جزئی است (قابل تعویق، ولی گیت
   دستی ۹ سطر هم در رکورد G1 ثبت نشده). اسکن تسویه با سبد پر و order-pay را
   این ممیزی انجام داد و never-dequeueها حاضر بودند؛ آن بخش بسته است.

۵. **−۰٫۰۴ — TinyMCE: نوار دوم تقریباً نوار پیش‌فرض وردپرس است و جدول نیست.**
   `ClassicMode.php:120-140` دکمه‌هایی را می‌افزاید که پیش‌فرض ردیف دوم WP
   هستند؛ دکمه/پلاگین جدول که §4.1 نام می‌برد (`جدول/لیست`) نیست و افزودن
   دکمه بدون پلاگین TinyMCE جدول هم بی‌اثر است. جهت RTL و ردیف دوم باز و
   `editor-style.css` ‏(line-height 2، تیتر H2/H3) درست سیم‌کشی شده‌اند و
   زنده در integration تأیید شدند؛ ولی `editor-style.css` ‏`fonts.css` را
   import می‌کند که `@font-face` آن به فایل غایب اشاره می‌کند — برخلاف
   preload گارددار (`Enqueue.php:157-167`)، خود `@font-face` گارد ندارد و
   مرورگر روی هر مسیر برای فونت غایب درخواست ۴۰۴ می‌زند تا Tahoma بیاید.

۶. **−۰٫۰۵ — ریزهای قراردادی.** (الف) CSS ادمین `fonts+tokens+admin-panel`
   است (`Enqueue.php:143`) ولی ماتریس 01/02 §6.2 ردیف پنل را
   `fonts+admin-panel` می‌گوید و کامنت `admin-panel.css` هم همان را تکرار
   می‌کند؛ tokens لازم است (۲۰ مصرف `var(--`)، پس سند یا کامنت باید اصلاح
   شود. (ب) سایزهای مقاله `460x260`/`820x461` با `crop=false`
   (`ThemeSetup.php:29-30`) نسبت 16:9 سند §3.3 را تضمین نمی‌کنند.
   (ج) `Domain Path: /languages` و `load_theme_textdomain` هست ولی پوشه
   `languages/` و فایل ترجمه نیست. (د) degrade قالب فقط هشدار است:
   با core ناسازگار همه سرویس‌های قالب همچنان ثبت می‌شوند
   (`Bootstrap.php:31-39`) و «کاتالوگ پایه» مکانیزم جدا ندارد.
   (ه) `detectRoute` ‏(`Enqueue.php:65-84`) آرشیو نویسنده/تاریخ را به base
   می‌اندازد (بدون content.css) و در ماتریس §6.2 هم ردیفی ندارد.
   (و) `post.php?action=edit` برای `wp_block` مسدود نیست؛ ویرایشگر کلاسیک
   باز می‌شود (گوتنبرگ نیست) ولی سطح پنهان سطر ۵ کامل بسته نیست.

### مالک (۰٫۰۶)

۷. **−۰٫۰۶ — فایل Variable وزیرمتن غایب است** (اقدام مالک در integration §۳):
   TinyMCE و فرانت عملاً Tahoma هستند، JS-P1-T15 جزئی و اسپایک JS-P1-T41
   سنجیده‌نشده و G1 قرمز می‌ماند. سیم‌کشی فونت (preload گارددار،
   editor-style، stack) آماده است؛ کسر فقط نبود خود فایل OFL است.

## آنچه قوی است (بدون کسر)

- ماتریس سطرهای ۱ تا ۶ و ۹ در کد و زنده درست بسته‌اند: فیلترهای اولویت ۱۰۰،
  بدون theme.json/templates/parts، حذف منو و مسدودسازی مستقیم ۴۰۳ فارسی،
  widgets کلاسیک، حذف core-block-patterns و block-directory، محتوای بلوکی
  قدیمی خوانا رندر می‌شود (خانه: فقط کلاس `wp-block-paragraph` نوشته نمونه،
  صفر asset بلوکی).
- dequeue صریح و تست‌شده است، پیشوندیِ کور روی `wc-` نیست، و روی
  خانه/فروشگاه/حساب/order-pay صفر asset بلوکی و never-dequeueهای مشروط حاضر
  بودند؛ sweep سه‌مرحله‌ای (enqueue:999، print_styles:9999، footer:19)
  global-styles فوتر WP 7.2 را هم می‌گیرد.
- HPOS فقط در core و با نسبت‌دهی درست در FeaturesController؛ قالب هیچ اعلام
  و هیچ دسترسی سفارشی ندارد؛ تسویه دوحالته با whitelist و تقدم endpoint و
  دقیقاً یک فرم در سطح تصمیم درست است و حالت ۱ از شورت‌کد تسویه نمی‌گذرد.
- degrade بدون core/وو زنده ۲۰۰ و بدون fatal؛ گارد نسخه قالب و گارد
  activation ‏multisite با حذف از همان دامنه درست‌اند؛ ماتریس مسیر CSS و
  module/defer اسکریپت اصلی زنده درست بودند؛ PHPUnit 63/63 بازاجرا شد.

## برای رد شدن از ۹٫۵ (حداقل اصلاح غیرمالک)

بستن کسر ۱ (prefetch بلوکی + مکانیزم اجرایی سبد/تسویه کلاسیک یا بدهی ثبت‌شده
با مالک و گیت) و کسر ۲ (فیلتر separate + deregister استایل) و کسر ۳ (ترتیب
گارد core) جمعاً ۰٫۴۰ برمی‌گرداند و نمره را به ۹٫۷۷ (بدون فونت ۹٫۸۳) می‌رساند؛
کسرهای ۴ تا ۶ برای گیت G1 لازم‌اند ولی به‌تنهایی مانع حد نیستند. فونت مالک
جداگانه G1 را قرمز نگه می‌دارد.
