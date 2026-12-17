# 00/02 — معماری پویا: مرز قالب/افزونه همراه، ساختار و degrade

## هدف
تعریف مرز مسئولیت قالب `jaamstore` و افزونه همراه `jaamstore-core`، ساختار فایل، و رفتار degrade، طوری که داده/سفارش/ایندکس با تعویض قالب نابود نشود و هیچ وابستگی غایبی fatal نسازد.

## دامنه
**داخل:** معماری لایه‌ها، قرارداد بین قالب و core، بوت و بررسی سازگاری، Classic Mode، اتصال Woo، SSR+Vanilla JS، کش و هوک‌ها.
**خارج:** اسکیمای داده و REST (سند `04`)، امنیت (`05`)، جزئیات هر قالب صفحه (فازهای ۴–۷).

## ۱. اصول
1. **Classic مطلق:** Gutenberg برای post/page/product/widgets غیرفعال بدون افزونه `Classic Editor`؛ TinyMCE فارسی RTL با وزیرمتن؛ داشبورد و متاباکس کلاسیک. تست: فیلترهای `use_block_editor_for_*` و نبود asset بلوکی در فرانت/ادمین.
2. **پویا:** محصول/قیمت/موجودی/گالری/`product_cat`/attribute فقط از Woo؛ استایل پیش‌فرض Woo/Gutenberg dequeue؛ هیچ ID/slug هاردکد (C1).
3. **بدون 500:** خالی/خراب/غایب ⇒ empty-state یا degrade + لاگ ساخت‌یافته (C4، decoder در `04 §3`).
4. **SSR + Vanilla ES6:** مارکاپ سرور (SEO/LCP)، تعامل با ماژول سبک؛ بودجه JS/CSS در README §۷.

## ۲. مرز قالب و `jaamstore-core` (تصمیم قطعی README §۶)
| مسئولیت | قالب `jaamstore` (فقط ارائه) | افزونه `jaamstore-core` (مالک دامنه، `src/…`) |
|---|---|---|
| Template/CSS/JS/آیکون/فونت/دارایی، رندر فرم کلاسیک | ✅ | — |
| اسکیما/ذخیره/decoder آپشن و متا، revision | — | ✅ `src/Options/` |
| ایندکس سه‌جدولی، بک‌فیل، self-heal، cron | — | ✅ `src/Index/` |
| REST `jaamstore/v1/*`، session علاقه‌مندی/مقایسه، سفارش JM و اعلان | — | ✅ `src/Api/`, `src/Session/`, `src/Orders/` |
| نقش یگانه `jaam_shop_manager` و capabilityها | — | ✅ `src/Roles/ShopManagerRole.php` و `CapabilityMatrix.php` و `MetaCapGuard.php` |
| مهاجرت، ریدایرکت، برگه سیستمی (حل‌کننده و ساخت) | — | ✅ `src/Migration/` |
| امنیت (nonce/CSRF/rate-limit) و لاگ ممیزی (audit) | — | ✅ `src/Security/`, `src/Audit/` |
| قیمت گروهی روزانه (قرارداد یگانه فاز ۲) | رندر جدول | ✅ `src/Pricing/BulkPriceEditor.php` مجری قرارداد فاز ۲ و فایل‌های نام‌دار همان پوشه در §۳؛ قرارداد دوم اینجا نیست |
| DTO و قرارداد داده (`04`) | مصرف‌کننده | تولیدکننده (منبع حقیقت) `src/Contracts/` |

- قالب فقط از طریق interface/facade عمومی core (`src/Contracts/`) داده می‌گیرد؛ دسترسی مستقیم قالب به جدول ایندکس، متای خام سفارش، ذخیره آپشن یا handler تغییردهنده ممنوع و با grep معماری در CI کنترل می‌شود. هر مسیر دامنه‌ای که در سند فازی زیر `inc/…` قالب آمده باشد، به `src/…` core منتقل می‌شود و متن قالب‌محور آن سند باطل است.
- **Degrade بدون core:** قالب فعال می‌ماند؛ کاتالوگ پایه Woo رندر می‌شود؛ جستجوی زنده/مقایسه/علاقه‌مندی/سفارش JM با پیام فارسی واضح غیرفعال؛ هشدار ادمین با لینک نصب/فعال‌سازی؛ صفر fatal در لاگ. همین رفتار بدون Woo (فقط برگه/مجله) و با نسخه ناسازگار core.
- سازگاری: قالب و core هر دو از نسخه **1.0.0** شروع می‌کنند و هدر هر دو `Requires JaamStore Core: >=1.0 <2.0` / معادلش برای قالب است (سازگاری = همان ماژور)؛ بوت هر دو جهت را چک می‌کند و ناسازگاری هر جهت = degrade + هشدار ادمین، نه سفیدشدن صفحه؛ تست ناسازگاری هر دو جهت در G1 اجباری است. هدر افزونه core کامل است: نام، نسخه، `Requires PHP: 8.4`، `Requires WordPress: 7.2`، وابستگی ووکامرس و `Network: false`.
- **HPOS:** اعلام سازگاری HPOS (`custom_order_tables`) و ناسازگاری Cart/Checkout Blocks فقط در فایل اصلی افزونه، `jaamstore-core.php`، روی هوک `before_woocommerce_init` با `FeaturesUtil::declare_compatibility(..., __FILE__, ...)` ثبت می‌شود؛ اعلام در قالب جایگزین آن نیست. دسترسی سفارش فقط از API ووکامرس است.

### ۲.۱ چرخه عمر core: فعال‌سازی، ارتقا، حذف، چندسایته
- **فعال‌سازی:** همه جدول‌های core (سه جدول ایندکس و جدول‌های `00/04 §8`) فقط با اجرای **رجیستری مهاجرت یگانه** `src/Migration/Registry.php` ساخته/به‌روز می‌شوند (`dbDelta` و SQL صریح فقط داخل گام مهاجرت)؛ ساخت نقش یگانه `jaam_shop_manager` و capabilityهایش، زمان‌بندی cronها و بک‌فیل اولیه؛ فعال‌سازی دوباره هیچ داده‌ای را پاک یا تکراری نمی‌کند و **آشتی فعال‌سازی مجدد** اجرا می‌شود: انقضای سفارش‌های awaiting گذشته از مهلت و آزادسازی رزرو، retryهای سررسیده اعلان (نه وضعیت `unknown`)، پاک‌سازی session/idempotency منقضی و ادامه بک‌فیل ناتمام. برگه سیستمی فقط با ابزار صریح ادمین ساخته می‌شود، نه خاموش هنگام فعال‌سازی. فعال‌سازی بدون ووکامرس بدون fatal با پیام روشن رد/degrade می‌شود.
- **ارتقا:** مقایسه `jaam_schema_version` یگانه (`00/04 §8`) با رجیستری؛ گام‌های مهاجرت ترتیبی و idempotent زیر **قفل ارتقا با مکانیزم اتمیک نام‌دار**: گرفتن قفل فقط با درج اتمیک `add_option('jaam_upgrade_lock', {owner_token, expires_at}, '', false)` است (یکتایی `option_name` در DB برنده یگانه می‌سازد؛ چک‌کردن-بعد-نوشتن با `get_option`/`update_option` ممنوع است)؛ تصاحب قفل منقضی فقط با یک `UPDATE` شرطی روی `wp_options` با مقایسه **باینری** مقدار خام قبلی (`WHERE option_name='jaam_upgrade_lock' AND BINARY option_value = BINARY <مقدار خام خوانده‌شده>`؛ برابری collation پیش‌فرض که حروف و فضای انتهایی را نادیده می‌گیرد CAS نیست) و دقیقاً یک ردیف متأثر ممکن است و بازنده همان لحظه رد می‌شود؛ آزادسازی فقط با `DELETE`/`UPDATE` شرطی باینری روی مقدار حاوی `owner_token` خود مالک است و پس از هر تصاحب و آزادسازی کش آپشن مشترک (`alloptions` و همان کلید) باطل می‌شود تا پروسه دیگر مقدار کهنه نبیند تا قفل تصاحب‌شده دیگری آزاد نشود. اجرای هم‌زمان دوم منتظر می‌ماند یا با پیام روشن رد می‌شود، هرگز موازی مهاجرت نمی‌کند؛ تست هم‌زمانی دو ارتقای هم‌زمان دقیقاً یک برنده می‌خواهد. شکست مهاجرت = ماندن روی اسکیمای قبلی سالم + هشدار ادمین + degrade بخش متأثر، نه نیم‌مهاجرت. تا پایان ارتقا، خواندن روی اسکیمای قبلی کار می‌کند.
- **غیرفعال‌سازی:** داده، جدول‌ها، نقش و سفارش‌ها می‌مانند؛ cronهای core و هر دو گروه Action Scheduler ‏(`jaamstore-catalog` و `jaamstore-orders`) لغو و فرانت degrade می‌شود؛ dedupe بک‌فیل بدون args متغیر است و قفل آپشنی منبع حقیقت هم‌زمانی است. آشتی هنگام فعال‌سازی مجدد بالا تکلیف کارهای سررسیده دوره خاموشی را روشن می‌کند.
- **حذف (uninstall):** پیش‌فرض نگه‌داری همه داده است. پاک‌سازی فقط با انتخاب صریح مدیر در تنظیمات پیش از حذف (چک‌باکس «حذف داده جم‌استور») و تأیید دومرحله‌ای انجام می‌شود و فقط جدول‌ها/آپشن‌ها/نقش core را پاک می‌کند؛ محصول، سفارش ووکامرس و محتوای فروشنده هرگز حذف نمی‌شود.
- **چندسایته خارج از دامنه:** روی multisite فعال‌سازی رد می‌شود و گارد در فایل اصلی core پیش از ساخت هر جدول و نقش و آپشن است؛ چون هوک فعال‌سازی شبکه‌ای فقط یک بار در سایت اصلی با `$network_wide=true` اجرا می‌شود و افزونه پیش از آن در فهرست فعال شبکه نشسته، گارد اول خودش را با همان دامنه برمی‌دارد (شبکه‌ای `deactivate_plugins(...,true)` و تک‌زیرسایتی بدون آن) و بعد پیام فارسی روشن می‌دهد؛ تبدیل به multisite پس از فعال‌سازی در هر درخواست فرانت و ادمین در `plugins_loaded` هیچ سرویسی ثبت نمی‌کند و بدون fatal بالا می‌آید و در نخستین `admin_init` خودش را غیرفعال و هشدار ثبت می‌کند؛ `Network: false` به‌تنهایی گارد نیست. پشتیبانی چندسایته فقط با ADR جدید ممکن است.

## ۳. ساختار فایل (درخت فایل‌به‌فایل حاکم)
```text
wp-content/themes/jaamstore/
├── style.css, rtl.css, screenshot.png, functions.php (PSR-4 JaamStore\)
├── front-page.php, header.php, footer.php, home.php, archive.php,
│   single.php, page.php, index.php, 404.php, comments.php
├── page-templates/  template-{categories,daily-price,compare,wishlist,cart,
│                    checkout,tracing,account,faq,terms,licenses,contact}.php
├── woocommerce/     archive-product.php, single-product.php, cart/cart.php,
│                    checkout/{form-checkout,form-pay,thankyou}.php,
│                    myaccount/{my-account,dashboard,orders,view-order,downloads,
│                    edit-account,edit-address,form-login,lost-password}.php,
│                    emails/{admin-new-order,customer-processing-order,
│                    customer-completed-order,customer-invoice,customer-note}.php
├── template-parts/
│   ├── ui/          crumbs.php, page-head.php, section-title.php,
│   │                empty-state.php, money.php, modal.php
│   ├── navigation/  brand.php, header-actions.php, search-bar.php,
│   │                desktop-megamenu.php, mobile-drawer.php, mobile-bottom.php,
│   │                compare-tray.php
│   ├── home/        store-hero.php, category-row.php, product-rails.php,
│   │                brand-tiles.php, magazine-strip.php, benefits.php
│   ├── catalog/     product-card.php, product-rail.php
│   ├── product/     gallery.php, buy-box.php, related.php, specs.php,
│   │                reviews.php, sticky-buy.php
│   ├── magazine/    article-card.php, article-feature.php, search-bar.php,
│   │                toc.php, font-size-control.php, related-articles.php,
│   │                comments.php, video-facade.php
│   └── service/     layout.php, sidebar.php, contact-banner.php, contact-card.php,
│                    faq-section.php, terms-clause.php, trust-badge.php, map-facade.php
├── inc/ Bootstrap.php                    (فقط ارائه؛ هیچ منطق دامنه‌ای)
│   ├── Setup/ ThemeSetup.php, ClassicMode.php, Enqueue.php, WooCompat.php
│   ├── Admin/ OptionsPage.php, StudioPresets.php,
│   │          MetaBoxes/{ProductMetaBox,CategoryTermMeta,ArticleMetaBox,
│   │                     ServicePagesMetaBox}.php   (رندر فرم؛ ذخیره در core)
│   ├── Navigation/ رندر مگامنو از DTO core
│   └── UI/ Icons.php, icons-data.php     (Lucide SVG)
├── assets/ fonts/vazirmatn/ (یک Variable woff2 + README)
│           css/{fonts,tokens,reset,globals,navigation,storefront,shop,compare,
│                content,orders,admin-panel,editor-style}.css
│           js/{main,store,navigation,sliders,hero-slider,bars,toast,timings,
│               catalog-client,archive-filters,product-card,variation-picker,
│               sticky-buy,compare,compare-tray,compare-picker,orders,content,
│               rum,admin-panel}.js
│           images/{favicon.svg,store/(23),fallbacks/(10)}
└── tests/ a11y/header.spec.ts, navigation/ShellMobileTest.spec.ts,
           visual/{homepage,product-card,shop,single-product,compare,orders}.spec.ts,
           integration/daily-price-{bulk,csv,concurrency}.spec.ts,
           fixtures/{homepage,product-card,shop,single-product,compare,orders}/

wp-content/plugins/jaamstore-core/
├── jaamstore-core.php   (اعلام HPOS، گارد multisite، بوت)
├── uninstall.php        (فقط با opt-in صریح مدیر)
├── src/
│   ├── Contracts/DTO/   ProductCardDTO.php و DTOهای `00/04 §4`
│   │                    (DTO بیرون این پوشه نیست؛ مسیر قدیم
│   │                     `src/Contracts/ProductCardDTO.php` باطل است)
│   ├── Index/           IndexSchema, IndexBuilder, IndexWriter, IndexQueue,
│   │                    Backfill, IndexHooks, IndexReader, Reconciler,
│   │                    CatalogCommand, FacetService (.php)
│   │                    (تنها خانه ایندکس: سه جدول catalog/tokens/facets)
│   ├── Catalog/         AttributeMapper, CapacityParser, ProductAdapter,
│   │                    BrandResolver, Normalizer, CollectionQuery,
│   │                    MegaMenuResolver, ArchiveQueryService,
│   │                    HomepageQueryService, DailyPriceQueryService,
│   │                    ProductCardFactory, SpecCanonicalizer,
│   │                    VariationStateService, ComparisonBoard (.php)
│   │                    + data/{brand-aliases,search-aliases}.php
│   ├── Api/             RestBootstrap, CatalogEndpoint, MagazineSearchEndpoint,
│   │                    StateEndpoint, CartEndpoint, OrderTraceEndpoint,
│   │                    IdempotencyStore, WooSessionInitializer (.php)
│   ├── Admin/           AjaxHandlers.php, ContactChangeGuard.php,
│   │                    TestEmailConfirmation.php (handler ذخیره کلاسیک؛
│   │                    رندر فرم در قالب inc/Admin/)
│   ├── Meta/            MetaRegistry.php (رجیستری متای تایپ‌دار)
│   ├── Content/         ContentParser.php (TOC و زمان مطالعه؛ در قالب نیست)
│   ├── Seo/             SeoManager, Schema, Sitemap, Indexation, FacetLanding,
│   │                    OwnershipMatrix, PriceConverter (.php)
│   ├── Performance/     CachePolicy, CacheInvalidation, RumEndpoint (.php)
│   ├── Media/           SvgSanitizer.php, ImageUploadProcessor.php,
│   │                    TrustBadgeExtractor.php
│   ├── Orders/          OrderStatusRegistrar, OrderCreator, CheckoutContract,
│   │                    StockReservation, ReservationExpiry, TrackingCode,
│   │                    PaymentReturnHandler, OrderAdminColumns, AccountGuard,
│   │                    PublishRecoverySweep (.php)
│   ├── Session/         SessionStore, SessionLifecycle, LegacyCartMigration (.php)
│   ├── Notifications/   MerchantNotifications.php
│   ├── Roles/           ShopManagerRole.php, CapabilityMatrix.php,
│   │                    MetaCapGuard.php (ماتریس فاز ۲ §7.1)
│   ├── Pricing/         BulkPriceEditor.php (مجری قرارداد قیمت گروهی فاز ۲)،
│   │                    PriceCsv.php, BulkPriceBatch.php, PriceDraft.php,
│   │                    SkuGovernance.php, CouponCapGuard.php,
│   │                    PriceFreshness.php
│   ├── Security/        RateLimit, AuthRateLimit, Headers, StoreApiPriceGuard,
│   │                    Privacy, ImportGuard, EmbedAllowlist, CspReportEndpoint,
│   │                    OrderAntiAbuse (.php)
│   ├── Audit/           AuditLog.php
│   ├── Migration/       Registry, Redirects, AliasRedirects, PageResolver,
│   │                    Permalinks, YoastMetaTransfer, InternalLinks, MediaAlt (.php)
│   ├── Options/         OptionsSchema, OptionsRepository, MetaDecoder,
│   │                    HomepageSettings (.php) + decoder و revision
│   └── Support/         CatalogCache, MegaMenuCache, ErrorMessages,
│                        Logger, Cache, UpgradeLock (.php)
└── tests/ Catalog/{SearchProbesTest,PerformanceTest,MegaMenuPerformanceTest}.php,
           Security/StoreApiGuardProbeTest.php, probes/{reserve-stock,session-rest,
           coupon-gates}/record.md, fuzz/corpus/{surface}/, seo/, security/embed-payloads/
```
نام/جای فایل قرارداد است و این درخت **تنها نقشه ماژول/فایل پلن** است: ماژول یا فایل اعلام‌نشده در سند فاز وجود ندارد و هر مسیر دامنه‌ای سند فاز باید عین یکی از همین خانه‌ها باشد؛ ایندکس فقط در `src/Index/` است و `ContentParser` فقط در `src/Content/` و نگهبان Store API فقط `src/Security/StoreApiPriceGuard.php` و `ProductCardDTO` فقط `src/Contracts/DTO/ProductCardDTO.php` است. جابه‌جایی یا ماژول تازه فقط با به‌روزرسانی همین سند در همان PR ممکن است. **ستون فایل هیچ تسکی wildcard ندارد** و نگاشت تسک‌به‌فایل این است: قیمت گروهی `JS-P2-T18` ← `BulkPriceEditor.php`، بچ `JS-P2-T53` ← `BulkPriceBatch.php`، CSV ‏`JS-P2-T52` ← `PriceCsv.php`، پیش‌نویس `JS-P2-T61` ← `PriceDraft.php`، SKU ‏`JS-P2-T59` ← `SkuGovernance.php` و سقف کوپن و گارد قیمت `JS-P2-T56` ← `CouponCapGuard.php` + `MetaCapGuard.php`؛ نقش `JS-P2-T21` و `JS-P0-T41` ← `ShopManagerRole.php` + `CapabilityMatrix.php` و meta-cap ‏`JS-P2-T55` ← `MetaCapGuard.php`؛ ادمین `JS-P2-T19` ← `AjaxHandlers.php`، تغییر تماس `JS-P2-T57` ← `ContactChangeGuard.php` و تأیید ایمیل `JS-P2-T60` ← `TestEmailConfirmation.php`؛ رسانه `JS-P2-T11` ← `ImageUploadProcessor.php` + `SvgSanitizer.php` و نماد `JS-P2-T44` ← `TrustBadgeExtractor.php`؛ خانه `JS-P5-T04` ← فایل‌های `template-parts/home/` همین درخت و تک‌محصول `JS-P5-T23` ← فایل‌های `template-parts/product/` همین درخت. wildcardهای باقی‌مانده هم نام‌دارند و ستون فایل هیچ تسکی wildcard ندارد: DTO فاز ۰ (`JS-P0-T27`) ← فایل‌های نام‌دار `src/Contracts/DTO/` به‌ازای هر DTO جدول `00/04 §4` (`BrandDTO.php`، `PriceDTO.php`، `BadgeDTO.php`، `ImageDTO.php`، `ProductSummaryDTO.php`، `ProductCardDTO.php`، `ProductDetailDTO.php`، `CategoryDTO.php`، `MegaMenuDTO.php`، `ArticleCardDTO.php`، `FacetDTO.php`، `ChipDTO.php`، `SearchResultDTO.php`، `CollectionResultDTO.php`، `OrderItemDTO.php`، `OrderTotalsDTO.php`، `TimelineEventDTO.php`، `OrderDTO.php`، `ShippingQuoteDTO.php`، `CartItemDTO.php`، `CartDTO.php`، `StateDTO.php`، `ToggleDTO.php`)؛ نشست `JS-P0-T36` ← `SessionStore.php` و `SessionLifecycle.php` و `LegacyCartMigration.php`؛ سفارش `JS-P0-T37` ← فایل‌های نام‌دار `src/Orders/` همین درخت؛ نقش `JS-P0-T41` ← `ShopManagerRole.php` و `CapabilityMatrix.php`؛ CSS/JS فاز ۸ (`JS-P8-T16`) ← فایل‌های نام‌دار `assets/css/` و `assets/js/` همین درخت؛ تست‌ها فقط `*.spec.ts` نام‌دار همین درخت‌اند (`header.spec.ts`، `ShellMobileTest.spec.ts` و visual/integration بالا). wildcard تازه در ستون فایل تسک شکست `plan-consistency` است و تعویق «در نخستین ویرایش» دیگر وجود ندارد. **ماژول منبع در برابر باندل تحویلی JS:** فایل‌های نام‌دار `assets/js/` بالا ماژول منبع‌اند و هر کدام جدا enqueue نمی‌شود؛ باندل تحویلی هر مسیر فقط خروجی entry همان مسیر در manifest enqueue فاز ۱ است (`main` و `navigation` در همه مسیرها و entry مسیرمحور همان صفحه) و بودجه وزن JS مسیر README §۷ روی gzip همان باندل تحویلی سنجیده می‌شود، نه جمع ماژول‌های منبع و نه فایل منفرد؛ ماژول منبع تازه بدون entry و بدون به‌روزرسانی این درخت در همان PR وارد پلن نمی‌شود. همین تمایز برای CSS است: `tokens.css` و `reset.css` و `fonts.css` منبع‌اند و خروجی تحویلی هر مسیر در بودجه CSS همان مسیر شمرده می‌شود.

## ۴. بوت، هوک و کش
- بوت تنبل: سرویس فقط در زمینه خودش (admin/front/REST/cron) لود می‌شود؛ `functions.php` فقط autoload + Bootstrap.
- هوک‌های ایندکس روی `woocommerce_update_product`, `save_post_product`, حذف/زباله، تغییر term/attribute و تغییر قیمت/موجودی؛ همه idempotent و هم‌ادغام‌شونده در همان درخواست (`04 §2`). Action Scheduler فقط برای **dedupe زمان‌بندی** کارهای پس‌زمینه (unique action) به کار می‌رود، نه به‌عنوان صف یا منبع حقیقت دامنه؛ وضعیت کار همیشه در DB core است و در نبود AS، WP-Cron + قفل همان قرارداد را اجرا می‌کند.
- کش: object cache برای DTO/مگامنو/آپشن با کلید نسخه‌دار (`jaam:v{schema}:{...}`) و invalidation روی ذخیره مرتبط؛ transient فقط برای داده قابل بازسازی؛ کش صفحه نباید session/سبد/قیمت روزانه را کهنه کند (header شمارنده‌ها از REST/state می‌آید، نه HTML کش‌شده).
- لاگ ساخت‌یافته با سطح و شناسه همبستگی؛ بدون داده شخصی در لاگ (`05 §6`).

## تسک‌های اتمی
خروجی فاز ۰ هر تسک فقط برچسب آن (`contract`/`spike`/`probe`) است؛ پیاده‌سازی تولیدی در «فاز مالک پیاده‌سازی» انجام و فقط همان‌جا در پیشرفت شمرده می‌شود.
| ID | وابستگی | فایل‌ها | پذیرش | تست | نوع | فاز مالک پیاده‌سازی | برآورد (روز-نفر) | گیت بستن | نقش مالک |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| JS-P0-T09 | JS-P0-T08 | `plan/00/adr` (ارجاع `08`) | Given تصمیم core، When ADR ثبت شود، Then جایگزین و ریسک ردشده مستند است | بازبینی G0 | contract | فاز ۱ | ۰٫۵ | G0 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T10 | JS-P0-T09 | اسکلت قالب+core | Given WP واقعی، When هر دو فعال شوند، Then بدون خطا و با نسخه سازگار بوت می‌شوند | پروب WP واقعی `06 §4` | probe | فاز ۱ | ۱ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T11 | JS-P0-T10 | `inc/Setup/ClassicMode.php` | Given هر post type، When ویرایش باز شود، Then TinyMCE کلاسیک است و بلوک نیست | تست یکپارچه + E2E ادمین | contract | فاز ۱ | ۰٫۵ | G0 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T12 | JS-P0-T10 | `inc/Bootstrap.php` | Given core غیرفعال، When خانه/فروشگاه باز شود، Then degrade بدون fatal + هشدار ادمین | پروب degrade در CI | probe | فاز ۱ | ۰٫۵ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T13 | JS-P0-T10 | Bootstrap core | Given Woo غیرفعال، When سایت باز شود، Then مجله/برگه سالم و فروشگاه پیام واضح دارد | پروب بدون Woo | probe | فاز ۱ | ۰٫۵ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T14 | JS-P0-T10 | `inc/Setup/Enqueue.php` | Given فرانت، When assetها لود شوند، Then CSS/JS وو و گوتنبرگ نیست و بودجه پاس است | تست enqueue + بودجه | probe | فاز ۱ | ۰٫۵ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T15 | JS-P0-T10 | `src/Contracts/` | Given قالب، When داده بخواهد، Then فقط از interface core می‌گیرد (grep جدول ایندکس در قالب=صفر) | معماری‌تست/grep | contract | فاز ۱ | ۰٫۵ | G0 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T16 | JS-P0-T10 | `src/Support/Cache.php` | Given تغییر محصول، When ذخیره شود، Then کش مرتبط باطل و بقیه سالم است | تست یکپارچه کش | probe | فاز ۱ | ۰٫۵ | G1 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T17 | JS-P0-T11 | `editor-style.css` | Given TinyMCE، When مقاله نوشته شود، Then وزیرمتن RTL و خروجی فرانت هم‌خوان است | اسکرین‌شات ادمین/فرانت | contract | فاز ۷ | ۰٫۵ | G0 | توسعه‌دهنده ارشد وردپرس |
| JS-P0-T18 | JS-P0-T10، JS-P0-T11، JS-P0-T12، JS-P0-T13، JS-P0-T14، JS-P0-T15، JS-P0-T16، JS-P0-T17 | همین سند | Given ساختار واقعی، When با سند مقایسه شود، Then انحراف صفر یا سند به‌روز است | چک‌لیست G1 | contract | فاز ۱ | ۱ | G0 | توسعه‌دهنده ارشد وردپرس |

## ریسک‌ها
- فروشنده core را نصب نکند ⇒ degrade دائمی: بسته نصب یک‌جا + هشدار پایدار + راهنمای آنبوردینگ (`07 §6`).
- تداخل افزونه سئو/کش/امنیت با REST و permalink ⇒ ماتریس سازگاری در `06 §4` و تست روی استیجینگ واقعی.
- dequeue بیش‌ازحد استایل Woo، صفحه پرداخت درگاه را بشکند ⇒ مسیر پرداخت آنلاین از dequeue مستثناست و تست جدا دارد.

## گیت
**G0** برای تسک‌های `contract` این سند (JS-P0-T09، JS-P0-T11، JS-P0-T15، JS-P0-T17، JS-P0-T18) و قفل مرز؛ **G1** برای تسک‌های `probe` آن (JS-P0-T10، JS-P0-T12، JS-P0-T13، JS-P0-T14، JS-P0-T16) روی WP واقعی؛ یال میان این دو دسته نرم/اطلاعاتی است (README §۵).
