# JS-P0-T06 — موجودی CSS رفرنس (۷ فایل، بازاستخراج اصلاحی دور ۱)

منبع: 00/01 §۳ (۶ ماژول + globals). `telegram.css` جزو این ۷ فایل نیست و حذف دمو است (`plan/00/demo-removal.md`). استخراج اصلاحی: کامنت و رشته پیش از پارس حذف می‌شوند (با حفظ شماره خط) و کلاس فقط از پیش‌درآمد سلکتور (متن پیش از `{`) خوانده می‌شود؛ پس `.css` داخل `@import "./styles/navigation.css"` (`globals.css:2`) کلاس نیست و شمرده نمی‌شود. اسکریپت بازتولید ذخیره‌شده: `plan/phase0-execution/css-inventory-extract.py` (اجرا: `python3 plan/phase0-execution/css-inventory-extract.py`؛ همه شمارش‌های این سند و مقادیر فقط‌دموی زیر را بازتولید می‌کند و ناهم‌خوانی با عددهای سند یعنی خروجی غیرصفر).

## شمارش اصلاح‌شده (تیتر معتبر)

- جمع کلاس یکتای هر فایل (با تکرار بین فایل‌ها): **335**؛ کلاس یکتای سراسری: **290**؛ از این‌ها **9 کلاس دمو** در `navigation.css` است (.download-bar, .download-bar-actions, .download-bar-btn, .download-bar-detail, .download-bar-inner, .download-bar-text, .download-bar-word, .download-btn-label, .footer-download) و حذف می‌شود؛ **کلاس واقعی قابل انتقال: 281**. عدد قدیمی «۳۳۶ کلاس» باطل است (شامل `.css` جعلی و دمو و جمعِ به‌ازای فایل بود).

- `@media` کل: **44**؛ از این‌ها 1 مورد غیرعرضی (`prefers-reduced-motion` در `globals.css:766`) و 3 مورد داخل بخش دموی navigation (خط‌های ۱۳۷، ۱۴۲، ۱۸۸) است که با دمو حذف می‌شود؛ پس مدیای عرضیِ قابل انتقال **40** است. مقادیر عرض یکتا (29 مقدار، شامل مرزهای بازه‌ای min/max و 960 دمویی): 1330, 1300, 1180, 1160, 1159, 1080, 1050, 1040, 960, 959, 835, 775, 740, 735, 730, 720, 651, 650, 460, 425, 390, 388, 380, 374, 372, 370, 364, 354, 346.

- رنگ هگز: **240 مقدار شش‌رقمی یکتا** (268 ظهور) و با فرم‌های ۳/۴/۸رقمی (آلفا) روی هم **289 مقدار یکتا، 328 ظهور**؛ از این‌ها **16 مقدار فقط‌دمو**ست (14 شش‌رقمی + 2 هشت‌رقمی، هر 29 ظهور دمو در بخش نوار دانلود `navigation.css:1-196`) و در فهرست پایین علامت «دمو، حذف می‌شود» دارد، پس **قابل انتقال: 273 مقدار یکتا (226 شش‌رقمی)، 299 ظهور**. مبنای توکن‌سازی فاز ۱ (`01/02 §4.1`) فقط مقادیر قابل انتقال است و مقدار فقط‌دمو توکن نمی‌شود — رنگ هاردکد بیرون فهرست قابل انتقال در قالب یعنی رنگ تازه بدون ثبت کنتراست.

- اندازه فونت: **400 اعلام، 49 مقدار یکتا** (فهرست کامل پایین)؛ 9 ظهور در بخش دموست ولی هیچ مقداری فقط‌دمو نیست (مثلاً `11.5px` در `navigation.css:131` دموی است ولی در globals/content/shop/storefront هم هست)؛ **قابل انتقال: 391 اعلام، هر 49 مقدار**.
- وزن فونت: **101 اعلام، 13 مقدار یکتا** (فهرست کامل پایین)؛ 7 ظهور در بخش دموست ولی هیچ وزنی فقط‌دمو نیست؛ **قابل انتقال: 94 اعلام، هر 13 مقدار** (93 عددی + `inherit`)، که **34 اعلام آن وزن میانی** است: 450: ‏1، 550: ‏4، 650: ‏12، 750: ‏11، 850: ‏6 (پس از حذف ۴ ظهور میانی بخش دموی ناوبری از 38 میانیِ ۷ فایل). همین 94/34 مبنای شاهد فونت `01/02 §3.1` است؛ شمارش شامل `telegram.css` دموی حذف‌شده (111 اعلام، 41 میانی) شاهد حاکم نیست.
- z-index: **23 اعلام، 14 مقدار یکتا** (فهرست کامل پایین)؛ مقدار `42` (`navigation.css:6`) فقط‌دمو و علامت‌خورده است؛ **قابل انتقال: 22 اعلام، 13 مقدار**.
- سایه: **26 اعلام، 25 مقدار یکتا** (فهرست کامل پایین)؛ سایه `0 3px 12px #ffda2038` (`navigation.css:68`) فقط‌دمو و علامت‌خورده است (ظهور دموی دوم `none` در خط 83 مقدار واقعی هم دارد)؛ **قابل انتقال: 24 اعلام، 24 مقدار**.

| فایل | خط | بایت | gzip | کلاس یکتای فایل | @media |
|---|---:|---:|---:|---:|---:|
| `refrence/src/app/globals.css` | 777 | 12816 | 3486 | 32 | 5 |
| `refrence/src/app/styles/navigation.css` | 1401 | 25091 | 5522 | 76 | 10 |
| `refrence/src/app/styles/storefront.css` | 1662 | 29927 | 6272 | 71 | 14 |
| `refrence/src/app/styles/shop.css` | 1208 | 21641 | 4491 | 62 | 5 |
| `refrence/src/app/styles/compare.css` | 516 | 9982 | 2414 | 26 | 3 |
| `refrence/src/app/styles/content.css` | 729 | 13300 | 2879 | 33 | 3 |
| `refrence/src/app/styles/orders.css` | 635 | 10753 | 2487 | 35 | 4 |

جمع خطوط ۷ فایل: 6928 خط (شمارش با `wc -l`). ایمپورت‌ها در `refrence/src/app/globals.css:1` تا `:8` (شامل `telegram.css:8` که حذف می‌شود).

## نقشه ماژول CSS به مسیر و امکان‌پذیری سقف (شاهد، نه بودجه)

بودجه فقط README §۷ است؛ اعداد زیر gzip رفرنس خام‌اند (بدون حذف دمو و بدون توکن‌سازی) تا معلوم شود ترکیب هر مسیر زیر سقف همان ردیف جا می‌شود یا نه. مبنا: پایه = globals+navigation؛ هر مسیر فقط یک ماژول صفحه می‌کشد. **تک‌محصول storefront نمی‌کشد** (قفل `01/02 §6.2`): استایل کارت/ریل مرتبط از بخش کارت `globals.css` می‌آید، وگرنه ترکیب پایه+shop+storefront از سقف ردیف تک‌محصول رد می‌شود.

| مسیر | ماژول‌ها | gzip رفرنس خام (الحاقی) | حکم |
|---|---|---:|---|
| پایه همه صفحات | — | 8214 B | زیر سقف ردیف مسیر |
| خانه | پایه+storefront | 13581 B | زیر سقف ردیف مسیر |
| فروشگاه/دسته/تک‌محصول/قیمت روزانه | پایه+shop؛ storefront ممنوع | 11831 B | زیر سقف ردیف مسیر |
| مقایسه | پایه+compare | 9927 B | زیر سقف ردیف مسیر |
| مجله/مقاله/خدمات/404 | پایه+content | 10400 B | زیر سقف ردیف مسیر |
| سبد/تسویه/پیگیری/حساب | پایه+orders | 10047 B | زیر سقف ردیف مسیر |
| ⚠️ تک‌محصول با storefront (ممنوع) | از سقف ردیف تک‌محصول README §۷ رد می‌شود؛ همین ترکیب در قالب ممنوع است | 17241 B | رد |

### تخصیص افزوده‌های قالب و باندل تحویلی هر مسیر (یکپارچه‌سازی فاز ۱، ADR-026؛ شاهد اصلاح دور ۱)

تخصیص دور اصلاح ۵ (320 و 640 و 1024 و 1792، جمع 3776) بر نمونه
پروتوتایپ استوار بود و نمونه توکن فقط بلوک 16متغیره `:root` رفرنس
(235) بود؛ توکن‌سازی کامل سند فاز ۱ گام ۲ هر 256 رنگ قابل انتقال
`--c-<hex>` را توکن کرد و هر 256 توکن در ماژول‌ها مصرف شده است
(شمارش مصرف در یکپارچه‌سازی فاز ۱: صفر توکن رنگ بی‌مصرف)، پس
تخصیص 640 با کوچک‌کردن صادقانه دست‌یافتنی نبود و با ADR-026
تخصیص توکن‌ها 2600 شد و هیچ سقف مسیری شل نشد.

**روش بازتولیدپذیر شاهد (اصلاح دور ۱؛ عددهای قبلی 818/2138/1010
روش ثبت‌شده نداشتند و کنار گذاشته شدند):** همه اندازه‌ها با
`allocationEvidence()` در `scripts/build-css-bundles.mjs` از روی
منبع بازمحاسبه و در تست assert می‌شوند (Node zlib، gzip سطح 9):
هسته توکن = `tokens.css` پس از حذف هر خط اعلام `--c-*`
(رجکس `^\s*--c-[\w-]+:[^;]+;\n`)؛ شکل فشرده = خروجی
`minifyCss(tokens.css)` همان سازنده باندل؛ بخش کارت = برش
`globals.css` از نشانگر کامنت `/* Product card` تا نشانگر
`/* Accessibility` (انحصاری). مقادیر جاری در
`assets/css/bundles/bundle-manifest.json` (`allocations`) ثبت‌اند:

| افزوده | اندازه‌گیری جاری (gzip سطح 9) | تخصیص (ADR-026) |
|---|---:|---:|
| `@font-face` فونت (`fonts.css`) | 306 | 320 |
| توکن‌ها (`tokens.css`، شامل هر 256 رنگ `--c-*`) | 2505 | 2600 |
| هسته توکن بدون `--c-*` (شاهد روش بالا) | 876 | — |
| توکن کمینه‌شده (شاهد روش بالا) | 2130 | — |
| استایل کارت منتقل‌شده به globals (برش نشانگرها) | 1012 | 1024 |
| reset (`reset.css`) | 908 | 1792 |

جمع تخصیص 320+2600+1024+1792 = **5736** است و تست هر چهار سقف
تخصیص (از جمله 2600 و 1024) را assert می‌کند. این جمع روی gzip
خام رفرنس افزوده نمی‌شود: توکن‌سازی بایت رنگ را از ماژول‌های
رفرنس به `tokens.css` منتقل می‌کند و افزودن جمع تخصیص به خام
رفرنس همان بایت را دوباره می‌شمارد؛ مدل «خام + تخصیص» دور
اصلاح ۵ برای همین کنار گذاشته شد.

**باندل تحویلی واقعی (اصلاح دور ۱؛ جدول در یکپارچه‌سازی اصلاح دور ۳ E پس از کد A/B/C از فایل تحویلی نهایی بازمحاسبه شد):** تحویل هر مسیر یک فایل
باندل الحاقی/کمینه‌شده است (`scripts/build-css-bundles.mjs` ←
`assets/css/bundles/bundle-<route>[-nofont].css`)، نه شش فایل جدا؛
جدول زیر gzip همان فایل تحویلی است (خوانش 1024). ستون «تحویلی
امروز» نسخه `-nofont` است چون فایل فونت هنوز نیامده و
`@font-face` چاپ نمی‌شود؛ ستون «با فونت» نسخه کامل آینده است و
هر دو زیر سقف‌اند. تست T23 هر دو نسخه هر مسیر را می‌سنجد:

| مسیر | تحویلی امروز (nofont) | با فونت | سقف ردیف مسیر | حاشیه (با فونت) |
|---|---:|---:|---:|---:|
| خانه (پایه+storefront) | 15091 | 15241 | 19456 | 4215 |
| فروشگاه/دسته/تک‌محصول/قیمت روزانه/فرود/جستجو (پایه+shop) | 14082 | 14235 | 17408 | 3173 |
| مقایسه (پایه+compare) | 12214 | 12364 | 15360 | 2996 |
| مجله/مقاله/خدمات/404 (پایه+content) | 12633 | 12785 | 15360 | 2575 |
| سبد/تسویه/پیگیری/حساب (پایه+orders) | 12348 | 12500 | 15360 | 2860 |
| پایه تنها | 10647 | 10798 | 15360 | 4562 |
| پنل کلاسیک (fonts+tokens+admin-panel) | 2671 | 2821 | 10240 | 7419 |
| ادیتور کلاسیک (fonts+tokens+editor-style) | 2130 | 2297 | — | — |

عبور هر افزوده از تخصیصش یا هر مسیر از سقفش یعنی کوچک‌کردن همان
افزوده/مسیر یا ADR تازه، نه شل‌کردن سقف مسیر؛ سنجش نهایی در گیت
فاز ۵ روی باندل همان روز تکرار می‌شود و عددهای بالا شاهد فاز ۱‌اند،
نه معافیت آینده. ماشه بازبینی زودهنگام: حاشیه تخصیص توکن فقط
95 بایت است؛ هر افزوده توکنی تازه پیش از ورود باید همین شاهد را
دوباره بسنجد و عبور از 2600 یعنی ADR پیش از ادغام، نه کشف در گیت.

### جمع تخصیص CSS پنل کلاسیک (`admin-panel.css`)

پنل کلاسیک ماژول رفرنس ندارد؛ جمع زیر تخصیص داخلی عددی است (نه
اندازه‌گیری) و حاشیه‌اش تا سقف ردیف پنل README §۷ با خوانش 1024 برابر
3072 است: چیدمان پنل 2048، تب‌ها و فرم‌ها 2048، متاباکس‌ها 1536،
جدول‌ها و قیمت گروهی 1024 و اعلان و مودال 512؛ **جمع تخصیص 7168**.
عبور از تخصیص هر بخش یعنی شکستن ورودی CSS پنل یا ADR، نه سقف تازه؛
سنجش نهایی در گیت فاز ۲ است. لنگر امکان‌پذیری (اصلاح دور ۵): سنگین‌ترین
ماژول فرم‌محور رفرنس، `orders.css`، gzip ‏2487 بایت دارد و جمع تخصیص
پنل 7168 بایت حدود 2.9 برابر آن است؛ این لنگر اندازه‌گیری پنل نیست.
نقطه وارسی زودهنگام قفل است: با ساخته‌شدن نخستین تب پنل در فاز ۲،
gzip همان بخش با تخصیص بخشش مقابله و در رکورد گیت ثبت می‌شود و اگر
بخشی از تخصیصش رد شد، شکستن ورودی پیش از ساخت بقیه تب‌ها انجام
می‌شود، نه در پایان فاز.

## نقاط شکست (@media) — همه ۴۴ مورد با منبع

- `@media (max-width: 1160px)` — `refrence/src/app/globals.css:578`
- `@media (max-width: 959px)` — `refrence/src/app/globals.css:585`
- `@media (max-width: 650px)` — `refrence/src/app/globals.css:612`
- `@media (max-width: 364px)` — `refrence/src/app/globals.css:748`
- `@media (prefers-reduced-motion: reduce)` — `refrence/src/app/globals.css:766` ← غیرعرضی
- `@media (max-width: 960px)` — `refrence/src/app/styles/navigation.css:137` ← **دمو، حذف می‌شود**
- `@media (max-width: 650px)` — `refrence/src/app/styles/navigation.css:142` ← **دمو، حذف می‌شود**
- `@media (max-width: 390px)` — `refrence/src/app/styles/navigation.css:188` ← **دمو، حذف می‌شود**
- `@media (max-width: 1330px)` — `refrence/src/app/styles/navigation.css:1013`
- `@media (max-width: 1160px)` — `refrence/src/app/styles/navigation.css:1046`
- `@media (min-width: 960px) and (max-width: 1050px)` — `refrence/src/app/styles/navigation.css:1098`
- `@media (max-width: 959px)` — `refrence/src/app/styles/navigation.css:1112`
- `@media (max-width: 730px)` — `refrence/src/app/styles/navigation.css:1247`
- `@media (max-width: 372px)` — `refrence/src/app/styles/navigation.css:1355`
- `@media (max-width: 364px)` — `refrence/src/app/styles/navigation.css:1383`
- `@media (max-width: 1180px)` — `refrence/src/app/styles/storefront.css:862`
- `@media (max-width: 959px)` — `refrence/src/app/styles/storefront.css:909`
- `@media (min-width: 651px) and (max-width: 775px)` — `refrence/src/app/styles/storefront.css:1059`
- `@media (max-width: 650px)` — `refrence/src/app/styles/storefront.css:1090`
- `@media (max-width: 388px)` — `refrence/src/app/styles/storefront.css:1383`
- `@media (max-width: 354px)` — `refrence/src/app/styles/storefront.css:1427`
- `@media (min-width: 960px) and (max-width: 1159px)` — `refrence/src/app/styles/storefront.css:1469`
- `@media (min-width: 651px) and (max-width: 775px)` — `refrence/src/app/styles/storefront.css:1503`
- `@media (max-width: 425px)` — `refrence/src/app/styles/storefront.css:1534`
- `@media (max-width: 374px)` — `refrence/src/app/styles/storefront.css:1557`
- `@media (max-width: 346px)` — `refrence/src/app/styles/storefront.css:1587`
- `@media (min-width: 1180px) and (max-height: 825px)` — `refrence/src/app/styles/storefront.css:1626`
- `@media (max-width: 460px)` — `refrence/src/app/styles/storefront.css:1650`
- `@media (max-width: 380px), (min-width: 651px) and (max-width: 720px)` — `refrence/src/app/styles/storefront.css:1658`
- `@media (max-width: 1300px)` — `refrence/src/app/styles/shop.css:814`
- `@media (max-width: 1050px)` — `refrence/src/app/styles/shop.css:832`
- `@media (max-width: 959px)` — `refrence/src/app/styles/shop.css:884`
- `@media (max-width: 735px)` — `refrence/src/app/styles/shop.css:941`
- `@media (max-width: 380px)` — `refrence/src/app/styles/shop.css:1180`
- `@media (max-width: 959px)` — `refrence/src/app/styles/compare.css:292`
- `@media (max-width: 740px)` — `refrence/src/app/styles/compare.css:328`
- `@media (max-width: 380px)` — `refrence/src/app/styles/compare.css:482`
- `@media (max-width: 1080px)` — `refrence/src/app/styles/content.css:431`
- `@media (max-width: 959px)` — `refrence/src/app/styles/content.css:473`
- `@media (max-width: 650px)` — `refrence/src/app/styles/content.css:565`
- `@media (max-width: 1040px)` — `refrence/src/app/styles/orders.css:423`
- `@media (max-width: 835px)` — `refrence/src/app/styles/orders.css:451`
- `@media (max-width: 650px)` — `refrence/src/app/styles/orders.css:471`
- `@media (max-width: 370px)` — `refrence/src/app/styles/orders.css:612`

جفت‌های مرزی تست عملکردی (پل نقاط شکست) همه مقادیر عرضی بالا را پوشش می‌دهند: فهرست حاکم در `01/02 §5.2` است و از همین جدول ساخته می‌شود (هر `max-width: N` یعنی جفت `N/N+1` و هر `min-width: N` یعنی جفت `N-1/N`؛ 960 دمویی جفت ندارد چون حذف می‌شود و مرز رسمی 959/960 است).

## موجودی اندازه فونت (`font-size`) — 400 اعلام، 49 مقدار یکتا (قابل انتقال: 391 اعلام، هر 49 مقدار؛ مقدار فقط‌دمو ندارد)

| مقدار | ظهور | نخستین منبع‌ها |
|---|---:|---|
| `13px` | 96 | `refrence/src/app/globals.css:263`, `refrence/src/app/globals.css:446`, `refrence/src/app/globals.css:623` |
| `14px` | 90 | `refrence/src/app/globals.css:204`, `refrence/src/app/globals.css:246`, `refrence/src/app/globals.css:307` |
| `12px` | 48 | `refrence/src/app/globals.css:164`, `refrence/src/app/globals.css:420`, `refrence/src/app/globals.css:669` |
| `15px` | 25 | `refrence/src/app/globals.css:41`, `refrence/src/app/styles/navigation.css:277`, `refrence/src/app/styles/navigation.css:319` |
| `11.5px` | 20 | `refrence/src/app/globals.css:724`, `refrence/src/app/styles/navigation.css:131`, `refrence/src/app/styles/navigation.css:163` |
| `16px` | 17 | `refrence/src/app/globals.css:737`, `refrence/src/app/globals.css:754`, `refrence/src/app/styles/navigation.css:506` |
| `11px` | 15 | `refrence/src/app/styles/navigation.css:91`, `refrence/src/app/styles/navigation.css:398`, `refrence/src/app/styles/navigation.css:1193` |
| `17px` | 14 | `refrence/src/app/globals.css:157`, `refrence/src/app/styles/storefront.css:733`, `refrence/src/app/styles/storefront.css:899` |
| `18px` | 10 | `refrence/src/app/globals.css:528`, `refrence/src/app/globals.css:647`, `refrence/src/app/globals.css:688` |
| `21px` | 8 | `refrence/src/app/globals.css:154`, `refrence/src/app/globals.css:609`, `refrence/src/app/globals.css:662` |
| `22px` | 5 | `refrence/src/app/globals.css:480`, `refrence/src/app/styles/navigation.css:1131`, `refrence/src/app/styles/navigation.css:1299` |
| `19px` | 5 | `refrence/src/app/globals.css:763`, `refrence/src/app/styles/navigation.css:727`, `refrence/src/app/styles/storefront.css:1022` |
| `25px` | 4 | `refrence/src/app/styles/shop.css:719`, `refrence/src/app/styles/content.css:555`, `refrence/src/app/styles/orders.css:330` |
| `12.5px` | 3 | `refrence/src/app/styles/navigation.css:44`, `refrence/src/app/styles/navigation.css:61`, `refrence/src/app/styles/compare.css:487` |
| `20px` | 3 | `refrence/src/app/styles/navigation.css:750`, `refrence/src/app/styles/shop.css:766`, `refrence/src/app/styles/orders.css:182` |
| `13.5px` | 3 | `refrence/src/app/styles/navigation.css:1019`, `refrence/src/app/styles/storefront.css:1272`, `refrence/src/app/styles/content.css:193` |
| `23px` | 2 | `refrence/src/app/globals.css:597`, `refrence/src/app/styles/navigation.css:1271` |
| `clamp(23px, 2vw, 30px)` | 1 | `refrence/src/app/globals.css:150` |
| `clamp(20px, 1.7vw, 26px)` | 1 | `refrence/src/app/globals.css:324` |
| `clamp(25px, 2vw, 31px)` | 1 | `refrence/src/app/styles/navigation.css:231` |
| `26px` | 1 | `refrence/src/app/styles/navigation.css:870` |
| `clamp(32px, 3.15vw, 48px)` | 1 | `refrence/src/app/styles/storefront.css:67` |
| `clamp(14px, 1.15vw, 17px)` | 1 | `refrence/src/app/styles/storefront.css:76` |
| `clamp(19px, 1.58vw, 25px)` | 1 | `refrence/src/app/styles/storefront.css:296` |
| `15.5px` | 1 | `refrence/src/app/styles/storefront.css:572` |
| `clamp(21px, 1.8vw, 26px)` | 1 | `refrence/src/app/styles/storefront.css:662` |
| `3.2vw` | 1 | `refrence/src/app/styles/storefront.css:874` |
| `3.25vw` | 1 | `refrence/src/app/styles/storefront.css:929` |
| `1.86vw` | 1 | `refrence/src/app/styles/storefront.css:973` |
| `clamp(20px, 5.35vw, 30px)` | 1 | `refrence/src/app/styles/storefront.css:1117` |
| `clamp(11.5px, 2.55vw, 14px)` | 1 | `refrence/src/app/styles/storefront.css:1122` |
| `clamp(13px, 3.38vw, 18px)` | 1 | `refrence/src/app/styles/storefront.css:1180` |
| `5.35vw` | 1 | `refrence/src/app/styles/storefront.css:1385` |
| `3.4vw` | 1 | `refrence/src/app/styles/storefront.css:1391` |
| `14.5px` | 1 | `refrence/src/app/styles/storefront.css:1452` |
| `3.1vw` | 1 | `refrence/src/app/styles/storefront.css:1474` |
| `1.65vw` | 1 | `refrence/src/app/styles/storefront.css:1485` |
| `3.05vw` | 1 | `refrence/src/app/styles/storefront.css:1508` |
| `clamp(11.5px, 3.24vw, 14px)` | 1 | `refrence/src/app/styles/storefront.css:1541` |
| `clamp(11.25px, 3.2vw, 13px)` | 1 | `refrence/src/app/styles/storefront.css:1565` |
| `11.75px` | 1 | `refrence/src/app/styles/storefront.css:1581` |
| `10.8px` | 1 | `refrence/src/app/styles/storefront.css:1607` |
| `clamp(21px, 1.8vw, 28px)` | 1 | `refrence/src/app/styles/shop.css:583` |
| `clamp(21px, 1.8vw, 27px)` | 1 | `refrence/src/app/styles/content.css:123` |
| `clamp(24px, 2.2vw, 34px)` | 1 | `refrence/src/app/styles/content.css:210` |
| `1em` | 1 | `refrence/src/app/styles/content.css:227` |
| `1.32em` | 1 | `refrence/src/app/styles/content.css:234` |
| `0.94em` | 1 | `refrence/src/app/styles/content.css:665` |
| `1.15em` | 1 | `refrence/src/app/styles/content.css:669` |

## موجودی وزن فونت (`font-weight`) — 101 اعلام، 13 مقدار یکتا (قابل انتقال: 94 اعلام، هر 13 مقدار؛ مقدار فقط‌دمو ندارد)

| مقدار | ظهور | نخستین منبع‌ها |
|---|---:|---|
| `600` | 19 | `refrence/src/app/globals.css:426`, `refrence/src/app/globals.css:546`, `refrence/src/app/styles/navigation.css:92` |
| `650` | 14 | `refrence/src/app/styles/navigation.css:78`, `refrence/src/app/styles/navigation.css:124`, `refrence/src/app/styles/navigation.css:350` |
| `750` | 13 | `refrence/src/app/globals.css:141`, `refrence/src/app/globals.css:205`, `refrence/src/app/styles/navigation.css:39` |
| `700` | 13 | `refrence/src/app/globals.css:247`, `refrence/src/app/styles/navigation.css:735`, `refrence/src/app/styles/navigation.css:777` |
| `800` | 12 | `refrence/src/app/styles/navigation.css:62`, `refrence/src/app/styles/navigation.css:397`, `refrence/src/app/styles/navigation.css:478` |
| `900` | 7 | `refrence/src/app/globals.css:151`, `refrence/src/app/globals.css:325`, `refrence/src/app/styles/navigation.css:728` |
| `500` | 7 | `refrence/src/app/styles/navigation.css:503`, `refrence/src/app/styles/storefront.css:75`, `refrence/src/app/styles/storefront.css:847` |
| `850` | 6 | `refrence/src/app/globals.css:481`, `refrence/src/app/globals.css:529`, `refrence/src/app/styles/storefront.css:620` |
| `550` | 4 | `refrence/src/app/globals.css:313`, `refrence/src/app/styles/navigation.css:1181`, `refrence/src/app/styles/shop.css:28` |
| `950` | 2 | `refrence/src/app/styles/navigation.css:232`, `refrence/src/app/styles/storefront.css:68` |
| `400` | 2 | `refrence/src/app/styles/shop.css:202`, `refrence/src/app/styles/shop.css:218` |
| `inherit` | 1 | `refrence/src/app/styles/storefront.css:1645` |
| `450` | 1 | `refrence/src/app/styles/orders.css:263` |

## موجودی لایه (`z-index`) — 23 اعلام، 14 مقدار یکتا (قابل انتقال: 22 اعلام، 13 مقدار؛ `42` دموست)

| مقدار | ظهور | نخستین منبع‌ها |
|---|---:|---|
| `-1` | 5 | `refrence/src/app/styles/navigation.css:694`, `refrence/src/app/styles/storefront.css:31`, `refrence/src/app/styles/storefront.css:227` |
| `2` | 3 | `refrence/src/app/styles/storefront.css:107`, `refrence/src/app/styles/shop.css:233`, `refrence/src/app/styles/shop.css:562` |
| `1` | 3 | `refrence/src/app/styles/storefront.css:390`, `refrence/src/app/styles/storefront.css:715`, `refrence/src/app/styles/compare.css:153` |
| `4` | 2 | `refrence/src/app/styles/navigation.css:537`, `refrence/src/app/styles/compare.css:140` |
| `100` | 1 | `refrence/src/app/globals.css:179` |
| `90` | 1 | `refrence/src/app/globals.css:536` |
| `42` | 1 | `refrence/src/app/styles/navigation.css:6` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `41` | 1 | `refrence/src/app/styles/navigation.css:201` |
| `5` | 1 | `refrence/src/app/styles/navigation.css:249` |
| `40` | 1 | `refrence/src/app/styles/navigation.css:523` |
| `29` | 1 | `refrence/src/app/styles/navigation.css:930` |
| `31` | 1 | `refrence/src/app/styles/navigation.css:1008` |
| `36` | 1 | `refrence/src/app/styles/navigation.css:1160` |
| `-2` | 1 | `refrence/src/app/styles/storefront.css:175` |

## موجودی سایه (`box-shadow`) — 26 اعلام، 25 مقدار یکتا (قابل انتقال: 24 اعلام، 24 مقدار؛ یک سایه دموست)

| مقدار | ظهور | نخستین منبع‌ها |
|---|---:|---|
| `none` | 2 | `refrence/src/app/styles/navigation.css:83`, `refrence/src/app/styles/storefront.css:251` |
| `0 4px 14px #20221312` | 1 | `refrence/src/app/globals.css:221` |
| `0 0 0 3px #ffdd2833` | 1 | `refrence/src/app/globals.css:356` |
| `0 24px 80px #080e1d32` | 1 | `refrence/src/app/globals.css:498` |
| `0 5px 30px #151e271c` | 1 | `refrence/src/app/globals.css:548` |
| `0 3px 12px #ffda2038` | 1 | `refrence/src/app/styles/navigation.css:68` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `0 0 0 3px #fff9d5` | 1 | `refrence/src/app/styles/navigation.css:300` |
| `0 12px 40px #14182317` | 1 | `refrence/src/app/styles/navigation.css:307` |
| `0 0 0 2px white` | 1 | `refrence/src/app/styles/navigation.css:410` |
| `0 22px 42px #0f142517` | 1 | `refrence/src/app/styles/navigation.css:545` |
| `0 -8px 25px #1217250d` | 1 | `refrence/src/app/styles/navigation.css:932` |
| `0 8px 22px #17203324` | 1 | `refrence/src/app/styles/navigation.css:1003` |
| `0 -6px 28px #12172509` | 1 | `refrence/src/app/styles/navigation.css:1164` |
| `0 2px 10px #1112` | 1 | `refrence/src/app/styles/storefront.css:155` |
| `0 0 10px #41369608, inset 0 0 60px #ffffff80` | 1 | `refrence/src/app/styles/storefront.css:171` |
| `inset -6px -8px 26px #ffffff18, 9px 13px 40px #774dc018` | 1 | `refrence/src/app/styles/storefront.css:241` |
| `inset 8px -20px 36px #8dcdf533, 7px 10px 25px #83c8f64d` | 1 | `refrence/src/app/styles/storefront.css:258` |
| `0 6px 12px #14141b09` | 1 | `refrence/src/app/styles/storefront.css:493` |
| `0 4px 20px #2e20091c` | 1 | `refrence/src/app/styles/storefront.css:716` |
| `0 1px 3px #0002` | 1 | `refrence/src/app/styles/shop.css:149` |
| `0 0 0 6px #fff7d0` | 1 | `refrence/src/app/styles/compare.css:66` |
| `0 4px 9px #1f203407` | 1 | `refrence/src/app/styles/compare.css:143` |
| `0 0 0 4px #fff7d0` | 1 | `refrence/src/app/styles/compare.css:386` |
| `0 10px 27px #151f3010` | 1 | `refrence/src/app/styles/content.css:25` |
| `0 0 0 3px #fff9d0` | 1 | `refrence/src/app/styles/orders.css:278` |

وزن 950 (۲ ظهور) طبق `01/02 §3` به 900 نگاشت می‌شود و وزن‌های میانی 450/550/650/750/850 دلیل انتخاب Variable‌اند. مقادیر خام z-index رفرنس به جدول یگانه `01/02 §4.5` نگاشت می‌شوند و عدد خام در قالب ممنوع است.

## موجودی رنگ هگز — 289 مقدار یکتا، 328 ظهور (شش‌رقمی: 240 یکتا؛ قابل انتقال: 273 یکتا، 299 ظهور؛ 16 مقدار فقط‌دمو علامت خورده‌اند و توکن نمی‌شوند)

| رنگ | ظهور | نخستین منبع‌ها |
|---|---:|---|
| `#fff` | 11 | `refrence/src/app/globals.css:183`, `refrence/src/app/globals.css:352`, `refrence/src/app/globals.css:501` |
| `#181911` | 4 | `refrence/src/app/globals.css:214`, `refrence/src/app/styles/navigation.css:57`, `refrence/src/app/styles/navigation.css:72` |
| `#f7f8fa` | 4 | `refrence/src/app/styles/shop.css:775`, `refrence/src/app/styles/compare.css:237`, `refrence/src/app/styles/orders.css:223` |
| `#dcdfe5` | 3 | `refrence/src/app/styles/navigation.css:123`, `refrence/src/app/styles/navigation.css:135`, `refrence/src/app/styles/navigation.css:876` |
| `#fafafa` | 3 | `refrence/src/app/globals.css:231`, `refrence/src/app/styles/navigation.css:807`, `refrence/src/app/styles/compare.css:123` |
| `#fff9df` | 3 | `refrence/src/app/globals.css:432`, `refrence/src/app/styles/shop.css:52`, `refrence/src/app/styles/compare.css:23` |
| `#18191f` | 2 | `refrence/src/app/styles/navigation.css:402`, `refrence/src/app/styles/content.css:128` |
| `#474b56` | 2 | `refrence/src/app/styles/navigation.css:881`, `refrence/src/app/styles/compare.css:157` |
| `#606570` | 2 | `refrence/src/app/styles/navigation.css:1175`, `refrence/src/app/styles/storefront.css:767` |
| `#62666f` | 2 | `refrence/src/app/globals.css:18`, `refrence/src/app/styles/navigation.css:133` |
| `#737882` | 2 | `refrence/src/app/styles/navigation.css:338`, `refrence/src/app/styles/storefront.css:846` |
| `#c1c6d0` | 2 | `refrence/src/app/styles/navigation.css:128`, `refrence/src/app/styles/navigation.css:884` |
| `#c5c8d0` | 2 | `refrence/src/app/styles/navigation.css:43`, `refrence/src/app/styles/navigation.css:98` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#e4f8ed` | 2 | `refrence/src/app/styles/navigation.css:86`, `refrence/src/app/styles/compare.css:284` |
| `#f4f4f6` | 2 | `refrence/src/app/styles/navigation.css:4`, `refrence/src/app/styles/navigation.css:76` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#f5f6f8` | 2 | `refrence/src/app/globals.css:21`, `refrence/src/app/styles/navigation.css:255` |
| `#f6f7f9` | 2 | `refrence/src/app/styles/navigation.css:329`, `refrence/src/app/styles/shop.css:651` |
| `#f8f9fa` | 2 | `refrence/src/app/styles/navigation.css:556`, `refrence/src/app/styles/shop.css:225` |
| `#ffcc00` | 2 | `refrence/src/app/styles/storefront.css:439`, `refrence/src/app/styles/storefront.css:602` |
| `#fff3ab` | 2 | `refrence/src/app/globals.css:15`, `refrence/src/app/styles/navigation.css:71` |
| `#fff7d0` | 2 | `refrence/src/app/styles/compare.css:66`, `refrence/src/app/styles/compare.css:386` |
| `#fffbed` | 2 | `refrence/src/app/globals.css:404`, `refrence/src/app/styles/orders.css:404` |
| `#ffffff70` | 2 | `refrence/src/app/styles/storefront.css:250`, `refrence/src/app/styles/storefront.css:257` |
| `#000` | 1 | `refrence/src/app/styles/storefront.css:203` |
| `#0002` | 1 | `refrence/src/app/styles/shop.css:149` |
| `#080e1d32` | 1 | `refrence/src/app/globals.css:498` |
| `#0c0e10` | 1 | `refrence/src/app/styles/navigation.css:469` |
| `#0f142517` | 1 | `refrence/src/app/styles/navigation.css:545` |
| `#101115` | 1 | `refrence/src/app/styles/storefront.css:60` |
| `#10141d60` | 1 | `refrence/src/app/globals.css:511` |
| `#111` | 1 | `refrence/src/app/globals.css:371` |
| `#1112` | 1 | `refrence/src/app/styles/storefront.css:155` |
| `#121317` | 1 | `refrence/src/app/styles/navigation.css:905` |
| `#121318` | 1 | `refrence/src/app/styles/navigation.css:235` |
| `#12172509` | 1 | `refrence/src/app/styles/navigation.css:1164` |
| `#1217250d` | 1 | `refrence/src/app/styles/navigation.css:932` |
| `#1225411c` | 1 | `refrence/src/app/styles/storefront.css:186` |
| `#14141b09` | 1 | `refrence/src/app/styles/storefront.css:493` |
| `#141519` | 1 | `refrence/src/app/styles/content.css:235` |
| `#14172052` | 1 | `refrence/src/app/styles/navigation.css:522` |
| `#14182317` | 1 | `refrence/src/app/styles/navigation.css:307` |
| `#151612` | 1 | `refrence/src/app/globals.css:48` |
| `#15161b` | 1 | `refrence/src/app/styles/navigation.css:671` |
| `#15191d38` | 1 | `refrence/src/app/styles/storefront.css:396` |
| `#151e271c` | 1 | `refrence/src/app/globals.css:548` |
| `#151f3010` | 1 | `refrence/src/app/styles/content.css:25` |
| `#157657` | 1 | `refrence/src/app/globals.css:22` |
| `#16181d` | 1 | `refrence/src/app/styles/navigation.css:1200` |
| `#16182321` | 1 | `refrence/src/app/styles/storefront.css:348` |
| `#17191e` | 1 | `refrence/src/app/styles/storefront.css:127` |
| `#17203324` | 1 | `refrence/src/app/styles/navigation.css:1003` |
| `#1819112e` | 1 | `refrence/src/app/styles/navigation.css:95` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#18191d` | 1 | `refrence/src/app/globals.css:16` |
| `#181a21` | 1 | `refrence/src/app/styles/orders.css:183` |
| `#191a1d` | 1 | `refrence/src/app/styles/navigation.css:475` |
| `#191c241a` | 1 | `refrence/src/app/styles/storefront.css:539` |
| `#1a1b20` | 1 | `refrence/src/app/styles/navigation.css:512` |
| `#1f141d26` | 1 | `refrence/src/app/styles/storefront.css:699` |
| `#1f2024` | 1 | `refrence/src/app/styles/storefront.css:513` |
| `#1f203407` | 1 | `refrence/src/app/styles/compare.css:143` |
| `#202127` | 1 | `refrence/src/app/globals.css:539` |
| `#202139` | 1 | `refrence/src/app/styles/storefront.css:195` |
| `#20221312` | 1 | `refrence/src/app/globals.css:221` |
| `#212226` | 1 | `refrence/src/app/globals.css:116` |
| `#22232b` | 1 | `refrence/src/app/styles/navigation.css:508` |
| `#22242a` | 1 | `refrence/src/app/styles/storefront.css:358` |
| `#22293d26` | 1 | `refrence/src/app/styles/storefront.css:375` |
| `#25262d` | 1 | `refrence/src/app/styles/shop.css:157` |
| `#26272d` | 1 | `refrence/src/app/styles/shop.css:170` |
| `#271e4d2e` | 1 | `refrence/src/app/styles/storefront.css:272` |
| `#27466332` | 1 | `refrence/src/app/styles/storefront.css:279` |
| `#28261d` | 1 | `refrence/src/app/styles/storefront.css:595` |
| `#282a32` | 1 | `refrence/src/app/styles/navigation.css:75` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#2b2d34` | 1 | `refrence/src/app/styles/navigation.css:7` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#2c2b3f` | 1 | `refrence/src/app/styles/storefront.css:310` |
| `#2d3139` | 1 | `refrence/src/app/styles/navigation.css:918` |
| `#2e20091c` | 1 | `refrence/src/app/styles/storefront.css:716` |
| `#2f323b` | 1 | `refrence/src/app/styles/navigation.css:122` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#303239` | 1 | `refrence/src/app/globals.css:17` |
| `#323136` | 1 | `refrence/src/app/styles/storefront.css:667` |
| `#32343c` | 1 | `refrence/src/app/globals.css:224` |
| `#332f18` | 1 | `refrence/src/app/globals.css:470` |
| `#333640` | 1 | `refrence/src/app/styles/orders.css:172` |
| `#343641` | 1 | `refrence/src/app/styles/compare.css:270` |
| `#343742` | 1 | `refrence/src/app/styles/navigation.css:81` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#352a171c` | 1 | `refrence/src/app/styles/navigation.css:716` |
| `#373941` | 1 | `refrence/src/app/styles/navigation.css:432` |
| `#38584b` | 1 | `refrence/src/app/styles/orders.css:363` |
| `#393d46` | 1 | `refrence/src/app/styles/navigation.css:571` |
| `#3e340b` | 1 | `refrence/src/app/styles/storefront.css:74` |
| `#3f424e` | 1 | `refrence/src/app/styles/navigation.css:77` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#41369608` | 1 | `refrence/src/app/styles/storefront.css:172` |
| `#44412f` | 1 | `refrence/src/app/styles/content.css:390` |
| `#463a00` | 1 | `refrence/src/app/styles/navigation.css:93` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#464955` | 1 | `refrence/src/app/styles/storefront.css:625` |
| `#474a55` | 1 | `refrence/src/app/styles/content.css:281` |
| `#484c55` | 1 | `refrence/src/app/styles/content.css:335` |
| `#494c56` | 1 | `refrence/src/app/styles/shop.css:634` |
| `#494d57` | 1 | `refrence/src/app/styles/shop.css:22` |
| `#4a4e5c` | 1 | `refrence/src/app/styles/navigation.css:99` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#505566` | 1 | `refrence/src/app/styles/compare.css:98` |
| `#51545f` | 1 | `refrence/src/app/styles/shop.css:184` |
| `#524520` | 1 | `refrence/src/app/styles/shop.css:53` |
| `#525563` | 1 | `refrence/src/app/styles/orders.css:168` |
| `#535763` | 1 | `refrence/src/app/styles/compare.css:457` |
| `#545864` | 1 | `refrence/src/app/styles/shop.css:552` |
| `#555965` | 1 | `refrence/src/app/styles/shop.css:690` |
| `#555b68` | 1 | `refrence/src/app/styles/compare.css:228` |
| `#564400` | 1 | `refrence/src/app/styles/storefront.css:522` |
| `#565a6a` | 1 | `refrence/src/app/styles/navigation.css:82` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#585c67` | 1 | `refrence/src/app/styles/navigation.css:657` |
| `#595333` | 1 | `refrence/src/app/styles/orders.css:380` |
| `#595e69` | 1 | `refrence/src/app/styles/navigation.css:900` |
| `#5b606b` | 1 | `refrence/src/app/styles/navigation.css:289` |
| `#5f6370` | 1 | `refrence/src/app/globals.css:423` |
| `#605221` | 1 | `refrence/src/app/styles/shop.css:412` |
| `#615120` | 1 | `refrence/src/app/globals.css:437` |
| `#616572` | 1 | `refrence/src/app/styles/shop.css:108` |
| `#626670` | 1 | `refrence/src/app/styles/navigation.css:501` |
| `#626770` | 1 | `refrence/src/app/styles/navigation.css:256` |
| `#636873` | 1 | `refrence/src/app/styles/navigation.css:991` |
| `#646772` | 1 | `refrence/src/app/styles/navigation.css:444` |
| `#686b75` | 1 | `refrence/src/app/styles/shop.css:321` |
| `#696d78` | 1 | `refrence/src/app/globals.css:262` |
| `#6a6d76` | 1 | `refrence/src/app/styles/navigation.css:924` |
| `#6b707c` | 1 | `refrence/src/app/styles/navigation.css:52` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#6c707b` | 1 | `refrence/src/app/styles/shop.css:203` |
| `#6f7582` | 1 | `refrence/src/app/styles/content.css:330` |
| `#705410` | 1 | `refrence/src/app/styles/content.css:73` |
| `#727782` | 1 | `refrence/src/app/globals.css:19` |
| `#745c05` | 1 | `refrence/src/app/styles/storefront.css:420` |
| `#747985` | 1 | `refrence/src/app/styles/navigation.css:269` |
| `#774dc018` | 1 | `refrence/src/app/styles/storefront.css:243` |
| `#775f00` | 1 | `refrence/src/app/styles/compare.css:213` |
| `#797e88` | 1 | `refrence/src/app/styles/navigation.css:1371` |
| `#80848d` | 1 | `refrence/src/app/styles/navigation.css:577` |
| `#808690` | 1 | `refrence/src/app/styles/storefront.css:510` |
| `#816300` | 1 | `refrence/src/app/styles/content.css:199` |
| `#828691` | 1 | `refrence/src/app/styles/orders.css:122` |
| `#828793` | 1 | `refrence/src/app/globals.css:121` |
| `#83c8f64d` | 1 | `refrence/src/app/styles/storefront.css:260` |
| `#8a8f9a` | 1 | `refrence/src/app/styles/navigation.css:276` |
| `#8c6e00` | 1 | `refrence/src/app/styles/navigation.css:516` |
| `#8dcdf533` | 1 | `refrence/src/app/styles/storefront.css:259` |
| `#8e6f00` | 1 | `refrence/src/app/styles/shop.css:476` |
| `#906a00` | 1 | `refrence/src/app/styles/navigation.css:353` |
| `#906c00` | 1 | `refrence/src/app/styles/navigation.css:619` |
| `#916e00` | 1 | `refrence/src/app/styles/storefront.css:773` |
| `#936e00` | 1 | `refrence/src/app/styles/orders.css:112` |
| `#947913` | 1 | `refrence/src/app/styles/compare.css:39` |
| `#969aa3` | 1 | `refrence/src/app/globals.css:286` |
| `#976d00` | 1 | `refrence/src/app/styles/navigation.css:596` |
| `#97730a` | 1 | `refrence/src/app/styles/compare.css:164` |
| `#a7cef4` | 1 | `refrence/src/app/styles/storefront.css:159` |
| `#a7d7f6` | 1 | `refrence/src/app/styles/storefront.css:218` |
| `#add8fc` | 1 | `refrence/src/app/styles/navigation.css:705` |
| `#b48700` | 1 | `refrence/src/app/globals.css:110` |
| `#b52a3d` | 1 | `refrence/src/app/globals.css:23` |
| `#bcbfc7` | 1 | `refrence/src/app/globals.css:230` |
| `#bfc0c7` | 1 | `refrence/src/app/styles/navigation.css:371` |
| `#bfe5cd` | 1 | `refrence/src/app/styles/navigation.css:87` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#c2b8e6` | 1 | `refrence/src/app/styles/storefront.css:162` |
| `#c6c8ce` | 1 | `refrence/src/app/styles/storefront.css:453` |
| `#c8bbfb` | 1 | `refrence/src/app/styles/storefront.css:215` |
| `#c8cad3` | 1 | `refrence/src/app/styles/compare.css:123` |
| `#c9a900` | 1 | `refrence/src/app/styles/shop.css:206` |
| `#cbb663` | 1 | `refrence/src/app/styles/compare.css:31` |
| `#cdebf5` | 1 | `refrence/src/app/styles/storefront.css:659` |
| `#cee9d8` | 1 | `refrence/src/app/styles/orders.css:352` |
| `#d2aa00` | 1 | `refrence/src/app/globals.css:355` |
| `#d3d4d9` | 1 | `refrence/src/app/styles/storefront.css:492` |
| `#d4d7e0` | 1 | `refrence/src/app/styles/content.css:26` |
| `#d5d8e0` | 1 | `refrence/src/app/styles/shop.css:13` |
| `#d6b600` | 1 | `refrence/src/app/styles/orders.css:277` |
| `#d6efff` | 1 | `refrence/src/app/styles/storefront.css:218` |
| `#d7c6fa` | 1 | `refrence/src/app/styles/navigation.css:709` |
| `#dadce2` | 1 | `refrence/src/app/styles/orders.css:254` |
| `#dadde3` | 1 | `refrence/src/app/styles/shop.css:896` |
| `#dadde4` | 1 | `refrence/src/app/styles/orders.css:130` |
| `#dae0e6` | 1 | `refrence/src/app/styles/shop.css:177` |
| `#dcdfe4` | 1 | `refrence/src/app/styles/storefront.css:449` |
| `#dceffc` | 1 | `refrence/src/app/styles/storefront.css:818` |
| `#dedfe5` | 1 | `refrence/src/app/globals.css:217` |
| `#dee0e5` | 1 | `refrence/src/app/styles/navigation.css:360` |
| `#dfe1e7` | 1 | `refrence/src/app/styles/shop.css:437` |
| `#dfe2e8` | 1 | `refrence/src/app/styles/shop.css:132` |
| `#e04458` | 1 | `refrence/src/app/styles/storefront.css:517` |
| `#e0f5ed` | 1 | `refrence/src/app/styles/storefront.css:821` |
| `#e1e3e9` | 1 | `refrence/src/app/styles/navigation.css:273` |
| `#e2cc6a` | 1 | `refrence/src/app/styles/content.css:425` |
| `#e2e3e8` | 1 | `refrence/src/app/styles/navigation.css:591` |
| `#e4e5e9` | 1 | `refrence/src/app/styles/navigation.css:376` |
| `#e4e6eb` | 1 | `refrence/src/app/styles/storefront.css:477` |
| `#e4f4ff` | 1 | `refrence/src/app/styles/storefront.css:218` |
| `#e5ad00` | 1 | `refrence/src/app/styles/storefront.css:436` |
| `#e5bb00` | 1 | `refrence/src/app/styles/navigation.css:299` |
| `#e5dfff` | 1 | `refrence/src/app/styles/storefront.css:215` |
| `#e6d171` | 1 | `refrence/src/app/styles/shop.css:739` |
| `#e6e7eb` | 1 | `refrence/src/app/globals.css:20` |
| `#e6f2fc` | 1 | `refrence/src/app/styles/storefront.css:159` |
| `#e7c325` | 1 | `refrence/src/app/styles/shop.css:613` |
| `#e7f5ff` | 1 | `refrence/src/app/styles/navigation.css:705` |
| `#e7f9ef` | 1 | `refrence/src/app/styles/storefront.css:606` |
| `#e7f9f6` | 1 | `refrence/src/app/styles/storefront.css:659` |
| `#e8e1ff` | 1 | `refrence/src/app/styles/storefront.css:162` |
| `#eac000` | 1 | `refrence/src/app/globals.css:254` |
| `#eaf2ff` | 1 | `refrence/src/app/styles/storefront.css:159` |
| `#ebe4ff` | 1 | `refrence/src/app/styles/storefront.css:815` |
| `#ecc614` | 1 | `refrence/src/app/styles/navigation.css:110` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#ececf0` | 1 | `refrence/src/app/styles/navigation.css:306` |
| `#eceef1` | 1 | `refrence/src/app/styles/compare.css:255` |
| `#ecf9f2` | 1 | `refrence/src/app/styles/orders.css:351` |
| `#eddeaa` | 1 | `refrence/src/app/styles/orders.css:405` |
| `#eeeaff` | 1 | `refrence/src/app/styles/storefront.css:162` |
| `#eeeef1` | 1 | `refrence/src/app/styles/shop.css:789` |
| `#efdc8a` | 1 | `refrence/src/app/styles/shop.css:42` |
| `#efebff` | 1 | `refrence/src/app/styles/storefront.css:215` |
| `#efeff2` | 1 | `refrence/src/app/globals.css:393` |
| `#f0f1f3` | 1 | `refrence/src/app/styles/storefront.css:587` |
| `#f1e9bc` | 1 | `refrence/src/app/styles/compare.css:232` |
| `#f1f1f3` | 1 | `refrence/src/app/styles/compare.css:459` |
| `#f1f2f6` | 1 | `refrence/src/app/styles/content.css:32` |
| `#f1f3f6` | 1 | `refrence/src/app/styles/storefront.css:405` |
| `#f2f3f5` | 1 | `refrence/src/app/styles/orders.css:61` |
| `#f3eacc` | 1 | `refrence/src/app/styles/content.css:111` |
| `#f3f4f7` | 1 | `refrence/src/app/styles/navigation.css:127` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#f3f5f8` | 1 | `refrence/src/app/styles/content.css:174` |
| `#f4f5f7` | 1 | `refrence/src/app/styles/storefront.css:339` |
| `#f5e4a0` | 1 | `refrence/src/app/styles/shop.css:56` |
| `#f5eeff` | 1 | `refrence/src/app/styles/navigation.css:709` |
| `#f5f6f7` | 1 | `refrence/src/app/styles/orders.css:142` |
| `#f8f8fb` | 1 | `refrence/src/app/styles/content.css:218` |
| `#f8f9fb` | 1 | `refrence/src/app/styles/navigation.css:855` |
| `#fada72` | 1 | `refrence/src/app/styles/storefront.css:198` |
| `#fafbfc` | 1 | `refrence/src/app/styles/shop.css:674` |
| `#fbe8ee` | 1 | `refrence/src/app/styles/compare.css:199` |
| `#fbecef` | 1 | `refrence/src/app/styles/orders.css:126` |
| `#fbfbfc` | 1 | `refrence/src/app/styles/compare.css:146` |
| `#fbfbff` | 1 | `refrence/src/app/styles/compare.css:290` |
| `#fcfcfa` | 1 | `refrence/src/app/styles/content.css:317` |
| `#fcfcfb` | 1 | `refrence/src/app/styles/shop.css:496` |
| `#ffcf00` | 1 | `refrence/src/app/globals.css:13` |
| `#ffcf0a` | 1 | `refrence/src/app/styles/navigation.css:489` |
| `#ffd000` | 1 | `refrence/src/app/styles/navigation.css:755` |
| `#ffda20` | 1 | `refrence/src/app/globals.css:12` |
| `#ffda2038` | 1 | `refrence/src/app/styles/navigation.css:68` ← **دمو، حذف می‌شود (توکن نمی‌شود)** |
| `#ffdc29` | 1 | `refrence/src/app/styles/storefront.css:653` |
| `#ffdd2833` | 1 | `refrence/src/app/globals.css:356` |
| `#ffdef0` | 1 | `refrence/src/app/styles/navigation.css:413` |
| `#ffdf32` | 1 | `refrence/src/app/styles/storefront.css:20` |
| `#ffe065` | 1 | `refrence/src/app/styles/navigation.css:1213` |
| `#ffe16a` | 1 | `refrence/src/app/styles/navigation.css:681` |
| `#ffe566` | 1 | `refrence/src/app/styles/orders.css:372` |
| `#ffe66a` | 1 | `refrence/src/app/styles/storefront.css:653` |
| `#ffec7f` | 1 | `refrence/src/app/globals.css:47` |
| `#fff0` | 1 | `refrence/src/app/styles/storefront.css:257` |
| `#fff2f4` | 1 | `refrence/src/app/styles/storefront.css:518` |
| `#fff3b3` | 1 | `refrence/src/app/styles/shop.css:324` |
| `#fff3b9` | 1 | `refrence/src/app/styles/storefront.css:790` |
| `#fff4b7` | 1 | `refrence/src/app/styles/orders.css:372` |
| `#fff4bb` | 1 | `refrence/src/app/styles/storefront.css:414` |
| `#fff4be` | 1 | `refrence/src/app/styles/content.css:370` |
| `#fff5b7` | 1 | `refrence/src/app/styles/storefront.css:521` |
| `#fff5c2` | 1 | `refrence/src/app/styles/compare.css:23` |
| `#fff6ca` | 1 | `refrence/src/app/styles/navigation.css:681` |
| `#fff6cc` | 1 | `refrence/src/app/styles/content.css:110` |
| `#fff7cd` | 1 | `refrence/src/app/styles/storefront.css:408` |
| `#fff7d3` | 1 | `refrence/src/app/styles/compare.css:233` |
| `#fff8d7` | 1 | `refrence/src/app/globals.css:14` |
| `#fff9` | 1 | `refrence/src/app/styles/storefront.css:123` |
| `#fff9d0` | 1 | `refrence/src/app/styles/orders.css:278` |
| `#fff9d5` | 1 | `refrence/src/app/styles/navigation.css:300` |
| `#fff9da` | 1 | `refrence/src/app/styles/storefront.css:843` |
| `#fff9dd` | 1 | `refrence/src/app/styles/shop.css:406` |
| `#fffbe6` | 1 | `refrence/src/app/styles/content.css:426` |
| `#fffcf0` | 1 | `refrence/src/app/styles/compare.css:30` |
| `#fffdf2` | 1 | `refrence/src/app/styles/content.css:110` |
| `#fffdf4` | 1 | `refrence/src/app/styles/compare.css:287` |
| `#fffe` | 1 | `refrence/src/app/styles/shop.css:565` |
| `#ffffff05` | 1 | `refrence/src/app/styles/storefront.css:240` |
| `#ffffff18` | 1 | `refrence/src/app/styles/storefront.css:242` |
| `#ffffff44` | 1 | `refrence/src/app/styles/storefront.css:170` |
| `#ffffff4d` | 1 | `refrence/src/app/styles/storefront.css:240` |
| `#ffffff52` | 1 | `refrence/src/app/styles/navigation.css:700` |
| `#ffffff5e` | 1 | `refrence/src/app/styles/storefront.css:264` |
| `#ffffff80` | 1 | `refrence/src/app/styles/storefront.css:173` |
| `#ffffffd9` | 1 | `refrence/src/app/styles/storefront.css:308` |
| `#ffffffda` | 1 | `refrence/src/app/styles/storefront.css:147` |
| `#ffffffe3` | 1 | `refrence/src/app/styles/storefront.css:1157` |

## کلاس‌ها به‌ازای فایل (نخستین ظهور؛ دمو جدا علامت خورده)

### `refrence/src/app/globals.css` (32 کلاس)

- `.all-link` — `refrence/src/app/globals.css:242`
- `.button` — `refrence/src/app/globals.css:189`
- `.catalog-note` — `refrence/src/app/globals.css:445`
- `.compare-tray` — `refrence/src/app/globals.css:557`
- `.count` — `refrence/src/app/globals.css:310`
- `.crumbs` — `refrence/src/app/globals.css:257`
- `.dark` — `refrence/src/app/globals.css:208`
- `.empty-state` — `refrence/src/app/globals.css:449`
- `.empty-symbol` — `refrence/src/app/globals.css:462`
- `.icon-button` — `refrence/src/app/globals.css:190`
- `.inner-page` — `refrence/src/app/globals.css:173`
- `.input-search` — `refrence/src/app/globals.css:340`
- `.licenses-card` — `refrence/src/app/globals.css:451`
- `.lookup-item` — `refrence/src/app/globals.css:373`
- `.lookup-price` — `refrence/src/app/globals.css:418`
- `.lookup-state` — `refrence/src/app/globals.css:374`
- `.lookup-text` — `refrence/src/app/globals.css:406`
- `.modal` — `refrence/src/app/globals.css:494`
- `.modal-inside` — `refrence/src/app/globals.css:514`
- `.modal-title` — `refrence/src/app/globals.css:519`
- `.notice` — `refrence/src/app/globals.css:428`
- `.outline` — `refrence/src/app/globals.css:216`
- `.page-head` — `refrence/src/app/globals.css:292`
- `.section-actions` — `refrence/src/app/globals.css:328`
- `.section-heading` — `refrence/src/app/globals.css:293`
- `.skip` — `refrence/src/app/globals.css:177`
- `.spin` — `refrence/src/app/globals.css:560`
- `.success-box` — `refrence/src/app/globals.css:450`
- `.text-action` — `refrence/src/app/globals.css:191`
- `.toast` — `refrence/src/app/globals.css:534`
- `.wrap` — `refrence/src/app/globals.css:169`
- `.yellow` — `refrence/src/app/globals.css:212`

### `refrence/src/app/styles/navigation.css` (76 کلاس)

- `.account-link` — `refrence/src/app/styles/navigation.css:211`
- `.action-divider` — `refrence/src/app/styles/navigation.css:373`
- `.back-top` — `refrence/src/app/styles/navigation.css:184`
- `.brand` — `refrence/src/app/styles/navigation.css:209`
- `.button` — `refrence/src/app/styles/navigation.css:950`
- `.category-trigger` — `refrence/src/app/styles/navigation.css:449`
- `.chosen` — `refrence/src/app/styles/navigation.css:579`
- `.compare-nav` — `refrence/src/app/styles/navigation.css:213`
- `.compare-tray` — `refrence/src/app/styles/navigation.css:927`
- `.counter-link` — `refrence/src/app/styles/navigation.css:379`
- `.desktop-nav` — `refrence/src/app/styles/navigation.css:1113`
- `.download-bar` — `refrence/src/app/styles/navigation.css:2` ← **دمو، حذف**
- `.download-bar-actions` — `refrence/src/app/styles/navigation.css:11` ← **دمو، حذف**
- `.download-bar-btn` — `refrence/src/app/styles/navigation.css:12` ← **دمو، حذف**
- `.download-bar-detail` — `refrence/src/app/styles/navigation.css:42` ← **دمو، حذف**
- `.download-bar-inner` — `refrence/src/app/styles/navigation.css:9` ← **دمو، حذف**
- `.download-bar-text` — `refrence/src/app/styles/navigation.css:10` ← **دمو، حذف**
- `.download-bar-word` — `refrence/src/app/styles/navigation.css:151` ← **دمو، حذف**
- `.download-btn-label` — `refrence/src/app/styles/navigation.css:189` ← **دمو، حذف**
- `.drawer-body` — `refrence/src/app/styles/navigation.css:758`
- `.drawer-call` — `refrence/src/app/styles/navigation.css:833`
- `.drawer-child` — `refrence/src/app/styles/navigation.css:563`
- `.drawer-group` — `refrence/src/app/styles/navigation.css:787`
- `.drawer-info` — `refrence/src/app/styles/navigation.css:832`
- `.drawer-shortcuts` — `refrence/src/app/styles/navigation.css:764`
- `.foot-address` — `refrence/src/app/styles/navigation.css:909`
- `.footer` — `refrence/src/app/styles/navigation.css:854`
- `.footer-download` — `refrence/src/app/styles/navigation.css:14` ← **دمو، حذف**
- `.footer-end` — `refrence/src/app/styles/navigation.css:920`
- `.footer-grid` — `refrence/src/app/styles/navigation.css:860`
- `.footer-head` — `refrence/src/app/styles/navigation.css:175`
- `.footer-head-actions` — `refrence/src/app/styles/navigation.css:13`
- `.header-actions` — `refrence/src/app/styles/navigation.css:205`
- `.header-search` — `refrence/src/app/styles/navigation.css:245`
- `.icon-button` — `refrence/src/app/styles/navigation.css:294`
- `.is-active` — `refrence/src/app/styles/navigation.css:70`
- `.is-open` — `refrence/src/app/styles/navigation.css:297`
- `.is-secondary` — `refrence/src/app/styles/navigation.css:74`
- `.is-started` — `refrence/src/app/styles/navigation.css:85`
- `.masthead` — `refrence/src/app/styles/navigation.css:204`
- `.mega-container` — `refrence/src/app/styles/navigation.css:534`
- `.mega-content` — `refrence/src/app/styles/navigation.css:598`
- `.mega-groups` — `refrence/src/app/styles/navigation.css:624`
- `.mega-heading` — `refrence/src/app/styles/navigation.css:562`
- `.mega-menu` — `refrence/src/app/styles/navigation.css:539`
- `.mega-rail` — `refrence/src/app/styles/navigation.css:552`
- `.mega-shade` — `refrence/src/app/styles/navigation.css:519`
- `.menu-cols` — `refrence/src/app/styles/navigation.css:630`
- `.menu-column` — `refrence/src/app/styles/navigation.css:635`
- `.menu-promo` — `refrence/src/app/styles/navigation.css:678`
- `.mobile-bottom` — `refrence/src/app/styles/navigation.css:222`
- `.mobile-menu-button` — `refrence/src/app/styles/navigation.css:221`
- `.modal` — `refrence/src/app/styles/navigation.css:738`
- `.modal-inside` — `refrence/src/app/styles/navigation.css:745`
- `.modal-title` — `refrence/src/app/styles/navigation.css:749`
- `.nav-choice` — `refrence/src/app/styles/navigation.css:212`
- `.nav-inner` — `refrence/src/app/styles/navigation.css:206`
- `.nav-row` — `refrence/src/app/styles/navigation.css:207`
- `.phone-drawer` — `refrence/src/app/styles/navigation.css:738`
- `.price-nav` — `refrence/src/app/styles/navigation.css:1099`
- `.promo-gear` — `refrence/src/app/styles/navigation.css:703`
- `.promo-journal` — `refrence/src/app/styles/navigation.css:708`
- `.promo-mac` — `refrence/src/app/styles/navigation.css:704`
- `.promo-used` — `refrence/src/app/styles/navigation.css:707`
- `.search-all` — `refrence/src/app/styles/navigation.css:343`
- `.search-field` — `refrence/src/app/styles/navigation.css:210`
- `.search-panel` — `refrence/src/app/styles/navigation.css:302`
- `.search-pills` — `refrence/src/app/styles/navigation.css:322`
- `.search-submit` — `refrence/src/app/styles/navigation.css:284`
- `.site-header` — `refrence/src/app/styles/navigation.css:198`
- `.store-nav` — `refrence/src/app/styles/navigation.css:1057`
- `.support` — `refrence/src/app/styles/navigation.css:208`
- `.tray-inner` — `refrence/src/app/styles/navigation.css:938`
- `.tray-mini` — `refrence/src/app/styles/navigation.css:941`
- `.tray-products` — `refrence/src/app/styles/navigation.css:939`
- `.tray-remove` — `refrence/src/app/styles/navigation.css:951`

### `refrence/src/app/styles/storefront.css` (71 کلاس)

- `.ad` — `refrence/src/app/styles/storefront.css:11`
- `.ad-audio` — `refrence/src/app/styles/storefront.css:214`
- `.ad-image` — `refrence/src/app/styles/storefront.css:220`
- `.ad-text` — `refrence/src/app/styles/storefront.css:89`
- `.ad-watch` — `refrence/src/app/styles/storefront.css:217`
- `.add-button` — `refrence/src/app/styles/storefront.css:593`
- `.added` — `refrence/src/app/styles/storefront.css:594`
- `.all-cats` — `refrence/src/app/styles/storefront.css:407`
- `.all-link` — `refrence/src/app/styles/storefront.css:455`
- `.apple-mark` — `refrence/src/app/styles/storefront.css:62`
- `.benefits` — `refrence/src/app/styles/storefront.css:638`
- `.bolt` — `refrence/src/app/styles/storefront.css:438`
- `.brand-choices` — `refrence/src/app/styles/storefront.css:635`
- `.button` — `refrence/src/app/styles/storefront.css:80`
- `.card-actions` — `refrence/src/app/styles/storefront.css:499`
- `.card-data` — `refrence/src/app/styles/storefront.css:563`
- `.card-visual` — `refrence/src/app/styles/storefront.css:495`
- `.category-orb` — `refrence/src/app/styles/storefront.css:332`
- `.color-options` — `refrence/src/app/styles/storefront.css:535`
- `.compare-action` — `refrence/src/app/styles/storefront.css:520`
- `.cord` — `refrence/src/app/styles/storefront.css:392`
- `.decision-art` — `refrence/src/app/styles/storefront.css:677`
- `.decision-links` — `refrence/src/app/styles/storefront.css:90`
- `.decision-price` — `refrence/src/app/styles/storefront.css:658`
- `.family-apple-macbook` — `refrence/src/app/styles/storefront.css:817`
- `.family-card` — `refrence/src/app/styles/storefront.css:781`
- `.family-cards` — `refrence/src/app/styles/storefront.css:775`
- `.family-heading` — `refrence/src/app/styles/storefront.css:786`
- `.family-janebi` — `refrence/src/app/styles/storefront.css:814`
- `.family-links` — `refrence/src/app/styles/storefront.css:826`
- `.family-mobile-phone` — `refrence/src/app/styles/storefront.css:823`
- `.family-stock` — `refrence/src/app/styles/storefront.css:820`
- `.favorite-action` — `refrence/src/app/styles/storefront.css:515`
- `.go-detail` — `refrence/src/app/styles/storefront.css:608`
- `.hero-copy` — `refrence/src/app/styles/storefront.css:50`
- `.home-wrap` — `refrence/src/app/styles/storefront.css:2`
- `.icon-button` — `refrence/src/app/styles/storefront.css:507`
- `.inner-page` — `refrence/src/app/styles/storefront.css:639`
- `.inquiry` — `refrence/src/app/styles/storefront.css:628`
- `.mag-tease` — `refrence/src/app/styles/storefront.css:637`
- `.main-banner` — `refrence/src/app/styles/storefront.css:10`
- `.money` — `refrence/src/app/styles/storefront.css:611`
- `.orb-air` — `refrence/src/app/styles/storefront.css:364`
- `.orb-battery` — `refrence/src/app/styles/storefront.css:382`
- `.orb-blue` — `refrence/src/app/styles/storefront.css:398`
- `.orb-buds` — `refrence/src/app/styles/storefront.css:372`
- `.orb-graphite` — `refrence/src/app/styles/storefront.css:368`
- `.orb-orange` — `refrence/src/app/styles/storefront.css:361`
- `.orb-plug` — `refrence/src/app/styles/storefront.css:386`
- `.orb-speaker` — `refrence/src/app/styles/storefront.css:377`
- `.product-bottom` — `refrence/src/app/styles/storefront.css:585`
- `.product-card` — `refrence/src/app/styles/storefront.css:471`
- `.product-grid` — `refrence/src/app/styles/storefront.css:423`
- `.product-image` — `refrence/src/app/styles/storefront.css:547`
- `.product-rail` — `refrence/src/app/styles/storefront.css:424`
- `.quick-categories` — `refrence/src/app/styles/storefront.css:316`
- `.rail-arrows` — `refrence/src/app/styles/storefront.css:100`
- `.rail-section` — `refrence/src/app/styles/storefront.css:431`
- `.section-heading` — `refrence/src/app/styles/storefront.css:435`
- `.showcase` — `refrence/src/app/styles/storefront.css:5`
- `.side-banners` — `refrence/src/app/styles/storefront.css:205`
- `.slide-air` — `refrence/src/app/styles/storefront.css:157`
- `.slide-arrows` — `refrence/src/app/styles/storefront.css:99`
- `.slide-dots` — `refrence/src/app/styles/storefront.css:98`
- `.slide-galaxy` — `refrence/src/app/styles/storefront.css:158`
- `.slide-phones` — `refrence/src/app/styles/storefront.css:194`
- `.slide-studio` — `refrence/src/app/styles/storefront.css:1063`
- `.small-label` — `refrence/src/app/styles/storefront.css:1647`
- `.studio` — `refrence/src/app/styles/storefront.css:28`
- `.swatches` — `refrence/src/app/styles/storefront.css:524`
- `.wide-label` — `refrence/src/app/styles/storefront.css:1651`

### `refrence/src/app/styles/shop.css` (62 کلاس)

- `.about-product` — `refrence/src/app/styles/shop.css:805`
- `.amount-inputs` — `refrence/src/app/styles/shop.css:87`
- `.applied-filters` — `refrence/src/app/styles/shop.css:3`
- `.as-list` — `refrence/src/app/styles/shop.css:339`
- `.button` — `refrence/src/app/styles/shop.css:220`
- `.buy-box` — `refrence/src/app/styles/shop.css:592`
- `.card-data` — `refrence/src/app/styles/shop.css:353`
- `.card-visual` — `refrence/src/app/styles/shop.css:352`
- `.category-strip` — `refrence/src/app/styles/shop.css:2`
- `.color-options` — `refrence/src/app/styles/shop.css:589`
- `.compare-action` — `refrence/src/app/styles/shop.css:737`
- `.daily` — `refrence/src/app/styles/shop.css:392`
- `.daily-banner` — `refrence/src/app/styles/shop.css:395`
- `.daily-brand` — `refrence/src/app/styles/shop.css:434`
- `.daily-key` — `refrence/src/app/styles/shop.css:465`
- `.daily-line` — `refrence/src/app/styles/shop.css:398`
- `.daily-list` — `refrence/src/app/styles/shop.css:449`
- `.daily-page` — `refrence/src/app/styles/shop.css:1191`
- `.detail-brand` — `refrence/src/app/styles/shop.css:588`
- `.detail-caption` — `refrence/src/app/styles/shop.css:616`
- `.detail-controls` — `refrence/src/app/styles/shop.css:536`
- `.detail-layout` — `refrence/src/app/styles/shop.css:499`
- `.detail-main` — `refrence/src/app/styles/shop.css:579`
- `.detail-price` — `refrence/src/app/styles/shop.css:593`
- `.detail-visual` — `refrence/src/app/styles/shop.css:505`
- `.detail-zoom` — `refrence/src/app/styles/shop.css:516`
- `.filter-form` — `refrence/src/app/styles/shop.css:116`
- `.filter-group` — `refrence/src/app/styles/shop.css:117`
- `.filter-options` — `refrence/src/app/styles/shop.css:86`
- `.filter-sheet` — `refrence/src/app/styles/shop.css:238`
- `.filter-side` — `refrence/src/app/styles/shop.css:73`
- `.filter-toggle` — `refrence/src/app/styles/shop.css:89`
- `.filter-top` — `refrence/src/app/styles/shop.css:79`
- `.icon-button` — `refrence/src/app/styles/shop.css:317`
- `.image-viewer` — `refrence/src/app/styles/shop.css:571`
- `.input-search` — `refrence/src/app/styles/shop.css:430`
- `.listing-layout` — `refrence/src/app/styles/shop.css:67`
- `.listing-main` — `refrence/src/app/styles/shop.css:335`
- `.mobile-filter-foot` — `refrence/src/app/styles/shop.css:227`
- `.mobile-sort` — `refrence/src/app/styles/shop.css:88`
- `.modal` — `refrence/src/app/styles/shop.css:238`
- `.money` — `refrence/src/app/styles/shop.css:484`
- `.page-head` — `refrence/src/app/styles/shop.css:1191`
- `.pages-links` — `refrence/src/app/styles/shop.css:90`
- `.picker-form` — `refrence/src/app/styles/shop.css:435`
- `.product-bottom` — `refrence/src/app/styles/shop.css:361`
- `.product-card` — `refrence/src/app/styles/shop.css:343`
- `.product-grid` — `refrence/src/app/styles/shop.css:331`
- `.product-image` — `refrence/src/app/styles/shop.css:349`
- `.results-toolbar` — `refrence/src/app/styles/shop.css:83`
- `.segmented-tabs` — `refrence/src/app/styles/shop.css:595`
- `.seller-line` — `refrence/src/app/styles/shop.css:591`
- `.shop-product-grid` — `refrence/src/app/styles/shop.css:331`
- `.sort-choices` — `refrence/src/app/styles/shop.css:81`
- `.spec-row` — `refrence/src/app/styles/shop.css:783`
- `.specs-group` — `refrence/src/app/styles/shop.css:768`
- `.specs-panel` — `refrence/src/app/styles/shop.css:741`
- `.summary-features` — `refrence/src/app/styles/shop.css:644`
- `.swatches` — `refrence/src/app/styles/shop.css:1015`
- `.text-action` — `refrence/src/app/styles/shop.css:668`
- `.toggle-line` — `refrence/src/app/styles/shop.css:80`
- `.view-modes` — `refrence/src/app/styles/shop.css:82`

### `refrence/src/app/styles/compare.css` (26 کلاس)

- `.cols-1` — `refrence/src/app/styles/compare.css:415`
- `.cols-2` — `refrence/src/app/styles/compare.css:414`
- `.comp-buttons` — `refrence/src/app/styles/compare.css:2`
- `.comp-line` — `refrence/src/app/styles/compare.css:132`
- `.compare-group` — `refrence/src/app/styles/compare.css:231`
- `.compare-intro` — `refrence/src/app/styles/compare.css:137`
- `.compare-product` — `refrence/src/app/styles/compare.css:176`
- `.compare-spec` — `refrence/src/app/styles/compare.css:254`
- `.compare-start` — `refrence/src/app/styles/compare.css:16`
- `.compare-table` — `refrence/src/app/styles/compare.css:128`
- `.compare-value` — `refrence/src/app/styles/compare.css:185`
- `.comparison-board` — `refrence/src/app/styles/compare.css:117`
- `.comparison-controls` — `refrence/src/app/styles/compare.css:3`
- `.comparison-key` — `refrence/src/app/styles/compare.css:145`
- `.comparison-page` — `refrence/src/app/styles/compare.css:329`
- `.icon-button` — `refrence/src/app/styles/compare.css:188`
- `.input-search` — `refrence/src/app/styles/compare.css:110`
- `.lookup-state` — `refrence/src/app/styles/compare.css:478`
- `.page-head` — `refrence/src/app/styles/compare.css:329`
- `.picker-end` — `refrence/src/app/styles/compare.css:89`
- `.picker-form` — `refrence/src/app/styles/compare.css:4`
- `.picker-items` — `refrence/src/app/styles/compare.css:79`
- `.show-diff` — `refrence/src/app/styles/compare.css:286`
- `.swipe-help` — `refrence/src/app/styles/compare.css:113`
- `.text-action` — `refrence/src/app/styles/compare.css:9`
- `.toggle-line` — `refrence/src/app/styles/compare.css:107`

### `refrence/src/app/styles/content.css` (33 کلاس)

- `.article-body` — `refrence/src/app/styles/content.css:220`
- `.article-card` — `refrence/src/app/styles/content.css:13`
- `.article-cover` — `refrence/src/app/styles/content.css:215`
- `.article-detail` — `refrence/src/app/styles/content.css:206`
- `.article-end` — `refrence/src/app/styles/content.css:53`
- `.article-feature` — `refrence/src/app/styles/content.css:105`
- `.article-grid` — `refrence/src/app/styles/content.css:8`
- `.article-image` — `refrence/src/app/styles/content.css:28`
- `.article-meta` — `refrence/src/app/styles/content.css:50`
- `.article-page` — `refrence/src/app/styles/content.css:478`
- `.article-preview` — `refrence/src/app/styles/content.css:43`
- `.article-tag` — `refrence/src/app/styles/content.css:69`
- `.button` — `refrence/src/app/styles/content.css:393`
- `.category-strip` — `refrence/src/app/styles/content.css:5`
- `.contact-channels` — `refrence/src/app/styles/content.css:396`
- `.contact-line` — `refrence/src/app/styles/content.css:349`
- `.contact-location` — `refrence/src/app/styles/content.css:367`
- `.faq-list` — `refrence/src/app/styles/content.css:304`
- `.input-search` — `refrence/src/app/styles/content.css:2`
- `.mag-page` — `refrence/src/app/styles/content.css:2`
- `.mag-tease` — `refrence/src/app/styles/content.css:477`
- `.page-head` — `refrence/src/app/styles/content.css:566`
- `.read-layout` — `refrence/src/app/styles/content.css:136`
- `.read-more` — `refrence/src/app/styles/content.css:52`
- `.read-sidebar` — `refrence/src/app/styles/content.css:144`
- `.service-layout` — `refrence/src/app/styles/content.css:254`
- `.service-main` — `refrence/src/app/styles/content.css:292`
- `.service-navigation` — `refrence/src/app/styles/content.css:261`
- `.terms-text` — `refrence/src/app/styles/content.css:343`
- `.text-action` — `refrence/src/app/styles/content.css:346`
- `.toc` — `refrence/src/app/styles/content.css:57`
- `.toc-mobile` — `refrence/src/app/styles/content.css:153`
- `.type-size` — `refrence/src/app/styles/content.css:55`

### `refrence/src/app/styles/orders.css` (35 کلاس)

- `.account-area` — `refrence/src/app/styles/orders.css:365`
- `.account-cards` — `refrence/src/app/styles/orders.css:17`
- `.account-external` — `refrence/src/app/styles/orders.css:18`
- `.account-intro` — `refrence/src/app/styles/orders.css:19`
- `.back-cart` — `refrence/src/app/styles/orders.css:13`
- `.button` — `refrence/src/app/styles/orders.css:194`
- `.cart-actions` — `refrence/src/app/styles/orders.css:8`
- `.cart-description` — `refrence/src/app/styles/orders.css:105`
- `.cart-item` — `refrence/src/app/styles/orders.css:84`
- `.cart-items` — `refrence/src/app/styles/orders.css:73`
- `.cart-thumb` — `refrence/src/app/styles/orders.css:96`
- `.code-box` — `refrence/src/app/styles/orders.css:15`
- `.complete` — `refrence/src/app/styles/orders.css:48`
- `.cost-line` — `refrence/src/app/styles/orders.css:10`
- `.delete-item` — `refrence/src/app/styles/orders.css:124`
- `.empty-symbol` — `refrence/src/app/styles/orders.css:326`
- `.form-error` — `refrence/src/app/styles/orders.css:283`
- `.form-grid` — `refrence/src/app/styles/orders.css:238`
- `.form-panel` — `refrence/src/app/styles/orders.css:75`
- `.full-field` — `refrence/src/app/styles/orders.css:280`
- `.icon-button` — `refrence/src/app/styles/orders.css:513`
- `.money` — `refrence/src/app/styles/orders.css:148`
- `.order-layout` — `refrence/src/app/styles/orders.css:67`
- `.order-page` — `refrence/src/app/styles/orders.css:2`
- `.order-preview` — `refrence/src/app/styles/orders.css:11`
- `.order-steps` — `refrence/src/app/styles/orders.css:5`
- `.quantity` — `refrence/src/app/styles/orders.css:9`
- `.success-box` — `refrence/src/app/styles/orders.css:289`
- `.summary-box` — `refrence/src/app/styles/orders.css:12`
- `.summary-wrap` — `refrence/src/app/styles/orders.css:153`
- `.support-link` — `refrence/src/app/styles/orders.css:14`
- `.total-line` — `refrence/src/app/styles/orders.css:174`
- `.tracking-area` — `refrence/src/app/styles/orders.css:318`
- `.tracking-result` — `refrence/src/app/styles/orders.css:16`
- `.tracking-title` — `refrence/src/app/styles/orders.css:322`

