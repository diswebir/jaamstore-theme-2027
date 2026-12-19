# ممیزی معماری فاز ۶ — دور ۲ (HEAD f5aea72)

**نمره: 8.5/10 — رأی تکمیل فاز ۶: NO** (بار میانگین >9.5 بدون نقص اثبات‌شده برآورده نیست؛ نقص‌های زیر اثبات‌شده‌اند). هیچ کد/کامیت/پوش نشد؛ `refrence/` دست نخورد. ادعاها با کد و اجرای خودم راستی‌آزمایی شد، نه گزارش سازنده‌ها.

## بسته‌شده‌های واقعی (شاهد خودم)
- **تک‌کلاینت Store (A2 بسته):** در کل JS فرانت `fetch(` فقط در `store.js:66`، `catalog-client.js:91` (خواندنیِ کاتالوگ)، `archive-filters.js:236` و `header-search.js:66` است؛ `orders.js` هیچ fetch/نانس/مسیر REST ندارد و از `jaamStore`/`store.api()` می‌رود. state فقط snapshot یخ‌زده بیرون می‌رود (`store.js:92,469-470`). شکل برگشتی toggleها یکدست شده.
- **هاردکد `/wp-json` (A5 نیمه‌بسته):** در JS و قالب‌ها صفر مورد؛ `restBase/loginUrl/stateRoute/trayRoute` از سرور تزریق می‌شود (`ClientConfig.php:57-73`) و نبود restBase خطای صریح است (`main.js:60-63`)، نه حدس.
- **بودجه (A1 نیمه‌بسته):** سقف‌های مسیر بالا نرفته‌اند (`Enqueue.php:327-330` همان 20480/22528/17408)؛ idle-load حذف و Store روی مسیرهای state خودکار و به بودجه مسیر شارژ می‌شود (`Enqueue.php:335` AUTO_CHUNKS)؛ مسیر stateless نه چانک دارد نه GET /state. برای ۵ چانک lazy سقف سخت هست (`Enqueue.php:337-341`) و وابستگی گرافشان (timings/compare-store) از قبل در first-load است، پس فعلاً undercount نیست. بازحساب خودم از manifest (gzip تحویلی، گراف static + Store): home 17751، archive 22104، single 22474، daily 19760، compare 18574، orders 18217 — همه زیر سقف. تست هدفمند خودم: `phase6-fix1-client` 24/24 سبز.
- **seam رشد:** RestBootstrap از 458+ به 327 خط رسید (ثبت route فقط) و `Api/OrderRoutes.php` 298 و `inc/Setup/ClientConfig.php` 102 با birth-cap وارد baseline شدند؛ diff baseline نسبت به دور ۱ فقط همین دو افزوده است، هیچ baselineای در این دور بالا نرفت. `check:growth-cap` و `check:architecture` با اجرای خودم سبز؛ گارد چرخه JS اضافه شده (`check-architecture.mjs:82`، rule 5).
- **plan-consistency سبز واقعی:** اجرای خودم ۰ شکست، ۱ هشدار (manifest بصری ناموجود = PASS نیست).

## نقص‌های اثبات‌شده باز

### B1. چرخه‌های ماژولی PHP دست‌نخورده‌اند و گارد جهت هنوز نیست (A3 باز)
گراف `use` خودم روی `src/**`: ‏`Session→Api` (`Session/SessionLifecycle.php:6` به `Api\IdempotencyStore`) و `Api→Session`؛ `Orders→Notifications` (`Orders/OrderCreator.php:7`) و `Notifications→Orders` (`Notifications/MerchantNotifications.php:6-8`)؛ به‌علاوه `Orders→Api` (`OrderCreator.php:564` ساخت مستقیم IdempotencyStore). سازنده کلاینت صریح گفت PHP سمت سرور است و گزارش سرور در این باره ساکت است؛ `check-architecture.mjs` فقط چرخه JS را می‌گیرد و هیچ قانون جهت/چرخه PHP ندارد، پس «architecture: clean» هنوز ادعای مرز نیست. اصلاح: Idempotency به ماژول خنثی، اعلان سفارش به رویداد/پورت، قانون جهت PHP در اسکریپت + تست منفی چرخه مصنوعی.

### B2. بار خودکارِ تری و مگامنو به سقف مسیر شارژ نمی‌شود (A1 کامل بسته نیست)
تری با اولین state دارای compare، بدون قصد کاربر در همان صفحه، خودکار لود می‌شود (`main.js:185-187`) و مگامنو روی دسکتاپ بدون قصد (`main.js:161`، `loadDesktopNav` با matchMedia)؛ هر دو «lazy» حساب شده‌اند و در first-load نیستند. با اعداد بازحساب خودم + manifest (tray 1760، megamenu 1793): archive کاربر برگشتی دسکتاپ 22104+1760+1793=**25657 > 22528** و single دسکتاپ 22474+1793=**24267 > 22528**. سقف‌های جلسه فقط داخل تست‌اند (`phase6-fix1-client.test.mjs:89-110`)، در README/ADR ثبت نشده‌اند و عملاً سقف مسیر + جمع بودجه lazyاند (قیود مستقلی اضافه نمی‌کنند). اصلاح: یا شارژ بار خودکار به سقف مسیر، یا ADR صریح سقف جلسه با ثبت در پلن؛ تست بودجه lazy هم گراف چانک را بسنجد نه فقط خود فایل را تا import آینده فرار نکند.

### B3. birth-cap بیشتر فایل‌های فاز ۶ هنوز نیست؛ baselineهای قدیمی تمیز نشده‌اند (A4 نیمه‌باز)
`check-growth-cap.mjs` فقط فایل‌های داخل baseline را می‌سنجد و از فاز ۶ فقط OrderRoutes/ClientConfig وارد شده‌اند. بی‌سقف مانده‌اند: `Orders/OrderCreator.php` 713 خط، `Notifications/MerchantNotifications.php` 830، `Orders/CouponUsageGuard.php` 595، `Api/RestGuard.php` 375، `Session/SessionStore.php` 340 و در JS ‏`store.js` 660 و `orders.js` 602 (هیچ فایل JS در baseline نیست). رشد +500 خطی هرکدام امروز سبز می‌ماند. همچنین baseline ‏`Migration/Registry.php` در فاز ۶ از 610 به 686 بالا رفته و note هنوز exemption/deltای آن را ندارد؛ baseline ‏RestBootstrap روی 445 مانده درحالی‌که فایل 327 است، یعنی تا 495 می‌تواند بی‌صدا برگردد (ratchet-down نشده). `Enqueue.php` ‏1713 = baseline ‏1664 +49، یک خط تا سقف. اصلاح: birth-cap همه فایل‌های فاز ۶ (PHP+JS)، ثبت دلیل Registry، ratchet-down RestBootstrap به 327.

### B4. بدهی سیم‌کشی تخت (A5 نیمه‌باز)
`jaamstore-core.php` ‏814 خط و ثبت دستی تخت ماژول‌ها (`:711-736`) بدون ثبت ماژول‌محور ادامه دارد؛ با ورود فاز ۷ این seam گران‌تر می‌شود. کاتالوگ هم کلاینت خواندنی جدا دارد (`catalog-client.js`) — دامنه‌اش جداست و نقص نیست، ولی قرارداد «یک کلاینت» باید صریحاً Store=state/orders و catalog=read-only نوشته شود.

## carry صریح (PASS نیستند، به‌تنهایی رأی نه ندادند)
پوشش PHP سنجیده نشده (نبود درایور)، دیف بصری T17/T31 و CWV اندازه‌گیری نشده (هشدار plan-consistency پابرجاست)، گیت G6 قرمز. شواهد یکپارچه‌ساز (PHPUnit 1176/1176، Vitest 693/693، پروب زنده 36/36) را به‌عنوان گزارش پذیرفتم و بازاجرا نکردم؛ چک‌های معماری/رشد/plan-consistency و تست بودجه را خودم اجرا کردم.

## وضعیت بندهای دور ۱ این صندلی
A1 نیمه‌بسته (B2)، A2 بسته، A3 باز (B1)، A4 نیمه‌باز (B3)، A5 نیمه‌باز (هاردکد بسته، سیم‌کشی B4). تا B1+B2+B3 بسته نشوند، عبور از 9.5 ممکن نیست.
