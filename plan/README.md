# نقشه راه جامع ساخت قالب وردپرس «جم استور» (نسخه نهایی — معماری پویا و پنل کاملاً کلاسیک)

این مستند، نقشه راه اجرایی، معماری فنی و برنامه فازبندی‌شده برای ساخت **قالب وردپرس حرفه‌ای و اختصاصی جم استور (`jaamstore`)** با تطابق **۱۰۰٪ ظاهری، ساختاری و تعاملی (Pixel-Perfect & Feature-Exact)** نسبت به پروژه کامل موجود در پوشه `refrence/` است.

> **وضعیت اجرا (۱۵ دسامبر ۲۰۲۶):** فاز ۰ (شناخت و معماری) تکمیل و دقیق‌سازی شده است — مرجع قراردادها در [`00-discovery-and-architecture/`](./00-discovery-and-architecture/README.md). فازهای ۱ تا ۳ ساخته شده‌اند و در [PR #2](https://github.com/diswebir/jaamstore-theme-2027/pull/2) در انتظار بازبینی‌اند (تست‌ها نوشته شده‌اند؛ اجرا و ثبت نتیجه با نگهدارنده پروژه است). فازهای ۴ تا ۸ برنامه‌ریزی‌شده‌اند.

---

## ۱. اصول بنیادین این پلن اجرایی (طبق دستورالعمل نهایی کارفرما)

1. **بدون درون‌ریزی خودکار محصولات و مقالات (۱۰۰٪ پویا و داینامیک)**:
   - هیچ محصول، مقاله یا دسته‌بندی به صورت اجباری یا هاردکد درون‌ریزی نمی‌شود.
   - شما خودتان محصولات، مقالات، دسته‌بندی‌ها و ویژگی‌ها را در پیشخوان وردپرس ایجاد و مدیریت می‌کنید و **قالب به صورت کاملاً هوشمند و پویا روی داده‌های شما سوار شده و دقیقاً استایل، ساختار و رفتار رفرنس را به آن‌ها می‌دهد**.
   - در زمان خالی بودن اولیه سایت یا هر دسته‌بندی، قالب بدون هیچ خطایی با وضعیت‌های خالی استاندارد (`.empty-state`) و مقادیر پیش‌فرض هوشمند نمایش داده می‌شود.

2. **داشبورد ادمین حرفه‌ای ۱۰۰٪ کلاسیک (حذف کامل گوتنبرگ — Zero Gutenberg)**:
   - ویرایشگر بلوکی گوتنبرگ در کل سایت (نوشته‌ها، برگه‌ها، محصولات و ابزارک‌ها) به طور کامل غیرفعال شده و جای خود را به **ویرایشگر کلاسیک استاندارد فارسی‌شده (Classic TinyMCE)** و **متاباکس‌های کلاسیک اختصاصی** می‌دهد.
   - یک **پنل تنظیمات قالب کلاسیک و جامع («داشبورد جم استور»)** در پیشخوان وردپرس ساخته می‌شود که از طریق آن تمام بخش‌های صفحه اصلی، اسلایدرها، بنرها، مگامنو، نگاشت ویژگی‌های فیلتر و مشخصات فنی، اطلاعات تماس و حالت ثبت سفارش بدون نیاز به کدنویسی قابل تنظیم هستند.

3. **بهره‌گیری مستقیم از دارایی‌های گرافیکی کامل رفرنس (`refrence/public/`)**:
   - تمام **۲۳ تصویر استودیویی اصلی** (`refrence/public/store/*.webp`) و **۱۰ تصویر جایگزین دسته و بنر** (`refrence/public/images/*`) مستقیماً در پوشه `assets/images/` قالب قرار می‌گیرند و علاوه بر امکان آپلود تصویر دلخواه از رسانه وردپرس، به عنوان **گالری آماده استودیویی** در پنل ادمین کلاسیک قابل انتخاب خواهند بود.
   - ابزارهای جانبی دموی زیپ در رفرنس (`ProjectDownloadBar`، `FooterDownloadButton` و مسیر `/telegram`) که صرفاً برای دانلود سورس دمو بودند حذف می‌شوند تا پوسته فروشگاهی ۱۰۰٪ خالص و حرفه‌ای باشد.

---

## ۲. تطبیق معماری رفرنس با قالب وردپرس جم استور

| بخش | در پروژه رفرنس (`refrence/`) | در قالب وردپرس (`jaamstore`) |
|---|---|---|
| **هسته و مدیریت محتوا** | داده‌های ثابت JSON + PostgreSQL | WordPress 7.2 + PHP 8.4 + WooCommerce (مدیریت دستی و پویا توسط ادمین) |
| **پنل مدیریت ادمین** | فاقد پنل ادمین | **داشبورد کلاسیک ۷ تبی جم استور** + متاباکس‌های کلاسیک پست، برگه، محصول و دسته (بدون گوتنبرگ) |
| **سیستم استایل‌دهی** | `globals.css` + ۶ ماژول CSS معنایی | انتقال ۱ به ۱ توکن‌های `:root` و ۶ ماژول CSS اصلی بدون فریم‌ورک مزاحم |
| **فونت و آیکون‌ها** | `Vazirmatn` (وزن ۴۰۰ تا ۹۰۰) + `lucide-react` | فونت لوکال `woff2` وزیرمتن (در سایت و ادیتور کلاسیک) + موتور SVG آیکون‌های Lucide |
| **تصاویر گرافیکی UI** | `public/store/*.webp` (۲۳ فایل) و `public/images/*` | انتقال مستقیم به `assets/images/` + انتخابگر بصری در پنل کلاسیک ادمین |
| **جستجوی هوشمند** | نرمال‌ساز فارسی/لاتین (`normalizeSearch`) + میانبر `/` | موتور نرمال‌ساز در PHP روی محصولات واقعی ووکامرس + REST API جستجوی زنده AJAX |
| **سبد، علاقه‌مندی و مقایسه** | `localStorage` + کوکی `jaam_session` | موتور JS واکنش‌گرا + REST API اختصاصی `/wp-json/jaamstore/v1/state` |
| **ثبت و پیگیری سفارش** | ثبت درخواست بدون پرداخت آنلاین با کد `JM...` | ثبت سفارش واقعی در ووکامرس (وضعیت «در انتظار تماس و تأیید» با کد `JM...` + امکان سوییچ به درگاه بانکی) |

---

## ۳. ساختار پوشه‌بندی مستندات پلن اجرایی

تمامی جزئیات فنی در **۹ پوشه فازبندی‌شده و ۲۷ سند فازی** (به‌علاوه نمایه `README` پوشه فاز صفر و همین نقشه راه) به شرح زیر سازمان‌دهی شده‌اند. پوشه فاز صفر **مرجع قراردادها**ست: در صورت تعارض بین سند یک فاز و اسناد فاز صفر، اسناد فاز صفر برنده‌اند.

### پوشه `00-discovery-and-architecture/` — فاز ۰: شناخت رفرنس، معماری و قراردادها
0. [`README.md`](./00-discovery-and-architecture/README.md): **نمایه فاز صفر** — هدف، چک‌لیست خروجی‌ها، معیار خروج (Definition of Done) و قرارداد نام‌گذاری وضعیت‌ها. نقطه شروع مطالعه.
1. [`01-reference-audit-and-assets.md`](./00-discovery-and-architecture/01-reference-audit-and-assets.md): ممیزی دقیق رفرنس با شمارش واقعی — موجودی ۲۳ تصویر `public/store` و ۱۰ تصویر `public/images` با کاربرد و مقصد، فهرست داده‌های نمونه‌ای که وارد قالب نمی‌شوند (۷۵۲ محصول و…)، جدول ۸ فایل CSS با خطوط و حذف‌های دمویی، نقشه ۱۵ کامپوننت و سرنوشت ۷ مسیر API رفرنس.
2. [`02-wordpress-dynamic-architecture.md`](./00-discovery-and-architecture/02-wordpress-dynamic-architecture.md): معماری لایه‌ای و جریان ایندکس، چهار اصل با سنجه پذیرش، نقشه ماژول‌ها با فاز مالک و وضعیت، درخت هدف نهایی + snapshot ساخته‌شده فازهای ۱ تا ۳، قرارداد Bootstrap و بودجه‌های کیفی فاز ۸.
3. [`03-routing-permalinks-and-system-pages.md`](./00-discovery-and-architecture/03-routing-permalinks-and-system-pages.md): جدول مسیرها با مکانیزم وردپرس، قالب نهایی، فاز قالب و وضعیت فعلی؛ ۸ نامک مستعار فارسی/انگلیسی؛ رجیستری ۱۴ برگه سیستمی و قواعد ساخت تک‌کلیکی.
4. [`04-data-model-and-contracts.md`](./00-discovery-and-architecture/04-data-model-and-contracts.md): **مرجع واحد نام‌ها** — آپشن `jaamstore_options` و ۷ تب آن، رجیستری ۳۵ متای `_jaam_*`، DTO محصول (۳۶ فیلد)، قرارداد کوئری فروشگاه و معنای فست‌ها، اکشن‌های AJAX و نانس‌ها، قرارداد مقدار تصویر و قراردادهای REST برنامه‌ریزی‌شده.
5. [`05-decision-log-and-traceability.md`](./00-discovery-and-architecture/05-decision-log-and-traceability.md): لاگ تصمیم‌ها (ADR-01 تا ADR-13) با دلیل و پیامد، ماتریس ردیابی قابلیت رفرنس ← پیاده‌سازی ← فاز ← روش تأیید، و فهرست ریسک‌ها و پرسش‌های باز.

### پوشه `01-phase-1-foundation-and-design-system/` — فاز ۱: هسته قالب، حالت کلاسیک و سیستم طراحی
1. [`01-theme-scaffold-and-classic-mode.md`](./01-phase-1-foundation-and-design-system/01-theme-scaffold-and-classic-mode.md): راه‌اندازی هسته قالب، غیرفعال‌سازی سراسری گوتنبرگ و بهینه‌سازی ویرایشگر کلاسیک TinyMCE با فونت وزیرمتن.
2. [`02-typography-tokens-and-css-pipeline.md`](./01-phase-1-foundation-and-design-system/02-typography-tokens-and-css-pipeline.md): فونت وزیرمتن، متغیرهای `:root`، انتقال ۶ فایل CSS اصلی رفرنس و استقرار تصاویر گرافیکی UI.
3. [`03-svg-icons-and-ui-primitives.md`](./01-phase-1-foundation-and-design-system/03-svg-icons-and-ui-primitives.md): رجیستری آیکون‌های Lucide در PHP/JS و کامپوننت‌های پایه (`Crumbs`, `PageHead`, `SectionTitle`, `Empty`, `Modal`, `Toast`, `Money`).

### پوشه `02-phase-2-classic-admin-dashboard-and-metaboxes/` — فاز ۲: داشبورد ادمین حرفه‌ای کلاسیک و متاباکس‌ها
1. [`01-classic-theme-options-panel.md`](./02-phase-2-classic-admin-dashboard-and-metaboxes/01-classic-theme-options-panel.md): معماری و جزئیات ۷ تب «پنل تنظیمات کلاسیک جم استور» (عمومی، تماس، مگامنو ساز، صفحه اصلی ساز، فروشگاه و نگاشت ویژگی‌ها، سفارش‌ها، ابزارها).
2. [`02-product-and-category-classic-metaboxes.md`](./02-phase-2-classic-admin-dashboard-and-metaboxes/02-product-and-category-classic-metaboxes.md): متاباکس‌های کلاسیک صفحه ویرایش محصول و صفحه افزودن/ویرایش دسته‌بندی ووکامرس (گالری آرت‌ورک استودیویی، استایل گوی، رنگ‌بندی، حالت استعلامی و مشخصات فنی).
3. [`03-magazine-and-service-pages-metaboxes.md`](./02-phase-2-classic-admin-dashboard-and-metaboxes/03-magazine-and-service-pages-metaboxes.md): متاباکس‌های کلاسیک نوشته‌های مجله جم و تکرارگرهای (Repeater) کلاسیک برگه‌های خدماتی (`FAQ`, `Terms`, `Licenses`, `Contact`).

### پوشه `03-phase-3-dynamic-catalog-and-search-engine/` — فاز ۳: اتصال پویا به ووکامرس و موتور جستجوی فارسی
1. [`01-woocommerce-dynamic-binding.md`](./03-phase-3-dynamic-catalog-and-search-engine/01-woocommerce-dynamic-binding.md): اتصال خودکار قالب به هر محصول، دسته‌بندی و ویژگی‌ای که شما در ووکامرس بسازید + نگاشت هوشمند برند، حافظه، رم، رنگ و گروه‌های مشخصات فنی.
2. [`02-persian-latin-search-and-query-engine.md`](./03-phase-3-dynamic-catalog-and-search-engine/02-persian-latin-search-and-query-engine.md): موتور نرمال‌ساز دوطرفه فارسی/انگلیسی (`normalizeSearch`)، خلاصه‌ساز هوشمند عنوان (`shortName`) و ایندکس خودکار هنگام ذخیره محصول توسط ادمین.

### پوشه `04-phase-4-shell-header-and-megamenu/` — فاز ۴: پوسته سراسری، هدر، جستجوی زنده و مگامنو
1. [`01-header-and-live-ajax-search.md`](./04-phase-4-shell-header-and-megamenu/01-header-and-live-ajax-search.md): هدر دسکتاپ/موبایل، لوگو، شمارنده‌ها و جستجوی زنده AJAX متصل به محصولات و دسته‌های واقعی سایت با میانبر `/`.
2. [`02-desktop-megamenu-system.md`](./04-phase-4-shell-header-and-megamenu/02-desktop-megamenu-system.md): مگامنوی ۵ بخشی دسکتاپ متصل به «مگامنو ساز کلاسیک» با تایمرهای دقیق موس، ناوبری کیبورد، کارت پرومو و تشخیص خودکار دسته‌های بدون محصول.
3. [`03-mobile-navigation-and-footer.md`](./04-phase-4-shell-header-and-megamenu/03-mobile-navigation-and-footer.md): دراور موبایل، نوار ۵ دکمه‌ای پایین موبایل و فوتر ۴ ستونه متصل به پنل تنظیمات و فهرست‌های کلاسیک وردپرس.

### پوشه `05-phase-5-storefront-shop-and-product-templates/` — فاز ۵: صفحه اصلی، فروشگاه، فیلترها و تک‌محصول
1. [`01-dynamic-homepage-sections.md`](./05-phase-5-storefront-shop-and-product-templates/01-dynamic-homepage-sections.md): پیاده‌سازی ۸ بخش صفحه اصلی کاملاً متصل به «صفحه اصلی ساز کلاسیک» و کوئری‌های زنده محصولات/مقالات شما.
2. [`02-product-card-and-horizontal-rails.md`](./05-phase-5-storefront-shop-and-product-templates/02-product-card-and-horizontal-rails.md): کارت محصول استاندارد، دکمه‌های علاقه‌مندی/مقایسه/خرید یا استعلام، Swatch رنگ‌ها و اسلایدر افقی `ProductRail`.
3. [`03-shop-archive-categories-and-filters.md`](./05-phase-5-storefront-shop-and-product-templates/03-shop-archive-categories-and-filters.md): صفحه همه دسته‌بندی‌ها (`/categories`)، آرشیو فروشگاه و دسته‌ها، فیلترهای پویای سایدبار/موبایل، ۴ حالت مرتب‌سازی و نمای شبکه‌ای/فهرستی.
4. [`04-single-product-and-daily-price.md`](./05-phase-5-storefront-shop-and-product-templates/04-single-product-and-daily-price.md): صفحه تک‌محصول ۳ ستونه (زوم تصویر، گالری، ۶ ویژگی اصلی، باکس خرید، مشخصات آکاردئونی و محصولات مشابه) + جدول لیست قیمت روز (`/daily-price`).

### پوشه `06-phase-6-interactive-state-compare-and-orders/` — فاز ۶: وضعیت تعاملی، مقایسه پیشرفته و چرخه سفارش
1. [`01-client-store-and-rest-endpoints.md`](./06-phase-6-interactive-state-compare-and-orders/01-client-store-and-rest-endpoints.md): معماری Store سمت کلاینت، نشست `jaam_session`، مسیرهای REST API و سیستم Toast.
2. [`02-advanced-compare-and-floating-tray.md`](./06-phase-6-interactive-state-compare-and-orders/02-advanced-compare-and-floating-tray.md): نوار شناور `CompareTray` و تخته مقایسه ۴ ستونه (`/compare`) روی ویژگی‌های واقعی محصولات شما با سوییچ «فقط تفاوت‌ها» و مودال `ComparePicker`.
3. [`03-wishlist-cart-checkout-and-order-admin.md`](./06-phase-6-interactive-state-compare-and-orders/03-wishlist-cart-checkout-and-order-admin.md): علاقه‌مندی‌ها، حساب کاربری، سبد خرید، ثبت سفارش دوحالته (درخواست کد `JM...` یا پرداخت آنلاین ووکامرس)، پیگیری سفارش (`/tracing`) و مدیریت کلاسیک سفارش در پیشخوان.

### پوشه `07-phase-7-magazine-and-service-templates/` — فاز ۷: مجله جم و برگه‌های خدمات مشتریان
1. [`01-jaam-magazine-classic-templates.md`](./07-phase-7-magazine-and-service-templates/01-jaam-magazine-classic-templates.md): مجله جم (`/blog`) با فیلتر موضوعی و جستجوی آنی + صفحه تک‌مقاله سازگار با ادیتور کلاسیک (کنترل سایز فونت ۱۵–۲۲، فهرست مطالب خودکار `TOC` از تگ‌های `H2/H3` و زمان مطالعه).
2. [`02-service-pages-and-404.md`](./07-phase-7-magazine-and-service-templates/02-service-pages-and-404.md): صفحات خدمات مشتریان (`/faq`, `/terms`, `/licenses`, `/contact`) متصل به متاباکس‌های کلاسیک + صفحه `404.php`.

### پوشه `08-phase-8-optimization-security-and-qa/` — فاز ۸: سئو، امنیت، کارایی و تضمین کیفیت
1. [`01-seo-schema-and-accessibility.md`](./08-phase-8-optimization-security-and-qa/01-seo-schema-and-accessibility.md): متاتگ‌ها، اسکیماهای JSON-LD پویا و دسترس‌پذیری کامل RTL / WCAG 2.1 AA.
2. [`02-performance-security-and-qa-checklist.md`](./08-phase-8-optimization-security-and-qa/02-performance-security-and-qa-checklist.md): امنیت پنل کلاسیک و فرانت‌اند، بهینه‌سازی سرعت (Core Web Vitals) و چک‌لیست تست نهایی.

---

## ۴. وضعیت و ترتیب اجرایی فازها

| فاز | عنوان | وضعیت |
|---|---|---|
| ۰ | شناخت، معماری و قراردادها (`00-discovery-and-architecture/`) | ✅ تکمیل (اسناد) |
| ۱ | هسته قالب، حذف گوتنبرگ و سیستم طراحی | ✅ ساخته‌شده (PR #2) |
| ۲ | داشبورد کلاسیک ۷ تبی و متاباکس‌ها | ✅ ساخته‌شده (PR #2) |
| ۳ | اتصال پویا به ووکامرس و موتور جستجو | ✅ ساخته‌شده (PR #2) |
| ۴ | پوسته سراسری، هدر، جستجوی زنده و مگامنو | ⏳ برنامه‌ریزی‌شده |
| ۵ | صفحه اصلی، فروشگاه، کارت محصول و تک‌محصول | ⏳ برنامه‌ریزی‌شده |
| ۶ | وضعیت تعاملی، مقایسه، سبد و سفارش | ⏳ برنامه‌ریزی‌شده |
| ۷ | مجله جم و برگه‌های خدماتی | ⏳ برنامه‌ریزی‌شده |
| ۸ | سئو، امنیت، کارایی و تضمین کیفیت | ⏳ برنامه‌ریزی‌شده |

```text
[فاز ۰: شناخت رفرنس + معماری + قراردادهای داده/مسیر + لاگ تصمیم‌ها]
                                       │
                                       ▼
[فاز ۱: هسته قالب + حذف کامل گوتنبرگ + فونت وزیرمتن + ۶ ماژول CSS + کپی گرافیک‌های UI]
                                       │
                                       ▼
[فاز ۲: داشبورد ادمین کلاسیک ۷ تبی جم استور + متاباکس‌های کلاسیک محصول، دسته، مقاله و برگه‌ها]
                                       │
                                       ▼
[فاز ۳: لایه اتصال پویا به ووکامرس (محصولات/دسته‌ها/ویژگی‌های شما) + موتور جستجوی فارسی/لاتین]
                                       │
                                       ▼
[فاز ۴: پوسته سراسری + هدر + جستجوی زنده AJAX + مگامنوی متصل به پنل کلاسیک + فوتر]
                                       │
                        ┌──────────────┴──────────────┐
                        ▼                             ▼
[فاز ۵: صفحه اصلی پویا، فروشگاه،             [فاز ۶: Store سراسری، مقایسه ۴تایی،
 فیلترها، تک‌محصول و لیست قیمت روز]           علاقه‌مندی، سبد خرید، سفارش و پیگیری]
                        └──────────────┬──────────────┘
                                       ▼
[فاز ۷: مجله جم (سازگار با ویرایشگر کلاسیک و TOC خودکار) + برگه‌های خدماتی و 404]
                                       │
                                       ▼
[فاز ۸: سئو و اسکیما، ممیزی امنیتی، بهینه‌سازی سرعت و تست تطابق ۱۰۰٪ با رفرنس]
```
