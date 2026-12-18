# اصلاح دور ۲ فاز ۳ — A امنیت (R1–R6، R9)

- مبنا: HEAD `af93a88`، گزارش `audit-round-2/security-appsec.md`
  کامل خوانده شد. مالکیت فقط
  `wp-content/plugins/jaamstore-core/src/Security/StoreApiPriceGuard.php`
  + تست تازه `tests/php/Phase3Fix2ATest.php` + همین گزارش.
  تست زنده/کامیت/پوش نشد؛ `refrence/` و BUILD-STATE و
  WATCHDOG دست نخورد. قیمت حمله 987654321، مقدار متفاوت
  تأمین‌کننده 800000000.
- تست خصمانه اول نوشته و قرمز واقعی دیده شد (۷ از ۸ تست
  شکست، فقط رگرسیون محصول عمومی سبز بود)، بعد اصلاح.

## R1 بحرانی — حروف بزرگ route

هر سه دامنه `rest_post_dispatch` بی‌حساسیت به حروف شدند
(`#^/wc/store/v\d+(/|$)#i`، کاتالوگ خودمان، abilities):
`/WC/STORE/V1/products/5` و `/Wc/Store/v1/...` و روت
بزرگ‌حرف کاتالوگ در تست قیمت را null می‌کنند، محصول
hidden با روت بزرگ‌حرف 404 می‌شود. زیرمسیرهای batch هم
چون `rest_post_dispatch` به‌ازای هر زیر‌درخواست با همان
route ارسالی آتش می‌شود، با همین پرچم `i` پوشیده‌اند.

## R2 بالا — `wp/v2/product` و search مهمان

روی لایهٔ درست هسته بسته شد (نه گسترش دامنهٔ
`rest_post_dispatch`؛ قرارداد تست موجودِ عبور دست‌نخوردهٔ
آن دامنه حفظ شد):

- `rest_prepare_product` / `rest_prepare_product_variation`
  (`guardCorePrepare`، `PHP_INT_MAX`): محصول استعلامی
  برای همهٔ نقش‌ها متن قیمت را از title/content/excerpt و
  هر رشتهٔ دیگر از دست می‌دهد، متای مترادف/عددی ناشناخته
  حذف، `price_range` و کلیدهای مترادف null. محصول
  غیرعمومی (hidden/draft/private) برای بدون
  `edit_products` پوستهٔ خالی است (title/content/excerpt/
  slug/link/guid خالی، meta و `_links` خالی)؛ ویرایشگر
  محصول hidden غیراستعلامی را مثل پیشخوان کلاسیک می‌بیند.
- `rest_product_query` / `rest_product_variation_query` /
  `rest_post_search_query` با همان `guardWcQuery`: فهرست و
  جستجو برای غیر‌ویرایشگر فقط publish و بدون hidden
  (tax + meta، fail-closed).
- `rest_prepare_search_result` (`guardSearchPrepare`):
  عنوان محصول استعلامی پاک، محصول hidden برای مهمان
  title/url خالی، نتیجهٔ وبلاگ دست‌نخورده.

## R3 بالا/متوسط — `content:encoded` خوراک دیدگاه

علاوه بر `comment_text_rss`، فیلترهای `comment_text` و
`get_comment_text` با همان گارد و `PHP_INT_MAX` ثبت شدند؛
قالب‌های RSS2 و Atom دیدگاه `content:encoded` را با
`comment_text()` چاپ می‌کنند و دیدگاه REST هم از
`get_comment_text` رد می‌شود. تصمیم: گارد همه‌جا اعمال
می‌شود نه فقط خوراک (قیمت روی صفحهٔ محصول هم استعلامی
است)؛ دیدگاه روی محصول غیرعمومی متن ندارد، روی وبلاگ
دست‌نخورده. سطوح خوراک قبلی (`the_content_feed`،
`the_excerpt_rss`، `the_title_rss`، `comment_text_rss`،
کوئری خوراک) سر جایشان‌اند و در manifest تست شدند.

## R4 متوسط — خانوادهٔ مترادف + پروب سبز کاذب

- `isPriceKey` خانوادهٔ کامل را می‌شناسد:
  wholesale/quote/unit_rate/margin/cogs/purchase/net/
  retail/markup/profit/landed/commission/rebate (توکن +
  زیررشته برای wholesale/cogs/markup/unitrate، camelCase
  هم). ساقه‌های مبهم bare (supplier/vendor/net/gross/
  base/grand) فقط با مقدار اسکالر؛ namespace شیئی
  `extensions.vendor` کامل null نمی‌شود ولی
  `vendor=800000000` و `supplier.wholesale` می‌شوند.
  امن‌های نام‌دار: `rate`/`tax_rate`/`purchase_note`/
  `net_weight`/`gross_weight`/`total_sales`/
  `discount_type` (`unit_rate` امن نیست).
- متا به‌جای مترادف‌شماری allowlist شد: در
  `meta_data` (wc/v3 و wc/v1 و گرهٔ Store) و `meta`
  انجمنی (wp/v2 و افزونه‌ای) هر ردیف با کلید قیمت‌نما یا
  مقدار عددی/پولی ناشناخته حذف می‌شود، مگر allowlist
  صریح (`_jaam_price_mode`، `_sku`، `_stock`، ابعاد،
  شمارنده‌های وو و…​) یا متن ساده (`costume_size=XL`
  می‌ماند). مقدار حذف‌شده برای پاک‌سازی متن توضیحات هم
  جمع می‌شود.
- extensions و سطح بالای گرهٔ خنثی‌شده و DTO کاتالوگ:
  هر عدد ناشناخته (کلید اختراعی با مقدار تأمین‌کننده)
  null می‌شود؛ شمارنده‌های نام‌دار (`rating_count` و…)
  می‌مانند. مقادیر extensions قبل از null شدن جمع
  می‌شوند تا کپی متنی مقدار متفاوت در description هم
  پاک شود.
- پروب T34 همان خانواده را می‌بیند: `probeUnknownMetaKeys`
  برای هر هشت کلید ممیزی قرمز است و
  `probeUnknownPriceKeys` علاوه بر مترادف‌ها، عدد
  ناشناختهٔ داخل extensions را هم پرچم می‌زند؛ پیمایش
  iterative با بودجهٔ گره است (عمق >۳۲ کور نیست و تمام
  شدن بودجه خودش قرمز است). کلیدهای امن نام‌دار سبز
  می‌مانند. سبز کاذب تمام شد.

## R5 متوسط — امضای گره fail-closed

- هر گرهٔ id‌دار با هر سطح اسکالر قیمت‌نما محصول است:
  `{id,price}`، `{id,amount}`، `{id,wholesale}` خنثی/
  حذف می‌شوند؛ گرهٔ ترم (id/name/count) دست‌نخورده.
- هر `price_range` بی‌قید null است، مگر شکل استاندارد
  `prices.price_range` محصول استعلامی که با مقدارهای
  null حفظ می‌شود؛ collection با id (`{id:77,…}`) محصول
  ناشناخته و fail-closed حذف، collection با خواهر
  `price` هم range و هم خواهرهای قیمت‌نما را از دست
  می‌دهد، شمارش‌ها می‌مانند. کانتینر واقعی `prices`
  محصول عمومی (price+regular+sale) دست‌نخورده است.
- سبدِ قلم‌حذف‌شده: extensions (`cart_wholesale`،
  `grand`، عدد اختراعی) و کلیدهای اسکالر قیمت‌نمای سطح
  سبد هم خنثی می‌شوند؛ `tax_lines.rate=10%` می‌ماند.
- گرهٔ تسویه‌مانند totals-only با مبلمان قوی سبد
  (needs_payment/items_count/order_id و…) بدون items هم
  خنثی می‌شود؛ ورودی coupon/fee (totals بدون مبلمان)
  در سبد عمومی دست‌نخورده می‌ماند (تست رگرسیون).
- عمق >۳۲: زیر‌درخت کامل null می‌شود (متن قیمت و
  wholesale در عمق ۴۰ در تست نیستند)؛ همین قاعده در
  کاتالوگ، DTO، extensions، رشته‌ها و oEmbed.

## R6 کم/متوسط — شکل متنی فاصله/خط‌تیره/entity

`stripPriceText` علاوه بر شکل‌های قبلی، گروه‌های
فاصله‌دار/خط‌تیره‌دار/نقطه‌ای/زیرخط و entity عددی
ده‌دهی/هگز هر رقم (مخلوط با رقم لفظی، فارسی و عربی)
را با یک گذر regex می‌گیرد: `987 654 321`،
`987-654-321`، `987.654.321`، `&#57;87654321`،
`&#x39;87654321`، `۹۸۷ ۶۵۴ ۳۲۱` همه در تست پاک‌اند.
مقادیر زیر ۱۰۰ (شمارنده/نشانگر) متن را خراب نمی‌کنند.

## R9 کم/متوسط — wc/v1 و Abilities فروشنده

- `woocommerce_rest_prepare_product` (کنترلر v1 و v2)
  با همان `guardWcPrepare` و `PHP_INT_MAX` ثبت شد؛
  شیء WP_Post هم با id حل می‌شود. قیمت استعلامی برای
  فروشنده هم در REST scrub است.
- خروجی ability ‏`woocommerce/products-query` روی
  `rest_post_dispatch` با دامنهٔ بی‌حساسیت به حروف
  scrub می‌شود (`scrubAbilityData`): گرهٔ محصول
  استعلامی/غیرعمومیِ بدون ویرایش قیمت و مترادف و متا را
  از دست می‌دهد، محصول عمومی قیمت استانداردش را نگه
  می‌دارد ولی `wholesale`اش null می‌شود.

## R7 و R8 — بیرون مالکیت، دست نخورد

`RateLimit.php` (سطل IPv4-mapped، انفجار مرزی، سیل ردیف)
و `QueryParams.php` (سقف طول خام فهرست) در
`src/Catalog/`‌اند و مالکیت این تکلیف فقط `src/Security/`
بود؛ هیچ‌کدام را دست نزدم (در همین کلون سازنده‌های موازی
روی Catalog فعال‌اند و هر دو فایل در حال تغییرند).
اصلاح لازم همان متن ممیزی است و باید در گزارش مالک
Catalog دیده شود؛ از داخل نگهبان دور زدن آن‌ها درست نبود.

## تست

- `Phase3Fix2ATest`: ۸ تست خصمانه، سبز.
- نگهبان + همسایه‌ها:
  `--filter 'Phase3Fix2ATest|Phase3CTest|Phase3FixCTest|Phase3ETest'`
  ‏= 43/43 سبز (770 assertion).
- سوئیت کامل PHPUnit: 919 تست، 15458 assertion،
  **۱ شکست نامرتبط** در
  `Phase3FixATest::testPendingQueueClaimBackoffDeadLetterAndCap`
  (`retry` در برابر `not_owner`، ناحیهٔ
  `Catalog/IndexPendingQueue` سازندهٔ موازی)؛ تک‌تست هم
  همان را می‌دهد و ربطی به فایل‌های این تکلیف ندارد.
  یکپارچه‌ساز باید بعد از اتمام سازندهٔ Catalog سوئیت را
  دوباره بگیرد.

## مانده برای اثبات زنده (اجرا نشد، طبق تکلیف)

ماتریس زنده باید این‌ها را روی WP واقعی ببندد: casing
route ‏(Store/کاتالوگ/batch)، `wp/v2/product` و
`wp/v2/search` مهمان (فهرست hidden، تکی استعلامی)،
خوراک دیدگاه RSS2 و Atom با دیدگاه قیمت‌دار
(`content:encoded`)، wc/v1 فروشنده و ability
products-query، و wc/v3 مهمان/مشتری. نام فیلترهای هسته
(`rest_prepare_product`، `rest_product_query`،
`rest_prepare_search_result`، `rest_post_search_query`،
`comment_text`/`get_comment_text`) از قرارداد هستهٔ WP
گرفته شده و در واحد با manifest قفل شده‌اند؛ اثبات نهایی
زنده است.

## تصمیم‌ها و مرزها

- محصول عمومیِ غیراستعلامی در Store/wc/v3 همچنان
  byte-identical عبور می‌کند (قرارداد تست موجود)؛ متای
  تأمین‌کنندهٔ محصول عمومی بیرون ناوردای §۳.۱۱ استعلامی
  ماند و پروب T34 آن را در نمونه قرمز نشان می‌دهد تا
  گیت تصمیم بگیرد. در ability و wp/v2 استعلامی/غیرعمومی
  این مرز سخت‌گیرانه‌تر بسته شد.
- فیلتر افزونه با همان `PHP_INT_MAX` بعد از نگهبان هنوز
  می‌تواند بنویسد؛ سقف ممکن وردپرس است (پذیرفتهٔ ممیزی).
