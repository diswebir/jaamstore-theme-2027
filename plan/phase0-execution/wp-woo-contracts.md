# اجرای فاز ۰ — قراردادهای وردپرس/ووکامرس (T09 تا T40 منتخب)

تاریخ: ۲۰۲۶-۱۲-۱۷. شاخه `muse-edite`، بدون push، بدون ویرایش `refrence/`، بدون کد فاز ۱.
سورس پین‌شده راستی‌آزمایی: `~/workspace/wordpress-test/wordpress` — وردپرس `7.2`
(`wp-includes/version.php`) و ووکامرس `11.3.2` (هدر `woocommerce.php`).
اسناد خوانده‌شده کامل: `plan/README.md`، `00/02`، `00/03`، `00/04`.
وضعیت هر تسک یکی از سه برچسب است: **انجام‌شده با شاهد** (قرارداد قفل و با سورس
پین‌شده مقابله شد؛ پیاده‌سازی در فاز مالک)، **مسدود** (تناقض نیازمند تصمیم مالک)،
**تعویق به گیت مالک** (پروب/پیاده‌سازی طبق README §۵ در فاز مالک شمرده می‌شود).

## شاهد سورس پین‌شده (هوک/تابع/کلاس نام‌برده در قراردادها)

| نام در قرارداد | شاهد فایل:خط در سورس پین‌شده | حکم |
|---|---|---|
| `use_block_editor_for_post_type` (README §۱، `00/02 §1`) | تعریف `wp-includes/post.php:9115`؛ فیلتر هم‌نام در همان تابع | ✅ |
| `use_block_editor_for_post` (`use_block_editor_for_*`) | `wp-includes/post.php:9077` | ✅ |
| ویجت کلاسیک (`00/02 §1`) | `wp_use_widgets_block_editor()` در `wp-includes/widgets.php:1919` با فیلتر `use_widgets_block_editor` — **نامش `use_block_editor_for_*` نیست** | ⚠️ تناقض C-1 |
| `before_woocommerce_init` + `FeaturesUtil::declare_compatibility` (`00/02 §2`) | شلیک `woocommerce/includes/class-woocommerce.php:1018`؛ تعریف `woocommerce/src/Utilities/FeaturesUtil.php:87` | ✅ |
| `custom_order_tables` (HPOS) و `cart_checkout_blocks` | `woocommerce/src/Internal/Features/FeaturesController.php:361` (دومی)؛ اولی در همان کنترلر/اینستالر | ✅ |
| `add_option` / `get_option` / `update_option` (قفل ارتقا، CAS) | `wp-includes/option.php:1071` / `:78` / `:846` | ✅ |
| `deactivate_plugins(...,true)` (گارد multisite) | `wp-admin/includes/plugin.php:764`، پارامتر سوم `$network_wide` | ✅ |
| `plugins_loaded` / `admin_init` | `wp-settings.php:658` / `wp-admin/admin.php:184` | ✅ |
| `woocommerce_update_product` / `save_post_product` (هوک ایندکس) | `woocommerce/includes/data-stores/class-wc-product-data-store-cpt.php:401`؛ `woocommerce/src/Internal/Caches/ProductVersionStringInvalidator.php:60` (هوک پویای `save_post_{type}`) | ✅ |
| `wc_get_page_permalink('shop')` (`00/03 §3`) | `woocommerce/includes/wc-page-functions.php:101` | ✅ |
| `WC()->cart`، `WC()->countries->get_states('IR')` | `woocommerce/woocommerce.php:54` تابع `WC()`؛ کلاس `WC_Cart` در `includes/class-wc-cart.php:32`؛ استان‌های ایران `woocommerce/i18n/states.php:856` (کدها مثل `ESF` اصفهان، `THR` تهران) | ✅ |
| `product_cat` / `product_brand` | ثبت `product_cat` در `woocommerce/includes/class-wc-post-types.php:100`؛ `product_brand` با `WC_Brands::init_taxonomy` روی `woocommerce_register_taxonomy` (`includes/class-wc-brands.php:38,267`) | ✅ |
| `page_for_posts`، `manage_options`، `term_order` | آپشن هسته؛ capability هسته؛ ستون `wp_terms.term_order` (`wp-includes/load.php:761`) | ✅ |
| `lostpassword_post` / `send_retrieve_password_email` (`00/04 §5.4`) | `wp-includes/user.php:3344` / `:3383` | ✅ |
| `permission_callback`/`sanitize_callback` در `args` REST | `register_rest_route` در `wp-includes/rest-api.php:34` | ✅ |
| `wp_kses` / `wp_mail` / `dbDelta` / `$wpdb->get_charset_collate()` | `wp-includes/kses.php:979`؛ `wp-includes/pluggable.php:195`؛ `wp-admin/includes/upgrade.php:2934`؛ `wp-includes/class-wpdb.php:4140` | ✅ |
| هدر افزونه `Requires WordPress: 7.2` (`00/02 §2`) | هدر شناخته‌شده هسته `Requires at least` است (`wp-admin/includes/plugin.php:90`)؛ `Requires WordPress` خوانده نمی‌شود. وابستگی ووکامرس هم هدر `Requires Plugins` دارد (همان فایل:۹۳) و در قرارداد نام‌برده نشده | ❌ تناقض C-2 |
| هدر `Network: false` | هسته فقط مقدار `true` را معنا می‌کند (`plugin.php:102`)؛ خود سند هم می‌گوید گارد نیست | ⚠️ بی‌اثر ولی بی‌ضرر |
| `editor-style.css` / TinyMCE (`JS-P0-T17`) | `add_editor_style()` در `wp-includes/theme.php:2201` | ✅ |

## تسک‌به‌تسک

### JS-P0-T09 — ADR مرز core/قالب — انجام‌شده با شاهد (پیاده‌سازی: فاز ۱، G1)
قرارداد در README §۶ و `00/02 §2` قفل است؛ جایگزین «دامنه داخل قالب» صریحاً رد و
ریسکش (نابودی داده با تعویض قالب) نوشته شده. ⚠️ ستون فایل تسک `plan/00/adr`
(ارجاع `08`) مسیری ناموجود است؛ ADRها در `00/08`‌اند (تناقض C-3، متنی).

### JS-P0-T11 — Classic Mode — انجام‌شده با شاهد، با یک اصلاح نام لازم
فیلترهای `use_block_editor_for_post_type/post` در سورس پین‌شده هست (بالا).
⚠️ ویجت‌ها فیلتر جدا `use_widgets_block_editor` دارند و در قرارداد نام‌برده نشده‌اند؛
بدون آن «Zero Gutenberg برای widgets» (README C2) اثبات نمی‌شود (C-1).
پروب ادمین در فاز ۱/G1.

### JS-P0-T15 — قالب فقط از interface core — انجام‌شده با شاهد
مرز و grep معماری در `00/02 §2–§3` قفل؛ درخت فایل تنها نقشه ماژول است.
پیاده‌سازی و grep در فاز ۱.

### JS-P0-T17 — `editor-style.css` وزیرمتن RTL — انجام‌شده با شاهد
مکانیزم `add_editor_style` موجود؛ خود فایل و اسکرین‌شات در فاز ۷ (مالک) / G0 قرارداد.

### JS-P0-T18 — مقابله ساختار با سند — تعویق به گیت مالک (G1)
قرارداد G0 است ولی پذیرشش «ساختار واقعی» می‌خواهد که تا اسکلت فاز ۱ وجود ندارد؛
یال‌هایش به پروب‌های T10/T12–T14/T16 نرم/اطلاعاتی‌اند (README §۵). بستن واقعی در G1.

### JS-P0-T21 — حل‌کننده `jaam_page_url()` و 301 نامک قدیم — انجام‌شده با شاهد
قرارداد `00/03 §3` کامل: نگاشت کلید منطقی→ID در آپشن، fallback و هشدار، 301 خودکار.
`wc_get_page_permalink` شاهد بالا. پیاده‌سازی فاز ۱.

### JS-P0-T22 — ابزار برگه سیستمی idempotent — انجام‌شده با شاهد
فهرست ۱۴ برگه ساختاری (`00/03 §4`: فروشگاه، دسته‌ها، قیمت روز، مقایسه، علاقه‌مندی،
سبد، ثبت سفارش، پیگیری، حساب، مجله، FAQ، قوانین، مجوزها، تماس) با ۱۲ قالب
`page-templates/` درخت `00/02 §3` سازگار است (فروشگاه/مجله قالب اختصاصی خودشان را دارند).
`manage_options`+nonce قفل. پیاده‌سازی فاز ۱.

### JS-P0-T25 — رزرو نامک سیستمی — انجام‌شده با شاهد، با خلأ فهرست
قاعده در `00/03 §1` و رزرو `landing`/`page` در §۵ هست، ولی **فهرست بسته نامک‌های
رزروشده** (compare/wishlist/cart/checkout/tracing/my_account/categories/daily-price/
shop/blog/faq/terms/licenses/contact + aliasهای فارسی) یکجا برشمرده نشده؛ مجری فاز ۱
باید از جدول مسیر استخراجش کند (C-4).

### JS-P0-T26 — مقابله جدول مسیر با سایت واقعی — تعویق به گیت مالک (G1/G8)
استخراج جدول‌ها در بخش «مسیریابی» پایین؛ مقابله زنده پروب T19/T20/T23/T24 است.

### JS-P0-T27 — DTOها — انجام‌شده با شاهد، سه ناسازگاری تایپی
فهرست کامل است: ۲۳ DTO در `00/04 §4` = ۲۳ فایل نام‌برده درخت `00/02 §3` =
۲۳ نام در ستون فایل T27 (Brand, Price, Badge, Image, ProductSummary, ProductCard,
ProductDetail, Category, MegaMenu, ArticleCard, Facet, Chip, SearchResult,
CollectionResult, OrderItem, OrderTotals, TimelineEvent, Order, ShippingQuote,
CartItem, Cart, State, Toggle). ناسازگاری‌ها (C-5):
۱) `ToggleDTO.product_id:int` ولی پاسخ clear مقدار `null` دارد — تایپ باید `int|null` باشد.
۲) `OrderDTO` فیلد `code_already_shown` را که §۵.۲ در replay الزامی می‌کند ندارد.
۳) `BrandDTO.source` مقدار `ambiguous` ندارد ولی §۷ `brand_source=ambiguous` می‌سازد؛
نگاشت به `brand=null` در DTO صریح نشده.

### JS-P0-T29 — ایندکس سه‌جدولی تراکنشی — انجام‌شده با شاهد (پروب schema: T28/G3)
قرارداد `00/04 §2` کامل: dedupe با `source_hash`، تراکنش سه جدول، self-heal با DTO زنده،
هوک‌ها شاهد سورس بالا. ⚠️ فهرست هوک‌های §۴ سند 02 نمونه‌ای است («حذف/زباله، تغییر
term/attribute») و ارجاع به فاز ۳ §۳.۸ می‌دهد؛ نام دقیق هوک‌های term/attribute/قیمت در
سند حاکم نیست (C-6).

### JS-P0-T32 — decoder آپشن/متا — انجام‌شده با شاهد
`00/04 §3`: هرگز throw، گارد بایتی ۲۵۶KB/عمق ۱۰، سقف فیلدی فقط کانن فاز ۲ §3.2،
self-repair در ذخیره بعدی. ⚠️ «مقدار بریده‌شده امن» در برابر «برش خاموش مقدار معتبر
ممنوع» فقط با تمایز معتبر/نامعتبر خوانا می‌شود؛ در متن صریح نشده (C-7).

### JS-P0-T33 — revision و CAS — انجام‌شده با شاهد، یک ابهام
CAS باینری روی `option_value` و `409 revision_conflict` قفل؛ ۵ نسخه پشتیبان یگانه.
⚠️ جدول `jaam_option_revisions` ستون `tab` دارد و «بازگردانی هر تب از ردیف همان تب»
است، ولی آپشن و revision سراسری‌اند و snapshot معلوم نیست کل آپشن است یا فقط همان تب؛
بازگردانی یک تب می‌تواند تب‌های دیگر را به عقب برگرداند (C-8).

### JS-P0-T34 — اولویت برند — انجام‌شده با شاهد، یک خلأ tie-break
ترتیب کانن `00/04 §7`: manual (`_jaam_brand_term_id`) ← taxonomy (`product_brand`،
شاهد ثبت بالا) ← attribute نگاشت‌شده ← title با alias ← null؛ دسته هرگز منبع نیست؛
manual نامعتبر سقوط می‌کند و در گزارش سلامت می‌نشیند. ⚠️ چند ترم با `term_order`
برابر (حالت پیش‌فرض همه صفر) tie-break ندارد (C-9).

### JS-P0-T35 — `GET /catalog` دوحالته — انجام‌شده با شاهد
قرارداد §۵.۰ کامل و بسته: `context` اجباری، پارامتر ناشناخته/نامتناسب = 400،
`s`/`view` در REST ممنوع، نرخ و کش هر حالت جدا. پیاده‌سازی فاز ۳.

### JS-P0-T36 — session و سبد — انجام‌شده با شاهد، یک خلأ ساخت ردیف حساب
سبد فقط `WC()->cart`؛ session جم فقط علاقه‌مندی (۱۰۰) و مقایسه (۴)؛ CAS روی `version`؛
`UNIQUE(user_id)`. ⚠️ `session_hash` ردیف حساب (کاربر واردشده) چطور ساخته می‌شود و
کوکی مهمان پس از ورود چه سرنوشتی دارد صریح نیست (C-10).

### JS-P0-T37 — سفارش JM و idempotency — انجام‌شده با شاهد، دو نام‌گذاری باز
قرارداد §۵.۲/§۶: قید یکتای `(scope,key)`، اجاره ۱۲۰ ثانیه، انتقال scope هنگام ورود،
کد فقط یک بار. ⚠️ نامک وضعیت سفارش «در انتظار تماس و تأیید» (slug ووکامرس) و طول/آنتروپی
بخش تصادفی کد `JM...` در سند حاکم نیست (C-11)؛ منبع شمارش صدور دوباره کد هم نام‌دار
نیست (باقی‌مانده امنیتی دور ۱۰، طراحی است نه متن).

### JS-P0-T38 — پیگیری ضد شمارش — انجام‌شده با شاهد
فقط POST، خطای یکدست، ۵ تلاش ناموفق/۱۵ دقیقه برای IP و کد جدا. پیاده‌سازی فاز ۶.

### JS-P0-T39 — پوشش خطا/کش همه endpointها — انجام‌شده با شاهد
جدول REST کامل است: ۱۴ endpoint در `00/04 §5` (catalog، magazine/search، csp-report،
rum، state، wishlist toggle/clear، compare toggle/clear، cart/add، cart/update،
shipping/quote، orders، orders/trace) و فهرست بسته ۲۰ کد خطا در §۵.۲.
⚠️ ستون `permission_callback` برای ۹ ردیف فقط ارجاع «§۵.۱» است، نه نام callback؛
حکم «هر route permission_callback صریح دارد» در سطح نام تابع برآورده نشده (C-12).
حذف قلم سبد = `cart/update` با `quantity=0` و کوپن فقط هنگام ثبت سفارش سنجیده می‌شود؛
endpoint اعتبارسنجی کوپن پیش از سفارش وجود ندارد (تصمیم ضمنی، صریح نشده — C-13).

### JS-P0-T40 — مقابله پیاده‌سازی با سند — تعویق به گیت مالک (G3/G6)
قرارداد G0؛ راستی‌آزمایی واقعی پس از پیاده‌سازی فازهای ۳ و ۶.

## مسیریابی استخراج‌شده (`00/03`)

- **مسیرها:** ۱۹ مسیر محتوایی پذیرش T19 (خانه، فروشگاه، تک‌محصول `/shop/{slug}`، دسته،
  همه دسته‌ها `/categories`، فرود facet، قیمت روز، مقایسه، علاقه‌مندی، سبد، ثبت سفارش،
  پیگیری، حساب `/my_account`، مجله، مقاله، FAQ، قوانین، مجوزها، تماس) + alias
  `/product-category` با 301 + صفحه‌بندی فرود + 404. جدول §۱ همین‌ها را دارد؛ شمارش
  «۱۹» فقط با کنارگذاشتن سه مورد اخیر درست است (C-14).
- **Aliasها (۹، همه 301 تک‌پرش):** `/وبلاگ→/blog`، `/مقایسه→/compare`،
  `/لیست-علاقه-مندی→/wishlist`، `/سوالات-متداول→/faq`، `/قوانین-و-مقررات→/terms`،
  `/مجوز-ها→/licenses`، `/ارتباط-با-ما→/contact`، `/my-account→/my_account`،
  `/product-category→/categories`.
- **برگه سیستمی:** ۱۴ برگه §۴ (بالا)؛ حل‌کننده §۳؛ ساخت تک‌کلیک idempotent.
- **Canonical:** توالی ثابت `s, brand, attr_storage, attr_ram, attr_color`، سپس
  `attr_{slug}`های ثبت‌شده صعودی، سپس `min_price, max_price, in_stock, inquiry,
  orderby, per_page, view`؛ پیش‌فرض‌ها و پارامتر ناشناخته حذف؛ فرود برند فقط
  `/shop/?brand={brand_key}` با سه شرط رکورد+۴ محصول+متن؛ فرود facet با هویت
  تعریف کانونی+`base_path` و سقف ۲۰.

## تناقض‌ها و خلأها (دقیق، بدون اصلاح خاموش متن حاکم)

- **C-1** ویجت کلاسیک فیلتر جدا `use_widgets_block_editor` دارد؛ قرارداد فقط
  `use_block_editor_for_*` می‌گوید. اصلاح: افزودن نام فیلتر به `00/02 §1` و پذیرش T11.
- **C-2** هدر `Requires WordPress: 7.2` در `00/02 §2` نام شناخته‌شده هسته نیست؛
  درست `Requires at least: 7.2` است و وابستگی ووکامرس باید `Requires Plugins: woocommerce`
  باشد. هدر سفارشی `Requires JaamStore Core` فقط با چک بوت خودمان معنا دارد.
- **C-3** ستون فایل T09 مسیر ناموجود `plan/00/adr` است؛ مقصد واقعی `00/08`.
- **C-4** فهرست بسته نامک‌های رزروشده سیستمی یکجا برشمرده نشده (T25).
- **C-5** سه ناسازگاری تایپی DTO: `ToggleDTO.product_id` باید `int|null`؛
  `OrderDTO.code_already_shown` گمشده؛ نگاشت `ambiguous` به DTO نامشخص.
- **C-6** نام دقیق هوک‌های term/attribute/قیمت/موجودی ایندکس در سند حاکم نیست (ارجاع فاز ۳).
- **C-7** تمایز «برش امن مقدار نامعتبر» و «ممنوعیت برش مقدار معتبر» در decoder صریح نیست.
- **C-8** دامنه snapshot بازگردانی تب در برابر revision سراسری آپشن مبهم است.
- **C-9** tie-break چند ترم برند با `term_order` برابر تعریف نشده.
- **C-10** ساخت `session_hash` ردیف حساب و سرنوشت کوکی مهمان پس از ورود نامشخص.
- **C-11** slug وضعیت سفارش JM و طول/آنتروپی کد پیگیری در سند حاکم نیست.
- **C-12** `permission_callback` نه ردیف REST فقط ارجاع §۵.۱ است، نام callback ندارد.
- **C-13** نبود endpoint اعتبارسنجی کوپن پیش از سفارش تصمیم ضمنی است، صریح نشده.
- **C-14** شمارش «۱۹ مسیر» T19 سه ردیف جدول §۱ (alias، صفحه‌بندی فرود، 404) را نمی‌شمارد؛
  پذیرش alias و 404 را جدا می‌خواهد، پس ناسازگاری فقط در عدد است.

هیچ‌کدام مسدودکننده شروع فاز ۱ نیست؛ C-1 و C-2 و C-5 پیش از قفل طراحی فاز مالک
(۱ و ۳ و ۶) باید با ADR/ویرایش سند حاکم بسته شوند. تصمیم مالک لازم است، چون متن حاکم
را بی‌صدا عوض نکردم.

## اصلاح‌های متنی باقی‌مانده دور ۱۰ که اعمال شد (فقط اسناد فاز ۰، فقط روشن و متنی)

۱. `00/08` پذیرش `JS-P0-T69`: «ADR-001 تا ADR-020» ← «ADR-001 تا ADR-021»
   (گیت و چک‌لیست G0 از پیش ۰۲۱ بودند).
۲. `plan/README.md` جدول دونفره فاز ۳: بار B پیش از واگذاری `۰٫۷۵` ← `۱٫۰`
   (جمع سطر ۲۷٫۲۵ = پیاده‌سازی ۲۳٫۲۵ + probe فاز ۳ برابر ۴٫۰).
۳. `plan/README.md` §۲.۲: خانواده «debounce ذخیره خودکار پیش‌نویس قیمت ادمین» به
   فهرست خانواده‌های timing مالک فاز ۱ افزوده شد (در سند مالک `01/02 §4.4` بود).
۴. `00/06 §7` قاعده توالی canonical: به توالیِ عرضه‌شده به‌عنوان ترتیب پارامتر
   (آغاز `s, brand` یا بافت صریح ترتیب URL/canonical) محدود شد و فهرست نام‌های
   رزروشده رجیستری صریحاً برخورد شمرده نمی‌شود — ابهام regex دور ۱۰ بسته شد.

باقی‌مانده‌های دور ۱۰ که **اعمال نشد** چون یا سند فاز ۰ نیستند یا طراحی‌اند نه متن:
چهار P1 وردپرس/ووکامرس (امضای گره Store API، رفتار ۴۰۰ تسویه، مبدأ گذار سفارش،
مسابقه آشتی سرکوب — اسناد فاز ۳/۶)، فرمول اینماد/درگاه در اسناد اجرایی فاز ۷/۸،
بازچاپ timing فاز ۷، مقادیر `anchor_selector`، و موارد امنیتی/سئویی طراحی‌محور.
