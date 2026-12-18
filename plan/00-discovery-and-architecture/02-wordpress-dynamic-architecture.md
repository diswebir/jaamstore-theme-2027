# 00/02 — معماری پویا: مرز قالب/افزونه همراه، ساختار و degrade

## هدف
تعریف مرز مسئولیت قالب `jaamstore` و افزونه همراه `jaamstore-core`، ساختار فایل، و رفتار degrade، طوری که داده/سفارش/ایندکس با تعویض قالب نابود نشود و هیچ وابستگی غایبی fatal نسازد.

## دامنه
**داخل:** معماری لایه‌ها، قرارداد بین قالب و core، بوت و بررسی سازگاری، Classic Mode، اتصال Woo، SSR+Vanilla JS، کش و هوک‌ها.
**خارج:** اسکیمای داده و REST (سند `04`)، امنیت (`05`)، جزئیات هر قالب صفحه (فازهای ۴–۷).

## ۱. اصول
1. **Classic مطلق:** Gutenberg برای post/page/product/widgets غیرفعال بدون افزونه `Classic Editor`؛ TinyMCE فارسی RTL با وزیرمتن؛ داشبورد و متاباکس کلاسیک. مکانیزم نام‌دار: فیلترهای `use_block_editor_for_post_type` و `use_block_editor_for_post` برای post/page/product و فیلتر جدای `use_widgets_block_editor` برای widgets، هر سه با خروجی `false` در `inc/Setup/ClassicMode.php`. تست: assert هر سه فیلتر برای همه post typeها و widgets و نبود asset بلوکی در فرانت/ادمین.
2. **پویا:** محصول/قیمت/موجودی/گالری/`product_cat`/attribute فقط از Woo؛ استایل پیش‌فرض Woo/Gutenberg dequeue؛ هیچ ID/slug هاردکد (C1).
3. **بدون 500:** خالی/خراب/غایب ⇒ empty-state یا degrade + لاگ ساخت‌یافته (C4، decoder در `04 §3`).
4. **SSR + Vanilla ES6:** مارکاپ سرور (SEO/LCP)، تعامل با ماژول سبک؛ بودجه JS/CSS در README §۷.

## ۲. مرز قالب و `jaamstore-core` (تصمیم قطعی README §۶)
| مسئولیت | قالب `jaamstore` (فقط ارائه) | افزونه `jaamstore-core` (مالک دامنه، `src/…`) |
|---|---|---|
| Template/CSS/JS/آیکون/فونت/دارایی، رندر فرم کلاسیک | ✅ | — |
| اسکیما/ذخیره/decoder آپشن و متا، revision | — | ✅ `src/Options/` |
| ایندکس سه‌جدولی، بک‌فیل، self-heal، cron | — | ✅ `src/Index/` |
| REST `jaamstore/v1/*`، session علاقه‌مندی/مقایسه، سفارش JM و اعلان | — | ✅ `src/Api/`, `src/Session/`, `src/Orders/` |
| نقش یگانه `jaam_shop_manager` و capabilityها | — | ✅ `src/Roles/ShopManagerRole.php` و `CapabilityMatrix.php` و `MetaCapGuard.php` |
| مهاجرت، ریدایرکت، برگه سیستمی (حل‌کننده و ساخت) | — | ✅ `src/Migration/` |
| امنیت (nonce/CSRF/rate-limit) و لاگ ممیزی (audit) | — | ✅ `src/Security/`, `src/Audit/` |
| قیمت گروهی روزانه (قرارداد یگانه فاز ۲) | رندر جدول | ✅ `src/Pricing/BulkPriceEditor.php` مجری قرارداد فاز ۲ و فایل‌های نام‌دار همان پوشه در §۳؛ قرارداد دوم اینجا نیست |
| DTO و قرارداد داده (`04`) | مصرف‌کننده | تولیدکننده (منبع حقیقت) `src/Contracts/` |

- قالب فقط از طریق interface/facade عمومی core (`src/Contracts/`) داده می‌گیرد؛ دسترسی مستقیم قالب به جدول ایندکس، متای خام سفارش، ذخیره آپشن یا handler تغییردهنده ممنوع و با grep معماری در CI کنترل می‌شود. هر مسیر دامنه‌ای که در سند فازی زیر `inc/…` قالب آمده باشد، به `src/…` core منتقل می‌شود و متن قالب‌محور آن سند باطل است.
- **Degrade بدون core:** قالب فعال می‌ماند؛ کاتالوگ پایه Woo رندر می‌شود؛ جستجوی زنده/مقایسه/علاقه‌مندی/سفارش JM با پیام فارسی واضح غیرفعال؛ هشدار ادمین با لینک نصب/فعال‌سازی؛ صفر fatal در لاگ. همین رفتار بدون Woo (فقط برگه/مجله) و با نسخه ناسازگار core.
- سازگاری: قالب و core هر دو از نسخه **1.0.0** شروع می‌کنند و نام هدر هر سمت صریح و متقابل است: هدر قالب در `style.css` دقیقاً `Requires JaamStore Core: >=1.0 <2.0` و هدر فایل اصلی core دقیقاً `Requires JaamStore Theme: >=1.0 <2.0` است (core خودش را نمی‌خواهد؛ سازگاری = همان ماژور)؛ بوت هر دو جهت را چک می‌کند و ناسازگاری هر جهت = degrade + هشدار ادمین، نه سفیدشدن صفحه؛ تست ناسازگاری هر دو جهت در G1 اجباری است. هدر افزونه core کامل و فقط با نام‌های شناخته‌شده هسته است: نام، نسخه، `Requires at least: 7.2`، `Requires PHP: 8.4`، `Text Domain: jaamstore-core`، `Domain Path: /languages` و `Network: false` (هدر `Requires WordPress` وجود ندارد و هسته آن را نمی‌خواند؛ هدر `Requires Plugins: woocommerce` عمداً وجود ندارد — با آن وردپرس اجازه فعال‌سازی بدون ووکامرس نمی‌دهد و حکم degrade سند فاز ۱ گام ۱ §3.2 بی‌معنا می‌شود؛ وابستگی فقط بررسی زمان اجرا + هشدار ادمین است، ADR-026). هدر قالب در `style.css` هم `Requires at least: 7.2` و `Requires PHP: 8.4` و `Text Domain: jaamstore` و `Domain Path: /languages` دارد. هدر سفارشی سازگاری تزئینی نیست: هدر قالب (`Requires JaamStore Core`) با فیلتر `extra_theme_headers` و هدر core ‏(`Requires JaamStore Theme`) با فیلتر `extra_plugin_headers` ثبت و هر کدام با `get_file_data()` و نام هدر سفارشی صریح خودش خوانده می‌شود و بوت‌چک همان مقدار خوانده‌شده را می‌سنجد؛ خواندن با regex دستی یا فرض ثابت ممنوع است. **طرح نسخه محتوایی `+hash` (قفل، ریزاصلاح دور ۴؛ سند حاکم همین بند است):** نسخه قالب از پایه semver به‌علاوه هش محتوای گراف JS فرانت ساخته می‌شود — `1.0.0+<hash8>` که `hash8` هشت نویسه اول sha256 روی فایل‌های گراف JS تحویلی (با `?ver=`های نرمال‌شده تا هش خودارجاع نشود) است و اسکریپت نام‌دار `scripts/sync-asset-version.mjs` (`npm run sync:version`) همان یک مقدار را در هر سه جا می‌نشاند: هدر `Version:` در `style.css`، ثابت `ASSET_VERSION` در `Enqueue.php` و همه `?ver=`های import در `main.js`؛ برابری سه‌جا و سبزی `npm run check:version` شرط تحویل هر تغییر JS فرانت است و گیت‌کردن `check:version` در CI و مشتق‌کردن گراف از importهای واقعی `main.js` به‌جای فهرست ثابت در ریزاصلاح دور ۴ بسته و در ممیزی دور ۵ سبز بازاجرا شد (ردیف ۱۱ G1 با حکم دور ۵ خط خورد؛ همگامی دستی دیگر ادعا نمی‌شود و گیت CI حاکم است). **دام `version_compare`:** در PHP ‏`version_compare('1.0.0+ad335195', '1.0.0')` برابر ‎-1‎ است، یعنی نسخه دارای `+hash` از پایه هم‌عدد خودش کوچک‌تر خوانده می‌شود؛ پس هیچ مقایسه سازگاری‌ای نباید کف دقیق `>=1.0.0` بخواهد و قاعده مقایسه همیشه بازه ماژوری `>=1.0 <2.0` همین بند است (کف `1.0` نه `1.0.0`) و هر کد آینده‌ای که نسخه قالب/core را می‌سنجد یا باید بخش `+hash` را پیش از مقایسه جدا کند یا همان بازه ماژوری را به کار ببرد؛ مقایسه دقیق با پایه، قالب سالم را ناسازگار می‌خواند و شکست گیت است.
- **HPOS:** اعلام سازگاری HPOS (`custom_order_tables`) و ناسازگاری Cart/Checkout Blocks فقط در فایل اصلی افزونه، `jaamstore-core.php`، روی هوک `before_woocommerce_init` با `FeaturesUtil::declare_compatibility(..., __FILE__, ...)` ثبت می‌شود؛ اعلام در قالب جایگزین آن نیست. دسترسی سفارش فقط از API ووکامرس است.

### ۲.۱ چرخه عمر core: فعال‌سازی، ارتقا، حذف، چندسایته
- **فعال‌سازی:** همه جدول‌های core (سه جدول ایندکس و جدول‌های `00/04 §8`) فقط با اجرای **رجیستری مهاجرت یگانه** `src/Migration/Registry.php` ساخته/به‌روز می‌شوند (`dbDelta` و SQL صریح فقط داخل گام مهاجرت)؛ ساخت نقش یگانه `jaam_shop_manager` و capabilityهایش، زمان‌بندی cronها و بک‌فیل اولیه؛ فعال‌سازی دوباره هیچ داده‌ای را پاک یا تکراری نمی‌کند و **آشتی فعال‌سازی مجدد** اجرا می‌شود: انقضای سفارش‌های awaiting گذشته از مهلت و آزادسازی رزرو، retryهای سررسیده اعلان (نه وضعیت `unknown`)، پاک‌سازی session/idempotency منقضی و ادامه بک‌فیل ناتمام. برگه سیستمی فقط با ابزار صریح ادمین ساخته می‌شود، نه خاموش هنگام فعال‌سازی. فعال‌سازی بدون ووکامرس بدون fatal با پیام روشن رد/degrade می‌شود.
- **ارتقا:** مقایسه `jaam_schema_version` یگانه (`00/04 §8`) با رجیستری؛ گام‌های مهاجرت ترتیبی و idempotent زیر **قفل ارتقا با مکانیزم اتمیک نام‌دار**: گرفتن قفل فقط با درج خام اتمیک `INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('jaam_upgrade_lock', <مقدار سریال‌شده {owner_token, expires_at}>, 'off')` است و برنده فقط پروسه‌ای است که دقیقاً یک ردیف متأثر گرفته و بازنده (صفر ردیف) همان لحظه رد می‌شود. `add_option` برای گرفتن قفل ممنوع است: در وردپرس پین‌شده با `INSERT … ON DUPLICATE KEY UPDATE` می‌نویسد و دو پروسه هم‌زمان هر دو `true` می‌گیرند و مقدار هم را بازنویسی می‌کنند، پس برنده یگانه نمی‌سازد؛ چک‌کردن-بعد-نوشتن با `get_option`/`update_option` هم ممنوع است. پس از درج خام موفق، کش آپشن همان کلید و `alloptions` و `notoptions` در گروه `options` باطل می‌شود تا پروسه دیگر مقدار کهنه یا نبودن قفل را نبیند؛ تصاحب قفل منقضی فقط با یک `UPDATE` شرطی روی `wp_options` با مقایسه **باینری** مقدار خام قبلی (`WHERE option_name='jaam_upgrade_lock' AND BINARY option_value = BINARY <مقدار خام خوانده‌شده>`؛ برابری collation پیش‌فرض که حروف و فضای انتهایی را نادیده می‌گیرد CAS نیست) و دقیقاً یک ردیف متأثر ممکن است و بازنده همان لحظه رد می‌شود؛ آزادسازی فقط با `DELETE`/`UPDATE` شرطی باینری روی مقدار حاوی `owner_token` خود مالک است و پس از هر تصاحب و آزادسازی کش آپشن مشترک (`alloptions` و همان کلید) باطل می‌شود تا پروسه دیگر مقدار کهنه نبیند تا قفل تصاحب‌شده دیگری آزاد نشود. اجرای هم‌زمان دوم منتظر می‌ماند یا با پیام روشن رد می‌شود، هرگز موازی مهاجرت نمی‌کند؛ تست هم‌زمانی دو ارتقای هم‌زمان دقیقاً یک برنده می‌خواهد. شکست مهاجرت = ماندن روی اسکیمای قبلی سالم + هشدار ادمین + degrade بخش متأثر، نه نیم‌مهاجرت. تا پایان ارتقا، خواندن روی اسکیمای قبلی کار می‌کند.
- **غیرفعال‌سازی:** داده، جدول‌ها، نقش و سفارش‌ها می‌مانند؛ cronهای core و هر دو گروه Action Scheduler ‏(`jaamstore-catalog` و `jaamstore-orders`) لغو و فرانت degrade می‌شود؛ dedupe بک‌فیل بدون args متغیر است و قفل آپشنی منبع حقیقت هم‌زمانی است. آشتی هنگام فعال‌سازی مجدد بالا تکلیف کارهای سررسیده دوره خاموشی را روشن می‌کند.
- **حذف (uninstall):** پیش‌فرض نگه‌داری همه داده است. پاک‌سازی فقط با انتخاب صریح مدیر در تنظیمات پیش از حذف (چک‌باکس «حذف داده جم‌استور») و تأیید دومرحله‌ای انجام می‌شود و فقط جدول‌ها/آپشن‌ها/نقش core را پاک می‌کند؛ محصول، سفارش ووکامرس و محتوای فروشنده هرگز حذف نمی‌شود.
- **چندسایته خارج از دامنه:** روی multisite فعال‌سازی رد می‌شود و گارد در فایل اصلی core پیش از ساخت هر جدول و نقش و آپشن است؛ چون هوک فعال‌سازی شبکه‌ای فقط یک بار در سایت اصلی با `$network_wide=true` اجرا می‌شود و افزونه پیش از آن در فهرست فعال شبکه نشسته، گارد اول خودش را با همان دامنه و آرگومان‌های صریح برمی‌دارد: شبکه‌ای `deactivate_plugins(plugin_basename(__FILE__), false, true)` و تک‌زیرسایتی `deactivate_plugins(plugin_basename(__FILE__), false, false)` (آرگومان دوم `$silent` و سوم `$network_wide` است و شکل مبهم `deactivate_plugins(...,true)` در هیچ سندی معتبر نیست) و بعد پیام فارسی روشن می‌دهد؛ تبدیل به multisite پس از فعال‌سازی در هر درخواست فرانت و ادمین در `plugins_loaded` به‌جز گیت رد SVG (استثنای یگانه بند زیر) هیچ سرویسی ثبت نمی‌کند و بدون fatal بالا می‌آید و در نخستین `admin_init` خودش را غیرفعال و هشدار ثبت می‌کند؛ `Network: false` به‌تنهایی گارد نیست. پشتیبانی چندسایته فقط با ADR جدید ممکن است.
- **استثنای یگانه گیت رد SVG پیش از گاردها (قرارداد اصلاح دور ۳ فاز ۱، فهرست کامل هوک‌ها ریزاصلاح دور ۴):** در `plugins_loaded` و پیش از هر چهار گارد core (multisite، نسخه، نبود ووکامرس، ناهم‌خوانی قالب) فقط هوک‌های رد SVG ثبت می‌شوند تا degrade راه آپلود SVG پاک‌سازی‌نشده را باز نکند و فهرست بسته و کاملشان همین است: `upload_mimes` (حذف SVG از mimeهای مجاز)، `wp_handle_upload_prefilter` و `wp_handle_sideload_prefilter` (رد آپلود و sideload)، `wp_check_filetype_and_ext` (رد نوع/پسوند)، گارد نوشتن متای تصویر در هر دوازده مسیر add/update/by_mid هر چهار جدول پست و ترم و کاربر و کامنت (`add_post_metadata` و `update_post_metadata` و `update_post_metadata_by_mid` و همان سه‌گانه برای `term` و `user` و `comment`)، گارد آپشن تصویر با مکانیزم دقیق هوک‌های واقعی وردپرس پین‌شده (ریزاصلاح دور ۴؛ ثبت روی نام ناموجود `pre_add_option` که ممیزی دور ۴ زنده اثبات کرد هیچ‌وقت آتش نمی‌شود نقص دور ۴ بود و حذف شد): فیلتر عمومی `pre_update_option` با نرمال‌سازی نام آپشن (لهجه و عرض کامل و نویسه نامرئی هم `site_icon` می‌شوند)، فیلترهای `sanitize_option_{site_icon,site_logo,custom_logo,header_image,header_image_data}` که در مسیر `add_option` نام دقیق مقدار مسدود را پیش از هر INSERT با مقدار ذخیره‌شده فعلی یا false جایگزین می‌کنند، اکشن عمومی `add_option` پیش از INSERT برای همه املاها که rollback را روی `add_option_{$option}` با اولویت ‎-9999 زمان‌بندی می‌کند تا ردیف مسدود بلافاصله پس از INSERT حذف شود (`theme_mods_*` بدون ورودی مسدود بازنویسی می‌شود)، اکشن `added_option` با اولویت ‎-9999 به‌عنوان خط دوم و فیلتر خواندن `option_{site_icon,site_logo,custom_logo,header_image,header_image_data}` برای پنهان‌کردن ردیف SVG ازپیش‌موجود؛ ذخیره نهایی هیچ ردیف SVG نمی‌ماند و هر سه مسیر delete+add و نام لهجه‌دار و theme_mods در یکپارچه‌سازی ریزاصلاح دور ۴ زنده اثبات شدند، گارد theme_mod روی هر سه فیلتر `theme_mod_custom_logo` و `theme_mod_header_image` و `theme_mod_header_image_data`، و `customize_register` فقط برای حذف کنترل و تنظیم لوگو با دامنه قفل زیر. هوک رد تازه بیرون این فهرست فقط با افزودن ردیف به همین بند در همان تغییر مجاز است. این استثنا فقط «رد» است: هیچ سرویس دامنه، ثابت نسخه، autoloader و اعلام HPOS با آن ثبت نمی‌شود و ترتیب گاردها برای بقیه core همان است که بود. حذف کنترل و تنظیم `custom_logo` از Customizer جزو اثر پیش‌گارد روی هر سایتی نیست و دامنه‌اش قفل است: فقط وقتی قالب فعال `jaamstore` است کنترل و تنظیم لوگوی Customizer حذف می‌شود (فیلد لوگوی پنل تنها منبع لوگوست) و روی قالب بیگانه، از جمله در degrade و multisite با قالب بیگانه، هیچ اثر UI روی Customizer آن قالب ندارد؛ هوک‌های رد SVG در همان حالت‌ها همچنان سر جایشان‌اند. تطابق کد با دامنه Customizer این بند در یکپارچه‌سازی اصلاح دور ۳ E زنده راستی‌آزمایی شد (حذف کنترل فقط با قالب `jaamstore` و روی قالب بیگانه هیچ حذفی نیست) و دیگر «ادعا نمی‌شود» نیست.

## ۳. ساختار فایل (درخت فایل‌به‌فایل حاکم)
```text
assets-src/{store/studio.webp,fallbacks/(10 اصل)}  (ریشه ریپو، بیرون wp-content/ و بیرون قالب؛ روی وب نیست)
assets/images/{store,fallbacks}/  (ریشه ریپو، خروجی بیلد مشتق‌های WebP و
                     gitignore؛ قرارداد مشتق زیر درخت)
wp-content/themes/jaamstore/
├── style.css, screenshot.png, functions.php (PSR-4 JaamStore\؛ `rtl.css` وجود ندارد — استایل اصلی ذاتاً RTL و با خواص منطقی نوشته می‌شود و هیچ stylesheet قالبی enqueue نمی‌شود که وردپرس برایش نسخه rtl بسازد؛ نبود فایل در کد حذف و با تست قفل شده است، ریزاصلاح دور ۴)
├── languages/       README.md + jaamstore.pot, fa_IR.po, fa_IR.mo (Text Domain: jaamstore؛ امروز فقط README.md هست و کاتالوگ ترجمه هنوز ساخته نشده است)
├── front-page.php, header.php, footer.php, home.php, archive.php,
│   single.php, page.php, index.php, 404.php, comments.php,
│   woo-classic.php  (صدا‌زننده render_cart/render_checkout کلاسیک روی
│                     برگه‌های بلوکی پیش‌فرض وو، فاز ۱)
├── page-templates/  template-{categories,daily-price,compare,wishlist,cart,
│                    checkout,tracing,account,faq,terms,licenses,contact}.php
├── woocommerce/     archive-product.php, single-product.php, cart/cart.php,
│                    checkout/{form-checkout,form-pay,thankyou}.php,
│                    myaccount/{my-account,dashboard,orders,view-order,downloads,
│                    form-edit-account,form-edit-address,form-login,
│                    form-lost-password,payment-methods,
│                    form-add-payment-method}.php,
│                    emails/{admin-new-order,customer-processing-order,
│                    customer-completed-order,customer-invoice,customer-note}.php
├── template-parts/
│   ├── ui/          crumbs.php, page-head.php, section-title.php,
│   │                empty-state.php, money.php, modal.php, toast.php,
│   │                skeleton.php
│   ├── navigation/  brand.php, header-actions.php, search-bar.php,
│   │                desktop-megamenu.php, mobile-drawer.php, mobile-bottom.php,
│   │                compare-tray.php
│   ├── home/        store-hero.php, category-row.php, product-rails.php,
│   │                brand-tiles.php, magazine-strip.php, benefits.php
│   ├── catalog/     product-card.php, product-rail.php
│   ├── product/     gallery.php, buy-box.php, related.php, specs.php,
│   │                reviews.php, sticky-buy.php
│   ├── magazine/    article-card.php, article-feature.php, search-bar.php,
│   │                toc.php, font-size-control.php, related-articles.php,
│   │                comments.php, video-facade.php
│   └── service/     layout.php, sidebar.php, contact-banner.php, contact-card.php,
│                    faq-section.php, terms-clause.php, trust-badge.php, map-facade.php
├── inc/ Bootstrap.php                    (فقط ارائه؛ هیچ منطق دامنه‌ای)
│   ├── Setup/ ThemeSetup.php, ClassicMode.php, Enqueue.php, WooCompat.php
│   ├── Admin/ Panel.php, CoreOptions.php, FieldRenderer.php,
│   │          PriceEditor.php, NotificationsTab.php, Metaboxes.php,
│   │          Metabox/{Product,Category,Article,Service,Fields}.php
│   │          (رندر فرم؛ ذخیره در core؛ مسیر تحویلی ADR-028)
│   ├── Navigation/ رندر مگامنو از DTO core
│   └── UI/ Icons.php, icons-data.php, SlotHtml.php  (Lucide SVG؛
│                    SlotHtml فهرست سفید اسلات HTML کامپوننت‌ها، فاز ۱)
├── assets/ fonts/vazirmatn/ (یک Variable woff2 + README)
│           css/{fonts,tokens,reset,globals,navigation,storefront,shop,compare,
│                content,orders,admin-panel,editor-style}.css
│                + bundles/ (خروجی بیلد: ۱۸ باندل bundle-{مسیر}{,-nofont}.css
│                + bundle-manifest.json؛ تحویل هر مسیر یک باندل، فاز ۱)
│           js/{main,timings,tinymce-table,ui/{modal,toast,bars},store,navigation,sliders,hero-slider,
│               catalog-client,archive-filters,product-card,variation-picker,
│               sticky-buy,compare,compare-tray,compare-picker,orders,content-magazine,content-service,
│               rum,admin-panel}.js
│           images/{favicon.svg,store/(22+studio-مشتق),fallbacks/(فقط مشتق WebP)}
├── .distignore        (خط `/assets-src/` نسبت به ریشه قالب؛ فقط کمربند دوم برای کپی داخل قالب، مکانیزم زیر درخت)
└── tests/ a11y/header.spec.ts, navigation/ShellMobileTest.spec.ts,
           visual/{homepage,product-card,shop,single-product,compare,orders}.spec.ts,
           integration/daily-price-{bulk,csv,concurrency}.spec.ts,
           fixtures/{homepage,product-card,shop,single-product,compare,orders}/

wp-content/plugins/jaamstore-core/
├── jaamstore-core.php   (اعلام HPOS، گارد multisite، بوت)
├── languages/           README.md + jaamstore-core.pot, fa_IR.po, fa_IR.mo (Text Domain: jaamstore-core؛ امروز فقط README.md هست و کاتالوگ ترجمه هنوز ساخته نشده است)
├── uninstall.php        (فقط با opt-in صریح مدیر)
├── src/
│   ├── Contracts/DTO/   ProductCardDTO.php و DTOهای `00/04 §4`
│   │                    (DTO بیرون این پوشه نیست؛ مسیر قدیم
│   │                     `src/Contracts/ProductCardDTO.php` باطل است)
│   ├── Index/           IndexSchema, IndexBuilder, IndexWriter, IndexQueue,
│   │                    Backfill, IndexHooks, IndexReader, Reconciler,
│   │                    CatalogCommand, FacetService (.php)
│   │                    (تنها خانه ایندکس: سه جدول catalog/tokens/facets)
│   ├── Catalog/         AttributeMapper, CapacityParser, ProductAdapter,
│   │                    BrandResolver, Normalizer, CollectionQuery,
│   │                    MegaMenuResolver, ArchiveQueryService,
│   │                    HomepageQueryService, DailyPriceQueryService,
│   │                    ProductCardFactory, SpecCanonicalizer,
│   │                    VariationStateService, ComparisonBoard (.php)
│   │                    + data/{brand-aliases,search-aliases}.php
│   ├── Api/             RestBootstrap, CatalogEndpoint, MagazineSearchEndpoint,
│   │                    StateEndpoint, CartEndpoint, OrderTraceEndpoint,
│   │                    IdempotencyStore, WooSessionInitializer (.php)
│   ├── Meta/            MetaRegistry.php, MetaSaver.php, MetaService.php,
│   │                    AttachmentGate.php, TrustBadgeExtractor.php
│   │                    (رجیستری و ذخیره متای تایپ‌دار؛ ADR-028)
│   ├── Content/         ContentParser.php (TOC و زمان مطالعه؛ در قالب نیست)
│   ├── Seo/             SeoManager, Schema, Sitemap, Indexation, FacetLanding,
│   │                    OwnershipMatrix, PriceConverter (.php)
│   ├── Performance/     CachePolicy, CacheInvalidation, RumEndpoint (.php)
│   ├── Media/           SvgSanitizer.php, SvgUploadGate.php
│   ├── Media/           SvgSanitizer.php, SvgUploadGate.php,
│   │                    ImageUploadProcessor.php, TrustBadgeExtractor.php
│   │                    (SvgUploadGate گیت رد آپلود SVG و تنها مسیر
│   │                     مجاز فیلد لوگوی پنل، فاز ۱)
│   ├── Orders/          OrderStatusRegistrar, OrderCreator, CheckoutContract,
│   │                    StockReservation, ReservationExpiry, TrackingCode,
│   │                    PaymentReturnHandler, OrderAdminColumns, AccountGuard,
│   │                    PublishRecoverySweep (.php)
│   ├── Session/         SessionStore, SessionLifecycle, LegacyCartMigration (.php)
│   ├── Notifications/   NotificationHooks.php, OrderNotificationSettings.php,
│   │                    OrderNotificationMailer.php, TestEmailConfirmation.php
│   ├── Roles/           ShopManagerRole.php, CapabilityMatrix.php,
│   │                    MetaCapGuard.php, AuditLog.php (ماتریس فاز ۲ §7.1)
│   ├── Pricing/         BulkPriceEditor.php (مجری قرارداد قیمت گروهی فاز ۲)،
│   │                    PriceCsv.php, BulkPriceBatch.php, PriceDraft.php,
│   │                    SkuGovernance.php, CouponCapGuard.php,
│   │                    PricingHooks.php, HeldPriceEscalation.php,
│   │                    PriceMath.php, WooPriceRepository.php و
│   │                    فروشگاه‌های بچ/تاریخچه (ADR-028)
│   ├── Security/        RateLimit, AuthRateLimit, Headers, StoreApiPriceGuard,
│   │                    Privacy, ImportGuard, EmbedAllowlist, CspReportEndpoint,
│   │                    OrderAntiAbuse (.php)
│   ├── Audit/           AuditLog.php
│   ├── Migration/       Registry, Redirects, AliasRedirects, PageResolver,
│   │                    Permalinks, YoastMetaTransfer, InternalLinks, MediaAlt (.php)
│   ├── Options/         OptionsSchema, OptionsStore, OptionsDecoder,
│   │                    OptionsValidator, OptionsDb, WpdbOptionsDb,
│   │                    SchemaSetup, ContactChangeGuard, LogoUpload,
│   │                    Grapheme (.php) + decoder و revision (ADR-028)
│   └── Support/         CatalogCache, MegaMenuCache, ErrorMessages,
│                        Logger, Cache, UpgradeLock, ProductSearch,
│                        SystemTools (.php)
└── tests/ Catalog/{SearchProbesTest,PerformanceTest,MegaMenuPerformanceTest}.php,
           Security/StoreApiGuardProbeTest.php, probes/{reserve-stock,session-rest,
           coupon-gates}/record.md, fuzz/corpus/{surface}/, seo/, security/embed-payloads/
```
**جای یگانه و مکانیزم حذف `assets-src/` از بسته انتشار (قفل، اصلاح دور ۳ و روشن‌سازی دور ۴):** جای یگانه اصل‌ها ریشه ریپو `assets-src/` است، بیرون `wp-content/themes/jaamstore/` و هر خوانش «داخل قالب» باطل است؛ پس حذف از بسته از جای آن می‌آید، نه از `.distignore` و «سرو نمی‌شود» قرارداد لینک‌ندادن نیست. بسته انتشار قالب فقط با اسکریپت نام‌دار `scripts/package-theme.mjs` ریشه ریپو ساخته می‌شود که منبع zip را فقط پوشه قالب می‌گیرد و `.distignore` ریشه قالب را با الگوی `/assets-src/` نسبت به ریشه قالب اعمال می‌کند (کمربند دوم فقط اگر روزی کپی اصل‌ها داخل قالب نشست) و پس از ساخت، فهرست فایل‌های بسته را assert می‌کند: صفر مدخل زیر `assets-src/`، صفر اصل سرو‌نشونده (`studio.webp` و هر ۱۰ اصل fallback) و حضور مشتق‌های WebP آن‌ها در `assets/images/`؛ هر حضور اصل در بسته شکست گیت است و تست حضور اصل در بسته جزو `PROBE-ASSET-01` ‏(`00/06 §4`) و پذیرش `JS-P1-T27` است. ساخت دستی zip بیرون این اسکریپت بسته معتبر نمی‌سازد. **وضعیت ساخت (دور اصلاح ۴):** هر دو فایل ساخته شده‌اند — `.distignore` در ریشه قالب با خط `/assets-src/` و `scripts/package-theme.mjs` که بسته را می‌سازد و فهرست zip نوشته‌شده را بازمی‌خواند و assert می‌کند (صفر مدخل `assets-src/`، صفر اصل سرو‌نشونده و حضور هر ۳۴ مشتق WebP)؛ گام بسته‌سازی و assert مستقل فهرست بسته در job ‏required ‏`plan-consistency` است و تست واحد بسته‌ساز در مجموعه JS است، پس «بیرون بسته انتشار» روی بسته واقعی سنجیده می‌شود نه روی پوشه ناموجود. **باندل محتوا دو ورودی است:** منبع فاز ۷ در بیلد به دو entry مسیری `content-magazine.js` (مجله/مقاله) و `content-service.js` (خدمات/404) شکسته می‌شود (`plan/00/js-inventory.md`) و هر مسیر فقط entry خودش را می‌کشد؛ ورودی یگانه `content` در درخت بالا وجود ندارد.

**قرارداد مشتق‌های تصویر (اصلاح دور ۲ فاز ۱):** مشتق‌های WebP اصل‌های `assets-src/` (۳۴ فایل: fallbacks هر اصل سه عرض و studio چهار عرض) خروجی بیلدند و در ریشه ریپو `assets/images/{fallbacks,store}/` می‌نشینند و gitignore هستند؛ در قالب منبع `wp-content/themes/jaamstore/assets/images/` فقط `favicon.svg` و `store/` (اصل‌های سرو‌شونده) هست و مشتق‌ها آنجا نیستند. `scripts/package-theme.mjs` هنگام ساخت بسته مشتق‌ها را از `assets/images/` ریشه ریپو برمی‌دارد و در بسته زیر همان مسیر `assets/images/{fallbacks,store}/` تزریق و حضور هر ۳۴ مشتق و صفر اصل سرو‌نشونده را assert می‌کند؛ پس قالب منبع و قالب بسته در این خانه عمداً یکی نیستند و این تفاوت قرارداد است، نه رانش. ساخت مشتق تازه یا تغییر عرض‌ها فقط با به‌روزرسانی همین بند و manifest در همان PR ممکن است. **کلون توسعه (اصلاح دور ۳ فاز ۱):** در کلون توسعه مسیرهای مارکاپ قراردادی مشتق‌ها با `npm run setup:dev` (`scripts/dev-setup.mjs`) پر می‌شوند: مشتق‌ها ساخته و هر ۳۴ فایل به مسیر قراردادی داخل قالب کپی و حضور مسیرهای قراردادی assert می‌شود؛ کپی‌های dev در `.gitignore` هستند (`assets/images/fallbacks/` و `assets/images/store/studio-*.webp` زیر قالب) و هرگز کامیت نمی‌شوند و بسته‌ساز آن‌ها را رد می‌کند و مشتق تازه‌ساخته را یک‌بار تزریق می‌کند، پس بسته کلون توسعه و کلون تمیز یکی است. بسته‌ساز خودش هیچ‌وقت داخل درخت قالب نمی‌نویسد (تست رگرسیون یکپارچه‌سازی دور ۳).

**قرارداد `@version` overrideهای ووکامرس (قفل):** هر فایل زیر `woocommerce/` قالب که override قالب هم‌نام ووکامرس است، در هدرش `@version` دقیقاً برابر `@version` همان قالب در ووکامرس پین‌شده (README §۸) دارد؛ اسکریپت CI هر override را با قالب متناظر در پکیج پین‌شده مقابله می‌کند و نبود `@version` یا نابرابری = قرمز. ارتقای ووکامرس بدون مقابله diff تک‌تک overrideها و به‌روزرسانی `@version` آن‌ها در همان تسک ارتقا ممکن نیست و override بی‌مقابله در ارتقا رد گیت است. نام/جای فایل قرارداد است و این درخت **تنها نقشه ماژول/فایل پلن** است: ماژول یا فایل اعلام‌نشده در سند فاز وجود ندارد و هر مسیر دامنه‌ای سند فاز باید عین یکی از همین خانه‌ها باشد؛ نگهبان Store API فقط `src/Security/StoreApiPriceGuard.php` است و خانه فایل‌های تحویلی فاز ۳ فقط بند ADR-031 زیر است (خانه‌های پیشین `src/Index/` و `src/Contracts/DTO/` برای فاز ۳ ساخته نشدند و متن رقیب دیگری در این سند معتبر نیست). جابه‌جایی یا ماژول تازه فقط با به‌روزرسانی همین سند در همان PR ممکن است. **درخت تحویلی فاز ۳ (ADR-031، یکپارچه‌سازی اصلاح دور ۱ فاز ۳):** خانه‌های `src/Index/` و `src/Contracts/DTO/` و `src/Catalog/data/` درخت بالا برای فاز ۳ ساخته نشدند و متن حاکم تحویل این است: هر ۶۴ فایل دامنه کاتالوگ تخت در `src/Catalog/` با زیرماژول پیشوندی نام‌دار (`Index*` ایندکس، `Backfill*` بک‌فیل، `SelfHeal*` خودترمیم، `Dto*` قرارداد DTO و دیکودر متا، `Query*`+`SearchScoring`+`Normalizer`+`NormalizeAliases` کوئری/جستجو، `Cache*` کش، `RateLimit*` نرخ، `Brand*`+`Attribute*` برند/ویژگی، `CatalogWiring` سیم‌کشی یگانه، `RestCatalogEndpoint`+`RestDtoProvider` سطح REST) و ثبت route فقط در `src/Api/RestBootstrap.php` با args تایپ‌دار؛ alias داده‌ای کلاس‌های `BrandAliases/NormalizeAliases` است نه `data/*.php`؛ مرز تایپ‌دار اصلاح دور ۲ هم همان `src/Catalog/` است (`ProductSource`+`TypedIndexSource`، `CatalogQuery`+`CatalogFilters`، `CollectionResult`+`SearchResult`، `DtoCategory`+`TypedRestDtoProvider`) و oracle درون‌حافظه‌ای (`QueryInMemoryIndex`) فقط نقش تست/پروب دارد و کد تولیدی به آن وابسته نیست؛ alias/URL کانونی در `src/Migration/AliasRedirects.php` و `src/Migration/CatalogCanonicalUrl.php` و فرمان CLI کاتالوگ در `src/Support/CatalogCliCommand.php` است. قالب‌های خدماتی در `page-templates/template-{faq,terms,licenses,contact}.php` با هدر `Template Name` ثبت‌اند (T47) و نام کانن قالب basename فایل است. این نگاشت با grep معماری CI (`scripts/check-architecture.mjs`) قفل است: `register_rest_route` بیرون RestBootstrap، ارجاع قالب به جدول/کلاس کاتالوگ، ماژول core بیرون مجموعه کانن ADR-031 و نبود قالب خدماتی هر چهار شکست CI‌اند. دلیل و بدهی‌های مرز تایپ‌دار در ADR-031 است؛ خانه‌های پیشین درخت برای فازهای بعد (Contracts/Api/Session/Orders و مانند آن) سر جایشان‌اند و این بند فقط خانه فایل‌های تحویلی فاز ۳ را کانن می‌کند. **ستون فایل هیچ تسکی wildcard ندارد** و نگاشت تسک‌به‌فایل این است: قیمت گروهی `JS-P2-T18` ← `BulkPriceEditor.php`، بچ `JS-P2-T53` ← `BulkPriceBatch.php`، CSV ‏`JS-P2-T52` ← `PriceCsv.php`، پیش‌نویس `JS-P2-T61` ← `PriceDraft.php`، SKU ‏`JS-P2-T59` ← `SkuGovernance.php` و سقف کوپن و گارد قیمت `JS-P2-T56` ← `CouponCapGuard.php` + `MetaCapGuard.php`؛ نقش `JS-P2-T21` و `JS-P0-T41` ← `ShopManagerRole.php` + `CapabilityMatrix.php` و meta-cap ‏`JS-P2-T55` ← `MetaCapGuard.php`؛ ادمین `JS-P2-T19` ← `NotificationHooks.php` + `OrderNotificationSettings.php`، تغییر تماس `JS-P2-T57` ← `src/Options/ContactChangeGuard.php` و تأیید ایمیل `JS-P2-T60` ← `src/Notifications/TestEmailConfirmation.php`؛ رسانه `JS-P2-T11` ← `src/Meta/AttachmentGate.php` + `src/Options/LogoUpload.php` + `SvgSanitizer.php` و نماد `JS-P2-T44` ← `src/Meta/TrustBadgeExtractor.php` (مسیر تحویلی ADR-028)؛ خانه `JS-P5-T04` ← فایل‌های `template-parts/home/` همین درخت و تک‌محصول `JS-P5-T23` ← فایل‌های `template-parts/product/` همین درخت. wildcardهای باقی‌مانده هم نام‌دارند و ستون فایل هیچ تسکی wildcard ندارد: DTO فاز ۰ (`JS-P0-T27`) ← فایل‌های نام‌دار `src/Contracts/DTO/` به‌ازای هر DTO جدول `00/04 §4` (`BrandDTO.php`، `PriceDTO.php`، `BadgeDTO.php`، `ImageDTO.php`، `ProductSummaryDTO.php`، `ProductCardDTO.php`، `ProductDetailDTO.php`، `CategoryDTO.php`، `MegaMenuDTO.php`، `ArticleCardDTO.php`، `FacetDTO.php`، `ChipDTO.php`، `SearchResultDTO.php`، `CollectionResultDTO.php`، `OrderItemDTO.php`، `OrderTotalsDTO.php`، `TimelineEventDTO.php`، `OrderDTO.php`، `ShippingQuoteDTO.php`، `CartItemDTO.php`، `CartDTO.php`، `StateDTO.php`، `ToggleDTO.php`)؛ نشست `JS-P0-T36` ← `SessionStore.php` و `SessionLifecycle.php` و `LegacyCartMigration.php`؛ سفارش `JS-P0-T37` ← فایل‌های نام‌دار `src/Orders/` همین درخت؛ نقش `JS-P0-T41` ← `ShopManagerRole.php` و `CapabilityMatrix.php`؛ CSS/JS فاز ۸ (`JS-P8-T16`) ← فایل‌های نام‌دار `assets/css/` و `assets/js/` همین درخت؛ تست‌ها فقط `*.spec.ts` نام‌دار همین درخت‌اند (`header.spec.ts`، `ShellMobileTest.spec.ts` و visual/integration بالا). wildcard تازه در ستون فایل تسک شکست `plan-consistency` است و تعویق «در نخستین ویرایش» دیگر وجود ندارد. **ماژول منبع در برابر باندل تحویلی JS:** فایل‌های نام‌دار `assets/js/` بالا ماژول منبع‌اند و هر کدام جدا enqueue نمی‌شود؛ باندل تحویلی هر مسیر فقط خروجی entry همان مسیر در manifest enqueue فاز ۱ است (`main` و `navigation` در همه مسیرها و entry مسیرمحور همان صفحه) و بودجه وزن JS مسیر README §۷ روی gzip همان باندل تحویلی سنجیده می‌شود، نه جمع ماژول‌های منبع و نه فایل منفرد؛ ماژول منبع تازه بدون entry و بدون به‌روزرسانی این درخت در همان PR وارد پلن نمی‌شود. همین تمایز برای CSS است: `tokens.css` و `reset.css` و `fonts.css` منبع‌اند و خروجی تحویلی هر مسیر در بودجه CSS همان مسیر شمرده می‌شود.

## ۴. بوت، هوک و کش
- بوت تنبل: سرویس فقط در زمینه خودش (admin/front/REST/cron) لود می‌شود؛ `functions.php` فقط autoload + Bootstrap.
- **Text domain و ترجمه (قفل):** دامنه قالب فقط `jaamstore` و دامنه core فقط `jaamstore-core` است؛ قالب با `load_theme_textdomain('jaamstore', get_template_directory().'/languages')` روی `after_setup_theme` و core با `load_plugin_textdomain('jaamstore-core', false, dirname(plugin_basename(__FILE__)).'/languages')` روی `plugins_loaded` لود می‌شود و هر دو پوشه `languages/` در درخت §۳ با `README.md` و کاتالوگ `jaamstore.pot`/`jaamstore-core.pot` و `fa_IR.po` و `fa_IR.mo` تعریف شده‌اند؛ وضعیت جاری فاز ۱ این است که هر دو سمت فقط `README.md` دارند و کاتالوگ ترجمه هنوز وجود ندارد، پس رشته‌ها فارسی مبدأند و ترجمه دوم ممکن نیست و این شکاف با مالک توسعه‌دهنده قالب و core و تصمیم پیش از جلسه G1 (ساخت کاتالوگ یا تعویق ثبت‌شده با مهلت تازه) تعیین‌تکلیف می‌شود و ساخته‌شده ادعا نمی‌شود. هر رشته کاربررو فقط با `__()`/`esc_html__()` و همان دامنه خودش چاپ می‌شود و grep رشته فارسی بیرون این توابع در کد قالب/core شکست CI است؛ دامنه سوم وجود ندارد.
- **پشتیبانی قالب از ووکامرس (قفل):** `inc/Setup/ThemeSetup.php` روی `after_setup_theme` دقیقاً `add_theme_support('woocommerce')` را اعلام می‌کند تا overrideهای `woocommerce/` قالب شناخته شوند؛ پشتیبانی گالری وو (`wc-product-gallery-zoom` و `-lightbox` و `-slider`) اعلام نمی‌شود، چون گالری تک‌محصول رندر اختصاصی قالب است و asset گالری وو نباید لود شود. تست G1 هر دو را assert می‌کند.
- **ثبت REST (قفل):** همه routeهای جدول `00/04 §5` فقط در `src/Api/RestBootstrap.php` و فقط روی هوک `rest_api_init` با `register_rest_route('jaamstore/v1', …)` ثبت می‌شوند؛ `register_rest_route` بیرون آن فایل/هوک با grep معماری CI رد می‌شود.
- هوک‌های ایندکس فقط فهرست بسته `00/04 §2` است (محصول/واریانت/حذف و زباله/term/attribute/موجودی/متای قیمت) و این سند نام دوم یا نمونه‌ای ندارد؛ همه idempotent و هم‌ادغام‌شونده در همان درخواست‌اند. Action Scheduler فقط برای **dedupe زمان‌بندی** کارهای پس‌زمینه (unique action) به کار می‌رود، نه به‌عنوان صف یا منبع حقیقت دامنه؛ وضعیت کار همیشه در DB core است و در نبود AS، WP-Cron + قفل همان قرارداد را اجرا می‌کند.
- کش: object cache برای DTO/مگامنو/آپشن با کلید نسخه‌دار (`jaam:v{schema}:{...}`) و invalidation روی ذخیره مرتبط؛ transient فقط برای داده قابل بازسازی؛ کش صفحه نباید session/سبد/قیمت روزانه را کهنه کند (header شمارنده‌ها از REST/state می‌آید، نه HTML کش‌شده).
- لاگ ساخت‌یافته با سطح و شناسه همبستگی؛ بدون داده شخصی در لاگ (`05 §6`).

## زیرخروجی و نقطه وارسی تسک‌های ۱٫۰ این سند (مهار چتری README §۵)

هر تسک ۱٫۰ روز-نفر این سند دو زیرخروجی برشمرده دارد؛ عبور از نصف سقف بدون زیرخروجی اول یعنی توقف و شکستن تسک با شماره ترتیبی تازه انتهای فاز ۰ و بازمحاسبه README §۱۱ در همان تغییر، نه ادامه در سقف. مقابله مکانیکی `plan-consistency` بودن ردیف هر تسک ۱٫۰ در همین جدول سند مالکش را چک می‌کند.

| تسک | زیرخروجی اول (حداکثر نصف سقف) | زیرخروجی دوم | نقطه وارسی نصف سقف (شاهد) |
|---|---|---|---|
| **JS-P0-T10** | اسکلت قالب فعال‌شونده روی WP واقعی بدون fatal | اسکلت core و بوت مشترک با چک نسخه سازگار | نقطه وارسی نصف سقف: فعال‌سازی قالب تنها روی WP واقعی سبز |
| **JS-P0-T18** | فهرست انحراف ساختار واقعی از سند §۳ با مسیر هر انحراف | رفع انحراف‌ها یا به‌روزرسانی سند و مقابله دوباره صفر انحراف | نقطه وارسی نصف سقف: فهرست انحراف کامل با مالک هر مورد |
## تسک‌های اتمی
خروجی فاز ۰ هر تسک فقط برچسب آن (`contract`/`spike`/`probe`) است؛ پیاده‌سازی تولیدی در «فاز مالک پیاده‌سازی» انجام و فقط همان‌جا در پیشرفت شمرده می‌شود.
| ID | وابستگی | فایل‌ها | پذیرش | تست | نوع | فاز مالک پیاده‌سازی | برآورد (روز-نفر) | گیت بستن | نقش مالک |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| JS-P0-T09 | JS-P0-T08 | `plan/00-discovery-and-architecture/08-decisions-risks-and-traceability.md` | Given تصمیم core، When ADR ثبت شود، Then جایگزین و ریسک ردشده مستند است | بازبینی G0 | contract | فاز ۱ | ۰٫۵ | G0 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T10 | JS-P0-T09 | اسکلت قالب+core | Given WP واقعی، When هر دو فعال شوند، Then بدون خطا و با نسخه سازگار بوت می‌شوند | پروب WP واقعی `06 §4` | probe | فاز ۱ | ۱ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T11 | JS-P0-T10 | `inc/Setup/ClassicMode.php` | Given هر post type و صفحه widgets، When ویرایش باز شود، Then `use_block_editor_for_post_type` و `use_block_editor_for_post` و `use_widgets_block_editor` هر سه `false` و TinyMCE کلاسیک است و بلوک نیست | تست یکپارچه + E2E ادمین | contract | فاز ۱ | ۰٫۵ | G0 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T12 | JS-P0-T10 | `inc/Bootstrap.php` | Given core غیرفعال، When خانه/فروشگاه باز شود، Then degrade بدون fatal + هشدار ادمین | پروب degrade در CI | probe | فاز ۱ | ۰٫۵ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T13 | JS-P0-T10 | Bootstrap core | Given Woo غیرفعال، When سایت باز شود، Then مجله/برگه سالم و فروشگاه پیام واضح دارد | پروب بدون Woo | probe | فاز ۱ | ۰٫۵ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T14 | JS-P0-T10 | `inc/Setup/Enqueue.php` | Given فرانت، When assetها لود شوند، Then CSS/JS وو و گوتنبرگ نیست و بودجه پاس است | تست enqueue + بودجه | probe | فاز ۱ | ۰٫۵ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T15 | JS-P0-T10 | `src/Contracts/` | Given قالب، When داده بخواهد، Then فقط از interface core می‌گیرد (grep جدول ایندکس در قالب=صفر) | معماری‌تست/grep | contract | فاز ۱ | ۰٫۵ | G0 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T16 | JS-P0-T10 | `src/Support/Cache.php` | Given تغییر محصول، When ذخیره شود، Then کش مرتبط باطل و بقیه سالم است | تست یکپارچه کش | probe | فاز ۱ | ۰٫۵ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T17 | JS-P0-T11 | `editor-style.css` | Given TinyMCE، When مقاله نوشته شود، Then وزیرمتن RTL و خروجی فرانت هم‌خوان است | اسکرین‌شات ادمین/فرانت | contract | فاز ۷ | ۰٫۵ | G0 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T18 | JS-P0-T10، JS-P0-T11، JS-P0-T12، JS-P0-T13، JS-P0-T14، JS-P0-T15، JS-P0-T16، JS-P0-T17 | همین سند | Given ساختار واقعی، When با سند مقایسه شود، Then انحراف صفر یا سند به‌روز است | چک‌لیست G1 | contract | فاز ۱ | ۱ | G0 (فقط قفل قرارداد؛ بستن واقعی: تعویق تا G1، در G0 بسته نیست) | توسعه‌دهنده ارشد وردپرس |

## ریسک‌ها
- فروشنده core را نصب نکند ⇒ degrade دائمی: بسته نصب یک‌جا + هشدار پایدار + راهنمای آنبوردینگ (`07 §6`).
- تداخل افزونه سئو/کش/امنیت با REST و permalink ⇒ ماتریس سازگاری در `06 §4` و تست روی استیجینگ واقعی.
- dequeue بیش‌ازحد استایل Woo، صفحه پرداخت درگاه را بشکند ⇒ مسیر پرداخت آنلاین از dequeue مستثناست و تست جدا دارد.

## گیت
**G0** فقط قفل قرارداد تسک‌های `contract` این سند (JS-P0-T09، JS-P0-T11، JS-P0-T15، JS-P0-T17) و قفل مرز و قفل قرارداد JS-P0-T18 است؛ JS-P0-T18 در G0 بسته نیست و بستن واقعی‌اش تعویق تا **G1** است. **G1** برای تسک‌های `probe` آن (JS-P0-T10، JS-P0-T12، JS-P0-T13، JS-P0-T14، JS-P0-T16) روی WP واقعی؛ یال میان این دو دسته نرم/اطلاعاتی است (README §۵).
