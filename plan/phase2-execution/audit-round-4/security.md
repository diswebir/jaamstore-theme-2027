# ممیزی خصمانه فاز ۲ — دور ۴ — امنیت (Security/AppSec)

تاریخ: 2026-12-17. مبنا: HEAD ‏`aea1316` روی `muse-edite` + درخت کاری
فاز ۲ پس از fix-round-3 ‏(A/B/C/D + E-integration). خوانده شد:
`audit-round-3/synthesis.md` و `audit-round-3/security.md` و
`fix-round-3/{A,B,C,D,E-integration}.md` و `task-ledger.md` و
`plan/gate-records/G2.md` و کد core/قالب مربوط. WP زنده در این دور
فعال نشد (طبق تکلیف)؛ ماتریس زنده E قضاوت شد و حمله‌های تازه با
پروب واحد خصمانه (`/tmp/sec-r4-probe.php`) + خواندن سورس ووکامرس
نصب‌شده در `~/workspace/wordpress-test` سنجیده شدند. هیچ کدی
ویرایش، کامیت یا پوش نشد؛ تنها خروجی همین فایل است.

## نمره و حکم

- **سندی/اجرایی (بدون موارد مالک): 9.46 / 10** (جمع کسر 0.54،
  جدول بخش ۳). دور ۳: ‏9.24؛ **بهبود +0.22**.
- **موارد مالک G2 جدا: −0.20** (بخش ۴، بدون تغییر)؛ **نمره ترکیبی
  با مالک: 9.26 / 10** (دور ۳: ‏9.04؛ بهبود +0.22).
- **حکم امنیت: هنوز نه، ولی نزدیک.** هر چهار حمله نام‌دار دور ۳
  (fee ‏`-9,000,000`، برش ردیف به 100، تعداد صفر، کوپن مدیر روی
  سفارش پرداخت‌شده) و پاک‌کردن `date_paid` در ماتریس زنده E تک‌تک
  و batch ‏403 گرفتند و مجموع دست نخورد؛ گیت لایه وو
  (`MetaCapGuard::guardPaidOrderSave`، ‏`MetaCapGuard.php:780`)
  مجموع سفارش پرداخت‌شده را روی هر سطح ذخیره سفارش می‌بندد. اما
  فروشنده از **AJAX ادمین خود وو** (`woocommerce_remove_order_item`
  و `woocommerce_save_order_items` و fee درصدی) ردیف سفارش
  پرداخت‌شده را واقعاً حذف/کم می‌کند و آن تغییر در DB می‌نشیند؛
  فقط مجموعِ prop نجات پیدا می‌کند. تا گیت سطح آیتم بسته نشود
  نمره از 9.5 رد نمی‌شود و نقش `jaam_shop_manager` روی سایت واقعی
  به کاربر داده نشود.
- **حکم کامیت: نه برای تکمیل فاز ۲.** اول fix-round-4 برای بندهای
  ۱ و ۲ بخش ۵، بعد پروب زنده همان حمله‌های آیتمی. G2 قرمز
  می‌ماند و پاس هیچ گیتی ادعا نمی‌شود.

## ۱. شواهد اجرا (خود ممیز، نه ادعای سازنده)

- PHPUnit کامل با PHP قابل‌حمل 8.4.23: **380/380 تست، 4882
  assertion، OK** (مطابق ادعای E).
- پروب واحد خصمانه تازه: نرمال‌سازی پول در برابر تبدیل واقعی
  `wc_format_decimal` وو و `floatval` ‏(۲۹ گونه)، تصمیم
  قبل/بعد پرداخت‌شده (شست‌وشوی وضعیت، تراش 0.01، computed تهی)،
  payload پرداخت‌شده با گونه‌های علمی، جایگزین دوزبانه و
  فاصله‌دار، پیوند دامنه کانال، و ۷ payload ‏SVG روی
  `SvgSanitizer` واقعی. نتایج در بخش‌های ۲ و ۳.
- سورس وو خوانده شد: `wc_format_decimal`
  ‏(`wc-formatting-functions.php:290`)، ‏`WC_AJAX::remove_order_item`
  ‏(`class-wc-ajax.php:1620`)، ‏`save_order_items` ‏(`:1785`)،
  `add_order_fee` ‏(`:1389`)، ‏`wc_save_order_items`
  ‏(`wc-admin-functions.php:305`)، ‏`apply_coupon`
  ‏(`abstract-wc-order.php:1724`)، ‏`maybe_set_date_paid`
  ‏(`class-wc-order.php:355`)، کنترلر REST سفارش و بازپرداخت.

## ۲. آنچه واقعاً بسته شده (اعتبار، با شاهد)

- **کاهش پول سفارش پرداخت‌شده در شکل‌های نام‌دار:** ماتریس زنده E
  (فروشنده واقعی بدون `jaam_refund_orders`، سفارش completed با
  date_paid و مجموع 10,000,000): fee کامادار و فاصله‌دار، برش
  ردیف، تعداد صفر، کوپن ۹۰٪ مدیر، پاک‌کردن date_paid — تک‌تک و
  هر سه batch ‏403 با مجموع دست‌نخورده؛ کوپن روی پرداخت‌نشده 200.
  کد هم درست است: پیش‌چک REST ‏(`MetaCapGuard.php:501`
  ‏`paidPayloadReducesMoney`) + گیت قبل/بعد لایه وو
  (`:471` ‏`paidOrderReductionReason`، ‏`:780`
  ‏`guardPaidOrderSave` روی `woocommerce_before_order_object_save`
  اولویت ۰، پیش از data-store و `save_items()`)، سفارش پایدار
  تازه‌ساخته بدون کش وو، مجموع مؤثر `min(prop, computed)` و
  نگهبان شست‌وشوی date_paid. تست‌ها:
  `testCommaSpaceFeeDetectedOnEveryRestShape`،
  `testPaidDecisionBeforeAfter`، ‏`testPaidPayloadNamedAttacks`،
  `testWooLayerGateThrowsAndAudits`، ‏`testRestPaidPreCheckClean403`.
  مانده‌های تازه در بخش ۳ بندهای ۱ تا ۴.
- **نرمال‌سازی پول برای گونه‌های نام‌دار:** کاما/فاصله/NBSP/
  narrow-NBSP/جداکننده عربی/ارقام فارسی و عربی/منفی یونیکد/اعشار
  عربی همه درست خوانده می‌شوند (`MetaCapGuard.php:425`؛ پروب:
  `-۹٬۰۰۰٬۰۰۰` و `−۹٬۰۰۰٬۰۰۰` هر دو −9,000,000 و BLOCK؛
  سرریز `-999999999999999999999` هم BLOCK؛
  `testNormalizeMoneySeesWhatWooSees`). مانده در بند ۲.
- **audit سه‌کلاسه صادقانه:** ردها حالا checked‌اند
  (`AuditLog.php:139` ‏`recordChecked`، ‏`:162`
  ‏`recordRejection`: یک retry، بعد هشدار پایدار
  `jaam_audit_failure_alert` برای manage_options + ‏error_log) و
  رد سر جایش می‌ماند؛ ابزارهای تب ۷ رویداد `system_tool_run`
  دارند و داخل core قابلیت `system_pages_and_cache` را دوباره
  چک می‌کنند، intent fail-closed و شکست audit تکمیل «موفقیت
  تمیز» نمی‌شود (`SystemTools.php:202`). تزریق خطا تست دارد:
  `testRejectionAuditCheckedWithFallbackAlert`،
  `testRejectionStandsWhenAuditFails`،
  `testSystemToolsAuditedAndCapChecked`،
  `testBatchCompletionAuditFaultInjection`. مانده کوچک در بند ۵.
- **لوگوی SVG میراثی:** هر انتخاب SVG موجود حالا cap + بازپاک‌سازی
  بایت‌تمیز فایل واقعی (`removed === []`) + منشأ (لوگوی جاری یا
  مهر) می‌خواهد؛ لوگوی کثیف میراثی، مهرخورده دست‌کاری‌شده و فایل
  گمشده fail-closed‌اند (`AttachmentGate.php:80`، ‏`:104`؛
  `testLegacyCurrentLogoResanitized`). پروب خودم: onload،
  `href=javascript:`، ‏use بیرونی، `fill=url(...)`،
  ‏foreignObject/script و animate همگی `ok=0` سخت رد شدند و SVG
  تمیز `removed=[]` قبول شد.
- **پیوند دامنه کانال تماس:** برچسب شبکه به دامنه واقعی خودش
  گره خورد (exact/subdomain، بدون userinfo، suffix شبیه‌ساز رد؛
  تلفن→`tel:`، ایمیل→`mailto:`) — ‏`MetaRegistry.php:588`،
  ‏`testChannelDomainBinding`. پروب: `instagram.com.evil.example`
  و `instagram.com@evil.example` و `instagram.com.` هر سه DENY.
  مانده در بند ۷.
- **جایگزین دوزبانه + وتوی شماره مدل:** «آیفون 17 پرو مکس 256» و
  «Apple iPhone seventeen pro max» و «آیفون هفده پرومکس» و حتی
  «آی فون 17 پرو مکس 256» (هم‌پوشانی دقیقاً 0.8) و
  «سامسونگ گلکسی اس 24 اولترا» در برابر Galaxy S24 Ultra همه
  `token_overlap` گرفتند؛ iPhone 16 در برابر 17 درست ESCAPE است
  (وتوی نسل، نه دورزدن) — ‏`SubstituteProductGuard.php`،
  ‏`testSubstituteBilingualMapping`.
- **درون‌ریزی فقط با اثبات فرود:** بازیابی گیرکرده فقط با توکن
  دقیق پس از درون‌ریزی یا برابری مقدارها + پیشروی revision مهر
  `already_applied` می‌زند؛ پیشروی تنها از ذخیره نامرتبط دیگر
  اثبات نیست (`ImportExport.php:238`؛
  `testImportRecoveryOnlyOnLandedProof`،
  `testImportRecoveryLandedSealsApplied`). پیوند توکن هم سالم
  است: کاربر + هش فایل + schema_version پیش از هر چیز، مقادیر از
  رکورد سروری dry-run می‌آیند نه از JSON ارسالی apply، و CAS با
  revision_token. دورزدن تازه‌ای پیدا نشد.
- **رد تک‌ردیفی نگه‌داشته:** ‏`handle_held_reject`
  ‏(`PricingHooks.php:261`) اول gate ‏(bulk_prices + nonce) بعد
  `apply_held_prices` ماتریس (فروشنده: null) می‌خواهد و
  `rejectHeldRow` ‏(`BulkPriceBatch.php:186`) فقط دسته applied و
  ردیف held را با audit fail-closed رد می‌کند؛
  `testHeldSingleRowReject`. مانده یکپارچگی در بند ۸.
- **تب تنبل و پیش‌نویس:** ‏`ajaxTabPanel` ‏(`Panel.php:1228`)
  nonce + قابلیت مشاهده پنل می‌خواهد و تب ناشناخته 422
  `tab_unknown` بی‌مارک‌آپ است (زنده E هم 422)؛ مشتق‌سازی
  قابلیت تب از ماتریس fail-closed است
  (`CapabilityMatrix::tabSaveCapability/canSaveTab`، تب ناشناخته
  برای همه حتی مدیر رد؛ `testThemeDerivesTabCapsFromCapabilityMatrix`).
  پیش‌نویس: ‏`handle_draft` ‏(`PricingHooks.php:352`) از
  `gate('jaam_price_draft')` ‏(`:146`، bulk_prices + nonce) رد
  می‌شود، متای هر کاربر جداست، صفر-انتخاب 422 و پیش‌نویس قبلی
  دست‌نخورده (زنده E؛
  `testDraftAutosaveResponseHonestAndEmptyNeverOverwrites`).
- **کش آپشن:** خواندن از کش شیء فقط می‌تواند CAS را ببازد:
  `raw_option` ‏(`WpdbOptionsDb.php:56`) مقدار کش را می‌دهد ولی
  `cas_update` ‏(`:81`) ‏UPDATE شرطی BINARY روی مقدار دقیق قبلی
  است؛ کش کهنه یعنی expected کهنه یعنی 409، هرگز بازنویسی.
  write-through هم درست است
  (`testRawOptionReadsThroughWpCache`،
  `testSaveWritesThroughCacheWithoutAlloptionsFlush`).
- **مشتق‌سازی قابلیت fail-open پیدا نشد:** ‏`CapabilityMatrix::allows`
  برای action ناشناخته false است، `currentUserAllows` بدون
  `current_user_can` false است، و `canRefund` همان
  `refund_order` ماتریس است (فقط `jaam_refund_orders`).

## ۳. کسرهای سندی/اجرایی (جمع 0.54)

### ۱. ذخیره مستقیم آیتم سفارش پرداخت‌شده از AJAX ادمین وو (−0.26) — اثبات‌شده با سورس

مانده A («direct order-item saves») حاشیه‌ای نیست؛ مسیر عادی
ادمین فروشنده است (`edit_shop_orders` دارد و nonce ‏`order-item`
روی صفحه ویرایش سفارش هست):

- `woocommerce_remove_order_item` ‏(`class-wc-ajax.php:1620`):
  `wc_delete_order_item($item_id)` ردیف را **همان لحظه** از DB
  حذف و موجودی را برمی‌گرداند و یادداشت می‌نویسد؛ بعد
  `calculate_totals(false)` ذخیره می‌کند و گیت ما آن ذخیره را
  می‌اندازد (وو در `WC_Order::save` می‌گیرد و لاگ می‌کند) —
  مجموع prop ‏10,000,000 می‌ماند و رد audit می‌شود، ولی **ردیف
  رفته، موجودی برگشته و گزارش ردیفی کم شده** و پاسخ AJAX هم
  موفقیت با HTML بی‌ردیف است. بازمحاسبه بعدی مدیر/سیستم مجموع
  را به مقدار کم‌شده می‌نشاند (شست‌وشو از دست مدیر) و تا آن
  وقت هر ذخیره فروشنده به‌خاطر `computed < total` قفل است.
- `woocommerce_save_order_items` ‏(`:1785`) →
  `wc_save_order_items` ‏(`wc-admin-functions.php:305`):
  `$item->set_props(total=100)` و `$item->save()` مبلغ ردیف را
  مستقیم پایدار می‌کند و اصلاً ذخیره سفارش در کار نیست تا گیت
  ببیند؛ تعداد صفر هم `$item->delete()` است.
- `woocommerce_add_order_fee` ‏(`:1389`): ‏`add_item($fee)` آیتم
  fee را پایدار می‌کند پیش از آن‌که `calculate_totals` به گیت
  برسد (با مبلغ‌های بند ۲).

این همان کلاس خسارت دور ۳ است با یک لایه تخفیف (مجموع prop و
audit نجات پیدا می‌کنند)؛ برای همین کسرش از 0.50 دور ۳ کمتر
ولی هنوز بزرگ‌ترین کسر دور است. اصلاح: گیت سطح آیتم پیش از
پایدارشدن — هوک‌های `woocommerce_before_delete_order_item` /
‏`woocommerce_before_save_order_items` و پیش‌چک AJAXهای
‏`remove_order_item`/`save_order_items`/`add_order_fee`/
‏`add_coupon_discount`/`remove_order_tax`/`calc_line_taxes` با
همان تصمیم پرداخت‌شده (سفارش پایدار + بدون `jaam_refund_orders`
⇒ ‏403 و هیچ حذف/ذخیره آیتمی).

### ۲. نرمال‌سازی هنوز با وو یکی نیست: علمی/نشانه RTL/درصد (−0.08) — اثبات‌شده با پروب

`normalizeMoneyValue` ‏(`MetaCapGuard.php:425`) هرچه را regex
نشناسد null می‌دهد و آشکارساز null را «پول نیست» می‌خواند، ولی
وو همان رشته را پول منفی می‌خواند (پروب در برابر تبدیل واقعی
`wc_format_decimal` و `floatval`):

- `fee_lines:[{total:"-9000000e0"}]` از آشکارساز رد شد؛ وو
  `e` را حذف و ‏`-90000000` می‌خواند. `"-9000000\u{200F}"`
  (نشانه RTL چسبیده)، `"-9_000_000"`، `"-9000000%"`،
  `"-\u{200B}9000000"` و `"+ -9000000"` همگی detector=pass و
  وو=−9,000,000.
- fee درصدی AJAX ادمین: `amount="-90%"` از
  `guardNegativeFeeAjax` ‏(`MetaCapGuard.php:885`، نرمال‌سازی
  null) رد می‌شود و وو (`class-wc-ajax.php:1389`) آن را
  ‏−90٪ مجموع حساب می‌کند؛ `amount="-9000000e0"` هم با
  `floatval` ‏−9,000,000 است.

روی سفارش پرداخت‌شده گیت لایه وو مجموع را نجات می‌دهد (فقط
403 تمیز REST از دست می‌رود و آیتم fee از مسیر AJAX می‌نشیند —
بند ۱)؛ روی پرداخت‌نشده حکم «fee منفی بدون
`jaam_refund_orders` ممنوع» واقعاً دور زده می‌شود، هرچند
فروشنده روی پرداخت‌نشده برش ردیف را هم دارد و قدرت اقتصادی
تازه‌ای نیست. اصلاح: نرمال‌سازی آینه وو شود — اول همان حذف
`[^0-9.-]` و تک‌نقطه‌کردن `wc_format_decimal` و خواندن
`floatval` برای مسیر AJAX، بعد قضاوت علامت؛ یا هر مقدار
پول‌مانندِ ناشناخته در fee/line/shipping رد شود (fail-closed)،
و `%` در fee AJAX صریح قضاوت شود.

### ۳. شست‌وشوی وضعیت سفارش پرداخت‌شده بی‌date_paid (−0.04) — تصمیم اثبات‌شده، رسیدن محدود

`paidOrderReductionReason` ‏(`MetaCapGuard.php:471`) فقط
پاک‌کردن `date_paid` را نگهبانی می‌کند، نه تنزل وضعیت. پروب:
سفارش `completed` با `date_paid` خالی → ذخیره `pending` با همان
مجموع: null (عبور)؛ بعد کاهش مجموع به 100: null (عبور) — چون
snapshot دوم دیگر پرداخت‌شده نیست. رسیدنش محدود است: وو هنگام
گذار به processing/completed خودش `date_paid` می‌نشاند
(`class-wc-order.php:355` ‏`maybe_set_date_paid`) و REST هم
وضعیت را آخر اعمال می‌کند، پس سفارش پرداخت‌شده بی‌date_paid
فقط میراثی/درون‌ریزی/دست‌کاری DB است — ولی حکم خود A پرداخت‌شده
را «date_paid یا وضعیت» تعریف کرده و نگهبان باید هر دو را
ببندد. اصلاح: تنزل از processing/completed به وضعیت
پرداخت‌نشده برای غیر `jaam_refund_orders` روی سفارش
پرداخت‌شده رد شود (یا date_paid هنگام تنزل مهر شود). تراش
0.01 در هر ذخیره هم از تصمیم رد شد (پروب) ولی با اعشار صفر
تومان و نیاز به میلیون‌ها ذخیره، نظری است و کسر جدا ندارد.

### ۴. شمارش usage کوپن در apply_coupon غیر REST (−0.03) — اثبات‌شده با سورس

`WC_Order::apply_coupon` ‏(`abstract-wc-order.php:1724`):
`save()` گیت ما را می‌خورد و وو خطا را می‌گیرد، ولی بعدش
`recalculate_coupons()` و `increase_usage_count()` و
`wc_update_coupons_usage_counts()` همچنان اجرا می‌شوند. فروشنده
از AJAX ادمین `add_coupon_discount` روی سفارش پرداخت‌شده کوپن
مدیر را بارها «اعمال» می‌کند: تخفیف نمی‌نشیند ولی usage هر بار
یک واحد می‌سوزد تا کوپن محدود مدیر تمام شود. مانده خود A بود؛
حالا مسیر و اثرش دقیق است. اصلاح: پیش‌چک همان AJAX (بند ۱)
یا هوک `woocommerce_order_applied_coupon` پیش از افزایش usage
با برگرداندن شمارش.

### ۵. مانده audit ‏(−0.03)

سه کلاس و ابزارها بسته شدند (بخش ۲)؛ مانده: `auditedRun`
‏(`SystemTools.php:202`) وقتی actor صفر است یا کلاس‌های core
نیستند ابزار را بی‌cap و بی-audit اجرا می‌کند — درز واحد است و
مسیر زنده‌اش (پنل با guardAjax manage_options) بسته است، ولی
هر فراخوان آینده کرون/فیلتر با کاربر صفر همین در را دارد؛ و
هشدار شکست audit یک گزینه تک‌ردیفی است که شمارشش در رقابت
هم‌زمان گم می‌شود. هر دو نظری/کم‌اثرند. اصلاح: درز actor صفر
فقط وقتی `add_filter` هم نیست (محیط واحد) باز بماند.

### ۶. لوگو/SVG ‏(−0.01)

بسته است (بخش ۲). مانده نظری: گیت بر اساس MIME ثبت‌شده قضاوت
می‌کند؛ فایل SVG با MIME ‏`image/png` جعلی از `check()` رد
می‌شود و فقط سرو با content-type درست و nosniff جلوی
sniff را می‌گیرد. آپلود فروشنده به آن MIME نمی‌رسد؛ کسر
حداقلی برای کامل‌نبودن بررسی محتوا در مسیر غیرلوگو.

### ۷. کانال تماس و جایگزین — مانده کوچک (−0.04)

پیوند دامنه برای برچسب دقیق بسته است، ولی برچسب فاصله‌دار
«اینستا گرام» با https هر میزبان قبول شد (پروب) و برچسب
«نقشه» هر مسیر `google.com` (مثل Drive) را می‌پذیرد؛ saver
همچنان manage_options است، پس این دفاع‌درعمق ناقص است نه
دورزدن فروشنده (−0.02). جایگزین دوزبانه برای کاتالوگ نام‌دار
بسته است؛ برندهای بیرون نقشه و فاصله‌گذاری‌های دیگر
(«سام سونگ») هنوز سقف فرمول‌اند (−0.02).

### ۸. سطح‌های تازه B — مانده کوچک (−0.05)

- تب تنبل: هر قابلیت مشاهده پنل (مثلاً فقط
  `jaam_manage_storefront`) می‌تواند HTML هر تبی را بگیرد،
  از جمله orders با مقادیر حساس فقط‌خواندنی (گیرنده‌های
  اعلان) و tools؛ نقش فروشنده هر دو cap را دارد و مقادیر
  حساس طبق §7.1 برای او فقط‌خواندنی‌اند، پس اثرش روی نقش‌های
  سفارشی تک‌cap است، نه فروشنده (−0.03). اصلاح: قابلیت
  مشاهده هر تب جدا چک شود.
- پیش‌نویس: درصد `1e999` به INF در متای خود کاربر می‌نشیند
  (`PricingHooks.php:191` ‏`(float)` بی‌کران)؛ فقط پیش‌نویس
  خودش خراب می‌شود (−0.01).
- رد نگه‌داشته: رد ردیف پس از ساخت بچ فرزند، ردیف را از
  فرزندِ ساخته‌شده حذف نمی‌کند و ذخیره کل بچ در
  `rejectHeldRow` شرطی/اتمیک نیست؛ هر دو کنش مدیرند و
  فروشنده به آن نمی‌رسد (−0.01).

جمع: 0.26 + 0.08 + 0.04 + 0.03 + 0.03 + 0.01 + 0.04 + 0.05 =
**0.54**. (پرچم مرده `$guardingPaidOrderSave`
‏`MetaCapGuard.php:764` که هیچ‌جا true نمی‌شود و fail-open
بودن `guardPaidOrderSave` وقتی سفارش پایدار حل نمی‌شود، در
کسر بند ۱ حساب شده‌اند؛ دومی روی REST با پیش‌چک پوشیده است.)

## ۴. موارد مالک G2 (جدا، جمع 0.20)

بدون تغییر از دور ۳: جلسه تصمیم و امضاهای G2 برگزار/ثبت نشده
(−0.08)؛ پروب‌های ورودی T42/T43 با مالک امنیت رکورد ندارند
(−0.05)؛ شمار واقعی ردیف قیمت و تصمیم کتبی تعویق T61، شواهد
ادمین و لینک CI/پوشش PHP ‏(−0.07). هیچ‌کدام در نمره سندی
شمرده نشدند. G2 همچنان قرمز و بی‌امضاست و T58 باز است.

## ۵. حداقل اصلاح برای عبور از 9.5 از دید امنیت

1. **گیت سطح آیتم سفارش پرداخت‌شده** (بند ۳.۱): پیش‌چک
   AJAXهای آیتمی وو + هوک حذف/ذخیره آیتم، با همان تصمیم
   پرداخت‌شده؛ پروب زنده با فروشنده: حذف ردیف، برش
   `save_order_items`، fee درصدی و کوپن مدیر روی سفارش
   پرداخت‌شده — هر چهار باید بی‌هیچ تغییر DB ‏403 شوند و
   مجموع و ردیف‌ها دست نخورند. (برگرداندن 0.26 + 0.03)
2. **نرمال‌سازی آینه وو** (بند ۳.۲): علمی/RTL/underscore/٪ و
   fee درصدی AJAX قضاوت شوند یا پول ناشناخته fail-closed رد
   شود. (برگرداندن 0.08)
3. نگهبان تنزل وضعیت پرداخت‌شده (بند ۳.۳) و بستن درز actor
   صفر ابزارها (بند ۳.۵). (برگرداندن 0.04 + بخشی از 0.03)

بندهای ۱ و ۲ به‌تنهایی نمره سندی را به حدود 9.8 می‌رسانند.
تا بند ۱ بسته و زنده دوباره اثبات نشود، حکم امنیت «نه»، حکم
کامیت تکمیل فاز ۲ «نه» و دادن نقش فروشنده روی سایت واقعی
ممنوع می‌ماند؛ بقیه بندها برای 9.5 لازم نیستند ولی ارزان‌اند.
