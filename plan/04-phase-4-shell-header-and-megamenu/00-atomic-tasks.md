# فاز ۴ — تسک‌های اتمی (Goal & Scope)

هر تسک یک واحد تحویل مستقل با **هدف (Goal)**، **موارد (Items)** و **معیار پذیرش (Acceptance)** است.

---

## T1 — `inc/Navigation/MegaMenuResolver.php`
- **گول**: یک منبع واحد و داینامیک داده ناوبری که دسکتاپ، موبایل و فوتر همه از آن تغذیه شوند؛ هر تغییر پنل/دسته‌ها یک‌جا اعمال شود.
- **موارد**:
  1. `groups()` — خواندن `header.megamenu` + حالت `auto` (زیردسته‌های زندهٔ `auto_parent`) + ستون خودکار مجله (آخرین مقالات در دسته‌های موضوعی) + برچسب `<small>بدون محصول</small>` داینامیک (`term->count === 0` وقتی `header.megamenu_badge` فعال).
  2. `url($ref)` — نگاشت مسیرهای رفرنس (`/shop`، `/product-category/x`، `/compare`، `/blog`…) به URL واقعی وردپرس/ووکامرس با کش درون‌خواست.
  3. `nav_items()` / `suggested()` — آیتم‌های فعال تب ۳ + جستجوهای پیشنهادی.
  4. `shortcuts()` / `help_links()` / `quick_links()` — فهرست‌های کلاسیک `mobile_shortcuts` / `footer_service` / `footer_quick` با پیش‌فرض قالب.
  5. `support()` — شماره/ایمیل/آدرس/شبکه‌های اجتماعی از تب ۲.
- **قبول**: بدون وابستگی به hardcode؛ حالت خالی (بدون دسته/بدون مقاله/بدون فهرست) بدون خطا fallback می‌دهد.

## T2 — `inc/REST/CatalogEndpoint.php` (`GET /wp-json/jaamstore/v1/catalog`)
- **گول**: دادهٔ جستجوی زندهٔ هدر (و انتخابگر مقایسهٔ فاز ۶) از محصولات واقعی ووکامرس با نرمال‌ساز فارسی/لاتین.
- **موارد**:
  1. ثبت مسیر با `permission_callback __return_true`، پارامترهای `q`، `limit` (پیش‌فرض ۵، سقف ۲۰)، `full`.
  2. محصولات: `CollectionQuery` روی `_jaam_search_index` (AND روی کلمات نرمال‌شده) → DTO کامل + `total`.
  3. دسته‌ها: حداکثر ۳ `product_cat` هم‌نام با عبارت (`Normalizer::matches_search`).
  4. خروجی: `{q, total, products[], categories[]}`؛ با `full=1` مشخصات کامل `specs`/`spec_groups` برای مقایسه.
- **قبول**: `q` خالی → لیست خالی؛ بدون محصول → `total=0` بدون خطا.

## T3 — `header.php` + `template-parts/navigation/{brand,search-bar}.php`
- **گول**: پوستهٔ `<header class="site-header">` دقیقاً با ساختار رفرنس (۴ جزء masthead) + باکس جستجو با همهٔ وضعیت‌ها.
- **موارد**:
  1. `header.php`: doctype/head/body + skip-link + shade + header + drawer + bottom bar.
  2. `brand.php`: لوگوی آپلودشده (تب ۱) یا الماس SVG پیش‌فرض + نام برند.
  3. `search-bar.php`: فرم `.search-field` (submit + input + kbd `/` + دکمه X)، پنل `.search-panel` با حالت خالی (کپسول‌های تب ۳ + «همه محصولات فروشگاه») و کانتینرهای `data-search-*` برای JS.
  4. `.header-actions`: حساب کاربری + جداکننده + علاقه‌مندی (بج شرطی `>0`) + سبد خرید (بج همیشه).
- **قبول**: بدون Gutenberg؛ خروجی escape‌شده؛ بدون محتوای hardcode.

## T4 — `template-parts/navigation/desktop-megamenu.php`
- **گول**: نوار `.desktop-nav` + پنل مگامنو با همهٔ گروه‌ها server-render و تعامل‌پذیر با JS.
- **موارد**:
  1. `.nav-row`: دکمهٔ اول «دسته‌بندی کالاها» (trigger از آیتم `/categories`) + لینک‌های تب ۳ (تشخیص کلاس `store-nav`/`price-nav`/`compare-nav` + بج مقایسه) + دکمهٔ هر گروه مگامنو (`.nav-choice[data-mega-trigger]`).
  2. `.support`: «مشاوره خرید» + شمارهٔ تب ۲ + آیکون Headset.
  3. `.mega-shade` + `.mega-container[hidden]` > `#mega-menu` > `.mega-rail` (دکمه‌های گروه با آیکون Lucide + ChevronLeft + «همه دسته‌بندی‌ها») و `.mega-content[data-group]` برای **هر** گروه (heading «همه…» + X + `.menu-cols` + `.menu-promo`).
  4. برچسب «بدون محصول» فقط وقتی `count===0` و گزینه فعال.
- **قبول**: همهٔ لینک‌ها از `MegaMenuResolver::url()`؛ بدون هیچ دادهٔ ثابت.

## T5 — `template-parts/navigation/{mobile-drawer,mobile-bottom}.php`
- **گول**: دراور `<dialog class="modal phone-drawer">` از همان resolver + نوار پایین ۵ دکمه‌ای زیر ۹۶۰px.
- **موارد**: سربرگ + X؛ شبکهٔ ۴ میانبر (`mobile_shortcuts` یا پیش‌فرض)؛ آکاردئون گروه‌ها با «همه محصولات این دسته» + زیرمجموعه‌ها؛ لینک‌های `footer_service`؛ دکمهٔ تماس؛ نوار پایین: خانه/دسته‌بندی(دراور)/مقایسه+بج/سبد+بج/حساب من با `aria-current="page"` سمت سرور.
- **قبول**: `hidden`/`aria-expanded` صحیح؛ باز شدن با `data-modal-open`.

## T6 — `footer.php`
- **گول**: فوتر ۴ ستونهٔ سراسری متصل به پنل و فهرست‌ها.
- **موارد**: `.footer-head` (brand + `.back-top` وقتی `general.back_to_top`)؛ ستون ۱ درباره (`general.footer_about` + آدرس تب ۲ لینک‌دار به تماس)؛ ستون ۲ `footer_quick`؛ ستون ۳ `footer_service`؛ ستون ۴ پشتیبانی (شماره‌ها/ایمیل/شبکه‌های اجتماعی غیرخالی)؛ `.footer-end` کپی‌رایت تب ۱.
- **قبول**: بدون دکمه‌های دانلود دموی رفرنس.

## T7 — `assets/js/navigation.js`
- **گول**: کل تعامل رفرنس به‌صورت vanilla JS: جستجوی زنده، تایمرهای مگامنو، دراور، بج‌ها.
- **موارد**:
  1. **جستجو**: فوکوس با `/` (بدون تداخل دیالوگ/فیلد)، Escape/کلیک بیرون، چرخش ArrowDown/Up، تایپ با `180ms` debounce + `AbortController` → `JaamNav.rest`، رندر کپسول دسته (≤۳) + تا ۵ محصول (تصویر/نام کوتاه/کپشن/قیمت فارسی یا استعلام/ناموجود) + «مشاهده همه نتایج (n)»، وضعیت‌های بارگذاری/خطا(تلاش دوباره)/پیدا نشد، submit به `shop?q=`، دکمهٔ X (پاک/بستن).
  2. **مگامنو**: hover-intent `165ms` (تعویض `115ms`)، تعویض ریل `140ms`، خروج `220ms`، قفل کلیک، بستن با کلیک بیرون/Escape/اسکرول به پایین/resize زیر ۹۶۰، کیبورد (ArrowDown باز + فوکوس ریل، ArrowLeft/Right بین ریل و هدینگ، ArrowUp/Down روی ریل).
  3. **دراور**: آکاردئون‌ها، بستن با کلیک لینک؛ **back-top** اسکرول نرم؛ **`window.JaamNav.setCounts()`** برای بج‌های سبد/مقایسه/علاقه‌مندی (اتصال فاز ۶).
- **قبول**: `node --check`؛ بدون هیچ selector شکنندهٔ اضافی؛ فقط با `JaamNav` تنظیمات localize شده.

## T8 — پیکربندی `JaamNav` در `inc/Setup/Enqueue.php`
- **گول**: JS بدون دسترسی مستقیم به PHP به REST و دادهٔ پنل دسترسی داشته باشد.
- **موارد**: `wp_localize_script('jaamstore-navigation', …)` فقط وقتی فایل JS وجود دارد: `rest`، `shopUrl`، `placeholder`، `suggested[]`، `urls{}`، `support{}`، `i18n{}`.
- **قبول**: handle ناموجود localize نمی‌شود (جلوگیری از خطای WP).

## T9 — گزینهٔ «برچسب بدون محصول» در پنل
- **گول**: سوییچ داکیومنت‌شدهٔ فاز ۴ («در صورت فعال بودن گزینه در پنل»).
- **موارد**: `header.megamenu_badge` (bool, پیش‌فرض true) در `OptionsSchema` + چک‌باکس در `OptionsPage::tab_header`.
- **قبول**: sanitize خودکار از مسیر `is_bool`؛ رندر پنل بدون خطا.

## T10 — تست‌ها (فقط نوشتن؛ اجرا با کاربر)
- `tests/Unit/MegaMenuResolverTest.php`: حالت auto از زیردسته‌ها، برچسب خالی، fallback فهرست‌ها، نگاشت URL، ستون مجله، `nav_items` فیلترشده.
- `tests/Unit/CatalogEndpointTest.php`: `search()` با `q` خالی/پر، سقف `limit`، دسته‌های ≤۳، ساختار خروجی.
- `tests/bootstrap.php`: stub های لازم (`home_url`، `get_term_link`، `get_terms`، `get_posts`، …) با `function_exists`.

## T11 — اعتبارسنجی و تحویل
- php-parser روی کل قالب؛ `node --check assets/js/navigation.js`؛ هارنس WASM رندر header/footer/megamenu/drawer؛ کامیت + push به PR #3.
