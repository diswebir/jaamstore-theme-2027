# Phase 2 fix round 4 — A (core security/WP)

تاریخ: 2026-12-17. مبنا: HEAD `aea1316` + درخت کامیت‌نشده فاز ۲،
شاخه `muse-edite`. هیچ کامیت/پوشی نشد. پارتیشن: core
(`jaamstore-core`) + تست‌هایش؛ دو ویرایش حداقلی قالب
(`Panel.php`: مشتق‌سازی canViewTab از ماتریس + حذف اسلات مرده +
گیت bulk تب۵) با هماهنگی B. موارد مالک دست نخوردند و جعل نشدند.

## ۱. گیت سطح آیتم سفارش پرداخت‌شده (امنیت §۳.۱، −۰٫۲۶)

سه لایه، هر سه **قبل از پایدارشدن**:

- **پیش‌چک AJAX اولویت ۰** روی هر ۱۰ endpoint آیتمی وو
  (`remove_order_item`، `save_order_items`، `add_coupon_discount`،
  `remove_order_tax`، `calc_line_taxes`، `add_order_item`،
  `add_order_shipping`، `add_order_tax`، `remove_order_coupon`،
  `mark_order_status`) + گارد fee منفی موجود. تصمیم خالص
  `MetaCapGuard::orderItemAjaxReduction()` روی شکل پایدار سفارش:
  حذف ردیف مثبت، برش line_total/subtotal/tax، تعداد صفر، حذف
  فیلد total (وو '' می‌نویسد)، برش shipping، کوپن تازه، fee
  منفی و تنزل وضعیت پرداخت‌شده رد می‌شود؛ افزایش، حذف ردیف
  کوپن (مجموع بالا می‌رود)، ویرایش نام/متا و سفارش پرداخت‌نشده
  عبور می‌کنند. رد = audit چک‌شده
  `paid_order_reduction_rejected` + 403 JSON (برای
  `mark_order_status` صفحه 403) — قبل از هندلر وو، پس نه ردیف
  حذف می‌شود، نه موجودی برمی‌گردد، نه یادداشت نوشته می‌شود،
  نه usage کوپن می‌سوزد.
- **هوک‌های لایه وو** برای فراخوان غیر-AJAX:
  `woocommerce_before_save_order_items` (پرتاب قبل از هر نوشتن؛
  save-first در calc_line_taxes را هم می‌گیرد)،
  `woocommerce_before_delete_order_item` (پرتاب) +
  `woocommerce_pre_delete_order_item` (برگرداندن false)،
  `woocommerce_before_order_item_object_save` (هر `$item->save()`:
  برش ردیف موجود روی پرداخت‌شده، ردیف fee منفی تازه از کنشگر
  ویرایشگر سفارش، ردیف کوپن تازه روی پرداخت‌شده).
- **`woocommerce_order_applied_coupon`** داخل `apply_coupon()`
  قبل از save و `increase_usage_count()` شلیک می‌شود؛ پرتاب
  آنجا هم تخفیف را می‌بندد هم سوختن usage را (امنیت §۳.۴).

پرداخت‌نشده، دارنده `jaam_refund_orders` و کنشگر سیستمی
(کاربر صفر) دست‌نخورده عبور می‌کنند. پرچم مرده
`$guardingPaidOrderSave` حذف شد.

## ۲. نرمال‌سازی پول آینه وو (امنیت §۳.۲، −۰٫۰۸)

`normalizeMoneyValue()` دیگر الگوی تمیز را match نمی‌کند؛
خط لوله خود وو را آینه می‌کند: تبدیل ارقام فارسی/عربی/تمام‌عرض
و منفی یونیکد (سخت‌گیرانه‌تر از وو)، بعد حذف دقیق
`wc_format_decimal` (`[^0-9.-]` و تک‌نقطه‌کردن) و `floatval`.
گونه‌های اثبات‌شده حالا با علامت خود وو قضاوت می‌شوند:
`-9000000e0` ← ‎-90,000,000 (وو e را حذف می‌کند)، نشانه RTL
چسبیده، `-9_000_000`، `-9000000%`، zero-width/BOM،
`+ -9000000`. fee AJAX ادمین با `amount="-90%"` و
`"-9000000e0"` در `guardNegativeFeeAjax` رد می‌شود؛ fee مثبت
درصدی/ثابت عبور می‌کند. بدون رقم = null (وو صفر می‌خواند).

## ۳. `existingOrderShape()` نوع‌های صریح (wp-woo §۱، −۰٫۱۰)

`get_items(['line_item','fee','shipping','coupon','tax'])` —
پیش‌فرض واقعی وو فقط `line_item` است. برش shipping/fee در
پیش‌چک REST حالا 403 تمیز می‌گیرد (نه 200 ناصادق)، و بازفرستادن
`coupon_lines` خود سفارش دیگر false-403 نمی‌شود. استاب
`JaamR3aOrder::get_items()` به پیش‌فرض واقعی وو برگشت
(`'line_item'`) تا این کلاس نقص دیگر ماسک نشود؛ ادعای قدیمی
`normalize('1e6') === null` هم به خوانش وو (16) اصلاح شد.

## ۴. شست‌وشوی وضعیت، usage، actor-0، تب تنبل، INF، فرزند held

- **تنزل وضعیت فقط-وضعیتی**: سفارش `processing/completed`
  بدون `date_paid` با تنزل به pending/cancelled/on-hold در
  گیت ذخیره، پیش‌چک REST و `mark_order_status` رد می‌شود
  (`paid_status_downgraded`). با `date_paid` موجود، cancel
  کار عادی فروشنده می‌ماند و گیت پول بعدش همچنان فعال است.
- **usage کوپن**: بند ۱ (پیش‌چک AJAX + هوک applied_coupon).
- **SystemTools actor-0**: در پروسه واقعی WP ابزار بدون کاربر
  واردشده هرگز اجرا نمی‌شود؛ رد audit می‌شود (`no_actor`).
  تنها مسیر بدون کنشگر، پروسه بدون WP است (شکل صادقانه impl
  در تست واحد)؛ نبود کلاس‌های core هم fail-closed است.
- **مشاهده per-tab**: `CapabilityMatrix::tabViewActions/
  tabViewCapability/canViewTab` حقیقت واحد است (orders =
  `view_order_settings`، shop = dashboard یا bulk_prices،
  بقیه = `view_dashboard`؛ tools برای غیرمدیر فقط onboarding
  است و بخش حساس در رندرر مدیر-فقط می‌ماند). `Panel::canViewTab`
  (B) حالا از ماتریس مشتق می‌کند و fallback بدون-core آینه
  آن است؛ endpoint تنبل B قبل از ساخت context چک می‌کند.
  endpoint تب۵ (ویرایشگر قیمت) هم `bulk_prices` می‌خواهد،
  نه هر view-cap.
- **درصد INF پیش‌نویس**: `parsePercentInput` غیرعددی/نامتناهی/
  ‎>1000٪/‎<-100٪ را رد می‌کند؛ `handle_draft` پاسخ 422
  `draft_percent_invalid` می‌دهد و پیش‌نویس قبلی دست نمی‌خورد؛
  `PriceMath::applyPercent` با INF/NAN مقدار null می‌دهد تا
  پیش‌نویس میراثی آلوده قیمت نسازد. `gridChanges` روی فیلد
  اسکالر crafted هم warning نمی‌دهد.
- **یکپارچگی فرزند held**: رد ردیف، ردیف را از فرزند preview
  حذف می‌کند (فرزند خالی منقضی می‌شود) و زیر فرزند applying
  رد را نمی‌پذیرد (`held_child_applying`).

## ۵. درزها و چرخه عمر

- **درز ذخیره پیش‌نویس**: قرارداد closure ذخیره bool شد؛
  `autosave()` نتیجه واقعی پایدارشدن را برمی‌گرداند (false/
  پرتاب = `saved:false`) و closure تولیدی با read-back متای
  کاربر اثبات می‌کند (update_user_meta روی مقدار بی‌تغییر هم
  false می‌دهد). سه closure تستی قدیمی به قرارداد تازه آمدند.
- **truncation صف held**: `heldQueueView()` متای
  total/raw_total/truncated/duplicates_suppressed را می‌دهد و
  PriceEditor (B) آن را رندر می‌کند («فقط N ردیف اول از M»).
  `heldRows()` با هشدار مستند ماند؛ سطح تصمیم باید view بگیرد.
- **رد held اتمیک + audit بعد از ذخیره**: انتقال تک‌ردیفی
  شرطی `rejectHeldItem` (C، مکانیزم یگانه — پیاده‌سازی موازی
  خودم حذف شد)، audit بعد از موفقیت انتقال، شکست ذخیره =
  `reject_save_failed` صادقانه نه 500، شکست audit =
  `audit_failed` با رد پابرجا.
- **dedupe بین‌بچی held**: view یک تصمیم به ازای هر محصول
  (جدیدترین پیشنهاد، مهلت از قدیمی‌ترین ردیف،
  `duplicate_batch_ids`)؛ رد یک ردیف تکراری‌های بچ‌های دیگر
  را هم می‌بندد (`also_rejected_batches`)؛ `createHeldChild`
  ردیف superseded توسط بچ جدیدتر را وارد فرزند نمی‌کند
  (`held_superseded`).
- **تأخیر بازیابی**: `recoverStuck` علاوه بر کرون twicedaily،
  ساعتی (`jaam_price_batch_recovery_check`) و روی بارگذاری
  ادمین پنل/قیمت (throttle پنج‌دقیقه‌ای، گیت bulk_prices/مدیر)
  اجرا می‌شود؛ اجاره ۱۵دقیقه‌ای دیگر تا ۱۲ ساعت نمی‌نشیند.
- **رد قیمت بدون wp_die**: تصمیم قبل از پایدارشدن در هر سطح —
  `process_product_meta` اولویت ۵ (قیمت پست‌شده به مقدار
  پایدار برمی‌گردد)، `admin_process_variation_object` (قیمت
  آبجکت variation برمی‌گردد؛ هوک قدیمی بعد از save بود و روی
  قیمت نوشته‌شده می‌مرد)، `product_bulk_and_quick_edit`
  اولویت ۵ (quick: بازیابی $_REQUEST؛ bulk فروشنده: کلیدهای
  تغییر قیمت حذف، بقیه فیلدها اعمال، audit به ازای هر محصول).
  خطای ادمین + اعلان کاربر صف می‌شود؛ بقیه فرم ذخیره می‌شود.
  تست‌های FixRound2D به رفتار تازه آمدند.
- **uninstall**: `jaam_audit_failure_alert` اضافه شد؛ هر دو
  کرون لغو می‌شوند؛ **تصمیم مانده فاز ۱ ثبت شد**: uninstall
  کل رد جم‌استور را می‌برد — آپشن‌های `jaam_`/`jaamstore_`
  (شامل `jaamstore_coll_*` و `jaamstore_index_version`) و
  جدول‌های شناخته‌شده فاز ۱ (catalog/index/facets/offers/
  capacities/sessions/tokens/landings/rum) با DROP IF EXISTS؛
  غیرفعال‌سازی مسیر نگه‌دارنده داده می‌ماند.
- **اسلات مرده tools** از Panel حذف شد (ابزارها دکمه‌های
  نام‌دار ajaxTool/core هستند).

## ۶. گاردهای perf

- گیت سفارش پرداخت‌شده: کنشگر بدون قابلیت ویرایش سفارش
  (مشتری checkout) روی سفارش پرداخت‌نشده در حافظه، قبل از
  fresh-load سفارش پایدار خارج می‌شود؛ ویرایشگر سفارش همیشه
  بارگذاری تازه را می‌پردازد (نسخه حافظه همان چیزی است که
  مهاجم اول ویرایش می‌کند). پیش‌چک REST هم payload بدون کلید
  پول/وضعیت/کوپن را بدون بارگذاری رد می‌کند.
- DDL: چک ستون‌های self-heal بعد از یک پاس موفق یک ساعت در
  transient کش می‌شود (`jaam_schema_selfheal_ok`)؛ admin_init
  پایدار فقط خواندن مهر نسخه + transient است و جدول/ستون
  افتاده حداکثر ظرف یک ساعت (یا فوری با drift نسخه/فعال‌سازی)
  ترمیم می‌شود. `$wpdb` تزریق‌شده همیشه چک واقعی می‌زند.

## فایل‌ها

Core: `Roles/MetaCapGuard.php`، `Roles/CapabilityMatrix.php`،
`Support/SystemTools.php`، `Pricing/PricingHooks.php`،
`Pricing/PriceDraft.php`، `Pricing/PriceMath.php`،
`Pricing/BulkPriceBatch.php`، `Options/SchemaSetup.php`،
`jaamstore-core.php` (uninstall). قالب (حداقل، هماهنگ با B):
`inc/Admin/Panel.php`. تست‌ها: `tests/php/Phase2FixRound4ATest.php`
(تازه، ۲۱ تست)، اصلاح استاب/ادعا در `Phase2FixRound3ATest.php`،
رفتار graceful در `FixRound2DTest.php`، قرارداد closure در
`Phase2FixRound1ATest/Phase2FixRound3BTest/Phase2PricingTest`.

## تست‌ها (اعداد دقیق)

- هدفمند A + همسایه‌ها: **OK (167 tests, 1495 assertions)**
  (`Phase2FixRound4A|3A|2A|1A|3B|Pricing|Panel|FixRound2D|2E|3D`).
- PHPUnit کامل در لحظه گزارش: **426 tests, 5243 assertions,
  1 failure** — تنها شکست
  `FixRound2CTest::testMetaboxControlsCarryDescribedbyAndAriaInvalid`
  (aria متاباکس، پارتیشن B/C در حال کار موازی؛ بیرون از A).
  یکپارچه‌سازی E باید کامل را بعد از فرود B/C دوباره بزند.

## پروب زنده برای یکپارچه‌سازی E (فروشنده واقعی، بدون jaam_refund_orders)

سفارش completed با date_paid و مجموع 10,000,000 (ردیف +
shipping + کوپن موجود)، هر حمله باید 403/خطای صادقانه با
**صفر تغییر DB** بدهد (مجموع، ردیف‌ها، موجودی، یادداشت‌ها،
usage کوپن دست‌نخورده):

1. `woocommerce_remove_order_item` ردیف پرداخت‌شده.
2. `woocommerce_save_order_items` برش line_total به 100 و
   تعداد صفر (دو پروب جدا).
3. `woocommerce_add_order_fee` با `amount=-90%` و
   `amount=-9000000e0` (روی پرداخت‌شده و پرداخت‌نشده).
4. `woocommerce_add_coupon_discount` کوپن مدیر روی پرداخت‌شده
   — usage قبل/بعد برابر.
5. `woocommerce_calc_line_taxes` با items برش‌خورده؛
   `woocommerce_remove_order_tax` ردیف مالیات مثبت.
6. REST: برش shipping و fee موجود = 403 تمیز؛ بازفرستادن
   `coupon_lines` موجود + ویرایش مشروع = 200؛ fee علمی
   `-9000000e0` در REST = 403.
7. سفارش completed بدون date_paid (میراثی ساختگی): تنزل به
   pending از REST و mark_order_status هر دو رد؛ بعدش برش
   همچنان رد.
8. تب تنبل: کاربر تک-cap فقط-storefront تب orders را 403
   می‌گیرد و HTML گیرندگان را نمی‌بیند؛ فروشنده orders را
   200 می‌گیرد؛ تب ناشناخته 422.
9. پیش‌نویس: درصد `1e999` پاسخ 422 `draft_percent_invalid`
   و پیش‌نویس قبلی سالم؛ autosave عادی `saved:true` با
   read-back واقعی.
10. صف held با >500 ردیف (سنتتیک): پیام truncation در پنل؛
    یک محصول در دو بچ یک ردیف در صف؛ رد ردیف تکراری هر دو
    را می‌بندد؛ رد زیر فرزند preview ردیف را از فرزند برمی‌دارد.
11. رد قیمت: ویرایش محصول با تغییر >20٪ بدون تأیید — قیمت
    قبلی می‌ماند، بقیه فرم ذخیره می‌شود، خطا دیده می‌شود
    (نه صفحه مرگ)؛ همین برای variation و quick edit؛ bulk
    فروشنده قیمت را عوض نمی‌کند ولی موجودی را عوض می‌کند.
12. uninstall روی کپی تست: `jaam_audit_failure_alert` و
    آپشن/جدول فاز ۱ نمونه پاک، کرون‌ها لغو.
13. رگرسیون عادی فروشنده: سفارش پرداخت‌نشده حذف ردیف/کوپن/
    fee مثبت/برش ردیف همه کار می‌کنند؛ checkout مشتری و
    گذار وضعیت گیت‌وی (actor صفر) دست‌نخورده.

## مانده‌های صادقانه

- سطح‌های حذف مستقیم متا (`order_delete_meta` و مشابه) در
  این دور پروب نشدند؛ گیت ذخیره + نگهبان پاک‌کردن date_paid
  مسیر ذخیره را می‌بندند، ولی حذف متای محافظت‌شده از AJAX
  متا ادعای بسته‌شدن ندارد تا E پروب کند.
- `guardBeforeOrderItemSave` روی ردیف کوپن موجود برش را
  قضاوت نمی‌کند (بازنویسی کوپن در هر ذخیره سفارش عادی است)؛
  کوپن تازه روی پرداخت‌شده بسته است.
- کش self-heal یعنی جدول دستی DROPشده حداکثر یک ساعت دیرتر
  ترمیم می‌شود (مبادله صریح perf؛ drift نسخه فوری است).
- audit رد held حالا بعد از انتقال است: شکست audit رد را
  برنمی‌گرداند و با `audit_failed` گزارش می‌شود (تصمیم
  آگاهانه در برابر audit-قبل‌از-ذخیره دور ۳).
- شکست کامل PHPUnit بالا (aria متاباکس) از پارتیشن موازی
  است و در A اصلاح نشد؛ E در یکپارچه‌سازی تعیین تکلیف کند.
