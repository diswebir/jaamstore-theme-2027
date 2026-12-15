# معماری پویای قالب وردپرس جم استور (بدون گوتنبرگ و بدون هاردکد)

این سند، معماری مهندسی قالب `jaamstore` را بر پایهٔ **وردپرس + WooCommerce** و
**PHP 8.1+** تعریف می‌کند. تمام بخش‌ها به گونه‌ای طراحی شده‌اند که به هیچ شناسهٔ
محصول یا نامک هاردکدشده‌ای وابسته نباشند و ۱۰۰٪ با محتوایی که شما در پیشخوان
کلاسیک می‌سازید کار کنند.

---

## ۱. چهار اصل کلیدی معماری

1. **تجربهٔ مدیریت ۱۰۰٪ کلاسیک (Pure Classic Admin Experience)**
   - غیرفعال‌سازی کامل گوتنبرگ در نوشته‌ها، برگه‌ها، محصولات و ابزارک‌ها — بدون افزونهٔ `Classic Editor`.
   - داشبورد تنظیمات اختصاصی ۷ تبی + متاباکس‌های کلاسیک ساختاریافته با رابط راست‌چین، فونت وزیرمتن، تکرارگرهای مرتب‌شونده و اتصال به `wp.media`.
2. **اتصال پویا به ووکامرس (Dynamic WooCommerce Binding)**
   - محصولات، قیمت‌ها، موجودی، گالری، دسته‌بندی‌ها (`product_cat`) و ویژگی‌ها مستقیم از جداول استاندارد ووکامرس خوانده می‌شوند.
   - استایل‌های پیش‌فرض فرانت‌اند ووکامرس و گوتنبرگ dequeue می‌شوند تا ظاهر سایت میلی‌متری مطابق رفرنس باشد.
3. **لایهٔ تطبیق هوشمند و بدون خطا (Graceful Empty & Dynamic Fallbacks)**
   - در سایت تازه (بدون محصول/دسته/مقاله) هیچ خطای PHP یا لینک شکسته‌ای رخ نمی‌دهد؛ بخش‌ها یا از پیش‌فرض‌های قابل ویرایش پنل تغذیه می‌شوند یا وضعیت خالی شکیل `.empty-state` نشان می‌دهند.
4. **فرانت‌اند فوق‌سریع بدون فریم‌ورک سنگین (SSR + Vanilla ES6)**
   - مارکاپ اولیه در سرور با PHP رندر می‌شود (بهترین LCP/سئو) و تعاملات پویا با ماژول‌های سبک `defer`‌دار اجرا می‌شوند.

---

## ۲. قراردادهای داده (Data Contracts)

### الف) ذخیره‌سازی تنظیمات — یک option واحد

`jaamstore_options` ← هفت کلید معادل هفت تب داشبورد (کامل در [سند فاز ۲](../02-phase-2-classic-admin-dashboard-and-metaboxes/01-classic-theme-options-panel.md)):

| کلید | محتوا | فاز |
|------|-------|-----|
| `general` | هویت برند، لوگو، فاویکون، متن فوتر، هشدار کاتالوگ | ۲ ✅ |
| `contact` | تلفن/ایمیل/آدرس/کد پستی + شبکه‌های اجتماعی | ۲ ✅ |
| `header` | متن جستجو، پیشنهادها، آیتم‌های ناوبری، مگامنو ساز | ۲ ✅ |
| `home` | ترتیب/فعال بخش‌ها + محتوای ۹ بخش صفحهٔ اصلی | ۲ ✅ |
| `shop` | نگاشت ویژگی‌ها (`map_*`)، ۵ گروه مشخصات، لیست قیمت روز | ۲ ✅ |
| `orders` | حالت استعلامی/آنلاین، پیشوند کد `JM`، متن‌های سفارش | ۲ ✅ |
| `tools` | ابزارهای سیستم (بدون تنظیمات ذخیره‌ای) | ۲ ✅ |

Sanitization بر اساس نوع پیش‌فرض: `bool/int/float` رُخت‌بسته، متن ساده ← `sanitize_text_field`، متن غنی ← `wp_kses_post`، لیست‌های آزاد ← `sanitize_free`.

### ب) متاهای محصول

| کلید | نوشته‌کننده | خواننده | مقدار |
|------|-------------|---------|-------|
| `_jaam_short_name` | متاباکس کلاسیک محصول [۲ ✅] | `ProductAdapter::display_name` | متن آزاد (خالی = تولید خودکار) |
| `_jaam_caption` | متاباکس [۲ ✅] | `display_caption` | متن آزاد (خالی = از حافظه/رم) |
| `_jaam_price_mode` | متاباکس [۲ ✅] | `can_order` | `auto` \| `inquiry` |
| `_jaam_colors` | متاباکس (پالت ۲۰ رنگه) [۲ ✅] | `map_product` | لیست کد هگز جدا با «،» |
| `_jaam_warranty`, `_jaam_in_box` | متاباکس [۲ ✅] | `merged_specs` | متن آزاد |
| `_jaam_custom_specs` | جدول مشخصات متاباکس [۲ ✅] | `custom_specs` | `[{group,key,value}]` |
| `_jaam_brand`, `_jaam_storage`, `_jaam_ram` | **ایندکس خودکار** هنگام ذخیرهٔ محصول [۳ ✅] | فیلترهای `CollectionQuery` | رشتهٔ نرمال‌شده |
| `_jaam_can_order`, `_jaam_has_image` | ایندکس خودکار [۳ ✅] | مرتب‌سازی/فیلتر موجودی | `1` \| `0` |
| `_jaam_search_index` | ایندکس خودکار (نرمال‌ساز) [۳ ✅] | فیلتر `q` | متن نرمال‌شدهٔ کلیدواژه‌ها |

هوک‌های به‌روزرسانی ایندکس: `woocommerce_update_product`, `woocommerce_new_product`, `save_post_product` (اولویت ۲۰/۳۰) + ابزار «بازسازی ایندکس» در تب ابزارها.

### ج) متاهای دسته، مقاله و برگه

| شیء | کلیدها | فاز |
|------|--------|-----|
| دستهٔ محصول (`product_cat`) | `_jaam_cat_art`, `_jaam_orb_style`, `_jaam_orb_cord`, `_jaam_fallback_img`, `_jaam_short_label`, `_jaam_show_home`, `_jaam_home_order` | ۲ ✅ |
| نوشته | `_jaam_is_featured_post`, `_jaam_menu_short_title`, `_jaam_reading_time`, `_jaam_enable_toc` | ۲ ✅ |
| برگهٔ FAQ | `_jaam_faq_sections` ← `[{title, items:[{q,a}]}]` | ۲ ✅ |
| برگهٔ قوانین | `_jaam_notice_text`, `_jaam_term_clauses` ← `[{title,text}]` | ۲ ✅ |
| برگهٔ مجوزها | `_jaam_licenses_title`, `_jaam_licenses_intro`, `_jaam_licenses_html` (kses سخت‌گیرانه) | ۲ ✅ |
| برگهٔ تماس | `_jaam_contact_image`, `_jaam_contact_map` (iframe kses), `_jaam_channels` ← `[{title,value}]` | ۲ ✅ |

### د) REST API (در فاز ۶)

| مسیر | نقش |
|------|-----|
| `GET /wp-json/jaamstore/v1/catalog` | جستجوی زندهٔ هدر و انتخابگر مقایسه (نرمال‌ساز) |
| `GET|POST /wp-json/jaamstore/v1/state` | همگام‌سازی سبد/علاقه‌مندی/مقایسه با کوکی `jaam_session` (HttpOnly, SameSite=Lax) |
| `POST|GET /wp-json/jaamstore/v1/orders` | ثبت سفارش با کد `JM...` و پیگیری (محدودیت نرخ با Transient) |

### ه) امنیت

- داشبورد: `current_user_can('manage_options')` + `check_ajax_referer('jaamstore_admin')` روی همهٔ اکشن‌ها.
- متاباکس محصول/نوشته: `edit_post`؛ دسته: `manage_product_terms`.
- خروجی‌ها: `esc_html` / `esc_attr` / `esc_url` در تمام خروجی‌های فرانت‌اند.

### و) کش

| مورد | مکانیزم | باطل‌سازی |
|------|---------|-----------|
| شمارندهٔ محصولات دسته | `Transient: jaam_category_counts` | ذخیرهٔ محصول/دسته |
| ساختار مگامنو (فاز ۴) | `Transient` + هوک‌های ذخیرهٔ تنظیمات/دسته | ذخیرهٔ تب داشبورد یا دسته |

---

## ۳. ساختار درختی کامل فایل‌ها و پوشه‌های قالب

**راهنمای وضعیت:** `✅` = پیاده‌سازی‌شده (فاز ۱–۳) · `▢ [فاز N]` = در انتظار فاز N

```text
wp-content/themes/jaamstore/
├── style.css                               # هدر استاندارد معرفی قالب ✅ [فاز ۱]
├── rtl.css                                 # جهت راست‌به‌چپ هسته وردپرس ✅ [فاز ۱]
├── screenshot.png                          # پیش‌نمایش قالب در نمایش ← پوسته‌ها ▢ [فاز ۸]
├── functions.php                           # نقطه ورود + Autoloader فضای نام JaamStore\ ✅ [فاز ۱]
├── index.php                               # قالب پشتیبان اصلی ✅ [فاز ۱]
├── front-page.php                          # صفحهٔ اصلی ← «صفحه اصلی ساز کلاسیک» ▢ [فاز ۵]
├── header.php                              # skip-link، هدر، جستجوی زنده، مگامنو، دراور، نوار پایین موبایل ▢ [فاز ۴]
├── footer.php                              # فوتر ۴ ستونه، CompareTray، Toast، wp_footer ▢ [فاز ۴]
├── home.php                                # آرشیو مجله جم (/blog) ▢ [فاز ۷]
├── archive.php                             # آرشیو موضوعات مجله جم ▢ [فاز ۷]
├── single.php          # مطالعهٔ مقاله با TOC خودکار و کنترل سایز فونت ▢ [فاز ۷]
├── page.php                                # برگهٔ عمومی کلاسیک ▢ [فاز ۴]
├── 404.php                                 # صفحهٔ ۴۰۴ اختصاصی ▢ [فاز ۷]
│
├── page-templates/                         # قالب‌های اختصاصی برگه (باکس «قالب برگه»)
│   ├── template-categories.php             # همهٔ دسته‌بندی‌ها (/categories) ▢ [فاز ۵]
│   ├── template-daily-price.php            # لیست قیمت روز (/daily-price) ▢ [فاز ۵]
│   ├── template-compare.php                # مقایسهٔ پیشرفته (/compare) ▢ [فاز ۶]
│   ├── template-wishlist.php               # علاقه‌مندی‌ها (/wishlist) ▢ [فاز ۶]
│   ├── template-cart.php                   # سبد خرید (/cart) ▢ [فاز ۶]
│   ├── template-checkout.php               # ثبت سفارش (/checkout) ▢ [فاز ۶]
│   ├── template-tracing.php                # پیگیری سفارش (/tracing) ▢ [فاز ۶]
│   ├── template-account.php                # حساب کاربری (/my_account) ▢ [فاز ۶]
│   ├── template-faq.php                    # سوالات متداول ← متاباکس FAQ ▢ [فاز ۷]
│   ├── template-terms.php                  # قوانین و مقررات ← متاباکس بندها ▢ [فاز ۷]
│   ├── template-licenses.php               # مجوزها ← متاباکس اینماد/سمت‌ها ▢ [فاز ۷]
│   └── template-contact.php                # ارتباط با ما ← متاباکس تماس ▢ [فاز ۷]
│
├── woocommerce/                            # مارکاپ ۱۰۰٪ مشابه رفرنس
│   ├── archive-product.php                 # فروشگاه (/shop) و آرشیو دسته ▢ [فاز ۵]
│   └── single-product.php                  # تک‌محصول ۳ ستونه ▢ [فاز ۵]
│
├── template-parts/                         # اجزای ماژولار رابط کاربری
│   ├── ui/                                 # crumbs, page-head, section-title, empty-state, money, modal, toast ✅ [فاز ۱]
│   ├── navigation/                         # brand, search-bar, megamenu, drawer, bottom-nav, compare-tray ▢ [فاز ۴]
│   ├── home/                               # store-hero, category-row, decision-links, brand-choices, magazine-tease, benefits ▢ [فاز ۵]
│   ├── catalog/                            # product-card, product-rail, filter-form, category-strip, results-toolbar, price-table, pagination ▢ [فاز ۵]
│   └── magazine/                           # article-card ▢ [فاز ۷]
│
├── inc/                                    # بک‌اند شیءگرا (Namespace: JaamStore\)
│   ├── Bootstrap.php                       # راه‌انداز سرویس‌ها + Autoloader ✅ [فاز ۱]
│   ├── Setup/
│   │   ├── ThemeSetup.php                  # پشتیبانی‌ها، سایز تصویر، Nav Menus، پاک‌سازی Head ✅ [فاز ۱]
│   │   ├── ClassicMode.php                 # حذف کامل گوتنبرگ + TinyMCE کلاسیک RTL ✅ [فاز ۱]
│   │   ├── Enqueue.php                     # فونت/CSS/JS فرانت‌اند + استایل پنل ادمین ✅ [فاز ۱]
│   │   └── Permalinks.php                  # نامک‌های مستعار فارسی + برگه‌های سیستمی ▢ [فاز ۴]
│   ├── Admin/
│   │   ├── ThemeOptions/
│   │   │   ├── OptionsSchema.php           # پیش‌فرض‌ها، Sanitization، ذخیرهٔ jaamstore_options ✅ [فاز ۲]
│   │   │   ├── OptionsPage.php             # رندر پنل ۷ تبی کلاسیک ✅ [فاز ۲]
│   │   │   ├── AjaxHandlers.php            # ذخیره/بازنشانی/جستجوی AJAX/ساخت برگه/بازسازی ایندکس/پشتیبان ✅ [فاز ۲]
│   │   │   └── StudioPresets.php           # کاتالوگ ۲۳ تصویر استودیو + ۱۰ فالبک ✅ [فاز ۲]
│   │   └── MetaBoxes/
│   │       ├── ProductMetaBox.php          # نام کوتاه، استعلامی، رنگ‌ها، گارانتی، مشخصات فنی ✅ [فاز ۲]
│   │       ├── CategoryTermMeta.php        # گوی، استایل، فالبک، ترتیب خانه ✅ [فاز ۲]
│   │       ├── ArticleMetaBox.php          # مقالهٔ ویژه، عنوان منو، زمان مطالعه، TOC ✅ [فاز ۲]
│   │       ├── ServicePagesMetaBox.php     # تکرارگرهای FAQ/Terms/Licenses/Contact ✅ [فاز ۲]
│   │       └── OrderAdminColumns.php       # ستون کد JM... در سفارش‌های ووکامرس ▢ [فاز ۶]
│   ├── Catalog/
│   │   ├── Normalizer.php                  # ارقام، نرمال‌ساز دوزبانه، short_name، details_summary، رنگ‌ها ✅ [فاز ۳]
│   │   ├── AttributeMapper.php             # نگاشت هوشمند ویژگی‌ها + گروه‌بندی مشخصات ✅ [فاز ۳]
│   │   ├── ProductAdapter.php              # DTO محصول + منطق canOrder + ایندکس خودکار ✅ [فاز ۳]
│   │   └── CollectionQuery.php             # فیلترهای ترکیبی + فاست پویا + ۴ مرتب‌سازی ✅ [فاز ۳]
│   ├── Navigation/
│   │   └── MegaMenuResolver.php            # ساختار مگامنو/دراور از تنظیمات و دسته‌های واقعی ▢ [فاز ۴]
│   ├── Api/
│   │   ├── RestController.php              # ثبت مسیرهای jaamstore/v1 ▢ [فاز ۶]
│   │   ├── CatalogEndpoint.php             # GET /catalog ▢ [فاز ۶]
│   │   ├── StateEndpoint.php               # GET|POST /state (کوکی jaam_session) ▢ [فاز ۶]
│   │   └── OrdersEndpoint.php              # POST|GET /orders با کد JM... ▢ [فاز ۶]
│   ├── Magazine/
│   │   └── ContentParser.php               # TOC از H2/H3 + زمان مطالعه ▢ [فاز ۷]
│   └── UI/
│       └── Icons.php                       # رندر SVG لوکی‌های Lucide + انتخابگر آیکون پنل ✅ [فاز ۱]
│
├── assets/
│   ├── fonts/vazirmatn/                    # ۱۴ فایل woff2 وزیرمتن (۳۳۲KB) ✅ [فاز ۱]
│   ├── css/
│   │   ├── reset.css, fonts.css            # ریست RTL + @font-face ✅ [فاز ۱]
│   │   ├── globals.css, navigation.css, storefront.css, shop.css, compare.css, content.css, orders.css
│   │   │                                   # ۷ ماژول استایل رفرنس (۶٬۷۷۴ خط) ✅ [فاز ۱]
│   │   ├── editor-style.css                # داخل TinyMCE کلاسیک ✅ [فاز ۱]
│   │   └── admin-panel.css                 # داشبورد و متاباکس‌های کلاسیک ✅ [فاز ۲]
│   ├── js/
│   │   ├── admin-panel.js                  # تب‌ها، تکرارگرهای Drag&Drop، رسانه/استودیو، ذخیرهٔ AJAX ✅ [فاز ۲]
│   │   ├── main.js, navigation.js          # اسکلت سراسری + مگامنو/جستجوی زنده ▢ [فاز ۴]
│   │   ├── store.js, sliders.js            # Store سراسری + اسلایدرها ▢ [فاز ۵]
│   │   ├── catalog.js, compare.js          # فیلتر/مرتب‌سازی + تختهٔ مقایسه ▢ [فاز ۵/۶]
│   │   └── orders.js, content.js           # سفارش‌ها + مجله/TOC ▢ [فاز ۶/۷]
│   └── images/
│       ├── store/                          # ۲۳ فایل WebP استودیویی ✅ [فاز ۱]
│       ├── fallbacks/                      # ۱۰ فایل PNG/JPG پیش‌فرض ✅ [فاز ۱]
│       └── favicon.svg                     # ✅ [فاز ۱]
│
└── tests/                                  # PHPUnit مستقل (بدون وردپرس) — خارج از استقرار ✅ [فاز ۳]
    ├── bootstrap.php, phpunit.xml.dist, README.md, RESULTS.md
    └── Unit/                               # Normalizer, Icons, OptionsSchema, AttributeMapper, ProductAdapter, CollectionQuery
```

---

## ۴. جریان داده (Data Flow)

```text
پیشخوان کلاسیک وردپرس
        │
        ├─ داشبورد ۷ تبی ──► option: jaamstore_options ◄── Sanitization
        ├─ متاباکس محصول/دسته/مقاله/برگه ──► متاهای _jaam_*
        └─ ذخیرهٔ محصول ──► هوک‌های WooCommerce
                                    │
                                    ▼
                     ProductAdapter::index_product()
                     (_jaam_brand/storage/ram/can_order/has_image/search_index)
                                    │
        ┌───────────────────────────┴───────────────────────────┐
        ▼                                                       ▼
CollectionQuery (فیلتر/مرتب‌سازی/فاست)              قالب‌های فرانت‌اند (SSR)
   ▲ q, available, brand, storage,                    front-page / header / woocommerce/
     ram, min/max, sort, دسته                         page-templates / home / single
        ▲                                                       ▲
        │                                                       │
   Normalizer (نرمال‌ساز دوزبانه)              template-parts/* + UI/Icons + Money
                                                        ▲
        فرانت‌اند Vanilla ES6 (defer) ── REST jaamstore/v1 ── (فاز ۶: state/orders/catalog)
```

---

## ۵. معیارهای کیفی معماری (Acceptance Criteria)

- [ ] صفر فراخوانی `WP_Block_Editor` / `wp_block` / کلاس‌های گوتنبرگ در هیچ خروجی.
- [ ] صفر رشتهٔ نامک/شناسهٔ محصول ثابت در کد (`grep` روی `product-category/`, `shop/`, slugهای انگلیسی).
- [ ] همهٔ خروجی‌های متنی با `esc_*`؛ همهٔ ورودی‌های AJAX با nonce و cap.
- [ ] حالت خالی (۰ محصول، ۰ دسته، ۰ مقاله) بدون PHP Notice/Error و با `.empty-state`.
- [ ] برابری خطوط CSS رفرنس با قالب (جدول §۳ سند ۰۱) — به جز حذف‌های مستند.
- [ ] فایل‌های خارج از استقرار (`plan/`, `refrence/`, `tests/`) در `wp-content/themes/jaamstore` وجود نداشته باشد.
