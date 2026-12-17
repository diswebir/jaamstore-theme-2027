# JS-P0-T07 — گزارش استخراج قرارداد تایمینگ از رفرنس

این گزارش فقط استخراج است: فایل `assets/js/timings.js` در فاز ۱ ساخته می‌شود و مالک یگانه مقدارها `01/02 §4.4` است (README §۲.۲، 00/01 §۵). هیچ ثابت تصمیمیِ فاز ۱ اینجا به‌عنوان «استخراج رفرنس» ثبت نشده؛ هرجا رفرنس تایمری ندارد صریحاً گفته شده است.

## تایمرهای JS رفرنس (هر ثابت با منبع فایل:خط)

| ثابت پیشنهادی timings.js | مقدار رفرنس | رفتار | منبع |
|---|---:|---|---|
| `MEGA_ENTER_MS` | 165 | hover ورود مگامنو وقتی هیچ بخشی باز نیست | `refrence/src/components/navigation.tsx:288` (`trigger ? 115 : 165`) |
| `MEGA_SWITCH_MS` | 115 | سوییچ hover بین دکمه‌های نوار وقتی بخشی باز است | `refrence/src/components/navigation.tsx:288` |
| `MEGA_LEAVE_MS` | 220 | خروج pointer از ناوبری → بستن (اگر قفل نشده) | `refrence/src/components/navigation.tsx:292` |
| `MEGA_RAIL_SWITCH_MS` | 140 | hover روی گروه ریل مگامنو → تعویض بخش | `refrence/src/components/navigation.tsx:467` |
| `LOOKUP_DEBOUNCE_MS` | 180 | debounce جستجوی زنده با کوئری غیرخالی (`useLookup`؛ مصرف: هدر `navigation.tsx:67`، انتخابگر مقایسه `compare.tsx:36`) | `refrence/src/components/ui.tsx:163` و مقدار در `ui.tsx:174` (`query ? 180 : 20`) |
| `LOOKUP_EMPTY_QUERY_MS` | 20 | تأخیر lookup با کوئری خالی | `refrence/src/components/ui.tsx:174` |
| `TOAST_MS` | 2250 | عمر Toast پیش از پاک‌شدن خودکار | `refrence/src/components/store-context.tsx:76` |
| `STATE_SYNC_DEBOUNCE_MS` | 180 | debounce ذخیره وضعیت (علاقه‌مندی/مقایسه/سبد) به `/api/state` | `refrence/src/components/store-context.tsx:63` و مقدار در `store-context.tsx:71` |
| `STATE_FETCH_TIMEOUT_MS` | 3500 | مهلت `AbortSignal.timeout` بازیابی وضعیت | `refrence/src/components/store-context.tsx:43` |

جستجوی کامل `setTimeout|setInterval|AbortSignal.timeout` روی `refrence/src` (بدون فایل‌های دمو) فقط همین موارد را برمی‌گرداند؛ `setInterval` در رفرنس وجود ندارد.

## خانواده‌هایی که در رفرنس تایمر ندارند (عدد حدسی ساخته نشده)

- **هیرو:** پخش خودکار ندارد؛ تعویض اسلاید فقط دستی/کیبورد/لمسی است (`refrence/src/components/home.tsx`، تابع `StoreHero` از خط ۷۵؛ هیچ تایمری در آن نیست). مکث هیرو ثابت تصمیمی فاز ۱ است، نه استخراجی.
- **جستجوی مجله:** همگام و بدون debounce است؛ فیلتر مستقیم روی ورودی اعمال می‌شود (`refrence/src/components/magazine.tsx:44` تا `:46`).
- **نوار خرید چسبان:** در رفرنس تایمر نمایش/پنهان ندارد (در جستجوی بالا موردی برای آن نیست)؛ رفتارش CSS چسبان است (بخش sticky زیر).
- **ریل محصول:** اسکرول نرم بومی بدون مدت عددی: `behavior: 'smooth'` در `refrence/src/components/product-card.tsx:197`؛ گام اسکرول = ۲ کارت (همان تابع، خط ۱۸۶ تا ۱۹۷). بازگشت به بالا نیز `behavior: 'smooth'` در `refrence/src/components/site-shell.tsx:32`.
- **آستانه‌های تعاملی غیرزمانی:** بستن مگامنو با اسکرول وقتی لبه ناوبری از 16px بالاتر رفت (`navigation.tsx:309`)؛ بستن در resize زیر 960px (`navigation.tsx:305`)؛ سوایپ هیرو با آستانه `Math.max(42, |dy| * 1.4)` (`home.tsx:100`).

## مدت‌های CSS رفرنس (transition/animation، ۷ فایل بدون telegram.css)

| مدت | تعداد ظهور | منبع‌ها (فایل:خط) |
|---|---:|---|
| `0.01ms` | 2 | `refrence/src/app/globals.css:773`, `refrence/src/app/globals.css:774` |
| `0.14s` | 1 | `refrence/src/app/styles/navigation.css:600` |
| `0.15s` | 2 | `refrence/src/app/styles/navigation.css:663`, `refrence/src/app/styles/navigation.css:664` |
| `0.16s` | 1 | `refrence/src/app/globals.css:508` |
| `0.17s` | 1 | `refrence/src/app/styles/navigation.css:550` |
| `0.18s` | 8 | `refrence/src/app/globals.css:80`, `refrence/src/app/globals.css:81`, `refrence/src/app/globals.css:82`, `refrence/src/app/globals.css:83`, `refrence/src/app/globals.css:84`, `refrence/src/app/styles/navigation.css:259`, `refrence/src/app/styles/navigation.css:310`, `refrence/src/app/styles/compare.css:35` |
| `0.2s` | 12 | `refrence/src/app/globals.css:104`, `refrence/src/app/globals.css:335`, `refrence/src/app/styles/navigation.css:443`, `refrence/src/app/styles/navigation.css:460`, `refrence/src/app/styles/navigation.css:524`, `refrence/src/app/styles/navigation.css:801`, `refrence/src/app/styles/storefront.css:341`, `refrence/src/app/styles/storefront.css:809`, `refrence/src/app/styles/shop.css:135`, `refrence/src/app/styles/shop.css:150`, `refrence/src/app/styles/content.css:21`, `refrence/src/app/styles/content.css:22` |
| `0.24s` | 3 | `refrence/src/app/styles/storefront.css:485`, `refrence/src/app/styles/storefront.css:486`, `refrence/src/app/styles/storefront.css:487` |
| `0.25s` | 6 | `refrence/src/app/styles/storefront.css:91`, `refrence/src/app/styles/storefront.css:124`, `refrence/src/app/styles/storefront.css:350`, `refrence/src/app/styles/storefront.css:351`, `refrence/src/app/styles/shop.css:530`, `refrence/src/app/styles/content.css:100` |
| `0.26s` | 1 | `refrence/src/app/styles/storefront.css:59` |
| `0.3s` | 3 | `refrence/src/app/styles/storefront.css:558`, `refrence/src/app/styles/shop.css:337`, `refrence/src/app/styles/content.css:38` |
| `0.35s` | 2 | `refrence/src/app/styles/navigation.css:718`, `refrence/src/app/styles/storefront.css:274` |
| `0.4s` | 1 | `refrence/src/app/styles/storefront.css:38` |
| `1s` | 1 | `refrence/src/app/globals.css:561` |

`0.01ms` مدت `prefers-reduced-motion` است (`refrence/src/app/globals.css:773` و `:774`). چندخطی‌بودن برخی `transition:`ها یعنی مدت ممکن است در خط ادامه باشد؛ هر ظهور مدت در اظهار چندخطی جداگانه شمرده شده است.

## آستانه‌های sticky/scroll (CSS)

- `scroll-padding-top: 18px` روی html — `refrence/src/app/globals.css:34`
- مقایسه: `scroll-padding-block-start: 210px` (`compare.css:124`) و در عرض موبایل `164px` (`compare.css:409`)؛ stickyها در `compare.css:138`، `:151`، `:241`، `:465`
- مجله/TOC: sticky با `top: 22px` (`content.css:145`) و `top: 25px` (`content.css:264`)
- سفارش: sticky با `top: 23px` (`orders.css:154`)؛ فروشگاه: sticky پایین (`shop.css:228`، `bottom: 0`)

## قرارداد فاز ۱

- همه ثابت‌های جدول اول عیناً و با همین نام‌ها (یا نام مصوب `01/02 §4.4`) در `assets/js/timings.js` تعریف می‌شوند؛ عدد پراکنده در مصرف‌کننده ممنوع (README §۲.۲).
- ثابت‌های تصمیمی فاز ۱ (مجله، انتخابگر مقایسه، Toast خطا، مکث هیرو و…) مالکشان `01/02 §4.4` است و در این گزارش بازچاپ نشده‌اند تا منبع دوم ساخته نشود.
