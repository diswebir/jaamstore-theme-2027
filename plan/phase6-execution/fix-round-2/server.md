# فاز ۶ — اصلاح دور ۲، سازنده سرور (بندهای ۱۱ تا ۲۱)

بدون کامیت/پوش؛ تست زنده وردپرس اجرا نشد (یکپارچه‌ساز سریالی،
پروب با assertionهای قوی‌شده به‌روز شد). تست رفتاری تازه:
`tests/php/Phase6Fix2ServerTest.php` (۱۹ تست) +
`tests/js/phase6-fix2-server.test.mjs` (۳ تست).
`refrence/` دست نخورد. فایل مشترک با کلاینت: قالب سبد
(`woocommerce/cart/cart.php`، فقط فیلترهای قلم) و baseline رشد
(اندازه‌های JS وسط کار کلاینت گرفته شد؛ یکپارچه‌ساز پس از فرود
کلاینت دوباره ratchet کند).

- ۱۱ کوپن واردشده + استثنای سفارش جاری: `usageExceeded` برای
  کاربر واردشده هم موبایل/ایمیل را می‌شمارد و `used_by` ایمیلی
  را هم حساب می‌کند؛ حساب تازه با همان موبایل کوپن یک‌بارمصرف
  را تکرار نمی‌کند. استثنای سفارش جاری در هر سه سنجش (سقف کل،
  هرکاربر، هویت) اعمال می‌شود ولی فقط وقتی مصرف همان سفارش
  واقعاً ثبت شده باشد (`recorded_coupon_usage_counts`)؛ پیش‌نویس
  آینده‌نگر Store چیزی کم نمی‌کند. sweep پس از کرشِ شمارش،
  سفارش خودش را لغو نمی‌کند. `Orders/CouponUsageGuard.php:267`،
  `:328`. تست: حساب تازه/ایمیل مهمان/used_by ایمیلی/استثنای
  ثبت‌شده/پیش‌نویس ثبت‌نشده در Phase6Fix2ServerTest — سبز.
- ۱۲ فرم موبایل + نرمال‌سازی همه مسیرها: `mobileForms` همه
  گروه‌بندی‌های هم‌ارز `normalizeMobile` را می‌شمارد (پیشوندها،
  ۴-۳-۴/۳-۳-۴/۴-۲-۲-۳، پرانتز، رقم فارسی/عربی) و
  `woocommerce_before_order_object_save` تلفن را در همه مسیرهای
  نوشتن (Store API، REST هر سه نسخه و batch، ادمین، کلاسیک،
  mode-1) canonical می‌کند؛ Store API پیش از شمارش هویت و حتی
  بدون کوپن نرمال می‌کند. `Orders/CouponUsageGuard.php:135`،
  `:499` و `storeApiUpdateOrder`. تست: فرم‌ها + شمارش سفارش
  قدیمی `(0912) 345-6789` + نرمال‌سازی/تلفن ثابت دست‌نخورده — سبز.
  مانده صریح: ردیف قدیمی با جداکننده کاملاً دلخواه بیرون مجموعه
  فرم‌ها تا اولین ذخیره بعدی (که نرمالش می‌کند) دیده نمی‌شود؛
  اسکن بی‌سقف زیر قفل کوپن عمداً برنگشت.
- ۱۳ انتقال scope: فقط رکورد settled (completed یا lease
  منقضی) منتقل/حذف می‌شود؛ claim زنده درحال‌اجرا جابه‌جا نمی‌شود
  و link/complete/release با owner_token+key در هر scope کار
  می‌کنند؛ نتیجه link بررسی می‌شود و گم‌شدن claim انتشار را
  متوقف می‌کند؛ sweep رکورد منتشرشده را با `response_redacted`
  کامل می‌کند نه پاسخ خالی. `Session/IdempotencyStore.php:200`،
  `:266`، `Orders/OrderCreator.php:707`،
  `Orders/PublishRecoverySweep.php:222`. تست: ورود وسط اجرا +
  complete مالک + انتقال بعدی/replay + complete پس از جابه‌جایی
  scope — سبز. سفارش دوم در رقابت ثبت+ورود ساخته نمی‌شود چون
  claim زنده زیر scope مهمان می‌ماند و retry کاربر همان کلید را
  completed/replay می‌بیند.
- ۱۴ مرز انتشار: نتیجه `update_status` در OrderCreator و sweep
  چک می‌شود (201 با پیش‌نویس گمشده ممنوع؛ false یعنی خطای
  صریح/ماندن برای sweep بعدی)؛ `discardDraft` وضعیت تازه را
  می‌خواند و سفارش منتشرشده را حذف نمی‌کند؛ Error هوک وضعیت پس
  از ذخیره، پاسخ 201 واقعی می‌گیرد نه حذف/شکست.
  `Orders/OrderCreator.php:382`، `:568`، `:608`،
  `Orders/PublishRecoverySweep.php:190`. تست: discard منتشرشده
  حذف نمی‌کند، پیش‌نویس حذف می‌شود — سبز.
- ۱۵ گیت REST batch + bulk پایینی: مسیر
  `/wc/v[123]/orders/batch` پیش‌بررسی create/update دارد و هر
  آیتم گیت‌خورده کل batch را با تغییر صفر رد می‌کند (batch-create
  refunded سفارش جا نمی‌گذارد)؛ bulk `action2` هم پیش‌بررسی و
  بازخورد done/blocked دارد. `Orders/OrderGates.php:258`،
  `:360`. تست رفتاری هر سه نسخه + action2 — سبز.
- ۱۶ retry چندگیرنده: claim گیرنده سه‌حالته شد
  (send/sent/held)؛ sent هرگز دوباره ایمیل نمی‌گیرد، شکست
  wp_mail sub-claim را فوراً قابل‌تصاحب می‌کند تا retry ‏۶۰/۳۰۰
  ثانیه به ناموفق برسد، held و گیرنده خالی claim اصلی را sent
  جعلی نمی‌کنند. `Notifications/MerchantNotifications.php:370`،
  `:464`، `:497`؛ سازنده خالی پایه ایمیل بدون وو هم درست شد
  (`JaamEmailBase.php`). تست رفتاری چندگیرنده: موفق دقیقاً یک
  نسخه، ناموفق در retry، همه ناموفق sent نمی‌شود، گیرنده خالی
  — سبز.
- ۱۷ collaterals + فیلتر قلم سبد: callbackهای پیش‌فرض وو
  (`woocommerce_cart_totals` + `woocommerce_cross_sell_display`)
  حذف شدند، خود هوک برای افزونه‌ها ماند؛ تصمیم صریح: خلاصه
  سفارشی جای totals است و cross-sell در طراحی سبد نیست.
  فیلترهای سطح قلم برگشتند: product/product_id/visible/name/
  permalink/class/thumbnail/price/quantity/subtotal/
  backorder_notification. `inc/Setup/WooCompat.php:71`،
  `woocommerce/cart/cart.php`. تست: حذف هر دو callback — سبز؛
  رندر زنده صفحه سبد با یکپارچه‌ساز.
- ۱۸ بسته حمل + bulk done + headers_sent: `cart_subtotal`
  معنای وو گرفت (displayed subtotal کل سبد) و `address_1`
  اضافه شد؛ نشست وو پس از quote عین قبل برمی‌گردد
  (`shipping_for_package_0` هم)؛ شمارش done bulk نتیجه
  `update_status` و معتبربودن وضعیت را چک می‌کند؛
  `headers_sent` پس از commit دیگر 503 جعلی نمی‌دهد (لاگ صریح،
  پاسخ واقعی می‌ماند). `Orders/ShippingQuote.php:100`،
  `Orders/OrderGates.php:390`، `Api/RestBootstrap.php:158`.
  تست رفتاری هر سه — سبز. تلفن Store API در بند ۱۲ نرمال شد.
- ۱۹ معماری PHP: هر سه چرخه واقعاً شکسته شدند، نه carry —
  `IdempotencyStore` از Api به Session رفت (scope همان هویت
  نشست است؛ owner token داخلی شد تا وابستگی به RestGuard هم
  برود) و ثابت‌های متای سفارش به `Orders/OrderMeta.php` رفتند
  (نام‌های MerchantNotifications::META_* alias ماندند)؛
  Orders→Api و Orders→Notifications و Session→Api صفر شد.
  گارد جهت PHP به `scripts/check-architecture.mjs:45,177`
  اضافه شد (لبه‌های ممنوع + چرخه زیرگراف فاز ۶، با تست منفی
  چرخه مصنوعی). birth-cap همه فایل‌های فاز ۶ (PHP و JS،
  ۴۱ فایل) در `scripts/growth-cap-baseline.json`؛ یادداشت
  معافیت Registry ‏610→686 با دلیل/مالک/جبران/مهلت ثبت شد؛
  baseline ‏RestBootstrap از 445 به واقعیت 328 ratchet-down شد.
  carry صریح: سیم‌کشی تخت `jaamstore-core.php` (ترتیب هوک حساس
  + تست قرارداد رشته‌ای؛ برآورد 0.25–0.5 روز-نفر، مهلت ورود
  فاز ۸) و چرخه‌های قدیمی بیرون زیرگراف فاز ۶ (Catalog↔Api/
  Security/Migration، Options↔Meta/Notifications/Support؛
  گسترش گارد کار فاز ۸). Enqueue در زمان نوشتن +76 بالای سقف
  بود (کار همزمان کلاینت، بند ۸) — یکپارچه‌ساز/کلاینت ببندد.
- ۲۰ شواهد: پروب قوی شد — CAS با برابری وضعیت نهایی wishlist،
  reservation سفارش‌محور (`order_id`)، HPOS با ردیف
  posts/wc_orders در ذخیره برگشته + شمارش کوپن همان ذخیره،
  ایمیل مشتری هم assertion گرفت و ادعا به «گرفتن wp_mail» صادق
  شد، noindex فقط 200، بازنده کوپن 422 واقعی `coupon_invalid`
  (۳ نشست تا سقف نرخ موبایل 429 نسازد)، T20 ثبت‌نام زنده
  تازه/موجود یکدست بدون کوکی ورود. تست‌های رشته‌ای بندهای
  ۸/۱۵/۱۶/۱۸ رفتاری شدند و تست مستقیم retry/گیرنده خالی (۱۷)
  و mode2-code/note (۱۸) اضافه شد؛ همه در Phase6Fix2ServerTest.
  ورودی‌های P0 ‏(T44–T47/T55/T56) در رکورد G6 carry صریح با
  مهلت گرفتند. فلیک Vitest: مظنون نام‌دار تست بودجه JS، مالک
  یکپارچه‌ساز، قاعده ثبت نام/لاگ/مالک در G6.
- ۲۱ اسناد: BUILD-STATE به‌روز شد (f5aea72+a89c0be پوش‌شده،
  اصلاح دور ۲ کامیت‌نشده)؛ رکورد `plan/gate-records/G6.md`
  ساخته شد — قرمز، بدون پاس/امضای جعلی، اقلام باز یکجا؛ شش
  تصمیم مالک با گزینه‌ها/پیشنهاد/پیش‌فرض فعلی/مهلت همان‌جا.

نتیجه تست‌های اجراشده سرور: Phase6Fix2ServerTest ‏19/19،
ترکیب هدفمند فاز ۶ (A/C/Fix1Server/Fix1Client/Integration/
CompareBoard/Fix2) ‏76/76 سبز، phase6-fix2-server.test.mjs
‏3/3، check-architecture سبز، py_compile پروب سبز.
plan-consistency یک شکست دارد که از این دور نیست:
`audit-round-2/seo-perf.md:81` هنوز allowlist نشده — یکپارچه‌ساز
در یکپارچه‌سازی allowlist کند (مثل دور ۱). سوئیت کامل و پروب
زنده با یکپارچه‌ساز است؛ ادعای بستن زنده هیچ بندی نشده است.
