# فاز ۵ — تسک‌های اتمی (Atomic Tasks): ویترین فروشگاه، فروشگاه و تک‌محصول

> هر تسک شامل **گول (GOAL)**، **موارد (SCOPE)** و **قبول (ACCEPTANCE)** است.
> قاعدهٔ سراسری فاز ۵: هیچ محتوای هاردکدشده‌ای در خروجی نیست — همه‌چیز از
> «صفحه اصلی ساز کلاسیک» (تب ۴)، تب ۵ فروشگاه، متاباکس‌های کلاسیک و
> محصولات/دسته‌ها/مقالات واقعی ووکامرس/وردپرس خوانده می‌شود. حالت خالی
> (سایت بدون محصول/مقاله/دسته) باید بدون خطا و بدون فضای زشت رندر شود.
> ویرایشگر = TinyMCE کلاسیک، بدون گوتنبرگ.

---

## T1 — `front-page.php` (اسکلت و هماهنگ‌ساز بخش‌ها)

- **GOAL**: رندر صفحهٔ اصلی با ترتیب و on/off دقیق فهرست `home.sections` پنل کلاسیک، به‌صورت داینامیک.
- **SCOPE**:
  - فایل `front-page.php` در ریشهٔ قالب؛ حلقه روی `OptionsSchema::get('home.sections')`.
  - هر بخش با `on=false` کاملاً رد می‌شود؛ خروجی هر بخش از پارت‌های `template-parts/home/*`.
  - `get_header()` / `get_footer()` مشترک با بقیهٔ قالب‌ها؛ بدون محتوای استاتیک.
  - اگر ووکامرس فعال نباشد یا محصولی نباشد، بخش‌های ریلی خالی می‌مانند (نگاه T4).
- **ACCEPTANCE**: خروجی فقط از پنل/دیتابیس؛ تغییر ترتیب در پنل → تغییر ترتیب خروجی؛ بدون محصول/مقاله → بدون Fatal و بدون بخش خالی.

## T2 — `template-parts/home/store-hero.php` (هیرو + بنرهای کناری)

- **GOAL**: اسلایدر اصلی `.main-banner` و ۲ بنر کناری `.side-banners` کاملاً ویرایش‌شدنی از پنل.
- **SCOPE**:
  - خواندن `home.hero` (آرایهٔ اسلایدها: title/line/button/url/icon/image/alt/color) و `home.banners.{a,b}`.
  - رندر همهٔ اسلایدها به‌صورت سروری (`.hero-slide` + کلاس `is-active` روی اولی؛ بدون JS هم محتوا قابل مشاهده است) + فلش‌ها و نقاط وضعیت.
  - نگاشت مسیرهای نسبی تصویر (`store/studio.webp`) به URL با `StudioPresets::url()`؛ URL مطلق دست‌نخورده.
  - نگاشت `url` هر اسلاید/بنر با `MegaMenuResolver::url()` (شامل کوئری‌ست).
  - بخش `banners` خاموش → دیوی `.side-banners` حذف + کلاس `no-side` روی `.showcase`.
- **ACCEPTANCE**: ۴ اسلاید پیش‌فرض نصب (قابل تغییر)؛ بنرها فقط اگر بخش `banners` روشن باشد؛ بدون JS: اولین اسلاید دیده می‌شود.

## T3 — `template-parts/home/category-row.php` (گوی‌های دسته‌بندی سریع)

- **GOAL**: ردیف گوی‌های دسته‌بندی از تیک «نمایش در گوی‌های صفحه اصلی» یا آیتم‌های دستی پنل.
- **SCOPE**:
  - حالت `auto`: ترم‌های `product_cat` با متا `_jaam_show_home` مرتب‌شده بر اساس `_jaam_home_order`؛ تصویر از `_jaam_cat_art` (resolve)، استایل از `_jaam_orb_style`، سیم از `_jaam_orb_cord`، برچسب از `_jaam_short_label` (وگرنه نام ترم).
  - حالت `manual` (یا auto با نتیجهٔ خالی): آیتم‌های `home.category_row.items` پنل.
  - آیتم پایانی ثابت «همه دسته‌ها» → `/categories` (با آیکون LayoutGrid).
  - حالت‌های خالی هر دو → ردیف بدون هیچ‌کدام؟ خیر: با آیتم پایانی رندر می‌شود ولی اگر هیچ گویی نباشد کل بخش T3 رد می‌شود (front-page تصمیم‌گیرنده).
- **ACCEPTANCE**: بدون هیچ ترمی → بخش hide؛ با ترم تیک‌خورده → ترتیب دقیق `home_order`؛ برچسب فارسی بدون پیشوند تکراری.

## T4 — `template-parts/home/product-rail.php` + منطق کوئری

- **GOAL**: ریل افقی محصولات با کوئری زندهٔ ووکامرس بر اساس `source` انتخابی پنل (rail_1 و rail_2).
- **SCOPE**:
  - `source`: `manual` (ids پنل، با حفظ ترتیب) | `featured` (ستاره‌دار) | `sale` (تخفیف‌دار) | `new` (جدیدترین) | `category` (دستهٔ `category` پنل با زیردسته‌ها).
  - خروجی: DTO استاندارد `ProductAdapter::adapt` → کارت‌های T8؛ تعداد از `count` پنل (۱–۵۰).
  - سربرگ: `SectionTitle` با title/icon/url/label پنل + فلش‌های اسکرول `.rail-arrows` فقط وقتی >۵ محصول.
  - **حالت خالی**: بدون محصول → بخش رندر نمی‌شود؛ برای کاربر ویرایشگر (`current_user_can('edit_posts')`) کارت راهنمای ظریف با لینک «+ افزودن اولین محصول در ووکامرس» (`admin.php?page=wc-admin&path=/add-product` یا `post-new.php?post_type=product`) نمایش داده می‌شود.
- **ACCEPTANCE**: هر ۵ source خروجی درست دهند؛ سایت خالی بدون خطا؛ ریل >۵ محصول فلش دارد.

## T5 — یادداشت کاتالوگ + بنرهای تصمیم + نوار مزایا

- **GOAL**: سه بخش کوچک تماماً پنل‌محور: `.catalog-note`، `.decision-links`، `.benefits`.
- **SCOPE**:
  - `catalog-note`: متن `general.catalog_note` فقط وقتی `general.catalog_note_on` روشن باشد (بخش در front-page بین ریل ۱ و decision — مستقل از فهرست sections؟ خیر: بخش‌های sections فقط همان ۹ تا هستند؛ یادداشت به‌صورت شرطیِ وابسته به `rail_1` رندر می‌شود — تصمیم: یادداشت بعد از ریل اول، مشروط به روشن بودن `catalog_note_on`).
  - `decision-links`: کارت مقایسه (`home.decision.compare` با دو تصویر `image_a/image_b`) + کارت لیست قیمت (`home.decision.price`)؛ لینک‌ها با `MegaMenuResolver::url`.
  - `benefits`: آرایهٔ `home.benefits` (icon/title/text/url) — ۴ آیتم پیش‌فرض نصب.
- **ACCEPTANCE**: خاموش‌سازی هر بخش در پنل → حذف کامل؛ متن/لینک/تصویر فقط از پنل.

## T6 — `template-parts/home/brand-choices.php` (خرید بر اساس برند)

- **GOAL**: لینک‌های زیردسته‌های دستهٔ مادر انتخابی یا آیتم‌های دستی پنل.
- **SCOPE**:
  - `home.brands.mode=auto`: فرزندان مستقیم `home.brands.parent` (term_id)؛ اگر خالی بود → fallback به اولین `product_cat` والدِ دارای فرزند (ترجیح اسلگ `mobile-phone`).
  - حداکثر ۶ آیتم؛ برچسب: `_jaam_short_label` وگرنه نام با حذف پیشوند «گوشی ».
  - حالت `manual`: آیتم‌های `home.brands.items`؛ سربرگ `SectionTitle` با title/url پنل.
  - خروجی خالی (نه auto نه manual) → بخش رد می‌شود.
- **ACCEPTANCE**: بدون دستهٔ فرزند → بدون Fatal و بدون بخش توخالی؛ ترتیب الفبایی natural.

## T7 — `template-parts/home/magazine-tease.php` (تازه‌های مجله)

- **GOAL**: ۳ نوشتهٔ آخر وبلاگ با کارت مقالهٔ رفرنس، مخفی‌شدن تمیز در نبود مقاله.
- **SCOPE**:
  - `WP_Query` (posts_per_page از `home.magazine.count`، دستهٔ اختیاری `home.magazine.category`، فقط publish).
  - کارت: `.article-card` با تصویر شاخص وردپرس (fallback: بدون تصویر → کلاس بدون img)، تگ دسته، تاریخ فارسی (`Normalizer::fa` + جلیقهٔ ماه/سال فارسی)، عنوان، excerpt کوتاه، «خواندن مقاله».
  - لینک‌ها: `get_permalink`؛ سربرگ با title/icon/url/label پنل.
  - صفر مقاله → کل بخش رد می‌شود.
- **ACCEPTANCE**: بدون مقاله → بدون بخش و بدون خطا؛ با مقاله → دقیقاً ۳ (یا کمتر).

## T8 — `template-parts/catalog/product-card.php` (کارت استاندارد محصول)

- **GOAL**: کارت واحد برای همهٔ صفحات (ریل، آرشیو، لیست قیمت، مشابه) منطبق بر `ProductCard` رفرنس.
- **SCOPE**:
  - ورودی: یک DTO از `ProductAdapter::adapt` (بدون کوئری اضافه داخل کارت).
  - تصویر ۳۰۰×۳۰۰ با `loading="lazy"` (eager فقط در تک‌محصول) + `onerror` fallback (URL فعلی).
  - `.card-actions`: دکمه علاقه‌مندی و مقایسه با `data-favorite` / `data-compare` + `data-product-id` (هوک فاز ۶ store.js؛ بدون آن → رفتار پیش‌فرض لینک/دکمه بی‌اثر نیست: دکمه‌ها `type="button"` و `aria-pressed="false"`).
  - `.swatches`: حداکثر ۴ دایره از `colors` + `+{n}` فارسی برای بیشتر.
  - `.card-data`: `short_name` در `<h3>` + `caption` در `<p>` با لینک محصول.
  - `.product-bottom` سه حالت:
    - `buy`: Money (تومان خودکار) + در صورت `on_sale && regular>price` قیمت خط‌خورده + دکمهٔ افزودن به سبد (`?add-to-cart={id}` با `data-add-cart` — بدون فاز ۶ هم با reload کار می‌کند).
    - `inquiry`: «استعلام قیمت» + دکمهٔ فلش مشاهدهٔ مشخصات.
    - `out`: «ناموجود» + دکمهٔ فلش مشاهدهٔ مشخصات.
- **ACCEPTANCE**: سه حالت خروجی درست دهند؛ قیمت با واحد ووکامرس → تومان (money.php)؛ بدون تصویر → fallback دسته.

## T9 — `assets/js/sliders.js` (اسلایدر هیرو، ریل‌ها، گالری، فرم فیلتر)

- **GOAL**: رفتارهای تعاملی فاز ۵ بدون وابستگی به فاز ۶.
- **SCOPE**:
  - هیرو: فلش‌ها، نقاط، کلیدهای چپ/راست، سوایپ لمسی (آستانهٔ 42px و نسبت ۱.۴)، چرخش حلقوی، به‌روزرسانی کلاس `slide-{art}` روی کانتینر + `aria-current` نقاط + `aria-live` کپی.
  - ریل‌ها: اسکرول نرم ۲ کارت در هر کلیک با گردش حلقوی RTL (الگوریتم رفرنس: `scrollLeft` با علامت منفی در RTL).
  - مودال بزرگ‌نمایی تک‌محصول: باز/بسته با `dialog` + نوار بنگ‌انگشتی گالری (جابه‌جایی تصویر اصلی و مودال).
  - فرم فیلتر: جداکنندهٔ سه‌رقمی فارسی زنده روی ورودی‌های «از/تا» (نگه‌داشتن رقم‌های لاتین)، اعتبار min≤max با پیام خطا، باز کردن شیت موبایل فیلتر (`[data-filter-open]`) و بستن آن.
  - دکمه‌های `data-add-cart`: بدون store.js → رفتار پیش‌فرض لینک (reload ووکامرس) حفظ می‌شود.
- **ACCEPTANCE**: `node --check` بدون خطا؛ بدون JS: همهٔ محتوا و لینک‌ها قابل استفاده‌اند (progressive enhancement).

## T10 — `page-templates/template-categories.php` (همه دسته‌بندی‌ها)

- **GOAL**: کارت‌های خانواده از دسته‌های مادر واقعی + زیردسته‌ها با شمارنده.
- **SCOPE**:
  - سربرگ: Crumbs + PageHead «همه دسته‌بندی‌ها» + دکمهٔ «فروشگاه».
  - حلقه روی `get_terms(product_cat, parent=0, hide_empty=false)` به‌جز `uncategorized` وقتی محصول ندارد.
  - هدر کارت: نام + «مشاهده {n} محصول» (مجموع خودش + فرزندان، فارسی) + تصویر `_jaam_cat_art` (fallback: StudioPresets یا بدون img).
  - بدنه: زیردسته‌های مستقیم با شمارندهٔ فارسی یا برچسب «بدون محصول».
  - بدون هیچ دسته‌ای → `empty-state`.
- **ACCEPTANCE**: بدون دسته → حالت خالی بدون خطا؛ شمارنده‌ها زنده‌اند (بدون هاردکد).

## T11 — `woocommerce/archive-product.php` (آرشیو فروشگاه/دسته + فیلترها)

- **GOAL**: آرشیو فروشگاه و دسته‌های ووکامرس با فیلتر پویا، چیپ‌ها، مرتب‌سازی، نما و صفحه‌بندی — منطبق بر `Listing` رفرنس.
- **SCOPE**:
  - داده: `CollectionQuery::from_request($_GET)` + `facets=true` + `per_page` از `shop.per_page` (پیش‌فرض ۲۴) + فیلترهای دلخواه `shop.filter_attrs` (ویژگی‌های `f_{taxonomy}` در URL → tax_query).
  - مسیر راهنمای خودکار (`crumbs.php` حالت auto) + عنوان: جستجو (`نتایج جستجو برای «…»`) / دسته (نام با `wc_attribute_label`-نما از نام ترم) / «همه محصولات» + شمارندهٔ «{n} محصول» فارسی.
  - `.category-strip`: فرزندان دستهٔ فعلی؛ در سطح برگ: خواهرها با `aria-current` زرد؛ ریشه: دسته‌های مادر + لینک «همه دسته‌بندی‌ها».
  - سایدبار `.filter-side` + شیت موبایل `.filter-sheet` (مدال): سوییچ «فقط محصولات موجود»، برند (facets، فقط وقتی >۱)، محدوده قیمت («از/تا» تومان با جداکنندهٔ زنده)، حافظه داخلی/رم (فقط وقتی facets مقدار دارد) + ویژگی‌های اضافی پنل (`shop.filter_attrs`).
  - نوار ابزار: ۴ مرتب‌سازی لینکی، نما Grid/List (`view=list` → `.as-list`)، دکمهٔ فیلتر موبایل، چیپ‌های `.applied-filters` با حذف تکی/«حذف همه».
  - شبکهٔ `.product-grid.shop-product-grid` از کارت T8؛ صفحه‌بندی `.pages-links` با اعداد فارسی (الگوریتم ۱/آخر/±۱ و `…`).
  - زیر لیست: توضیحات دسته (description) در باکس تمیز + `.catalog-note` (پنل، فقط در حالت غیرجستجو).
  - خالی → `empty-state` با متن/اکشن متناسب (جستجو/فیلتر vs دستهٔ خالی).
  - تابع‌های خالص رفتار عنوان/چیپ/پیجر/نوار در `inc/Storefront/ArchiveView.php` (قابل تست).
- **ACCEPTANCE**: ترکیب q+brand+min/max+storage+ram+available+sort+page بدون خطا؛ facets فقط گزینه‌های موجود؛ بدون محصول → حالت خالی؛ بدون ووکامرس فعال → صفحه بدون Fatal.

## T12 — `woocommerce/single-product.php` (تک‌محصول سه‌ستونه)

- **GOAL**: صفحهٔ محصول منطبق بر `ProductPage` رفرنس با گالری ووکامرس و تب‌های مشخصات/درباره.
- **SCOPE**:
  - ستون راست `.detail-visual`: دکمه‌های علاقه/مقایسه، تصویر اصلی + دکمهٔ بزرگ‌نمایی → مدال `<dialog class="modal image-viewer">`، نوار بنگ‌انگشتی گالری وقتی >۱ تصویر، برچسب «تصویر نمایشی است» وقتی fallback.
  - ستون میانی `.detail-main`: برند (لینک `?brand=`) + «کد کالا:» (SKU وگرنه شناسهٔ پست، فارسی)، `<h1>` نام کوتاه، caption، کپسول‌های رنگ `.color-options`، گرید `dl.summary-features` (۶تایی از spec‌های کلیدی: اولویت به ویژگی‌های پرکاربرد موجود) + لینک `#specs`.
  - ستون چپ `aside.buy-box`: عنوان فروشگاه با BadgeCheck، ضمانت اصالت/ارسال سراسری، لینک «مشاوره خرید» (`contact.support_mobile/support_label` از پنل)، قیمت (buy → Money + قیمت خط‌خوردهٔ تخفیف؛ inquiry → «نیاز به استعلام قیمت»؛ out → «ناموجود»)، متن راهنمای `orders.buy_box_hint`، دکمهٔ زرد افزودن به سبد / «استعلام از فروشگاه» (tel:)، دکمهٔ «افزودن به مقایسه» با متن.
  - `section.specs-panel#specs`: تب‌ها (دکمه‌های `segmented-tabs` + لینک مقایسه) — بدون JS: هر دو پنل رندر شوند و JS فقط نمایش را عوض می‌کند (tabs با `hidden`)؛ تب ۱: `details.specs-group` باز از `spec_groups` (پیام «هنوز مشخصاتی ثبت نشده» در خالی)؛ تب ۲: محتوای `the_content` کلاسیک + «گارانتی:» و «همراه محصول:» از متاباکس (`_jaam_warranty`, `_jaam_in_box`).
  - ریل «محصولات مشابه» (تا ۸ محصول هم‌دسته و موجود، به‌جز خود محصول) با `product-rail.php`.
  - مسیر راهنما: فروشگاه ← دسته‌ها ← نام محصول.
- **ACCEPTANCE**: بدون SKU → شناسهٔ پست فارسی؛ بدون گالری → تک‌تصویری بدون نوار بنگ‌انگشتی؛ بدون spec → پیام تمیز؛ قیمت با واحد WC → تومان.

## T13 — `page-templates/template-daily-price.php` + `template-parts/catalog/daily-table.php` (لیست قیمت روز)

- **GOAL**: جدول لیست قیمت روز متصل به دستهٔ انتخابی تب ۵ پنل.
- **SCOPE**:
  - منبع: `shop.daily_price_category` (term_id از `term_search`) → category کوئری؛ خالی → همهٔ محصولاتِ قیمت‌دار (`min_price>0`)؛ تعداد ردیف: `shop.daily_price_per_page` (پیش‌فرض ۱۰۰).
  - سربرگ: Crumbs «لیست قیمت» + PageHead با دکمهٔ «استعلام تلفنی» (`contact.support_mobile`).
  - بنر بالای جدول: `shop.daily_price_banner` مشروط به `shop.daily_price_banner_on` (سوئیچ جدید پنل).
  - نوار ابزار: فرم جستجوی سریع مدل (`q`) + سلکت برندها (facets) + ۴ دکمهٔ مرتب‌سازی (لینکی).
  - جدول `.daily-list`: هدر ۴ ستونه (مدل گوشی / حافظه و رم / قیمت ثبت‌شده / مقایسه) + ردیف‌ها: تصویر+نام لینکی، caption، Money، دکمهٔ مقایسه.
  - خالی → `empty-state`.
- **ACCEPTANCE**: دستهٔ خالی/بدون محصول قیمت‌دار → حالت خالی؛ تغییر sort/q/brand با URL استاندارد و بدون JS.

## T14 — مکمل‌های پنل، بک‌اند مشترک و تست‌ها

- **GOAL**: فیلدهای جدید تب ۵ + کلاس‌های Storefront + تست‌های واحد فاز ۵.
- **SCOPE**:
  - `OptionsSchema` (tab shop): `per_page` (پیش‌فرض ۲۴)، `filter_attrs` (رشتهٔ جداشده با کاما از taxonomyهای ویژگی)، `daily_price_banner_on` (پیش‌فرض true) + رندر فیلدها در `OptionsPage::tab_shop`.
  - `CollectionQuery`: آرگومان‌های جدید `featured`، `sale`، `tax` (نگاشت taxonomy→slug) + جمع‌آوری پارامترهای `f_*` در `from_request`.
  - `inc/Storefront/HomeBuilder.php` (T2–T7) و `inc/Storefront/ArchiveView.php` (T11) و `inc/Storefront/DailyPrice.php` (T13) + ثبت در `Bootstrap` (فقط require/کلاس‌ها؛ بدون هوک اجباری).
  - CSS تکمیلی حداقلی در `storefront.css`/`shop.css` (اسلایدهای هیرو، قیمت خط‌خورده، `showcase.no-side`) — فقط جاهایی که رفرنس پوشش نداده.
  - تست‌های واحد (فقط نوشتن، اجرا با کاربر):
    - `tests/Unit/HomeBuilderTest.php` — اسلایدها/گوی‌ها (auto+manual)/ریل (۵ source + خالی)/برندها/مجله/مزایا/تصمیم.
    - `tests/Unit/ArchiveViewTest.php` — عنوان‌سازی، نوار زیرگروه‌ها (فرزند/خواهر/ریشه)، چیپ‌های فیلتر، پیجر (۱/آخر/±۱/…)، فیلترهای `f_*`.
    - `tests/Unit/DailyPriceTest.php` — آرگومان‌های کوئری از گزینه‌های پنل، بنر شرطی، حالت خالی.
    - `tests/Unit/ProductCardTest.php` — رندر کارت برای سه حالت buy/inquiry/out + تخفیف + swatch.
    - `CollectionQueryTest`: پوشش `featured`/`sale`/`tax`.
- **ACCEPTANCE**: lint کامل بدون خطا؛ `node --check` برای sliders.js؛ هیچ تستی اجرا نمی‌شود (اجرا و ثبت نتیجه با کاربر).
