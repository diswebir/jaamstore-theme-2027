# سازنده A فاز ۶ — سند ۰۱ (Store + REST) — گزارش

## ساخته شد
- نشست: `src/Session/SessionStore.php:1-295` (هش توکن، CAS روی PK+version، سقف ۱۰۰/۴، ادغام ورود، پاک‌سازی)؛ `SessionLifecycle.php:1-221` (resolve بی‌ساخت، ساخت در اولین POST، ادغام+ابطال کوکی مهمان در wp_login، خروج بدون نشت، کرون روزانه)؛ `LegacyCartMigration.php:1-68` (پلنر مهاجرت یک‌طرفه).
- REST: `src/Api/RestGuard.php:1-369` (Origin دقیق §۵.۱ با ثابت‌های سرور و fail-closed کلون، envelope خطای حاکم، نرخ‌های §۵.۴ روی jaam_rate_limits و fail-closed تغییردهنده‌ها، بدنه سخت‌گیر)؛ `IdempotencyStore.php:1-265` (claim اتمی، lease ۱۲۰ث CAS، replay بدون کد JM، انتقال scope، peek بدون نرخ)؛ `WooSessionInitializer.php:1-154` (§۵.۲؛ کوکی وو از فیلتر خودش گرفته و روی پاسخ REST صادر می‌شود)؛ `CartDto.php:1-126` (فقط از WC()->cart؛ استعلامی = قیمت null)؛ `StateEndpoint.php:1-300` (GET /state بی‌نشست بدون ساخت هیچ نشست/کوکی + نانس تازه؛ toggle/clear هر دو فهرست)؛ `CartEndpoint.php:1-332` (هفت اعتبارسنجی §۶.۱، واریانت دقیق، سقف ۲۰/موجودی، idempotency اجباری add).
- ثبت routeها فقط در `Api/RestBootstrap.php:55` (state/cart؛ نگاشت nonce_expired روی rest_post_dispatch اولویت ۵ در `:123`؛ صدور کوکی rest_pre_serve_request در `:155`؛ `canQuoteShipping/canCreateOrder` برای B/C). سیم‌کشی: `jaamstore-core.php:711` (یک خط).
- مهاجرت: `Migration/Registry.php:68,171` گام `20261219_006_sessions_idempotency` (اسکیمای حاکم §۸ عیناً، بدون ستون سبد/id) و `SCHEMA_VERSION=6`.
- پیام خطای REST عین کاتالوگ ۰۸/۰۲ به `Support/ErrorMessages.php` افزوده شد.
- کلاینت: `assets/js/store.js:1-453` (سه برش، خوش‌بینانه+برگشت دقیق، توالی، بازیابی نانس §۳.۳، آفلاین/احراز، مهاجرت legacy یک‌باره، بایند بج/کارت)؛ `assets/js/catalog-client.js:1-110` (آداپتور T10 با گارد ids)؛ `main.js` ایمپورت داینامیک Store (گراف preload دست نخورد). Toast موجود (`ui/toast.js`) از قبل §۳.۴ را داشت؛ دست نخورد.

## تست هدفمند (سوئیت کامل/زنده با یکپارچه‌ساز)
- `tests/php/Phase6ATest.php`: ۸ تست/۴۹ assert سبز (CAS، سقف/ادغام، یکتایی ردیف حساب، ماتریس Origin، idempotency claim/replay/lease/transfer، نرخ fail-closed، legacy/attributes/body، دامنه نگاشت نانس).
- `tests/js/phase6-a.test.mjs`: ۶ تست سبز (خوش‌بینانه/برگشت، resync toggle، دابل‌کلیک، سبد غیرخوش‌بینانه+تکرار با همان کلید، مهاجرت یک‌باره، گارد کاتالوگ).
- php -l همه فایل‌های لمس‌شده سبز.

## قرارداد Store برای B/C
- `window.jaamUi.store`: `state{wishlist{ids,status},compare{ids,status},cart{data:CartDTO,status},loaded}`، `subscribe(fn)`، `toggleWishlist/toggleCompare/clearWishlist/clearCompare(id)`، `addToCart({productId,variationId,attributes,quantity})`، `updateCartItem(key,qty)`، `load()`. خطاها throw با `{code,messageFa,fields,details,status}`؛ Toast خطا+تلاش دوباره داخل Store است (دوباره Toast نزنید).
- بج‌ها: `[data-jaam-badge=wishlist|compare|cart]` و `[data-jaam-compare-count]` خودکار؛ کارت: `[data-jaam-card-action=favorite|compare|cart]` داخل `[data-product-id]`.
- سرور برای C: `RestBootstrap::canCreateOrder/canQuoteShipping`، `RestGuard::{error,respond,rateCheck,bodyErrors,jsonBody}`، `IdempotencyStore::{claim,complete,release,peek,transferScope,redact}` (complete با orderId+codeLast4؛ کد کامل هرگز ذخیره نمی‌شود)، `WooSessionInitializer::init()` پیش از هر خواندن سبد، `CartDto::fromWooCart()`. scope = `user:{id}` یا `guest:{session_hash}`.
- B: انتخابگر مقایسه از `catalog-client.js: fetchCatalog(restBase,{context:'catalog',ids:[...]})`؛ تری از `store.state.compare.ids` + subscribe.

## شکاف صادقانه / برای یکپارچه‌ساز
- `scripts/check-architecture.mjs` قرمز است: ماژول‌های Session/Orders در کانن ADR-031 اسکریپت نیستند (درخت پلن ۰۰/۰۲ آن‌ها را دارد)؛ به‌روزرسانی کانن اسکریپت با یکپارچه‌ساز.
- `js-manifest.json` فایل `catalog-client.js` را ندارد (main/store به‌روزند)؛ بازتولید با یکپارچه‌ساز (B همزمان روی manifest/Enqueue بود).
- تست قدیمی `Phase3FixATest` نسخه اسکیما را ۵ assert می‌کند؛ با گام ۰۰۶ باید ۶ شود (دست نخورد تا تعارض نشود).
- پرچم `price_changed` §۶.۱.۶ پیاده نشد: اسکیمای حاکم بدنه cart/add قیمت موردانتظار ندارد و CartDTO فیلد اضافه نمی‌پذیرد؛ قیمت تازه همیشه در پاسخ هست. تصمیم با ممیزی.
- پروب‌های T33/T44/T45/T55/T56 و تست زنده دو-درخواستی مهمان (کوکی→state) اجرا نشد؛ رفتار وو از سورس پین‌شده خوانده شد (initialize_cart مشتری را هم می‌سازد؛ کوکی از فیلتر woocommerce_set_cookie_enabled).
- فایل مشترک لمس‌شده: Registry، ErrorMessages، jaamstore-core.php (۱ خط)، main.js، RestBootstrap. refrence/ دست نخورد. کامیت/پوش نشد.
