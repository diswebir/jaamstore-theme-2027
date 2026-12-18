# ممیزی تأییدی فاز ۲ — WordPress/WooCommerce Senior — دور ۱۱

- مبنا: HEAD `aea1316` + درخت کامیت‌نشده در
  `~/workspace/jaamstore-muse-edite`.
- خوانده‌شده: `audit-round-10/synthesis.md` و `wp-woo.md`
  (امتیاز من 9.09)، `fix-round-10/A.md` و
  `E-integration.md`.
- روش: بازبینی کد با شاهد فایل:خط، شمارش کامل
  namespaceهای وو 11.3.2 و وردپرس 7.2 نصب تست (فقط
  خواندن: wc/v1–v4، wc-analytics، wc-admin، wc/store/v1،
  wp/v2، wp-abilities/v1 و کنترلرهای داخلی)، اجرای همین
  نشست PHPUnit کامل **OK (645 tests, 7278 assertions)**
  و Vitest کامل **523/523 (30 فایل)** — هر دو دقیقاً
  اعداد E. طبق دستور WP زنده فعال نشد؛ شواهد زنده E
  قضاوت شدند.
- هیچ ویرایش کد/کامیت/پوشی انجام نشد؛ فقط همین گزارش.

## امتیاز: 9.38 / 10 (دور ۱۰: 9.09، دلتا ‎+0.29‎)

هر سه مانع دور ۱۰ بسته و زنده اثبات شده‌اند (§۱، جمعاً
‎+0.86‎)؛ اما شمارش namespaceها این دور یک سطح کامل
دیگر پیدا کرد که در هیچ دوری شمرده نشده بود:
**Abilities API** وو (`wp-abilities/v1`) که قیمت را با
setter مستقیم ذخیره می‌کند و از هیچ گاردی نمی‌گذرد (§۲).
تا بسته نشود «بدون نقص اثبات‌شده» دروغ است.

## حکم کامیت

**نه.** مانع اثبات‌شده: فروشنده با
`POST /wp-json/wp-abilities/v1/abilities/woocommerce/product-update/run`
قیمت عادی/فروش هر محصولی را بدون قضاوت، audit و
تاریخچه عوض می‌کند (برش ۹۰٪ مستقیم)؛ ساخت محصول
جایگزین و تغییر وضعیت سفارش به refunded هم از همین
سطح می‌گذرند. G2 قرمز/بی‌امضا، T56 و T58 موارد
مالک‌اند و نقص کد شمرده نشده‌اند.

## ۱. مانع‌های دور ۱۰ — بسته، با شاهد

- **wc/v1 fail-closed:** `RestDispatchGuard::guard`
  (`Pricing/RestDispatchGuard.php:88-96`) هر نوشتن
  غیرادمین روی `/wc/v1/(products|coupons)` را با 403
  حسابرسی‌شده `rest_v1_write_forbidden` رد می‌کند؛
  خواندن، wc/v2–v4 و ادمین دست‌نخورده. زنده E
  (a1–a9): PUT قیمت/تاریخ، ساخت، batch، وارییشن
  تودرتو، کوپن POST/PUT/batch و DELETE همگی 403
  صفرتغییر با audit؛ GET و ادمین 200. کسر ‎-0.50‎ بسته.
- **پاک‌کردن→قیمت‌گذاری دوباره:** قیمت‌گذاری اول روی
  شناسه موجودِ دارای تاریخچه با baseline خود محصول
  قضاوت می‌شود (`substituteDecision`،
  `PricingHooks.php:1297-1301`؛ `priceDecision`
  ‏`:1405-1410` حالت پاک‌شده را با baseline می‌سنجد) و
  `baselineFromEntries` (`PriceHistory.php:71-103`)
  ورودی null پیشرو را baseline نمی‌خواند. پاک‌کردن با
  تغییر type هم قضاوت/حسابرسی و متای نگه‌داشته‌شده
  purge می‌شود (`RestDispatchGuard::typeClears/
  queueTypeClear/applyTypeClear`، `:161-217` — اصلاح
  زنده E). زنده E (b1–b4، c1–c2): پاک‌کردن 200 با
  seed، قیمت ۱۰۰٬۰۰۰ رد 403 صفرتغییر، ۹۵۰٬۰۰۰ مجاز،
  محصول واقعاً تازه معاف و بی-audit، type-clear با
  purge کامل و reprice رد. کسر ‎-0.35‎ بسته.
- **نوع ساخته‌شده batch:** چک غیراسکالر پول/تاریخ در
  `rest_pre_dispatch` پیش از prepare وو
  (`RestDispatchGuard.php:98-112,118-158`) برای
  محصول/وارییشن/کوپن، ساخت/به‌روز، تودرتو و کلید
  سطح‌بالا. زنده E (d1–d7): همه 403 تمیز نه 500،
  صفرتغییر، مسیر فیلد دقیق. کسر ‎-0.01‎ بسته — با
  یک استثنای namespace در §۳.

## ۲. نقص اثبات‌شده تازه (مانع اصلی): Abilities API بدون گارد

وو 11.3.2 توانایی‌های دامنه‌ای را بدون feature flag
ثبت می‌کند: `class-woocommerce.php:408` ‏
`AbilitiesRegistry` را بی‌قید می‌سازد،
`AbilitiesLoader` روی `wp_abilities_api_init` ثبت
می‌کند و هر هشت توانایی `show_in_rest => true` دارند؛
وردپرس 7.2 آن‌ها را روی
`wp-abilities/v1/abilities/{name}/run` اجرا می‌کند
(`class-wp-rest-abilities-v1-run-controller.php:45`).
در کل core هیچ شنونده‌ای برای ability نیست (grep این
نشست: صفر).

- **`woocommerce/product-update`:** مجوز فقط
  `wc_rest_check_post_permissions('product','edit')`
  است (`ProductUpdate.php:194-198`) — فروشنده
  `edit_products` دارد. اجرا: `set_product_props_
  from_input` ‏(`ProductAbilityTrait.php:505-506`)
  ‏`regular_price/sale_price` را با setter می‌نشاند و
  `save_product` ‏(`:741-743`) ‏`$product->save()`
  می‌کند. هیچ‌کدام از هوک‌های گارد آتش نمی‌شوند: نه
  `woocommerce_rest_pre_insert_product_object`، نه
  `woocommerce_process_product_meta`، نه
  `woocommerce_rest_insert_product_object`؛ پس تغییر
  نه قضاوت می‌شود، نه audit می‌گیرد، نه در تاریخچه
  قیمت ثبت می‌شود — عین نقص wc/v1 دور ۱۰، این بار
  با برش مستقیم ۹۰٪ در یک درخواست. alias ‏`grouped`
  هم پاک‌کردن type را بی‌قضاوت انجام می‌دهد و
  `name/sku/status` هم از همین مسیر عوض می‌شوند.
- **`woocommerce/product-create`:** همان setterها روی
  محصول تازه (`ProductCreate.php:100-154`)؛ گارد
  جایگزین (substitute) اصلاً صدا زده نمی‌شود، پس
  محصول مشابه با قیمت ۹۰٪ کمتر و SKU/نام همسان
  ساخته و منتشر می‌شود.
- **`woocommerce/order-update-status`:** ‏
  `$order->update_status()` مستقیم
  (`OrderUpdateStatus.php:76-124`) با مجوز
  `edit_shop_orders`؛ گارد refunded در MetaCapGuard
  فقط روی routeهای REST سفارش است
  (`MetaCapGuard.php:511-531`) و این سطح را نمی‌بیند،
  پس فروشنده سفارش را refunded می‌کند بدون
  `jaam_refund_orders`.
- `product-delete` سالم است: فروشنده هیچ cap حذف
  ندارد (`CapabilityMatrix.php:33-36`) و مجوز ability
  ‏`delete` می‌خواهد. سه توانایی خواندنی
  (products/orders query، order-notes) و order-add-note
  سطح قیمت/کوپن ندارند.

اصلاح: ردّ fail-closed نوشتن فروشنده روی
`wp-abilities/v1/abilities/woocommerce/(product-update|
product-create|order-update-status)/run` در
`rest_pre_dispatch` (مسیر مشروع wc/v3 و فرم است)، یا
سیم‌کشی همان تصمیم‌ها روی هوک‌های ability؛ تست +
پروب زنده هر سه با hash ثابت و audit. همین الگو برای
هر ability آینده وو هم باید پیش‌فرض بسته باشد.

## ۳. جزئی تازه: wc-analytics در regexهای batch نیست

کنترلرهای `Admin/API/{Products,Coupons,ProductVariations,
Orders}` از کنترلرهای v3 ارث می‌برند و فقط namespace
را `wc-analytics` می‌کنند (`Products.php:29` و
خواهرانش؛ ثبت در `Admin/API/Init.php:144-155`)؛ پس
نوشتن کامل زیر wc-analytics هم هست. قضاوت قیمت/کوپن
سالم است (هوک `pre_insert_*_object` به namespace
حساس نیست) و سفارش زیر گارد پسوندی MetaCapGuard است؛
اما دو regex dispatch فقط `wc/v\d+` را می‌شناسند:
crafted batch ‏(`RestDispatchGuard.php:100`) و
create-id ‏(`RestSaleDates.php:242`). نتیجه:
`POST /wc-analytics/products/batch` با
`date_on_sale_from_gmt: []` دوباره 500 پیش از گارد
می‌دهد و batch-create با `id:[9]` پاسخ 200-envelope
بدون audit — صفرتغییر، ولی همان کلاس جزئی دور ۱۰
با شمارش ناقص namespace. اصلاح: پسوندی‌کردن هر دو
regex مثل MetaCapGuard ‏(`#/(products|coupons)
(/\d+/variations)?/batch$#`).

## ۴. شمارش سطوح باقی‌مانده — واگرایی دیگری پیدا نشد

- **namespaceها:** wc/v1 (محصول/کوپن بسته §۱؛
  سفارش/بازپرداخت زیر MetaCapGuard؛ بقیه cap
  ‏`manage_woocommerce`/ادمین که ماتریس فروشنده
  نمی‌دهد)، wc/v2 و wc/v3 (هوک `_object` قضاوت
  می‌کند؛ `product-custom-fields` فقط خواندنی)،
  wc/v4 پشت feature flag خاموش `rest-api-v4` و
  کنترلر محصولش هم `_object` آتش می‌کند، wc-admin
  ‏(product-form خواندنی با `manage_woocommerce`؛
  onboarding/marketing/settings cap ادمین)،
  wc-analytics (§۳)، wc/store/v1 (سبد/تسویه؛ کوپن
  تجمیعی گارد دارد)، wc-telemetry و wccom (ادمین)،
  wp/v2/product (متای قیمت برای REST ثبت نشده)،
  wp-abilities/v1 (§۲). XML-RPC خاموش است.
- **کلیدها:** چهار کلید قیمت/تاریخ، `type`
  ‏(variable/grouped قضاوت+purge؛ external قیمت را
  نگه می‌دارد و قضاوت می‌شود)، `meta_data` و
  مستعارهای داخلی (دور ۱۰ اثبات شد بی‌اثر/حساس)،
  COGS، customs و بقیه مدیریت عادی‌اند. کوپن:
  کلیدهای writable از setter و سقف می‌گذرند؛
  `date_expires_gmt` بی‌اثر. سفارش/بازپرداخت:
  مانده شناخته‌شده fee/shipping/tax در هویت
  (دور ۸) سر جایش است.
- **نوع‌های ساخته‌شده:** batch پول/تاریخ 403
  (§۱، جز wc-analytics §۳)؛ تک‌آیتم را اسکیما رد
  می‌کند؛ شناسه غیراسکالر رد می‌شود (جز
  wc-analytics).
- **تاریخچه/baseline:** پاک‌کردن جزئی (فقط regular
  یا فقط sale) هم با جفت‌های cumulative سنجیده
  می‌شود (`PriceMath.php:102-110`)؛ انقضای baseline
  پس از ۳۰ روز پاک‌ماندن رفتار canon پنجره است، نه
  دورزدن؛ duplicate baseline را seed می‌کند؛
  محصول حذف/زباله‌دان در نامزدهای جایگزین با
  baseline تاریخچه می‌ماند. تنها راه ثبت‌نشدن
  تاریخچه همان §۲ است.
- **فرم‌ها:** محصول/quick-edit/وارییشن/bulk با
  آینه‌های دور ۷–۱۰؛ importer/blueprint/onboarding
  cap ‏`manage_woocommerce` می‌خواهند.

## جدول کسرهای دور ۱۱

| مورد | شدت | کسر |
|---|---|---:|
| Abilities API: product-update قیمت را بی‌قضاوت/audit/تاریخچه عوض می‌کند؛ product-create گارد جایگزین و order-update-status گارد refunded را دور می‌زنند | زیاد | -0.55 |
| wc-analytics: crafted batch ‏500 و create-id بدون 403/audit (regex فقط wc/v\d+) | جزئی | -0.015 |
| هویت REST: fee/shipping/tax در فیلدهای هویتی قضاوت نمی‌شود (مانده دور ۸) | جزئی | -0.01 |
| دفتر/G2: ۳۳ جزئی، actual ثبت‌نشده، G2 قرمز بی‌امضا (مالک) | کم | -0.02 |
| صف held: سقف ۵۰۰ dedupe می‌ماند | جزئی | -0.01 |
| کلاس‌های بزرگ با baseline تثبیت‌شده؛ شکستن درزها بدهی GW8 | جزئی | -0.01 |
| اسلاگ: پذیرش مالک اسلاگ بدون چک شرت‌کد | جزئی | -0.005 |
| **جمع** | | **-0.62 → 9.38/10** |

## موارد مالک (جدا، نقص کد نیست)

G2 قرمز و بی‌امضا، T56 منبع سقف کوپن، T58 اپراتور و
داده واقعی، داده فروشنده، پوش/CI و پوشش PHP. هیچ‌کدام
مانع این حکم نیستند؛ مانع، نقص اثبات‌شده §۲ است.

## اصلاح‌های دقیق لازم (به ترتیب)

1. **Abilities:** ردّ fail-closed نوشتن فروشنده روی
   سه ability نوشتنی وو در `rest_pre_dispatch`
   (یا سیم‌کشی تصمیم‌ها)؛ تست و پروب زنده
   product-update برش عمیق، product-create مشابه و
   order-update-status به refunded با صفر تغییر و
   audit؛ ادمین و خواندنی‌ها دست‌نخورده.
2. **wc-analytics:** پسوندی‌کردن regex crafted-batch
   و create-id؛ پروب زنده batch ساخته‌شده و
   create با id روی wc-analytics ‏403 تمیز.
3. بعد از هر دو: پروب زنده منفی صفرتغییر + سوئیت +
   checker و ممیزی تأییدی دور ۱۲؛ تا آن وقت کامیت نه.
