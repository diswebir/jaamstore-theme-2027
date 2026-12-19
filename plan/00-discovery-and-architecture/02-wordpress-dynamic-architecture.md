# سند ۰۲ — معماری پویای قالب وردپرس جم استور

- آخرین به‌روزرسانی: ۱۵ دسامبر ۲۰۲۶
- نقش سند: مرجع لایه‌ها، ماژول‌ها و مرز وابستگی. قراردادهای داده‌ای (نام‌ها و املاها) در سند ۰۴ است و این سند به آن ارجاع می‌دهد، تکرارش نمی‌کند.

---

## ۱. استک هدف و سازگاری

| لایه | انتخاب | قید سازگاری |
|---|---|---|
| CMS | WordPress 7.2 | قالب کلاسیک؛ بدون اتکا به Block Editor در هیچ صفحه‌ای |
| زبان بک‌اند | PHP 8.4 | تایپ‌های مدرن PHP (مثلاً `mixed`/`never` در صورت نیاز)؛ بدون فریم‌ورک خارجی |
| فروشگاه | WooCommerce | فقط روی APIهای استاندارد و پایدار ووکامرس (`WC_Product`, `WP_Query`, متاها)؛ بدون وابستگی به نامک/شناسه ثابت |
| فرانت‌اند | PHP SSR + Vanilla JS (ES6) | مارکاپ سروری؛ JS فقط برای تعامل (مودال/توست/اسلایدر/فیلتر زنده) — بدون بیلد استپ و بدون فریم‌ورک |
| استایل | CSS معنایی انتقالی از رفرنس | بدون Tailwind در مارکاپ؛ توکن‌های `:root` عین رفرنس |
| فونت/آیکون | وزیرمتن لوکال (wOFF2) / رجیستری SVG لوکاسی | بدون CDN خارجی در فرانت و ادمین (ADR-04، ADR-05) |

## ۲. چهار اصل معماری (با سنجه پذیرش)

### اصل ۱ — ادمین ۱۰۰٪ کلاسیک (Zero Gutenberg)
- Block Editor برای همه پست‌تایپ‌ها، محصولات ووکامرس و ابزارک‌ها خاموش؛ استایل‌های بلوکی از فرانت‌اند `dequeue` می‌شوند (`ClassicMode`).
- تنظیمات قالب، متاباکس‌های محصول/دسته/مقاله/برگه و ویرایشگر TinyMCE راست‌چین وزیرمتن‌دار، تنها رابط مدیریت‌اند.
- **سنجه:** در نصب تازه، هیچ صفحه پیشخوان از ویرایشگر بلوکی استفاده نمی‌کند و هیچ CSS بلوکی در فرانت لود نمی‌شود (تست دستی + بررسی Enqueue؛ چک‌لیست فاز ۸).

### اصل ۲ — اتصال پویا، بدون داده نمونه و بدون هاردکد
- منبع حقیقت محتوا: محصولات/دسته‌ها/ویژگی‌های ووکامرس، نوشته‌ها و برگه‌های وردپرس، و آپشن تنظیمات قالب.
- قالب هیچ شناسه محصول، نامک دسته، عنوان یا قیمت خاصی را فرض نمی‌گیرد؛ استثنای مجاز فقط «کلیدواژه‌های جستجوی خاص» (مثلاً «ساعت») است که روی درخت واقعی دسته‌ها تطبیق داده می‌شوند (سند ۰۴).
- **سنجه:** با دیتابیس خالی (بدون محصول/مقاله) سایت بدون خطای PHP بالا می‌آید و هر بخش یا پیش‌فرض پنل یا وضعیت خالی دارد (اصل ۳).

### اصل ۳ — نزول graceful هنگام خالی‌بودن داده
- هر بخش فرانت‌اند سه مسیر دارد: داده واقعی ← مقدار پیش‌فرض قابل ویرایش در پنل ← `.empty-state` استاندارد.
- نبود ووکامرس، نبود تصویر، نبود برگه سیستمی و نبود نتیجه جستجو نباید خطای مهلک یا لینک شکسته بسازند (نمونه: هشدار ادمین نبود ووکامرس در `Bootstrap`؛ قالب fallback دسته در `ProductAdapter`).
- **سنجه:** سناریوهای «سایت خالی»، «دسته بدون محصول»، «محصول بدون تصویر/قیمت» در چک‌لیست تست فاز ۵ صراحتاً پوشش داده می‌شوند.

### اصل ۴ — SSR سبک، بدون فریم‌ورک فرانت‌اند
- مارکاپ اولیه از PHP رندر می‌شود (سئو و LCP)؛ تعامل‌ها با ماژول‌های Vanilla JS افزوده می‌شوند.
- **سنجه:** فرانت‌اند به هیچ باندل JS، CDN یا فونت خارجی وابسته نیست؛ تنها JSهای فازهای ۱–۳ `ui.js` و `admin-panel.js` هستند و ماژول‌های تعاملی در فازهای ۴–۷ به همین خانواده اضافه می‌شوند (فهرست در درخت هدف).

## ۳. لایه‌بندی و جریان داده

```mermaid
flowchart TB
    subgraph Presentation["Presentation — قالب‌ها و template-parts (فازهای ۴ تا ۷)"]
        TPL["header/footer<br/>home · shop · product · magazine · service"]
        UI["template-parts/ui<br/>crumbs · money · empty-state · modal · toast"]
    end
    subgraph Application["Application — سرویس‌های راه‌اندازی (Bootstrap)"]
        BS["Bootstrap<br/>Setup · Permalinks · Enqueue"]
        ADM["Admin services (فقط is_admin)<br/>ThemeOptions · MetaBoxes · AJAX"]
        API["REST API (فاز ۴/۶)<br/>catalog · state · orders"]
    end
    subgraph Domain["Domain — منطق دامنه قالب"]
        CAT["Catalog<br/>Normalizer · AttributeMapper<br/>ProductAdapter · CollectionQuery"]
        NAV["Navigation (فاز ۴)<br/>MegaMenuResolver"]
        MAG["Magazine<br/>ContentParser"]
    end
    subgraph Data["Data — وردپرس و ووکامرس"]
        DB[("WP/Woo جداول<br/>posts · terms · postmeta")]
        OPT[("Option: jaamstore_options<br/>7 بخش — سند ۰۴")]
        IDX[("ایندکس مشتق روی محصول<br/>متاهای _jaam_* — سند ۰۴")]
    end
    TPL --> UI
    TPL --> BS
    TPL --> CAT
    TPL --> NAV
    TPL --> MAG
    ADM --> OPT
    ADM --> CAT
    CAT --> DB
    CAT --> IDX
    MAG --> DB
    API --> CAT
    BS --> OPT
```

خوانش نمودار:
- **Presentation هیچ منطق دامنه‌ای ندارد**؛ فقط DTO/آپشن را رندر می‌کند. (استثنای موقت فعلی: `header/footer/front-page`های فاز ۱ مینیمال‌اند.)
- **Domain قالب** روی API استاندارد وردپرس/ووکامرس سوار است و هیچ جدول سفارشی ندارد (ADR-07).
- **ایندکس جستجو مشتق است** و روی همان محصول ذخیره می‌شود؛ با هر ذخیره محصول در پیشخوان به‌روز می‌شود:

```mermaid
sequenceDiagram
    participant Admin as پیشخوان کلاسیک
    participant Meta as ProductMetaBox
    participant Adapter as ProductAdapter
    participant DB as دیتابیس ووکامرس
    participant Front as فرانت فروشگاه
    Admin->>Meta: ذخیره محصول (قیمت/ویژگی/رنگ/تصویر)
    Meta->>DB: متاهای دلالتی _jaam_* (نام کوتاه، رنگ، گارانتی…)
    Admin->>Adapter: save_post_product / woocommerce_*_product
    Adapter->>Adapter: ساخت DTO + نگاشت ویژگی‌ها (AttributeMapper)
    Adapter->>DB: متاهای ایندکس _jaam_brand/storage/ram/price/search_index…
    Front->>Adapter: CollectionQuery (دسته + جستجو + فیلتر)
    Adapter-->>Front: DTOهای صفحه + فست‌های پویا
```

## ۴. نقشه ماژول‌ها — مالکیت فازی و وضعیت

وضعیت‌ها طبق قرارداد نمایه فاز صفر (ساخته‌شده / قالب موقت / برنامه‌ریزی‌شده). «مرجع قرارداد» یعنی جزئیات نام‌ها در سند ۰۴.

| ماژول | مسئولیت یک‌خطی | فاز مالک | وضعیت |
|---|---|---|---|
| `Bootstrap.php` | ثبت Autoloader، بارگذاری Helpers، ثبت سرویس‌ها (فرانت همیشه؛ ادمین فقط `is_admin`) | ۱ | ساخته‌شده |
| `Helpers.php` | توابع عمومی `jaam_*` (آپشن، URL صفحه، آیکون، تصویر، پول) | ۱ | ساخته‌شده |
| `Setup/ThemeSetup.php` | `title-tag`، پشتیبانی ووکامرس/گالری، منوها، سایز تصویر، سایدبار | ۱ | ساخته‌شده |
| `Setup/ClassicMode.php` | خاموشی کامل گوتنبرگ + TinyMCE کلاسیک + dequeue بلوک‌ها | ۱ | ساخته‌شده |
| `Setup/Enqueue.php` | زنجیره CSS/JS فرانت و ادمین، preload فونت | ۱ | ساخته‌شده |
| `Setup/Permalinks.php` | مسیرها، نامک فارسی/مستعار، برگه‌های سیستمی (سند ۰۳) | ۱ | ساخته‌شده |
| `UI/Icons.php` | رجیستری ۹۵ آیکون SVG + نشان برند/اپل + `all_choices()` | ۱ | ساخته‌شده |
| `template-parts/ui/*` | ‏۷ کامپوننت پایه (crumbs با حالت خودکار…toast) | ۱ | ساخته‌شده |
| `assets/js/ui.js` | مودال `<dialog>`، قفل اسکرول شمارنده‌دار + بازگشت فوکوس، توست | ۱ | ساخته‌شده |
| `Admin/ThemeOptions/OptionsSchema.php` | اسکیمای ۷ تب، پیش‌فرض‌ها، sanitize، ایمپورت/اکسپورت JSON | ۲ | ساخته‌شده |
| `Admin/ThemeOptions/OptionsPage.php` | صفحه تنظیمات ۷ تبی، فرم مجزا برای هر تب | ۲ | ساخته‌شده |
| `Admin/ThemeOptions/AjaxHandlers.php` | ذخیره/بازنشانی تب، جستجوی AJAX محصول/دسته/دسته نوشته، ساخت برگه، بازسازی ایندکس، ایمپورت | ۲ | ساخته‌شده |
| `Admin/ThemeOptions/StudioPresets.php` | کاتالوگ ۲۳+۱۰ دارایی و اعتبارسنجی مقدار تصویر | ۲ | ساخته‌شده |
| `Admin/MetaBoxes/FieldRenderer.php` | رندررهای مشترک کلاسیک، تکرارگرهای مرتب‌شونده (درگ + دکمه جابه‌جایی) و ویجت‌های تصویر/آیکون/AJAX | ۲ | ساخته‌شده |
| `Admin/MetaBoxes/ProductMetaBox.php` | تنظیمات نمایشی و مشخصات محصول | ۲ | ساخته‌شده |
| `Admin/MetaBoxes/CategoryTermMeta.php` | فیلدهای نمایشی دسته‌بندی محصول | ۲ | ساخته‌شده |
| `Admin/MetaBoxes/ArticleMetaBox.php` | تنظیمات مقاله مجله | ۲ | ساخته‌شده |
| `Admin/MetaBoxes/ServicePagesMetaBox.php` | متاباکس‌های FAQ/قوانین/مجوزها/تماس | ۲ | ساخته‌شده |
| `assets/js/admin-panel.js` + `admin-panel.css` | تب‌ها، درگ‌واندراپ، مدیا، پالت، ذخیره AJAX | ۲ | ساخته‌شده |
| `Catalog/Normalizer.php` | نرمال‌ساز جستجو، نام کوتاه، ظرفیت، خلاصه مشخصات، پول | ۳ | ساخته‌شده |
| `Catalog/AttributeMapper.php` | نگاشت ویژگی‌ها، برند/ظرفیت/رم/رنگ، گروه‌های مشخصات | ۳ | ساخته‌شده |
| `Catalog/ProductAdapter.php` | DTO محصول + ایندکس خودکار هنگام ذخیره | ۳ | ساخته‌شده |
| `Catalog/CollectionQuery.php` | کوئری فروشگاه، فست‌ها، ۴ مرتب‌سازی (قرارداد: سند ۰۴) | ۳ | ساخته‌شده |
| `Magazine/ContentParser.php` | استخراج TOC و زمان مطالعه از متن کلاسیک | ۲ (منطق) / ۷ (رندر) | منطق ساخته‌شده؛ رندر در فاز ۷ |
| `header.php` / `footer.php` / `front-page.php` | پوسته و صفحه اصلی کامل | ۴ و ۵ | **قالب موقت** (حداقل فاز ۱) |
| `home.php` / `archive.php` / `single.php` (کامل) | مجله و صفحه مقاله | ۷ | `single.php` موقت؛ بقیه برنامه‌ریزی‌شده |
| `Navigation/MegaMenuResolver.php` | ساختار مگامنو/دراور از تنظیمات + دسته‌های واقعی | ۴ | برنامه‌ریزی‌شده |
| `template-parts/navigation/*` | برند، جستجو، مگامنو، دراور، نوار موبایل، Tray | ۴ (Tray: ۶) | برنامه‌ریزی‌شده |
| `template-parts/home/*` | بخش‌های صفحه اصلی | ۵ | برنامه‌ریزی‌شده |
| `template-parts/catalog/*` | کارت محصول، ریل، فیلتر، تولبار، جدول قیمت | ۵ | برنامه‌ریزی‌شده |
| `template-parts/magazine/*` | کارت مقاله | ۷ | برنامه‌ریزی‌شده |
| `woocommerce/archive-product.php` / `single-product.php` | فروشگاه و تک‌محصول با مارکاپ رفرنس | ۵ | برنامه‌ریزی‌شده (فعلاً پیش‌فرض ووکامرس) |
| `page-templates/*` (۱۲ قالب) | برگه‌های اختصاصی مسیرها (سند ۰۳) | ۵ تا ۷ | برنامه‌ریزی‌شده (فعلاً `page.php`) |
| `Api/RestController.php` + `CatalogEndpoint.php` | جستجوی زنده هدر و انتخابگر مقایسه | ۴ | برنامه‌ریزی‌شده |
| `Api/StateEndpoint.php` + `OrdersEndpoint.php` | سبد/علاقه/مقایسه و سفارش/پیگیری | ۶ | برنامه‌ریزی‌شده |
| `Admin/MetaBoxes/OrderAdminColumns.php` | ستون/متاباکس کد پیگیری `JM…` در سفارش‌ها | ۶ | برنامه‌ریزی‌شده |
| `assets/js/main.js, navigation.js, sliders.js, catalog.js, compare.js, store.js, orders.js, content.js` | تعامل‌های فرانت‌اند به تفکیک بخش | ۴ تا ۷ | برنامه‌ریزی‌شده |
| `tests/Unit/*` | تست‌های واحد خالص (بدون وردپرس) | ۱ تا ۳ (نوشته‌شده) | ساخته‌شده (اجرا با نگهدارنده) |
| `tests/Integration/*` | تست یکپارچه روی دیتابیس واقعی | ۵/۶ | برنامه‌ریزی‌شده (README راهنما موجود) |
| `docs/PHASES-1-3.md` | گزارش وضعیت فازهای ۱ تا ۳ داخل قالب | ۱ تا ۳ | ساخته‌شده |

قاعده ابدیت: هیچ ماژولی بدون فاز مالک وارد درخت نمی‌شود؛ ماژول جدید = اول ردیف این جدول (+ در صورت نیاز ADR در سند ۰۵)، بعد کد.

## ۵. قرارداد راه‌اندازی (Bootstrap) — همان‌طور که ساخته شده

1. `functions.php` فقط `Bootstrap::init()` را صدا می‌زند.
2. Autoloader‏ PSR-4: فضای نام `JaamStore\` ← پوشه `inc/` (بدون Composer).
3. همیشه (فرانت و ادمین): `Helpers`، سپس `ThemeSetup`، `ClassicMode`، `Enqueue`، `Permalinks`.
4. فقط در `is_admin()`: هوک‌های ایندکس `ProductAdapter`، پنل تنظیمات و همه متاباکس‌ها و AJAXها؛ در غیر این صورت هیچ کد ادمینی در فرانت ثبت نمی‌شود.
5. نبود ووکامرس خطای مهلک نیست: فقط یک اعلان هشدار پیشخوان برای مدیر نمایش داده می‌شود و بقیه قالب (مجله، برگه‌ها، پنل) کار می‌کند.

## ۶. مدل امنیتی (خلاصه — جزئیات در سند ۰۴)

- هر فرم/اکشن AJAX: نانس اختصاصی + بررسی قابلیت (`manage_options` برای تنظیمات، `edit_post` برای متاباکس‌ها، قابلیت مدیریت دسته برای ترم‌ها).
- ذخیره متاباکس‌ها بدون نانس معتبر، در Autosave یا Revision انجام نمی‌شود.
- HTML «قابل اعتماد» (نمادهای مجوز، iframe نقشه) فقط برای `manage_options` و با allowlist محدود `wp_kses` ذخیره می‌شود (ADR-11).
- لینک‌ها و مقادیر تصویر با allowlist (`store:`/`fallback:`/رسانه/URL) اعتبارسنجی می‌شوند؛ مسیر‌یابی فایل خام (`../`) رد می‌شود.
- فاز ۸ این مدل را با چک‌لیست امنیتی کامل راستی‌آزمایی می‌کند؛ تا آن زمان هیچ اکشن AJAX بدون نانس مجاز نیست.

## ۷. بودجه‌های کیفی (هدف‌های قابل سنجش فاز ۸)

این‌ها **هدف‌اند، نه ادعای وضعیت فعلی**؛ سنجه و روش اندازه‌گیری در سند فاز ۸ تثبیت می‌شود:

| حوزه | هدف | وضعیت ساختاری فعلی |
|---|---|---|
| فونت | فقط wOFF2 لوکال + preload وزن اصلی؛ CLS نزدیک صفر | برقرار (فاز ۱) |
| CSS فرانت | فقط فایل‌های معنایی منتقل‌شده؛ بدون CSS بلوکی/ووکامرس‌بلاک | برقرار (فاز ۱)؛ بهینه‌سازی نهایی فاز ۸ |
| JS فرانت | Vanilla، بدون باندلر/فریم‌ورک | برقرار (`ui.js`)؛ ماژول‌ها در فازهای ۴–۷ اضافه می‌شوند |
| دسترس‌پذیری | RTL کامل، `aria-current` در crumbs، فوکوس مودال، کنتراست مطابق رفرنس | پایه در UIها برقرار؛ ممیزی WCAG در فاز ۸ |
| سئو | SSR + اسکیمای JSON-LD پویا (محصول/مقاله/FAQ) | FAQ/محصول در فازهای ۵/۷؛ اسکیما در فاز ۸ |

## ۸. درخت هدف نهایی قالب

درخت زیر مقصد نهایی است؛ فاز مالک هر فایل داخل توضیحات آمده (یا از جدول بخش ۴ خوانده می‌شود). فایل‌هایی که در snapshot بخش ۹ نیستند هنوز ساخته نشده‌اند.

```text
wp-content/themes/jaamstore/
├── style.css                               # هدر معرفی قالب (۱)
├── rtl.css                                 # راست‌به‌چپ هسته وردپرس (۱)
├── screenshot.png                          # پیش‌نمایش قالب (۱)
├── functions.php                           # نقطه ورود؛ فراخوانی Bootstrap (۱)
├── index.php                               # قالب پشتیبان (۱)
├── front-page.php                          # صفحه اصلی کامل (۵؛ نسخه موقت فعلی: ۱)
├── header.php                              # هدر کامل + مگامنو + دراور + جستجوی زنده (۴؛ موقت: ۱)
├── footer.php                              # فوتر کامل + CompareTray + Toast (۴/۶؛ موقت: ۱)
├── home.php                                # آرشیو مجله جم (۷)
├── archive.php                             # آرشیو دسته/موضوع مجله (۷)
├── search.php                              # نتایج جستجوی وردپرس (۱)
├── single.php                              # صفحه مقاله کامل + TOC + سایز فونت (۷؛ موقت: ۱)
├── page.php                                # برگه عمومی (۱)
├── 404.php                                 # صفحه ۴۰۴ اختصاصی (۱؛ تکمیل در ۷)
│
├── page-templates/                         # قالب برگه (۵ تا ۷)
│   ├── template-categories.php             # همه دسته‌بندی‌ها (/categories) (۵)
│   ├── template-daily-price.php            # لیست قیمت روز (۵)
│   ├── template-compare.php                # مقایسه (۶)
│   ├── template-wishlist.php               # علاقه‌مندی‌ها (۶)
│   ├── template-cart.php                   # سبد خرید (۶)
│   ├── template-checkout.php               # ثبت سفارش (۶)
│   ├── template-tracing.php                # پیگیری سفارش (۶)
│   ├── template-account.php                # حساب کاربری (۶)
│   ├── template-faq.php                    # سوالات متداول (۷)
│   ├── template-terms.php                  # قوانین و مقررات (۷)
│   ├── template-licenses.php               # مجوزها (۷)
│   └── template-contact.php                # ارتباط با ما (۷)
│
├── woocommerce/                            # قالب‌های ووکامرس (۵)
│   ├── archive-product.php                 # فروشگاه و دسته/برند
│   └── single-product.php                  # تک‌محصول
│
├── template-parts/
│   ├── ui/                                 # پایه (۱) — ساخته‌شده
│   ├── navigation/                         # ۴ (Tray در ۶)
│   ├── home/                               # ۵
│   ├── catalog/                            # ۵
│   └── magazine/                           # ۷
│
├── inc/                                    # Namespace: JaamStore\
│   ├── Bootstrap.php                       # (۱)
│   ├── Helpers.php                         # توابع jaam_* (۱)
│   ├── Setup/                              # (۱) — هر ۴ فایل ساخته‌شده
│   ├── Admin/ThemeOptions/                 # (۲) — هر ۴ فایل ساخته‌شده
│   ├── Admin/MetaBoxes/                    # (۲) ساخته‌شده + OrderAdminColumns (۶)
│   ├── Catalog/                            # (۳) — هر ۴ فایل ساخته‌شده
│   ├── Navigation/MegaMenuResolver.php     # (۴)
│   ├── Api/                                # RestController + CatalogEndpoint (۴)؛ State/Orders (۶)
│   ├── Magazine/ContentParser.php          # منطق (۲) ساخته‌شده؛ مصرف در رندر (۷)
│   └── UI/Icons.php                        # (۱) ساخته‌شده
│
├── tests/                                  # Unit (نوشته‌شده ۱–۳) + Integration (۵/۶)
├── docs/                                   # گزارش‌های وضعیت داخل قالب
│
└── assets/
    ├── fonts/vazirmatn/                    # (۱) ساخته‌شده
    ├── css/                                # ۸ فایل انتقالی + fonts/reset/editor-style/admin-panel (۱/۲)
    ├── js/                                 # ui.js (۱) + admin-panel.js (۲)؛ ماژول‌های تعاملی (۴–۷)
    └── images/                             # store/ (۲۳) + fallbacks/ (۱۰) + favicon (۱)
```

## ۹. Snapshot ساخته‌شده (وضعیت واقعی تا پایان فاز ۳ — PR #2)

```text
jaamstore/
├── 404.php  front-page.php(موقت)  footer.php(موقت)  header.php(موقت)
├── index.php  page.php  search.php  single.php(موقت)
├── functions.php  style.css  rtl.css  screenshot.png
├── inc/
│   ├── Bootstrap.php  Helpers.php
│   ├── Setup/        ThemeSetup · ClassicMode · Enqueue · Permalinks
│   ├── Admin/ThemeOptions/  OptionsPage · OptionsSchema · AjaxHandlers · StudioPresets
│   ├── Admin/MetaBoxes/     FieldRenderer · ProductMetaBox · CategoryTermMeta
│   │                        ArticleMetaBox · ServicePagesMetaBox
│   ├── Catalog/      Normalizer · AttributeMapper · ProductAdapter · CollectionQuery
│   ├── Magazine/     ContentParser
│   └── UI/           Icons
├── template-parts/ui/  crumbs · page-head · section-title · empty-state · money · modal · toast
├── assets/css/   fonts · reset · navigation · storefront · shop · compare · content · orders
│                 globals · editor-style · admin-panel        (۱۱ فایل)
├── assets/js/    ui.js · admin-panel.js
├── assets/fonts/vazirmatn/   ۱۵ woff2 + LICENSE
├── assets/images/store/ (۲۳ webp) · fallbacks/ (۱۰) · favicon.svg
├── tests/        Unit ×۶ + bootstrap + phpunit.xml · Integration/README
└── docs/         PHASES-1-3.md
```

هر PR بعدی باید همین snapshot را برای ماژول‌های خودش به‌روز کند (قانون نگه‌داری نمایه فاز صفر).
