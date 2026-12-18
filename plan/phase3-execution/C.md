# فاز ۳ — سازنده C: نگهبان نشت قیمت (JS-P3-T33) و پروب هوک (JS-P3-T34)

> **بنر وضعیت (اصلاح دور ۱، 2026-12-18):** این گزارش وضعیت زمان
> نوشتن خودش است؛ گزاره‌های «بدون کامیت/پوش» و «سیم‌کشی لازم» و
> «اثبات زنده انجام نشده» در آن تاریخی‌اند. وضعیت جاری در
> `task-ledger.md` و گزارش یکپارچه‌سازی اصلاح دور ۱
> (`fix-round-1/E-integration.md`) است.

مبنای شروع: تصمیم رضا 2026-12-18 ساعت 10:21 تهران
(`plan/reza-decisions-2026-12-18.md`): کد فاز ۳ فوراً شروع شود، موارد باز
گیت موازی بسته شوند، جلسه/امضا لازم نیست. این گزارش پاس هیچ گیتی را
ادعا نمی‌کند؛ G0/G1/G2 همچنان قرمزند.

قرارداد حاکم: `plan/03-phase-3-dynamic-catalog-and-search-engine/01-woocommerce-dynamic-binding.md`
§۳.۱۱ و مدل تهدید `plan/00-discovery-and-architecture/05-security-threat-model.md`.
مسیر Store API بسته نشده است.

## فایل‌های این سازنده (فقط مالکیت C)

| فایل | خط | نقش |
|---|---:|---|
| `wp-content/plugins/jaamstore-core/src/Security/StoreApiPriceGuard.php` | 1449 | نگهبان + پروب (کلاس `JaamStoreCore\Security\StoreApiPriceGuard`، PSR-4 روی اتولودر عمومی موجود) |
| `tests/php/Phase3CTest.php` | 1084 | تست واحد ساخت‌یافته هر سطح + جستجوی عددی همه‌شکلی |
| `plan/phase3-execution/C.md` | همین فایل | گزارش |

Bootstrap، فایل‌های A/B در `src/Catalog/` و `refrence/` دست نخورده‌اند.
هیچ فایل سقف‌رشدی (`scripts/growth-cap-baseline.json`) تغییر نکرده است؛
فایل تازه نگهبان در مخرج پوشش و خط مبنای رشد باید در یکپارچه‌سازی
شمرده/ثبت شود (کار یکپارچه‌ساز، با دلتای ثبت‌شده در گزارش خودش).
هاردکد شناسه/نامک محصول یا دسته در کد نیست؛ تنها ثابت‌های متنی،
نام‌های بومی ووکامرس/وردپرس (هوک‌ها، ترم‌های visibility، کلیدهای متا)
و فهرست‌های بسته خود پلن‌اند. هیچ سطح ادمین/گوتنبرگی ساخته نشده است.

## سیم‌کشی برای یکپارچه‌ساز (دقیق)

فقط یک خط در bootstrap، بعد از اتولودر و کنار بقیه `register()`ها:

```php
\JaamStoreCore\Security\StoreApiPriceGuard::register();
```

همه هوک‌ها داخل خود کلاس با اولویت/تعداد آرگومان زیر ثبت می‌شوند
(`StoreApiPriceGuard::hookManifest()` همین جدول را برمی‌گرداند و تست
ثبت واقعی هر ردیف را assert می‌کند). اولویت 9999 روی بازنویسی پاسخ
یعنی بعد از فیلترهای عادی افزونه‌ها، تا داده `extensions` آن‌ها هم
پاک شود:

| هوک | نوع | اولویت | آرگومان | متد |
|---|---|---:|---:|---|
| `rest_post_dispatch` | filter | 9999 | 3 | `guardRestPostDispatch` |
| `woocommerce_add_to_cart_validation` | filter | 10 | 6 | `guardAddToCart` |
| `woocommerce_store_api_validate_add_to_cart` | action | 10 | 2 | `guardStoreValidateAddToCart` |
| `woocommerce_cart_loaded_from_session` | action | 10 | 1 | `guardCartLoaded` |
| `woocommerce_store_api_cart_errors` | action | 10 | 2 | `guardCartErrors` |
| `woocommerce_rest_prepare_product_object` | filter | 9999 | 3 | `guardWcPrepare` |
| `woocommerce_rest_prepare_product_variation_object` | filter | 9999 | 3 | `guardWcPrepare` |
| `woocommerce_rest_product_object_query` | filter | 9999 | 2 | `guardWcQuery` |
| `woocommerce_rest_product_variation_object_query` | filter | 9999 | 2 | `guardWcQuery` |
| `oembed_response_data` | filter | 9999 | 4 | `guardOembed` |
| `pre_get_posts` | action | 10 | 1 | `guardFeedQuery` |
| `the_content_feed` | filter | 9999 | 2 | `guardFeedContent` |
| `the_excerpt_rss` | filter | 9999 | 1 | `guardFeedContent` |

## مکانیزم هر سطح (طبق §۳.۱۱)

- **Store API محصول/فهرست/واریانت/batch/خطا:** بازنویسی روی
  `rest_post_dispatch` با دامنه سخت `^/wc/store/v\d+/`؛ بیرون این
  namespace پاسخ دست‌نخورده برمی‌گردد (تست دارد). پیمایش بازگشتی با
  سقف عمق ۳۲ و ضدچرخه، idempotent. شناسایی گره فقط با امضای کلید:
  محصول/واریانت (`id` مثبت + `prices`/`price_html` + یکی از
  `sku`/`catalog_visibility`/`permalink`)، قلم سبد
  (`key`+`id`+`quantity`+`prices`+`totals.line_*`)، گره سبد
  (`items[]`+`totals.total_price`)، collection-data (`price_range`
  بدون `id` محصول و با شمارش‌ها/`min_price`). گره دسته/برند/برچسب/
  ویژگی محصول شمرده نمی‌شود و دست‌نخورده می‌ماند (تست دارد).
- **محصول استعلامی:** `prices.price`، `prices.regular_price`،
  `prices.sale_price`، `prices.price_range.min_amount`،
  `prices.price_range.max_amount` همه `null`؛ `price_html` رشته خالی؛
  `on_sale` و `is_purchasable` برابر `false`؛ هر کلید قیمت‌نما داخل
  `extensions` و هر کلید ناشناخته `price|amount|total` روی خود گره
  `null` و ثبت در لاگ/پروب. `total_sales` استثنای نام‌دار امن است.
- **hidden/پیش‌نویس/خصوصی/pending/trash:** از هر فهرستی حذف؛ گره
  ریشه تکی به ۴۰۴ با بدنه خطای استاندارد REST برمی‌گردد؛ با حذف از
  فهرست، هدرهای `X-WP-Total`/`X-WP-TotalPages` همان پاسخ برداشته و
  رویداد لاگ می‌شود و `Link` دست‌نخورده می‌ماند (شمارش جعلی ساخته
  نمی‌شود). شناسه ناشناخته fail-closed است (غیرعمومی).
- **خواندن وضعیت دسته‌ای:** گذر اول فقط شناسه‌ها را جمع می‌کند؛ یک
  فراخوانی resolver برای کل پاسخ (تست شمارش فراخوانی دارد)، پرایم
  کش پست/متا/ترم در تکه‌های حداکثر ۱۰۰تایی، نقشه درون‌درخواستی
  `id ← {public, inquiry}`. واریانت استعلامی/visibility را از والد
  می‌خواند و خودش هم باید منتشرشده باشد. رگرسیون قفل‌شده: والدِ
  قبلاً کش‌شده واریانت را غیرعمومی نمی‌کند.
- **سبد/تسویه:** افزودن استعلامی/غیرعمومی با
  `woocommerce_add_to_cart_validation` رد می‌شود (پیام فارسی) و
  اکشن بومی Store API (`woocommerce_store_api_validate_add_to_cart`،
  دفاع دوم، با throw طبق قرارداد خود وو) هم همان را می‌بندد. قلمی که
  پس از افزودن استعلامی/غیرعمومی شده روی
  `woocommerce_cart_loaded_from_session` در هر خواندن سبد حذف و
  `calculate_totals()` همان‌جا اجرا می‌شود تا جمع‌ها از اول بدون آن
  ساخته و در نشست بنشینند؛ عنوان قلم ثبت و روی
  `woocommerce_store_api_cart_errors` خطای
  `jaam_inquiry_item_removed` با پیام فارسی «…از سبد حذف شد» افزوده
  می‌شود (در `GET cart`/`GET checkout` داخل `errors[]` با ۲۰۰ و سبد
  اصلاح‌شده؛ در `POST checkout` تبدیل به ۴۰۹ با سبد اصلاح‌شده در
  داده خطا؛ تلاش دوم عادی است — این تبدیل رفتار خود ووکامرس پین‌شده
  است، پایین‌تر ارجاع سورس دارد).
- **دفاع دوم سبد در پاسخ:** اگر قلم بد در گره سبد/تسویه
  (`__experimentalCart`)/خطا (`data.cart`)/batch ماند، قلم حذف و
  فهرست بسته جمع‌های همان گره همه `null` می‌شوند:
  `totals.total_items`، `total_items_tax`، `total_fees`،
  `total_fees_tax`، `total_discount`، `total_discount_tax`،
  `total_shipping`، `total_shipping_tax`، `total_price`، `total_tax`،
  `totals.tax_lines[].price` (نام و نرخ مالیات می‌ماند)،
  `coupons[].totals.total_discount` و `total_discount_tax`،
  `fees[].totals.total` و `total_tax`،
  `shipping_rates[].shipping_rates[].price` و `taxes` همان نرخ، و
  `items_weight`؛ `items_count` به‌اندازه مجموع تعداد قلم‌های
  حذف‌شده کم و `needs_payment=false` و
  `has_calculated_shipping=false` می‌شود. قلم‌های سالم قیمت خودشان
  را نگه می‌دارند. (تفسیر ثبت‌شده: «تعداد قلم حذف‌شده» = مجموع
  `quantity`، چون `items_count` خود وو جمع تعداد است؛ و حذف قلم
  جای خنثی‌سازی تک‌تک `prices.*`/`totals.line_*` همان قلم را
  می‌گیرد، چون قلم اصلاً در پاسخ نمی‌ماند.)
- **`products/collection-data`:** `price_range` همیشه `null`
  (از جمله زیرپاسخ batch)؛ شمارش‌های همان پاسخ دست‌نخورده‌اند.
- **`wc/v3` محصول/واریانت:** فیلترهای prepare قیمت استعلامی را برای
  همه نقش‌ها (از جمله ویرایشگر) حذف می‌کنند: `price`،
  `regular_price`، `sale_price`، `price_html` رشته خالی؛ `on_sale` و
  `purchasable` برابر `false`؛ هر ردیف `meta_data` با یکی از ۱۱ کلید
  بسته (`_price`، `_regular_price`، `_sale_price`،
  `_sale_price_dates_from`، `_sale_price_dates_to`،
  `_min_variation_price`، `_max_variation_price`،
  `_min_variation_regular_price`، `_max_variation_regular_price`،
  `_min_variation_sale_price`، `_max_variation_sale_price`) حذف
  می‌شود — خود ردیف، نه فقط مقدار. پشت‌بند fail-closed: هر کلید
  متای دیگرِ خوانا با `^_.*price.*$` هم حذف و لاگ می‌شود، با تنها
  استثنای `_jaam_price_mode`. کوئری فهرست برای کاربر بدون
  `edit_products` صریحاً به `post_status=['publish']` محدود می‌شود؛
  محصول خصوصی/پیش‌نویس برای ویرایشگر مجاز رفتار بومی wc/v3 را نگه
  می‌دارد ولی قیمت استعلامی‌اش باز هم در پاسخ نیست. (ثبت صادقانه:
  محصول hiddenِ منتشرشده در فهرست wc/v3 مهمان طبق متن §۳.۱۱ فقط
  محدودیت وضعیت گرفته است؛ هم‌رفتار با لینک مستقیم hidden که پلن
  رفتار بومی‌اش را نگه می‌دارد. اگر مالک حکم دیگری می‌خواهد، ردیف
  پلن باید عوض شود، نه کد خاموش.)
- **oEmbed:** روی `oembed_response_data` با اولویت 9999 (بعد از
  فیلتر خود وو در اولویت ۱۰)؛ محصول غیرعمومی پاسخ عمومی نمی‌گیرد
  (آرایه خالی، هم‌الگو با رفتار خود وو برای `shop_order`)؛ محصول
  استعلامی embed را بدون هر نشانه قیمت می‌گیرد.
- **RSS:** کوئری فید محصول فقط منتشرشده با visibility عمومی
  (`pre_get_posts` محدود به `is_feed()` و post type محصول؛
  `tax_query` با `NOT IN` هر دو ترم exclude و پیچیدن درست رابطه
  `OR` موجود) و `the_content_feed`/`the_excerpt_rss` نشانه قیمت
  استعلامی را از متن حذف و متن محصول غیرعمومی را خالی می‌کنند.
  فید وبلاگ دست‌نخورده است (تست دارد).
- **حذف متنی قیمت:** همه شکل‌های عدد ذخیره‌شده حذف می‌شود: خام،
  واحد خرد (×۱۰/×۱۰۰/×۱۰۰۰)، جداکننده هزارگان لاتین و فارسی، ارقام
  فارسی (۰-۹) و عربی (٠-٩)، شکل اعشاری و نشانه‌گذاری
  `woocommerce-Price-amount`. قیمت صفر/خالی متن را دست نمی‌زند.

## پروب T34 — اثبات روی سورس پین‌شده

نسخه پین‌شده محیط تست: WooCommerce 11.3.2. مقابله سورس (خواندنی،
بدون تغییر محیط تست):

| ادعا | شاهد سورس |
|---|---|
| فیلتر پاسخ محصول Store API وجود ندارد | جستجوی `woocommerce_store_api_product_response` در `src/` و `includes/` وو: ۰ نتیجه |
| `rest_post_dispatch` برای پاسخ و هر زیر‌درخواست batch | WP `wp-includes/rest-api/class-wp-rest-server.php:512` و `:2085` |
| حذف قلم هنگام بارگذاری سبد، پیش از ساخت پاسخ | `includes/class-wc-cart-session.php:300` (اکشن با آرگومان سبد)؛ `set_session` روی `woocommerce_after_calculate_totals` همان فایل:83 |
| اعلام حذف و رفتار ۲۰۰/۴۰۹ | `src/StoreApi/Utilities/CartController.php:499` (اکشن با `WP_Error`)، throw با ۴۰۹ در `:502-507`، گرفتن خطا برای `errors[]` در `get_cart_errors()` همان فایل:795، افزودن سبد به داده خطای ۴۰۹ در `src/StoreApi/Routes/V1/Checkout.php:834` |
| رد افزودن به سبد | `woocommerce_add_to_cart_validation` در `CartController.php:338` و اکشن Store API در همان فایل:384 |
| فیلترهای prepare و کوئری wc/v3 | محصول `class-wc-rest-products-v2-controller.php:314`، واریانت `class-wc-rest-product-variations-v2-controller.php:364`، فیلتر کوئری `class-wc-rest-crud-controller.php:355` |
| collection-data عمومی و `price_range` تهی‌پذیر | `src/StoreApi/Routes/V1/ProductCollectionData.php:64` (`__return_true`) و اسکیمای همان سطح |
| oEmbed/RSS هسته | `wp-includes/embed.php:629`، `wp-includes/feed.php:212,240`؛ فیلتر oEmbed خود وو اولویت ۱۰ در `includes/class-wc-post-data.php:58` |

پروب اجرایی در خود کلاس است و تست قفلش می‌کند:
`probeUnknownPriceKeys()` کلیدهای پاسخ نمونه را با allowlist فهرست
نگهبان مقابله می‌کند (هر کلید تازه `price|amount|total` بی‌ردیف =
قرمز)، `probeUnknownMetaKeys()` همان کار را برای کلیدهای متا بیرون
فهرست بسته ۱۱تایی می‌کند، و `hookManifest()` نبود/جابه‌جایی هر هوک
نام‌دار را در تست ثبت قرمز می‌کند. انحراف ثبت‌شده از ردیف T34 پلن:
فایل پروب طبق مالکیت این مأموریت `tests/php/Phase3CTest.php` است، نه
`jaamstore-core/tests/Security/StoreApiGuardProbeTest.php`.

## نتیجه تست واقعی

- `vendor/bin/phpunit --filter Phase3C` (فرمان خواسته‌شده، کل سوئیت
  لود می‌شود): **OK — 20 tests, 249 assertions**.
- اجرای مستقیم همان فایل
  (`vendor/bin/phpunit --filter Phase3C tests/php/Phase3CTest.php`):
  **OK — 20 tests, 256 assertions**. تفاوت شمارش assertion از دو
  assert مشروط است (ثبت تکه‌های پرایم و استاب ترم visibility که در
  لود کامل سوئیت، استاب‌های قبلی برنده‌اند)؛ رفتار هر دو مسیر سبز است.
- اجرای اول فرمان کامل، پیش از سبز شدن، در لود سوئیت روی فایل‌های
  در حال ساخت `src/Catalog/` سازنده‌های A/B شکست
  (`BackfillState` پیدا نشد)؛ آن فایل‌ها مال این سازنده نیست و دست
  نخورد؛ اجرای بعدی همان فرمان سبز شد.
- پوشش تست: گره استعلامی فیلدبه‌فیلد، فهرست و حذف
  hidden/پیش‌نویس/خصوصی، ریشه ۴۰۴، هدرهای صفحه‌بندی، دامنه سخت
  namespace، سبد چندقلمی و همه جمع‌ها، تسویه/خطا/batch،
  collection-data، حذف هنگام بارگذاری سبد و اعلام فارسی، رد افزودن،
  wc/v3 برای ویرایشگر و مهمان و واریانت، oEmbed، RSS، ماتریس وضعیت
  (از جمله pending/trash و شناسه ناشناخته)، تکه‌بندی پرایم، پروب
  کلید ناشناخته، حذف متنی همه شکل‌ها، idempotent بودن، چرخه در
  `extensions` و سقف عمق. جستجوی عددی همه‌شکلی (خام/واحد
  خرد/قالب‌بندی‌شده/ارقام فارسی و عربی/اعشاری) روی بدنه کدگذاری‌شده
  هر سطح استعلامی assert می‌شود.

## وضعیت صادقانه تسک‌ها

- **JS-P3-T33:** کد نگهبان کامل و با تست واحد اثبات‌شده است؛
  **اثبات زنده روی وردپرس/ووکامرس واقعی هنوز انجام نشده** (GET
  cart/checkout و خطای دارای سبد و POST checkout با ۴۰۹ و batch و
  collection-data دسته تک‌محصولی و نقش فروشنده در wc/v3 روی محیط
  تست). تا آن شاهد زنده و سیم‌کشی bootstrap، تسک «بسته» شمرده
  نمی‌شود. وابستگی‌های ردیف تسک (`JS-P3-T05`، `JS-P3-T28`) مال
  سازنده‌های دیگرند.
- **JS-P3-T34:** نیمه اثبات‌شده است: مقابله سورس پین‌شده (جدول
  بالا) + پروب اجرایی و قفل واحد آن. نمونه‌برداری زنده پاسخ هر سطح
  روی نسخه پین‌شده و شمارش کوئری فهرست بزرگ در محیط واقعی مانده
  است و با یکپارچه‌سازی/ممیزی انجام می‌شود؛ نبود هوک در آن نمونه
  باید گیت را قرمز کند، نه عبور خاموش.
- **GW11 (مانده گیت موازی):** در فایل‌های این سازنده نیست. طبق
  `plan/phase3-entry/E-integration.md` اصلاحش در قالب انجام و شاهد
  زنده دارد و مانده‌اش پذیرش مالک برای residual است (۰٫۱۰ باز)؛
  اینجا چیزی برای بستن بدون تعارض وجود نداشت و دست نخورد.
- پوش و کامیت انجام نشده است؛ فقط دستور صریح رضا.
