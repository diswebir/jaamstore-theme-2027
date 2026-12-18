# Phase 2 fix round 5 — A (core security/WP)

تاریخ: 2026-12-17. مبنا: HEAD `aea1316` + درخت کامیت‌نشده فاز ۲،
شاخه `muse-edite`. هیچ کامیت/پوشی نشد. پارتیشن: core plugin +
تست‌هایش؛ B قالب/UX، C perf/QA/apply-chunking، D اسناد موازی.
هماهنگی `executeApply`/`currentRow` با C: چانکینگ و prefetch
(C، درخت جاری) دست نخورد؛ سهم A فقط `errors[]` در خروجی
executeApply + برچسب صادقانه approve + `syncParentHeld`.
رویداد `price_batch_chunk` (C) به فهرست بسته AuditLog اضافه شد.

## ۱. حذف سند بازپرداخت و یادداشت (امنیت §۳.۱، −۰٫۱۸)

- `wp_ajax_woocommerce_delete_refund` اولویت ۰
  (`guardDeleteRefundAjax`): بدون `jaam_refund_orders` رد +
  audit `refund_attempt_rejected` (surface=ajax_delete_refund،
  refund_ids) + 403 JSON، پیش از هندلر وو — صفر تغییر DB.
  دارنده cap عبور می‌کند. شکل آرایه‌ای `refund_id` هم گرفته شد.
- `wp_ajax_woocommerce_delete_order_note` اولویت ۰
  (`guardDeleteOrderNoteAjax`): فروشنده بدون cap رد 403 +
  audit؛ دارنده cap اول audit چک‌شده `order_note_deleted`
  (رویداد تازه در فهرست بسته) و شکست audit = 500 و حذف نمی‌شود.

## ۲. تعلق آیتم به سفارش (امنیت §۳.۲، −۰٫۰۸)

عضویت پیش از قضاوت پرداخت، در هر چهار سطح، fail-closed:
`crossOrderItemReason()` روی هر `order_item_id`/
`shipping_method_id` ارسالی در save/calc/add (save-first) و
`remove_order_item`/`remove_order_tax`؛ پیش‌چک AJAX دیگر روی
سفارش پرداخت‌نشده early-exit ندارد؛
`woocommerce_before_save_order_items` هم پیش از هر نوشتن پرتاب
می‌کند (نه 500 پس از پایدارشدن ردیف‌های قبلی). آیدی ناشناخته/
سفارش دیگر در REST خطوط paid و در `$item->save()` لایه ۲ هم
`cross_order_item` است. آیتم خود سفارش پرداخت‌نشده عادی عبور می‌کند.

## ۳. props مستقیم REST و `coupon_lines: []` (امنیت §۳.۳، −۰٫۰۴)

- `existingOrderShape` حالا `props` دارد (`orderProps()`):
  discount_total/tax، shipping_total/tax، cart_tax، total_tax،
  customer_id، transaction_id، payment_method، date_completed،
  currency. در `paidPayloadReducesMoney` هر مقدار متفاوت از
  ماندگار روی سفارش پرداخت‌شده رد است؛ echo مقدار ماندگار
  عبور می‌کند؛ مقدار ماندگار نامعلوم fail-closed است.
- `coupon_lines: []` روی پرداخت‌شده دارای کوپن رد است (حذف
  کوپن + کم‌شدن usage). `tax_lines` برش‌خورده و `meta_data`
  با کلید داخلی پول (`ORDER_MONEY_META_KEYS`، مسیریابی به
  setter در وو) هم ردند؛ دومی در `orderPayloadReducesMoney`
  برای ساخت/ویرایش هر سفارش هم هست.
- پشتیبان گیت ذخیره (`paidOrderReductionReason`): تغییر
  customer_id/payment_method/currency، بازنویسی/پاک‌کردن
  transaction_id/date_completed مهرشده، افزایش discount_total
  و کاهش shipping_total/cart_tax/total_tax با
  `paid_prop_changed:<prop>` پرتاب می‌شود. جهت‌های بازمحاسبه
  مشروع وو (حذف کوپن، افزودن حمل، مهر date_completed خالی)
  عبور می‌کنند. نکته حکم: انتساب مشتری به سفارش پرداخت‌شده
  مهمان هم برای فروشنده بسته است (مدیر انجام می‌دهد).

## ۴. شکل ردیف مالیات (wp-woo §۱، −۰٫۰۸)

`WC_Order_Item_Tax` مقدارش `get_tax_total() +
get_shipping_tax_total()` است (get_total ندارد) و کوپن
`get_discount()/get_discount_tax()`؛ `existingOrderShape`
هر نوع را با API واقعی خودش می‌خواند (type-first). ردیف
مالیات ۹۰۰٬۰۰۰ حالا total=900000 دارد، `remove_order_tax`
روی پرداخت‌شده `paid_item_deleted` می‌گیرد، برش مستقیم
ردیف مالیات و حذفش از هوک‌های delete هم بسته است. استاب‌ها
اصلاح شدند: `JaamR4aTaxItem`/`JaamR4aCouponItem` بدون
get_total، کیس remove_order_tax با rate_id=5 (ردیف مالیات
واقعی، نه 1)، و استاب کوپن 4E با get_discount واقعی.

## ۵. کاهش تعداد و مقایسه subtotal (wp-woo §۳)

کاهش qty ردیف مثبت پرداخت‌شده به‌تنهایی رد است
(`paid_item_quantity_cut`) در save آیتم، REST و لایه
`$item->save()` — برگشت موجودی بدون بازپرداخت بسته شد.
مقایسه subtotal در REST با `item['subtotal']` است نه total
(برش 10M→8.5M روی ردیف تخفیف‌خورده رد می‌شود). ردیف تازه
منفی line_item/shipping از کنشگر ویرایشگر سفارش و برش
subtotal تنها در لایه ۲ هم قضاوت می‌شوند.

## ۶. اکوی کوپن: زیرمجموعه، static، batch (wp-woo §۲)

فقط اکوی دقیق مجموعه ماندگار (همان کدها، همان discountها)
strip می‌شود؛ زیرمجموعه/ابر‌مجموعه/تکراری و discount
عوض‌شده 403 صادقانه می‌گیرند، نه 200 بی‌صدا. رکورد strip
به `spl_object_id` همان درخواست گره خورد و
`rest_post_dispatch` (`clearCouponEchoStrips`) همیشه پاکش
می‌کند — dispatch مرده پیش از strip دیگر به dispatch داخلی
بعدی نشت نمی‌کند. اکوی batch تست واحد دارد (strip فقط
update[0]، زیرمجموعه در batch ‏403).

## ۷. تاریخ حراج (wp-woo §۵)

`PricingHooks::saleDateDecision()` خالص: گسترش پنجره حراج
(جلوکشیدن from / پاک‌کردن یا عقب‌بردن to) با فاصله
sale تا regular قضاوت می‌شود — >۲۰٪ رد، ۱۰–۲۰٪ تأیید دوم
با دلیل، کوچک‌کردن/عقب‌انداختن پنجره و مدیر عبور.
سطوح: متای محصول (حتی پست فقط-تاریخ)، variation آبجکت و
پست‌شده، quick edit، REST محصول و variation (حتی payload
فقط `date_on_sale_from/to`). رد = بازگردانی پنجره ماندگار
در پست/آبجکت + audit؛ بقیه فرم ذخیره می‌شود.
`WooPriceRepository::row()` حالا `sale_date_from/to` دارد.

## ۸. صف held: تعارض/خطای نویسنده retryable (architect)

`syncParentHeld` فقط `applied` را روی ردیف والد می‌نشاند؛
conflict/error/invalid ردیف را `held` نگه می‌دارند تا در صف
بماند و approve دوباره/reject ممکن باشد (اثبات‌شده با تست:
تعارض → صف ۱ ردیف → approve موفق؛ خطای نویسنده → reject
موفق). `executeApply` خروجی `errors[]` دارد و برچسب‌ها
صادقانه‌اند: `held_conflict` / `held_writer_error` (نه
`held_row_invalid`) / `held_row_invalid`، با `retryable:true`.
نکته هماهنگی B: متن فارسی `held_writer_error` در PriceEditor
قالب هنوز شاخه جدا ندارد (متن عمومی «انجام نشد؛ قیمت سر
جایش ماند» می‌گیرد که صادقانه است ولی دلیل را نام نمی‌برد).

## ۹. متای سفارش: rename/delete (امنیت §۳.۴، −۰٫۰۳)

`orderMetaDecision()` خالص + دو سطح: فرم سفارش
(`woocommerce_process_shop_order_meta` اولویت ۰، پیش از
`handle_metadata_changes` وو — ردیف مسدود به شکل ماندگار
در `$_POST` برمی‌گردد، صفر تغییر DB برای آن ردیف) و AJAX
`order_add_meta`/`order_delete_meta` اولویت ۰. rename/add
به کلید protected/پول/`_jaam_` و حذف ردیف پول/`_jaam_`
برای غیرمدیر مسدود + audit `order_meta_rejected`؛ تغییر
مشروع غیرمدیر audit `order_meta_changed` می‌گیرد (هر دو
رویداد تازه در فهرست بسته؛ کاتالوگ اسناد با D همگام شود).

## ۱۰. uninstall: namespace دقیق (امنیت §۳.۵، −۰٫۰۳)

جاروهای `LIKE 'jaam_%'/'jaamstore_%'/'_jaam_%'` حذف شدند.
فهرست‌های صریح: آپشن‌های شناخته‌شده، transientهای دقیق
(شامل `jaamstore_budget_drops`)، پیشوندهای پویای شمرده‌شده
(search/price_result/noticeها/meta_result/pwreset و
`jaamstore_coll_`)، ۳۶ کلید متای دقیق در
usermeta/postmeta/termmeta/**commentmeta** و — با چک وجود
جدول — **HPOS `wc_orders_meta`** و
`woocommerce_order_itemmeta`. لوگوی آپلودشده: attachmentهای
مهر `_jaam_logo_sanitized` حذف + فایل دقیق
`uploads/jaamstore/logo.svg`. کش: حذف alloptions/notoptions
و آپشن‌های دقیق + `wp_cache_flush()`.

## ۱۱. fee نامتناهی و حذف مالیات (امنیت §۳.۷/۳.۸)

`feeAmountRefusal()`: `amount="1e999"` (floatval وو = INF)،
INF عددی، درصد >۱۰۰۰٪ و قدرمطلق >1e12 پیش از هندلر AJAX
403 می‌گیرند؛ fee منفی همان حکم قبلی؛ خط fee ‏REST با
`1e999` هم گرفته می‌شود؛ qty ‏`add_order_item`/save/REST
غیرمتناهی یا >1e6 رد است. حذف مالیات در save آیتم:
`line_tax` غایب/اسکالر = `paid_item_tax_wiped`، برش
`line_subtotal_tax` و `shipping_taxes` غایب/برش‌خورده هم
در تصمیم پیش‌چک قضاوت می‌شوند — 403 تمیز و صفر تغییر، نه
500 و تغییر جزئی.

## شواهد اجرا (خودم، PHP قابل‌حمل 8.4.23)

- تست تازه `tests/php/Phase2FixRound5ATest.php`:
  **12 تست، 133 assertion، OK** (هر ۱۱ بند بالا رگرسیون دارد).
- هدفمند A: Phase2FixRound5A + Phase2FixRound4A =
  **33 تست، 312 assertion، OK**؛ اکوی کوپن 4E + held approve
  ‏4E = 5 تست، 50 assertion، OK.
- **PHPUnit کامل: 459 تست، 5571 assertion، 2 شکست** — هر دو
  بیرون پارتیشن A و درخت موازی B/C: 
  `Phase2FixRound3ATest::testResumeClaimLostDoesNotExecute`
  (چانکینگ C) و
  `Phase2FixRound4ETest::testMigrationWarningsStructuredAndBanner`
  (متن بنر B). شکست سوم اولیه
  (`price_batch_chunk` بیرون فهرست بسته audit) با افزودن
  رویداد به AuditLog بسته شد.
- اندازه کلاس‌ها پس از اصلاح: MetaCapGuard ‏2858 خط،
  PricingHooks ‏2180، BulkPriceBatch ‏1112 (چانکینگ C شامل)،
  jaamstore-core.php ‏604. رشد MetaCapGuard/PricingHooks
  خلاف سقف ADR-027 است و شکستن درزها بدهی ثبت‌شده می‌ماند
  (D/ارکستراتور).

## فهرست پروب زنده برای E (فروشنده واقعی بدون jaam_refund_orders)

همه با پروتکل سخت E (مارکر اتمیک، بکاپ/بازگردانی DB) و
**صفر تغییر DB** مگر خلافش گفته شود؛ سفارش پرداخت‌شده
completed با date_paid، کوپن مدیر، ردیف مالیات و refund مدیر:

1. `woocommerce_delete_refund` با nonce واقعی صفحه سفارش
   (refund_id تکی و آرایه‌ای) → 403، رکورد refund سالم،
   audit `refund_attempt_rejected/ajax_delete_refund`.
2. `woocommerce_delete_order_note` → 403، یادداشت سالم؛
   مدیر حذف می‌کند → audit `order_note_deleted` پیش از حذف.
3. Cross-order: order_id پرداخت‌نشده + id ردیف پرداخت‌شده
   در save_order_items (qty صفر و برش line_total)،
   calc_line_taxes و add_order_item save-first → 403؛
   موجودی، ردیف و مجموع هر دو سفارش دست‌نخورده.
4. REST PUT پرداخت‌شده: discount_total بالا،
   shipping_total=0، total_tax=0، customer_id دیگر،
   transaction_id جعلی، payment_method عوض‌شده،
   `coupon_lines: []`، tax_lines صفر، meta_data
   `_order_total` → همه 403؛ echo مقدار ماندگار → 200.
   usage کوپن مدیر در همه دست‌نخورده.
5. `remove_order_tax` با rate_id ردیف مالیات واقعی → 403،
   ردیف مالیات در DB سالم.
6. qty ‏2→1 با line_total ثابت (AJAX و REST) → 403،
   موجودی برنگردد؛ REST subtotal ‏10M→8.5M روی ردیف
   تخفیف‌خورده → 403.
7. اکوی کوپن: زیرمجموعه (یکی از دو کوپن) → 403 صادقانه؛
   اکوی دقیق → 200 بدون تغییر مجموع/usage؛ اکوی دقیق در
   orders/batch → 200؛ `coupon_lines: []` در batch → 403.
8. تاریخ حراج: sale ‏۵۰٪ زمان‌بندی‌شده آینده؛ فروشنده
   from را به امروز می‌کشد (متای محصول، quick edit و REST
   date_on_sale_from) → رد/403 و پنجره ماندگار می‌ماند،
   قیمت مؤثر عوض نمی‌شود؛ عقب‌انداختن پنجره عبور می‌کند.
9. Held approve تعارض‌دار (قیمت جاری عوض‌شده) → خطای
   held_conflict و ردیف همچنان در صف تصمیم دیده می‌شود؛
   approve دوباره پس از برگشت قیمت یا reject کار می‌کند.
10. متای سفارش: rename ردیف سفارشی به `_order_total` و
    `_jaam_x` در فرم سفارش، افزودن کلید پول، حذف ردیف
    `_jaam_seller_coupon` → هیچ‌کدام در DB نمی‌نشیند و
    audit `order_meta_rejected` هست؛ تغییر مشروع audit دارد.
11. fee ‏`amount=1e999` و `2000%` → 403، ردیف fee و مجموع
    سالم؛ fee مثبت عادی روی پرداخت‌نشده 200.
12. Tax-wipe: save_order_items بدون line_tax و با
    line_subtotal_tax صفر روی پرداخت‌شده → 403 تمیز (نه
    500)، همه ردیف‌های payload دست‌نخورده (صفر تغییر جزئی).
13. Uninstall روی کپی تست (نه سایت اصلی): آپشن/متای
    هم‌پیشوند بیگانه (`jaam_other_plugin_x`، `_jaam_foreign`)
    سالم می‌ماند؛ متای HPOS/commentmeta/order-itemmeta با
    کلیدهای دقیق، transient ‏`jaamstore_budget_drops`،
    فایل و attachment لوگو حذف می‌شوند؛ نصب دوباره داده
    کهنه از کش نمی‌خواند.

موارد مالک G2 دست نخوردند و جعل نشدند؛ G2 قرمز و بی‌امضا
می‌ماند. `refrence/` دست نخورد.
