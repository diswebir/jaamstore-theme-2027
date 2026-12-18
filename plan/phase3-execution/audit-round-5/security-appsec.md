# ممیزی دور ۵ فاز ۳ — امنیت/AppSec (خصمانه، لاغر)

- مبنا: HEAD `46ec8c3`؛ `fix-round-4/STATUS.md`.
  U1 (HEAD) و U2 (آرشیو کلاسیک) بسته‌اند: زندهٔ دودویی هر دو
  0/31 و پروب کامل 101 PASS / 0 FAIL را قبول دارم و دوباره
  نمی‌زنم. اما دورزدن تازه از خودِ HTML کلاسیک است — بدتر از
  اوراکل: قیمت، متنِ آشکار صفحه است.

## نمره و رأی

**نمره: 8.5/10 — رأی تکمیل فاز ۳ از منظر امنیت: خیر.**
بستن هر دو اوراکل واقعی است، ولی مهمان امروز قیمت دقیق
استعلامی را بدون هیچ جست‌وجوی دودویی در صفحهٔ فروشگاه و
تک‌محصول می‌خواند؛ رأی مثبت نمی‌دهم.

## نقص‌های اثبات‌شدهٔ تازه

### V1 — بحرانی: قیمت استعلامی در HTML کلاسیک و JSON-LD آشکار است

قالب موقت آرشیو/تک‌محصول حلقهٔ کلاسیک وو را رندر می‌کند
(`woocommerce/archive-product.php` ← `content-product`؛
`single-product.php` ← `content-single-product`) و قالب
قیمتیِ وو را override نکرده است. زنجیرهٔ وو پین‌شده:
`woocommerce_template_loop_price` روی
`woocommerce_after_shop_loop_item_title:10` و
`woocommerce_template_single_price` روی
`woocommerce_single_product_summary:10`
(`wc-template-hooks.php:111,153`) ←
`$product->get_price_html()` (`templates/single-product/price.php:25`)
که تنها نقطهٔ فیلترش `woocommerce_get_price_html` است
(`abstract-wc-product.php:2149`). در کل `wp-content/`
(پلاگین+قالب) هیچ هوکی روی `woocommerce_get_price_html`،
`woocommerce_structured_data_product` یا
`woocommerce_available_variation` نیست (grep صفر؛ manifest
نگهبان هم ردیفی ندارد) و هیچ output-buffer اسکرابی هم نیست.
پس محصول استعلامیِ قیمت‌دارِ §۳.۱۱ (فیکسچر زنده: lookup با
765432109 و حضور baseline در حلقه) در `/shop/` و صفحهٔ
تک‌محصول قیمت قالب‌بندی‌شده را چاپ می‌کند؛ افزون بر آن
`WC_Structured_Data::generate_product_data` روی
`woocommerce_single_product_summary:60` offers با
`price` دقیق را در JSON-LD فوتر می‌گذارد
(`class-wc-structured-data.php:42,380,552`) و واریانت‌ها هم
`price_html` را در `data-product_variations` می‌دهند.
پروب زنده این سطح را نمی‌سنجد: اوراکل کلاسیک فقط حضور/غیاب
`post-{id}` را می‌بیند و grep عددی قیمت فقط روی RSS است —
برای همین 101 PASS این نشت را ندیده است. موکول‌کردن به
قالب فاز ۵ هم، به همان دلیل پذیرفته‌شدهٔ U2، درِ باز امروز
را نمی‌بندد؛ §۳.۱۱ تست ۳ جست‌وجوی عددی روی «HTML فروشگاه و
تک‌محصول» را صریحاً سطح پذیرش همین فاز می‌داند.

اصلاح: در نگهبان (manifest، PHP_INT_MAX، ویرایشگر مستثنا
فقط اگر پلن بگوید — حکم §۳.۱۱ حذف برای همه است):
`woocommerce_get_price_html` برای استعلامی/غیرعمومی خالی یا
برچسب استعلامی؛ `woocommerce_structured_data_product`
حذف `offers` استعلامی؛ `woocommerce_available_variation`
خنثی‌سازی `price_html`/قیمت واریانتِ والد استعلامی. تست
زنده: grep همهٔ شکل‌های عدد قیمت فیکسچر روی `/shop/`،
تک‌محصول و JSON-LD آن = صفر، محصول عمومی دست‌نخورده.

### V2 — بالا: سطح‌های ثانویهٔ بومی هنوز اوراکل‌اند (ویجت/شورت‌کد)

اصلاح U2 صریحاً «secondary queries untouched» است، ولی دو
سطح ثانویهٔ پشتیبانی‌شدهٔ امروز همان قیمت را می‌دهند:
(۱) ویجت فیلتر قیمت وو در ناحیهٔ ابزارک کلاسیکِ رندرشدهٔ
قالب (`sidebar-shop.php` ← `jaamstore-widgets`):
`get_filtered_price()` مستقیم
`SELECT min(min_price), MAX(max_price)` روی
`wc_product_meta_lookup` می‌زند
(`class-wc-widget-price-filter.php:151-193`) و کران‌ها را
با گردکردن step=10 در HTML اسلایدر چاپ می‌کند (`:92-113`)؛
نگهبان هیچ هوکی روی `woocommerce_price_filter_sql` یا
`woocommerce_price_filter_widget_{min,max}_amount` ندارد.
مهمان با جستجو/دسته مجموعه را به استعلامی + یک محصول معلوم
ارزان محدود می‌کند و کران بالا = قیمت استعلامی (تا ۱۰ تومان).
(۲) شورت‌کد `[products]` روی هر برگه: `orderby` از
`$_GET` خوانده می‌شود (`class-wc-shortcode-products.php:183`)
و `get_catalog_ordering_args('price…')` کلاز مرتب‌سازی روی
lookup را برای کوئری ثانویه مسلح می‌کند
(`class-wc-query.php:808-812`)؛ نگهبان فقط کوئری اصلی را
مسلح می‌کند، پس `?orderby=price-desc` رتبهٔ استعلامی کنار
قیمت‌های معلوم را می‌دهد. ویجت محصولات با orderby=price
هم همین رتبه را روی `_price` می‌دهد
(`class-wc-widget-products.php:162-166`).

اصلاح: حذف پیش‌کوئری استعلامی+hidden به هر کوئری محصولی که
مرتب‌سازی/فیلتر قیمتی دارد تعمیم یابد (نه فقط main)، و
`woocommerce_price_filter_sql` همان حذف را بگیرد؛ تست زندهٔ
هر سه سطح بالا.

## Remaining

- اجرای زندهٔ V1/V2 پس از اصلاح (زنجیرهٔ سورس کامل است؛
  ماتریس فعلی HTML کلاسیک و ویجت/شورت‌کد را نمی‌زند).
- پذیرفته‌های قبلی بی‌تغییر: فیلتر افزونه با `PHP_INT_MAX`
  بعد از نگهبان؛ عنوان قلم حذف‌شده در پیام سبد.
