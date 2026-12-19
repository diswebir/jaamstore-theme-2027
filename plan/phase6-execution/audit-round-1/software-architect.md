# ممیزی معماری فاز ۶ — دور ۱ (HEAD 441fa66)

**نمره: 7.8/10 — رأی تکمیل فاز ۶: NO** (بار >9.5 بدون نقص اثبات‌شده برآورده نیست؛ تعویق‌های صریح E هم PASS نیستند). زنده اجرا نشد؛ پروب‌ها استاتیک/هدفمند خودم. کامیت/پوش نشد، `refrence/` دست نخورد.

## نقاط قوت اثبات‌شده
- ثبت route فقط در `src/Api/RestBootstrap.php:36,87,251,257,267`؛ `node scripts/check-architecture.mjs` سبز.
- manifest: هر ۲۵ ورودی `js-manifest.json` از نظر bytes+sha256 با دیسک دقیق‌اند (پروب خودم)؛ ۹ فایل بیرون manifest فقط admin/tinymce‌اند. gzip manifest = مینی‌فای تحویلی ADR-032 (`Enqueue.php:1335`)، نه خام — صادقانه و sha-قفل.
- ماژول‌های Session/Orders/Api در کانن‌اند؛ بیشتر فایل‌های تازه <۳۷۰ خط؛ سبد فقط آینهٔ سرور (`store.js:1-18`)، `price_changed` کلاینتی مستند و قیمت به سرور نمی‌رود (`store.js:414-453`).
- تست هدفمند خودم: `phase6-integration + phase6-a` = ۱۰/۱۰ سبز.

## نقص‌های اثبات‌شده (به ترتیب شدت)

### A1. بودجهٔ JS با تعریف تازه دور زده شده؛ بار خودکار از سقف رد می‌شود
`Enqueue.php:172` (jsImportGraph) فقط static را می‌شمارد و dynamic را «معوق» فرض می‌کند، ولی Store بدون قصد کاربر با `requestIdleCallback(timeout:1500)` روی همهٔ صفحات لود می‌شود (`main.js:80-84`) و تری با اولین state دارای compare خودکار می‌آید (`main.js:142-149`). بازحساب خودم از manifest (gzip تحویلی، گراف static مسیر + Store + گراف تری):
home 12928→**20902/20480**، archive 17280→**25254/22528**، single 17648→**25622/22528**، daily 14861→**22835/22528**؛ فقط compare/orders زیر سقف می‌مانند. یعنی کاربر برگشتیِ دارای مقایسه در ۴ مسیر سقف README §7 را می‌شکند و هیچ گاردی نمی‌بیند: تست بودجه (`tests/js/fix-round2-a.test.mjs:439-446`) هر entry را تنها می‌سنجد نه جمع مسیر، و برای چانک‌های dynamic فرانت برخلاف پنل هیچ lazy-budget/session-cap نیست (`:468-502` فقط admin). اعداد static گزارش E هم بازتولید نشدند (اختلاف +۱۵۰ در بیشتر مسیرها، daily ‏18668 در برابر 14861 من) و روشش مستند نیست.
**اصلاح:** یا سقف مسیر شامل بار خودکار (idle/state) شود و JS کم/تری واقعاً intent-only شود، یا ADR صریح با سقف جلسهٔ فرانت مثل پنل؛ تست جمع مسیر + بودجهٔ هر چانک dynamic.

### A2. «قرارداد واحد Store» در عمل دو کلاینت است
`orders.js:52` کلاینت REST دوم خودش را دارد (request/uuid/fa/money تکراری) و مستقیم `/cart/update` ‏(`:114`)، `/state` ‏(`:150,400`)، `/state/wishlist/toggle` ‏(`:155,369`)، `/cart/add` ‏(`:382`) می‌زند و بعد با `jaamStore.load()` ‏(`:26`) هم‌گام می‌شود — نقض صریح پلن `06/01 §3.1` («هیچ کامپوننتی وضعیت خودش را جدا نگه نمی‌دارد») و ادعای E. به‌علاوه `compare-store.js` آداپتور سوم است و شکل‌ها دوگانه‌اند: `toggleWishlist→ids` ولی `toggleFavorite/toggleCompare→{active,ids}` (`store.js:414-432`). state زنده و قابل‌تغییر بیرون داده می‌شود: پروب خودم `u.state.wishlist.ids.push(999)` موفق بود و `getState()===state` (`store.js:423-424`)؛ هر مصرف‌کننده می‌تواند بدون emit وضعیت را خراب کند.
**اصلاح:** orders.js فقط از Store (متدهای cart/wishlist) + endpointهای orders/quote/trace از یک کلاینت مشترک؛ snapshot یخ‌زده/کپی در getState؛ یک شکل برگشتی.

### A3. چرخهٔ ماژولی و گارد معماری ناتوان از دیدنش
گراف `use` خودم: `Session→Api` و `Api→Session` (چرخه؛ `Session/SessionLifecycle.php:6` به `Api\IdempotencyStore`)، `Orders→Catalog,Notifications,Options,Pricing,Roles,Security` و `Notifications→Orders` (چرخهٔ دوم)، `Api→Catalog,Orders,Security,Session,Support`. `check-architecture.mjs` فقط محل route، نام ماژول‌ها و چند رشتهٔ کاتالوگ در قالب را چک می‌کند؛ جهت وابستگی/چرخه/مرز Session-Orders-Api اصلاً گارد ندارد، پس «architecture: clean» ادعای مرز نیست. Idempotency مال Api نیست، زیرساخت مشترک است و باید به ماژول خنثی (مثلاً Support/Session) برود؛ اعلان سفارش باید رویداد/پورت باشد نه وابستگی دوطرفه.
**اصلاح:** قانون جهت وابستگی در اسکریپت + شکستن دو چرخه؛ تست منفی که چرخهٔ مصنوعی را قرمز کند.

### A4. رشد فایل: baseline شسته شد، فایل‌های تازهٔ بزرگ بی‌سقف‌اند
دیف فاز ۶ روی `scripts/growth-cap-baseline.json`: ‏`RestBootstrap 98→445` و `Registry 610→686` بدون به‌روزرسانی note/ADR-027 exemption (note خودش می‌گوید عبور از cap نیازمند exemption مکتوب است)؛ ادعای E «cap تضعیف نشد» برای این دو فایل نادرست است و RestBootstrap همین حالا 458 خط (+13 بالای baseline تازه) با مسئولیت‌های مخلوط است: ثبت route کاتالوگ+state/cart+orders، نگاشت نانس، صدور کوکی، اسکیمای args، و handlerهای create/quote/trace (`RestBootstrap.php:32-458`). هیچ فایل تازهٔ فاز ۶ در baseline نیست (برخلاف رویهٔ فاز ۳/۵ «capped at birth»): `Orders/OrderCreator.php` ‏665 خط (create+publish+کوپن+سقف موبایل+idempotency چهار متد، `:31-665`)، `CouponUsageGuard.php` ‏438، `RestGuard.php` ‏369، `store.js` ‏538، `orders.js` ‏426 — همه بی‌سقف رشد.
**اصلاح:** سقف تولد برای همهٔ فایل‌های فاز ۶، ثبت exemption/دلیل baseline، استخراج handlerهای orders از RestBootstrap و seamهای OrderCreator پیش از رشد بعدی.

### A5. هاردکد و شکنندگی سیم‌کشی
fallback ‏`'/wp-json/jaamstore/v1'` در `main.js:48`، `orders.js:15` و `store.js:56` (و `loginUrl='/my-account/'` در `store.js:58`) خلاف «کاملاً داینامیک/بدون هاردکد» و روی پیوند یکتای ساده/زیرپوشه می‌شکند؛ استخراج restBase با regex روی URL کاتالوگ (`main.js:45`) هم قرارداد شکننده است. سرور باید restBase را یک‌جا رندر کند و نبودش خطای صریح باشد، نه حدس.
همچنین سیم‌کشی سرویس‌ها دستی و تخت در `jaamstore-core.php:711-722` (814 خط) رشد می‌کند؛ ثبت ماژول‌محور لازم است پیش از فاز ۷.

## تعویق‌های صریح (PASS نیستند)
پروب‌های هم‌زمانی رزرو/کوپن و HPOS، دیف بصری/baseline مقایسه و T31، ثبت‌نام یکدست، کلید پنل یادداشت سفارش، سقف ۵۰ سفارش فعال موبایل، escalation تعطیلات، sweep ناقص، picker غیرهم‌دسته، کلیک پیش از لود Store، constructor ایمیل‌ها (E-integration §شکاف‌ها ۱–۵) — همه باز و مالک‌دارند؛ تا بسته‌شدن، تکمیل فاز ۶ قابل اعلام نیست.

## جمع‌بندی
اسکلت درست است (ماژول‌ها، route واحد، manifest قفل‌شده، Store آینه‌ای)، اما سه ادعای مرکزی یکپارچه‌سازی — بودجه زیر سقف، قرارداد واحد، cap تضعیف‌نشده — با پروب مستقل رد می‌شوند. اصلاح A1+A2+A4 و گارد A3 پیش‌شرط عبور از 9.5 است.
