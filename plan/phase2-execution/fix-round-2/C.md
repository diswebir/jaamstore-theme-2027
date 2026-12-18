# فیکس راند ۲ — C (متاباکس/پرفورمنس)

درخت اصلی `~/workspace/jaamstore-muse-edite`، شاخه `muse-edite`. بدون کامیت و بدون پوش.
درخت هم‌زمان توسط ایجنت‌های دیگر (به‌ویژه B: جداسازی JS پنل/متاباکس/مشترک و بارگذار تب تنبل) ویرایش می‌شد؛
کار C روی همان قراردادها سوار شد و فایل‌های B بازنویسی نشدند.

## نگاشت آیتم آدیت ← فیکس ← شاهد

| آیتم | فیکس | شاهد |
|---|---|---|
| seo-perf §3: تب ۵ در هر بارگذاری پنل `rowsPage`+`get_terms` نامحدود | تب ۵ تنبل: در بارگذاری ساده فقط placeholder (`data-jaam-lazy-tab5`) رندر می‌شود و هیچ اسلات/کوئری اجرا نمی‌شود؛ با فعال‌شدن تب «قیمت» یا دکمه دستی، `wp_ajax_jaam_panel_tab5_extra` (nonce + قابلیت مشاهده پنل؛ خود PriceEditor قابلیت قیمت را دوباره چک می‌کند) HTML را می‌آورد. برگشت با فیلتر/صفحه‌بندی یا ترنزینت نتیجه قیمت = رندر فوری (eager) تا وضعیت گم نشود | `Panel::ajaxTab5Extra`، `PriceEditor::shouldRenderEagerly`؛ تست `testPriceEditorEagerOnlyWithFilterOrResult` + `testLazyTab5PlaceholderSkipsSlotAndPreviewDefersSrc` |
| seo-perf §3: `get_terms` نامحدود فیلتر دسته | سقف ۵۰۰، `fields=id=>name`، مرتب‌سازی نام؛ دسته انتخاب‌شده بیرون سقف با گزینه «ناشناخته» موجود در HTML پوشش داده می‌شود | `PriceEditor::CATEGORY_CAP=500`؛ `testCategoryFilterQueryIsCapped` |
| seo-perf §3: دو iframe پیش‌نمایش با src یکسان از اول | `src` حذف و `data-jaam-preview-src` گذاشته شد؛ JS فقط هنگام اولین فعال‌شدن تب هدر/خانه src را ست می‌کند (`ensureSrc`)، تایم‌اوت/ریترای/اسکیل بعد از ست‌شدن کار می‌کند | `Panel.php` + `admin-panel.js`؛ تست JS «preview iframe src is deferred» |
| seo-perf §3: `wp_enqueue_media` بی‌قید در پنل | گیت قابلیت: فقط `manage_options`/`jaam_manage_storefront` (کسانی که تب تصویردار ذخیره می‌کنند) استک رسانه می‌گیرند؛ بیننده فقط‌قیمت/فقط‌سفارش نمی‌گیرد. برای ویرایشگرها از اول می‌ماند چون تب ۱ (پیش‌فرض) فیلد تصویر دارد و استک wp.media را نمی‌شود امن با کلیک اول تزریق کرد — این بخش صادقانه «جزئی» است | `Panel::enqueue` |
| seo-perf §1: preload وارییشن = یک کوئری به‌ازای هر والد متغیر | همه فرزندهای صفحه در **یک** `wc_get_products(include=…, type=variation)` پیش‌بارگذاری و با ID نگاشت می‌شوند؛ ترتیب والد←فرزند حفظ؛ `wc_get_product` تکی فقط fallback وقتی بچ جا بیندازد | `WooPriceRepository::expand`؛ `testVariationPreloadIsOneBatchQueryForWholePage` (۲ کوئری برای صفحه ۳ والد) |
| seo-perf §1: seed تاریخچه روی مسیر خواندن/GET | `withBaselines` دیگر `record(...,'seed')` نمی‌زند؛ بی‌تاریخه = قیمت فعلی فقط در حافظه. seed روی مسیر تغییر قیمت می‌ماند | `testBaselineReadPathNeverWritesSeed` (wpdb جعلی: ۰ insert) |
| seo-perf §1: فیلتر دسته نامعتبر = کاتالوگ بی‌فیلتر خاموش | صفحه خالی (`rows=[] total=0`) و کوئری کاتالوگ اصلاً اجرا نمی‌شود | `testUnknownCategoryIsEmptyPageNotWholeCatalog` |
| seo-perf §7: جستجوی محصول بدون کش و سقف طول، پاسخ کهنه | سرور: سقف ۶۴ نویسه (`ProductSearch::MAX_LENGTH`، `capSearch` قیمت)، کش ترنزینت ۶۰ ثانیه با کلید نرمال‌شده (نتیجه خالی هم کش)، کلاینت: برش ۶۴، کش Map، گارد ترتیبی ضد پاسخ کهنه؛ حداقل ۲ حرف و debounce ۳۰۰ms ماند | `ProductSearch`، `Panel::searchItems`، `admin-panel.js`؛ ۳ تست PHP + تست JS |
| seo-perf §9: باندل‌های تکراری و CSS منبع در پکیج، ZIP ذخیره‌ای ۲٫۲۷MB | مسیر search باندل shop را تحویل می‌دهد (`Enqueue::bundlePath('search')` alias)؛ پکیج `bundle-search*` و ۹ ماژول CSS منبع باندل‌شده را حذف و حضورشان را assert می‌کند (فقط fonts/tokens/editor-style منبع می‌ماند)؛ ZIP با deflate سطح ۹ وقتی کوچک‌تر است، خواننده هر دو روش جدید/قدیمی را با CRC و سایز verify می‌کند | پکیج واقعی: **۱۲۵ ورودی، ۱٬۱۳۵٬۶۱۲ بایت** (آدیت: ۱۳۴ ورودی، ۲٬۲۷۱٬۲۰۲ بایت؛ ‎−۵۰٪)؛ تست‌های JS پکیج |
| seo-perf §9: پیش‌نمایش همیشه باندل فونت‌دار بدون `?ver=` | `PreviewDocument::bundleUrl` از `Enqueue::bundlePath('home')` (آگاه از فونت/`-nofont`) + `?ver=` از mtime باندل یا `ASSET_VERSION` | `testPreviewBundleIsFontAwareAndVersioned` |
| ux §2: describedby/aria-invalid روی کنترل‌های متاباکس | select/checkbox/image: `aria-invalid` هنگام خطا؛ دکمه رسانه، رادیوهای preset، تزئینی، alt و فوکال همه `aria-describedby` (hint+error+یادداشت اولویت)؛ fieldset تصویر و کانتینرهای تکرارشونده `tabindex="-1"` تا لینک خلاصه خطا فوکوس را منتقل کند | `Metabox/Fields.php`، `Product.php`، `Service.php`؛ `testMetaboxControlsCarryDescribedbyAndAriaInvalid` |
| ux §2: حذف تصویر متاباکس بدون تأیید و پاک‌نکردن فوکال/تزئینی | تأیید با دیالوگ خود متاباکس (`confirmMetabox`، هرگز `window.confirm`)، پاک‌کردن id/preset/alt، فوکال برگشت به ۵۰، تزئینی خاموش، پیش‌نمایش مخفی (پیاده‌سازی JS در جداسازی B؛ تست قرارداد در C) | `admin-metabox.js`؛ تست JS «metabox clear-image confirms» |
| ux §2: اولویت preset در برابر attachment نامشخص | **attachment برنده است**: در UI آخرین انتخاب صریح دیگری را پاک می‌کند (پنل و متاباکس)؛ در رندر attachment برنده نمایش داده می‌شود؛ در ذخیره سرور (متا و آپشن) جفت ارسالی فقط attachment می‌ماند و preset حذف می‌شود. یادداشت اولویت کنار فیلد دیده می‌شود | `MetaRegistry::validateImage`، `OptionsValidator::validate_image`، `Fields::image`، `FieldRenderer`؛ ۴ تست |
| T62: گالری پنل + fallbacks صادقانه | فیلد تصویر پنل (به‌جز لوگو/فاوآیکون) گالری رادیویی دارد: **۲۲ تصویر `store/` موجود در درخت قالب + ۱۰ سوژه fallback با مشتق ۶۴۰** که پکیجر در زیپ انتشار تزریق می‌کند. تصویر ۲۳ام پلن در درخت قالب نیست و ادعا نمی‌شود؛ بندانگشتی fallback به مشتق‌های پکیج/dev-setup وابسته است. preset آپشن اعتبارسنجی الگو دارد (`store/*.webp` یا `fallbacks/*-{320,640,960}.webp`، بدون traversal) و alt مثل attachment لازم است | `FieldRenderer::STUDIO_PRESETS`؛ `testStudioPresetsAreShippedFilesOnly` (وجود فایل)، `testPanelImageFieldRendersGalleryExceptLogoFavicon` (۳۳ رادیو)، `testOptionsImagePresetValidationAndPrecedence` |
| T01: شمارش خودکار سقف‌ها در برابر §3.2 | تست گیت: هر مسیر اسکیما (بازگشتی با زیرفیلدها) + هر کلید متا دقیقاً یک بار طبقه‌بندی می‌شود: یا ردیف §3.2 (برچسب ردیف باید در جدول باشد و عدد سقف در همان ردیف بیاید و با سقف اسکیما بخواند) یا صریحاً schema-only/بدون‌سقف. کلید تازه بدون طبقه‌بندی = قرمز | `testEverySchemaAndMetaKeyClassifiedAgainstPlan32` |

## یادداشت برای A (descriptionهای اسکیما در core)

انجام نشد، طبق پارتیشن («note A»): اسکیمای core هنوز **۰ فیلد `description`** دارد
(`grep -c "'description'" OptionsSchema.php` = 0) و حدود ۴۰ hint و برچسب enum سمت قالب در
`CoreOptions::fieldHint/enumLabels` زندگی می‌کنند. زیرساخت آماده است: در
`CoreOptions` description اسکیما بر hint قالب برنده است، پس A می‌تواند متن‌ها را به core
منتقل کند بدون تغییر رندر. پیشنهاد: پیش از فاز ۴/۵ منتقل شود یا ADR/تعویق صریح ثبت شود؛
وگرنه هر مصرف‌کننده غیرقالب (REST/اپ) راهنما و برچسب enum ندارد.

## صادقانه‌ها و باقی‌مانده‌ها

- **T01 هنوز کامل نیست**: جدول §3.2 برای ۴۹ مسیر schema-only/بدون‌سقف ردیف ندارد
  (از جمله سقف‌های واقعیِ فقط‌دراسکیما: آیکون‌ها ۶۴، `attr_*` ‏۶۴، برچسب فیلتر ۴۸،
  مشخصات ۶۴/۶۴، گیرندگان اعلان ۱۰، عنوان مجله ۴۸، FAQ ‏۱۲ بخش، بندهای قوانین ۶۰،
  نشان‌های اعتماد ۶، کانال‌های تماس ۱۲ و…). شمارش خودکار حالا هست و این فهرست را
  قفل می‌کند، ولی بستن T01 یعنی یا افزودن ردیف به §3.2 یا پذیرش رسمی طبقه‌بندی
  schema-only توسط مالک پلن. دو معافیت نام‌دار در تست: slug فیلتر (الگوی
  `[a-z][a-z0-9_]{1,31}` = سقف ۳۲) و تعداد بخش FAQ/بند قوانین (سقف ردیف پلن برای
  پرسش/متن داخل هر بخش است، نه تعداد بخش).
- **رسانه در پنل برای ویرایشگرها از اول لود می‌شود** (دلیل بالا)؛ فقط بیننده‌های
  بی‌قابلیت ویرایش تصویر از آن معاف شدند. تنبل‌سازی کامل تب‌ها هم انجام نشد:
  فقط تب ۵ تنبل است، چون جستجوی تنظیمات/وضعیت dirty/فرم‌ها به DOM کامل وابسته‌اند.
- **T62**: گالری پنل در محیط dev بدون dev-copy مشتق‌ها، بندانگشتی ۱۰ fallback را
  404 نشان می‌دهد (فایل‌ها در زیپ انتشار هستند). لوگو/فاوآیکون عمداً گالری ندارند
  و preset خالی ذخیره می‌کنند؛ اعتبارسنج آپشن preset را برای هر فیلد تصویر
  می‌پذیرد ولی UI برای لوگو/فاوآیکون آن را عرضه نمی‌کند.
- بودجه JS بعد از جداسازی B: `admin-panel.js` gzip ‏۱۴٬۱۷۱، `admin-metabox.js` ‏۴٬۶۸۶،
  `admin-shared.js` ‏۲٬۵۰۰ بایت (اندازه‌گیری خام gzip، نه خروجی مینیفایر پکیج).
- تست زنده وردپرس/axe/e2e اجرا نشد؛ شاهدها یونیت/DOM/قرارداد منبع/پکیج واقعی‌اند.

## فایل‌های تغییریافته (C)

- core: `Pricing/WooPriceRepository.php`، `Support/ProductSearch.php`،
  `Meta/MetaRegistry.php`، `Options/OptionsValidator.php`، `Options/OptionsSchema.php`
  (preset در پیش‌فرض تصویر؛ description اضافه نشد)
- قالب: `Admin/Panel.php` (تب تنبل، کش جستجو، src تنبل پیش‌نمایش، گیت رسانه)،
  `Admin/PriceEditor.php` (سقف دسته، eager)، `Admin/FieldRenderer.php` (گالری T62، اولویت)،
  `Admin/Metabox/Fields.php` + `Product.php`/`Service.php` (aria/tabindex)،
  `Setup/Enqueue.php` (alias search)، `Setup/PreviewDocument.php` (باندل+ver)،
  `assets/js/admin-panel.js` (preset، ensureSrc، کش/سقف/گارد جستجو)،
  `assets/css/admin-panel.css` + باندل‌های CSS بازساخته
- پکیج: `scripts/package-theme.mjs` (حذف CSS تکراری/منبع، deflate)
- تست: `tests/php/FixRound2CTest.php` (تازه، ۱۸ تست)، `tests/js/fix-round2-c.test.mjs`
  (تازه، ۸ تست)، به‌روزرسانی `tests/php/Phase2SearchTest.php` (پاک‌کردن ترنزینت در setUp)
  و `tests/js/fix-round4-b.test.mjs` (شمارش ورودی لازم پکیج: ۳۰ = حذف search ‏−۲،
  افزودن shared/metabox توسط B ‏+۲)

## نتیجه تست‌ها (اجرای واقعی، ۲۰۲۶-۱۲-۱۷)

- PHPUnit کامل: **OK (314 tests, 3950 assertions)**
- Vitest کامل: **16 files, 383 tests passed**
- `node scripts/build-css-bundles.mjs --check`: ‏18 files, no drift
- پکیج واقعی به `/tmp`: ساخت + verify سبز، ۱۲۵ ورودی، ۱٬۱۳۵٬۶۱۲ بایت
- lint PHP فایل‌های تغییریافته: سالم
- بدون کامیت، بدون پوش.
