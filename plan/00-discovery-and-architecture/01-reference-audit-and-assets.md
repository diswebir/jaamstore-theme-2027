# سند ۰۱ — ممیزی رفرنس و دارایی‌ها: چه چیزی هست، چه منتقل می‌شود، چه حذف می‌شود

- آخرین به‌روزرسانی: ۱۵ دسامبر ۲۰۲۶
- مبنای شمارش: فایل‌های واقعی داخل `refrence/` در همین ریپو (نه حدس یا حافظه)
- قاعده خواندن جدول‌ها: ستون «تصمیم» فقط دو مقدار دارد — **انتقال به قالب** یا **عدم انتقال**؛ مورد سومی (بلاتکلیف) مجاز نیست.

---

## ۱. روش ممیزی

1. شمارش و فهرست‌برداری از روی درخت فایل واقعی `refrence/src/**` و `refrence/public/**`.
2. خواندن فایل‌های مرجع منطق: `src/lib/catalog.ts` (نرمال‌ساز/قیمت/ظرفیت)، `src/lib/source-catalog.ts` (فقط برای شناخت؛ به قالب پورت نمی‌شود — سند ۰۵، ADR-02).
3. تطبیق خروجی با فایل‌های منتقل‌شده در `jaamstore/assets/**` (فاز ۱).
4. هرجا عددی در سند آمده، از دستور شمارش کنارش مشخص است تا در بازبینی قابل تکرار باشد (مثلاً `ls refrence/public/store | wc -l` = ‏۲۳).

## ۲. موجودی دارایی‌های گرافیکی UI — انتقال قطعی

### ۲.۱. تصاویر استودیویی (`refrence/public/store/*.webp` ← `jaamstore/assets/images/store/`)

تعداد تأییدشده: **۲۳ فایل** (حجم پوشه مبدأ ≈ 548K، مجموع قالب ≈ 5.3M با فالبک‌ها). این تصاویر «داده نمونه محصول» نیستند؛ هویت بصری قالب‌اند و عیناً کپی شده‌اند. در پنل کلاسیک از طریق `StudioPresets` به‌صورت گرید انتخابی در دسترس‌اند (مقادیر ذخیره‌شده با پیشوند `store:` — سند ۰۴).

| فایل | کاربرد در رفرنس | کاربرد در قالب |
|---|---|---|
| `studio.webp` | بنر هیرو (آیفون ۱۷ پرو) | اسلاید هیرو (پیش‌فرض اسکیما) |
| `air.webp` | بنر مک‌بوک ایر | اسلاید هیرو / گوی مک‌بوک |
| `galaxy.webp` | بنر گلکسی اولترا | اسلاید هیرو / بنر تصمیم لیست قیمت |
| `phones.webp` | بنر مقایسه گوشی‌ها | اسلاید هیرو («مقایسه هوشمند») |
| `max.webp` | ایرپاد مکس | بنر کناری هیرو (هدفون) |
| `ultra.webp` | ساعت هوشمند اولترا | بنر کناری هیرو (ساعت) |
| `gear.webp` | کارت فروشگاه (تماس با ما) | پیش‌فرض تصویر برگه تماس (متاباکس Contact) |
| `orange.webp` | گوی موبایل | گوی دسته موبایل (Orb پیش‌فرض) |
| `air.webp`, `sky.webp` | مک‌بوک ایر/آسمانی | گوی مک‌بوک |
| `graphite.webp` | ساعت تیره | گوی ساعت |
| `buds.webp`, `lilac.webp` | هندزفری/گارد | گوی هندزفری و گارد/گلس |
| `speaker.webp`, `tower.webp` | اسپیکر | گوی اسپیکر |
| `battery.webp`, `plug.webp`, `cord.webp` | پاوربانک/کابل شارژر/سیم مکمل | گوی پاوربانک و کابل (+ سیم مکمل `.cord`) |
| `blue.webp`, `sage.webp` | کارکرده / سبز مریم‌گلی | گوی موبایل کارکرده |
| `midnight.webp` | گوی نیمه‌شب اپل | گوی آیفون |
| `redmi.webp`, `note.webp`, `a57.webp` | ردمی/نوت/A57 | گوی‌های شیائومی و سامسونگ اقتصادی |

> فهرست مرجع و قطعی نام هر ۲۳ فایل در کدِ `StudioPresets::store_presets()` است؛ جدول بالا کاربرد هر تصویر را در رفرنس و قالب نشان می‌دهد.

### ۲.۲. تصاویر جایگزین (`refrence/public/images/*` ← `jaamstore/assets/images/fallbacks/`)

تعداد تأییدشده: **۱۰ فایل** (حجم مبدأ ≈ 4.8M).

| فایل | نقش |
|---|---|
| `product-iphone.png`, `product-samsung.png`, `product-xiaomi.png` | جایگزین کارت محصول موبایل به تفکیک برند/دسته |
| `product-watch.png`, `product-buds.png`, `product-laptop.png`, `product-powerbank.png` | جایگزین ساعت/هندزفری/لپ‌تاپ/پاوربانک |
| `category-tech.png`, `hero-phones.png`, `pro-studio.jpg` | جایگزین عمومی دسته/هیرو/استودیو |

زنجیره استفاده (قرارداد کامل در سند ۰۴): تصویر شاخص محصول ← تصویر جایگزین دسته (`_jaam_fallback_img`) ← جایگزین عمومی بر اساس دسته اصلی؛ روی تک‌محصول برچسب «تصویر نمایشی است» درج می‌شود (فاز ۵).

### ۲.۳. دارایی‌های هویتی

| دارایی | مبدأ | مقصد | وضعیت |
|---|---|---|---|
| فاوآیکون الماس زرد | `refrence/src/app/icon.svg` | `jaamstore/assets/images/favicon.svg` | ساخته‌شده (فاز ۱) |
| تصویر پیش‌نمایش قالب | برش از `category-tech.png` | `jaamstore/screenshot.png` | ساخته‌شده (فاز ۱) |
| فونت وزیرمتن | پکیج‌های npm‏ `@fontsource/vazirmatn@5.3.1` و نسخه Variable | `jaamstore/assets/fonts/vazirmatn/` ‏(۱۵ فایل woff2 + LICENSE) | ساخته‌شده (فاز ۱) |
| آیکون‌های Lucide | پکیج npm‏ `lucide-static@1.92.0` (SVG خام) | رجیستری PHP در `inc/UI/Icons.php` ‏(۹۵ مسیر) | ساخته‌شده (فاز ۱) |

تصمیم منبع فونت/آیکون و دلیلش: ADR-04 و ADR-05 در سند ۰۵.

## ۳. داده‌هایی که عمداً وارد قالب نمی‌شوند (عدم انتقال)

| داده نمونه در رفرنس | اندازه تأییدشده | چرا نه |
|---|---|---|
| `src/data/source-products.json` | ۷۵۲ محصول نمونه | محصول واقعی را مالک سایت دستی در ووکامرس می‌سازد (اصل ۱ پلن) |
| `src/data/source-articles.json` + `source-articles-index.json` | ۲۲ + ۲۲ مقاله نمونه | مقاله واقعی در پیشخوان کلاسیک نوشته می‌شود |
| `src/data/source-pages.json` | ۱۴ صفحه نمونه | برگه‌ها خالی ساخته می‌شوند (سند ۰۳) |
| `src/data/image-map.json` | ۶۰۲ نگاشت تصویر نمونه | نگاشت محصول→تصویر نمونه بی‌معناست |
| `public/catalog/*` | ۳۱۳ تصویر محصول نمونه (≈4.0M) | تصویر واقعی هر محصول را مالک آپلود می‌کند |
| `public/articles/*` | ۲۲ تصویر مقاله نمونه | تصویر شاخص مقاله واقعی از رسانه وردپرس می‌آید |
| شناسه‌ها/نامک‌های ثابت در `catalog.ts` (۲۵ دسته نمونه و aliasها) | — | دسته‌ها از درخت واقعی `product_cat` سایت کشف می‌شوند؛ نامک ثابت فرض نمی‌شود (فقط چند کلیدواژه جستجوی خاص مثل «ساعت» روی درخت واقعی تطبیق داده می‌شود — سند ۰۴) |

## ۴. ممیزی CSS رفرنس — انتقال با حذف جراحی‌شده

رفرنس ۸ فایل CSS دارد (مجموع ۷٬۳۶۶ خط با `wc -l`). انتقال فاز ۱ «۱ به ۱» بود به‌جز حذف بلوک‌های دمویی و افزودن‌های مستند زیر:

| فایل رفرنس | خطوط مبدأ | مقصد در قالب | خطوط در قالب | تغییر نسبت به مبدأ |
|---|---:|---|---:|---|
| `src/app/globals.css` | ۷۷۷ | `assets/css/globals.css` | ۷۹۲ | بدون `@import`های Next/Tailwind؛ +۱۵ خط آفست `body.admin-bar` برای هدر/مودال/توست |
| `src/app/styles/navigation.css` | ۱۴۰۱ | `assets/css/navigation.css` | ۱۲۳۶ | حذف بلوک دمویی ابتدای فایل (استایل نوار دانلود و هدر موقت دمو تا پیش از بخش «Desktop header»؛ ≈۱۹۶ خط اول)؛ حفظ `.footer-head-actions` |
| `src/app/styles/storefront.css` | ۱۶۶۲ | `assets/css/storefront.css` | ۱۶۶۳ | عیناً + سرفصل توضیحی فایل |
| `src/app/styles/shop.css` | ۱۲۰۸ | `assets/css/shop.css` | ۱۲۰۹ | عیناً + سرفصل |
| `src/app/styles/content.css` | ۷۲۹ | `assets/css/content.css` | ۷۳۰ | عیناً + سرفصل |
| `src/app/styles/orders.css` | ۶۳۵ | `assets/css/orders.css` | ۶۳۶ | عیناً + سرفصل |
| `src/app/styles/compare.css` | ۵۱۶ | `assets/css/compare.css` | ۵۱۷ | عیناً + سرفصل |
| `src/app/styles/telegram.css` | ۴۳۸ | — | — | **حذف کامل** (صفحه تلگرام دمو) |

فایل‌های CSS جدید قالب (در رفرنس معادل ندارند): `reset.css` ‏(۳۹۶ خط، معادل Preflight تیلویند با جایگزینی fallbackهای `--theme(--var,…)` با مقادیر واقعی)، `fonts.css` ‏(۱۵۰ خط، تولیدشده از CSS پکیج فونت‌ سورس)، `editor-style.css` ‏(۱۴۸ خط، استایل TinyMCE)، `admin-panel.css` ‏(۶۲۱ خط، پنل کلاسیک).

ترتیب بارگذاری نهایی در `Enqueue` (قرارداد): fonts ← reset ← navigation ← storefront ← shop ← compare ← content ← orders ← globals ← `style.css` قالب.

## ۵. ممیزی کامپوننت‌های رفرنس (۱۵ فایل TSX) و مقصد وردپرسی

| کامپوننت رفرنس | نقش | مقصد در قالب | فاز |
|---|---|---|---|
| `ui.tsx` | ‏`Crumbs`, `PageHead`, `Empty`, `SectionTitle`, `Modal`, `Money`, توست | `template-parts/ui/*` + `assets/js/ui.js` | ۱ ـ ساخته‌شده |
| `navigation.tsx` | هدر، جستجو، مگامنو، دراور، فوتر (`Brand`, `SearchBar`, `AppleMark`) | `header.php`/`footer.php` + `template-parts/navigation/*` + `MegaMenuResolver` | ۴ |
| `home.tsx` | هیرو، گوی‌ها، ریل‌ها، برندها، بنرها، مزایا | `front-page.php` + `template-parts/home/*` | ۵ |
| `listing.tsx` | فروشگاه، فیلترها، مرتب‌سازی | `woocommerce/archive-product.php` + `template-parts/catalog/*` | ۵ |
| `product-card.tsx` | کارت محصول، ریل، دکمه‌های خرید/علاقه/مقایسه | `template-parts/catalog/product-card.php` | ۵ |
| `product-detail.tsx` | تک‌محصول: گالری/زوم، باکس خرید، تب‌ها، FAQ محصول | `woocommerce/single-product.php` | ۵ |
| `compare.tsx` | تخته مقایسه + انتخابگر | `template-compare.php` + Tray در فوتر | ۶ |
| `orders.tsx` | سبد، تسویه درخواست، پیگیری، حساب | قالب‌های `cart/checkout/tracing/account` | ۶ |
| `store-context.tsx` | وضعیت کلاینت (سبد/علاقه/مقایسه) + نشست | `assets/js/store.js` + REST ‏`/state` | ۶ |
| `magazine.tsx` | فهرست و مطالعه مقاله + TOC | `home.php`/`single.php` + `template-parts/magazine/*` | ۷ |
| `service.tsx` | FAQ/قوانین/مجوزها/تماس | قالب‌های خدماتی `page-templates/*` | ۷ |
| `pages.tsx` | روتینگ catch-all رفرنس (تعیین صفحه از روی مسیر) | معادلش در وردپرس: روتینگ هسته + `Permalinks` (سند ۰۳) | ۰/۱ |
| `site-shell.tsx` | پوسته سراسری (هدر/فوتر/Tray) | `header.php` + `footer.php` | ۴ |
| `download-bar.tsx` | نوار و دکمه دانلود سورس دمو | — | **حذف‌شده** |
| `telegram-sender.tsx` | فرم ارسال تلگرام دمو | — | **حذف‌شده** |

نکته معماری: در وردپرس معادل `pages.tsx` (سوئیچ دستی مسیر→کامپوننت) وجود ندارد؛ نگاشت مسیر توسط هسته وردپرس/ووکامرس و ریدایرایت‌های `Permalinks` انجام می‌شود (سند ۰۳). منطق نمایشی داخل `catalog.ts` (نرمال‌ساز، قیمت، ظرفیت، نام کوتاه) به PHP پورت شد (فاز ۳)؛ ولی لایه تبدیل داده نمونه در `source-catalog.ts` پورت **نمی‌شود** چون داده واقعی از ووکامرس می‌آید (ADR-02).

## ۶. مسیرهای API رفرنس و سرنوشت هرکدام

| مسیر رفرنس | رفتار رفرنس | معادل وردپرسی | فاز |
|---|---|---|---|
| `GET /api/catalog` | جستجو/لیست با `limit` سقف ۲۴ و پاسخ `{live:false, snapshot:true}` | `CollectionQuery` (داده زنده) + REST ‏`GET /wp-json/jaamstore/v1/catalog` برای جستجوی زنده هدر | ۳ (هسته) / ۴ (REST) |
| `GET /api/articles` | فهرست مقالات نمونه | کوئری نوشته‌های وردپرس (بدون REST در فاز ۷ مگر نیاز UI) | ۷ |
| `GET/POST /api/state` | همگام‌سازی سبد/علاقه/مقایسه با کوکی `jaam_session` | REST ‏`/state` | ۶ |
| `POST /api/orders` | ثبت درخواست سفارش نمونه | `POST /orders` روی ووکامرس (کد `JM...`) | ۶ |
| `GET /api/health` | هلس‌چک دموی Next.js | — (وردپرس نیازی ندارد) | حذف‌شده |
| `GET /api/download-project` | دانلود زیپ سورس دمو | — | **حذف‌شده** |
| `POST /api/send-telegram` | ارسال فرم تلگرام دمو | — | **حذف‌شده** |
| صفحه `/telegram` + `telegram.css` + `telegram-sender.tsx` | صفحه دمو | — | **حذف‌شده** |

## ۷. فهرست نهایی حذف‌ها (چک‌لیست اجرایی فاز ۱)

- [x] بلوک ابتدای `navigation.css` (استایل نوار دانلود دمو) — حذف شد، بقیه فایل دست نخورد.
- [x] `telegram.css`، مسیر `/telegram`، کامپوننت `telegram-sender.tsx` و APIهای `download-project`/`send-telegram` — وارد قالب نشدند.
- [x] `ProjectDownloadBar` و `FooterDownloadButton` — در هدر/فوتر قالب وجود ندارند.
- [x] داده‌های نمونه بخش ۳ — هیچ‌کدام کپی نشدند.
- [x] شناسه/نامک ثابت دسته‌ها و محصولات رفرنس — در قالب فرض گرفته نمی‌شوند.

موارد بالا در فاز ۱ انجام و در PR #2 قابل مشاهده‌اند؛ این سند مرجع بازبینی آن‌هاست.
