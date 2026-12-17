# فاز ۱ گام ۱ — اسکلت قالب + حالت کلاسیک + HPOS در core (Builder A)

تاریخ: 2026-12-17. برنچ `muse-edite` روی فاز ۰ کامیت `1fce721` (پایه `1190b55`). بدون کامیت/پوش.
سند حاکم: `plan/01-phase-1-foundation-and-design-system/01-theme-scaffold-and-classic-mode.md` + `plan/README.md` + `plan/phase0-execution/wp-woo-contracts.md` و `architect-ux.md`.

> **G0 همچنان RED است و پاس ادعا نمی‌شود:** امضاهای نام‌دار، دفتر تصمیم فروشنده (ردیف‌های ۱۲/۱۴ پیش از فاز ۱ با امضای فروشنده)، required check و اجرای واقعی PR، روز-نفر واقعی فاز ۰ و شواهد/دسترسی مهاجرت بازند. اجرا طبق دستور رضا ادامه یافت؛ این موارد مالک‌اند و جعل نشدند.

## فایل‌های این برش (مالکیت Builder A)

- قالب: `style.css`، `rtl.css`، `screenshot.png`، `functions.php`، `index.php`، `assets/images/favicon.svg`، `inc/Bootstrap.php`، `inc/Setup/{ThemeSetup,ClassicMode,Enqueue,WooCompat}.php`
- core: `wp-content/plugins/jaamstore-core/jaamstore-core.php` (فقط فایل اصلی؛ هیچ `src/` دامنه‌ای در این گام ساخته نشد)
- تست: `tests/php/Step1ScaffoldTest.php`
- دست‌نخورده طبق مالکیت: `assets/css/*` (Builder B — فقط سیم‌کشی enqueue/editor-style)، `inc/UI/*` و `template-parts/ui/*` (Builder C). نکته یکپارچه‌سازی: Builder B در حین کار به `Enqueue.php` افزوده‌های route-CSS/admin/font-preload اضافه کرد؛ حفظ شدند و sweep بلوکی روی همان فایل سوار شد.

## تسک‌به‌تسک

| تسک | وضعیت | شاهد |
|---|---|---|
| JS-P1-T01 اسکلت قالب | انجام‌شده | هدر کامل style.css (نام «جم استور»، 1.0.0، Requires 7.2/PHP 8.4، `Requires JaamStore Core: >=1.0 <2.0`، WC 11.3.2)، rtl.css فقط اصلاح جهت، screenshot.png، favicon هش‌برابر رفرنس (`79a1651a…` هر دو). فعال‌سازی زنده پایین. |
| JS-P1-T02 گارد+Autoloader+Bootstrap | انجام‌شده | functions.php فقط گارد نسخه (پیام فارسی، بدون fatal) + PSR-4 `JaamStore\`→`inc/` + `Bootstrap::boot()`؛ نحو PHP 7.4 در هر دو فایل بوت‌استرپ (تست توکن PHP8). Bootstrap: فرانت همیشه، هوک‌های ادمین فقط `is_admin()`؛ degrade بدون core/وو با هشدار فارسی؛ سازگاری core از هدر با `get_file_data()` خوانده می‌شود. |
| JS-P1-T03 ThemeSetup | انجام‌شده | title-tag+جداکننده `\|`، post-thumbnails، html5 (script/style)، custom-logo، woocommerce بدون گالری، ۴ فهرست، ۳ سایز اصلی + ۳ مشتق fallback ‏320/640/960؛ هیچ پشتیبانی بلوکی. پروب زنده PASS همه. |
| JS-P1-T04 بستن Block Editor | انجام‌شده | `use_block_editor_for_post_type/post` + `gutenberg_can_edit_post` ← false اولویت ۱۰۰؛ محصول وو 11.3.2 فیلتر جدا ندارد (قرارداد سند) و از همان مسیر بسته است؛ پروب زنده post/page/product و خود محصول false. |
| JS-P1-T05 ویجت/Site Editor/الگوها | انجام‌شده (کد)؛ ناوبری دستی منو در گیت | `use_widgets_block_editor` false (پروب PASS)، بدون theme.json/templates/parts، حذف منوهای site-editor/wp_block/wp_template(_part)، مسدودسازی مستقیم `site-editor.php` و edit/post-new انواع بلوکی با wp_die فارسی ۴۰۳، حذف core-block-patterns و block-directory. اسکرین‌شات ادمین/ناوبری دستی = شاهد گیت G1 (انجام نشده، ادعا نمی‌شود). |
| JS-P1-T06 Dequeue فرانت | انجام‌شده | لیست صریح + خانواده‌های per-block ‏(wp-block-library/wc-blocks-style/wc-blocks-packages-style و اسکریپت‌های wp-block-/wc-blocks-/wc-cart-block-/wc-cart-checkout-/wc-checkout-block-) با sweep در wp_enqueue_scripts:999، wp_print_styles:9999 و wp_footer:19 (deregister ثبت‌شده‌ها، چون وابستگی‌ها dequeue را برمی‌گرداندند). زنده: `/`،`/shop/`،`/cart/` هر سه ۲۰۰ و ارجاع بلوکی ۰؛ `wc-cart-js` و `woocommerce-js` روی سبد حاضر. order-pay/checkout زنده اسکن نشد (checkout ریدایرکت ۳۰۲ سبد خالی) — در گیت با سبد پر اسکن شود. |
| JS-P1-T07 TinyMCE فارسی | سیم‌کشی انجام‌شده؛ فایل CSS مال Builder B | `add_editor_style('assets/css/editor-style.css')` فقط اگر فایل هست (زنده: editor_styles شامل همان URL شد چون B فایل را ساخت)، ردیف دوم باز (`wordpress_adv_hidden=false`)، directionality=rtl، دکمه‌های formatselect/forecolor/pastetext/… پروب ادمین PASS. مقایسه بصری ادیتور/فرانت = گیت. |
| JS-P1-T08 HPOS فقط در core | انجام‌شده | grep قالب `declare_compatibility`=۰، فایل اصلی core=دقیقاً ۲ (`custom_order_tables` true، `cart_checkout_blocks` false، `__FILE__`، `before_woocommerce_init`). زنده: FeaturesController ‏`compatible:["jaamstore-core/jaamstore-core.php"]` برای HPOS و `incompatible:["cart_checkout_blocks"]`. HPOS روشن بود؛ سفارش آزمایشی با API وو ساخته/خوانده/حذف شد (id 39). HPOS خاموش تست نشد (تغییر حالت مهاجرت می‌خواهد) و مسیر سفارش core هنوز وجود ندارد (فاز ۶) — هر دو در گیت. |
| JS-P1-T09 قرارداد دسترسی سفارش | قرارداد+grep؛ فایل‌های src/Orders ساخته نشد | قالب هیچ `wc_get_order`/`WC_Order_Query` ندارد (تست خودکار). فایل‌های `src/Orders/*` مال فاز ۶ و بیرون مالکیت این برش‌اند؛ قانون لینت CI هنوز نیست — باز، مالک core/CI. |
| JS-P1-T10 تسویه دوحالته | اسکلت تصمیم انجام‌شده | `WooCompat`: سبد فقط `[woocommerce_cart]`؛ حالت ۱ پیش‌فرض فرم سفارشی از اکشن `jaamstore_render_inquiry_checkout` (فاز ۶) و تا آن‌وقت empty-state صادقانه؛ حالت ۲ `[woocommerce_checkout]` صریح در قالب برگه؛ endpointهای order-pay/order-received بر حالت پنل مقدم‌اند؛ دقیقاً یک فرم. فیلتر `jaamstore_checkout_mode` با whitelist (مقدار نامعتبر→inquiry، تست‌شده). overrideهای woocommerce/ و مقابله @version مال فاز ۵/۶ — انجام نشده. |
| JS-P1-T11 بدون وو/محتوای بلوکی/multisite | انجام‌شده (به‌جز multisite زنده) | core بدون `Requires Plugins` (تعارض با 00/02 §2 که آن هدر را می‌گوید؛ حکم صریح سند گام ۱ §3.2 برنده شد و اینجا ثبت است — نیازمند ADR/اصلاح 00/02). زنده: core خاموش→خانه ۲۰۰؛ وو خاموش→خانه ۲۰۰ بدون Fatal. محتوای بلوکی قدیمی سبد خوانا رندر و asset بلوکی‌اش sweep شد. گارد multisite در activation (deactivate همان دامنه + wp_die فارسی، صفر ساخت) و تبدیل پس از فعال‌سازی (plugins_loaded بی‌سرویس + admin_init غیرفعال‌سازی) کد شده ولی روی شبکه واقعی تست نشد — گیت. |
| JS-P1-T12 پاک‌سازی wp_head | انجام‌شده | فقط لیست صریح: emoji، oEmbed discovery/host، generator. RSS/canonical دست‌نخورده. |
| JS-P1-T13 خودکارسازی ماتریس | جزئی (قابل تعویق) | PHPUnit قراردادهای ایستا + پروب‌های زنده این گزارش؛ خودکارسازی کامل ۹ سطر در CI هنوز نیست (وابسته JS-P0-T49/T52). اجرای دستی ماتریس در گیت G1 می‌ماند. |
| JS-P1-T14 ADR کوتاه | همین گزارش + بند ۵ سند گام | Classic نه Hybrid، تسویه دوحالته، HPOS در core — دلیل/پیامد در سند گام ۱ §۵ قفل است؛ بازبینی دوم انجام نشده. |

## شواهد تست

- PHP قابل‌حمل 8.4.23: `php -l` همه فایل‌های برش سبز.
- PHPUnit: اجرای کامل مجموعه در پایان کار `OK (59 tests, 445 assertions)` (شامل تست‌های Builder B/C هم‌زمان؛ سهم این برش `Step1ScaffoldTest` ‏۱۱ تست). اجرای نخست برش تنها: ۱۲ تست/۱۰۷ assert سبز.
- زنده روی `~/workspace/wordpress-test` با مارکر `/tmp/jaam-live-owner` و بکاپ DB پیش از تست (`~/workspace/wordpress-test/jaam-step1-pretest-backup.sql`، ‏465549 بایت): WP 7.2 ‏(db_version 64486)، Woo 11.3.2، HPOS روشن. قالب+core فعال شدند؛ پروب‌ها: فیلترهای کلاسیک، فهرست‌ها، سایزها، پشتیبانی‌ها، HPOS، حالت تسویه، dequeue، TinyMCE ادمین — PASS (دو FAIL نخست پروب TinyMCE به‌خاطر کانتکست غیرادمین CLI بود؛ با WP_ADMIN PASS شد).
- HTTP: `/`،`/shop/`،`/cart/` ‏۲۰۰ و صفر ارجاع بلوکی پس از sweep فوتر؛ `/checkout/` ‏۳۰۲ (سبد خالی). نکته محیط: opcache وب‌سرور تستی کهنه می‌ماند و پس از ویرایش PHP ری‌استارت لازم شد.
- بازگردانی: DB از بکاپ برگشت، سیم‌لینک قالب قبلی (`~/workspace/jaamstore-theme`) و حذف سیم‌لینک core، متای ارثی `_jaam_*` پاک شد (۵۰ ردیف، بعد ۰)، خانه پس از بازگردانی ۲۰۰، مارکر حذف شد. (در میانه کار سرویس ری‌استارت شد و مارکر/بکاپ /tmp پرید؛ بکاپ داخل پوشه WP تستی سالم بود و مارکر دوباره گرفته شد.)

## نیازهای یکپارچه‌سازی / بازها

1. Builder B: `editor-style.css` و CSSهای route ساخته شدند و enqueue شدند؛ فونت Variable هنوز نیست (preload گارد دارد) — JS-P1-T41.
2. Builder C/فاز ۶: قالب برگه سبد/تسویه باید `WooCompat::render_cart()/render_checkout()` را صدا بزند و فرم حالت ۱ روی `jaamstore_render_inquiry_checkout` بنشیند؛ پنل فاز ۲ حالت را با فیلتر `jaamstore_checkout_mode` بدهد.
3. تعارض سندی: هدر `Requires Plugins: woocommerce` در 00/02 §2 در برابر حکم degrade سند گام ۱ §3.2 — ADR یا اصلاح 00/02 لازم است.
4. گیت G1: ناوبری/اسکرین‌شات ادمین، اسکن checkout/order-pay با سبد پر، HPOS خاموش، multisite واقعی، مقایسه بصری TinyMCE، خودکارسازی ماتریس در CI، قانون لینت دسترسی سفارش.
5. G0 مالک همچنان RED (بالا)؛ هیچ‌کدام با این برش بسته نشد.
