# سازنده C فاز ۶ — سند ۰۳ (علاقه‌مندی/سبد/تسویه/سفارش/ادمین)

HEAD آغاز `3a12a0d`؛ بدون کامیت/پوش؛ `refrence/` دست‌نخورده.
تصمیم رضا حفظ شد: وضعیت سفارش/کوپن از ووکامرس، نقش‌ها از وردپرس.

## ساخته شد

core `wp-content/plugins/jaamstore-core/src/Orders/` (۱۴ فایل):
`OrderInput` (موبایل `09…`، استان کد وو، رد کلید ناشناخته/HTML)،
`TrackingCode` (`JM`+۲۶، فقط HMAC+last4، صدور دوباره با سقف
۳/۲۴ساعت، ۱۰/عمر، ۱۰/فروشنده؛ الفبا ۳۲تایی با `-` به‌عنوان نماد
۳۲م چون حروف بدون I/L/O ‏۲۳ + ارقام ۲–۹ ‏۸ = ۳۱)، `AccountGuard`
(ضد IDOR، کلید سفارش، دانلود، redirect داخلی)،
`OrderStatusRegistrar` (`wc-jaam-awaiting`؛ پرداخت‌نشده/غیرقابل‌پرداخت/
خارج گزارش/داخل رزرو)، `StockReservation` (API وو، بدون دست‌کاری
آپشن سراسری؛ مدت حالت۱ = مهلت پنل×۶۰+۶۰)، `ReservationExpiry`
(Action Scheduler گروه `jaamstore-orders`، لغو فقط از awaiting)،
`PublishRecoverySweep` (۱۵دقیقه، CAS اجاره، حذف draft یتیم >۳۰دقیقه)،
`CouponUsageGuard` (سقف مجموع همه سطح‌ها، قفل نام‌دار صعودی، شمارش
مهمان با موبایل/ایمیل HPOS+سازگاری، رد REST کوپن فروشنده)،
`OrderDto` (invariant، `shipping_unknown`، تومان، شمسی الگوریتمی)،
`ShippingQuote` (نرخ سبد زنده وو)، `OrderCreator` (توالی حالت۱ زیر
قفل موبایل روی idempotency سازنده A؛ رد استعلامی/گروهی/غیرقابل‌خرید؛
replay بدون کد کامل)، `CheckoutContract` (پل `order_mode` پنل به
`inquiry|gateway`، اولویت endpoint، فرم حالت۱)،
`PaymentReturnHandler` (stamp یک‌باره حالت۲، رزرو دوباره failed)،
`OrderGates` (بستن برگشت دستی، گیت بازپرداخت ادمین/REST/AJAX)،
`OrderAdminColumns` (HPOS+سازگاری، جستجوی دقیق کد/موبایل، bulk،
صدور دوباره با دلیل+نانس+capability).

سایر core: `Security/BucketLimiter.php`، `Security/AuthRateLimit.php`
(`authenticate` اولویت ۵؛ قفل حساب فقط با ≥۳ IP؛ ثبت‌نام/بازیابی
یکدست؛ خاموشی App Password فروشنده/XML-RPC)،
`Security/OrderAntiAbuse.php` (honeypot+token HMAC+حداقل ۳ثانیه)،
`Notifications/MerchantNotifications.php` + `JaamOrderEmail.php`
(claim اتمیک، suppress ماندگار، retry ‏۱/۵/۱۵، lease ‏۱۰دقیقه،
نشان زنده فقط `jaam_manage_orders`، بدون پیامک)،
`Api/OrderTraceEndpoint.php` (فقط POST، ۴۰۴ یکدست، نرخ ۵/۱۵دقیقه).

مشترک (حداقلی): `Api/RestBootstrap.php:241` routeهای
`POST /orders|/shipping/quote|/orders/trace`؛
`Migration/Registry.php:70,211` گام `20261219_007_orders`
(`jaam_order_tracking`+`jaam_notification_claims`، SCHEMA 7)؛
`jaamstore-core.php` register سرویس‌ها؛ `Roles/AuditLog.php`
رویدادهای تازه؛ `Options/OptionsSchema.php` تب۶
(`order_expiry_hours` ۴۸، `order_max_active_per_mobile` ۳،
`order_max_qty_per_product` ۲۰ — دو سقف آخر انتخاب C، نه حکم صریح
پلن)؛ `Support/SystemTools.php` محتوای تسویه بدون shortcode +
برگه‌های wishlist/tracing؛ `scripts/check-architecture.mjs`
کانن ماژول‌ها با Session/Orders طبق درخت حاکم؛
`scripts/check-woo-template-versions.mjs` نسخه‌های pinned.

قالب: ۱۶ override ووکامرس (cart/checkout/myaccount) با `@version`
دقیق وو 11.3.2، `page-templates/template-{wishlist,tracing}.php`،
`assets/js/orders.js` (سبد، quote، submit با Idempotency-Key، نمایش
یک‌باره کد، پیگیری POST، علاقه‌مندی با chunk چهارتایی ids و انتقال
سبد فقط-add)، `inc/Setup/Enqueue.php` context orders.

پروب‌ها (شاهد سورس وو پین‌شده، نه زنده):
`tests/probes/{reserve-stock,session-rest,coupon-gates}/record.md`.

## تست هدفمند

- `tests/php/Phase6CTest.php`: **۱۹ تست، ۱۵۵ assertion، سبز**
  (phpunit فقط همین فایل؛ سوئیت کامل/زنده اجرا نشد).
- lint همه PHPهای C + `node --check orders.js`: سبز.
- `check-architecture.mjs`: سبز. `check-woo-template-versions.mjs`: سبز.
- `check-growth-cap.mjs`: قرمز روی `Registry.php` (+۷۶) و
  `RestBootstrap.php` (+۳۴۷) — رشد مشترک A/B/C؛ baseline یکپارچه‌سازی.

## شکاف‌های صادقانه (ادعای اثبات زنده نیست)

1. پروب‌های T32–T34 فقط سورس‌محورند؛ هم‌زمانی رزرو/کوپن، شمارش
   مهمان HPOS+سازگاری، ایمیل deferred و جستجو/bulk ادمین زنده
   سنجیده نشده‌اند. فیکسچر/دیف بصری T31 ساخته نشد.
2. ثبت‌نام یکدست ناقص: ایمیل موجود پاسخ یکدست+ایمیل اطلاع دارد،
   اما برابری کامل مسیر ایمیل تازه (پیام/مقصد/نبود ورود خودکار)
   اثبات نشده.
3. یادداشت سفارش همیشه فعال است (`note_enabled=true`)؛ کلید پنل
   متناظر پلن وصل نشده.
4. شمارش سفارش فعال موبایل فقط ۵۰ awaiting اخیر را می‌خواند؛ زیر
   بار ممکن است سقف دور بخورد.
5. escalation اعلان: ساعت کاری شنبه–پنجشنبه ۹–۱۷ تهران هست،
   تعطیلات رسمی و یادآوری دقیق هر ۴ ساعت کاری کامل نیست.
6. sweep بازیابی همه قدم‌های توالی اصلی (به‌ویژه شمارش کوپن) را
   به‌اندازه OrderCreator بازاجرا نمی‌کند.
7. CSS اختصاصی برخی کلاس‌های تازه (مثل `.wishlist-grid`) بررسی
   نشده؛ bundleها/manifest را C بازسازی نکرد (کار موازی A/B).
