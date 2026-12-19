# ممیزی امنیت/AppSec فاز ۶ — دور ۱ (HEAD 441fa66)

**نمره: 7.5/10 — رأی تکمیل: نه** (بار >9.5 بدون نقص اثبات‌شده برآورده نیست؛ ۶ نقص اثبات‌شده زیر).
روش: خواندن هدفمند پلن ۰۱/۰۳ + A/B/C/E، بازرسی کد سطح‌های تازه، پروب مستقل
(`/tmp/p6-sec-probe.php`، PHP 8.4.23 پروژه؛ زنده اجرا نشد)، تست هدفمند خودم:
`phpunit --filter Phase6ATest|Phase6CTest|Phase6CompareBoardTest` → **OK (34 tests, 240 assertions)**.
پروب: ماتریس Origin ‏۱۵/۱۵ PASS؛ ۳ FAIL اثبات‌شده (نقص ۳، ۵، ۶).

## نقص‌های اثبات‌شده (به ترتیب شدت)

1. **دورزدن سقف ساخت نشست + پرکردن جدول `jaam_sessions`:** `RestBootstrap::scope()`
   (`Api/RestBootstrap.php:331`) با `ensureForMutation()` نشست مهمان می‌سازد، بدون سقف
   `session_create_hour/day` که فقط در State/Cart هست (`Api/StateEndpoint.php:237`،
   `Api/CartEndpoint.php:289`). در `POST /orders`، ‏scope پیش از اعتبارسنجی/نرخ
   OrderCreator ساخته می‌شود (`RestBootstrap.php:355`) و در `POST /shipping/quote`
   برای باکت نرخ (`:393`). نانس مهمان عمومی است؛ هر درخواست بدون کوکی = یک ردیف تازه،
   حتی با بدنه نامعتبر. نرخ سفارش ۵/ساعت داخل OrderCreator بعد از ساخت نشست است.
   اصلاح: سقف ساخت نشست در خود `ensureForMutation`/scope مشترک + نرخ پیش از ساخت.
2. **مسابقه موازی نرخ ورود و پیگیری (check-then-hit):** `authenticate@5` فقط شمارنده را
   می‌خواند (`Security/AuthRateLimit.php:131`) و شکست بعد از سنجش رمز شمرده می‌شود
   (`:193`)؛ انفجار موازی حدس رمز همه پیش از ثبت اولین شکست از گیت می‌گذرند و سقف
   ۵/۱۵دقیقه دور می‌خورد (پلن ۰۳ §۲.۴ تست تلاش موازی می‌خواست). همین الگو در پیگیری:
   `Api/OrderTraceEndpoint.php:52` خواندن شمارنده، `:65` ضربه فقط روی شکست.
   اصلاح: ضربه اتمیک روی تلاش (رزرو) و برگشت/epoch روی موفقیت، یا قفل شمارنده.
3. **گیرکردن idempotency پس از شکست انتشارِ لینک‌شده (پروب FAIL):** لینک سفارش
   (`Orders/OrderCreator.php:336`)، بعد شکست → حذف پیش‌نویس → `release()` فقط
   `order_id IS NULL` را حذف می‌کند (`Api/IdempotencyStore.php:193`) و تصاحب اجاره هم
   همان شرط را دارد (`:128`)؛ sweep روی سفارش حذف‌شده بی‌عمل برمی‌گردد
   (`Orders/PublishRecoverySweep.php:109`). تلاش مجدد همان کلید تا پاک‌سازی ۲۴ساعته
   `409 in_progress` می‌گیرد (پروب: retry بعد از انقضای اجاره = `in_progress`).
   اصلاح: release/sweep رکوردِ سفارش حذف‌شده را آزاد کند؛ `complete()` برگشتی هم
   در cart/order نادیده گرفته می‌شود (`Api/CartEndpoint.php:93`، `OrderCreator.php:390`).
4. **شمارش حساب در ثبت‌نام/بازیابی (نقص پذیرفته C هم هست):** ایمیل موجود پاسخ یکدست
   می‌گیرد (`Security/AuthRateLimit.php:266`) ولی ایمیل تازه مسیر بومی وو را می‌رود
   (ساخت حساب + ورود خودکار + مقصد دیگر)؛ هیچ هندلر یکدست‌سازی نیست. بازیابی هم فقط
   نرخ دارد (`:304`) و پیام بومی وو برای موجود/ناموجود فرق می‌کند. مغایر ۰۳ §۲.۴.
5. **نشت جمع سبد استعلامی در CartDTO (پروب FAIL، با تخفیف زنده):** قلم استعلامی
   `unit/line=null` است ولی `subtotal/total` خام وو برمی‌گردد (`Api/CartDto.php:31,45`)؛
   پروب: ‏۲×۷۷۷۰۰۰ → `total=1554000`. زنده، `guardCartLoaded` فاز ۵ خط استعلامیِ والد را
   هنگام لود نشست حذف می‌کند، اما خود DTO سطح تازه امن نیست و **استعلامیِ واریانت**
   اصلاً سنجیده نمی‌شود (`CartDto.php:71` فقط والد؛ `OrderCreator.php:140` هم فقط والد،
   درحالی‌که `CartEndpoint.php:196` واریانت را رد می‌کند — ناسازگاری سطوح).
   اصلاح: جمع‌ها بدون خط استعلامی/تودرتو + چک واریانت در DTO و انتشار سفارش.
6. **قفل‌شدن کاربر با ردیف حساب منقضی (پروب FAIL):** ردیف حساب منقضیِ پاک‌نشده:
   `findByUser` ‏null (`Session/SessionStore.php:97`)، درج با UNIQUE(user_id) بی‌اثر،
   `ensureAccountRow` ‏null (`:159`) → همه mutationهای کاربر تا کرون روزانه
   `core_unavailable`. اصلاح: احیای ردیف منقضی با UPDATE/CAS.

## نقص‌های متوسط/کم (اثبات کد، بدون پروب زنده)

7. **حالت تسویه فقط رندر است، سرور اجرا نمی‌کند:** `POST /orders` در حالت gateway هم
   سفارش حالت۱+رزرو می‌سازد؛ تسویه کلاسیک در حالت inquiry هم باز است
   (`Orders/CheckoutContract.php:19` فقط فیلتر رندر؛ OrderCreator حالت را نمی‌خواند).
8. **پیگیری:** `canTrace=true` بدون Origin/نانس (`Api/OrderTraceEndpoint.php:27`)؛
   سوزاندن باکت کد (۵ شکست) پیگیری مشروع را ۱۵دقیقه می‌بندد؛ زمان پاسخ یکدست نیست
   (بدقالب سریع، معتبر با DB+سفارش)؛ موفقیت شمارنده را ریست نمی‌کند (برخلاف docblock).
   آنتروپی کد (۱۳۰ بیت، `Orders/TrackingCode.php:42`) حدس را ناممکن می‌کند؛ DoS واقعی است.
9. **چرخش/ادغام نشست کامل نیست:** خروج ردیف مهمان را باطل نمی‌کند، فقط کوکی کلاینت را
   منقضی می‌کند (`Session/SessionLifecycle.php:180`)؛ ادغام+انتقال scope تراکنشی نیست و
   نتیجه `transferScope` نادیده و حذف مهمان بی‌قید است (`:161`،
   `Api/IdempotencyStore.php:211`) — شکست انتقال یعنی تلاش پس از ورود سفارش دوم می‌سازد.
10. **scope جایگزین مشترک NAT:** شکست ensure → `guest:hash(IP)`
    (`Api/RestBootstrap.php:343`)؛ مهمان‌های یک IP ‏scope/idempotency مشترک می‌گیرند.
11. **سقف موبایل فقط ۵۰ awaiting اخیر** (`Orders/OrderCreator.php:455`، پذیرفته C):
    زیر بار سقف فعال/محصول دور می‌خورد. sweep بازیابی هم شمارش کوپن را بازاجرا نمی‌کند
    (`PublishRecoverySweep.php:164` انتشار بدون `wc_update_coupon_usage_counts`).
12. **توکن فرم** ۲۴ساعته، قابل‌استفاده‌مجدد و بی‌پیوند نشست/IP
    (`Security/OrderAntiAbuse.php:36`)؛ honeypot+۳ثانیه تنها مانع رباتِ دارای توکن است
    (نرخ‌ها سر جایشان‌اند). نرخ ارسال با limiter ‏null ‏fail-open است
    (`RestBootstrap.php:390`؛ فقط نبود wpdb).
13. **کد کامل حالت۲ هرگز به مشتری نمی‌رسد** (`Orders/PaymentReturnHandler.php:52` دور
    انداخته، فقط last4 در `:91`)؛ مغایر ۰۳ §۴.۲ (نمایش در order-received) — مشتری بدون
    صدور دوباره فروشنده پیگیری نمی‌کند. از نظر نشت امن، از نظر قرارداد ناقص.
14. ریز: `allowedOrigin` با home/siteurl خالی fail-closed نیست
    (`Api/RestGuard.php:173`، پروب INFO)؛ `emitCookies` با headers_sent موفقیت خاموش
    برمی‌گرداند (`RestBootstrap.php:175`، مغایر §۵.۲.۴)؛ `AccountGuard` هیچ‌جا صدا زده
    نمی‌شود و IDOR کاملاً به وو بومی تکیه دارد (تست منفی زنده ندارد).

## سالم تأییدشده

- Origin دقیق §۵.۱: ماتریس پروب (www/بدون-www/زیرمبدأ/پسوند/null/userinfo/پورت/
  Referer/کلون استیجینگ) همه درست؛ نانس+Origin روی همه mutationها
  (`Api/StateEndpoint.php:60`)، نگاشت `nonce_expired` دامنه‌دار (`RestBootstrap.php:123`)،
  `private,no-store` همه پاسخ‌ها، نرخ تغییردهنده‌ها fail-closed (`RestGuard.php:285`).
- نشست: توکن ۲۵۶بیتی هش‌شده، ضدتثبیت، CAS نسخه، سقف ۱۰۰/۴، ادغام+حذف مهمان در ورود،
  GET /state بی‌نشست بدون ساخت (شاهد E زنده 19/19 هم هست).
- idempotency: claim اتمیک UNIQUE، اجاره CAS، replay بدون کد کامل، redact ذخیره.
- کد پیگیری: HMAC+last4 فقط، صدور دوباره با سقف ۳/۲۴ساعت+۱۰ عمر+۱۰ فروشنده زیر قفل
  نام‌دار و دلیل اجباری (`Orders/TrackingCode.php:169`)؛ **ایمیل‌ها (مشتری/فروشنده/
  صدور دوباره) فقط last4** (`Notifications/MerchantNotifications.php:309`،
  `Orders/OrderAdminColumns.php:324`)؛ کد در لاگ/ستون ادمین/پاسخ ذخیره نیست.
- قیمت: مقایسه از DtoPrice استعلامی‌امن (`Catalog/ComparisonBoard.php:145`)، افزودن سبد
  دیوار بازگشتی گروهی/استعلامی (`Api/CartEndpoint.php:183`)، روزانه فقط can_buy،
  علاقه‌مندی از DTO کاتالوگ؛ کوپن زیر قفل صعودی، گیت بازپرداخت/برگشت دستی،
  App Password فروشنده و XML-RPC خاموش (`Security/AuthRateLimit.php:70`).

## شرط رأی مثبت

بستن نقص‌های ۱ تا ۶ با تست هدفمند هرکدام (ساخت نشست از orders/shipping، انفجار موازی
ورود، retry پس از شکست انتشار، یکدستی ثبت‌نام/بازیابی، sentinel جمع سبد+واریانت،
احیای ردیف منقضی) و تصمیم/اصلاح ۷ و ۹؛ بعد ممیزی مجدد. کامیت/پوش نشد؛ refrence/ دست نخورد.
