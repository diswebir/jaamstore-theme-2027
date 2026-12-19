# فاز ۸ | سئو، داده‌های ساختاریافته، دسترس‌پذیری، امنیت و کارایی

**هدف نهایی:** سئوی تکنیکال با عنوان/توضیح/Canonical/OpenGraph و تحویل خودکار خروجی به Yoast یا Rank Math؛ پنج گراف JSON-LD (Store، مسیر، محصول، مقاله و سؤالات) در نبود افزونهٔ سئو؛ تاریخ شمسی با `IntlDateFormatter` بومی و فالبک الگوریتمی؛ دسترس‌پذیری WCAG 2.1 AA (skip، حلقه فوکوس، ARIA، `bdi`)؛ امنیت nonce/caps/sanitize و محدودیت نرخ REST سفارش؛ و حذف گوتنبرگ/jQuery/ووکامرس از فرانت‌اند با دارایی‌های ادمین شرطی. معیار اصلی [دو سند پلن](../plan/08-phase-8-optimization-security-and-qa/) است.

کدها نسبت به `wp-content/themes/jaamstore/` هستند: S = `inc/Seo/Seo.php`، L = `inc/Seo/JsonLd.php`، R = `inc/Store/RateLimit.php` و گاردهای `inc/Store/Rest.php`، J = `inc/UI/Jalali.php`، T = `inc/Setup/ThemeSetup.php` + `ClassicMode` + `Enqueue`، P = `inc/Admin/Panel` + `LogoUpload` + `MetaBoxes` + `SchemaClean`، A = `assets/css` و قالب‌ها (قراردادهای a11y). هر سطر یک هدف مستقل، اقدام آزمون و شرط پذیرش دارد. ستون **موارد** جزئیات همان هدف اتمی است؛ ستون آخر برای شاهد محیط واقعی.

## آماده‌سازی

هویت و تماس پنل (نام، لوگو، موبایل، نشانی، شبکه‌های اجتماعی)، یک برگهٔ سؤالات با متاباکس FAQ دو بخشی، و اجرای خودکار:

```sh
php tests/phase8.php                    # Phase 8 PHP: 149 checks … OK.
```

اجرای ترکیبی با بقیهٔ مجموعه‌ها (پیوسته در CI):

```sh
php tests/normalizer.php && php tests/storefront.php
php tests/phase4.php && php tests/phase6.php && php tests/phase7.php && php tests/phase8.php
```

## ۸٫۱ — سئوی تکنیکال و سازگاری با افزونه‌ها

| کد | هدف و جزء | اقدام | پذیرش | شاهد | موارد |
|---|---|---|---|---|---|
| S01 | الگوی عنوان؛ `inc/Setup/ThemeSetup.php` | `document_title_parts` و `document_title_separator` را صدا بزنید | نام سایت از `identity.name` پنل می‌آید؛ جداکننده `\|`؛ خروجی `<title>` به شکل `%s \| جم استور` | | با نام برند عوض‌شده در پنل هم‌زمان عوض می‌شود |
| S02 | متادیسکریپشن؛ `inc/Seo/Seo.php` `description()` | برگهٔ با چکیده، مقاله بدون چکیده و صفحهٔ بدون هر دو | چکیدهٔ دستی مقدم است؛ خالی → ۳۰ واژهٔ نخست محتوا؛ همه خالی → `about` هویت با برش ۳۰ واژه؛ خروجی همیشه با `esc_attr` | | طول ۳۰ واژه با `wp_trim_words(…, '…')` |
| S03 | Canonical؛ `Seo::canonical()` | تک‌برگه، خانه و آرشیوی صفحه‌دار | تک‌برگه = `get_permalink`؛ خانه = `home_url('/')`؛ آرشیو = مسیر بدون query و بدون `page/N` (صفحهٔ اول) | | بدون canonical ناقص روی پیجینیشن |
| S04 | OpenGraph؛ `Seo::og()` + `meta()` | `<head>` را ببینید | `og:locale="fa_IR"`، `og:type` (website/product/article)، `og:site_name` از هویت، `og:title` از `wp_get_document_title`، `og:url` هم‌ارز canonical، `og:image` = تصویر شاخص ← لوگو | | فقط تگ‌های موجود چاپ می‌شوند |
| S05 | تحویل به افزونهٔ سئو؛ `Seo::pluginActive()` | Rank Math (شبیه‌سازی `function rank_math`) و سپس Yoast (`WPSEO_VERSION`) را فعال کنید | `pluginActive()` از false به true می‌رود؛ `meta()` و `JsonLd::render()` از آن لحظه هیچ خروجی نمی‌دهند؛ هیچ تگ تکراری در `<head>` | | تشخیص: `WPSEO_VERSION`/`WPSEO_Options` و `RANK_MATH_VERSION`/`rank_math()` |
| S06 | تاریخ شمسی بومی؛ `inc/UI/Jalali.php` `date()` | `Jalali::date` را روی timestamp ثابت صدا بزنید (با و بدون ext-intl) | با intl: `IntlDateFormatter('fa_IR@calendar=persian','yyyy/MM/dd')`؛ بدون intl: الگوریتم جلالی همان خروجی را می‌دهد؛ هر دو مسیر از timestamp گرگوری می‌خوانند پس `wp-parsidate` دوباره تبدیل نمی‌کند | | `Normalizer::fa` ارقام لاتین احتمالی ICU را هم فارسی می‌کند |

## ۸٫۲ — اسکیماهای JSON-LD (بدون افزونهٔ سئو)

| کد | هدف و جزء | اقدام | پذیرش | شاهد | موارد |
|---|---|---|---|---|---|
| L01 | دروازهٔ خروجی؛ `inc/Seo/JsonLd.php` `render()` | صفحهٔ خانه را با و بدون افزونهٔ سئو چاپ کنید | بدون افزونه: `<script type="application/ld+json">` با `JSON_UNESCAPED_UNICODE\|SLASHES`؛ با افزونه: صفر خروجی | | هر گراف یک تگ جدا |
| L02 | Store/LocalBusiness؛ `JsonLd::store()` | پنل هویت/تماس را با نشانی و شبکه‌ها ببینید | `@type=Store` با نام، URL، لوگو، تلفن (موبایل مقدم)، نشانی، کد پستی و `sameAs` فقط از ردیف‌های دارای آدرس؛ فیلدهای خالی حذف | | ایمیل خالی کلید نمی‌گیرد |
| L03 | BreadcrumbList؛ `JsonLd::breadcrumb()` | مسیر درونی و خانه را بسازید | همان ترتیب `Crumbs`؛ `position` از ۱؛ خانه `item` دارد؛ قلمرو آخر بدون `item`؛ خانه → بدون گراف؛ کمتر از دو قلمرو → null | | با `Breadcrumbs::trail` مشترک است |
| L04 | Product؛ `JsonLd::product()` | صفحهٔ محصول واقعی و محیط بدون ووکامرس | نام/برند/SKU/تصاویر از Rest+WC؛ `offers.price` = تومان×۱۰ با `priceCurrency=IRR`؛ `availability` = InStock/OutOfStack از `inStock`؛ بدون ووکامرس → null بدون Fatal | | قیمت استعلامی هم InStock است (موجود ولی بدون خرید آنلاین) |
| L05 | Article؛ `JsonLd::article()` | مقالهٔ مجله را باز کنید | `headline`، `datePublished/dateModified` ISO-8601 از `post_*_gmt`، `author` از نام نمایشی، `mainEntityOfPage.@id`، `publisher` = هویت سایت؛ غیرمقاله → null | | بدون دست زدن به زمان محلی دیتابیس |
| L06 | FAQPage؛ `JsonLd::faq()` | برگهٔ سؤالات با متاباکس دو بخشی | `mainEntity` از تکرارکننندهٔ کلاسیک؛ سؤال بدون عنوان رد می‌شود؛ پاسخ‌ها با `wp_strip_all_tags`؛ بدون سؤال → null؛ فقط روی قالب `template-faq` | | `graphs()` هم‌زمان BreadcrumbList همان صفحه را می‌دهد |

## ۸٫۳ — دسترس‌پذیری (WCAG 2.1 AA و متن دوزبانه)

| کد | هدف و جزء | اقدام | پذیرش | شاهد | موارد |
|---|---|---|---|---|---|
| A01 | پرش به محتوا؛ `header.php` + `classic.bundle.css` | صفحه را با Tab باز کنید | `<a class="skip" href="#jaam-content">` با `position:fixed` و `:focus` آشکار | | ادمین بار جایگزین ندارد |
| A02 | حلقهٔ فوکوس؛ `globals.css` → `classic.bundle.css` | با کیبورد بین لینک‌ها بچرخید | `:focus-visible{outline:3px solid #b48700;outline-offset:3px}` روی همهٔ تعامل‌ها | | کنتراست طلایی روی سفید ≥ ۳:۱ |
| A03 | ایزولهٔ دوزبانه؛ `specs.php`، `footer.php`، `template-checkout.php`، `template-tracing.php` | مقادیر فنی/شماره‌ها/کد پیگیری را ببینید | `<bdi>` روی مقادیر مشخصات و فوتر؛ کد پیگیری `<bdi dir="ltr">`؛ ورودی‌های کد/تلفن `dir="ltr"` | | اعداد `۰۹۱۳…` و `JM…` در متن RTL جا نمی‌شکنند |
| A04 | نقش‌های ARIA؛ قالب‌ها + `compare.js` + `search-bar.php` | سوییچ مقایسه، جستجو و بارگذاری‌ها | `role="switch"` روی فیلتر تفاوت، `role="status"` برای حالت‌های بارگذاری/نتیجه، `aria-pressed` روی تب‌های دوتایی، `combobox`+`aria-controls` روی جستجو، `aria-controls="mega-menu"`+`aria-expanded` روی نوار | | مگامنو/جستجو در فاز ۴ رفتاری هم تست شده |
| A05 | دیالوگ‌ها؛ `template-parts/ui/dialog.php` | دراور و مودال را با Escape ببندید | `<dialog>` واقعی با `showModal`، `aria-label` عنوان، دکمهٔ `data-close`؛ FocusTrap در `ui.js` | | `Escape` ذاتی دیالوگ |

## ۸٫۴ — امنیت پنل کلاسیک و فرانت‌اند

| کد | هدف و جزء | اقدام | پذیرش | شاهد | موارد |
|---|---|---|---|---|---|
| X01 | Nonce پنل؛ `Panel::request`، `LogoUpload` | درخواست AJAX با nonce خوب/بد | `check_ajax_referer('jaam_panel','nonce')` قبل از هر کار؛ nonce بد → خطا بدون هیچ نوشتنی | | `Preview` هم `jaam_preview` را verify می‌کند |
| X02 | سطح دسترسی؛ `Panel`، `MetaBoxes` | ذخیره با نقش بیننده و ویرایشگر | پنل: `manage_options` (و `publish_pages` برای ساخت برگه)؛ متاباکس: `edit_post`/`edit_term`؛ نقش بیننده → `403` | | آپلود لوگو `upload_files` هم می‌خواهد |
| X03 | پاک‌سازی ورودی؛ `SchemaClean` + `Settings::prepare` | ذخیرهٔ رنگ/ایمیل/متن/URL | `sanitize_hex_color`، `sanitize_email`، `sanitize_textarea_field`، `sanitize_text_field`، `esc_url_raw` روی همهٔ انواع فیلد | | `op`/`tab` با `sanitize_key` |
| X04 | نشست؛ `inc/Store/Session.php` | کوکی `jaam_session` را در Network ببینید | `HttpOnly=true`، `SameSite=Lax`، `secure` وقتی SSL، مسیر `/` | | کلاینت با `document.cookie` به کلید نمی‌رسد |
| X05 | محدودیت نرخ سفارش؛ `inc/Store/RateLimit.php` در `Rest` | `POST /orders` شش بار در پنجره | پنج درخواست موفق؛ ششم `WP_Error` با کد `jaam_rate_limit` و `status 429` و پیام فارسی؛ شناسه = IP + کوکی نشست | | سطل‌ها جدا: `order-create` |
| X06 | محدودیت نرخ پیگیری؛ همان ماژول | `GET /orders?code=…` یازده بار با یک کد | ده درخواست؛ یازدهم `429`؛ کد دیگر سطل مستقل خودش را دارد | | هدف: جلوگیری از حدس کد `JM…` |
| X07 | فراردهی خروجی؛ `header/footer/search-bar/desktop-megamenu` | خروجی چهار فایل پوسته را جستجو کنید | هر فایل دست‌کم یک `esc_html`/`esc_attr`/`esc_url` دارد؛ URLهای REST با `esc_url_raw` لیوکالایز می‌شوند | | `wp_kses_post` روی محتوای پاسخ FAQ/مقاله |

## ۸٫۵ — کارایی و Core Web Vitals

| کد | هدف و جزء | اقدام | پذیرش | شاهد | موارد |
|---|---|---|---|---|---|
| P01 | حذف گوتنبرگ/jQuery/ووکامرس؛ `ThemeSetup::stripFrontend` | `wp_enqueue_scripts` را بعد از اجرا ببینید | `wp-block-library`، `wp-block-styles`، `wc-blocks-style`، `jquery*` dequeue/deregister می‌شوند؛ `woocommerce_enqueue_scripts` → آرایهٔ خالی؛ اسکریپت‌های تم با وابستگی خالی و `in_footer=true` | | ماژول‌ها Vanilla ES6 با `defer` |
| P02 | حالت کلاسیک؛ `inc/Setup/ClassicMode.php` | پیشخوان و ویرایشگر | `use_block_editor_for_post/type`، ویرایشگر بلاک ابزارک‌ها و بلاک محصول ووکامرس همگی `false` | | فونت وزیرمتن در ویرایشگر کلاسیک |
| P03 | دارایی‌های ادمین شرطی؛ `Panel::boot` `admin_enqueue_scripts` | داشبورد، پنل، ویرایش محصول و دسته را باز کنید | داشبورد: بدون `jaam-panel.css/js` و بدون `wp_enqueue_media`؛ پنل جم استور: هر دو + رسانه؛ ویرایش محصول: CSS بدون رسانه؛ دستهٔ محصول: هر دو | | `wp_enqueue_editor` فقط برگه‌های محتوادار |
| P04 | کش مگامنو و شمارنده‌ها؛ `MegaMenuResolver` + `CollectionQuery` | پنل/محصول/دسته را ذخیره کنید | `jaam_mega_menu_v1` با `jaam_header`/`save_post`/`created_term`/`edited_term`/`delete_term` پاک می‌شود؛ `jaam_counts` با تغییرات invalidate می‌شود | | TTL هفتگی/۵ دقیقه |
| P05 | بدون CSS/JS اضافه؛ `assets/css/bundle.sh` | باندل را اجرا و `git status` کنید | خروجی `.min.css` بی‌تغییر؛ پاریتی منبع/خروجی | | فقط تغییرات همین فاز در `assets/css` |

## ۸٫۶ — چک‌لیست نهایی QA (تحویل)

| کد | هدف و جزء | اقدام | پذیرش | شاهد | موارد |
|---|---|---|---|---|---|
| Q01 | حالت ۱۰۰٪ کلاسیک ادمین | نوشته/برگه/محصول/ابزارک را باز کنید | بدون ویرایشگر بلاک در هر چهارجا؛ ادیتور کلاسیک با فونت وزیرمتن کار می‌کند | | پوشش: P02 + `tests/wordpress.php` CI |
| Q02 | داشبورد ۷ تبی | هر تب را ذخیره کنید، رسانه/گالری ۲۳تایی، مگامنو، چیدمان خانه، نگاشت ویژگی‌ها و «ساخت برگه‌ها» | ذخیرهٔ AJAX با nonce+revision، آپلود رسانه فقط در صفحات مرتبط، ساخت برگه‌ها با `publish_pages` | | X01–X03 + P03 + فاز ۲ (`phase-2.md`) |
| Q03 | سایت تازه و سایت دست‌ساز | بدون محصول: همهٔ صفحات بدون خطا؛ سپس دستی: دسته/ویژگی/قیمت‌دار/تخفیفی/استعلامی/ناموجود/چندرنگ/گالری + مقاله | اتصال خودکار استایل، فیلترها، جستجوی زنده، لیست قیمت و تخته مقایسه؛ محصول بدون WC → گراف L01 بدون Fatal | | پوشش: `storefront.php` + `phase4/6` و L04 |
| Q04 | تطابق بصری ۱۴۴۰/۹۰۰/۳۷۵ با رفرنس | همهٔ ۱۹ صفحهٔ فهرست پلن را در سه عرض ببینید | بدون اسکرول افقی، بدون خطا؛ مگامنو/دراور/نوار پایین و سایر صفحات | | پوشش: `storefront-browser` + `phase4/6/7-browser` sweeps |

## آزمون‌ها

| کد | هدف و جزء | اقدام | پذیرش | شاهد | موارد |
|---|---|---|---|---|---|
| T01 | آزمون پذیرش؛ `tests/phase8.php` | اجرای محلی/CI | پیام `Phase 8 PHP: 149 checks … OK.`؛ ده بخش از سئو تا قراردادهای QA | | استاب‌های WP با رجیستری هوک واقعی؛ `rank_math` با `eval` تا هورایزن نشود |
| T02 | رگرسیون یکپارچه؛ بقیهٔ مجموعه‌ها | اجرای پیوسته در CI | `normalizer`، `storefront`، `phase4` (۱۷۱)، `phase6`، `phase7` (۱۲۱) و سه تست مرورگر سبز می‌مانند؛ phpcs/phpstan بدون ایراد | | `phase6-browser` سلامت کد پیگیری `<bdi>` را هم می‌سنجد |

**مرز این آزمون‌ها:** تست‌های مرورگر فازهای ۴/۶/۷ رفتار زنده را پوشش می‌دهند؛ این فاز خروجی `<head>`، ماژول‌های امنیت/کارایی و قراردادهای ایستای a11y را می‌سنجد. مقایسهٔ پیکسلی نهایی با رفرنس (Q04) دستی و در محیط مرورگر واقعی انجام می‌شود.
