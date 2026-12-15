# ممیزی کامل نسخهٔ رفرنس (`refrence/`) و دارایی‌های قابل استفاده

این سند خروجی **فایل‌به‌فایل** کالبدشکافی پروژهٔ رفرنس (Next.js 15 / App Router /
React 19 / Tailwind-free semantic CSS) است و منبع حقیقت برای تصمیم‌های فازهای ۱ تا ۸
به شمار می‌رود. هر بخش به یکی از سه دستهٔ **انتقال**، **بازنویسی پویا** یا **حذف**
ختم می‌شود.

---

## ۱. خلاصهٔ آماری رفرنس

| مورد | مقدار |
|------|-------|
| کل فایل‌های `refrence/src/` | ۴۸ فایل |
| فایل‌های `src/components/` (tsx) | ۱۵ |
| فایل‌های CSS (globals + styles) | ۸ فایل / ۷٬۳۶۶ خط (شامل ۴۳۸ خط `telegram.css` حذفی) |
| توابع هستهٔ `src/lib/catalog.ts` | ۴۳۷ خط — موتور جستجو، گروه‌بندی مشخصات، نام کوتاه |
| دادهٔ نمونهٔ `src/data/*.json` | ۷۵۲ محصول + ۲۲ مقاله + ۱۴ برگه + ۶۰۲ نگاشت تصویر — **همه حذف** |
| تصاویر `public/` | ۲۳ استودیو + ۱۰ فالبک ← انتقال؛ ۳۱۳ عکس محصول + ۲۲ عکس مقاله ← حذف |
| فونت | Vazirmatn از `@fontsource/vazirmatn` با وزن‌های ۴۰۰ تا ۹۰۰ |

---

## ۲. ساختار `refrence/src` و سرنوشت هر بخش

| مسیر | تعداد/حجم | نقش | سرنوشت در قالب وردپرس |
|------|-----------|-----|------------------------|
| `src/app/layout.tsx` | ۱ | اسکلت HTML، متادیتا (عنوان «جم استور \| فروشگاه موبایل و لوازم جانبی»)، فونت‌های ۴۰۰–۹۰۰ | بازنویسی → `header.php`/`footer.php` + `Enqueue.php` [فاز ۴] |
| `src/app/globals.css` | ۷۷۷ خط | توکن‌های `:root`، تایپوگرافی، دکمه‌ها، `.crumbs`، `.toast`، `<dialog>`، بریک‌پوینت‌ها | **انتقال** ← `assets/css/globals.css` [فاز ۱ ✅] |
| `src/app/styles/navigation.css` | ۱٬۴۰۱ خط | هدر، جستجو، مگامنو، دراور، نوار پایین موبایل، فوتر، `.compare-tray` | **انتقال جزئی** ← `assets/css/navigation.css` با حذف بخش نوار دانلود [فاز ۱ ✅] |
| `src/app/styles/storefront.css` | ۱٬۶۶۲ خط | هیرو، بنرها، گوی‌ها، کارت محصول، ریل‌ها، برندها، مزایا | **انتقال** ← `assets/css/storefront.css` [فاز ۱ ✅] |
| `src/app/styles/shop.css` | ۱٬۲۰۸ خط | سایدبار فیلتر، مرتب‌سازی، جدول لیست قیمت، تک‌محصول ۳ ستونه | **انتقال** ← `assets/css/shop.css` [فاز ۱ ✅] |
| `src/app/styles/compare.css` | ۵۱۶ خط | تختهٔ مقایسهٔ ۴ ستونه و مودال انتخابگر | **انتقال** ← `assets/css/compare.css` [فاز ۱ ✅] |
| `src/app/styles/content.css` | ۷۲۹ خط | مجله، مقاله + TOC، برگه‌های خدماتی | **انتقال** ← `assets/css/content.css` [فاز ۱ ✅] |
| `src/app/styles/orders.css` | ۶۳۵ خط | سبد، ثبت سفارش، پیگیری، حساب کاربری | **انتقال** ← `assets/css/orders.css` [فاز ۱ ✅] |
| `src/app/styles/telegram.css` | ۴۳۸ خط | صفحهٔ مسیر `/telegram` | ❌ **حذف کامل** |
| `src/components/*.tsx` | ۱۵ فایل | کامپوننت‌های React رابط کاربری | بازنویسی به قالب‌های PHP پارت‌به‌پارت [فاز ۴ تا ۷] — جدول §۷ |
| `src/lib/catalog.ts` | ۴۳۷ خط | موتور جستجو/نرمال‌ساز/گروه‌بندی/نام کوتاه | **بازنویسی پویا** ← `inc/Catalog/*.php` [فاز ۳ ✅] — جدول §۵ |
| `src/lib/source-catalog.ts` | ۲۳۵ خط | آرایهٔ ثابت محصولات نمونه | ❌ **حذف** — شما محصولات واقعی را خودتان می‌سازید |
| `src/lib/navigation.ts` | ۲۱۱ خط | گروه‌های منو، میانبرها، لینک‌های کمکی | **بازنویسی پویا** ← «مگامنو ساز» تب ۳ + `Permalinks.php` [فاز ۴] |
| `src/app/page.tsx`, `loading.tsx`, `not-found.tsx`, `[...path]/` | ۴ | رندر داینامیک صفحات دمو و بارگذاری/۴۰۴ | بازنویسی ← `front-page.php`, `404.php` و قالب‌های فاز ۴–۷ |
| `src/app/api/*` (catalog, state, orders, articles, health) | ۶ مسیر | APIهای دموی Next.js | **بازنویسی پویا** ← REST `jaamstore/v1` [فاز ۶] — جدول §۵ سند ۰۲ |
| `src/lib/archive.ts` + `api/download-project`, `api/send-telegram` | — | دانلود زیپ پروژه و ارسال تلگرام دمو | ❌ **حذف کامل** |
| `src/db/` (index/schema) | ۴۳ خط | اسکیمای SQLite دمو | ❌ **حذف** — جایگزین: جداول استاندارد وردپرس/ووکامرس |
| `src/data/*.json` | ۵ فایل / ~۲٫۲ مگابایت | ۷۵۲ محصول، ۲۲ مقاله، ۱۴ برگه، ۶۰۲ نگاشت تصویر (`image-map.json`) | ❌ **حذف کامل** — درون‌ریزی نمی‌شود |
| `public/catalog/*` + `public/articles/*` | ۳۱۳ + ۲۲ فایل | عکس‌های محصولات و مقالات نمونه | ❌ **حذف** — تصاویر واقعی شما در کتابخانهٔ رسانه آپلود می‌شود |
| `public/store/*` + `public/images/*` | ۲۳ + ۱۰ فایل | گرافیک‌های UI استودیویی و تصاویر پیش‌فرض | ✅ **انتقال** ← `assets/images/` — جدول §۴ |
| `src/app/icon.svg` | ۱ | favicon دمو | ✅ انتقال ← `assets/images/favicon.svg` [فاز ۱ ✅] |

---

## ۳. سیستم استایل: دقت انتقال خط‌به‌خط

معیار کیفی: تعداد خطوط هر فایل رفرنس باید با نسخهٔ قالب برابر باشد (به جز دو مورد
که تغییرات مستند شده):

| فایل رفرنس | خطوط رفرنس | خطوط قالب | انحراف | توضیح |
|------------|-----------|-----------|--------|-------|
| `globals.css` | ۷۷۷ | ۷۹۸ | +۲۱ | افزودن بلوک `body.admin-bar` (ارتفاع نوار ادمین وردپرس) |
| `navigation.css` | ۱٬۴۰۱ | ۱٬۲۲۶ | −۱۷۵ | حذف `ProjectDownloadBar`/`FooterDownloadButton` و استایل‌های دانلود/تلگرام |
| `storefront.css` | ۱٬۶۶۲ | ۱٬۶۶۲ | ۰ | انتقال ۱:۱ |
| `shop.css` | ۱٬۲۰۸ | ۱٬۲۰۸ | ۰ | انتقال ۱:۱ |
| `compare.css` | ۵۱۶ | ۵۱۶ | ۰ | انتقال ۱:۱ |
| `content.css` | ۷۲۹ | ۷۲۹ | ۰ | انتقال ۱:۱ |
| `orders.css` | ۶۳۵ | ۶۳۵ | ۰ | انتقال ۱:۱ |
| **جمع** | **۶٬۹۲۸** | **۶٬۷۷۴** | **−۱۵۴** | فقط حذف دمو + بلوک admin-bar |

فایل‌های تکمیلی قالب (بدون معادل رفرنس):

| فایل قالب | خطوط | نقش |
|-----------|-------|-----|
| `reset.css` | ۲۴۲ | ریست اختصاصی RTL (جایگزین Preflight سفارشی رفرنس) |
| `fonts.css` | ۱۳۱ | `@font-face` فایل‌های وزیرمتن با `font-display: swap` |
| `editor-style.css` | ۱۵۸ | استایل داخل TinyMCE کلاسیک |
| `admin-panel.css` | ۷۸۹ | داشبورد ۷ تبی و متاباکس‌های کلاسیک (کاملاً جدید) |

**بریک‌پوینت‌های واکنش‌گرا (بدون تغییر):** `1160px`, `959px`, `730px`, `650px`, `372px`, `364px`.

---

## ۴. دارایی‌های گرافیکی قابل انتقال

### الف) ۲۳ تصویر استودیویی (`refrence/public/store/*.webp` ← `assets/images/store/`)

| گروه | کاربرد | فایل‌ها |
|------|--------|---------|
| بنرهای هیرو و کناری (۶) | اسلایدر اصلی و بنرهای تصمیم‌گیری | `studio.webp` (آیفون ۱۷ پرو)، `air.webp` (مک‌بوک ایر)، `galaxy.webp` (گلکسی اولترا)، `phones.webp` (مقایسه)، `max.webp` (ایرپاد مکس)، `ultra.webp` (ساعت اولترا) |
| گوی‌ها و کارت‌های دسته (۱۶) | ردیف دسته‌بندی سریع، مگامنو، خانوادهٔ دسته‌ها | `orange`, `graphite`, `buds`, `speaker`, `battery`, `plug`, `cord`, `blue`, `lilac`, `sage`, `sky`, `tower`, `midnight`, `redmi`, `note`, `a57` (همه `.webp`) |
| صفحهٔ تماس (۱) | کارت فروشگاه در `/contact` | `gear.webp` |

> انتخابگر بصری (Visual Preset Picker) این ۲۳ تصویر در **داشبورد جم استور** و
> **متاباکس دسته‌بندی** در دسترس است؛ کنار آپلود اختصاصی از کتابخانهٔ رسانه.

### ب) ۱۰ تصویر پیش‌فرض (`refrence/public/images/*` ← `assets/images/fallbacks/`)

| فایل | کاربرد |
|------|--------|
| `product-iphone.png`, `product-samsung.png`, `product-xiaomi.png`, `product-watch.png`, `product-buds.png`, `product-laptop.png`, `product-powerbank.png` | فالبک تصویر محصول بر اساس نوع/دسته (۷ فایل) |
| `category-tech.png` | فالبک دستهٔ فناوری |
| `hero-phones.png` | فالبک بنر هیرو |
| `pro-studio.jpg` | فالبک تصویر بزرگ محصول |

زنجیرهٔ فالبک در قالب: **تصویر شاخص محصول ← تصویر انتخاب‌شده در متاباکس دسته ← تصویر عمومی دسته ← `product-iphone.png`**؛
در تک‌محصول برچسب ظریف `<small>تصویر نمایشی است</small>` زیر عکس غیراصلی درج می‌شود [فاز ۵].

### ج) فونت وزیرمتن

- رفرنس: `@fontsource/vazirmatn` با وزن‌های **۴۰۰، ۵۰۰، ۶۰۰، ۷۰۰، ۸۰۰، ۹۰۰** (`layout.tsx`).
- قالب: ۱۴ فایل woff2 لوکال در `assets/fonts/vazirmatn/` (۶ وزن × زیرمجموعهٔ `latin`+`arabic` = ۱۲ فایل استاتیک + ۲ فایل متغیر `wght-normal`)، حجم کل ~۳۳۲KB.
- مصرف‌کننده‌ها: سایت (`fonts.css`)، ویرایشگر کلاسیک (`editor-style.css`)، پنل ادمین (`admin-panel.css`) — بدون وابستگی به CDN.

### د) آیکون‌ها

- منبع: بستهٔ npm `lucide-static` نسخهٔ **v1.92.0** (۲٬۵۲۲ SVG).
- رجیستری قالب: **۶۹ آیکون UI** که در `src` رفرنس استفاده شده + `Brand` (لوگوی ۵۴×۴۸ با `#FFD510`) + `AppleMark` = **۷۱ ردیف** در انتخابگر آیکون پنل ادمین.
- مسیر: `inc/UI/Icons.php` با `stroke-width="1.85"` و API یکسان PHP/JS [فاز ۱ ✅].

---

## ۵. موتور عملکردی `catalog.ts` ← معادل‌های PHP

هر تابع هستهٔ رفرنس، معادل دقیق خود را در قالب دارد (پیاده‌سازی فاز ۳ ✅):

| تابع رفرنس | معادل در قالب | نقش |
|-------------|---------------|-----|
| `fa()`, `latin()`, `formatPrice()` | `Normalizer::fa/latin/price` | تبدیل ارقام و قالب‌بندی قیمت |
| `normalizeSearch()` | `Normalizer::normalize_search` | نرمال‌ساز دوزبانه + دیکشنری هم‌ارزی + جداسازی `iphone17` |
| `matchesSearch()` | `Normalizer::matches_search` | تطابق «همهٔ کلمات» روی هدف بدون فاصله |
| `specGroups` (۵ گروه) | `AttributeMapper::configured_groups` + `group_specs` | گروه‌بندی مشخصات + «سایر مشخصات» + مخفی‌کردن گروه خالی |
| `capacity(p, field)` | `Normalizer::capacity` | استخراج حافظه/رم از عنوان و ویژگی‌ها |
| `shortName(p)` | `Normalizer::short_name` | پیرایش پیشوندها، ترجمهٔ مدل به فارسی، پسوند «کارکرده» |
| `productCaption(p)` | `ProductAdapter::display_caption` | زیرعنوان «۲۵۶ گیگابایت \| رم ۸ گیگابایت» |
| `detailsSummary(p)` | `Normalizer::details_summary` | حداکثر ۶ ویژگی کلیدی بالای تک‌محصول |
| `productColors(p)` | `Normalizer::color_hex/color_list` + `ProductAdapter` | تبدیل نام رنگ فارسی به پالت ۲۰ رنگه |
| `canOrder(p)` | `ProductAdapter::can_order` | ناموجود ← `out`؛ استعلامی/بدون قیمت ← `inquiry`؛ وگرنه `buy` |
| `categoryLink()`, `productLink()`, `matchesCategory()` | `jaam_page_url()` + `CollectionQuery` | لینک‌سازی پویا بدون نامک هاردکد [فاز ۴/۵] |
| ثابت‌های `support`, `address`, `supportLabel` | گزینه‌های تب `contact` داشبورد | مقادیر تماس قابل ویرایش [فاز ۲ ✅] |

---

## ۶. پالایش المان‌های دموی رفرنس (حذف‌شده از قالب)

این موارد صرفاً ابزار انتقال سورس در دموی Next.js بودند و **هرگز** وارد قالب نمی‌شوند:

| فایل/مسیر رفرنس | چه بود؟ | تصمیم |
|------------------|---------|-------|
| `components/download-bar.tsx` (`ProjectDownloadBar`, `FooterDownloadButton`) | نوار دانلود زیپ پروژه بالای هدر و فوتر | ❌ حذف — هدر/فوتر فروشگاهی اصیل حفظ می‌شود |
| `components/telegram-sender.tsx` + `app/telegram/` + `styles/telegram.css` | فرم ارسال پیام تلگرام دمو | ❌ حذف کامل |
| `lib/archive.ts` + `api/download-project` + `api/send-telegram` | بک‌اند دانلود/تلگرام | ❌ حذف کامل |
| `data/source-*.json`, `image-map.json` | ۷۵۲ محصول و ۲۲ مقالهٔ نمونه | ❌ حذف — **هیچ محتوای نمونه‌ای درون‌ریزی نمی‌شود** |
| `public/catalog/*`, `public/articles/*` | عکس‌های محتوای نمونه | ❌ حذف |
| `db/` + `api/health`, `api/articles` | زیرساخت دمو | ❌ حذف — جایگزین: وردپرس + ووکامرس |

**نتیجه:** قالب فقط با محتوای واقعی شما (ساخته‌شده در پیشخوان کلاسیک) کار می‌کند
و در حالت خالی، وضعیت‌های شکیل `.empty-state` نمایش می‌دهد.

---

## ۷. نگاشت کامپوننت‌های React به فازهای قالب

| کامپوننت رفرنس | خروجی قالب | فاز |
|----------------|------------|-----|
| `site-shell.tsx`, `navigation.tsx` | `header.php` + `footer.php` + `template-parts/navigation/*` | ۴ |
| `home.tsx` | `front-page.php` + `template-parts/home/*` | ۵ |
| `product-card.tsx`, `listing.tsx` | `template-parts/catalog/product-card.php` + ریل‌ها + فیلترها | ۵ |
| `product-detail.tsx` | `woocommerce/single-product.php` + `template-parts/catalog/*` | ۵ |
| `compare.tsx` | `page-templates/template-compare.php` + `assets/js/compare.js` | ۶ |
| `orders.tsx` | قالب‌های سبد/ثبت سفارش/پیگیری/حساب + `OrdersEndpoint` | ۶ |
| `magazine.tsx` | `home.php`, `single.php` + `Magazine/ContentParser` | ۷ |
| `service.tsx`, `pages.tsx` | ۴ قالب خدماتی + `404.php` | ۷ |
| `ui.tsx` | پارت‌های `template-parts/ui/*` + `inc/UI/Icons.php` | ۱ ✅ |
| `store-context.tsx` | Store سمت کلاینت + `StateEndpoint` (کوکی `jaam_session`) | ۶ |
| `download-bar.tsx`, `telegram-sender.tsx` | — | ❌ حذف (§۶) |
